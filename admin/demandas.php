<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_permission('demandas', 'ver');
$pdo = db();
$statusMap = demanda_statuses();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $acao = (string)($_POST['acao'] ?? '');

    if ($acao === 'salvar') {
        $id = (int)($_POST['id'] ?? 0);
        require_permission('demandas', $id > 0 ? 'editar' : 'criar');

        $titulo    = trim((string)($_POST['titulo'] ?? ''));
        $descricao = trim((string)($_POST['descricao'] ?? ''));
        $catId     = (int)($_POST['categoria_id'] ?? 0);
        $bairroId  = (int)($_POST['bairro_id'] ?? 0);
        $locId     = !empty($_POST['localidade_id']) ? (int)$_POST['localidade_id'] : null;
        $dataReg   = sanitize_date($_POST['data_registro'] ?? null) ?? date('Y-m-d');
        $status    = (string)($_POST['status'] ?? 'nova');
        if (!array_key_exists($status, $statusMap)) {
            $status = 'nova';
        }
        $prio = (string)($_POST['prioridade'] ?? 'media');
        if (!in_array($prio, ['baixa', 'media', 'alta', 'urgente'], true)) {
            $prio = 'media';
        }
        $respId = !empty($_POST['responsavel_id']) ? (int)$_POST['responsavel_id'] : null;
        $lat    = sanitize_coord($_POST['latitude'] ?? null, -90, 90);
        $lng    = sanitize_coord($_POST['longitude'] ?? null, -180, 180);

        if ($titulo === '' || $descricao === '' || $catId <= 0 || $bairroId <= 0) {
            flash_set('danger', 'Preencha título, descrição, categoria e bairro.');
            redirect('admin/demandas.php');
        }

        if ($id > 0) {
            $stOld = $pdo->prepare('SELECT status FROM demandas WHERE id = :id LIMIT 1');
            $stOld->execute([':id' => $id]);
            $oldStatus = (string)$stOld->fetchColumn();
            $concluidaEm = ($status === 'concluida' && $oldStatus !== 'concluida') ? date('Y-m-d H:i:s') : null;
            $stmt = $pdo->prepare(
                'UPDATE demandas SET titulo=:tit, descricao=:desc, categoria_id=:cid, bairro_id=:bid, localidade_id=:lid,
                 latitude=:lat, longitude=:lng, data_registro=:dt, status=:st, prioridade=:prio, responsavel_id=:rid,
                 concluida_em = COALESCE(:conc, concluida_em)
                 WHERE id=:id'
            );
            $stmt->execute([
                ':tit' => $titulo, ':desc' => $descricao, ':cid' => $catId, ':bid' => $bairroId, ':lid' => $locId,
                ':lat' => $lat, ':lng' => $lng, ':dt' => $dataReg, ':st' => $status, ':prio' => $prio,
                ':rid' => $respId, ':conc' => $concluidaEm, ':id' => $id,
            ]);
            if ($oldStatus !== $status) {
                $pdo->prepare(
                    'INSERT INTO demanda_historico (demanda_id, status_anterior, status_novo, comentario, usuario_id)
                     VALUES (:did, :sa, :sn, :com, :uid)'
                )->execute([
                    ':did' => $id, ':sa' => $oldStatus, ':sn' => $status,
                    ':com' => 'Status alterado na edição do cadastro.', ':uid' => (int)$user['id'],
                ]);
            }
            audit_log('demandas', 'editar', $id, "Demanda #{$id} atualizada ({$status})");
            flash_set('success', 'Demanda atualizada com sucesso.');
            redirect('admin/demandas.php?ver=' . $id);
        } else {
            $ident = generate_demanda_identificador();
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO demandas (identificador, titulo, descricao, categoria_id, bairro_id, localidade_id, latitude, longitude, data_registro, status, prioridade, responsavel_id, criado_por, concluida_em)
                     VALUES (:ident, :tit, :desc, :cid, :bid, :lid, :lat, :lng, :dt, :st, :prio, :rid, :uid, :conc)'
                );
                $stmt->execute([
                    ':ident' => $ident, ':tit' => $titulo, ':desc' => $descricao, ':cid' => $catId,
                    ':bid' => $bairroId, ':lid' => $locId, ':lat' => $lat, ':lng' => $lng,
                    ':dt' => $dataReg, ':st' => $status, ':prio' => $prio, ':rid' => $respId,
                    ':uid' => (int)$user['id'], ':conc' => $status === 'concluida' ? date('Y-m-d H:i:s') : null,
                ]);
                $newId = (int)$pdo->lastInsertId();
                $pdo->prepare(
                    'INSERT INTO demanda_historico (demanda_id, status_anterior, status_novo, comentario, usuario_id)
                     VALUES (:did, NULL, :sn, :com, :uid)'
                )->execute([
                    ':did' => $newId, ':sn' => $status, ':com' => 'Demanda cadastrada no sistema.', ':uid' => (int)$user['id'],
                ]);
                $pdo->commit();
                audit_log('demandas', 'criar', $newId, "Demanda {$ident} cadastrada");
                flash_set('success', "Demanda {$ident} cadastrada com sucesso.");
                redirect('admin/demandas.php?ver=' . $newId);
            } catch (Throwable) {
                $pdo->rollBack();
                flash_set('danger', 'Erro ao cadastrar demanda.');
                redirect('admin/demandas.php');
            }
        }
    }

    if ($acao === 'atualizar_historico') {
        require_permission('demandas', 'editar');
        $demandaId = (int)($_POST['demanda_id'] ?? 0);
        $novoStatus = (string)($_POST['status_novo'] ?? '');
        $comentario = trim((string)($_POST['comentario'] ?? ''));

        if ($demandaId <= 0 || !array_key_exists($novoStatus, $statusMap) || $comentario === '') {
            flash_set('danger', 'Informe o status e o comentário da atualização.');
            redirect('admin/demandas.php?ver=' . $demandaId);
        }

        $stCur = $pdo->prepare('SELECT status, identificador FROM demandas WHERE id = :id LIMIT 1');
        $stCur->execute([':id' => $demandaId]);
        $cur = $stCur->fetch();
        if ($cur) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare(
                    'INSERT INTO demanda_historico (demanda_id, status_anterior, status_novo, comentario, usuario_id)
                     VALUES (:did, :sa, :sn, :com, :uid)'
                )->execute([
                    ':did' => $demandaId, ':sa' => $cur['status'], ':sn' => $novoStatus,
                    ':com' => $comentario, ':uid' => (int)$user['id'],
                ]);
                $pdo->prepare(
                    "UPDATE demandas SET status = :st, concluida_em = CASE WHEN :st2 = 'concluida' THEN COALESCE(concluida_em, NOW()) ELSE concluida_em END WHERE id = :id"
                )->execute([':st' => $novoStatus, ':st2' => $novoStatus, ':id' => $demandaId]);
                $pdo->commit();
                audit_log('demandas', 'tramitar', $demandaId, "Demanda {$cur['identificador']} alterada de {$cur['status']} para {$novoStatus}");
                flash_set('success', 'Atualização registrada no histórico da demanda.');
            } catch (Throwable) {
                $pdo->rollBack();
                flash_set('danger', 'Falha ao registrar atualização.');
            }
        }
        redirect('admin/demandas.php?ver=' . $demandaId);
    }

    if ($acao === 'excluir') {
        require_permission('demandas', 'excluir');
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM demandas WHERE id = :id')->execute([':id' => $id]);
        audit_log('demandas', 'excluir', $id, "Demanda #{$id} excluída");
        flash_set('success', 'Demanda excluída com sucesso.');
        redirect('admin/demandas.php');
    }
}

