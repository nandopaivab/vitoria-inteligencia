<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_permission('localidades', 'ver');
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $acao = (string)($_POST['acao'] ?? '');

    if ($acao === 'salvar') {
        $id = (int)($_POST['id'] ?? 0);
        require_permission('localidades', $id > 0 ? 'editar' : 'criar');

        $bairroId = (int)($_POST['bairro_id'] ?? 0);
        $nome     = trim((string)($_POST['nome'] ?? ''));
        $tipo     = trim((string)($_POST['tipo'] ?? 'Equipamento Público'));
        $endereco = trim((string)($_POST['endereco'] ?? ''));
        $ref      = trim((string)($_POST['ponto_referencia'] ?? ''));
        $lat      = sanitize_coord($_POST['latitude'] ?? null, -90, 90);
        $lng      = sanitize_coord($_POST['longitude'] ?? null, -180, 180);
        $obs      = trim((string)($_POST['observacoes'] ?? ''));
        $ativo    = isset($_POST['ativo']) ? 1 : 0;

        if ($bairroId <= 0 || $nome === '') {
            flash_set('danger', 'Informe o bairro e o nome da localidade.');
            redirect('admin/localidades.php');
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE localidades SET bairro_id=:bid, nome=:nome, tipo=:tipo, endereco=:end,
                 ponto_referencia=:ref, latitude=:lat, longitude=:lng, observacoes=:obs, ativo=:ativo
                 WHERE id=:id'
            );
            $stmt->execute([
                ':bid' => $bairroId, ':nome' => $nome, ':tipo' => $tipo, ':end' => $endereco ?: null,
                ':ref' => $ref ?: null, ':lat' => $lat, ':lng' => $lng, ':obs' => $obs ?: null,
                ':ativo' => $ativo, ':id' => $id,
            ]);
            audit_log('localidades', 'editar', $id, "Localidade '{$nome}' atualizada");
            flash_set('success', 'Localidade atualizada com sucesso.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO localidades (bairro_id, nome, tipo, endereco, ponto_referencia, latitude, longitude, observacoes, ativo, criado_por)
                 VALUES (:bid, :nome, :tipo, :end, :ref, :lat, :lng, :obs, :ativo, :uid)'
            );
            $stmt->execute([
                ':bid' => $bairroId, ':nome' => $nome, ':tipo' => $tipo, ':end' => $endereco ?: null,
                ':ref' => $ref ?: null, ':lat' => $lat, ':lng' => $lng, ':obs' => $obs ?: null,
                ':ativo' => $ativo, ':uid' => (int)$user['id'],
            ]);
            $newId = (int)$pdo->lastInsertId();
            audit_log('localidades', 'criar', $newId, "Localidade '{$nome}' cadastrada");
            flash_set('success', 'Localidade cadastrada com sucesso.');
        }
        redirect('admin/localidades.php');
    }

    if ($acao === 'excluir') {
        require_permission('localidades', 'excluir');
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM localidades WHERE id = :id')->execute([':id' => $id]);
        audit_log('localidades', 'excluir', $id, 'Localidade excluída');
        flash_set('success', 'Localidade excluída com sucesso.');
        redirect('admin/localidades.php');
    }

    if ($acao === 'importar_pmv') {
        require_permission('localidades', 'criar');
        $qtd = import_vitoria_equipamentos_pmv((int)$user['id']);
        audit_log('localidades', 'importar_pmv_geoweb', null, "Importados {$qtd} equipamentos públicos oficiais da PMV (GeoWeb)");
        if ($qtd > 0) {
            flash_set('success', "{$qtd} equipamento(s) público(s) oficial(is) da PMV (GeoWeb) importado(s) com sucesso!");
        } else {
            flash_set('info', 'Todos os equipamentos públicos oficiais da PMV já constam no cadastro (ou importe os bairros de Vitória/ES primeiro).');
        }
        redirect('admin/localidades.php');
    }
}

$busca = trim((string)($_GET['q'] ?? ''));
$bairroFiltro = (int)($_GET['bairro_id'] ?? 0);
$tipoFiltro = trim((string)($_GET['tipo'] ?? ''));

$where = ['1=1'];
$params = [];
if ($busca !== '') {
    $where[] = '(l.nome LIKE :q OR l.endereco LIKE :q2)';
    $params[':q'] = '%' . $busca . '%';
    $params[':q2'] = '%' . $busca . '%';
}
if ($bairroFiltro > 0) {
    $where[] = 'l.bairro_id = :bid';
    $params[':bid'] = $bairroFiltro;
}
if ($tipoFiltro !== '') {
    $where[] = 'l.tipo = :tipo';
    $params[':tipo'] = $tipoFiltro;
}

$stmt = $pdo->prepare(
    'SELECT l.*, b.nome AS bairro_nome,
            (SELECT COUNT(*) FROM visitas v WHERE v.localidade_id = l.id) AS qtd_visitas,
            (SELECT COUNT(*) FROM demandas d WHERE d.localidade_id = l.id) AS qtd_demandas
     FROM localidades l
     INNER JOIN bairros b ON b.id = l.bairro_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY b.nome ASC, l.nome ASC'
);
$stmt->execute($params);
$localidades = $stmt->fetchAll();

