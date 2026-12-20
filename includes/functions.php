<?php
declare(strict_types=1);

/**
 * Funções utilitárias, sanitização, CSRF, auditoria, formatação e configurações.
 */

function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443;
}

/**
 * Detecta o caminho base relativo ao DOCUMENT_ROOT (compatível com raiz ou subdiretório no Plesk).
 */
function app_base_path(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $docRoot = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $appRoot = realpath(SGT_ROOT);

    if ($docRoot && $appRoot && str_starts_with($appRoot, $docRoot)) {
        $rel = str_replace('\\', '/', substr($appRoot, strlen($docRoot)));
        $base = rtrim($rel, '/');
        return $base;
    }

    // Fallback baseado em SCRIPT_NAME
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = dirname($script);
    foreach (['/admin', '/api', '/install'] as $sub) {
        if (str_ends_with($dir, $sub)) {
            $dir = substr($dir, 0, -strlen($sub));
            break;
        }
    }
    $base = rtrim($dir === '/' ? '' : $dir, '/');
    return $base;
}

function url(string $path = ''): string
{
    $base = app_base_path();
    $clean = ltrim($path, '/');
    return $base . '/' . $clean;
}

function redirect(string $path): never
{
    if (preg_match('#^https?://#i', $path) || str_starts_with($path, '/')) {
        $target = $path;
    } else {
        $target = url($path);
    }
    header('Location: ' . $target);
    exit;
}

function is_api_request(): bool
{
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $accept = (string)($_SERVER['HTTP_ACCEPT'] ?? '');
    return str_contains($script, '/api/') || str_contains($accept, 'application/json');
}

