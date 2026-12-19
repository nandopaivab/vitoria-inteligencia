<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_permission('bairros', 'ver');
$pdo = db();

// Ações POST (criar, editar, excluir, importar malha oficial Vitória/ES)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $acao = (string)($_POST['acao'] ?? '');

    if ($acao === 'salvar') {
        $id = (int)($_POST['id'] ?? 0);
        require_permission('bairros', $id > 0 ? 'editar' : 'criar');

        $nome   = trim((string)($_POST['nome'] ?? ''));
        $regiao = trim((string)($_POST['regiao_administrativa'] ?? ''));
        $cod    = trim((string)($_POST['codigo_municipal'] ?? ''));
        $lat    = sanitize_coord($_POST['latitude'] ?? null, -90, 90);
        $lng    = sanitize_coord($_POST['longitude'] ?? null, -180, 180);
        $pop    = $_POST['populacao_estimada'] !== '' ? max(0, (int)$_POST['populacao_estimada']) : null;
        $obs    = trim((string)($_POST['observacoes'] ?? ''));
        $ativo  = isset($_POST['ativo']) ? 1 : 0;

        if ($nome === '') {
            flash_set('danger', 'Informe o nome do bairro.');
            redirect('admin/bairros.php');
        }

        try {
            if ($id > 0) {
                $stmt = $pdo->prepare(
                    'UPDATE bairros SET nome=:nome, regiao_administrativa=:reg, codigo_municipal=:cod,
                     latitude=:lat, longitude=:lng, populacao_estimada=:pop, observacoes=:obs, ativo=:ativo
                     WHERE id=:id'
                );
                $stmt->execute([
                    ':nome' => $nome, ':reg' => $regiao ?: null, ':cod' => $cod ?: null,
                    ':lat' => $lat, ':lng' => $lng, ':pop' => $pop, ':obs' => $obs ?: null,
                    ':ativo' => $ativo, ':id' => $id,
                ]);
                audit_log('bairros', 'editar', $id, "Bairro '{$nome}' atualizado");
                flash_set('success', 'Bairro atualizado com sucesso.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO bairros (nome, regiao_administrativa, codigo_municipal, latitude, longitude, populacao_estimada, observacoes, ativo, criado_por)
                     VALUES (:nome, :reg, :cod, :lat, :lng, :pop, :obs, :ativo, :uid)'
                );
                $stmt->execute([
                    ':nome' => $nome, ':reg' => $regiao ?: null, ':cod' => $cod ?: null,
                    ':lat' => $lat, ':lng' => $lng, ':pop' => $pop, ':obs' => $obs ?: null,
                    ':ativo' => $ativo, ':uid' => (int)$user['id'],
                ]);
                $newId = (int)$pdo->lastInsertId();
                audit_log('bairros', 'criar', $newId, "Bairro '{$nome}' cadastrado");
                flash_set('success', 'Bairro cadastrado com sucesso.');
            }
        } catch (PDOException $e) {
            flash_set('danger', 'Não foi possível salvar o bairro (verifique se já existe bairro com este nome).');
        }
        redirect('admin/bairros.php');
    }

    if ($acao === 'excluir') {
        require_permission('bairros', 'excluir');
        $id = (int)($_POST['id'] ?? 0);
        try {
            $stmt = $pdo->prepare('DELETE FROM bairros WHERE id = :id');
            $stmt->execute([':id' => $id]);
            audit_log('bairros', 'excluir', $id, 'Bairro removido');
            flash_set('success', 'Bairro excluído com sucesso.');
        } catch (PDOException) {
            flash_set('warning', 'Este bairro possui localidades, visitas ou demandas vinculadas e não pode ser excluído. Você pode inativá-lo editando o registro.');
        }
        redirect('admin/bairros.php');
    }

    if ($acao === 'importar_vitoria') {
        require_permission('bairros', 'criar');
        $refFile = SGT_ROOT . '/install/vitoria_bairros.php';
        if (is_file($refFile)) {
            $lista = require $refFile;
            $stmt = $pdo->prepare(
                'INSERT IGNORE INTO bairros (nome, regiao_administrativa, latitude, longitude, ativo, criado_por)
                 VALUES (:n, :r, :lat, :lng, 1, :uid)'
            );
            $count = 0;
            foreach ($lista as $b) {
                $stmt->execute([
                    ':n' => $b['nome'], ':r' => $b['regiao'],
                    ':lat' => $b['lat'], ':lng' => $b['lng'], ':uid' => (int)$user['id'],
                ]);
                $count += $stmt->rowCount();
            }
            audit_log('bairros', 'importar_malha_vitoria', null, "Importados {$count} bairros oficiais de Vitória/ES");
            flash_set('success', "{$count} bairro(s) da malha oficial de Vitória/ES importado(s).");
        }
        redirect('admin/bairros.php');
    }
}