// Filtros
$busca        = trim((string)($_GET['q'] ?? ''));
$catFiltro    = (int)($_GET['categoria_id'] ?? 0);
$bairroFiltro = (int)($_GET['bairro_id'] ?? 0);
$statusFiltro = trim((string)($_GET['status'] ?? ''));
$dataIni      = sanitize_date($_GET['data_inicio'] ?? null);
$dataFim      = sanitize_date($_GET['data_fim'] ?? null);

$where = ['1=1'];
$params = [];
if ($busca !== '') {
    $where[] = '(d.identificador LIKE :q OR d.titulo LIKE :q2 OR d.descricao LIKE :q3)';
    $params[':q'] = '%' . $busca . '%';
    $params[':q2'] = '%' . $busca . '%';
    $params[':q3'] = '%' . $busca . '%';
}
if ($catFiltro > 0) {
    $where[] = 'd.categoria_id = :cid';
    $params[':cid'] = $catFiltro;
}
if ($bairroFiltro > 0) {
    $where[] = 'd.bairro_id = :bid';
    $params[':bid'] = $bairroFiltro;
}
if ($statusFiltro !== '' && array_key_exists($statusFiltro, $statusMap)) {
    $where[] = 'd.status = :st';
    $params[':st'] = $statusFiltro;
}
if ($dataIni) {
    $where[] = 'd.data_registro >= :di';
    $params[':di'] = $dataIni;
}
if ($dataFim) {
    $where[] = 'd.data_registro <= :df';
    $params[':df'] = $dataFim;
}

