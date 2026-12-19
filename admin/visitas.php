<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_permission('visitas', 'ver');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $acao = (string)($_POST['acao'] ?? '');

    if ($acao === 'salvar') {
        $id = (int)($_POST['id'] ?? 0);
        require_permission('visitas', $id > 0 ? 'editar' : 'criar');

        $dataVisita = sanitize_date($_POST['data_visita'] ?? null);
        $horario    = sanitize_time($_POST['horario'] ?? null);
        $bairroId   = (int)($_POST['bairro_id'] ?? 0);
        $locId      = !empty($_POST['localidade_id']) ? (int)$_POST['localidade_id'] : null;
        $tipo       = trim((string)($_POST['tipo_atividade'] ?? ''));
        $status     = (string)($_POST['status'] ?? 'realizada');
        if (!in_array($status, ['realizada', 'agendada', 'cancelada'], true)) {
            $status = 'realizada';
        }
        $respId     = !empty($_POST['responsavel_id']) ? (int)$_POST['responsavel_id'] : (int)$user['id'];
        $lat        = sanitize_coord($_POST['latitude'] ?? null, -90, 90);
        $lng        = sanitize_coord($_POST['longitude'] ?? null, -180, 180);
        $descricao  = trim((string)($_POST['descricao'] ?? ''));
        $obs        = trim((string)($_POST['observacoes'] ?? ''));

        if (!$dataVisita || !$horario || $bairroId <= 0 || $tipo === '' || $descricao === '') {
            flash_set('danger', 'Preencha todos os campos obrigatórios da visita.');
            redirect('admin/visitas.php');
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE visitas SET data_visita=:dv, horario=:hr, bairro_id=:bid, localidade_id=:lid,
                 tipo_atividade=:tipo, status=:st, latitude=:lat, longitude=:lng, responsavel_id=:rid,
                 descricao=:desc, observacoes=:obs WHERE id=:id'
            );
            $stmt->execute([
                ':dv' => $dataVisita, ':hr' => $horario, ':bid' => $bairroId, ':lid' => $locId,
                ':tipo' => $tipo, ':st' => $status, ':lat' => $lat, ':lng' => $lng,
                ':rid' => $respId, ':desc' => $descricao, ':obs' => $obs ?: null, ':id' => $id,
            ]);
            audit_log('visitas', 'editar', $id, "Visita #{$id} atualizada ({$tipo})");
            flash_set('success', 'Visita atualizada com sucesso.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO visitas (data_visita, horario, bairro_id, localidade_id, tipo_atividade, status, latitude, longitude, responsavel_id, descricao, observacoes, criado_por)
                 VALUES (:dv, :hr, :bid, :lid, :tipo, :st, :lat, :lng, :rid, :desc, :obs, :uid)'
            );
            $stmt->execute([
                ':dv' => $dataVisita, ':hr' => $horario, ':bid' => $bairroId, ':lid' => $locId,
                ':tipo' => $tipo, ':st' => $status, ':lat' => $lat, ':lng' => $lng,
                ':rid' => $respId, ':desc' => $descricao, ':obs' => $obs ?: null, ':uid' => (int)$user['id'],
            ]);
            $newId = (int)$pdo->lastInsertId();
            audit_log('visitas', 'criar', $newId, "Visita registrada ({$tipo} em {$dataVisita})");
            flash_set('success', 'Visita registrada com sucesso.');
        }
        redirect('admin/visitas.php');
    }

    if ($acao === 'excluir') {
        require_permission('visitas', 'excluir');
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM visitas WHERE id = :id')->execute([':id' => $id]);
        audit_log('visitas', 'excluir', $id, "Visita #{$id} excluída");
        flash_set('success', 'Visita excluída com sucesso.');
        redirect('admin/visitas.php');
    }
}

// Filtros
$busca = trim((string)($_GET['q'] ?? ''));
$bairroFiltro = (int)($_GET['bairro_id'] ?? 0);
$tipoFiltro = trim((string)($_GET['tipo'] ?? ''));
$statusFiltro = trim((string)($_GET['status'] ?? ''));
$dataIni = sanitize_date($_GET['data_inicio'] ?? null);
$dataFim = sanitize_date($_GET['data_fim'] ?? null);

