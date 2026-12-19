<?php
declare(strict_types=1);

/**
 * Painel de Cobertura e Metas Territoriais (Semáforo de Bairros + Metas por Região).
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_permission('cobertura', 'ver');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    require_permission('cobertura', 'editar');

    $regiao  = trim((string)($_POST['regiao_administrativa'] ?? ''));
    $metaVis = max(1, (int)($_POST['meta_visitas_mes'] ?? 4));
    $metaLoc = max(0, (int)($_POST['meta_localidades_mes'] ?? 2));
    $coordId = !empty($_POST['coordenador_id']) ? (int)$_POST['coordenador_id'] : null;
    $obs     = trim((string)($_POST['observacoes'] ?? ''));

    if ($regiao !== '') {
        $stmt = $pdo->prepare(
            'INSERT INTO metas_territoriais (regiao_administrativa, meta_visitas_mes, meta_localidades_mes, coordenador_id, observacoes)
             VALUES (:reg, :mv, :ml, :cid, :obs)
             ON DUPLICATE KEY UPDATE meta_visitas_mes=VALUES(meta_visitas_mes), meta_localidades_mes=VALUES(meta_localidades_mes),
                                     coordenador_id=VALUES(coordenador_id), observacoes=VALUES(observacoes)'
        );
        $stmt->execute([
            ':reg' => $regiao, ':mv' => $metaVis, ':ml' => $metaLoc, ':cid' => $coordId, ':obs' => $obs ?: null,
        ]);
        audit_log('cobertura', 'atualizar_meta', null, "Meta mensal da região '{$regiao}' atualizada ({$metaVis} visitas/mês)");
        flash_set('success', "Meta mensal da região {$regiao} atualizada.");
    }
    redirect('admin/cobertura.php');
}

$mesAtualIni = date('Y-m-01');
$hojeDt = new DateTimeImmutable(date('Y-m-d'));
$regiaoFiltro = trim((string)($_GET['regiao'] ?? ''));
$semaforoFiltro = trim((string)($_GET['semaforo'] ?? ''));

$stmtB = $pdo->prepare(
    "SELECT b.id, b.nome, COALESCE(b.regiao_administrativa, 'Sem região') AS regiao, b.latitude, b.longitude,
            (SELECT MAX(v.data_visita) FROM visitas v WHERE v.bairro_id = b.id AND v.status = 'realizada') AS ultima_visita,
            (SELECT COUNT(*) FROM visitas v WHERE v.bairro_id = b.id AND v.status = 'realizada' AND v.data_visita >= :m1) AS visitas_mes,
            (SELECT COUNT(*) FROM demandas d WHERE d.bairro_id = b.id AND d.status IN ('nova','em_analise','encaminhada','em_acompanhamento')) AS demandas_abertas,
            (SELECT COUNT(*) FROM demandas d WHERE d.bairro_id = b.id AND d.status = 'concluida') AS demandas_concluidas,
            (SELECT COUNT(*) FROM voluntarios vl WHERE vl.bairro_id = b.id AND vl.status = 'ativo') AS voluntarios_ativos,
            (SELECT COUNT(*) FROM comunicacao_pautas cp WHERE cp.bairro_id = b.id AND cp.status = 'publicado') AS pautas_pub
     FROM bairros b
     WHERE b.ativo = 1
     ORDER BY b.regiao_administrativa ASC, b.nome ASC"
);
$stmtB->execute([':m1' => $mesAtualIni]);
$allBairros = $stmtB->fetchAll();

// Carregar metas por região
$metasByRegiao = [];
foreach ($pdo->query(
    'SELECT m.*, u.nome AS coordenador_nome
     FROM metas_territoriais m
     LEFT JOIN usuarios u ON u.id = m.coordenador_id'
)->fetchAll() as $m) {
    $metasByRegiao[(string)$m['regiao_administrativa']] = $m;
}

$cntVerde = 0;
$cntAmarelo = 0;
$cntVermelho = 0;
$regioesStats = [];
$bairrosFiltrados = [];
$mapPoints = [];

foreach ($allBairros as $b) {
    $dias = null;
    if (!empty($b['ultima_visita'])) {
        $uv = DateTimeImmutable::createFromFormat('Y-m-d', substr((string)$b['ultima_visita'], 0, 10));
        if ($uv) {
            $dias = (int)$uv->diff($hojeDt)->format('%r%a');
            if ($dias < 0) {
                $dias = 0;
            }
        }
    }

    if ($dias !== null && $dias <= 15) {
        $sem = 'verde';
        $semColor = '#16A34A';
        $semLabel = "Em dia ({$dias}d)";
        $cntVerde++;
    } elseif ($dias !== null && $dias <= 30) {
        $sem = 'amarelo';
        $semColor = '#D97706';
        $semLabel = "Atenção ({$dias}d)";
        $cntAmarelo++;
    } else {
        $sem = 'vermelho';
        $semColor = '#DC2626';
        $semLabel = $dias === null ? 'Nunca visitado' : "Crítico ({$dias}d)";
        $cntVermelho++;
    }

    $b['dias_sem_visita'] = $dias;
    $b['semaforo'] = $sem;
    $b['semaforo_color'] = $semColor;
    $b['semaforo_label'] = $semLabel;

    $reg = (string)$b['regiao'];
    if (!isset($regioesStats[$reg])) {
        $regioesStats[$reg] = [
            'regiao'      => $reg,
            'bairros'     => 0,
            'em_dia'      => 0,
            'visitas_mes' => 0,
            'demandas'    => 0,
            'voluntarios' => 0,
            'meta'        => $metasByRegiao[$reg] ?? ['meta_visitas_mes' => 4, 'meta_localidades_mes' => 2, 'coordenador_id' => null, 'coordenador_nome' => null, 'observacoes' => ''],
        ];
    }
    $regioesStats[$reg]['bairros']++;
    if ($sem === 'verde') {
        $regioesStats[$reg]['em_dia']++;
    }
    $regioesStats[$reg]['visitas_mes'] += (int)$b['visitas_mes'];
    $regioesStats[$reg]['demandas']    += (int)$b['demandas_abertas'];
    $regioesStats[$reg]['voluntarios'] += (int)$b['voluntarios_ativos'];

    if ($regiaoFiltro !== '' && $reg !== $regiaoFiltro) {
        continue;
    }
    if ($semaforoFiltro !== '' && $sem !== $semaforoFiltro) {
        continue;
    }
    $bairrosFiltrados[] = $b;

    if ($b['latitude'] && $b['longitude']) {
        $mapPoints[] = [
            'nome'    => $b['nome'],
            'regiao'  => $reg,
            'lat'     => (float)$b['latitude'],
            'lng'     => (float)$b['longitude'],
            'color'   => $semColor,
            'label'   => $semLabel,
            'visMes'  => (int)$b['visitas_mes'],
            'demAb'   => (int)$b['demandas_abertas'],
            'volAt'   => (int)$b['voluntarios_ativos'],
        ];
    }
}

$usuarios = $pdo->query('SELECT id, nome FROM usuarios WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();

$pageTitle = 'Cobertura e Metas Territoriais';
$activeMenu = 'cobertura';
$extraHead = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">';
$extraScripts = '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script><script>
(function(){
    const pts = ' . json_encode($mapPoints, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';
    const map = L.map("mapaCobertura").setView([SGT.defaultLat, SGT.defaultLng], 12);
    L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", { maxZoom: 19, attribution: "&copy; OpenStreetMap" }).addTo(map);
    pts.forEach(function(p){
        const mk = L.circleMarker([p.lat, p.lng], {
            radius: 9,
            color: "#FFFFFF",
            weight: 2,
            fillColor: p.color,
            fillOpacity: 0.9
        }).addTo(map);
        mk.bindPopup(`<div class="small"><strong>${SGT.esc(p.nome)}</strong> (${SGT.esc(p.regiao)})<br>Status: <strong>${SGT.esc(p.label)}</strong><br>Visitas no mês: ${p.visMes} · Demandas abertas: ${p.demAb} · Voluntários: ${p.volAt}</div>`);
    });
    window.abrirMetaModal = function(reg, mv, ml, cid, obs) {
        document.getElementById("metaRegiao").value = reg;
        document.getElementById("metaRegiaoTitulo").textContent = reg;
        document.getElementById("metaVisMes").value = mv;
        document.getElementById("metaLocMes").value = ml;
        document.getElementById("metaCoord").value = cid || "";
        document.getElementById("metaObs").value = obs || "";
        bootstrap.Modal.getOrCreateInstance(document.getElementById("modalMeta")).show();
    };
})();
</script>';

include SGT_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-navy mb-0">Cobertura Territorial e Metas por Região</h2>
        <p class="text-muted small mb-0">Identifique bairros sem visita recente, acompanhe metas mensais por região administrativa e direcione a agenda de campo.</p>
    </div>
    <div class="d-flex gap-2">
        <?php if (has_permission('visitas', 'criar')): ?>
            <a href="<?= e(url('admin/visitas.php?novo=1')) ?>" class="btn btn-teal btn-sm"><i class="bi bi-plus-circle me-1"></i>Registrar Visita</a>
        <?php endif; ?>
    </div>
</div>

<!-- KPIs do Semáforo -->
<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="kpi-card border-start border-4 border-success">
            <div class="kpi-label">Em dia (visita até 15 dias)</div>
            <div class="kpi-value text-success mt-1"><?= $cntVerde ?> <span class="fs-6 fw-normal text-muted">bairros</span></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="kpi-card border-start border-4 border-warning">
            <div class="kpi-label">Atenção (16 a 30 dias sem visita)</div>
            <div class="kpi-value text-warning mt-1"><?= $cntAmarelo ?> <span class="fs-6 fw-normal text-muted">bairros</span></div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="kpi-card border-start border-4 border-danger">
            <div class="kpi-label">Prioridade (&gt; 30 dias ou nunca visitado)</div>
            <div class="kpi-value text-danger mt-1"><?= $cntVermelho ?> <span class="fs-6 fw-normal text-muted">bairros</span></div>
        </div>
    </div>
</div>

<!-- Mapa + Metas por Região -->
<div class="row g-3 mb-4">
    <div class="col-lg-6">
        <div class="sgt-card p-3 h-100">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h3 class="h6 fw-bold text-navy mb-0"><i class="bi bi-geo me-1 text-teal"></i>Mapa Semáforo de Cobertura</h3>
                <div class="small">
                    <span class="badge bg-success">≤15d</span>
                    <span class="badge bg-warning text-dark">16–30d</span>
                    <span class="badge bg-danger">&gt;30d / 0</span>
                </div>
            </div>
            <div id="mapaCobertura" style="height: 360px; border-radius: 10px;"></div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="sgt-card h-100">
            <div class="sgt-card-header">
                <h3 class="h6 fw-bold text-navy mb-0"><i class="bi bi-bullseye me-1 text-teal"></i>Metas Mensais por Região (<?= date('m/Y') ?>)</h3>
            </div>
            <div class="table-responsive" style="max-height: 390px; overflow-y: auto;">
                <table class="table table-sm table-hover mb-0">
                    <thead>
                    <tr>
                        <th>Região</th>
                        <th>Coordenador</th>
                        <th>Visitas / Meta</th>
                        <th class="text-end">Ação</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($regioesStats as $rs): ?>
                        <?php
                        $metaV = max(1, (int)$rs['meta']['meta_visitas_mes']);
                        $pct = min(100, (int)round(($rs['visitas_mes'] / $metaV) * 100));
                        $barColor = $pct >= 100 ? 'bg-success' : ($pct >= 50 ? 'bg-warning' : 'bg-danger');
                        ?>
                        <tr>
                            <td>
                                <div class="fw-semibold text-navy small"><?= e($rs['regiao']) ?></div>
                                <div class="text-muted" style="font-size:0.74rem;"><?= $rs['bairros'] ?> bairros · <?= $rs['voluntarios'] ?> voluntários</div>
                            </td>
                            <td class="small text-muted"><?= e($rs['meta']['coordenador_nome'] ?: 'Não definido') ?></td>
                            <td style="min-width:140px;">
                                <div class="d-flex justify-content-between small mb-1">
                                    <strong><?= $rs['visitas_mes'] ?> / <?= $metaV ?></strong>
                                    <span><?= $pct ?>%</span>
                                </div>
                                <div class="progress" style="height: 6px;">
                                    <div class="progress-bar <?= $barColor ?>" style="width: <?= $pct ?>%"></div>
                                </div>
                            </td>
                            <td class="text-end">
                                <?php if (has_permission('cobertura', 'editar')): ?>
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0"
                                            onclick='abrirMetaModal(<?= json_encode($rs["regiao"]) ?>, <?= $metaV ?>, <?= (int)$rs["meta"]["meta_localidades_mes"] ?>, <?= json_encode($rs["meta"]["coordenador_id"]) ?>, <?= json_encode($rs["meta"]["observacoes"] ?? "") ?>)'>
                                        Meta
                                    </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Filtros e Tabela Semáforo dos Bairros -->
<div class="sgt-card p-3 mb-3">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Região Administrativa</label>
            <select name="regiao" class="form-select form-select-sm">
                <option value="">Todas as regiões</option>
                <?php foreach (array_keys($regioesStats) as $rn): ?>
                    <option value="<?= e($rn) ?>" <?= $regiaoFiltro === $rn ? 'selected' : '' ?>><?= e($rn) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Situação de cobertura</label>
            <select name="semaforo" class="form-select form-select-sm">
                <option value="">Todas</option>
                <option value="vermelho" <?= $semaforoFiltro === 'vermelho' ? 'selected' : '' ?>>Prioridade (&gt; 30 dias ou nunca visitado)</option>
                <option value="amarelo" <?= $semaforoFiltro === 'amarelo' ? 'selected' : '' ?>>Atenção (16–30 dias)</option>
                <option value="verde" <?= $semaforoFiltro === 'verde' ? 'selected' : '' ?>>Em dia (≤ 15 dias)</option>
            </select>
        </div>
        <div class="col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm flex-fill">Filtrar Bairros</button>
            <a href="<?= e(url('admin/cobertura.php')) ?>" class="btn btn-outline-secondary btn-sm">Limpar</a>
        </div>
    </form>
</div>

<div class="sgt-card">
    <div class="sgt-card-header">
        <span class="fw-semibold small text-navy">Painel Detalhado por Bairro (<?= count($bairrosFiltrados) ?>)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover table-sm mb-0">
            <thead>
            <tr>
                <th>Bairro</th>
                <th>Região</th>
                <th>Semáforo</th>
                <th>Última Visita</th>
                <th class="text-center">Visitas (Mês)</th>
                <th class="text-center">Demandas Abertas</th>
                <th class="text-center">Voluntários</th>
                <th class="text-center">Posts Pub.</th>
                <th class="text-end">Ações Rápidas</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($bairrosFiltrados as $b): ?>
                <?php
                $badgeCls = match ($b['semaforo']) {
                    'verde'   => 'badge-soft-success',
                    'amarelo' => 'badge-soft-warning',
                    default   => 'badge-soft-danger',
                };
                ?>
                <tr>
                    <td class="fw-semibold text-navy"><?= e($b['nome']) ?></td>
                    <td class="small text-muted"><?= e($b['regiao']) ?></td>
                    <td><span class="badge <?= $badgeCls ?>"><?= e($b['semaforo_label']) ?></span></td>
                    <td class="small"><?= e(format_date($b['ultima_visita'])) ?></td>
                    <td class="text-center small fw-semibold"><?= (int)$b['visitas_mes'] ?></td>
                    <td class="text-center"><span class="badge badge-soft-primary"><?= (int)$b['demandas_abertas'] ?></span></td>
                    <td class="text-center"><span class="badge badge-soft-teal"><?= (int)$b['voluntarios_ativos'] ?></span></td>
                    <td class="text-center small"><?= (int)$b['pautas_pub'] ?></td>
                    <td class="text-end text-nowrap">
                        <?php if (has_permission('comunicacao', 'criar')): ?>
                            <a href="<?= e(url('admin/comunicacao.php?de_bairro=' . (int)$b['id'])) ?>" class="btn btn-sm btn-outline-secondary py-0" title="Criar pauta de rede social para este bairro">
                                <i class="bi bi-megaphone"></i>
                            </a>
                        <?php endif; ?>
                        <?php if (has_permission('visitas', 'criar')): ?>
                            <a href="<?= e(url('admin/visitas.php?novo=1')) ?>" class="btn btn-sm btn-outline-primary py-0" title="Registrar visita">
                                <i class="bi bi-clipboard-plus"></i>
                            </a>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Modal Editar Meta Regional -->
<?php if (has_permission('cobertura', 'editar')): ?>
<div class="modal fade" id="modalMeta" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="regiao_administrativa" id="metaRegiao">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy">Meta Mensal — <span id="metaRegiaoTitulo"></span></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Meta de visitas / mês *</label>
                        <input type="number" name="meta_visitas_mes" id="metaVisMes" class="form-control" min="1" required value="4">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Meta de localidades / mês</label>
                        <input type="number" name="meta_localidades_mes" id="metaLocMes" class="form-control" min="0" value="2">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Coordenador regional responsável</label>
                        <select name="coordenador_id" id="metaCoord" class="form-select">
                            <option value="">Não atribuído</option>
                            <?php foreach ($usuarios as $u): ?>
                                <option value="<?= (int)$u['id'] ?>"><?= e($u['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Estratégia / Observações da região</label>
                        <textarea name="observacoes" id="metaObs" class="form-control" rows="2"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Salvar Meta</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