$stmt = $pdo->prepare(
    'SELECT d.*, b.nome AS bairro_nome, l.nome AS localidade_nome,
            c.nome AS categoria_nome, c.cor_hex, u.nome AS responsavel_nome
     FROM demandas d
     INNER JOIN bairros b ON b.id = d.bairro_id
     INNER JOIN demanda_categorias c ON c.id = d.categoria_id
     LEFT JOIN localidades l ON l.id = d.localidade_id
     LEFT JOIN usuarios u ON u.id = d.responsavel_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY d.data_registro DESC, d.id DESC'
);
$stmt->execute($params);
$demandas = $stmt->fetchAll();

$categorias = $pdo->query('SELECT id, nome, cor_hex FROM demanda_categorias WHERE ativo = 1 ORDER BY ordem ASC')->fetchAll();
$bairros    = $pdo->query('SELECT id, nome FROM bairros WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();
$usuarios   = $pdo->query('SELECT id, nome FROM usuarios WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();

// Detalhe / Histórico de demanda selecionada
$verDemanda = null;
$historicoDemanda = [];
if (!empty($_GET['ver'])) {
    $stV = $pdo->prepare(
        'SELECT d.*, b.nome AS bairro_nome, l.nome AS localidade_nome,
                c.nome AS categoria_nome, c.cor_hex, u.nome AS responsavel_nome
         FROM demandas d
         INNER JOIN bairros b ON b.id = d.bairro_id
         INNER JOIN demanda_categorias c ON c.id = d.categoria_id
         LEFT JOIN localidades l ON l.id = d.localidade_id
         LEFT JOIN usuarios u ON u.id = d.responsavel_id
         WHERE d.id = :id LIMIT 1'
    );
    $stV->execute([':id' => (int)$_GET['ver']]);
    $verDemanda = $stV->fetch() ?: null;
    if ($verDemanda) {
        $stH = $pdo->prepare(
            'SELECT h.*, u.nome AS usuario_nome
             FROM demanda_historico h
             LEFT JOIN usuarios u ON u.id = h.usuario_id
             WHERE h.demanda_id = :id ORDER BY h.criado_em DESC, h.id DESC'
        );
        $stH->execute([':id' => (int)$verDemanda['id']]);
        $historicoDemanda = $stH->fetchAll();
    }
}

$editDemanda = null;
if (!empty($_GET['editar']) && has_permission('demandas', 'editar')) {
    $stE = $pdo->prepare('SELECT * FROM demandas WHERE id = :id LIMIT 1');
    $stE->execute([':id' => (int)$_GET['editar']]);
    $editDemanda = $stE->fetch() ?: null;
}

$openNew = !empty($_GET['novo']) && has_permission('demandas', 'criar');

$pageTitle = 'Demandas Comunitárias';
$activeMenu = 'demandas';
$extraHead = '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">';
$extraScripts = '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>'
    . '<script>
        SGT.bindBairroLocalidade("demBairro", "demLocalidade", ' . json_encode($editDemanda['localidade_id'] ?? null) . ');
        let demPicker = null;
        const modalDemEl = document.getElementById("modalDemanda");
        modalDemEl?.addEventListener("shown.bs.modal", function () {
            if (!demPicker) {
                demPicker = SGT.initMiniMapPicker("demMiniMap", "demLat", "demLng", SGT.defaultLat, SGT.defaultLng);
            } else {
                demPicker.invalidate();
            }
        });
        ' . (($editDemanda || $openNew) ? 'bootstrap.Modal.getOrCreateInstance(modalDemEl).show();' : '') . '
    </script>';

include SGT_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-navy mb-0">Demandas Comunitárias</h2>
        <p class="text-muted small mb-0">Registro, classificação por categoria, georreferenciamento e histórico completo de acompanhamento.</p>
    </div>
    <?php if (has_permission('demandas', 'criar')): ?>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalDemanda">
            <i class="bi bi-plus-lg me-1"></i>Nova Demanda
        </button>
    <?php endif; ?>
</div>

<?php if ($verDemanda): ?>
    <!-- Painel Detalhado + Histórico de Atualizações -->
    <div class="sgt-card mb-4 border-primary border-opacity-25">
        <div class="sgt-card-header bg-light">
            <div>
                <span class="badge bg-navy text-white me-2"><?= e($verDemanda['identificador']) ?></span>
                <span class="fw-bold text-navy"><?= e($verDemanda['titulo']) ?></span>
            </div>
            <div class="d-flex gap-2">
                <?php if (has_permission('demandas', 'editar')): ?>
                    <a href="<?= e(url('admin/demandas.php?editar=' . (int)$verDemanda['id'])) ?>" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-pencil me-1"></i>Editar dados
                    </a>
                <?php endif; ?>
                <a href="<?= e(url('admin/demandas.php')) ?>" class="btn btn-sm btn-outline-secondary">Fechar detalhe</a>
            </div>
        </div>
        <div class="p-3 p-md-4">
            <div class="row g-4">
                <div class="col-lg-6">
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <span class="badge" style="background:<?= e($verDemanda['cor_hex']) ?>22;color:<?= e($verDemanda['cor_hex']) ?>;"><?= e($verDemanda['categoria_nome']) ?></span>
                        <?= demanda_status_badge((string)$verDemanda['status']) ?>
                        <span class="badge badge-soft-secondary text-capitalize">Prioridade: <?= e($verDemanda['prioridade']) ?></span>
                    </div>
                    <p class="mb-3"><?= nl2br(e($verDemanda['descricao'])) ?></p>
                    <div class="row g-2 small bg-light rounded-3 p-3">
                        <div class="col-sm-6"><strong>Bairro:</strong> <?= e($verDemanda['bairro_nome']) ?></div>
                        <div class="col-sm-6"><strong>Localidade:</strong> <?= e($verDemanda['localidade_nome'] ?: '—') ?></div>
                        <div class="col-sm-6"><strong>Data registro:</strong> <?= e(format_date($verDemanda['data_registro'])) ?></div>
                        <div class="col-sm-6"><strong>Responsável:</strong> <?= e($verDemanda['responsavel_nome'] ?: '—') ?></div>
                        <div class="col-12"><strong>Coordenadas:</strong> <?= ($verDemanda['latitude'] && $verDemanda['longitude']) ? e($verDemanda['latitude'] . ', ' . $verDemanda['longitude']) : 'Não informadas' ?></div>
                    </div>

                    <?php if (has_permission('demandas', 'editar')): ?>
                        <form method="post" class="mt-3 p-3 border rounded-3">
                            <?= csrf_field() ?>
                            <input type="hidden" name="acao" value="atualizar_historico">
                            <input type="hidden" name="demanda_id" value="<?= (int)$verDemanda['id'] ?>">
                            <h4 class="h6 fw-bold text-navy mb-2"><i class="bi bi-arrow-repeat me-1 text-teal"></i>Registrar Atualização / Mudança de Status</h4>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold mb-1">Novo Status *</label>
                                <select name="status_novo" class="form-select form-select-sm" required>
                                    <?php foreach ($statusMap as $k => $st): ?>
                                        <option value="<?= e($k) ?>" <?= $verDemanda['status'] === $k ? 'selected' : '' ?>><?= e($st['label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold mb-1">Despacho / Comentário *</label>
                                <textarea name="comentario" class="form-control form-control-sm" rows="2" required placeholder="Descreva o encaminhamento, análise ou providência realizada..."></textarea>
                            </div>
                            <button type="submit" class="btn btn-teal btn-sm">Salvar Atualização</button>
                        </form>
                    <?php endif; ?>
                </div>

                <div class="col-lg-6">
                    <h4 class="h6 fw-bold text-navy mb-3"><i class="bi bi-clock-history me-1 text-teal"></i>Histórico de Atualizações (<?= count($historicoDemanda) ?>)</h4>
                    <?php if (empty($historicoDemanda)): ?>
                        <p class="text-muted small">Sem movimentações registradas.</p>
                    <?php else: ?>
                        <?php foreach ($historicoDemanda as $h): ?>
                            <div class="timeline-item">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <div>
                                        <?php if ($h['status_anterior']): ?>
                                            <span class="small text-muted"><?= e($statusMap[$h['status_anterior']]['label'] ?? $h['status_anterior']) ?></span>
                                            <i class="bi bi-arrow-right mx-1 small text-muted"></i>
                                        <?php endif; ?>
                                        <?= demanda_status_badge((string)$h['status_novo']) ?>
                                    </div>
                                    <span class="small text-muted"><?= e(format_datetime($h['criado_em'])) ?></span>
                                </div>
                                <div class="small"><?= nl2br(e($h['comentario'])) ?></div>
                                <div class="small text-muted mt-1"><i class="bi bi-person me-1"></i><?= e($h['usuario_nome'] ?: 'Sistema') ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<!-- Filtros -->
<div class="sgt-card p-3 mb-3">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Buscar</label>
            <input type="text" name="q" class="form-control form-control-sm" value="<?= e($busca) ?>" placeholder="Protocolo, título ou descrição...">
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-semibold mb-1">Categoria</label>
            <select name="categoria_id" class="form-select form-select-sm">
                <option value="">Todas</option>
                <?php foreach ($categorias as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $catFiltro === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nome']) ?></option>
                <?php endforeach; ?>
            </select>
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
            <label class="form-label small fw-semibold mb-1">Status</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">Todos</option>
                <?php foreach ($statusMap as $k => $st): ?>
                    <option value="<?= e($k) ?>" <?= $statusFiltro === $k ? 'selected' : '' ?>><?= e($st['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm flex-fill"><i class="bi bi-search me-1"></i>Filtrar</button>
            <a href="<?= e(url('admin/demandas.php')) ?>" class="btn btn-outline-secondary btn-sm">Limpar</a>
        </div>
    </form>
</div>

<!-- Tabela -->
<div class="sgt-card">
    <div class="sgt-card-header">
        <span class="fw-semibold small text-navy"><?= count($demandas) ?> demanda(s)</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
            <tr>
                <th>Identificador</th>
                <th>Título</th>
                <th>Categoria</th>
                <th>Bairro / Localidade</th>
                <th>Data</th>
                <th>Status</th>
                <th class="text-end">Ações</th>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($demandas)): ?>
                <tr><td colspan="7" class="text-center py-4 text-muted">Nenhuma demanda encontrada.</td></tr>
            <?php else: ?>
                <?php foreach ($demandas as $d): ?>
                    <tr>
                        <td class="fw-semibold text-navy text-nowrap">
                            <a href="<?= e(url('admin/demandas.php?ver=' . (int)$d['id'])) ?>" class="text-decoration-none"><?= e($d['identificador']) ?></a>
                        </td>
                        <td>
                            <div class="fw-semibold"><?= e($d['titulo']) ?></div>
                            <div class="small text-muted text-truncate" style="max-width:280px;"><?= e($d['descricao']) ?></div>
                        </td>
                        <td>
                            <span class="badge" style="background:<?= e($d['cor_hex']) ?>22;color:<?= e($d['cor_hex']) ?>;"><?= e($d['categoria_nome']) ?></span>
                        </td>
                        <td>
                            <div><?= e($d['bairro_nome']) ?></div>
                            <?php if (!empty($d['localidade_nome'])): ?>
                                <div class="small text-muted"><?= e($d['localidade_nome']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-nowrap"><?= e(format_date($d['data_registro'])) ?></td>
                        <td><?= demanda_status_badge((string)$d['status']) ?></td>
                        <td class="text-end text-nowrap">
                            <a href="<?= e(url('admin/demandas.php?ver=' . (int)$d['id'])) ?>" class="btn btn-sm btn-outline-secondary" title="Ver histórico e tramitar">
                                <i class="bi bi-eye"></i>
                            </a>
                            <?php if (has_permission('demandas', 'editar')): ?>
                                <a href="<?= e(url('admin/demandas.php?editar=' . (int)$d['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Editar"><i class="bi bi-pencil"></i></a>
                            <?php endif; ?>
                            <?php if (has_permission('demandas', 'excluir')): ?>
                                <form method="post" class="d-inline" data-confirm="Excluir permanentemente esta demanda e seu histórico?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="acao" value="excluir">
                                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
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
<?php if (has_permission('demandas', 'criar') || has_permission('demandas', 'editar')): ?>
<div class="modal fade" id="modalDemanda" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar">
            <input type="hidden" name="id" value="<?= (int)($editDemanda['id'] ?? 0) ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy"><?= $editDemanda ? 'Editar Demanda ' . e($editDemanda['identificador']) : 'Cadastrar Demanda Comunitária' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Título da demanda *</label>
                        <input type="text" name="titulo" class="form-control" required value="<?= e($editDemanda['titulo'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Data *</label>
                        <input type="date" name="data_registro" class="form-control" required value="<?= e($editDemanda['data_registro'] ?? date('Y-m-d')) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Categoria *</label>
                        <select name="categoria_id" class="form-select" required>
                            <option value="">Selecione</option>
                            <?php foreach ($categorias as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" <?= (int)($editDemanda['categoria_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Status *</label>
                        <select name="status" class="form-select">
                            <?php foreach ($statusMap as $k => $st): ?>
                                <option value="<?= e($k) ?>" <?= ($editDemanda['status'] ?? 'nova') === $k ? 'selected' : '' ?>><?= e($st['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Prioridade</label>
                        <select name="prioridade" class="form-select">
                            <?php foreach (['baixa' => 'Baixa', 'media' => 'Média', 'alta' => 'Alta', 'urgente' => 'Urgente'] as $pk => $pl): ?>
                                <option value="<?= $pk ?>" <?= ($editDemanda['prioridade'] ?? 'media') === $pk ? 'selected' : '' ?>><?= $pl ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Bairro *</label>
                        <select name="bairro_id" id="demBairro" class="form-select" required>
                            <option value="">Selecione</option>
                            <?php foreach ($bairros as $b): ?>
                                <option value="<?= (int)$b['id'] ?>" <?= (int)($editDemanda['bairro_id'] ?? 0) === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Localidade</label>
                        <select name="localidade_id" id="demLocalidade" class="form-select" data-empty-label="Opcional" data-selected="<?= e($editDemanda['localidade_id'] ?? '') ?>">
                            <option value="">Opcional</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Responsável técnico</label>
                        <select name="responsavel_id" class="form-select">
                            <option value="">Não atribuído</option>
                            <?php foreach ($usuarios as $u): ?>
                                <option value="<?= (int)$u['id'] ?>" <?= (int)($editDemanda['responsavel_id'] ?? $user['id']) === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Latitude</label>
                        <input type="text" name="latitude" id="demLat" class="form-control" value="<?= e($editDemanda['latitude'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Longitude</label>
                        <input type="text" name="longitude" id="demLng" class="form-control" value="<?= e($editDemanda['longitude'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <div class="small text-muted mb-1">Marque o ponto exato no mapa (opcional):</div>
                        <div id="demMiniMap" class="mini-map-picker"></div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Descrição detalhada *</label>
                        <textarea name="descricao" class="form-control" rows="3" required><?= e($editDemanda['descricao'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <a href="<?= e(url('admin/demandas.php')) ?>" class="btn btn-light">Cancelar</a>
                <button type="submit" class="btn btn-primary">Salvar Demanda</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