// Filtros
$busca = trim((string)($_GET['q'] ?? ''));
$regiaoFiltro = trim((string)($_GET['regiao'] ?? ''));
$where = ['1=1'];
$params = [];
if ($busca !== '') {
    $where[] = '(b.nome LIKE :q OR b.codigo_municipal LIKE :q2)';
    $params[':q'] = '%' . $busca . '%';
    $params[':q2'] = '%' . $busca . '%';
}
if ($regiaoFiltro !== '') {
    $where[] = 'b.regiao_administrativa = :reg';
    $params[':reg'] = $regiaoFiltro;
}

$stmt = $pdo->prepare(
    'SELECT b.*,
            (SELECT COUNT(*) FROM localidades l WHERE l.bairro_id = b.id) AS qtd_localidades,
            (SELECT COUNT(*) FROM visitas v WHERE v.bairro_id = b.id) AS qtd_visitas,
            (SELECT COUNT(*) FROM demandas d WHERE d.bairro_id = b.id) AS qtd_demandas
     FROM bairros b
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY b.nome ASC'
);
$stmt->execute($params);
$bairros = $stmt->fetchAll();

$regioes = $pdo->query("SELECT DISTINCT regiao_administrativa FROM bairros WHERE regiao_administrativa IS NOT NULL AND regiao_administrativa <> '' ORDER BY regiao_administrativa ASC")->fetchAll(PDO::FETCH_COLUMN);

$editBairro = null;
if (!empty($_GET['editar']) && has_permission('bairros', 'editar')) {
    $stE = $pdo->prepare('SELECT * FROM bairros WHERE id = :id LIMIT 1');
    $stE->execute([':id' => (int)$_GET['editar']]);
    $editBairro = $stE->fetch() ?: null;
}

$pageTitle = 'Bairros';
$activeMenu = 'bairros';
$extraHead = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">';
$extraScripts = '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>'
    . '<script>
        let bairroPicker = null;
        const modalEl = document.getElementById("modalBairro");
        modalEl?.addEventListener("shown.bs.modal", function () {
            if (!bairroPicker) {
                bairroPicker = SGT.initMiniMapPicker("bairroMiniMap", "bLat", "bLng", SGT.defaultLat, SGT.defaultLng);
            } else {
                bairroPicker.invalidate();
            }
        });
        ' . ($editBairro ? 'bootstrap.Modal.getOrCreateInstance(modalEl).show();' : '') . '
    </script>';

include SGT_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-navy mb-0">Bairros e Divisão Territorial</h2>
        <p class="text-muted small mb-0">Gerencie os bairros cadastrados e suas coordenadas centrais de referência.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('admin/localidades.php')) ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-geo-alt me-1"></i>Ver Localidades
        </a>
        <?php if (has_permission('bairros', 'criar')): ?>
            <form method="post" class="m-0" data-confirm="Importar os bairros oficiais de Vitória/ES que ainda não estiverem cadastrados?">
                <?= csrf_field() ?>
                <input type="hidden" name="acao" value="importar_vitoria">
                <button type="submit" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-cloud-download me-1"></i>Importar Bairros Vitória/ES
                </button>
            </form>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalBairro"
                    onclick="if(window.location.search.includes('editar')) window.location='<?= e(url('admin/bairros.php')) ?>'">
                <i class="bi bi-plus-lg me-1"></i>Novo Bairro
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Filtros -->
<div class="sgt-card p-3 mb-3">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label small fw-semibold mb-1">Buscar bairro</label>
            <input type="text" name="q" class="form-control form-control-sm" value="<?= e($busca) ?>" placeholder="Nome ou código municipal...">
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-semibold mb-1">Região Administrativa</label>
            <select name="regiao" class="form-select form-select-sm">
                <option value="">Todas as regiões</option>
                <?php foreach ($regioes as $r): ?>
                    <option value="<?= e((string)$r) ?>" <?= $regiaoFiltro === $r ? 'selected' : '' ?>><?= e((string)$r) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm flex-fill"><i class="bi bi-search me-1"></i>Filtrar</button>
            <a href="<?= e(url('admin/bairros.php')) ?>" class="btn btn-outline-secondary btn-sm">Limpar</a>
        </div>
    </form>