$bairros = $pdo->query('SELECT id, nome, latitude, longitude FROM bairros WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();

$editLoc = null;
if (!empty($_GET['editar']) && has_permission('localidades', 'editar')) {
    $stE = $pdo->prepare('SELECT * FROM localidades WHERE id = :id LIMIT 1');
    $stE->execute([':id' => (int)$_GET['editar']]);
    $editLoc = $stE->fetch() ?: null;
}

$pageTitle = 'Localidades';
$activeMenu = 'localidades';
$extraHead = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">';
$extraScripts = '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>'
    . '<script>
        let locPicker = null;
        const modalLocEl = document.getElementById("modalLocalidade");
        modalLocEl?.addEventListener("shown.bs.modal", function () {
            if (!locPicker) {
                locPicker = SGT.initMiniMapPicker("locMiniMap", "locLat", "locLng", SGT.defaultLat, SGT.defaultLng);
            } else {
                locPicker.invalidate();
            }
        });
        document.getElementById("locBairroSelect")?.addEventListener("change", function () {
            const opt = this.options[this.selectedIndex];
            if (opt && opt.dataset.lat && opt.dataset.lng && locPicker && !document.getElementById("locLat").value) {
                locPicker.setPoint(parseFloat(opt.dataset.lat), parseFloat(opt.dataset.lng), true);
            }
        });
        async function verHistoricoLoc(id) {
            const body = document.getElementById("histLocBody");
            const title = document.getElementById("histLocTitle");
            body.innerHTML = "<div class=\"text-center py-4 text-muted\">Carregando...</div>";
            bootstrap.Modal.getOrCreateInstance(document.getElementById("modalHistLoc")).show();
            const res = await fetch(SGT.baseUrl + "/api/localidades.php?action=historico&id=" + id, { headers: { Accept: "application/json" } });
            const d = await res.json();
            if (!d.ok) { body.innerHTML = "<div class=\"alert alert-danger\">Erro ao carregar histórico.</div>"; return; }
            title.textContent = "Histórico — " + d.localidade.nome;
            const vis = (d.visitas || []).map(v => `<li class="list-group-item small"><strong>${SGT.esc(v.data_visita)}</strong> — ${SGT.esc(v.tipo_atividade)} (${SGT.esc(v.responsavel_nome || "")})<br><span class="text-muted">${SGT.esc(v.descricao)}</span></li>`).join("") || "<li class=\"list-group-item small text-muted\">Nenhuma visita registrada.</li>";
            const dem = (d.demandas || []).map(x => `<li class="list-group-item small"><a href="${SGT.baseUrl}/admin/demandas.php?ver=${x.id}" class="fw-semibold text-decoration-none">${SGT.esc(x.identificador)}</a> — ${SGT.esc(x.titulo)} <span class="badge bg-light text-dark">${SGT.esc(x.status)}</span></li>`).join("") || "<li class=\"list-group-item small text-muted\">Nenhuma demanda registrada.</li>";
            body.innerHTML = `<h6 class="fw-bold text-navy">Visitas (${d.visitas.length})</h6><ul class="list-group mb-3">${vis}</ul><h6 class="fw-bold text-navy">Demandas (${d.demandas.length})</h6><ul class="list-group">${dem}</ul>`;
        }
        ' . ($editLoc ? 'bootstrap.Modal.getOrCreateInstance(modalLocEl).show();' : '') . '
    </script>';

include SGT_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-navy mb-0">Localidades e Pontos de Referência</h2>
        <p class="text-muted small mb-0">Equipamentos públicos, associações, praças, vias e pontos acompanhados por bairro.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('admin/bairros.php')) ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-signpost-2 me-1"></i>Ver Bairros
        </a>
        <?php if (has_permission('localidades', 'criar')): ?>
            <form method="post" class="m-0" data-confirm="Importar os equipamentos públicos oficiais da PMV/GeoWeb (Unidades de Saúde, EMEFs, CMEIs, Praças, Parques, Esporte e Assistência Social) que ainda não estiverem cadastrados?">
                <?= csrf_field() ?>
                <input type="hidden" name="acao" value="importar_pmv">
                <button type="submit" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-cloud-download me-1"></i>Importar Equipamentos PMV (GeoWeb)
                </button>
            </form>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalLocalidade">
                <i class="bi bi-plus-lg me-1"></i>Nova Localidade
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Filtros -->
<div class="sgt-card p-3 mb-3">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Buscar</label>
            <input type="text" name="q" class="form-control form-control-sm" value="<?= e($busca) ?>" placeholder="Nome ou endereço...">
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Bairro</label>
            <select name="bairro_id" class="form-select form-select-sm">
                <option value="">Todos</option>
                <?php foreach ($bairros as $b): ?>
                    <option value="<?= (int)$b['id'] ?>" <?= $bairroFiltro === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['nome']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Tipo</label>
            <select name="tipo" class="form-select form-select-sm">
                <option value="">Todos</option>
                <?php foreach (localidade_tipos() as $t): ?>
                    <option value="<?= e($t) ?>" <?= $tipoFiltro === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm flex-fill">Filtrar</button>
            <a href="<?= e(url('admin/localidades.php')) ?>" class="btn btn-outline-secondary btn-sm">Limpar</a>
        </div>
    </form>
