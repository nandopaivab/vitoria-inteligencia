<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_permission('equipe', 'ver');
$pdo = db();
$perfis = perfis_disponiveis();
$modulos = system_modules();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $acao = (string)($_POST['acao'] ?? '');

    if ($acao === 'salvar_usuario') {
        $id = (int)($_POST['id'] ?? 0);
        require_permission('equipe', $id > 0 ? 'editar' : 'criar');

        $nome   = trim((string)($_POST['nome'] ?? ''));
        $email  = mb_strtolower(trim((string)($_POST['email'] ?? '')), 'UTF-8');
        $cargo  = trim((string)($_POST['cargo'] ?? ''));
        $tel    = trim((string)($_POST['telefone'] ?? ''));
        $perfil = (string)($_POST['perfil'] ?? 'consulta');
        $senha  = (string)($_POST['senha'] ?? '');
        $ativo  = isset($_POST['ativo']) ? 1 : 0;

        if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !array_key_exists($perfil, $perfis)) {
            flash_set('danger', 'Informe nome, e-mail válido e perfil.');
            redirect('admin/equipe.php');
        }
        if ($id === 0 && strlen($senha) < 8) {
            flash_set('danger', 'Para novos usuários, informe uma senha com pelo menos 8 caracteres.');
            redirect('admin/equipe.php');
        }
        if ($id === (int)$user['id'] && ($ativo === 0 || $perfil !== $user['perfil'])) {
            flash_set('warning', 'Você não pode desativar ou rebaixar o próprio usuário logado.');
            redirect('admin/equipe.php');
        }

        try {
            if ($id > 0) {
                if ($senha !== '') {
                    if (strlen($senha) < 8) {
                        flash_set('danger', 'A nova senha deve ter pelo menos 8 caracteres.');
                        redirect('admin/equipe.php');
                    }
                    $stmt = $pdo->prepare(
                        'UPDATE usuarios SET nome=:n, email=:e, cargo=:c, telefone=:t, perfil=:p, ativo=:a, senha_hash=:sh WHERE id=:id'
                    );
                    $stmt->execute([
                        ':n' => $nome, ':e' => $email, ':c' => $cargo ?: null, ':t' => $tel ?: null,
                        ':p' => $perfil, ':a' => $ativo, ':sh' => password_hash($senha, PASSWORD_DEFAULT), ':id' => $id,
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE usuarios SET nome=:n, email=:e, cargo=:c, telefone=:t, perfil=:p, ativo=:a WHERE id=:id'
                    );
                    $stmt->execute([
                        ':n' => $nome, ':e' => $email, ':c' => $cargo ?: null, ':t' => $tel ?: null,
                        ':p' => $perfil, ':a' => $ativo, ':id' => $id,
                    ]);
                }
                audit_log('equipe', 'editar_usuario', $id, "Usuário {$email} atualizado (perfil: {$perfil}, ativo: {$ativo})");
                flash_set('success', 'Usuário atualizado com sucesso.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO usuarios (nome, email, senha_hash, cargo, telefone, perfil, ativo)
                     VALUES (:n, :e, :sh, :c, :t, :p, :a)'
                );
                $stmt->execute([
                    ':n' => $nome, ':e' => $email, ':sh' => password_hash($senha, PASSWORD_DEFAULT),
                    ':c' => $cargo ?: null, ':t' => $tel ?: null, ':p' => $perfil, ':a' => $ativo,
                ]);
                $newId = (int)$pdo->lastInsertId();
                audit_log('equipe', 'criar_usuario', $newId, "Usuário {$email} criado com perfil {$perfil}");
                flash_set('success', 'Usuário cadastrado com sucesso.');
            }
        } catch (PDOException) {
            flash_set('danger', 'Já existe um usuário cadastrado com este e-mail.');
        }
        redirect('admin/equipe.php');
    }

    if ($acao === 'salvar_permissoes') {
        require_permission('equipe', 'editar');
        $perfilEdit = (string)($_POST['perfil_perm'] ?? '');
        if (!array_key_exists($perfilEdit, $perfis)) {
            flash_set('danger', 'Perfil inválido.');
            redirect('admin/equipe.php?aba=permissoes');
        }
        $posted = $_POST['perm'] ?? [];
        $stmt = $pdo->prepare(
            'INSERT INTO perfil_permissoes (perfil, modulo, pode_ver, pode_criar, pode_editar, pode_excluir, pode_exportar)
             VALUES (:p, :m, :v, :c, :ed, :ex, :exp)
             ON DUPLICATE KEY UPDATE pode_ver=VALUES(pode_ver), pode_criar=VALUES(pode_criar), pode_editar=VALUES(pode_editar), pode_excluir=VALUES(pode_excluir), pode_exportar=VALUES(pode_exportar)'
        );
        foreach (array_keys($modulos) as $modKey) {
            $m = is_array($posted[$modKey] ?? null) ? $posted[$modKey] : [];
            $isAdminCore = ($perfilEdit === 'administrador' && in_array($modKey, ['dashboard', 'equipe', 'configuracoes'], true));
            $stmt->execute([
                ':p'   => $perfilEdit,
                ':m'   => $modKey,
                ':v'   => $isAdminCore ? 1 : (!empty($m['ver']) ? 1 : 0),
                ':c'   => $isAdminCore ? 1 : (!empty($m['criar']) ? 1 : 0),
                ':ed'  => $isAdminCore ? 1 : (!empty($m['editar']) ? 1 : 0),
                ':ex'  => $isAdminCore ? 1 : (!empty($m['excluir']) ? 1 : 0),
                ':exp' => $isAdminCore ? 1 : (!empty($m['exportar']) ? 1 : 0),
            ]);
        }
        audit_log('equipe', 'atualizar_permissoes', null, "Matriz de permissões atualizada para o perfil {$perfilEdit}");
        flash_set('success', 'Permissões do perfil ' . perfil_label($perfilEdit) . ' salvas com sucesso.');
        redirect('admin/equipe.php?aba=permissoes&perfil_perm=' . urlencode($perfilEdit));
    }
}

