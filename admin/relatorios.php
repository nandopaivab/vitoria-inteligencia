<?php
declare(strict_types=1);

/**
 * Módulo de Relatórios Gerenciais com exportação nativa em PDF e Excel (.xlsx)
 * e proteção de informações pessoais conforme LGPD.
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once SGT_ROOT . '/includes/PdfExporter.php';
require_once SGT_ROOT . '/includes/ExcelExporter.php';

$user = require_permission('relatorios', 'ver');
$pdo = db();

$tiposRelatorio = [
    'visitas_bairro'       => 'Visitas por bairro',
    'atividades_periodo'   => 'Atividades por período',
    'demandas_categoria'   => 'Demandas por categoria',
    'demandas_status'      => 'Demandas por status',
    'localidades'          => 'Localidades cadastradas',
    'evolucao_territorial' => 'Evolução territorial',
    'historico_atividades' => 'Histórico de atividades',
];

$tipo = (string)($_GET['tipo'] ?? 'visitas_bairro');
if (!array_key_exists($tipo, $tiposRelatorio)) {
    $tipo = 'visitas_bairro';
}

$dataIni  = sanitize_date($_GET['data_inicio'] ?? null);
$dataFim  = sanitize_date($_GET['data_fim'] ?? null);
$bairroId = (int)($_GET['bairro_id'] ?? 0);
$export   = (string)($_GET['export'] ?? '');

$bairrosList = $pdo->query('SELECT id, nome FROM bairros WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();
$statusMap = demanda_statuses();

$periodoTexto = ($dataIni || $dataFim)
    ? 'Período: ' . ($dataIni ? format_date($dataIni) : 'Início') . ' até ' . ($dataFim ? format_date($dataFim) : 'Hoje')
    : 'Período: Todos os registros';

$headers = [];
$rows = [];
$colWeights = [];
$summary = [];
$chartLabels = [];
$chartValues = [];

// Montagem dos 7 relatórios reais
switch ($tipo) {
    case 'visitas_bairro':
        $w = ['1=1'];
        $p = [];
        if ($dataIni) { $w[] = 'v.data_visita >= :di'; $p[':di'] = $dataIni; }
        if ($dataFim) { $w[] = 'v.data_visita <= :df'; $p[':df'] = $dataFim; }
        if ($bairroId > 0) { $w[] = 'b.id = :bid'; $p[':bid'] = $bairroId; }

        $stmt = $pdo->prepare(
            "SELECT b.nome AS bairro, COALESCE(b.regiao_administrativa, '—') AS regiao,
                    COUNT(v.id) AS total,
                    SUM(CASE WHEN v.status = 'realizada' THEN 1 ELSE 0 END) AS realizadas,
                    SUM(CASE WHEN v.status = 'agendada' THEN 1 ELSE 0 END) AS agendadas,
                    MAX(v.data_visita) AS ultima_visita
             FROM bairros b
             LEFT JOIN visitas v ON v.bairro_id = b.id AND " . implode(' AND ', $w) . "
             WHERE b.ativo = 1" . ($bairroId > 0 ? ' AND b.id = :bid2' : '') . "
             GROUP BY b.id, b.nome, b.regiao_administrativa
             HAVING total > 0
             ORDER BY total DESC, b.nome ASC"
        );
        if ($bairroId > 0) { $p[':bid2'] = $bairroId; }
        $stmt->execute($p);
        $data = $stmt->fetchAll();

        $headers = ['Bairro', 'Região Administrativa', 'Total de Visitas', 'Realizadas', 'Agendadas', 'Última Visita'];
        $colWeights = [2.2, 1.8, 1.1, 1.0, 1.0, 1.2];
        $sumTotal = 0;
        foreach ($data as $r) {
            $sumTotal += (int)$r['total'];
            $rows[] = [$r['bairro'], $r['regiao'], (int)$r['total'], (int)$r['realizadas'], (int)$r['agendadas'], format_date($r['ultima_visita'])];
            $chartLabels[] = $r['bairro'];
            $chartValues[] = (int)$r['total'];
        }
        $summary = ['Bairros atendidos' => (string)count($data), 'Total de visitas' => (string)$sumTotal];
        break;

    case 'atividades_periodo':
        $wV = ['1=1']; $pV = [];
        $wA = ['1=1']; $pA = [];
        if ($dataIni) { $wV[] = 'v.data_visita >= :di'; $pV[':di'] = $dataIni; $wA[] = 'a.data_inicio >= :di2'; $pA[':di2'] = $dataIni; }
        if ($dataFim) { $wV[] = 'v.data_visita <= :df'; $pV[':df'] = $dataFim; $wA[] = 'a.data_inicio <= :df2'; $pA[':df2'] = $dataFim; }
        if ($bairroId > 0) { $wV[] = 'v.bairro_id = :bid'; $pV[':bid'] = $bairroId; $wA[] = 'a.bairro_id = :bid2'; $pA[':bid2'] = $bairroId; }

        $sql = "SELECT data_ev, hora_ev, origem, tipo_ev, titulo_ev, bairro_nome, status_ev, resp_nome FROM (
                    SELECT v.data_visita AS data_ev, v.horario AS hora_ev, 'Visita' AS origem, v.tipo_atividade AS tipo_ev,
                           LEFT(v.descricao, 120) AS titulo_ev, b.nome AS bairro_nome, v.status AS status_ev, u.nome AS resp_nome
                    FROM visitas v
                    INNER JOIN bairros b ON b.id = v.bairro_id
                    LEFT JOIN usuarios u ON u.id = v.responsavel_id
                    WHERE " . implode(' AND ', $wV) . "
                    UNION ALL
                    SELECT a.data_inicio AS data_ev, a.hora_inicio AS hora_ev, 'Agenda' AS origem, a.tipo AS tipo_ev,
                           a.titulo AS titulo_ev, COALESCE(b.nome, '—') AS bairro_nome, a.status AS status_ev, u.nome AS resp_nome
                    FROM agenda_eventos a
                    LEFT JOIN bairros b ON b.id = a.bairro_id
                    LEFT JOIN usuarios u ON u.id = a.responsavel_id
                    WHERE " . implode(' AND ', $wA) . "
                ) t ORDER BY data_ev DESC, hora_ev DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge($pV, $pA));
        $data = $stmt->fetchAll();

        $headers = ['Data', 'Hora', 'Origem', 'Tipo', 'Descrição / Título', 'Bairro', 'Responsável (LGPD)', 'Status'];
        $colWeights = [1.0, 0.7, 0.8, 1.3, 2.5, 1.3, 1.3, 0.9];
        $byType = [];
        foreach ($data as $r) {
            $rows[] = [
                format_date($r['data_ev']), format_time($r['hora_ev']), $r['origem'],
                ucfirst((string)$r['tipo_ev']), (string)$r['titulo_ev'], $r['bairro_nome'],
                mask_personal_name($r['resp_nome']), ucfirst((string)$r['status_ev']),
            ];
            $k = ucfirst((string)$r['tipo_ev']);
            $byType[$k] = ($byType[$k] ?? 0) + 1;
        }
        $chartLabels = array_keys($byType);
        $chartValues = array_values($byType);
        $summary = ['Total de atividades' => (string)count($data)];
        break;

    case 'demandas_categoria':
        $w = ['1=1']; $p = [];
        if ($dataIni) { $w[] = 'd.data_registro >= :di'; $p[':di'] = $dataIni; }
        if ($dataFim) { $w[] = 'd.data_registro <= :df'; $p[':df'] = $dataFim; }
        if ($bairroId > 0) { $w[] = 'd.bairro_id = :bid'; $p[':bid'] = $bairroId; }

        $stmt = $pdo->prepare(
            "SELECT c.nome AS categoria,
                    COUNT(d.id) AS total,
                    SUM(CASE WHEN d.status IN ('nova','em_analise','encaminhada','em_acompanhamento') THEN 1 ELSE 0 END) AS pendentes,
                    SUM(CASE WHEN d.status = 'concluida' THEN 1 ELSE 0 END) AS concluidas,
                    SUM(CASE WHEN d.status = 'arquivada' THEN 1 ELSE 0 END) AS arquivadas
             FROM demanda_categorias c
             LEFT JOIN demandas d ON d.categoria_id = c.id AND " . implode(' AND ', $w) . "
             GROUP BY c.id, c.nome, c.ordem
             ORDER BY total DESC, c.ordem ASC"
        );
        $stmt->execute($p);
        $data = $stmt->fetchAll();

        $headers = ['Categoria', 'Total', 'Pendentes', 'Concluídas', 'Arquivadas', '% Conclusão'];
        $colWeights = [2.2, 1.0, 1.0, 1.0, 1.0, 1.1];
        $sumAll = 0; $sumConc = 0;
        foreach ($data as $r) {
            $tot = (int)$r['total'];
            $conc = (int)$r['concluidas'];
            $pct = $tot > 0 ? round(($conc / $tot) * 100, 1) . '%' : '0%';
            $sumAll += $tot; $sumConc += $conc;
            $rows[] = [$r['categoria'], $tot, (int)$r['pendentes'], $conc, (int)$r['arquivadas'], $pct];
            $chartLabels[] = $r['categoria'];
            $chartValues[] = $tot;
        }
        $summary = ['Demandas no recorte' => (string)$sumAll, 'Concluídas' => (string)$sumConc];
        break;

    case 'demandas_status':
        $w = ['1=1']; $p = [];
        if ($dataIni) { $w[] = 'd.data_registro >= :di'; $p[':di'] = $dataIni; }
        if ($dataFim) { $w[] = 'd.data_registro <= :df'; $p[':df'] = $dataFim; }
        if ($bairroId > 0) { $w[] = 'd.bairro_id = :bid'; $p[':bid'] = $bairroId; }

        $stmt = $pdo->prepare('SELECT status, COUNT(*) AS total FROM demandas d WHERE ' . implode(' AND ', $w) . ' GROUP BY status');
        $stmt->execute($p);
        $counts = [];
        foreach ($stmt->fetchAll() as $r) { $counts[$r['status']] = (int)$r['total']; }
        $grand = array_sum($counts);

        $headers = ['Status', 'Quantidade', 'Participação (%)'];
        $colWeights = [2.5, 1.2, 1.2];
        foreach ($statusMap as $k => $meta) {
            $q = $counts[$k] ?? 0;
            $pct = $grand > 0 ? round(($q / $grand) * 100, 1) . '%' : '0%';
            $rows[] = [$meta['label'], $q, $pct];
            $chartLabels[] = $meta['label'];
            $chartValues[] = $q;
        }
        $summary = ['Total de demandas' => (string)$grand];
        break;

    case 'localidades':
        $w = ['l.ativo = 1']; $p = [];
        if ($bairroId > 0) { $w[] = 'l.bairro_id = :bid'; $p[':bid'] = $bairroId; }
        $stmt = $pdo->prepare(
            "SELECT l.nome, l.tipo, b.nome AS bairro, COALESCE(b.regiao_administrativa, '—') AS regiao,
                    COALESCE(l.endereco, '—') AS endereco,
                    (SELECT COUNT(*) FROM visitas v WHERE v.localidade_id = l.id) AS visitas,
                    (SELECT COUNT(*) FROM demandas d WHERE d.localidade_id = l.id) AS demandas
             FROM localidades l
             INNER JOIN bairros b ON b.id = l.bairro_id
             WHERE " . implode(' AND ', $w) . "
             ORDER BY b.nome ASC, l.nome ASC"
        );
        $stmt->execute($p);
        $data = $stmt->fetchAll();

        $headers = ['Localidade', 'Tipo', 'Bairro', 'Região', 'Endereço', 'Visitas', 'Demandas'];
        $colWeights = [2.0, 1.4, 1.4, 1.2, 2.0, 0.8, 0.9];
        $byBairro = [];
        foreach ($data as $r) {
            $rows[] = [$r['nome'], $r['tipo'], $r['bairro'], $r['regiao'], $r['endereco'], (int)$r['visitas'], (int)$r['demandas']];
            $byBairro[$r['bairro']] = ($byBairro[$r['bairro']] ?? 0) + 1;
        }
        arsort($byBairro);
        $topB = array_slice($byBairro, 0, 10, true);
        $chartLabels = array_keys($topB);
        $chartValues = array_values($topB);
        $summary = ['Localidades ativas' => (string)count($data), 'Bairros com localidades' => (string)count($byBairro)];
        break;

    case 'evolucao_territorial':
        $stmt = $pdo->query(
            "SELECT ym,
                    SUM(visitas) AS visitas,
                    SUM(demandas) AS demandas,
                    SUM(concluidas) AS concluidas,
                    COUNT(DISTINCT bairro_id) AS bairros_ativos
             FROM (
                SELECT DATE_FORMAT(data_visita, '%Y-%m') AS ym, 1 AS visitas, 0 AS demandas, 0 AS concluidas, bairro_id FROM visitas
                UNION ALL
                SELECT DATE_FORMAT(data_registro, '%Y-%m') AS ym, 0 AS visitas, 1 AS demandas,
                       CASE WHEN status = 'concluida' THEN 1 ELSE 0 END AS concluidas, bairro_id FROM demandas
             ) t
             GROUP BY ym
             ORDER BY ym DESC
             LIMIT 12"
        );
        $data = array_reverse($stmt->fetchAll());
        $headers = ['Mês/Ano', 'Bairros Atendidos', 'Visitas', 'Demandas Criadas', 'Demandas Concluídas'];
        $colWeights = [1.2, 1.3, 1.1, 1.3, 1.4];
        foreach ($data as $r) {
            $rows[] = [$r['ym'], (int)$r['bairros_ativos'], (int)$r['visitas'], (int)$r['demandas'], (int)$r['concluidas']];
            $chartLabels[] = $r['ym'];
            $chartValues[] = (int)$r['visitas'] + (int)$r['demandas'];
        }
        $summary = ['Meses analisados' => (string)count($data)];
        break;

    case 'historico_atividades':
        $w = ['1=1']; $p = [];
        if ($dataIni) { $w[] = 'v.data_visita >= :di'; $p[':di'] = $dataIni; }
        if ($dataFim) { $w[] = 'v.data_visita <= :df'; $p[':df'] = $dataFim; }
        if ($bairroId > 0) { $w[] = 'v.bairro_id = :bid'; $p[':bid'] = $bairroId; }

        $stmt = $pdo->prepare(
            "SELECT v.data_visita, v.horario, v.tipo_atividade, b.nome AS bairro, COALESCE(l.nome, '—') AS localidade,
                    u.nome AS responsavel, v.status, v.descricao
             FROM visitas v
             INNER JOIN bairros b ON b.id = v.bairro_id
             LEFT JOIN localidades l ON l.id = v.localidade_id
             LEFT JOIN usuarios u ON u.id = v.responsavel_id
             WHERE " . implode(' AND ', $w) . "
             ORDER BY v.data_visita DESC, v.horario DESC LIMIT 300"
        );
        $stmt->execute($p);
        $data = $stmt->fetchAll();

        $headers = ['Data', 'Hora', 'Tipo', 'Bairro', 'Localidade', 'Responsável (LGPD)', 'Status', 'Resumo'];
        $colWeights = [1.0, 0.7, 1.3, 1.3, 1.3, 1.3, 0.9, 2.4];
        $byB = [];
        foreach ($data as $r) {
            $rows[] = [
                format_date($r['data_visita']), format_time($r['horario']), $r['tipo_atividade'],
                $r['bairro'], $r['localidade'], mask_personal_name($r['responsavel']),
                ucfirst((string)$r['status']), mb_substr((string)$r['descricao'], 0, 140, 'UTF-8'),
            ];
            $byB[$r['bairro']] = ($byB[$r['bairro']] ?? 0) + 1;
        }
        arsort($byB);
        $topB = array_slice($byB, 0, 10, true);
        $chartLabels = array_keys($topB);
        $chartValues = array_values($topB);
        $summary = ['Registros no histórico' => (string)count($data)];
        break;
}

// Exportações PDF e Excel
if ($export === 'pdf' || $export === 'excel') {
    require_permission('relatorios', 'exportar');
    $reportTitle = 'Relatório: ' . $tiposRelatorio[$tipo];
    $inst = get_config('sistema_nome', 'SGT — Gestão Territorial e Administrativa');
    audit_log('relatorios', 'exportar_' . $export, null, "Exportação {$export} do relatório {$tipo}");

    if ($export === 'pdf') {
        $pdf = new PdfExporter('L');
        $pdf->setMetadata($inst, $reportTitle, $periodoTexto);
        $strRows = array_map(static fn(array $r): array => array_map(static fn($v): string => (string)$v, $r), $rows);
        $bin = $pdf->buildTableReport($headers, $strRows, $colWeights, $summary);
        $pdf->outputDownload("relatorio_{$tipo}_" . date('Ymd_His') . '.pdf', $bin);
    }

    if ($export === 'excel') {
        ExcelExporter::download(
            "relatorio_{$tipo}_" . date('Ymd_His'),
            $tiposRelatorio[$tipo],
            $inst . ' — ' . $reportTitle,
            $periodoTexto,
            $headers,
            $rows
        );
    }
}

$qsBase = http_build_query(array_filter([
    'tipo'        => $tipo,
    'data_inicio' => $dataIni,
    'data_fim'    => $dataFim,
    'bairro_id'   => $bairroId ?: null,
]));

$pageTitle = 'Relatórios Gerenciais';
$activeMenu = 'relatorios';
$extraScripts = '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script><script>
(function(){
    const el = document.getElementById("chartRelatorio");
    if (!el || typeof Chart === "undefined") return;
    const labels = ' . json_encode($chartLabels, JSON_UNESCAPED_UNICODE) . ';
    const values = ' . json_encode($chartValues) . ';
    if (!labels.length) return;
    new Chart(el, {
        type: "bar",
        data: {
            labels: labels,
            datasets: [{
                label: ' . json_encode($tiposRelatorio[$tipo], JSON_UNESCAPED_UNICODE) . ',
                data: values,
                backgroundColor: "#0D7C66",
                borderRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
        }
    });
})();
</script>';

include SGT_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 no-print">
    <div>
        <h2 class="h5 fw-bold text-navy mb-0">Relatórios Gerenciais</h2>
        <p class="text-muted small mb-0">Análises consolidadas com exportação direta em PDF e Excel (.xlsx), protegendo informações pessoais (LGPD).</p>
    </div>
    <?php if (has_permission('relatorios', 'exportar')): ?>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('admin/relatorios.php?' . $qsBase . '&export=pdf')) ?>" class="btn btn-danger btn-sm">
                <i class="bi bi-file-earmark-pdf me-1"></i>Exportar PDF
            </a>
            <a href="<?= e(url('admin/relatorios.php?' . $qsBase . '&export=excel')) ?>" class="btn btn-success btn-sm">
                <i class="bi bi-file-earmark-excel me-1"></i>Exportar Excel
            </a>
            <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                <i class="bi bi-printer me-1"></i>Imprimir
            </button>
        </div>
    <?php endif; ?>
</div>

<!-- Filtros -->
<div class="sgt-card p-3 mb-3 no-print">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Tipo de relatório</label>
            <select name="tipo" class="form-select form-select-sm">
                <?php foreach ($tiposRelatorio as $k => $lbl): ?>
                    <option value="<?= e($k) ?>" <?= $tipo === $k ? 'selected' : '' ?>><?= e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Bairro</label>
            <select name="bairro_id" class="form-select form-select-sm">
                <option value="">Todos os bairros</option>
                <?php foreach ($bairrosList as $b): ?>
                    <option value="<?= (int)$b['id'] ?>" <?= $bairroId === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['nome']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Data início</label>
            <input type="date" name="data_inicio" class="form-control form-control-sm" value="<?= e($dataIni ?? '') ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Data fim</label>
            <input type="date" name="data_fim" class="form-control form-control-sm" value="<?= e($dataFim ?? '') ?>">
        </div>
        <div class="col-md-2 d-grid">
            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Gerar</button>
        </div>
    </form>
</div>

<!-- Cabeçalho de Resumo -->
<div class="sgt-card p-3 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h3 class="h6 fw-bold text-navy mb-0"><?= e($tiposRelatorio[$tipo]) ?></h3>
            <div class="small text-muted"><?= e($periodoTexto) ?></div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php foreach ($summary as $k => $v): ?>
                <div class="border rounded-3 px-3 py-1 bg-light small">
                    <span class="text-muted"><?= e($k) ?>:</span> <strong class="text-navy"><?= e($v) ?></strong>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if (!empty($chartLabels)): ?>
        <div style="height: 240px;" class="mb-3">
            <canvas id="chartRelatorio"></canvas>
        </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover table-sm mb-0">
            <thead>
            <tr>
                <?php foreach ($headers as $h): ?>
                    <th><?= e($h) ?></th>
                <?php endforeach; ?>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="<?= count($headers) ?>" class="text-center py-4 text-muted">Nenhum registro encontrado para os critérios selecionados.</td></tr>
            <?php else: ?>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <?php foreach ($row as $cell): ?>
                            <td class="small"><?= e((string)$cell) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="small text-muted mt-3 pt-2 border-top">
        <i class="bi bi-shield-lock me-1 text-teal"></i>
        Proteção de dados pessoais (LGPD): Contatos administrativos privados não são incluídos em relatórios gerenciais, e nomes de responsáveis são minimizados.
    </div>
</div>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
