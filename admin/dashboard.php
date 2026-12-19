<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_permission('dashboard', 'ver');

$pdo = db();
$hoje = date('Y-m-d');

// ----------------------------------------------------------------------------
// Indicadores reais diretamente do banco de dados
// ----------------------------------------------------------------------------
$kpi = [
    'bairros'                  => (int)$pdo->query('SELECT COUNT(*) FROM bairros WHERE ativo = 1')->fetchColumn(),
    'localidades'              => (int)$pdo->query('SELECT COUNT(*) FROM localidades WHERE ativo = 1')->fetchColumn(),
    'localidades_com_ativ'     => (int)$pdo->query(
        "SELECT COUNT(DISTINCT loc_id) FROM (
            SELECT localidade_id AS loc_id FROM visitas WHERE localidade_id IS NOT NULL
            UNION
            SELECT localidade_id AS loc_id FROM agenda_eventos WHERE localidade_id IS NOT NULL AND status <> 'cancelado'
        ) t"
    )->fetchColumn(),
    'visitas_realizadas'       => (int)$pdo->query("SELECT COUNT(*) FROM visitas WHERE status = 'realizada'")->fetchColumn(),
    'demandas_total'           => (int)$pdo->query('SELECT COUNT(*) FROM demandas')->fetchColumn(),
    'demandas_pendentes'       => (int)$pdo->query("SELECT COUNT(*) FROM demandas WHERE status IN ('nova','em_analise','encaminhada','em_acompanhamento')")->fetchColumn(),
    'demandas_concluidas'      => (int)$pdo->query("SELECT COUNT(*) FROM demandas WHERE status = 'concluida'")->fetchColumn(),
    'proximas_atividades'      => 0,
];

$stmtProxCount = $pdo->prepare(
    "SELECT (
        (SELECT COUNT(*) FROM agenda_eventos WHERE data_inicio >= :h1 AND status IN ('agendado','confirmado')) +
        (SELECT COUNT(*) FROM visitas WHERE data_visita >= :h2 AND status = 'agendada')
    )"
);
$stmtProxCount->execute([':h1' => $hoje, ':h2' => $hoje]);
$kpi['proximas_atividades'] = (int)$stmtProxCount->fetchColumn();

// ----------------------------------------------------------------------------
// Evolução mensal (últimos 6 meses reais)
// ----------------------------------------------------------------------------
$mesesLabels = [];
$mesesChaves = [];
$mesesPt = [
    '01' => 'Jan', '02' => 'Fev', '03' => 'Mar', '04' => 'Abr',
    '05' => 'Mai', '06' => 'Jun', '07' => 'Jul', '08' => 'Ago',
    '09' => 'Set', '10' => 'Out', '11' => 'Nov', '12' => 'Dez',
];
$now = new DateTimeImmutable('first day of this month');
for ($i = 5; $i >= 0; $i--) {
    $m = $now->modify("-{$i} months");
    $k = $m->format('Y-m');
    $mesesChaves[] = $k;
    $mesesLabels[] = $mesesPt[$m->format('m')] . '/' . $m->format('y');
}
$inicioJanela = $mesesChaves[0] . '-01';

$visitasPorMes = array_fill_keys($mesesChaves, 0);
$stmtVM = $pdo->prepare(
    "SELECT DATE_FORMAT(data_visita, '%Y-%m') AS ym, COUNT(*) AS total
     FROM visitas WHERE status = 'realizada' AND data_visita >= :ini GROUP BY ym"
);
$stmtVM->execute([':ini' => $inicioJanela]);
foreach ($stmtVM->fetchAll() as $r) {
    if (isset($visitasPorMes[$r['ym']])) {
        $visitasPorMes[$r['ym']] = (int)$r['total'];
    }
}

$demandasPorMes = array_fill_keys($mesesChaves, 0);
$stmtDM = $pdo->prepare(
    "SELECT DATE_FORMAT(data_registro, '%Y-%m') AS ym, COUNT(*) AS total
     FROM demandas WHERE data_registro >= :ini GROUP BY ym"
);
$stmtDM->execute([':ini' => $inicioJanela]);
foreach ($stmtDM->fetchAll() as $r) {
    if (isset($demandasPorMes[$r['ym']])) {
        $demandasPorMes[$r['ym']] = (int)$r['total'];
    }
}

