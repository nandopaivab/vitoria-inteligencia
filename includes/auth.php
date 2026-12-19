<?php
declare(strict_types=1);

/**
 * Autenticação segura, controle de sessão e proteção contra força bruta.
 */

/**
 * Retorna os dados atualizados do usuário autenticado ou null.
 *
 * @return array<string, mixed>|null
 */
function current_user(bool $refresh = false): ?array
{
    static $cached = false;

    if ($cached !== false && !$refresh) {
        return $cached;
    }

    if (empty($_SESSION['user_id']) || !sgt_is_installed()) {
        $cached = null;
        return null;
    }

    try {
        $stmt = db()->prepare(
            'SELECT id, nome, email, cargo, telefone, perfil, ativo, ultimo_acesso
             FROM usuarios WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => (int)$_SESSION['user_id']]);
        $user = $stmt->fetch();

        if (!$user || (int)$user['ativo'] !== 1) {
            $cached = null;
            return null;
        }

        $_SESSION['user_nome']   = $user['nome'];
        $_SESSION['user_perfil'] = $user['perfil'];
        $cached = $user;
        return $cached;
    } catch (Throwable) {
        $cached = null;
        return null;
    }
}

/**
 * Exige autenticação válida. Nenhuma página administrativa ou API privada
 * pode ser acessada sem sessão ativa.
 *
 * @return array<string, mixed>
 */
function require_auth(): array
{
    if (!sgt_is_installed()) {
        if (is_api_request()) {
            json_response(['ok' => false, 'erro' => 'Sistema não instalado.'], 503);
        }
        redirect('install/index.php');
    }

    // Impedir cache de páginas autenticadas no navegador
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }

    // Verificar expiração por inatividade
    $timeoutMin = max(5, (int)get_config('sessao_timeout_minutos', '60'));
    if (!empty($_SESSION['last_activity']) && (time() - (int)$_SESSION['last_activity']) > ($timeoutMin * 60)) {
        logout_user(false);
        if (is_api_request()) {
            json_response(['ok' => false, 'erro' => 'Sessão expirada por inatividade.'], 401);
        }
        flash_set('warning', 'Sua sessão expirou por inatividade. Faça login novamente.');
        redirect('login.php');
    }

    // Validação básica de User-Agent para mitigação de sequestro de sessão
    $currentUaHash = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if (!empty($_SESSION['ua_hash']) && !hash_equals((string)$_SESSION['ua_hash'], $currentUaHash)) {
        logout_user(false);
        if (is_api_request()) {
            json_response(['ok' => false, 'erro' => 'Sessão inválida. Faça login novamente.'], 401);
        }
        redirect('login.php');
    }

    $user = current_user();
    if ($user === null) {
        if (is_api_request()) {
            json_response(['ok' => false, 'erro' => 'Autenticação obrigatória.'], 401);
        }
        $_SESSION['redirect_after_login'] = (string)($_SERVER['REQUEST_URI'] ?? '');
        redirect('login.php');
    }

    $_SESSION['last_activity'] = time();
    return $user;
}

/**
 * Verifica se há bloqueio temporário por excesso de tentativas de login.
 */
function is_login_rate_limited(string $email): bool
{
    $maxAttempts = max(3, (int)get_config('login_max_tentativas', '5'));
    $ip = client_ip();
    $window = date('Y-m-d H:i:s', time() - 900); // 15 minutos

    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_tentativas
         WHERE sucesso = 0 AND criado_em >= :win AND (email = :email OR ip_address = :ip)'
    );
    $stmt->execute([
        ':win'   => $window,
        ':email' => mb_strtolower(trim($email), 'UTF-8'),
        ':ip'    => $ip,
    ]);

    return ((int)$stmt->fetchColumn()) >= $maxAttempts;
}

function record_login_attempt(string $email, bool $success): void
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO login_tentativas (email, ip_address, sucesso) VALUES (:email, :ip, :ok)'
        );
        $stmt->execute([
            ':email' => mb_strtolower(trim($email), 'UTF-8'),
            ':ip'    => client_ip(),
            ':ok'    => $success ? 1 : 0,
        ]);
    } catch (Throwable) {
        // Ignorar falha auxiliar
    }
}

/**
 * Realiza autenticação com password_verify e regeneração de ID de sessão.
 *
 * @return array{ok: bool, erro?: string, user?: array<string, mixed>}
 */
function attempt_login(string $email, string $password): array
{
    $emailNorm = mb_strtolower(trim($email), 'UTF-8');

    if ($emailNorm === '' || $password === '') {
        return ['ok' => false, 'erro' => 'Informe e-mail e senha.'];
    }

    if (is_login_rate_limited($emailNorm)) {
        audit_log('autenticacao', 'login_bloqueado', null, "Excesso de tentativas para {$emailNorm}");
        return ['ok' => false, 'erro' => 'Muitas tentativas inválidas. Aguarde 15 minutos antes de tentar novamente.'];
    }

    $stmt = db()->prepare(
        'SELECT id, nome, email, senha_hash, cargo, perfil, ativo
         FROM usuarios WHERE LOWER(email) = :email LIMIT 1'
    );
    $stmt->execute([':email' => $emailNorm]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string)$user['senha_hash'])) {
        record_login_attempt($emailNorm, false);
        audit_log('autenticacao', 'login_falha', $user ? (int)$user['id'] : null, "Credenciais inválidas para {$emailNorm}");
        return ['ok' => false, 'erro' => 'E-mail ou senha inválidos.'];
    }

    if ((int)$user['ativo'] !== 1) {
        record_login_attempt($emailNorm, false);
        audit_log('autenticacao', 'login_inativo', (int)$user['id'], "Tentativa de login em conta desativada: {$emailNorm}");
        return ['ok' => false, 'erro' => 'Usuário desativado. Contate o administrador do sistema.'];
    }

    // Rehash transparente se o algoritmo padrão do PHP tiver evoluído
    if (password_needs_rehash((string)$user['senha_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        db()->prepare('UPDATE usuarios SET senha_hash = :h WHERE id = :id')
            ->execute([':h' => $newHash, ':id' => (int)$user['id']]);
    }

    record_login_attempt($emailNorm, true);

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    $_SESSION['user_id']       = (int)$user['id'];
    $_SESSION['user_nome']     = (string)$user['nome'];
    $_SESSION['user_perfil']   = (string)$user['perfil'];
    $_SESSION['last_activity'] = time();
    $_SESSION['ua_hash']       = hash('sha256', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
    $_SESSION['_csrf_token']   = bin2hex(random_bytes(32));

    db()->prepare('UPDATE usuarios SET ultimo_acesso = NOW() WHERE id = :id')
        ->execute([':id' => (int)$user['id']]);

    audit_log('autenticacao', 'login_sucesso', (int)$user['id'], 'Acesso realizado com sucesso', (int)$user['id'], (string)$user['nome']);

    return ['ok' => true, 'user' => $user];
}

function logout_user(bool $log = true): void
{
    if ($log && !empty($_SESSION['user_id'])) {
        audit_log('autenticacao', 'logout', (int)$_SESSION['user_id'], 'Sessão encerrada pelo usuário');
    }

    $_SESSION = [];
    if (ini_get('session.use_cookies') && session_status() === PHP_SESSION_ACTIVE) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}