$where = ['1=1'];
$params = [];
if ($busca !== '') {
    $where[] = '(v.descricao LIKE :q OR v.observacoes LIKE :q2 OR v.tipo_atividade LIKE :q3)';
    $params[':q'] = '%' . $busca . '%';
    $params[':q2'] = '%' . $busca . '%';
    $params[':q3'] = '%' . $busca . '%';
}
if ($bairroFiltro > 0) {
    $where[] = 'v.bairro_id = :bid';
    $params[':bid'] = $bairroFiltro;
}
if ($tipoFiltro !== '') {
    $where[] = 'v.tipo_atividade = :tipo';
    $params[':tipo'] = $tipoFiltro;
}
if ($statusFiltro !== '' && in_array($statusFiltro, ['realizada', 'agendada', 'cancelada'], true)) {
    $where[] = 'v.status = :st';
    $params[':st'] = $statusFiltro;
}
if ($dataIni) {
    $where[] = 'v.data_visita >= :di';
    $params[':di'] = $dataIni;
}
if ($dataFim) {
    $where[] = 'v.data_visita <= :df';
    $params[':df'] = $dataFim;
}

$stmt = $pdo->prepare(
    'SELECT v.*, b.nome AS bairro_nome, b.latitude AS bairro_lat, b.longitude AS bairro_lng,
            l.nome AS localidade_nome, l.latitude AS loc_lat, l.longitude AS loc_lng,
            u.nome AS responsavel_nome
     FROM visitas v
     INNER JOIN bairros b ON b.id = v.bairro_id
     LEFT JOIN localidades l ON l.id = v.localidade_id
     LEFT JOIN usuarios u ON u.id = v.responsavel_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY v.data_visita DESC, v.horario DESC'
);
$stmt->execute($params);
$visitas = $stmt->fetchAll();

