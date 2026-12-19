<?php
declare(strict_types=1);

/**
 * Controle granular de permissões por perfil e módulo (RBAC).
 */

/**
 * Definição oficial dos módulos do sistema para matriz de permissões e menu.
 *
 * @return array<string, array{label: string, icon: string, path: string}>
 */
function system_modules(): array
{
    return [
        'dashboard'     => ['label' => 'Dashboard',                'icon' => 'bi-speedometer2',    'path' => 'admin/dashboard.php'],
        'mapa'          => ['label' => 'Mapa territorial',         'icon' => 'bi-map',             'path' => 'admin/mapa.php'],
        'bairros'       => ['label' => 'Bairros',                  'icon' => 'bi-signpost-2',      'path' => 'admin/bairros.php'],
        'localidades'   => ['label' => 'Localidades',              'icon' => 'bi-geo-alt',         'path' => 'admin/localidades.php'],
        'visitas'       => ['label' => 'Visitas e atividades',     'icon' => 'bi-clipboard-check', 'path' => 'admin/visitas.php'],
        'demandas'      => ['label' => 'Demandas comunitárias',    'icon' => 'bi-inboxes',         'path' => 'admin/demandas.php'],
        'agenda'        => ['label' => 'Agenda',                   'icon' => 'bi-calendar3',       'path' => 'admin/agenda.php'],
        'cobertura'     => ['label' => 'Cobertura e metas',        'icon' => 'bi-bullseye',        'path' => 'admin/cobertura.php'],
        'comunicacao'   => ['label' => 'Comunicação e redes',      'icon' => 'bi-megaphone',       'path' => 'admin/comunicacao.php'],
        'propostas'     => ['label' => 'Plano de propostas',       'icon' => 'bi-journal-text',    'path' => 'admin/propostas.php'],
        'voluntarios'   => ['label' => 'Voluntários (LGPD)',       'icon' => 'bi-person-hearts',   'path' => 'admin/voluntarios.php'],
        'equipe'        => ['label' => 'Equipe e usuários',        'icon' => 'bi-people',          'path' => 'admin/equipe.php'],
        'contatos'      => ['label' => 'Contatos administrativos', 'icon' => 'bi-person-vcard',    'path' => 'admin/contatos.php'],
        'relatorios'    => ['label' => 'Relatórios',               'icon' => 'bi-file-earmark-bar-graph', 'path' => 'admin/relatorios.php'],
        'configuracoes' => ['label' => 'Configurações',            'icon' => 'bi-gear',            'path' => 'admin/configuracoes.php'],
    ];
}

/**
 * Carrega matriz de permissões do perfil informado (cacheada por requisição).
 *
 * @return array<string, array<string, bool>>
 */
function load_profile_permissions(string $perfil, bool $refresh = false): array
{
    static $cache = [];

    if (!$refresh && isset($cache[$perfil])) {
        return $cache[$perfil];
    }

    $matrix = [];
    if (sgt_is_installed()) {
        $stmt = db()->prepare(
            'SELECT modulo, pode_ver, pode_criar, pode_editar, pode_excluir, pode_exportar
             FROM perfil_permissoes WHERE perfil = :p'
        );
        $stmt->execute([':p' => $perfil]);
        foreach ($stmt->fetchAll() as $row) {
            $matrix[(string)$row['modulo']] = [
                'ver'      => (bool)$row['pode_ver'],
                'criar'    => (bool)$row['pode_criar'],
                'editar'   => (bool)$row['pode_editar'],
                'excluir'  => (bool)$row['pode_excluir'],
                'exportar' => (bool)$row['pode_exportar'],
            ];
        }
    }

    $cache[$perfil] = $matrix;
    return $matrix;
}

/**
 * Verifica se o usuário atual (ou perfil específico) possui permissão no módulo e ação.
 * Ações válidas: ver, criar, editar, excluir, exportar.
 */
function has_permission(string $modulo, string $acao = 'ver', ?string $perfilOverride = null): bool
{
    $perfil = $perfilOverride;
    if ($perfil === null) {
        $user = current_user();
        if ($user === null) {
            return false;
        }
        $perfil = (string)$user['perfil'];
    }

    // Salvaguarda: administrador sempre mantém acesso a equipe e configurações para evitar auto-bloqueio
    if ($perfil === 'administrador' && in_array($modulo, ['equipe', 'configuracoes', 'dashboard'], true)) {
        return true;
    }

    $matrix = load_profile_permissions($perfil);
    return (bool)($matrix[$modulo][$acao] ?? false);
}

/**
 * Garante autenticação e permissão no módulo/ação solicitados.
 *
 * @return array<string, mixed> Usuário autenticado
 */
function require_permission(string $modulo, string $acao = 'ver'): array
{
    $user = require_auth();

    if (!has_permission($modulo, $acao, (string)$user['perfil'])) {
        audit_log($modulo, 'acesso_negado', null, "Tentativa sem permissão ({$acao})");

        if (is_api_request()) {
            json_response(['ok' => false, 'erro' => 'Você não possui permissão para realizar esta operação.'], 403);
        }

        http_response_code(403);
        $pageTitle = 'Acesso Restrito';
        $activeMenu = '';
        include SGT_ROOT . '/includes/header.php';
        echo '<div class="container-fluid py-5"><div class="card border-0 shadow-sm mx-auto" style="max-width:560px;"><div class="card-body text-center p-5">';
        echo '<div class="display-5 text-danger mb-3"><i class="bi bi-shield-lock"></i></div>';
        echo '<h4 class="fw-bold mb-2">Acesso Restrito</h4>';
        echo '<p class="text-muted mb-4">Seu perfil (<strong>' . e(perfil_label((string)$user['perfil'])) . '</strong>) não possui permissão para acessar este recurso.</p>';
        echo '<a href="' . e(url('admin/dashboard.php')) . '" class="btn btn-primary"><i class="bi bi-arrow-left me-1"></i>Voltar ao Dashboard</a>';
        echo '</div></div></div>';
        include SGT_ROOT . '/includes/footer.php';
        exit;
    }

    return $user;
}