$aba = (string)($_GET['aba'] ?? 'usuarios');
$perfilPermSel = (string)($_GET['perfil_perm'] ?? 'coordenador');
if (!array_key_exists($perfilPermSel, $perfis)) {
    $perfilPermSel = 'coordenador';
}

$usuarios = $pdo->query('SELECT * FROM usuarios ORDER BY nome ASC')->fetchAll();
$matrixSel = load_profile_permissions($perfilPermSel, true);

// Filtros de auditoria
$logMod = trim((string)($_GET['log_modulo'] ?? ''));
$logUser = (int)($_GET['log_usuario'] ?? 0);
$logWhere = ['1=1'];
$logParams = [];
if ($logMod !== '') {
    $logWhere[] = 'modulo = :m';
    $logParams[':m'] = $logMod;
}
if ($logUser > 0) {
    $logWhere[] = 'usuario_id = :u';
    $logParams[':u'] = $logUser;
}
$stmtLogs = $pdo->prepare(
    'SELECT * FROM logs_auditoria WHERE ' . implode(' AND ', $logWhere) . ' ORDER BY id DESC LIMIT 150'
);
$stmtLogs->execute($logParams);
$logs = $stmtLogs->fetchAll();

$editUser = null;
if (!empty($_GET['editar']) && has_permission('equipe', 'editar')) {
    $stE = $pdo->prepare('SELECT * FROM usuarios WHERE id = :id LIMIT 1');
    $stE->execute([':id' => (int)$_GET['editar']]);
    $editUser = $stE->fetch() ?: null;
}

$pageTitle = 'Equipe e Permissões';
$activeMenu = 'equipe';
$extraScripts = $editUser ? '<script>bootstrap.Modal.getOrCreateInstance(document.getElementById("modalUsuario")).show();</script>' : '';

include SGT_ROOT . '/includes/header.php';
?>

<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h2 class="h5 fw-bold text-navy mb-0">Equipe, Perfis de Acesso e Auditoria</h2>
        <p class="text-muted small mb-0">Gerencie usuários, controle permissões por módulo e consulte o histórico de ações.</p>
    </div>
    <?php if (has_permission('equipe', 'criar')): ?>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalUsuario">
            <i class="bi bi-person-plus me-1"></i>Novo Usuário
        </button>
    <?php endif; ?>