$concluidasPorMes = array_fill_keys($mesesChaves, 0);
$stmtCM = $pdo->prepare(
    "SELECT DATE_FORMAT(COALESCE(concluida_em, atualizado_em), '%Y-%m') AS ym, COUNT(*) AS total
     FROM demandas WHERE status = 'concluida' AND COALESCE(concluida_em, atualizado_em) >= :ini GROUP BY ym"
);
$stmtCM->execute([':ini' => $inicioJanela . ' 00:00:00']);
foreach ($stmtCM->fetchAll() as $r) {
    if (isset($concluidasPorMes[$r['ym']])) {
        $concluidasPorMes[$r['ym']] = (int)$r['total'];
    }
}

// ----------------------------------------------------------------------------
// Distribuição territorial (top 8 bairros com maior movimentação)
// ----------------------------------------------------------------------------
$terrRows = $pdo->query(
    'SELECT b.nome,
            (SELECT COUNT(*) FROM visitas v WHERE v.bairro_id = b.id) AS total_visitas,
            (SELECT COUNT(*) FROM demandas d WHERE d.bairro_id = b.id) AS total_demandas
     FROM bairros b
     WHERE b.ativo = 1
     HAVING (total_visitas + total_demandas) > 0
     ORDER BY (total_visitas + total_demandas) DESC, b.nome ASC
     LIMIT 8'
)->fetchAll();

$terrLabels = array_column($terrRows, 'nome');
$terrVisitas = array_map('intval', array_column($terrRows, 'total_visitas'));
$terrDemandas = array_map('intval', array_column($terrRows, 'total_demandas'));

// ----------------------------------------------------------------------------
// Demandas por status
// ----------------------------------------------------------------------------
$statusMeta = demanda_statuses();
$statusCounts = [];
foreach ($pdo->query('SELECT status, COUNT(*) AS total FROM demandas GROUP BY status')->fetchAll() as $r) {
    $statusCounts[(string)$r['status']] = (int)$r['total'];
}
$statusLabels = [];
$statusValues = [];
$statusColors = [];
foreach ($statusMeta as $key => $meta) {
    $statusLabels[] = $meta['label'];
    $statusValues[] = $statusCounts[$key] ?? 0;
    $statusColors[] = $meta['color'];
}

// ----------------------------------------------------------------------------
// Listas rápidas: Próximas atividades e Últimas demandas
// ----------------------------------------------------------------------------
$stmtProxList = $pdo->prepare(
    "SELECT 'agenda' AS origem, ae.id, ae.titulo, ae.tipo AS subtipo, ae.data_inicio AS data_ev, ae.hora_inicio AS hora_ev,
            b.nome AS bairro_nome, ae.status
     FROM agenda_eventos ae
     LEFT JOIN bairros b ON b.id = ae.bairro_id
     WHERE ae.data_inicio >= :h1 AND ae.status IN ('agendado','confirmado')
     UNION ALL
     SELECT 'visita' AS origem, v.id, v.tipo_atividade AS titulo, 'visita' AS subtipo, v.data_visita AS data_ev, v.horario AS hora_ev,
            b.nome AS bairro_nome, v.status
     FROM visitas v
     LEFT JOIN bairros b ON b.id = v.bairro_id
     WHERE v.data_visita >= :h2 AND v.status = 'agendada'
     ORDER BY data_ev ASC, hora_ev ASC
     LIMIT 6"
);
$stmtProxList->execute([':h1' => $hoje, ':h2' => $hoje]);
$proximasLista = $stmtProxList->fetchAll();

$ultimasDemandas = $pdo->query(
    'SELECT d.id, d.identificador, d.titulo, d.status, d.data_registro,
            b.nome AS bairro_nome, c.nome AS categoria_nome, c.cor_hex
     FROM demandas d
     INNER JOIN bairros b ON b.id = d.bairro_id
     INNER JOIN demanda_categorias c ON c.id = d.categoria_id
     ORDER BY d.criado_em DESC
     LIMIT 6'
)->fetchAll();

$chartPayload = [
    'evolucao' => [
        'labels'     => $mesesLabels,
        'visitas'    => array_values($visitasPorMes),
        'demandas'   => array_values($demandasPorMes),
        'concluidas' => array_values($concluidasPorMes),
    ],
    'territorial' => [
        'labels'   => !empty($terrLabels) ? $terrLabels : ['Sem movimentação registrada'],
        'visitas'  => !empty($terrVisitas) ? $terrVisitas : [0],
        'demandas' => !empty($terrDemandas) ? $terrDemandas : [0],
    ],
    'status' => [
        'labels'  => $statusLabels,
        'valores' => $statusValues,
        'cores'   => $statusColors,
    ],
];

