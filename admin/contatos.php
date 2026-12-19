<?php
declare(strict_types=1);

/**
 * Módulo de Contatos Administrativos (Acesso Restrito — Conformidade LGPD).
 * Armazena apenas dados estritamente necessários para finalidades administrativas documentadas.
 * Vedado qualquer dado sensível de opinião política, intenção de voto, religião ou filiação partidária.
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_permission('contatos', 'ver');
$pdo = db();
$basesLegais = lgpd_bases_legais();
$retencaoPadraoMeses = max(1, (int)get_config('lgpd_retencao_contatos_meses', '24'));

// Exportação individual de dados do titular (Portabilidade / Acesso — Art. 18, II e V da LGPD)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['exportar_titular'])) {
    require_permission('contatos', 'exportar');
    $cid = (int)$_GET['exportar_titular'];
    $stmt = $pdo->prepare(
        'SELECT c.*, b.nome AS bairro_nome, l.nome AS localidade_nome
         FROM contatos_administrativos c
         LEFT JOIN bairros b ON b.id = c.bairro_id
         LEFT JOIN localidades l ON l.id = c.localidade_id
         WHERE c.id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $cid]);
    $row = $stmt->fetch();
    if (!$row) {
        flash_set('danger', 'Contato não encontrado.');
        redirect('admin/contatos.php');
    }

    $pdo->prepare(
        'INSERT INTO lgpd_solicitacoes (contato_id, tipo_solicitacao, descricao, status, responsavel_id)
         VALUES (:cid, :tipo, :desc, :st, :uid)'
    )->execute([
        ':cid'  => $cid,
        ':tipo' => 'portabilidade',
        ':desc' => 'Exportação de dados pessoais em formato JSON para atendimento ao titular (Art. 18 LGPD).',
        ':st'   => 'atendida',
        ':uid'  => (int)$user['id'],
    ]);
    audit_log('contatos', 'lgpd_exportar_titular', $cid, 'Exportação de dados do titular para atendimento LGPD');

    $payload = [
        'documento'                   => 'Relatório de Dados do Titular — Art. 18 da LGPD (Lei nº 13.709/2018)',
        'emitido_em'                  => date('c'),
        'controlador'                 => get_config('sistema_nome', 'SGT — Gestão Territorial e Administrativa'),
        'canal_encarregado_dpo'       => get_config('lgpd_encarregado_contato', 'Não informado'),
        'dados_cadastrados'           => [
            'nome_completo'             => $row['nome_completo'],
            'cargo_funcao'              => $row['cargo_funcao'],
            'orgao_entidade'            => $row['orgao_entidade'],
            'bairro'                    => $row['bairro_nome'],
            'localidade'                => $row['localidade_nome'],
            'telefone'                  => $row['telefone'],
            'email'                     => $row['email'],
            'finalidade_administrativa' => $row['finalidade_administrativa'],
            'base_legal_lgpd'           => $basesLegais[$row['base_legal_lgpd']] ?? $row['base_legal_lgpd'],
            'data_base_legal'           => $row['data_base_legal'],
            'prazo_retencao_ate'        => $row['retencao_ate'],
            'status_tratamento'         => $row['status'],
            'criado_em'                 => $row['criado_em'],
        ],
    ];

    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="titular_lgpd_' . $cid . '_' . date('Ymd') . '.json"');
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $acao = (string)($_POST['acao'] ?? '');

    if ($acao === 'salvar') {
        $id = (int)($_POST['id'] ?? 0);
        require_permission('contatos', $id > 0 ? 'editar' : 'criar');

        $nome       = trim((string)($_POST['nome_completo'] ?? ''));
        $cargo      = trim((string)($_POST['cargo_funcao'] ?? ''));
        $orgao      = trim((string)($_POST['orgao_entidade'] ?? ''));
        $bairroId   = !empty($_POST['bairro_id']) ? (int)$_POST['bairro_id'] : null;
        $locId      = !empty($_POST['localidade_id']) ? (int)$_POST['localidade_id'] : null;
        $telefone   = trim((string)($_POST['telefone'] ?? ''));
        $email      = trim((string)($_POST['email'] ?? ''));
        $finalidade = trim((string)($_POST['finalidade_administrativa'] ?? ''));
        $baseLegal  = (string)($_POST['base_legal_lgpd'] ?? '');
        $dataBase   = sanitize_date($_POST['data_base_legal'] ?? null) ?? date('Y-m-d');
        $retencao   = sanitize_date($_POST['retencao_ate'] ?? null) ?? date('Y-m-d', strtotime("+{$retencaoPadraoMeses} months"));
        $obs        = trim((string)($_POST['observacoes_administrativas'] ?? ''));

        if ($nome === '' || $finalidade === '' || !array_key_exists($baseLegal, $basesLegais)) {
            flash_set('danger', 'Informe nome completo, finalidade administrativa documentada e base legal LGPD válida.');
            redirect('admin/contatos.php');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash_set('danger', 'Informe um endereço de e-mail válido.');
            redirect('admin/contatos.php');
        }

        if ($id > 0) {
            $stmt = $pdo->prepare(
                "UPDATE contatos_administrativos
                 SET nome_completo=:nome, cargo_funcao=:cargo, orgao_entidade=:org, bairro_id=:bid, localidade_id=:lid,
                     telefone=:tel, email=:em, finalidade_administrativa=:fin, base_legal_lgpd=:bl, data_base_legal=:dbl,
                     retencao_ate=:ret, observacoes_administrativas=:obs
                 WHERE id=:id AND status <> 'anonimizado'"
            );
            $stmt->execute([
                ':nome' => $nome, ':cargo' => $cargo ?: null, ':org' => $orgao ?: null, ':bid' => $bairroId,
                ':lid' => $locId, ':tel' => $telefone ?: null, ':em' => $email ?: null, ':fin' => $finalidade,
                ':bl' => $baseLegal, ':dbl' => $dataBase, ':ret' => $retencao, ':obs' => $obs ?: null, ':id' => $id,
            ]);
            $pdo->prepare(
                "INSERT INTO lgpd_solicitacoes (contato_id, tipo_solicitacao, descricao, status, responsavel_id)
                 VALUES (:cid, 'retificacao', :desc, 'atendida', :uid)"
            )->execute([':cid' => $id, ':desc' => 'Atualização/retificação cadastral do registro.', ':uid' => (int)$user['id']]);
            audit_log('contatos', 'editar', $id, 'Contato administrativo retificado/atualizado');
            flash_set('success', 'Contato administrativo atualizado com sucesso.');
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO contatos_administrativos
                 (nome_completo, cargo_funcao, orgao_entidade, bairro_id, localidade_id, telefone, email,
                  finalidade_administrativa, base_legal_lgpd, data_base_legal, retencao_ate, observacoes_administrativas, status, criado_por)
                 VALUES (:nome, :cargo, :org, :bid, :lid, :tel, :em, :fin, :bl, :dbl, :ret, :obs, 'ativo', :uid)"
            );
            $stmt->execute([
                ':nome' => $nome, ':cargo' => $cargo ?: null, ':org' => $orgao ?: null, ':bid' => $bairroId,
                ':lid' => $locId, ':tel' => $telefone ?: null, ':em' => $email ?: null, ':fin' => $finalidade,
                ':bl' => $baseLegal, ':dbl' => $dataBase, ':ret' => $retencao, ':obs' => $obs ?: null, ':uid' => (int)$user['id'],
            ]);
            $newId = (int)$pdo->lastInsertId();
            audit_log('contatos', 'criar', $newId, "Contato administrativo cadastrado (base legal: {$baseLegal})");
            flash_set('success', 'Contato administrativo cadastrado com base legal registrada.');
        }
        redirect('admin/contatos.php');
    }

    if ($acao === 'restringir') {
        require_permission('contatos', 'editar');
        $id = (int)($_POST['id'] ?? 0);
        $motivo = trim((string)($_POST['motivo'] ?? 'Revogação/restrição de uso solicitada pelo titular.'));
        $pdo->prepare("UPDATE contatos_administrativos SET status = 'restrito' WHERE id = :id AND status = 'ativo'")->execute([':id' => $id]);
        $pdo->prepare(
            "INSERT INTO lgpd_solicitacoes (contato_id, tipo_solicitacao, descricao, status, responsavel_id)
             VALUES (:cid, 'restricao', :desc, 'atendida', :uid)"
        )->execute([':cid' => $id, ':desc' => $motivo, ':uid' => (int)$user['id']]);
        audit_log('contatos', 'lgpd_restringir', $id, $motivo);
        flash_set('info', 'Tratamento restrito com sucesso (registro marcado como restrito conforme LGPD).');
        redirect('admin/contatos.php');
    }

    if ($acao === 'anonimizar') {
        require_permission('contatos', 'editar');
        $id = (int)($_POST['id'] ?? 0);
        $motivo = trim((string)($_POST['motivo'] ?? 'Anonimização irreversível a pedido do titular ou término de retenção.'));
        $pdo->prepare(
            "UPDATE contatos_administrativos
             SET nome_completo = CONCAT('TITULAR ANONIMIZADO #', id),
                 cargo_funcao = NULL,
                 orgao_entidade = NULL,
                 telefone = NULL,
                 email = NULL,
                 observacoes_administrativas = 'Dados pessoais anonimizados irreversivelmente nos termos do Art. 18, IV da LGPD.',
                 status = 'anonimizado',
                 anonimizado_em = NOW()
             WHERE id = :id"
        )->execute([':id' => $id]);
        $pdo->prepare(
            "INSERT INTO lgpd_solicitacoes (contato_id, tipo_solicitacao, descricao, status, responsavel_id)
             VALUES (:cid, 'anonimizacao', :desc, 'atendida', :uid)"
        )->execute([':cid' => $id, ':desc' => $motivo, ':uid' => (int)$user['id']]);
        audit_log('contatos', 'lgpd_anonimizar', $id, $motivo);
        flash_set('success', 'Dados pessoais do contato anonimizados irreversivelmente.');
        redirect('admin/contatos.php');
    }

    if ($acao === 'excluir') {
        require_permission('contatos', 'excluir');
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare(
            "INSERT INTO lgpd_solicitacoes (contato_id, tipo_solicitacao, descricao, status, responsavel_id)
             VALUES (NULL, 'exclusao', :desc, 'atendida', :uid)"
        )->execute([':desc' => "Eliminação definitiva do contato #{$id} conforme Art. 18, VI da LGPD.", ':uid' => (int)$user['id']]);
        $pdo->prepare('DELETE FROM contatos_administrativos WHERE id = :id')->execute([':id' => $id]);
        audit_log('contatos', 'lgpd_excluir', $id, "Registro #{$id} eliminado definitivamente (sem retenção de PII)");
        flash_set('success', 'Contato eliminado definitivamente da base de dados.');
        redirect('admin/contatos.php');
    }
}

$busca = trim((string)($_GET['q'] ?? ''));
$bairroFiltro = (int)($_GET['bairro_id'] ?? 0);
$statusFiltro = trim((string)($_GET['status'] ?? ''));

$where = ['1=1'];
$params = [];
if ($busca !== '') {
    $where[] = '(c.nome_completo LIKE :q OR c.orgao_entidade LIKE :q2 OR c.cargo_funcao LIKE :q3 OR c.finalidade_administrativa LIKE :q4)';
    $params[':q'] = '%' . $busca . '%';
    $params[':q2'] = '%' . $busca . '%';
    $params[':q3'] = '%' . $busca . '%';
    $params[':q4'] = '%' . $busca . '%';
}
if ($bairroFiltro > 0) {
    $where[] = 'c.bairro_id = :bid';
    $params[':bid'] = $bairroFiltro;
}
if ($statusFiltro !== '' && in_array($statusFiltro, ['ativo', 'restrito', 'anonimizado'], true)) {
    $where[] = 'c.status = :st';
    $params[':st'] = $statusFiltro;
}

$stmt = $pdo->prepare(
    'SELECT c.*, b.nome AS bairro_nome, l.nome AS localidade_nome
     FROM contatos_administrativos c
     LEFT JOIN bairros b ON b.id = c.bairro_id
     LEFT JOIN localidades l ON l.id = c.localidade_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY c.criado_em DESC'
);
$stmt->execute($params);
$contatos = $stmt->fetchAll();

$expirados = (int)$pdo->query("SELECT COUNT(*) FROM contatos_administrativos WHERE status <> 'anonimizado' AND retencao_ate < CURDATE()")->fetchColumn();
$solicitacoesLgpd = $pdo->query(
    'SELECT s.*, u.nome AS responsavel_nome
     FROM lgpd_solicitacoes s
     LEFT JOIN usuarios u ON u.id = s.responsavel_id
     ORDER BY s.criado_em DESC LIMIT 30'
)->fetchAll();

$bairros = $pdo->query('SELECT id, nome FROM bairros WHERE ativo = 1 ORDER BY nome ASC')->fetchAll();

$editContato = null;
if (!empty($_GET['editar']) && has_permission('contatos', 'editar')) {
    $stE = $pdo->prepare("SELECT * FROM contatos_administrativos WHERE id = :id AND status <> 'anonimizado' LIMIT 1");
    $stE->execute([':id' => (int)$_GET['editar']]);
    $editContato = $stE->fetch() ?: null;
}

$pageTitle = 'Contatos Administrativos (LGPD)';
$activeMenu = 'contatos';
$extraScripts = '<script>
    SGT.bindBairroLocalidade("ctBairro", "ctLocalidade", ' . json_encode($editContato['localidade_id'] ?? null) . ');
    ' . ($editContato ? 'bootstrap.Modal.getOrCreateInstance(document.getElementById("modalContato")).show();' : '') . '
</script>';

include SGT_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-navy mb-0">Contatos Administrativos — Acesso Restrito</h2>
        <p class="text-muted small mb-0">Cadastro institucional mínimo com finalidade documentada, base legal e mecanismos de atendimento ao titular (LGPD).</p>
    </div>
    <?php if (has_permission('contatos', 'criar')): ?>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalContato">
            <i class="bi bi-person-plus me-1"></i>Novo Contato Administrativo
        </button>
    <?php endif; ?>
</div>

<div class="alert alert-info border-0 shadow-sm small d-flex align-items-start gap-2 mb-3">
    <i class="bi bi-shield-check fs-5 text-primary mt-1"></i>
    <div>
        <strong>Política de Conformidade LGPD (Lei nº 13.709/2018):</strong>
        Este módulo armazena exclusivamente informações necessárias para finalidades administrativas documentadas.
        <strong>É estritamente vedado</strong> registrar dados sobre intenção de voto, opinião política, religião, preferência partidária ou perfil ideológico.
        Todas as consultas, alterações, exportações e anonimizações são auditadas.
    </div>
</div>

<?php if ($expirados > 0): ?>
    <div class="alert alert-warning border-0 shadow-sm small mb-3">
        <i class="bi bi-exclamation-triangle-fill me-1"></i>
        Existem <strong><?= $expirados ?></strong> contato(s) com prazo de retenção vencido. Revise-os para renovação da base legal, anonimização ou eliminação definitiva.
    </div>
<?php endif; ?>

<ul class="nav nav-tabs mb-3" role="tablist">
    <li class="nav-item">
        <button class="nav-link active fw-semibold" data-bs-toggle="tab" data-bs-target="#tabContatosLista" type="button">
            <i class="bi bi-person-vcard me-1"></i>Contatos (<?= count($contatos) ?>)
        </button>
    </li>
    <li class="nav-item">
        <button class="nav-link fw-semibold" data-bs-toggle="tab" data-bs-target="#tabLgpdLog" type="button">
            <i class="bi bi-journal-check me-1"></i>Registro de Direitos dos Titulares (<?= count($solicitacoesLgpd) ?>)
        </button>
    </li>
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="tabContatosLista">
        <div class="sgt-card p-3 mb-3">
            <form method="get" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold mb-1">Buscar</label>
                    <input type="text" name="q" class="form-control form-control-sm" value="<?= e($busca) ?>" placeholder="Nome, órgão, cargo ou finalidade...">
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
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Todos</option>
                        <option value="ativo" <?= $statusFiltro === 'ativo' ? 'selected' : '' ?>>Ativo</option>
                        <option value="restrito" <?= $statusFiltro === 'restrito' ? 'selected' : '' ?>>Restrito</option>
                        <option value="anonimizado" <?= $statusFiltro === 'anonimizado' ? 'selected' : '' ?>>Anonimizado</option>
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill">Filtrar</button>
                    <a href="<?= e(url('admin/contatos.php')) ?>" class="btn btn-outline-secondary btn-sm">Limpar</a>
                </div>
            </form>
        </div>

        <div class="sgt-card">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                    <tr>
                        <th>Nome / Cargo / Entidade</th>
                        <th>Contato</th>
                        <th>Finalidade &amp; Base Legal</th>
                        <th>Retenção até</th>
                        <th>Status</th>
                        <th class="text-end">Direitos LGPD / Ações</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($contatos)): ?>
                        <tr><td colspan="6" class="text-center py-4 text-muted">Nenhum contato administrativo cadastrado.</td></tr>
                    <?php else: ?>
                        <?php foreach ($contatos as $c): ?>
                            <?php
                            $vencido = $c['status'] !== 'anonimizado' && $c['retencao_ate'] < date('Y-m-d');
                            $stBadge = match ($c['status']) {
                                'ativo'       => '<span class="badge badge-soft-success">Ativo</span>',
                                'restrito'    => '<span class="badge badge-soft-warning">Restrito</span>',
                                default       => '<span class="badge badge-soft-secondary">Anonimizado</span>',
                            };
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold text-navy"><?= e($c['nome_completo']) ?></div>
                                    <div class="small text-muted">
                                        <?= e(trim(($c['cargo_funcao'] ?? '') . ($c['orgao_entidade'] ? ' · ' . $c['orgao_entidade'] : '')) ?: '—') ?>
                                    </div>
                                    <?php if (!empty($c['bairro_nome'])): ?>
                                        <div class="small text-muted"><i class="bi bi-geo-alt me-1"></i><?= e($c['bairro_nome']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <div><?= e($c['telefone'] ?: '—') ?></div>
                                    <div class="text-muted"><?= e($c['email'] ?: '—') ?></div>
                                </td>
                                <td class="small" style="max-width:280px;">
                                    <div class="fw-semibold text-truncate" title="<?= e($c['finalidade_administrativa']) ?>"><?= e($c['finalidade_administrativa']) ?></div>
                                    <div class="text-muted" style="font-size:0.78rem;"><?= e($basesLegais[$c['base_legal_lgpd']] ?? $c['base_legal_lgpd']) ?></div>
                                </td>
                                <td class="small text-nowrap">
                                    <span class="<?= $vencido ? 'text-danger fw-bold' : '' ?>"><?= e(format_date($c['retencao_ate'])) ?></span>
                                    <?php if ($vencido): ?><br><span class="badge badge-soft-danger">Vencido</span><?php endif; ?>
                                </td>
                                <td><?= $stBadge ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if (has_permission('contatos', 'exportar')): ?>
                                        <a href="<?= e(url('admin/contatos.php?exportar_titular=' . (int)$c['id'])) ?>" class="btn btn-sm btn-outline-secondary" title="Exportar dados do titular (JSON - Art. 18 LGPD)">
                                            <i class="bi bi-download"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($c['status'] !== 'anonimizado' && has_permission('contatos', 'editar')): ?>
                                        <a href="<?= e(url('admin/contatos.php?editar=' . (int)$c['id'])) ?>" class="btn btn-sm btn-outline-primary" title="Retificar"><i class="bi bi-pencil"></i></a>
                                        <?php if ($c['status'] === 'ativo'): ?>
                                            <form method="post" class="d-inline" data-confirm="Restringir o tratamento deste contato (revogação/bloqueio LGPD)?">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="acao" value="restringir">
                                                <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-warning" title="Restringir uso (LGPD)"><i class="bi bi-slash-circle"></i></button>
                                            </form>
                                        <?php endif; ?>
                                        <form method="post" class="d-inline" data-confirm="ATENÇÃO: A anonimização é IRREVERSÍVEL e apagará nome, telefone e e-mail deste contato. Continuar?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="acao" value="anonimizar">
                                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-dark" title="Anonimizar irreversivelmente (LGPD)"><i class="bi bi-incognito"></i></button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (has_permission('contatos', 'excluir')): ?>
                                        <form method="post" class="d-inline" data-confirm="Eliminar definitivamente este registro de contato da base de dados?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="acao" value="excluir">
                                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminação definitiva (LGPD)"><i class="bi bi-trash"></i></button>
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

    <div class="tab-pane fade" id="tabLgpdLog">
        <div class="sgt-card">
            <div class="sgt-card-header">
                <span class="fw-semibold small text-navy">Histórico de Atendimento a Direitos dos Titulares (Art. 18 LGPD)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                    <tr>
                        <th>Data / Hora</th>
                        <th>Tipo</th>
                        <th>Descrição</th>
                        <th>Responsável</th>
                        <th>Status</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($solicitacoesLgpd)): ?>
                        <tr><td colspan="5" class="text-center py-4 text-muted">Nenhuma solicitação LGPD registrada até o momento.</td></tr>
                    <?php else: ?>
                        <?php foreach ($solicitacoesLgpd as $s): ?>
                            <tr>
                                <td class="small text-nowrap"><?= e(format_datetime($s['criado_em'])) ?></td>
                                <td><span class="badge badge-soft-primary text-capitalize"><?= e($s['tipo_solicitacao']) ?></span></td>
                                <td class="small"><?= e($s['descricao']) ?></td>
                                <td class="small"><?= e($s['responsavel_nome'] ?: 'Sistema') ?></td>
                                <td><span class="badge badge-soft-success text-capitalize"><?= e($s['status']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal Cadastro / Retificação -->
<?php if (has_permission('contatos', 'criar') || has_permission('contatos', 'editar')): ?>
<div class="modal fade" id="modalContato" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar">
            <input type="hidden" name="id" value="<?= (int)($editContato['id'] ?? 0) ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy"><?= $editContato ? 'Retificar Contato Administrativo' : 'Novo Contato Administrativo' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Nome completo *</label>
                        <input type="text" name="nome_completo" class="form-control" required value="<?= e($editContato['nome_completo'] ?? '') ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Cargo / Função</label>
                        <input type="text" name="cargo_funcao" class="form-control" value="<?= e($editContato['cargo_funcao'] ?? '') ?>" placeholder="Ex: Gestor de UBS">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Órgão / Entidade</label>
                        <input type="text" name="orgao_entidade" class="form-control" value="<?= e($editContato['orgao_entidade'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Telefone institucional / contato</label>
                        <input type="text" name="telefone" class="form-control" value="<?= e($editContato['telefone'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">E-mail</label>
                        <input type="email" name="email" class="form-control" value="<?= e($editContato['email'] ?? '') ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Bairro vinculado</label>
                        <select name="bairro_id" id="ctBairro" class="form-select">
                            <option value="">Opcional</option>
                            <?php foreach ($bairros as $b): ?>
                                <option value="<?= (int)$b['id'] ?>" <?= (int)($editContato['bairro_id'] ?? 0) === (int)$b['id'] ? 'selected' : '' ?>><?= e($b['nome']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Localidade vinculada</label>
                        <select name="localidade_id" id="ctLocalidade" class="form-select" data-empty-label="Opcional" data-selected="<?= e($editContato['localidade_id'] ?? '') ?>">
                            <option value="">Opcional</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Finalidade administrativa documentada *</label>
                        <textarea name="finalidade_administrativa" class="form-control" rows="2" required placeholder="Descreva objetivamente a finalidade administrativa específica para a qual este contato é mantido..."><?= e($editContato['finalidade_administrativa'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Base legal LGPD *</label>
                        <select name="base_legal_lgpd" class="form-select" required>
                            <option value="">Selecione a base legal</option>
                            <?php foreach ($basesLegais as $bk => $bl): ?>
                                <option value="<?= e($bk) ?>" <?= ($editContato['base_legal_lgpd'] ?? '') === $bk ? 'selected' : '' ?>><?= e($bl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Data da coleta/ciência *</label>
                        <input type="date" name="data_base_legal" class="form-control" required value="<?= e($editContato['data_base_legal'] ?? date('Y-m-d')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Retenção até *</label>
                        <input type="date" name="retencao_ate" class="form-control" required value="<?= e($editContato['retencao_ate'] ?? date('Y-m-d', strtotime("+{$retencaoPadraoMeses} months"))) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Observações estritamente administrativas</label>
                        <textarea name="observacoes_administrativas" class="form-control" rows="2" placeholder="Não registrar opiniões políticas, religião ou dados sensíveis."><?= e($editContato['observacoes_administrativas'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <a href="<?= e(url('admin/contatos.php')) ?>" class="btn btn-light">Cancelar</a>
                <button type="submit" class="btn btn-primary">Salvar Contato</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