</div>

<!-- Tabela -->
<div class="sgt-card">
    <div class="sgt-card-header">
        <span class="fw-semibold small text-navy"><?= count($localidades) ?> localidade(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
            <tr>
                <th>Localidade</th>
                <th>Tipo</th>
                <th>Bairro</th>
                <th>Endereço</th>
                <th class="text-center">Visitas</th>
                <th class="text-center">Demandas</th>
                <th>Status</th>
                <th class="text-end">Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($localidades)): ?>
                <tr><td colspan="8" class="text-center py-4 text-muted">Nenhuma localidade cadastrada.</td></tr>
            <?php else: ?>
                <?php foreach ($localidades as $l): ?>
                    <tr>
                        <td class="fw-semibold text-navy"><?= e($l['nome']) ?></td>
                        <td><span class="badge badge-soft-teal"><?= e($l['tipo']) ?></span></td>
                        <td><?= e($l['bairro_nome']) ?></td>
                        <td class="small text-muted"><?= e($l['endereco'] ?: '—') ?></td>
                        <td class="text-center"><span class="badge badge-soft-info"><?= (int)$l['qtd_visitas'] ?></span></td>
                        <td class="text-center"><span class="badge badge-soft-primary"><?= (int)$l['qtd_demandas'] ?></span></td>
                        <td><?= (int)$l['ativo'] === 1 ? '<span class="badge badge-soft-success">Ativa</span>' : '<span class="badge badge-soft-secondary">Inativa</span>' ?></td>
                        <td class="text-end text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="verHistoricoLoc(<?= (int)$l['id'] ?>)" title="Histórico">
                                <i class="bi bi-clock-history"></i>
                            </button>
                            <?php if (has_permission('localidades', 'editar')): ?>
                                <a href="<?= e(url('admin/localidades.php?editar=' . (int)$l['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Editar"><i class="bi bi-pencil"></i></a>
                            <?php endif; ?>
                            <?php if (has_permission('localidades', 'excluir')): ?>
                                <form method="post" class="d-inline" data-confirm="Excluir esta localidade?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="acao" value="excluir">
                                    <input type="hidden" name="id" value="<?= (int)$l['id'] ?>">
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

<!-- Modal Cadastro / Edição -->
<?php if (has_permission('localidades', 'criar') || has_permission('localidades', 'editar')): ?>
<div class="modal fade" id="modalLocalidade" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar">
            <input type="hidden" name="id" value="<?= (int)($editLoc['id'] ?? 0) ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy"><?= $editLoc ? 'Editar Localidade' : 'Nova Localidade' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Bairro *</label>
                        <select name="bairro_id" id="locBairroSelect" class="form-select" required>
                            <option value="">Selecione o bairro</option>
                            <?php foreach ($bairros as $b): ?>
                                <option value="<?= (int)$b['id'] ?>" data-lat="<?= e($b['latitude']) ?>" data-lng="<?= e($b['longitude']) ?>"
                                    <?= (int)($editLoc['bairro_id'] ?? 0) === (int)$b['id'] ? 'selected' : '' ?>>
                                    <?= e($b['nome']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Tipo *</label>
                        <select name="tipo" class="form-select" required>
                            <?php foreach (localidade_tipos() as $t): ?>
                                <option value="<?= e($t) ?>" <?= ($editLoc['tipo'] ?? '') === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Nome da localidade *</label>
                        <input type="text" name="nome" class="form-control" required value="<?= e($editLoc['nome'] ?? '') ?>">
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="ativo" id="locAtivo" value="1" <?= !isset($editLoc) || (int)$editLoc['ativo'] === 1 ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="locAtivo">Localidade ativa</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Endereço</label>
                        <input type="text" name="endereco" class="form-control" value="<?= e($editLoc['endereco'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Ponto de referência</label>
                        <input type="text" name="ponto_referencia" class="form-control" value="<?= e($editLoc['ponto_referencia'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Latitude</label>
                        <input type="text" name="latitude" id="locLat" class="form-control" value="<?= e($editLoc['latitude'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Longitude</label>
                        <input type="text" name="longitude" id="locLng" class="form-control" value="<?= e($editLoc['longitude'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <div class="small text-muted mb-1">Clique no mapa para marcar a localização exata:</div>
                        <div id="locMiniMap" class="mini-map-picker"></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Observações</label>
                        <textarea name="observacoes" class="form-control" rows="2"><?= e($editLoc['observacoes'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <a href="<?= e(url('admin/localidades.php')) ?>" class="btn btn-light">Cancelar</a>
                <button type="submit" class="btn btn-primary">Salvar Localidade</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Modal Histórico -->
<div class="modal fade" id="modalHistLoc" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy" id="histLocTitle">Histórico</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="histLocBody"></div>
        </div>
    </div>
</div>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
