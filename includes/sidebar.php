<?php
declare(strict_types=1);

/**
 * Menu lateral institucional com exibição condicionada às permissões do usuário.
 */

$sistemaShort = 'SGT Territorial';
$municipioLabel = get_config('municipio_nome', 'Vitória') . '/' . get_config('municipio_uf', 'ES');
$activeMenu = $activeMenu ?? '';

$navLink = static function (string $key, string $label, string $icon, string $href, string $extraClass = '') use ($activeMenu): string {
    $isActive = ($activeMenu === $key) ? ' active' : '';
    return '<a href="' . e(url($href)) . '" class="sgt-nav-link' . $isActive . ' ' . $extraClass . '">'
        . '<i class="bi ' . e($icon) . '"></i><span>' . e($label) . '</span></a>';
};
?>
<aside class="sgt-sidebar" id="sgtSidebar" aria-label="Menu principal">
    <a href="<?= e(url('admin/dashboard.php')) ?>" class="sgt-sidebar-brand">
        <img src="<?= e(url('assets/img/logo.svg')) ?>" alt="SGT" width="36" height="36">
        <div class="min-w-0">
            <div class="fw-bold text-white lh-sm text-truncate" style="font-size: 0.95rem;"><?= e($sistemaShort) ?></div>
            <div class="text-white-50 text-truncate" style="font-size: 0.72rem;"><?= e($municipioLabel) ?></div>
        </div>
    </a>

    <nav class="sgt-sidebar-nav">
        <div class="sgt-nav-section">Visão Geral</div>
        <?php if (has_permission('dashboard', 'ver')): ?>
            <?= $navLink('dashboard', 'Dashboard', 'bi-speedometer2', 'admin/dashboard.php') ?>
        <?php endif; ?>
        <?php if (has_permission('mapa', 'ver')): ?>
            <?= $navLink('mapa', 'Mapa territorial', 'bi-map', 'admin/mapa.php') ?>
        <?php endif; ?>

        <?php if (has_permission('bairros', 'ver') || has_permission('localidades', 'ver') || has_permission('visitas', 'ver') || has_permission('demandas', 'ver') || has_permission('agenda', 'ver')): ?>
        <div class="sgt-nav-section">Gestão Territorial</div>
        <?php endif; ?>

        <?php if (has_permission('bairros', 'ver')): ?>
            <?= $navLink('bairros', 'Bairros', 'bi-signpost-2', 'admin/bairros.php') ?>
        <?php endif; ?>
        <?php if (has_permission('localidades', 'ver')): ?>
            <?= $navLink('localidades', 'Localidades', 'bi-geo-alt', 'admin/localidades.php') ?>
        <?php endif; ?>
        <?php if (has_permission('visitas', 'ver')): ?>
            <?= $navLink('visitas', 'Visitas e atividades', 'bi-clipboard-check', 'admin/visitas.php') ?>
        <?php endif; ?>
        <?php if (has_permission('demandas', 'ver')): ?>
            <?= $navLink('demandas', 'Demandas comunitárias', 'bi-inboxes', 'admin/demandas.php') ?>
        <?php endif; ?>
        <?php if (has_permission('agenda', 'ver')): ?>
            <?= $navLink('agenda', 'Agenda', 'bi-calendar3', 'admin/agenda.php') ?>
        <?php endif; ?>

        <?php if (has_permission('cobertura', 'ver') || has_permission('comunicacao', 'ver') || has_permission('propostas', 'ver') || has_permission('voluntarios', 'ver')): ?>
        <div class="sgt-nav-section">Estratégia &amp; Comunicação</div>
        <?php endif; ?>

        <?php if (has_permission('cobertura', 'ver')): ?>
            <?= $navLink('cobertura', 'Cobertura e metas', 'bi-bullseye', 'admin/cobertura.php') ?>
        <?php endif; ?>
        <?php if (has_permission('comunicacao', 'ver')): ?>
            <?= $navLink('comunicacao', 'Comunicação e redes', 'bi-megaphone', 'admin/comunicacao.php') ?>
        <?php endif; ?>
        <?php if (has_permission('propostas', 'ver')): ?>
            <?= $navLink('propostas', 'Plano de propostas', 'bi-journal-text', 'admin/propostas.php') ?>
        <?php endif; ?>
        <?php if (has_permission('voluntarios', 'ver')): ?>
            <?= $navLink('voluntarios', 'Voluntários', 'bi-person-hearts', 'admin/voluntarios.php') ?>
        <?php endif; ?>

        <?php if (has_permission('equipe', 'ver') || has_permission('contatos', 'ver') || has_permission('relatorios', 'ver') || has_permission('configuracoes', 'ver')): ?>
        <div class="sgt-nav-section">Administração</div>
        <?php endif; ?>

        <?php if (has_permission('equipe', 'ver')): ?>
            <?= $navLink('equipe', 'Equipe e usuários', 'bi-people', 'admin/equipe.php') ?>
        <?php endif; ?>
        <?php if (has_permission('contatos', 'ver')): ?>
            <?= $navLink('contatos', 'Contatos administrativos', 'bi-person-vcard', 'admin/contatos.php') ?>
        <?php endif; ?>
        <?php if (has_permission('relatorios', 'ver')): ?>
            <?= $navLink('relatorios', 'Relatórios', 'bi-file-earmark-bar-graph', 'admin/relatorios.php') ?>
        <?php endif; ?>
        <?php if (has_permission('configuracoes', 'ver')): ?>
            <?= $navLink('configuracoes', 'Configurações', 'bi-gear', 'admin/configuracoes.php') ?>
        <?php endif; ?>
    </nav>

    <div class="sgt-sidebar-footer">
        <div class="d-flex align-items-center justify-content-between">
            <span>Plataforma Privada</span>
            <span class="badge bg-white bg-opacity-10 text-white-50">v1.0</span>
        </div>
    </div>
</aside>