</div>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <a class="nav-link fw-semibold <?= $aba === 'usuarios' ? 'active' : '' ?>" href="<?= e(url('admin/equipe.php?aba=usuarios')) ?>">
            <i class="bi bi-people me-1"></i>Usuários (<?= count($usuarios) ?>)
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link fw-semibold <?= $aba === 'permissoes' ? 'active' : '' ?>" href="<?= e(url('admin/equipe.php?aba=permissoes')) ?>">
            <i class="bi bi-shield-lock me-1"></i>Matriz de Permissões
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link fw-semibold <?= $aba === 'auditoria' ? 'active' : '' ?>" href="<?= e(url('admin/equipe.php?aba=auditoria')) ?>">
            <i class="bi bi-activity me-1"></i>Logs de Auditoria
        </a>
    </li>
</ul>

<?php if ($aba === 'usuarios'): ?>
    <div class="sgt-card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                <tr>
                    <th>Nome</th>
                    <th>E-mail</th>
                    <th>Cargo</th>
                    <th>Perfil</th>
                    <th>Último acesso</th>
                    <th>Status</th>
                    <th class="text-end">Ações</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($usuarios as $u): ?>
                    <tr>
                        <td class="fw-semibold text-navy"><?= e($u['nome']) ?></td>
                        <td class="small"><?= e($u['email']) ?></td>
                        <td class="small text-muted"><?= e($u['cargo'] ?: '—') ?></td>
                        <td><span class="badge badge-soft-teal"><?= e(perfil_label((string)$u['perfil'])) ?></span></td>
                        <td class="small text-muted"><?= e(format_datetime($u['ultimo_acesso'])) ?></td>
                        <td><?= (int)$u['ativo'] === 1 ? '<span class="badge badge-soft-success">Ativo</span>' : '<span class="badge badge-soft-secondary">Inativo</span>' ?></td>
                        <td class="text-end">
                            <?php if (has_permission('equipe', 'editar')): ?>
                                <a href="<?= e(url('admin/equipe.php?editar=' . (int)$u['id'])) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($aba === 'permissoes'): ?>
    <div class="sgt-card p-3 p-md-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
            <div>
                <h3 class="h6 fw-bold text-navy mb-0">Controle de Acesso por Módulo</h3>
                <p class="small text-muted mb-0">Selecione o perfil para visualizar ou ajustar permissões granulares.</p>
            </div>
            <div class="btn-group btn-group-sm">
                <?php foreach ($perfis as $pk => $pl): ?>
                    <a href="<?= e(url('admin/equipe.php?aba=permissoes&perfil_perm=' . $pk)) ?>"
                       class="btn <?= $perfilPermSel === $pk ? 'btn-primary' : 'btn-outline-primary' ?>"><?= e($pl) ?></a>
                <?php endforeach; ?>
            </div>
        </div>

        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar_permissoes">
            <input type="hidden" name="perfil_perm" value="<?= e($perfilPermSel) ?>">
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-3">
                    <thead>
                    <tr>
                        <th>Módulo</th>
                        <th class="text-center">Visualizar</th>
                        <th class="text-center">Criar</th>
                        <th class="text-center">Editar</th>
                        <th class="text-center">Excluir</th>
                        <th class="text-center">Exportar</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($modulos as $mKey => $mMeta): ?>
                        <?php
                        $p = $matrixSel[$mKey] ?? ['ver' => false, 'criar' => false, 'editar' => false, 'excluir' => false, 'exportar' => false];
                        $locked = ($perfilPermSel === 'administrador' && in_array($mKey, ['dashboard', 'equipe', 'configuracoes'], true));
                        $disabled = (!has_permission('equipe', 'editar') || $locked) ? 'disabled' : '';
                        ?>
                        <tr>
                            <td class="fw-semibold"><i class="bi <?= e($mMeta['icon']) ?> me-2 text-teal"></i><?= e($mMeta['label']) ?></td>
                            <?php foreach (['ver', 'criar', 'editar', 'excluir', 'exportar'] as $act): ?>
                                <td class="text-center">
                                    <input class="form-check-input" type="checkbox"
                                           name="perm[<?= e($mKey) ?>][<?= $act ?>]" value="1"
                                           <?= ($locked || !empty($p[$act])) ? 'checked' : '' ?> <?= $disabled ?>>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (has_permission('equipe', 'editar')): ?>
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-check2 me-1"></i>Salvar Permissões de <?= e(perfil_label($perfilPermSel)) ?>
                </button>
            <?php endif; ?>
        </form>
    </div>