function json_response(array $data, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function e(mixed $value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function client_ip(): string
{
    $candidates = [
        $_SERVER['REMOTE_ADDR'] ?? '',
    ];
    foreach ($candidates as $ip) {
        $ip = trim((string)$ip);
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return '0.0.0.0';
}

// ----------------------------------------------------------------------------
// Proteção CSRF
// ----------------------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token']) || !is_string($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $provided = null): bool
{
    $token = $provided
        ?? ($_POST['_csrf'] ?? null)
        ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

    if (!is_string($token) || empty($_SESSION['_csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['_csrf_token'], $token);
}

function require_csrf(): void
{
    if (!verify_csrf()) {
        if (is_api_request()) {
            json_response(['ok' => false, 'erro' => 'Token CSRF inválido ou expirado. Recarregue a página.'], 419);
        }
        flash_set('danger', 'Sessão do formulário expirada ou inválida (CSRF). Tente novamente.');
        $ref = $_SERVER['HTTP_REFERER'] ?? url('admin/dashboard.php');
        header('Location: ' . $ref);
        exit;
    }
}

// ----------------------------------------------------------------------------
// Flash messages
// ----------------------------------------------------------------------------
function flash_set(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

/**
 * @return array<int, array{type: string, message: string}>
 */
function flash_consume(): array
{
    $msgs = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return is_array($msgs) ? $msgs : [];
}

// ----------------------------------------------------------------------------
// Configurações do banco
// ----------------------------------------------------------------------------
/**
 * @return array<string, string>
 */
function get_all_configs(bool $refresh = false): array
{
    static $cache = null;
    if ($cache !== null && !$refresh) {
        return $cache;
    }
    $cache = [];
    if (!sgt_is_installed()) {
        return $cache;
    }
    try {
        $stmt = db()->query('SELECT chave, valor FROM configuracoes');
        foreach ($stmt->fetchAll() as $row) {
            $cache[(string)$row['chave']] = (string)($row['valor'] ?? '');
        }
    } catch (Throwable) {
        $cache = [];
    }
    return $cache;
}

function get_config(string $chave, string $default = ''): string
{
    $all = get_all_configs();
    return array_key_exists($chave, $all) && $all[$chave] !== '' ? $all[$chave] : $default;
}

function set_config(string $chave, string $valor, ?string $descricao = null): void
{
    $sql = 'INSERT INTO configuracoes (chave, valor, descricao) VALUES (:c, :v, :d)
            ON DUPLICATE KEY UPDATE valor = VALUES(valor)';
    $stmt = db()->prepare($sql);
    $stmt->execute([
        ':c' => $chave,
        ':v' => $valor,
        ':d' => $descricao ?? $chave,
    ]);
    get_all_configs(true);
}

// ----------------------------------------------------------------------------
// Logs de Auditoria
// ----------------------------------------------------------------------------
function audit_log(string $modulo, string $acao, ?int $registroId = null, ?string $detalhes = null, ?int $usuarioId = null, ?string $usuarioNome = null): void
{
    if (!sgt_is_installed()) {
        return;
    }
    try {
        if ($usuarioId === null && !empty($_SESSION['user_id'])) {
            $usuarioId = (int)$_SESSION['user_id'];
        }
        if ($usuarioNome === null && !empty($_SESSION['user_nome'])) {
            $usuarioNome = (string)$_SESSION['user_nome'];
        }
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250);
        $stmt = db()->prepare(
            'INSERT INTO logs_auditoria (usuario_id, usuario_nome, modulo, acao, registro_id, detalhes, ip_address, user_agent)
             VALUES (:uid, :unome, :mod, :acao, :rid, :det, :ip, :ua)'
        );
        $stmt->execute([
            ':uid'   => $usuarioId,
            ':unome' => $usuarioNome,
            ':mod'   => substr($modulo, 0, 60),
            ':acao'  => substr($acao, 0, 80),
            ':rid'   => $registroId,
            ':det'   => $detalhes,
            ':ip'    => client_ip(),
            ':ua'    => $ua,
        ]);
    } catch (Throwable) {
        // Nunca interromper fluxo principal caso a gravação de log falhe por concorrência
    }
}

// ----------------------------------------------------------------------------
// Validação e Formatação
// ----------------------------------------------------------------------------
function format_date(?string $date): string
{
    if (!$date) {
        return '—';
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', substr($date, 0, 10));
    return $dt ? $dt->format('d/m/Y') : e($date);
}

function format_datetime(?string $dtStr): string
{
    if (!$dtStr) {
        return '—';
    }
    try {
        $dt = new DateTimeImmutable($dtStr);
        return $dt->format('d/m/Y H:i');
    } catch (Throwable) {
        return e($dtStr);
    }
}

function format_time(?string $timeStr): string
{
    if (!$timeStr) {
        return '—';
    }
    return substr($timeStr, 0, 5);
}

function sanitize_coord(mixed $val, float $min, float $max): ?float
{
    if ($val === null || $val === '') {
        return null;
    }
    $str = str_replace(',', '.', trim((string)$val));
    if (!is_numeric($str)) {
        return null;
    }
    $num = (float)$str;
    if ($num < $min || $num > $max) {
        return null;
    }
    return round($num, 7);
}

function sanitize_date(?string $val): ?string
{
    if (!$val) {
        return null;
    }
    $val = trim($val);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $val);
    return ($dt && $dt->format('Y-m-d') === $val) ? $val : null;
}

function sanitize_time(?string $val): ?string
{
    if (!$val) {
        return null;
    }
    $val = trim($val);
    if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $val)) {
        return strlen($val) === 5 ? $val . ':00' : $val;
    }
    return null;
}

function sanitize_hex_color(?string $val, string $default = '#0D7C66'): string
{
    if ($val && preg_match('/^#[0-9A-Fa-f]{6}$/', trim($val))) {
        return strtoupper(trim($val));
    }
    return $default;
}

/**
 * Gera identificador único sequencial anual de demanda (ex: DEM-2026-0001).
 */
function generate_demanda_identificador(): string
{
    $year = date('Y');
    $prefix = "DEM-{$year}-";
    $stmt = db()->prepare("SELECT identificador FROM demandas WHERE identificador LIKE :p ORDER BY id DESC LIMIT 1");
    $stmt->execute([':p' => $prefix . '%']);
    $last = $stmt->fetchColumn();
    $seq = 1;
    if (is_string($last) && preg_match('/(\d+)$/', $last, $m)) {
        $seq = ((int)$m[1]) + 1;
    }
    return sprintf('%s%04d', $prefix, $seq);
}

/**
 * @return array<string, array{label: string, badge: string, color: string}>
 */
function demanda_statuses(): array
{
    return [
        'nova'              => ['label' => 'Nova',              'badge' => 'primary',   'color' => '#2563EB'],
        'em_analise'        => ['label' => 'Em análise',        'badge' => 'info',      'color' => '#0891B2'],
        'encaminhada'       => ['label' => 'Encaminhada',       'badge' => 'warning',   'color' => '#D97706'],
        'em_acompanhamento' => ['label' => 'Em acompanhamento', 'badge' => 'indigo',    'color' => '#4F46E5'],
        'concluida'         => ['label' => 'Concluída',         'badge' => 'success',   'color' => '#16A34A'],
        'arquivada'         => ['label' => 'Arquivada',         'badge' => 'secondary', 'color' => '#64748B'],
    ];
}

function demanda_status_badge(string $status): string
{
    $all = demanda_statuses();
    $meta = $all[$status] ?? ['label' => $status, 'badge' => 'secondary', 'color' => '#64748B'];
    return '<span class="badge badge-soft-' . e($meta['badge']) . '">' . e($meta['label']) . '</span>';
}

/**
 * @return array<string, array{label: string, badge: string, color: string}>
 */
function agenda_tipos(): array
{
    return [
        'visita'      => ['label' => 'Visita',      'badge' => 'teal',      'color' => '#0D7C66'],
        'reuniao'     => ['label' => 'Reunião',     'badge' => 'primary',   'color' => '#1D4ED8'],
        'evento'      => ['label' => 'Evento',      'badge' => 'warning',   'color' => '#D97706'],
        'atividade'   => ['label' => 'Atividade',   'badge' => 'info',      'color' => '#0891B2'],
        'compromisso' => ['label' => 'Compromisso', 'badge' => 'indigo',    'color' => '#4F46E5'],
    ];
}

/**
 * @return array<string, string>
 */
function lgpd_bases_legais(): array
{
    return [
        'consentimento'      => 'Consentimento do titular (Art. 7º, I)',
        'obrigacao_legal'    => 'Cumprimento de obrigação legal ou regulatória (Art. 7º, II)',
        'politicas_publicas' => 'Execução de políticas públicas (Art. 7º, III)',
        'exercicio_direitos' => 'Exercício regular de direitos (Art. 7º, VI)',
        'legitimo_interesse' => 'Legítimo interesse documentado (Art. 7º, IX)',
    ];
}

/**
 * @return array<string, string>
 */
function perfis_disponiveis(): array
{
    return [
        'administrador' => 'Administrador',
        'coordenador'   => 'Coordenador',
        'operador'      => 'Operador',
        'consulta'      => 'Consulta',
    ];
}

function perfil_label(string $perfil): string
{
    $all = perfis_disponiveis();
    return $all[$perfil] ?? ucfirst($perfil);
}

/**
 * Protege nomes pessoais em relatórios gerenciais (LGPD: minimização).
 * Exibe primeiro nome e iniciais dos sobrenomes (ex: "Maria S. O.").
 */
function mask_personal_name(?string $nome): string
{
    if (!$nome || trim($nome) === '') {
        return 'Não informado';
    }
    $parts = preg_split('/\s+/', trim($nome));
    if (!$parts || count($parts) === 1) {
        return $parts[0] ?? 'Não informado';
    }
    $first = array_shift($parts);
    $initials = [];
    foreach ($parts as $p) {
        if (mb_strlen($p, 'UTF-8') > 2) {
            $initials[] = mb_strtoupper(mb_substr($p, 0, 1, 'UTF-8'), 'UTF-8') . '.';
        }
    }
    return trim($first . ' ' . implode(' ', $initials));
}

/**
 * Lista tipos padrão de atividade de campo.
 * @return array<int, string>
 */
function visita_tipos_atividade(): array
{
    return [
        'Visita técnica',
        'Vistoria de campo',
        'Reunião comunitária',
        'Acompanhamento de serviço',
        'Atendimento institucional',
        'Levantamento territorial',
        'Evento institucional',
        'Outro',
    ];
}

/**
 * Lista tipos padrão de localidade.
 * @return array<int, string>
 */
function localidade_tipos(): array
{
    return [
        'Unidade de Saúde',
        'EMEF',
        'CMEI',
        'Escola / Educação',
        'Praça',
        'Parque / Área Ambiental',
        'Equipamento Esportivo',
        'Assistência Social',
        'Associação Comunitária',
        'Equipamento Público',
        'Ponto de Mobilidade',
        'Via / Ponto Crítico',
        'Outro',
    ];
}

/**
 * Gera código sequencial anual de proposta (ex: PROP-2026-0001).
 */
function generate_proposta_codigo(): string
{
    $year = date('Y');
    $prefix = "PROP-{$year}-";
    $stmt = db()->prepare("SELECT codigo FROM propostas WHERE codigo LIKE :p ORDER BY id DESC LIMIT 1");
    $stmt->execute([':p' => $prefix . '%']);
    $last = $stmt->fetchColumn();
    $seq = 1;
    if (is_string($last) && preg_match('/(\d+)$/', $last, $m)) {
        $seq = ((int)$m[1]) + 1;
    }
    return sprintf('%s%04d', $prefix, $seq);
}

/**
 * @return array<string, array{label: string, icon: string, color: string}>
 */
function redes_sociais_meta(): array
{
    return [
        'instagram' => ['label' => 'Instagram Feed/Carrossel', 'icon' => 'bi-instagram',  'color' => '#E1306C'],
        'reels'     => ['label' => 'Instagram Reels',          'icon' => 'bi-film',       'color' => '#C13584'],
        'tiktok'    => ['label' => 'TikTok',                   'icon' => 'bi-tiktok',     'color' => '#111827'],
        'whatsapp'  => ['label' => 'Canal / Lista WhatsApp',   'icon' => 'bi-whatsapp',   'color' => '#16A34A'],
        'youtube'   => ['label' => 'YouTube / Shorts',         'icon' => 'bi-youtube',    'color' => '#DC2626'],
        'facebook'  => ['label' => 'Facebook',                 'icon' => 'bi-facebook',   'color' => '#1D4ED8'],
        'outro'     => ['label' => 'Outro canal',              'icon' => 'bi-share',      'color' => '#475569'],
    ];
}

/**
 * @return array<int, string>
 */
function comunicacao_pilares(): array
{
    return [
        'Diagnóstico de Bairro',
        'Prestação de Contas',
        'Agenda na Rua',
        'Proposta Temática',
        'Valorização Local',
        'Institucional',
    ];
}

/**
 * @return array<int, string>
 */
function comunicacao_formatos(): array
{
    return [
        'Reels / Vídeo curto (45-60s)',
        'Carrossel (5-7 slides)',
        'Card / Foto',
        'Stories + Caixinha',
        'Canal WhatsApp (Opt-in)',
        'Vídeo longo / Entrevista',
        'Nota / Texto',
    ];
}

/**
 * @return array<string, array{label: string, badge: string}>
 */
function comunicacao_statuses(): array
{
    return [
        'ideia'     => ['label' => 'Ideia',      'badge' => 'secondary'],
        'roteiro'   => ['label' => 'Roteiro',    'badge' => 'info'],
        'gravacao'  => ['label' => 'Gravação',   'badge' => 'warning'],
        'edicao'    => ['label' => 'Em edição',  'badge' => 'indigo'],
        'agendado'  => ['label' => 'Agendado',   'badge' => 'primary'],
        'publicado' => ['label' => 'Publicado',  'badge' => 'success'],
        'arquivado' => ['label' => 'Arquivado',  'badge' => 'secondary'],
    ];
}

/**
 * @return array<string, array{label: string, badge: string}>
 */
function proposta_statuses(): array
{
    return [
        'rascunho'    => ['label' => 'Rascunho',    'badge' => 'secondary'],
        'em_consulta' => ['label' => 'Em consulta', 'badge' => 'warning'],
        'validada'    => ['label' => 'Validada',    'badge' => 'teal'],
        'publicada'   => ['label' => 'Publicada',   'badge' => 'success'],
    ];
}

/**
 * @return array<int, string>
 */
function voluntario_areas(): array
{
    return [
        'Apoio em reuniões',
        'Escuta comunitária',
        'Comunicação e redes',
        'Logística e eventos',
        'Apoio técnico/temático',
        'Mobilização de bairro',
    ];
}

/**
 * @return array<int, string>
 */
function voluntario_disponibilidades(): array
{
    return [
        'Manhã',
        'Tarde',
        'Noite',
        'Fins de semana',
        'Flexível',
    ];
}