$bairros = $pdo->query('SELECT id, nome, latitude, longitude FROM bairros WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();
$usuarios = $pdo->query('SELECT id, nome FROM usuarios WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();

$editVisita = null;
if (!empty($_GET['editar']) && has_permission('visitas', 'editar')) {
    $stE = $pdo->prepare('SELECT * FROM visitas WHERE id = :id LIMIT 1');
    $stE->execute([':id' => (int)$_GET['editar']]);
    $editVisita = $stE->fetch() ?: null;
}

$visitasMapPoints = [];
foreach ($visitas as $v) {
    $lat = $v['latitude'] ?: ($v['loc_lat'] ?: $v['bairro_lat']);
    $lng = $v['longitude'] ?: ($v['loc_lng'] ?: $v['bairro_lng']);
    if ($lat && $lng) {
        $visitasMapPoints[] = [
            'id' => (int)$v['id'],
            'lat' => (float)$lat,
            'lng' => (float)$lng,
            'data' => format_date($v['data_visita']),
            'hora' => format_time($v['horario']),
            'tipo' => $v['tipo_atividade'],
            'bairro' => $v['bairro_nome'],
            'localidade' => $v['localidade_nome'] ?? '',
            'resp' => $v['responsavel_nome'] ?? '',
            'status' => $v['status'],
            'desc' => mb_substr((string)$v['descricao'], 0, 140, 'UTF-8'),
        ];
    }
}

$openNew = !empty($_GET['novo']) && has_permission('visitas', 'criar');

$pageTitle = 'Visitas e Atividades';
$activeMenu = 'visitas';
$extraHead = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">';
$extraScripts = '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>'
    . '<script>
        SGT.bindBairroLocalidade("visBairro", "visLocalidade", ' . json_encode($editVisita['localidade_id'] ?? null) . ');
        let visPicker = null;
        const modalVisEl = document.getElementById("modalVisita");
        modalVisEl?.addEventListener("shown.bs.modal", function () {
            if (!visPicker) {
                visPicker = SGT.initMiniMapPicker("visMiniMap", "visLat", "visLng", SGT.defaultLat, SGT.defaultLng);
            } else {
                visPicker.invalidate();
            }
        });
        document.getElementById("visLocalidade")?.addEventListener("change", function () {
            const opt = this.options[this.selectedIndex];
            if (opt && opt.dataset.lat && opt.dataset.lng && visPicker) {
                visPicker.setPoint(parseFloat(opt.dataset.lat), parseFloat(opt.dataset.lng), true);
            }
        });

        // Mapa das visitas filtradas (aba Mapa)
        let visitsOverviewMap = null;
        const visPoints = ' . json_encode($visitasMapPoints, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ';
        document.getElementById("tabMapaVisitas")?.addEventListener("shown.bs.tab", function () {
            if (!visitsOverviewMap) {
                visitsOverviewMap = L.map("mapaVisitasLista").setView([SGT.defaultLat, SGT.defaultLng], SGT.defaultZoom);
                L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", { maxZoom: 19, attribution: "&copy; OpenStreetMap" }).addTo(visitsOverviewMap);
                const group = [];
                visPoints.forEach(function (p) {
                    const mk = L.marker([p.lat, p.lng]).addTo(visitsOverviewMap);
                    mk.bindPopup(`<strong>${SGT.esc(p.tipo)}</strong><br><span class="small text-muted">${SGT.esc(p.data)} às ${SGT.esc(p.hora)} · ${SGT.esc(p.bairro)}</span><br><span class="small">${SGT.esc(p.desc)}</span>`);
                    group.push(mk);
                });
                if (group.length > 0) {
                    visitsOverviewMap.fitBounds(L.featureGroup(group).getBounds().pad(0.15));
                }
            }
            setTimeout(function () { visitsOverviewMap.invalidateSize(); }, 200);
        });
        ' . (($editVisita || $openNew) ? 'bootstrap.Modal.getOrCreateInstance(modalVisEl).show();' : '') . '
    </script>';

include SGT_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-navy mb-0">Visitas e Atividades de Campo</h2>
        <p class="text-muted small mb-0">Histórico completo de ações territoriais com visualização em lista, mapa e calendário.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= e(url('admin/agenda.php?tipo=visita')) ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-calendar3 me-1"></i>Ver no Calendário
        </a>
        <?php if (has_permission('visitas', 'criar')): ?>
            <button type="button" class="btn btn-teal btn-sm" data-bs-toggle="modal" data-bs-target="#modalVisita">
                <i class="bi bi-plus-lg me-1"></i>Registrar Visita
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Filtros -->
<div class="sgt-card p-3 mb-3">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Buscar</label>
            <input type="text" name="q" class="form-control form-control-sm" value="<?= e($busca) ?>" placeholder="Descrição ou atividade...">
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Bairro</label>
            <select name="bairro_id" class="form-select form-select-sm">
                <option value="">Todos</option>
                <?php foreach ($bairros as $b): ?>
                    <option value="<?= (int)$b['id'] ?>" <?= $bairroFiltro === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['nome']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Tipo</label>
            <select name="tipo" class="form-select form-select-sm">
                <option value="">Todos</option>
                <?php foreach (visita_tipos_atividade() as $t): ?>
                    <option value="<?= e($t) ?>" <?= $tipoFiltro === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">De</label>
            <input type="date" name="data_inicio" class="form-control form-control-sm" value="<?= e($dataIni ?? '') ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Até</label>
            <input type="date" name="data_fim" class="form-control form-control-sm" value="<?= e($dataFim ?? '') ?>">
        </div>
        <div class="col-md-1 d-grid">
            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-search"></i></button>
        </div>
    </form>
</div>

<!-- Abas Lista / Mapa -->
<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item">
        <button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#paneListaVisitas" type="button">
            <i class="bi bi-table me-1"></i>Lista (<?= count($visitas) ?>)
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link fw-semibold" id="tabMapaVisitas" data-bs-toggle="tab" data-bs-target="#paneMapaVisitas" type="button">
            <i class="bi bi-map me-1"></i>Mapa (<?= count($visitasMapPoints) ?>)
        </button>
    </li>
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="paneListaVisitas">
        <div class="sgt-card">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                    <tr>
                        <th>Data / Hora</th>
                        <th>Tipo de Atividade</th>
                        <th>Bairro / Localidade</th>
                        <th>Responsável</th>
                        <th>Descrição</th>
                        <th>Status</th>
                        <th class="text-end">Ações</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($visitas)): ?>
                        <tr><td colspan="7" class="text-center py-4 text-muted">Nenhuma visita registrada para os filtros selecionados.</td></tr>
                    <?php else: ?>
                        <?php foreach ($visitas as $v): ?>
                            <?php
                            $stBadge = match ($v['status']) {
                                'realizada' => '<span class="badge badge-soft-success">Realizada</span>',
                                'agendada'  => '<span class="badge badge-soft-info">Agendada</span>',
                                default     => '<span class="badge badge-soft-secondary">Cancelada</span>',
                            };
                            ?>
                            <tr>
                                <td class="text-nowrap">
                                    <div class="fw-semibold text-navy"><?= e(format_date($v['data_visita'])) ?></div>
                                    <div class="small text-muted"><?= e(format_time($v['horario'])) ?></div>
                                </td>
                                <td class="fw-semibold"><?= e($v['tipo_atividade']) ?></td>
                                <td>
                                    <div><?= e($v['bairro_nome']) ?></div>
                                    <?php if (!empty($v['localidade_nome'])): ?>
                                        <div class="small text-muted"><?= e($v['localidade_nome']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small"><?= e($v['responsavel_nome'] ?: '—') ?></td>
                                <td class="small" style="max-width:280px;">
                                    <div class="text-truncate" title="<?= e($v['descricao']) ?>"><?= e($v['descricao']) ?></div>
                                    <?php if (!empty($v['observacoes'])): ?>
                                        <div class="text-muted text-truncate" style="font-size:0.78rem;">Obs: <?= e($v['observacoes']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= $stBadge ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if (has_permission('visitas', 'editar')): ?>
                                        <a href="<?= e(url('admin/visitas.php?editar=' . (int)$v['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Editar"><i class="bi bi-pencil"></i></a>
                                    <?php endif; ?>
                                    <?php if (has_permission('visitas', 'excluir')): ?>
                                        <form method="post" class="d-inline" data-confirm="Excluir este registro de visita?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="acao" value="excluir">
                                            <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Excluir"><i class="bi bi-trash"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="tab-pane fade" id="paneMapaVisitas">
        <div class="sgt-card p-2">
            <div id="mapaVisitasLista" style="height: 520px; border-radius: 10px;"></div>
        </div>
    </div>
</div>

<!-- Modal Cadastro / Edição -->
<?php if (has_permission('visitas', 'criar') || has_permission('visitas', 'editar')): ?>
<div class="modal fade" id="modalVisita" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar">
            <input type="hidden" name="id" value="<?= (int)($editVisita['id'] ?? 0) ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy"><?= $editVisita ? 'Editar Visita / Atividade' : 'Registrar Visita / Atividade' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Data *</label>
                        <input type="date" name="data_visita" class="form-control" required value="<?= e($editVisita['data_visita'] ?? date('Y-m-d')) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Horário *</label>
                        <input type="time" name="horario" class="form-control" required value="<?= e(isset($editVisita['horario']) ? substr((string)$editVisita['horario'], 0, 5) : date('H:i')) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Status *</label>
                        <select name="status" class="form-select">
                            <option value="realizada" <?= ($editVisita['status'] ?? 'realizada') === 'realizada' ? 'selected' : '' ?>>Realizada</option>
                            <option value="agendada" <?= ($editVisita['status'] ?? '') === 'agendada' ? 'selected' : '' ?>>Agendada</option>
                            <option value="cancelada" <?= ($editVisita['status'] ?? '') === 'cancelada' ? 'selected' : '' ?>>Cancelada</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Bairro *</label>
                        <select name="bairro_id" id="visBairro" class="form-select" required>
                            <option value="">Selecione o bairro</option>
                            <?php foreach ($bairros as $b): ?>
                                <option value="<?= (int)$b['id'] ?>" <?= (int)($editVisita['bairro_id'] ?? 0) === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Localidade</label>
                        <select name="localidade_id" id="visLocalidade" class="form-select" data-empty-label="Opcional" data-selected="<?= e($editVisita['localidade_id'] ?? '') ?>">
                            <option value="">Opcional</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Tipo de atividade *</label>
                        <select name="tipo_atividade" class="form-select" required>
                            <?php foreach (visita_tipos_atividade() as $t): ?>
                                <option value="<?= e($t) ?>" <?= ($editVisita['tipo_atividade'] ?? '') === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Responsável pelo registro *</label>
                        <select name="responsavel_id" class="form-select" required>
                            <?php foreach ($usuarios as $u): ?>
                                <option value="<?= (int)$u['id'] ?>" <?= (int)($editVisita['responsavel_id'] ?? $user['id']) === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Latitude</label>
                        <input type="text" name="latitude" id="visLat" class="form-control" value="<?= e($editVisita['latitude'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Longitude</label>
                        <input type="text" name="longitude" id="visLng" class="form-control" value="<?= e($editVisita['longitude'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <div class="small text-muted mb-1">Marque o local da visita no mapa (opcional):</div>
                        <div id="visMiniMap" class="mini-map-picker"></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Descrição da atividade *</label>
                        <textarea name="descricao" class="form-control" rows="3" required><?= e($editVisita['descricao'] ?? '') ?></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Observações</label>
                        <textarea name="observacoes" class="form-control" rows="2"><?= e($editVisita['observacoes'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <a href="<?= e(url('admin/visitas.php')) ?>" class="btn btn-light">Cancelar</a>
                <button type="submit" class="btn btn-teal">Salvar Visita</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