$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>'
    . '<script src="' . e(url('assets/js/dashboard.js')) . '"></script>';

include SGT_ROOT . '/includes/header.php';
?>

<!-- Ações Rápidas -->
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <div>
        <h2 class="h5 fw-bold text-navy mb-0">Painel Gerencial Territorial</h2>
        <p class="text-muted small mb-0">Indicadores consolidados em tempo real a partir da base de dados.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (has_permission('mapa', 'ver')): ?>
            <a href="<?= e(url('admin/mapa.php')) ?>" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-map me-1"></i>Abrir Mapa
            </a>
        <?php endif; ?>
        <?php if (has_permission('visitas', 'criar')): ?>
            <a href="<?= e(url('admin/visitas.php?novo=1')) ?>" class="btn btn-teal btn-sm">
                <i class="bi bi-plus-circle me-1"></i>Registrar Visita
            </a>
        <?php endif; ?>
        <?php if (has_permission('demandas', 'criar')): ?>
            <a href="<?= e(url('admin/demandas.php?novo=1')) ?>" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i>Nova Demanda
            </a>
        <?php endif; ?>
    </div>
</div>

<!-- 8 Indicadores Principais -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between gap-2">
            <div>
                <div class="kpi-label">Bairros cadastrados</div>
                <div class="kpi-value mt-1"><?= $kpi['bairros'] ?></div>
            </div>
            <div class="kpi-icon bg-primary bg-opacity-10 text-primary"><i class="bi bi-signpost-2"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between gap-2">
            <div>
                <div class="kpi-label">Localidades cadastradas</div>
                <div class="kpi-value mt-1"><?= $kpi['localidades'] ?></div>
            </div>
            <div class="kpi-icon" style="background:#E6F4F1;color:#0D7C66;"><i class="bi bi-geo-alt"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between gap-2">
            <div>
                <div class="kpi-label">Localidades c/ atividades</div>
                <div class="kpi-value mt-1"><?= $kpi['localidades_com_ativ'] ?></div>
            </div>
            <div class="kpi-icon bg-info bg-opacity-10 text-info"><i class="bi bi-pin-map"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between gap-2">
            <div>
                <div class="kpi-label">Visitas realizadas</div>
                <div class="kpi-value mt-1"><?= $kpi['visitas_realizadas'] ?></div>
            </div>
            <div class="kpi-icon bg-success bg-opacity-10 text-success"><i class="bi bi-clipboard-check"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between gap-2">
            <div>
                <div class="kpi-label">Demandas cadastradas</div>
                <div class="kpi-value mt-1"><?= $kpi['demandas_total'] ?></div>
            </div>
            <div class="kpi-icon bg-secondary bg-opacity-10 text-secondary"><i class="bi bi-inboxes"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between gap-2">
            <div>
                <div class="kpi-label">Demandas pendentes</div>
                <div class="kpi-value mt-1 text-warning"><?= $kpi['demandas_pendentes'] ?></div>
            </div>
            <div class="kpi-icon bg-warning bg-opacity-10 text-warning"><i class="bi bi-hourglass-split"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between gap-2">
            <div>
                <div class="kpi-label">Demandas concluídas</div>
                <div class="kpi-value mt-1 text-success"><?= $kpi['demandas_concluidas'] ?></div>
            </div>
            <div class="kpi-icon bg-success bg-opacity-10 text-success"><i class="bi bi-check2-circle"></i></div>
        </div>
    </div>
    <div class="col-6 col-md-4 col-xl-3">
        <div class="kpi-card d-flex align-items-center justify-content-between gap-2">
            <div>
                <div class="kpi-label">Próximas atividades</div>
                <div class="kpi-value mt-1"><?= $kpi['proximas_atividades'] ?></div>
            </div>
            <div class="kpi-icon" style="background:#E0E7FF;color:#4338CA;"><i class="bi bi-calendar-event"></i></div>
        </div>
    </div>
</div>