</div>

<!-- Tabela -->
<div class="sgt-card">
    <div class="sgt-card-header">
        <span class="fw-semibold small text-navy"><?= count($bairros) ?> bairro(s) encontrado(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
            <tr>
                <th>Bairro</th>
                <th>Região Administrativa</th>
                <th>Coordenadas</th>
                <th class="text-center">Localidades</th>
                <th class="text-center">Visitas</th>
                <th class="text-center">Demandas</th>
                <th>Status</th>
                <th class="text-end">Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($bairros)): ?>
                <tr>
                    <td colspan="8" class="text-center py-4 text-muted">
                        Nenhum bairro cadastrado. Cadastre manualmente ou utilize "Importar Bairros Vitória/ES".
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($bairros as $b): ?>
                    <tr>
                        <td class="fw-semibold text-navy"><?= e($b['nome']) ?></td>
                        <td><?= e($b['regiao_administrativa'] ?: '—') ?></td>
                        <td class="small text-muted">
                            <?php if ($b['latitude'] && $b['longitude']): ?>
                                <?= e($b['latitude']) ?>, <?= e($b['longitude']) ?>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><span class="badge badge-soft-teal"><?= (int)$b['qtd_localidades'] ?></span></td>
                        <td class="text-center"><span class="badge badge-soft-info"><?= (int)$b['qtd_visitas'] ?></span></td>
                        <td class="text-center"><span class="badge badge-soft-primary"><?= (int)$b['qtd_demandas'] ?></span></td>
                        <td>
                            <?= (int)$b['ativo'] === 1
                                ? '<span class="badge badge-soft-success">Ativo</span>'
                                : '<span class="badge badge-soft-secondary">Inativo</span>' ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?php if (has_permission('bairros', 'editar')): ?>
                                <a href="<?= e(url('admin/bairros.php?editar=' . (int)$b['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Editar">
                                    <i class="bi bi-pencil"></i>
                                </a>
                            <?php endif; ?>
                            <?php if (has_permission('bairros', 'excluir')): ?>
                                <form method="post" class="d-inline" data-confirm="Deseja realmente excluir este bairro?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="acao" value="excluir">
                                    <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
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
<?php if (has_permission('bairros', 'criar') || has_permission('bairros', 'editar')): ?>
<div class="modal fade" id="modalBairro" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar">
            <input type="hidden" name="id" value="<?= (int)($editBairro['id'] ?? 0) ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy"><?= $editBairro ? 'Editar Bairro' : 'Cadastrar Novo Bairro' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Nome do Bairro *</label>
                        <input type="text" name="nome" class="form-control" required value="<?= e($editBairro['nome'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Região Administrativa</label>
                        <input type="text" name="regiao_administrativa" class="form-control" value="<?= e($editBairro['regiao_administrativa'] ?? '') ?>" placeholder="Ex: Centro, Praia do Canto, Maruípe...">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Código Municipal / IBGE</label>
                        <input type="text" name="codigo_municipal" class="form-control" value="<?= e($editBairro['codigo_municipal'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">População estimada</label>
                        <input type="number" name="populacao_estimada" class="form-control" min="0" value="<?= e($editBairro['populacao_estimada'] ?? '') ?>">
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="ativo" id="bAtivo" value="1" <?= !isset($editBairro) || (int)$editBairro['ativo'] === 1 ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="bAtivo">Bairro ativo</label>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Latitude central</label>
                        <input type="text" name="latitude" id="bLat" class="form-control" value="<?= e($editBairro['latitude'] ?? '') ?>" placeholder="-20.3155">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Longitude central</label>
                        <input type="text" name="longitude" id="bLng" class="form-control" value="<?= e($editBairro['longitude'] ?? '') ?>" placeholder="-40.3128">
                    </div>
                    <div class="col-12">
                        <div class="small text-muted mb-1">Clique no mapa abaixo para definir as coordenadas centrais:</div>
                        <div id="bairroMiniMap" class="mini-map-picker"></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Observações</label>
                        <textarea name="observacoes" class="form-control" rows="2"><?= e($editBairro['observacoes'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <a href="<?= e(url('admin/bairros.php')) ?>" class="btn btn-light">Cancelar</a>
                <button type="submit" class="btn btn-primary">Salvar Bairro</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
