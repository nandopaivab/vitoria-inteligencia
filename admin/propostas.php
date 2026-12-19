<?php
declare(strict_types=1);

/**
 * Módulo de Plano de Propostas Colaborativas por Bairro e Categoria.
 * Converte demandas reais da comunidade em propostas estruturadas, exportáveis em PDF e Excel.
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_once SGT_ROOT . '/includes/PdfExporter.php';
require_once SGT_ROOT . '/includes/ExcelExporter.php';

$user = require_permission('propostas', 'ver');
$pdo = db();
$statusMap = proposta_statuses();
$viabilidades = [
    'curto_prazo' => 'Curto prazo (até 1 ano)',
    'medio_prazo' => 'Médio prazo (1 a 2 anos)',
    'longo_prazo' => 'Longo prazo (estruturante)',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $acao = (string)($_POST['acao'] ?? '');

    if ($acao === 'salvar') {
        $id = (int)($_POST['id'] ?? 0);
        require_permission('propostas', $id > 0 ? 'editar' : 'criar');

        $titulo   = trim((string)($_POST['titulo'] ?? ''));
        $catId    = (int)($_POST['categoria_id'] ?? 0);
        $bairroId = !empty($_POST['bairro_id']) ? (int)$_POST['bairro_id'] : null;
        $regiao   = trim((string)($_POST['regiao_administrativa'] ?? ''));
        $problema = trim((string)($_POST['problema_identificado'] ?? ''));
        $solucao  = trim((string)($_POST['proposta_solucao'] ?? ''));
        $benef    = trim((string)($_POST['beneficio_esperado'] ?? ''));
        $viab     = (string)($_POST['viabilidade'] ?? 'medio_prazo');
        if (!array_key_exists($viab, $viabilidades)) {
            $viab = 'medio_prazo';
        }
        $status = (string)($_POST['status'] ?? 'rascunho');
        if (!array_key_exists($status, $statusMap)) {
            $status = 'rascunho';
        }
        $respId = !empty($_POST['responsavel_id']) ? (int)$_POST['responsavel_id'] : (int)$user['id'];

        if ($titulo === '' || $catId <= 0 || $problema === '' || $solucao === '') {
            flash_set('danger', 'Preencha título, categoria, problema identificado e solução proposta.');
            redirect('admin/propostas.php');
        }

        if ($bairroId && $regiao === '') {
            $stR = $pdo->prepare('SELECT regiao_administrativa FROM bairros WHERE id = :id LIMIT 1');
            $stR->execute([':id' => $bairroId]);
            $regiao = (string)($stR->fetchColumn() ?: '');
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                'UPDATE propostas
                 SET titulo=:tit, categoria_id=:cid, bairro_id=:bid, regiao_administrativa=:reg,
                     problema_identificado=:prob, proposta_solucao=:sol, beneficio_esperado=:ben,
                     viabilidade=:viab, status=:st, responsavel_id=:rid
                 WHERE id=:id'
            );
            $stmt->execute([
                ':tit' => $titulo, ':cid' => $catId, ':bid' => $bairroId, ':reg' => $regiao ?: null,
                ':prob' => $problema, ':sol' => $solucao, ':ben' => $benef ?: null,
                ':viab' => $viab, ':st' => $status, ':rid' => $respId, ':id' => $id,
            ]);
            audit_log('propostas', 'editar', $id, "Proposta #{$id} atualizada ({$status})");
            flash_set('success', 'Proposta atualizada com sucesso.');
        } else {
            $codigo = generate_proposta_codigo();
            $stmt = $pdo->prepare(
                'INSERT INTO propostas
                 (codigo, titulo, categoria_id, bairro_id, regiao_administrativa, problema_identificado,
                  proposta_solucao, beneficio_esperado, viabilidade, status, responsavel_id, criado_por)
                 VALUES (:cod, :tit, :cid, :bid, :reg, :prob, :sol, :ben, :viab, :st, :rid, :uid)'
            );
            $stmt->execute([
                ':cod' => $codigo, ':tit' => $titulo, ':cid' => $catId, ':bid' => $bairroId, ':reg' => $regiao ?: null,
                ':prob' => $problema, ':sol' => $solucao, ':ben' => $benef ?: null,
                ':viab' => $viab, ':st' => $status, ':rid' => $respId, ':uid' => (int)$user['id'],
            ]);
            $newId = (int)$pdo->lastInsertId();
            audit_log('propostas', 'criar', $newId, "Proposta {$codigo} criada");
            flash_set('success', "Proposta {$codigo} cadastrada com sucesso.");
        }
        redirect('admin/propostas.php');
    }

    if ($acao === 'excluir') {
        require_permission('propostas', 'excluir');
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM propostas WHERE id = :id')->execute([':id' => $id]);
        audit_log('propostas', 'excluir', $id, "Proposta #{$id} excluída");
        flash_set('success', 'Proposta removida.');
        redirect('admin/propostas.php');
    }
}

// Filtros
$busca        = trim((string)($_GET['q'] ?? ''));
$catFiltro    = (int)($_GET['categoria_id'] ?? 0);
$bairroFiltro = (int)($_GET['bairro_id'] ?? 0);
$statusFiltro = trim((string)($_GET['status'] ?? ''));

$where = ['1=1'];
$params = [];
if ($busca !== '') {
    $where[] = '(p.codigo LIKE :q OR p.titulo LIKE :q2 OR p.problema_identificado LIKE :q3 OR p.proposta_solucao LIKE :q4)';
    $params[':q'] = '%' . $busca . '%';
    $params[':q2'] = '%' . $busca . '%';
    $params[':q3'] = '%' . $busca . '%';
    $params[':q4'] = '%' . $busca . '%';
}
if ($catFiltro > 0) {
    $where[] = 'p.categoria_id = :cid';
    $params[':cid'] = $catFiltro;
}
if ($bairroFiltro > 0) {
    $where[] = 'p.bairro_id = :bid';
    $params[':bid'] = $bairroFiltro;
}
if ($statusFiltro !== '' && array_key_exists($statusFiltro, $statusMap)) {
    $where[] = 'p.status = :st';
    $params[':st'] = $statusFiltro;
}

$stmt = $pdo->prepare(
    'SELECT p.*, c.nome AS categoria_nome, c.cor_hex, b.nome AS bairro_nome, u.nome AS responsavel_nome,
            (SELECT COUNT(*) FROM demandas d
             WHERE d.categoria_id = p.categoria_id AND (p.bairro_id IS NULL OR d.bairro_id = p.bairro_id)) AS demandas_correlatas
     FROM propostas p
     INNER JOIN demanda_categorias c ON c.id = p.categoria_id
     LEFT JOIN bairros b ON b.id = p.bairro_id
     LEFT JOIN usuarios u ON u.id = p.responsavel_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY p.id DESC'
);
$stmt->execute($params);
$propostas = $stmt->fetchAll();

// Exportação PDF / Excel do Caderno de Propostas
$export = (string)($_GET['export'] ?? '');
if ($export === 'pdf' || $export === 'excel') {
    require_permission('propostas', 'exportar');
    $inst = get_config('sistema_nome', 'SGT — Gestão Territorial e Administrativa');
    $headers = ['Código', 'Título', 'Categoria', 'Abrangência', 'Problema Identificado', 'Proposta / Solução', 'Prazo', 'Status'];
    $rows = [];
    foreach ($propostas as $pr) {
        $rows[] = [
            $pr['codigo'],
            $pr['titulo'],
            $pr['categoria_nome'],
            $pr['bairro_nome'] ?: ($pr['regiao_administrativa'] ?: 'Vitória/ES (Geral)'),
            mb_substr((string)$pr['problema_identificado'], 0, 140, 'UTF-8'),
            mb_substr((string)$pr['proposta_solucao'], 0, 180, 'UTF-8'),
            $viabilidades[$pr['viabilidade']] ?? $pr['viabilidade'],
            $statusMap[$pr['status']]['label'] ?? $pr['status'],
        ];
    }
    audit_log('propostas', 'exportar_' . $export, null, "Exportação {$export} do Caderno de Propostas (" . count($rows) . ' itens)');
    if ($export === 'pdf') {
        $pdf = new PdfExporter('L');
        $pdf->setMetadata($inst, 'Caderno de Propostas Colaborativas — ' . get_config('municipio_nome', 'Vitória') . '/' . get_config('municipio_uf', 'ES'), 'Documento construído a partir da escuta territorial');
        $bin = $pdf->buildTableReport($headers, $rows, [1.0, 1.8, 1.1, 1.2, 2.0, 2.4, 1.0, 0.9], ['Propostas no caderno' => (string)count($rows)]);
        $pdf->outputDownload('caderno_propostas_' . date('Ymd_His') . '.pdf', $bin);
    } else {
        ExcelExporter::download('caderno_propostas_' . date('Ymd_His'), 'Propostas', $inst . ' — Caderno de Propostas', 'Construído a partir da escuta territorial', $headers, $rows);
    }
}

$categorias = $pdo->query('SELECT id, nome, cor_hex FROM demanda_categorias WHERE ativo = 1 ORDER BY ordem ASC')->fetchAll();
$bairros    = $pdo->query('SELECT id, nome, regiao_administrativa FROM bairros WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();
$usuarios   = $pdo->query('SELECT id, nome FROM usuarios WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();

// Top demandas agrupadas (sugestão real para virar proposta)
$topTemas = $pdo->query(
    'SELECT c.id AS cat_id, c.nome AS cat_nome, c.cor_hex, COUNT(d.id) AS qtd
     FROM demanda_categorias c
     INNER JOIN demandas d ON d.categoria_id = c.id
     GROUP BY c.id, c.nome, c.cor_hex
     ORDER BY qtd DESC LIMIT 5'
)->fetchAll();

$editProp = null;
if (!empty($_GET['editar']) && has_permission('propostas', 'editar')) {
    $stE = $pdo->prepare('SELECT * FROM propostas WHERE id = :id LIMIT 1');
    $stE->execute([':id' => (int)$_GET['editar']]);
    $editProp = $stE->fetch() ?: null;
}

$qsBase = http_build_query(array_filter([
    'q' => $busca, 'categoria_id' => $catFiltro ?: null, 'bairro_id' => $bairroFiltro ?: null, 'status' => $statusFiltro,
]));

$pageTitle = 'Plano de Propostas Colaborativas';
$activeMenu = 'propostas';
$extraScripts = $editProp ? '<script>bootstrap.Modal.getOrCreateInstance(document.getElementById("modalProposta")).show();</script>' : '';

include SGT_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-navy mb-0">Plano de Propostas Colaborativas</h2>
        <p class="text-muted small mb-0">Transforme as demandas mais recorrentes da escuta territorial em propostas estruturadas por bairro e eixo temático.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (has_permission('propostas', 'exportar')): ?>
            <a href="<?= e(url('admin/propostas.php?' . $qsBase . '&export=pdf')) ?>" class="btn btn-outline-danger btn-sm"><i class="bi bi-file-earmark-pdf me-1"></i>Caderno PDF</a>
            <a href="<?= e(url('admin/propostas.php?' . $qsBase . '&export=excel')) ?>" class="btn btn-outline-success btn-sm"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
        <?php endif; ?>
        <?php if (has_permission('propostas', 'criar')): ?>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalProposta">
                <i class="bi bi-plus-lg me-1"></i>Nova Proposta
            </button>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($topTemas)): ?>
<div class="sgt-card p-3 mb-3">
    <div class="small fw-bold text-navy mb-2"><i class="bi bi-bar-chart-fill text-teal me-1"></i>Temas mais demandados pela população (base real para priorizar propostas):</div>
    <div class="d-flex flex-wrap gap-2">
        <?php foreach ($topTemas as $tt): ?>
            <span class="badge px-3 py-2" style="background:<?= e($tt['cor_hex']) ?>18;color:<?= e($tt['cor_hex']) ?>;">
                <?= e($tt['cat_nome']) ?>: <strong><?= (int)$tt['qtd'] ?></strong> demanda(s)
            </span>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Filtros -->
<div class="sgt-card p-3 mb-3">
    <form method="get" class="row g-2 align-items-end">
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Buscar</label>
            <input type="text" name="q" class="form-control form-control-sm" value="<?= e($busca) ?>" placeholder="Código, título ou texto...">
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-semibold mb-1">Eixo / Categoria</label>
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
                <?php foreach ($statusMap as $sk => $sm): ?>
                    <option value="<?= e($sk) ?>" <?= $statusFiltro === $sk ? 'selected' : '' ?>><?= e($sm['label']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm flex-fill">Filtrar</button>
            <a href="<?= e(url('admin/propostas.php')) ?>" class="btn btn-outline-secondary btn-sm">Limpar</a>
        </div>
    </form>
</div>

<!-- Cards de Propostas -->
<?php if (empty($propostas)): ?>
    <div class="sgt-card p-5 text-center text-muted">
        <i class="bi bi-journal-text fs-2 d-block mb-2 opacity-50"></i>
        Nenhuma proposta cadastrada ainda. Use as demandas reais registradas para construir propostas por bairro e tema.
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($propostas as $pr): ?>
            <?php $sm = $statusMap[$pr['status']] ?? ['label' => $pr['status'], 'badge' => 'secondary']; ?>
            <div class="col-lg-6">
                <div class="sgt-card p-3 p-md-4 h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <span class="badge bg-navy text-white me-1"><?= e($pr['codigo']) ?></span>
                                <span class="badge" style="background:<?= e($pr['cor_hex']) ?>22;color:<?= e($pr['cor_hex']) ?>;"><?= e($pr['categoria_nome']) ?></span>
                                <span class="badge badge-soft-<?= e($sm['badge']) ?>"><?= e($sm['label']) ?></span>
                            </div>
                            <span class="small text-muted"><i class="bi bi-geo-alt me-1"></i><?= e($pr['bairro_nome'] ?: ($pr['regiao_administrativa'] ?: 'Vitória/ES')) ?></span>
                        </div>
                        <h3 class="h6 fw-bold text-navy mb-2"><?= e($pr['titulo']) ?></h3>
                        <div class="small mb-2"><strong>Problema identificado:</strong> <?= nl2br(e($pr['problema_identificado'])) ?></div>
                        <div class="small mb-2"><strong>Solução proposta:</strong> <?= nl2br(e($pr['proposta_solucao'])) ?></div>
                        <?php if (!empty($pr['beneficio_esperado'])): ?>
                            <div class="small text-muted mb-2"><strong>Benefício esperado:</strong> <?= e($pr['beneficio_esperado']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="border-top pt-2 mt-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="small text-muted">
                            <span class="badge badge-soft-info"><?= (int)$pr['demandas_correlatas'] ?> demanda(s) correlata(s)</span>
                            · <?= e($viabilidades[$pr['viabilidade']] ?? $pr['viabilidade']) ?>
                        </div>
                        <div class="d-flex gap-1">
                            <?php if (has_permission('comunicacao', 'criar')): ?>
                                <a href="<?= e(url('admin/comunicacao.php?de_proposta=' . (int)$pr['id'])) ?>" class="btn btn-sm btn-outline-teal btn-outline-secondary" title="Transformar em pauta de rede social">
                                    <i class="bi bi-megaphone"></i>
                                </a>
                            <?php endif; ?>
                            <?php if (has_permission('propostas', 'editar')): ?>
                                <a href="<?= e(url('admin/propostas.php?editar=' . (int)$pr['id'])) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                            <?php endif; ?>
                            <?php if (has_permission('propostas', 'excluir')): ?>
                                <form method="post" class="d-inline" data-confirm="Excluir esta proposta?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="acao" value="excluir">
                                    <input type="hidden" name="id" value="<?= (int)$pr['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Modal Cadastro / Edição -->
<?php if (has_permission('propostas', 'criar') || has_permission('propostas', 'editar')): ?>
<div class="modal fade" id="modalProposta" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar">
            <input type="hidden" name="id" value="<?= (int)($editProp['id'] ?? 0) ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy"><?= $editProp ? 'Editar Proposta ' . e($editProp['codigo']) : 'Nova Proposta Colaborativa' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Título da proposta *</label>
                        <input type="text" name="titulo" class="form-control" required value="<?= e($editProp['titulo'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Eixo / Categoria *</label>
                        <select name="categoria_id" class="form-select" required>
                            <option value="">Selecione</option>
                            <?php foreach ($categorias as $c): ?>
                                <option value="<?= (int)$c['id'] ?>" <?= (int)($editProp['categoria_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Bairro (ou Geral)</label>
                        <select name="bairro_id" class="form-select">
                            <option value="">Toda Vitória/ES</option>
                            <?php foreach ($bairros as $b): ?>
                                <option value="<?= (int)$b['id'] ?>" <?= (int)($editProp['bairro_id'] ?? 0) === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Prazo / Viabilidade</label>
                        <select name="viabilidade" class="form-select">
                            <?php foreach ($viabilidades as $vk => $vl): ?>
                                <option value="<?= e($vk) ?>" <?= ($editProp['viabilidade'] ?? 'medio_prazo') === $vk ? 'selected' : '' ?>><?= e($vl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Status</label>
                        <select name="status" class="form-select">
                            <?php foreach ($statusMap as $sk => $sm): ?>
                                <option value="<?= e($sk) ?>" <?= ($editProp['status'] ?? 'rascunho') === $sk ? 'selected' : '' ?>><?= e($sm['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Problema identificado na escuta *</label>
                        <textarea name="problema_identificado" class="form-control" rows="2" required><?= e($editProp['problema_identificado'] ?? '') ?></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Proposta / Solução estruturada *</label>
                        <textarea name="proposta_solucao" class="form-control" rows="3" required><?= e($editProp['proposta_solucao'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Benefício esperado para a comunidade</label>
                        <input type="text" name="beneficio_esperado" class="form-control" value="<?= e($editProp['beneficio_esperado'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Responsável técnico</label>
                        <select name="responsavel_id" class="form-select">
                            <?php foreach ($usuarios as $u): ?>
                                <option value="<?= (int)$u['id'] ?>" <?= (int)($editProp['responsavel_id'] ?? $user['id']) === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <a href="<?= e(url('admin/propostas.php')) ?>" class="btn btn-light">Cancelar</a>
                <button type="submit" class="btn btn-primary">Salvar Proposta</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