<!-- Gráficos -->
<div class="row g-3 mb-4">
    <div class="col-lg-8">
        <div class="sgt-card h-100">
            <div class="sgt-card-header">
                <h3 class="h6 fw-bold text-navy mb-0"><i class="bi bi-graph-up me-2 text-teal"></i>Evolução Mensal (Últimos 6 meses)</h3>
                <span class="small text-muted">Visitas realizadas × Demandas</span>
            </div>
            <div class="p-3" style="height: 290px;">
                <canvas id="chartEvolucaoMensal"></canvas>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="sgt-card h-100">
            <div class="sgt-card-header">
                <h3 class="h6 fw-bold text-navy mb-0"><i class="bi bi-pie-chart me-2 text-teal"></i>Demandas por Status</h3>
            </div>
            <div class="p-3" style="height: 290px;">
                <canvas id="chartDemandasStatus"></canvas>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="sgt-card h-100">
            <div class="sgt-card-header">
                <h3 class="h6 fw-bold text-navy mb-0"><i class="bi bi-bar-chart-steps me-2 text-teal"></i>Distribuição Territorial (Bairros)</h3>
                <a href="<?= e(url('admin/relatorios.php')) ?>" class="small text-decoration-none">Ver relatórios</a>
            </div>
            <div class="p-3" style="height: 290px;">
                <canvas id="chartDistribuicaoTerritorial"></canvas>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="sgt-card h-100">
            <div class="sgt-card-header">
                <h3 class="h6 fw-bold text-navy mb-0"><i class="bi bi-calendar-week me-2 text-teal"></i>Próximas Atividades</h3>
                <a href="<?= e(url('admin/agenda.php')) ?>" class="small text-decoration-none">Abrir agenda</a>
            </div>
            <div class="p-3">
                <?php if (empty($proximasLista)): ?>
                    <div class="text-center py-4 text-muted">
                        <i class="bi bi-calendar2-x fs-2 d-block mb-2 opacity-50"></i>
                        <div class="small">Nenhuma atividade agendada a partir de hoje.</div>
                        <?php if (has_permission('agenda', 'criar')): ?>
                            <a href="<?= e(url('admin/agenda.php')) ?>" class="btn btn-sm btn-outline-primary mt-2">Agendar atividade</a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($proximasLista as $ev): ?>
                            <div class="list-group-item px-0 py-2 d-flex justify-content-between align-items-center gap-2">
                                <div class="min-w-0">
                                    <div class="fw-semibold text-truncate"><?= e($ev['titulo']) ?></div>
                                    <div class="small text-muted">
                                        <i class="bi bi-calendar3 me-1"></i><?= e(format_date($ev['data_ev'])) ?> às <?= e(format_time($ev['hora_ev'])) ?>
                                        <?php if (!empty($ev['bairro_nome'])): ?>
                                            · <i class="bi bi-geo-alt me-1"></i><?= e($ev['bairro_nome']) ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <span class="badge badge-soft-teal text-capitalize"><?= e($ev['subtipo']) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Últimas Demandas -->
<div class="sgt-card">
    <div class="sgt-card-header">
        <h3 class="h6 fw-bold text-navy mb-0"><i class="bi bi-inboxes me-2 text-teal"></i>Últimas Demandas Comunitárias</h3>
        <a href="<?= e(url('admin/demandas.php')) ?>" class="btn btn-sm btn-outline-secondary">Ver todas</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
            <tr>
                <th>Identificador</th>
                <th>Título</th>
                <th>Categoria</th>
                <th>Bairro</th>
                <th>Data</th>
                <th>Status</th>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($ultimasDemandas)): ?>
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">
                        Nenhuma demanda cadastrada até o momento.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($ultimasDemandas as $d): ?>
                    <tr>
                        <td class="fw-semibold text-navy">
                            <a href="<?= e(url('admin/demandas.php?ver=' . (int)$d['id'])) ?>" class="text-decoration-none">
                                <?= e($d['identificador']) ?>
                            </a>
                        </td>
                        <td><?= e($d['titulo']) ?></td>
                        <td>
                            <span class="badge" style="background-color: <?= e($d['cor_hex']) ?>22; color: <?= e($d['cor_hex']) ?>;">
                                <?= e($d['categoria_nome']) ?>
                            </span>
                        </td>
                        <td><?= e($d['bairro_nome']) ?></td>
                        <td><?= e(format_date($d['data_registro'])) ?></td>
                        <td><?= demanda_status_badge((string)$d['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script type="application/json" id="dashboardChartData"><?= json_encode($chartPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
