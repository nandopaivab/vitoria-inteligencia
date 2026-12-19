<?php
declare(strict_types=1);

/**
 * Módulo de Voluntários e Mobilização por Bairro (Acesso Restrito — LGPD Opt-in).
 * Armazena apenas dados estritamente necessários de voluntários que manifestaram
 * consentimento explícito, com direitos do titular (portabilidade, anonimização e exclusão)
 * e organização de tarefas autorizadas por bairro.
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_permission('voluntarios', 'ver');
$pdo = db();

$areas = voluntario_areas();
$disps = voluntario_disponibilidades();
$retMeses = max(1, (int)get_config('lgpd_retencao_contatos_meses', '24'));

// Exportação individual do titular (Portabilidade LGPD)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['exportar_titular'])) {
    require_permission('voluntarios', 'exportar');
    $vid = (int)$_GET['exportar_titular'];
    $st = $pdo->prepare(
        'SELECT v.*, b.nome AS bairro_nome FROM voluntarios v LEFT JOIN bairros b ON b.id = v.bairro_id WHERE v.id = :id LIMIT 1'
    );
    $st->execute([':id' => $vid]);
    $row = $st->fetch();
    if (!$row) {
        flash_set('danger', 'Voluntário não encontrado.');
        redirect('admin/voluntarios.php');
    }
    audit_log('voluntarios', 'lgpd_exportar_titular', $vid, 'Exportação de dados do voluntário (Art. 18 LGPD)');
    $payload = [
        'documento'          => 'Dados do Voluntário — Atendimento ao Titular (LGPD, Art. 18)',
        'emitido_em'         => date('c'),
        'controlador'        => get_config('sistema_nome', 'SGT — Gestão Territorial e Administrativa'),
        'dados_cadastrados'  => [
            'nome_completo'      => $row['nome_completo'],
            'telefone'           => $row['telefone'],
            'email'              => $row['email'],
            'bairro'             => $row['bairro_nome'],
            'area_atuacao'       => $row['area_atuacao'],
            'disponibilidade'    => $row['disponibilidade'],
            'consentimento_lgpd' => (bool)$row['consentimento_lgpd'],
            'data_consentimento' => $row['data_consentimento'],
            'retencao_ate'       => $row['retencao_ate'],
            'status'             => $row['status'],
        ],
    ];
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="voluntario_lgpd_' . $vid . '_' . date('Ymd') . '.json"');
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $acao = (string)($_POST['acao'] ?? '');

    if ($acao === 'salvar_voluntario') {
        $id = (int)($_POST['id'] ?? 0);
        require_permission('voluntarios', $id > 0 ? 'editar' : 'criar');

        $nome     = trim((string)($_POST['nome_completo'] ?? ''));
        $tel      = trim((string)($_POST['telefone'] ?? ''));
        $email    = trim((string)($_POST['email'] ?? ''));
        $bairroId = !empty($_POST['bairro_id']) ? (int)$_POST['bairro_id'] : null;
        $area     = trim((string)($_POST['area_atuacao'] ?? $areas[0]));
        $disp     = trim((string)($_POST['disponibilidade'] ?? $disps[4]));
        $cons     = isset($_POST['consentimento_lgpd']) ? 1 : 0;
        $dtCons   = sanitize_date($_POST['data_consentimento'] ?? null) ?? date('Y-m-d');
        $retAte   = sanitize_date($_POST['retencao_ate'] ?? null) ?? date('Y-m-d', strtotime("+{$retMeses} months"));
        $status   = (string)($_POST['status'] ?? 'ativo');
        if (!in_array($status, ['ativo', 'inativo'], true)) {
            $status = 'ativo';
        }
        $obs = trim((string)($_POST['observacoes'] ?? ''));

        if ($nome === '' || $cons !== 1) {
            flash_set('danger', 'Informe o nome completo e confirme o consentimento explícito (LGPD opt-in).');
            redirect('admin/voluntarios.php');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash_set('danger', 'Informe um e-mail válido.');
            redirect('admin/voluntarios.php');
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                "UPDATE voluntarios
                 SET nome_completo=:n, telefone=:t, email=:e, bairro_id=:bid, area_atuacao=:ar,
                     disponibilidade=:dp, consentimento_lgpd=:c, data_consentimento=:dc, retencao_ate=:ra,
                     status=:st, observacoes=:obs
                 WHERE id=:id AND status <> 'anonimizado'"
            );
            $stmt->execute([
                ':n' => $nome, ':t' => $tel ?: null, ':e' => $email ?: null, ':bid' => $bairroId,
                ':ar' => $area, ':dp' => $disp, ':c' => $cons, ':dc' => $dtCons, ':ra' => $retAte,
                ':st' => $status, ':obs' => $obs ?: null, ':id' => $id,
            ]);
            audit_log('voluntarios', 'editar', $id, 'Cadastro de voluntário atualizado');
            flash_set('success', 'Voluntário atualizado com sucesso.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO voluntarios
                 (nome_completo, telefone, email, bairro_id, area_atuacao, disponibilidade,
                  consentimento_lgpd, data_consentimento, retencao_ate, status, observacoes, criado_por)
                 VALUES (:n, :t, :e, :bid, :ar, :dp, :c, :dc, :ra, :st, :obs, :uid)'
            );
            $stmt->execute([
                ':n' => $nome, ':t' => $tel ?: null, ':e' => $email ?: null, ':bid' => $bairroId,
                ':ar' => $area, ':dp' => $disp, ':c' => $cons, ':dc' => $dtCons, ':ra' => $retAte,
                ':st' => $status, ':obs' => $obs ?: null, ':uid' => (int)$user['id'],
            ]);
            $newId = (int)$pdo->lastInsertId();
            audit_log('voluntarios', 'criar', $newId, 'Voluntário cadastrado com consentimento LGPD');
            flash_set('success', 'Voluntário cadastrado com sucesso.');
        }
        redirect('admin/voluntarios.php');
    }

    if ($acao === 'anonimizar') {
        require_permission('voluntarios', 'editar');
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare(
            "UPDATE voluntarios
             SET nome_completo = CONCAT('VOLUNTÁRIO ANONIMIZADO #', id),
                 telefone = NULL, email = NULL,
                 observacoes = 'Dados anonimizados irreversivelmente nos termos do Art. 18 da LGPD.',
                 status = 'anonimizado', anonimizado_em = NOW()
             WHERE id = :id"
        )->execute([':id' => $id]);
        audit_log('voluntarios', 'lgpd_anonimizar', $id, 'Dados pessoais do voluntário anonimizados');
        flash_set('success', 'Voluntário anonimizado irreversivelmente.');
        redirect('admin/voluntarios.php');
    }

    if ($acao === 'excluir_voluntario') {
        require_permission('voluntarios', 'excluir');
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM voluntarios WHERE id = :id')->execute([':id' => $id]);
        audit_log('voluntarios', 'lgpd_excluir', $id, "Voluntário #{$id} eliminado definitivamente");
        flash_set('success', 'Cadastro eliminado definitivamente.');
        redirect('admin/voluntarios.php');
    }

    if ($acao === 'salvar_tarefa') {
        require_permission('voluntarios', 'criar');
        $volId = (int)($_POST['voluntario_id'] ?? 0);
        $bid   = !empty($_POST['bairro_id']) ? (int)$_POST['bairro_id'] : null;
        $tit   = trim((string)($_POST['titulo'] ?? ''));
        $dt    = sanitize_date($_POST['data_prevista'] ?? null) ?? date('Y-m-d');
        $obs   = trim((string)($_POST['observacoes'] ?? ''));

        if ($volId <= 0 || $tit === '') {
            flash_set('danger', 'Selecione o voluntário e informe a tarefa.');
            redirect('admin/voluntarios.php?aba=tarefas');
        }
        $pdo->prepare(
            "INSERT INTO voluntario_tarefas (voluntario_id, bairro_id, titulo, data_prevista, status, observacoes, criado_por)
             VALUES (:vid, :bid, :tit, :dt, 'pendente', :obs, :uid)"
        )->execute([
            ':vid' => $volId, ':bid' => $bid, ':tit' => $tit, ':dt' => $dt, ':obs' => $obs ?: null, ':uid' => (int)$user['id'],
        ]);
        audit_log('voluntarios', 'criar_tarefa', (int)$pdo->lastInsertId(), "Tarefa '{$tit}' atribuída");
        flash_set('success', 'Tarefa registrada para o voluntário.');
        redirect('admin/voluntarios.php?aba=tarefas');
    }

    if ($acao === 'status_tarefa') {
        require_permission('voluntarios', 'editar');
        $tid = (int)($_POST['tarefa_id'] ?? 0);
        $st  = (string)($_POST['status'] ?? 'concluida');
        if (in_array($st, ['pendente', 'em_andamento', 'concluida', 'cancelada'], true)) {
            $pdo->prepare('UPDATE voluntario_tarefas SET status = :st WHERE id = :id')->execute([':st' => $st, ':id' => $tid]);
            audit_log('voluntarios', 'atualizar_tarefa', $tid, "Status da tarefa alterado para {$st}");
            flash_set('success', 'Status da tarefa atualizado.');
        }
        redirect('admin/voluntarios.php?aba=tarefas');
    }
}

$aba = (string)($_GET['aba'] ?? 'lista');
$busca = trim((string)($_GET['q'] ?? ''));
$bairroFiltro = (int)($_GET['bairro_id'] ?? 0);
$areaFiltro = trim((string)($_GET['area'] ?? ''));

$w = ['1=1'];
$p = [];
if ($busca !== '') {
    $w[] = '(v.nome_completo LIKE :q OR v.email LIKE :q2 OR v.telefone LIKE :q3)';
    $p[':q'] = '%' . $busca . '%';
    $p[':q2'] = '%' . $busca . '%';
    $p[':q3'] = '%' . $busca . '%';
}
if ($bairroFiltro > 0) {
    $w[] = 'v.bairro_id = :bid';
    $p[':bid'] = $bairroFiltro;
}
if ($areaFiltro !== '') {
    $w[] = 'v.area_atuacao = :ar';
    $p[':ar'] = $areaFiltro;
}

$stmt = $pdo->prepare(
    'SELECT v.*, b.nome AS bairro_nome, b.regiao_administrativa
     FROM voluntarios v
     LEFT JOIN bairros b ON b.id = v.bairro_id
     WHERE ' . implode(' AND ', $w) . '
     ORDER BY v.criado_em DESC'
);
$stmt->execute($p);
$voluntarios = $stmt->fetchAll();

$tarefas = $pdo->query(
    'SELECT t.*, v.nome_completo AS voluntario_nome, b.nome AS bairro_nome
     FROM voluntario_tarefas t
     INNER JOIN voluntarios v ON v.id = t.voluntario_id
     LEFT JOIN bairros b ON b.id = t.bairro_id
     ORDER BY t.data_prevista DESC, t.id DESC LIMIT 100'
)->fetchAll();

$volAtivosList = $pdo->query("SELECT id, nome_completo FROM voluntarios WHERE status = 'ativo' ORDER BY nome_completo ASC")->fetchAll();
$bairros = $pdo->query('SELECT id, nome FROM bairros WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();

$editVol = null;
if (!empty($_GET['editar']) && has_permission('voluntarios', 'editar')) {
    $stE = $pdo->prepare("SELECT * FROM voluntarios WHERE id = :id AND status <> 'anonimizado' LIMIT 1");
    $stE->execute([':id' => (int)$_GET['editar']]);
    $editVol = $stE->fetch() ?: null;
}

$pageTitle = 'Voluntários e Mobilização (LGPD)';
$activeMenu = 'voluntarios';
$extraScripts = $editVol ? '<script>bootstrap.Modal.getOrCreateInstance(document.getElementById("modalVoluntario")).show();</script>' : '';

include SGT_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-navy mb-0">Voluntários e Mobilização por Bairro</h2>
        <p class="text-muted small mb-0">Organize apoiadores voluntários (opt-in LGPD), áreas de atuação, disponibilidade e tarefas de campo por bairro.</p>
    </div>
    <div class="d-flex gap-2">
        <?php if (has_permission('voluntarios', 'criar')): ?>
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalTarefa">
                <i class="bi bi-check2-square me-1"></i>Nova Tarefa
            </button>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalVoluntario">
                <i class="bi bi-person-plus me-1"></i>Novo Voluntário
            </button>
        <?php endif; ?>
    </div>
</div>

<div class="alert alert-info border-0 shadow-sm small mb-3">
    <i class="bi bi-shield-check text-primary me-1"></i>
    <strong>LGPD Opt-in:</strong> Cadastre exclusivamente pessoas que manifestaram consentimento voluntário para participar das atividades de campo/comunicação. Sem dados sensíveis (opinião política, religião ou intenção de voto).
</div>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <a class="nav-link fw-semibold <?= $aba === 'lista' ? 'active' : '' ?>" href="<?= e(url('admin/voluntarios.php?aba=lista')) ?>">
            <i class="bi bi-person-hearts me-1"></i>Voluntários (<?= count($voluntarios) ?>)
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link fw-semibold <?= $aba === 'tarefas' ? 'active' : '' ?>" href="<?= e(url('admin/voluntarios.php?aba=tarefas')) ?>">
            <i class="bi bi-list-task me-1"></i>Tarefas de Campo (<?= count($tarefas) ?>)
        </a>
    </li>
</ul>

<?php if ($aba === 'lista'): ?>
    <div class="sgt-card p-3 mb-3">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Buscar</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= e($busca) ?>" placeholder="Nome, telefone ou e-mail...">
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
                <label class="form-label small fw-semibold mb-1">Área de atuação</label>
                <select name="area" class="form-select form-select-sm">
                    <option value="">Todas</option>
                    <?php foreach ($areas as $ar): ?>
                        <option value="<?= e($ar) ?>" <?= $areaFiltro === $ar ? 'selected' : '' ?>><?= e($ar) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-fill">Filtrar</button>
                <a href="<?= e(url('admin/voluntarios.php')) ?>" class="btn btn-outline-secondary btn-sm">Limpar</a>
            </div>
        </form>
    </div>

    <div class="sgt-card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                <tr>
                    <th>Nome</th>
                    <th>Bairro / Região</th>
                    <th>Atuação &amp; Disponibilidade</th>
                    <th>Contato</th>
                    <th>Consentimento / Retenção</th>
                    <th>Status</th>
                    <th class="text-end">LGPD / Ações</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($voluntarios)): ?>
                    <tr><td colspan="7" class="text-center py-4 text-muted">Nenhum voluntário cadastrado.</td></tr>
                <?php else: ?>
                    <?php foreach ($voluntarios as $v): ?>
                        <?php
                        $stBadge = match ($v['status']) {
                            'ativo'   => '<span class="badge badge-soft-success">Ativo</span>',
                            'inativo' => '<span class="badge badge-soft-warning">Inativo</span>',
                            default   => '<span class="badge badge-soft-secondary">Anonimizado</span>',
                        };
                        ?>
                        <tr>
                            <td class="fw-semibold text-navy"><?= e($v['nome_completo']) ?></td>
                            <td class="small">
                                <div><?= e($v['bairro_nome'] ?: '—') ?></div>
                                <div class="text-muted"><?= e($v['regiao_administrativa'] ?: '') ?></div>
                            </td>
                            <td class="small">
                                <span class="badge badge-soft-teal"><?= e($v['area_atuacao']) ?></span>
                                <div class="text-muted mt-1"><?= e($v['disponibilidade']) ?></div>
                            </td>
                            <td class="small">
                                <div><?= e($v['telefone'] ?: '—') ?></div>
                                <div class="text-muted"><?= e($v['email'] ?: '—') ?></div>
                            </td>
                            <td class="small">
                                <div>Opt-in: <?= e(format_date($v['data_consentimento'])) ?></div>
                                <div class="text-muted">Até: <?= e(format_date($v['retencao_ate'])) ?></div>
                            </td>
                            <td><?= $stBadge ?></td>
                            <td class="text-end text-nowrap">
                                <?php if (has_permission('voluntarios', 'exportar')): ?>
                                    <a href="<?= e(url('admin/voluntarios.php?exportar_titular=' . (int)$v['id'])) ?>" class="btn btn-sm btn-outline-secondary" title="Exportar dados (LGPD)"><i class="bi bi-download"></i></a>
                                <?php endif; ?>
                                <?php if ($v['status'] !== 'anonimizado' && has_permission('voluntarios', 'editar')): ?>
                                    <a href="<?= e(url('admin/voluntarios.php?editar=' . (int)$v['id'])) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                                    <form method="post" class="d-inline" data-confirm="Anonimizar irreversivelmente os dados pessoais deste voluntário (LGPD)?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="acao" value="anonimizar">
                                        <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-dark" title="Anonimizar (LGPD)"><i class="bi bi-incognito"></i></button>
                                    </form>
                                <?php endif; ?>
                                <?php if (has_permission('voluntarios', 'excluir')): ?>
                                    <form method="post" class="d-inline" data-confirm="Eliminar definitivamente este voluntário?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="acao" value="excluir_voluntario">
                                        <input type="hidden" name="id" value="<?= (int)$v['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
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

<?php else: ?>
    <div class="sgt-card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                <tr>
                    <th>Data prevista</th>
                    <th>Tarefa</th>
                    <th>Voluntário</th>
                    <th>Bairro</th>
                    <th>Status</th>
                    <th class="text-end">Atualizar</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($tarefas)): ?>
                    <tr><td colspan="6" class="text-center py-4 text-muted">Nenhuma tarefa registrada.</td></tr>
                <?php else: ?>
                    <?php foreach ($tarefas as $t): ?>
                        <?php
                        $tb = match ($t['status']) {
                            'concluida'    => '<span class="badge badge-soft-success">Concluída</span>',
                            'em_andamento' => '<span class="badge badge-soft-info">Em andamento</span>',
                            'cancelada'    => '<span class="badge badge-soft-secondary">Cancelada</span>',
                            default        => '<span class="badge badge-soft-warning">Pendente</span>',
                        };
                        ?>
                        <tr>
                            <td class="small text-nowrap fw-semibold"><?= e(format_date($t['data_prevista'])) ?></td>
                            <td>
                                <div class="fw-semibold small text-navy"><?= e($t['titulo']) ?></div>
                                <?php if ($t['observacoes']): ?><div class="small text-muted"><?= e($t['observacoes']) ?></div><?php endif; ?>
                            </td>
                            <td class="small"><?= e($t['voluntario_nome']) ?></td>
                            <td class="small"><?= e($t['bairro_nome'] ?: '—') ?></td>
                            <td><?= $tb ?></td>
                            <td class="text-end">
                                <?php if (has_permission('voluntarios', 'editar') && $t['status'] !== 'concluida'): ?>
                                    <form method="post" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="acao" value="status_tarefa">
                                        <input type="hidden" name="tarefa_id" value="<?= (int)$t['id'] ?>">
                                        <input type="hidden" name="status" value="concluida">
                                        <button type="submit" class="btn btn-sm btn-outline-success py-0">Concluir</button>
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
<?php endif; ?>

<!-- Modal Cadastro Voluntário -->
<?php if (has_permission('voluntarios', 'criar') || has_permission('voluntarios', 'editar')): ?>
<div class="modal fade" id="modalVoluntario" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar_voluntario">
            <input type="hidden" name="id" value="<?= (int)($editVol['id'] ?? 0) ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy"><?= $editVol ? 'Editar Voluntário' : 'Cadastrar Voluntário (Opt-in LGPD)' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Nome completo *</label>
                        <input type="text" name="nome_completo" class="form-control" required value="<?= e($editVol['nome_completo'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Telefone / WhatsApp</label>
                        <input type="text" name="telefone" class="form-control" value="<?= e($editVol['telefone'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">E-mail</label>
                        <input type="email" name="email" class="form-control" value="<?= e($editVol['email'] ?? '') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Bairro de atuação</label>
                        <select name="bairro_id" class="form-select">
                            <option value="">Opcional</option>
                            <?php foreach ($bairros as $b): ?>
                                <option value="<?= (int)$b['id'] ?>" <?= (int)($editVol['bairro_id'] ?? 0) === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Área de atuação *</label>
                        <select name="area_atuacao" class="form-select">
                            <?php foreach ($areas as $ar): ?>
                                <option value="<?= e($ar) ?>" <?= ($editVol['area_atuacao'] ?? '') === $ar ? 'selected' : '' ?>><?= e($ar) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Disponibilidade</label>
                        <select name="disponibilidade" class="form-select">
                            <?php foreach ($disps as $dp): ?>
                                <option value="<?= e($dp) ?>" <?= ($editVol['disponibilidade'] ?? 'Flexível') === $dp ? 'selected' : '' ?>><?= e($dp) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Data do consentimento *</label>
                        <input type="date" name="data_consentimento" class="form-control" required value="<?= e($editVol['data_consentimento'] ?? date('Y-m-d')) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Retenção até *</label>
                        <input type="date" name="retencao_ate" class="form-control" required value="<?= e($editVol['retencao_ate'] ?? date('Y-m-d', strtotime("+{$retMeses} months"))) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Status</label>
                        <select name="status" class="form-select">
                            <option value="ativo" <?= ($editVol['status'] ?? 'ativo') === 'ativo' ? 'selected' : '' ?>>Ativo</option>
                            <option value="inativo" <?= ($editVol['status'] ?? '') === 'inativo' ? 'selected' : '' ?>>Inativo</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <div class="form-check bg-light border rounded-3 p-3 ps-5">
                            <input class="form-check-input" type="checkbox" name="consentimento_lgpd" id="volCons" value="1" required <?= !isset($editVol) || (int)$editVol['consentimento_lgpd'] === 1 ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="volCons">
                                <strong>Confirmo o consentimento explícito (LGPD Opt-in):</strong> o titular autorizou voluntariamente o cadastro para organização de reuniões, ações comunitárias e atividades de campo.
                            </label>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Observações operacionais</label>
                        <textarea name="observacoes" class="form-control" rows="2"><?= e($editVol['observacoes'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <a href="<?= e(url('admin/voluntarios.php')) ?>" class="btn btn-light">Cancelar</a>
                <button type="submit" class="btn btn-primary">Salvar Voluntário</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Nova Tarefa -->
<div class="modal fade" id="modalTarefa" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar_tarefa">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy">Atribuir Tarefa de Campo</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Voluntário ativo *</label>
                    <select name="voluntario_id" class="form-select" required>
                        <option value="">Selecione</option>
                        <?php foreach ($volAtivosList as $va): ?>
                            <option value="<?= (int)$va['id'] ?>"><?= e($va['nome_completo']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Descrição da tarefa *</label>
                    <input type="text" name="titulo" class="form-control" required placeholder="Ex: Apoio na organização da reunião comunitária">
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Bairro</label>
                        <select name="bairro_id" class="form-select">
                            <option value="">Opcional</option>
                            <?php foreach ($bairros as $b): ?>
                                <option value="<?= (int)$b['id'] ?>"><?= e($b['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Data prevista *</label>
                        <input type="date" name="data_prevista" class="form-control" required value="<?= date('Y-m-d') ?>">
                    </div>
                </div>
                <div class="mb-0">
                    <label class="form-label small fw-semibold">Observações</label>
                    <textarea name="observacoes" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary">Salvar Tarefa</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