<?php else: ?>
    <div class="sgt-card p-3 mb-3">
        <form method="get" class="row g-2 align-items-end">
            <input type="hidden" name="aba" value="auditoria">
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Usuário</label>
                <select name="log_usuario" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <?php foreach ($usuarios as $u): ?>
                        <option value="<?= (int)$u['id'] ?>" <?= $logUser === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['nome']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold mb-1">Módulo</label>
                <select name="log_modulo" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    <?php foreach (array_merge(['autenticacao' => ['label' => 'Autenticação']], $modulos) as $mk => $mm): ?>
                        <option value="<?= e($mk) ?>" <?= $logMod === $mk ? 'selected' : '' ?>><?= e($mm['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-fill">Filtrar Logs</button>
                <a href="<?= e(url('admin/equipe.php?aba=auditoria')) ?>" class="btn btn-outline-secondary btn-sm">Limpar</a>
            </div>
        </form>
    </div>

    <div class="sgt-card">
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead>
                <tr>
                    <th>Data / Hora</th>
                    <th>Usuário</th>
                    <th>Módulo</th>
                    <th>Ação</th>
                    <th>Detalhes</th>
                    <th>IP</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($logs)): ?>
                    <tr><td colspan="6" class="text-center py-4 text-muted">Nenhum log registrado.</td></tr>
                <?php else: ?>
                    <?php foreach ($logs as $lg): ?>
                        <tr>
                            <td class="small text-nowrap"><?= e(format_datetime($lg['criado_em'])) ?></td>
                            <td class="small fw-semibold"><?= e($lg['usuario_nome'] ?: 'Sistema') ?></td>
                            <td><span class="badge badge-soft-secondary"><?= e($lg['modulo']) ?></span></td>
                            <td class="small"><code><?= e($lg['acao']) ?></code></td>
                            <td class="small text-muted"><?= e($lg['detalhes'] ?: '—') ?></td>
                            <td class="small text-muted"><?= e($lg['ip_address'] ?: '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<!-- Modal Cadastro / Edição Usuário -->
<?php if (has_permission('equipe', 'criar') || has_permission('equipe', 'editar')): ?>
<div class="modal fade" id="modalUsuario" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="post" class="modal-content" autocomplete="off">
            <?= csrf_field() ?>
            <input type="hidden" name="acao" value="salvar_usuario">
            <input type="hidden" name="id" value="<?= (int)($editUser['id'] ?? 0) ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-bold text-navy"><?= $editUser ? 'Editar Usuário' : 'Cadastrar Usuário' ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Nome completo *</label>
                    <input type="text" name="nome" class="form-control" required value="<?= e($editUser['nome'] ?? '') ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">E-mail de acesso *</label>
                    <input type="email" name="email" class="form-control" required value="<?= e($editUser['email'] ?? '') ?>">
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Cargo / Função</label>
                        <input type="text" name="cargo" class="form-control" value="<?= e($editUser['cargo'] ?? '') ?>">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Perfil *</label>
                        <select name="perfil" class="form-select" required>
                            <?php foreach ($perfis as $pk => $pl): ?>
                                <option value="<?= e($pk) ?>" <?= ($editUser['perfil'] ?? 'operador') === $pk ? 'selected' : '' ?>><?= e($pl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Telefone institucional</label>
                    <input type="text" name="telefone" class="form-control" value="<?= e($editUser['telefone'] ?? '') ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold"><?= $editUser ? 'Nova senha (deixe em branco para manter)' : 'Senha inicial (mín. 8 caracteres) *' ?></label>
                    <input type="password" name="senha" class="form-control" <?= $editUser ? '' : 'required' ?> minlength="8">
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="ativo" id="uAtivo" value="1" <?= !isset($editUser) || (int)$editUser['ativo'] === 1 ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold" for="uAtivo">Usuário ativo</label>
                </div>
            </div>
            <div class="modal-footer">
                <a href="<?= e(url('admin/equipe.php')) ?>" class="btn btn-light">Cancelar</a>
                <button type="submit" class="btn btn-primary">Salvar Usuário</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include SGT_ROOT . '/includes/footer.php'; ?>
