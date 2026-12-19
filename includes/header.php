<?php
declare(strict_types=1);

/**
 * Cabeçalho institucional do painel administrativo.
 * Requer que a página já tenha executado bootstrap.php e require_auth()/require_permission().
 */

$currentUser = current_user();
$sistemaNome = get_config('sistema_nome', 'SGT — Gestão Territorial e Administrativa');
$municipio   = get_config('municipio_nome', 'Vitória') . '/' . get_config('municipio_uf', 'ES');
$pageTitle   = $pageTitle ?? 'Painel';
$activeMenu  = $activeMenu ?? '';
$extraHead   = $extraHead ?? '';
$flashes     = flash_consume();
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> — <?= e($sistemaNome) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/favicon.svg')) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
    <?= $extraHead ?>
    <script>
        window.SGT = {
            baseUrl: <?= json_encode(rtrim(app_base_path(), '/'), JSON_UNESCAPED_SLASHES) ?>,
            csrfToken: <?= json_encode(csrf_token(), JSON_UNESCAPED_SLASHES) ?>,
            defaultLat: <?= json_encode((float)get_config('mapa_lat_padrao', '-20.3155')) ?>,
            defaultLng: <?= json_encode((float)get_config('mapa_lng_padrao', '-40.3128')) ?>,
            defaultZoom: <?= json_encode((int)get_config('mapa_zoom_padrao', '13')) ?>
        };
    </script>
</head>
<body>
<div class="sgt-layout">
    <?php include SGT_ROOT . '/includes/sidebar.php'; ?>
    <div class="sgt-sidebar-backdrop" id="sgtSidebarBackdrop"></div>

    <div class="sgt-main">
        <header class="sgt-topbar">
            <div class="d-flex align-items-center gap-3 min-w-0">
                <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button" id="sgtSidebarToggle" aria-label="Abrir menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div class="min-w-0">
                    <h1 class="h6 fw-bold text-navy mb-0 text-truncate"><?= e($pageTitle) ?></h1>
                    <div class="small text-muted d-none d-sm-block">
                        <i class="bi bi-geo-alt-fill text-teal me-1"></i><?= e($municipio) ?>
                    </div>
                </div>
            </div>

            <?php if ($currentUser !== null): ?>
            <div class="d-flex align-items-center gap-3">
                <div class="text-end d-none md-block d-md-block">
                    <div class="fw-semibold small text-navy lh-sm"><?= e($currentUser['nome']) ?></div>
                    <div class="small text-muted lh-sm" style="font-size: 0.74rem;">
                        <span class="badge badge-soft-teal"><?= e(perfil_label((string)$currentUser['perfil'])) ?></span>
                    </div>
                </div>
                <form method="post" action="<?= e(url('logout.php')) ?>" class="m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline-secondary btn-sm" title="Encerrar sessão">
                        <i class="bi bi-box-arrow-right me-1"></i><span class="d-none d-sm-inline">Sair</span>
                    </button>
                </form>
            </div>
            <?php endif; ?>
        </header>

        <main class="sgt-content">
            <?php foreach ($flashes as $fl): ?>
                <div class="alert alert-<?= e($fl['type']) ?> alert-dismissible fade show shadow-sm border-0" role="alert">
                    <?= e($fl['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>
                </div>
            <?php endforeach; ?>
