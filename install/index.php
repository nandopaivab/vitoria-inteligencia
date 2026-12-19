<?php
declare(strict_types=1);

/**
 * Instalador Web — Compatível com Hospedagem Compartilhada e Painel Plesk.
 * Bloqueado automaticamente após a criação de install/install.lock.
 */

define('SGT_ROOT', dirname(__DIR__));
date_default_timezone_set('America/Sao_Paulo');

$lockFile = __DIR__ . '/install.lock';
$configFile = SGT_ROOT . '/config/config.local.php';

if (is_file($lockFile)) {
    http_response_code(403);
    ?>
    <!doctype html>
    <html lang="pt-BR">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Instalador Bloqueado — SGT</title>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    </head>
    <body class="bg-light d-flex align-items-center min-vh-100">
    <div class="container">
        <div class="card shadow-sm border-0 mx-auto" style="max-width:540px;">
            <div class="card-body p-5 text-center">
                <div class="badge bg-success-subtle text-success fs-6 px-3 py-2 mb-3">Instalação Concluída</div>
                <h3 class="fw-bold mb-2">Instalador Bloqueado</h3>
                <p class="text-muted mb-4">
                    O sistema já foi instalado e o instalador foi bloqueado por segurança (<code>install/install.lock</code>).
                    Para proteção adicional em produção, recomenda-se remover o diretório <code>/install</code> pelo gerenciador de arquivos do Plesk.
                </p>
                <a href="../login.php" class="btn btn-primary px-4">Ir para o Login</a>
            </div>
        </div>
    </div>
    </body>
    </html>
    <?php
    exit;
}

session_name('SGT_INSTALL');
session_start();
if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Verificação de requisitos do ambiente
$checks = [
    'PHP 8.2 ou superior'            => version_compare(PHP_VERSION, '8.2.0', '>='),
    'Extensão PDO habilitada'        => extension_loaded('pdo'),
    'Extensão PDO MySQL habilitada'  => extension_loaded('pdo_mysql'),
    'Extensão JSON habilitada'       => extension_loaded('json'),
    'Extensão MBString habilitada'   => extension_loaded('mbstring'),
    'Diretório /config gravável'     => is_writable(SGT_ROOT . '/config'),
    'Diretório /uploads gravável'    => is_writable(SGT_ROOT . '/uploads'),
    'Diretório /install gravável'    => is_writable(__DIR__),
];
$allChecksOk = !in_array(false, $checks, true);

$errors = [];
$installedSuccess = false;
$step = (int)($_POST['step'] ?? 1);

$form = [
    'db_host'            => trim((string)($_POST['db_host'] ?? 'localhost')),
    'db_port'            => trim((string)($_POST['db_port'] ?? '3306')),
    'db_name'            => trim((string)($_POST['db_name'] ?? '')),
    'db_user'            => trim((string)($_POST['db_user'] ?? '')),
    'db_pass'            => (string)($_POST['db_pass'] ?? ''),
    'admin_nome'         => trim((string)($_POST['admin_nome'] ?? '')),
    'admin_email'        => trim((string)($_POST['admin_email'] ?? '')),
    'admin_senha'        => (string)($_POST['admin_senha'] ?? ''),
    'admin_senha_conf'   => (string)($_POST['admin_senha_conf'] ?? ''),
    'sistema_nome'       => trim((string)($_POST['sistema_nome'] ?? 'SGT — Gestão Territorial e Administrativa')),
    'municipio_nome'     => trim((string)($_POST['municipio_nome'] ?? 'Vitória')),
    'municipio_uf'       => strtoupper(trim((string)($_POST['municipio_uf'] ?? 'ES'))),
    'mapa_lat'           => trim((string)($_POST['mapa_lat'] ?? '-20.3155')),
    'mapa_lng'           => trim((string)($_POST['mapa_lng'] ?? '-40.3128')),
    'carregar_bairros'   => isset($_POST['carregar_bairros']) ? '1' : ($_SERVER['REQUEST_METHOD'] === 'POST' ? '0' : '1'),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string)($_POST['_csrf'] ?? '');
    if (!hash_equals((string)$_SESSION['install_csrf'], $csrf)) {
        $errors[] = 'Token de segurança inválido. Recarregue a página e tente novamente.';
    } elseif (!$allChecksOk) {
        $errors[] = 'Corrija os requisitos obrigatórios do servidor antes de continuar.';
    } else {
        // Validar campos
        if ($form['db_host'] === '' || $form['db_name'] === '' || $form['db_user'] === '') {
            $errors[] = 'Informe host, nome do banco de dados e usuário MySQL.';
        }
        if ($form['admin_nome'] === '' || mb_strlen($form['admin_nome'], 'UTF-8') < 3) {
            $errors[] = 'Informe o nome completo do administrador inicial.';
        }
        if (!filter_var($form['admin_email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Informe um e-mail válido para o administrador inicial.';
        }
        if (strlen($form['admin_senha']) < 8) {
            $errors[] = 'A senha do administrador deve ter pelo menos 8 caracteres.';
        } elseif ($form['admin_senha'] !== $form['admin_senha_conf']) {
            $errors[] = 'A confirmação da senha não confere.';
        }
        if ($form['sistema_nome'] === '') {
            $errors[] = 'Informe o nome institucional do sistema.';
        }

        if (empty($errors)) {
            try {
                $dsn = sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                    $form['db_host'],
                    $form['db_port'] ?: '3306',
                    $form['db_name']
                );
                $pdo = new PDO($dsn, $form['db_user'], $form['db_pass'], [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);

                // 1. Executar schema database.sql
                $sqlPath = __DIR__ . '/database.sql';
                if (!is_file($sqlPath)) {
                    throw new RuntimeException('Arquivo install/database.sql não encontrado.');
                }
                $sqlRaw = (string)file_get_contents($sqlPath);
                // Remover comentários de linha e dividir instruções de forma segura
                $lines = preg_split('/\R/', $sqlRaw) ?: [];
                $buffer = '';
                foreach ($lines as $line) {
                    $trim = trim($line);
                    if ($trim === '' || str_starts_with($trim, '--') || str_starts_with($trim, '#')) {
                        continue;
                    }
                    $buffer .= $line . "\n";
                    if (str_ends_with($trim, ';')) {
                        $pdo->exec($buffer);
                        $buffer = '';
                    }
                }
                if (trim($buffer) !== '') {
                    $pdo->exec($buffer);
                }

                // 2. Criar usuário administrador inicial
                $senhaHash = password_hash($form['admin_senha'], PASSWORD_DEFAULT);
                $stmtAdmin = $pdo->prepare(
                    'INSERT INTO usuarios (nome, email, senha_hash, cargo, perfil, ativo)
                     VALUES (:nome, :email, :hash, :cargo, :perfil, 1)
                     ON DUPLICATE KEY UPDATE nome = VALUES(nome), senha_hash = VALUES(senha_hash), perfil = :perfil2, ativo = 1'
                );
                $stmtAdmin->execute([
                    ':nome'    => $form['admin_nome'],
                    ':email'   => mb_strtolower($form['admin_email'], 'UTF-8'),
                    ':hash'    => $senhaHash,
                    ':cargo'   => 'Administrador do Sistema',
                    ':perfil'  => 'administrador',
                    ':perfil2' => 'administrador',
                ]);
                $adminId = (int)$pdo->lastInsertId();
                if ($adminId <= 0) {
                    $adminId = (int)$pdo->query("SELECT id FROM usuarios WHERE perfil = 'administrador' ORDER BY id ASC LIMIT 1")->fetchColumn();
                }

                // 3. Salvar parâmetros iniciais do sistema
                $cfgStmt = $pdo->prepare(
                    'INSERT INTO configuracoes (chave, valor, descricao) VALUES (:c, :v, :d)
                     ON DUPLICATE KEY UPDATE valor = VALUES(valor)'
                );
                $params = [
                    'sistema_nome'    => [$form['sistema_nome'], 'Nome institucional do sistema'],
                    'municipio_nome'  => [$form['municipio_nome'] ?: 'Vitória', 'Município padrão'],
                    'municipio_uf'    => [substr($form['municipio_uf'] ?: 'ES', 0, 2), 'UF padrão'],
                    'mapa_lat_padrao' => [is_numeric($form['mapa_lat']) ? $form['mapa_lat'] : '-20.3155', 'Latitude padrão'],
                    'mapa_lng_padrao' => [is_numeric($form['mapa_lng']) ? $form['mapa_lng'] : '-40.3128', 'Longitude padrão'],
                ];
                foreach ($params as $k => [$val, $desc]) {
                    $cfgStmt->execute([':c' => $k, ':v' => $val, ':d' => $desc]);
                }

                // 4. Opcional: carregar malha oficial nominal de bairros de Vitória/ES
                $bairrosInseridos = 0;
                if ($form['carregar_bairros'] === '1' && is_file(__DIR__ . '/vitoria_bairros.php')) {
                    $listaBairros = require __DIR__ . '/vitoria_bairros.php';
                    $stmtBairro = $pdo->prepare(
                        'INSERT IGNORE INTO bairros (nome, regiao_administrativa, latitude, longitude, ativo, criado_por)
                         VALUES (:nome, :regiao, :lat, :lng, 1, :uid)'
                    );
                    foreach ($listaBairros as $b) {
                        $stmtBairro->execute([
                            ':nome'   => $b['nome'],
                            ':regiao' => $b['regiao'],
                            ':lat'    => $b['lat'],
                            ':lng'    => $b['lng'],
                            ':uid'    => $adminId ?: null,
                        ]);
                        $bairrosInseridos += $stmtBairro->rowCount();
                    }
                }

                // 5. Gravar config/config.local.php
                $secret = bin2hex(random_bytes(32));
                $configExport = "<?php\ndeclare(strict_types=1);\n\n// Gerado automaticamente pelo instalador SGT em " . date('Y-m-d H:i:s') . "\nreturn " . var_export([
                    'db_host'    => $form['db_host'],
                    'db_port'    => $form['db_port'] ?: '3306',
                    'db_name'    => $form['db_name'],
                    'db_user'    => $form['db_user'],
                    'db_pass'    => $form['db_pass'],
                    'db_charset' => 'utf8mb4',
                    'app_secret' => $secret,
                ], true) . ";\n";

                if (file_put_contents($configFile, $configExport, LOCK_EX) === false) {
                    throw new RuntimeException('Não foi possível gravar config/config.local.php. Verifique permissões de escrita.');
                }
                @chmod($configFile, 0640);

                // 6. Bloquear instalador com install.lock
                $lockContent = "Instalado em: " . date('c') . "\nIP: " . ($_SERVER['REMOTE_ADDR'] ?? 'cli') . "\n";
                if (file_put_contents($lockFile, $lockContent, LOCK_EX) === false) {
                    throw new RuntimeException('Banco criado, mas não foi possível criar install/install.lock. Crie este arquivo manualmente ou remova a pasta /install.');
                }

                // Registrar evento inicial de auditoria
                $pdo->prepare(
                    'INSERT INTO logs_auditoria (usuario_id, usuario_nome, modulo, acao, detalhes, ip_address)
                     VALUES (:uid, :unome, :mod, :acao, :det, :ip)'
                )->execute([
                    ':uid'   => $adminId ?: null,
                    ':unome' => $form['admin_nome'],
                    ':mod'   => 'instalacao',
                    ':acao'  => 'sistema_instalado',
                    ':det'   => "Instalação concluída. Bairros oficiais carregados: {$bairrosInseridos}.",
                    ':ip'    => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                ]);

                $installedSuccess = true;
            } catch (Throwable $ex) {
                $errors[] = 'Falha na instalação: ' . $ex->getMessage();
            }
        }
    }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Instalador — Sistema de Gestão Territorial e Administrativa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body { background: #F1F5F9; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: #1E293B; }
        .installer-header { background: linear-gradient(135deg, #0F2942 0%, #0D5C54 100%); color: #fff; }
        .card { border-radius: 14px; }
        .form-label { font-weight: 600; font-size: .875rem; color: #334155; }
    </style>
</head>
<body class="py-4 py-md-5">
<div class="container" style="max-width: 860px;">
    <div class="card border-0 shadow-sm overflow-hidden">
        <div class="installer-header p-4 p-md-5">
            <div class="d-flex align-items-center gap-3">
                <div class="bg-white bg-opacity-10 rounded-3 p-3">
                    <i class="bi bi-compass fs-2 text-white"></i>
                </div>
                <div>
                    <span class="badge bg-white bg-opacity-25 text-white mb-1">Assistente de Instalação Plesk / MySQL</span>
                    <h1 class="h4 fw-bold mb-1">Sistema de Gestão Territorial e Administrativa</h1>
                    <p class="mb-0 opacity-75 small">Configure a conexão com o banco de dados, crie o administrador inicial e bloqueie o instalador.</p>
                </div>
            </div>
        </div>

        <div class="card-body p-4 p-md-5">
            <?php if ($installedSuccess): ?>
                <div class="text-center py-4">
                    <div class="display-4 text-success mb-3"><i class="bi bi-check-circle-fill"></i></div>
                    <h2 class="h4 fw-bold mb-2">Instalação Concluída com Sucesso!</h2>
                    <p class="text-muted mb-4">
                        As tabelas foram criadas, o administrador inicial foi cadastrado, o arquivo
                        <code>config/config.local.php</code> foi gravado e o instalador foi bloqueado automaticamente via
                        <code>install/install.lock</code>.
                    </p>
                    <div class="alert alert-warning text-start small mb-4">
                        <strong><i class="bi bi-shield-exclamation me-1"></i>Recomendação de segurança para Plesk:</strong>
                        Para proteção máxima em produção, exclua o diretório <code>/install</code> após testar seu primeiro acesso.
                    </div>
                    <a href="../login.php" class="btn btn-primary btn-lg px-5">
                        <i class="bi bi-box-arrow-in-right me-2"></i>Acessar Painel Administrativo
                    </a>
                </div>
            <?php else: ?>
                <!-- Requisitos -->
                <div class="mb-4">
                    <h2 class="h6 fw-bold text-uppercase text-muted mb-3">1. Verificação do Ambiente</h2>
                    <div class="row g-2">
                        <?php foreach ($checks as $label => $ok): ?>
                            <div class="col-md-6">
                                <div class="d-flex align-items-center justify-content-between border rounded-3 px-3 py-2 bg-light">
                                    <span class="small"><?= h($label) ?></span>
                                    <?php if ($ok): ?>
                                        <span class="badge bg-success-subtle text-success"><i class="bi bi-check-lg me-1"></i>OK</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger-subtle text-danger"><i class="bi bi-x-lg me-1"></i>Pendente</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="small text-muted mt-2">Versão atual detectada: <strong>PHP <?= h(PHP_VERSION) ?></strong></div>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?>
                                <li><?= h($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="post" autocomplete="off">
                    <input type="hidden" name="_csrf" value="<?= h((string)$_SESSION['install_csrf']) ?>">

                    <hr class="my-4">
                    <h2 class="h6 fw-bold text-uppercase text-muted mb-3">2. Conexão com o Banco de Dados MySQL / MariaDB (Plesk)</h2>
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Host do Banco *</label>
                            <input type="text" name="db_host" class="form-control" required value="<?= h($form['db_host']) ?>" placeholder="localhost">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Porta *</label>
                            <input type="text" name="db_port" class="form-control" required value="<?= h($form['db_port']) ?>" placeholder="3306">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Nome do Banco *</label>
                            <input type="text" name="db_name" class="form-control" required value="<?= h($form['db_name']) ?>" placeholder="ex: sgt_vitoria">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Usuário do Banco *</label>
                            <input type="text" name="db_user" class="form-control" required value="<?= h($form['db_user']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Senha do Banco</label>
                            <input type="password" name="db_pass" class="form-control" value="<?= h($form['db_pass']) ?>">
                        </div>
                    </div>

                    <hr class="my-4">
                    <h2 class="h6 fw-bold text-uppercase text-muted mb-3">3. Administrador Inicial</h2>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nome Completo *</label>
                            <input type="text" name="admin_nome" class="form-control" required value="<?= h($form['admin_nome']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">E-mail de Acesso *</label>
                            <input type="email" name="admin_email" class="form-control" required value="<?= h($form['admin_email']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Senha (mín. 8 caracteres) *</label>
                            <input type="password" name="admin_senha" class="form-control" required minlength="8">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Confirmar Senha *</label>
                            <input type="password" name="admin_senha_conf" class="form-control" required minlength="8">
                        </div>
                    </div>

                    <hr class="my-4">
                    <h2 class="h6 fw-bold text-uppercase text-muted mb-3">4. Parâmetros Territoriais Iniciais</h2>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nome Institucional do Sistema *</label>
                            <input type="text" name="sistema_nome" class="form-control" required value="<?= h($form['sistema_nome']) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Município Padrão</label>
                            <input type="text" name="municipio_nome" class="form-control" value="<?= h($form['municipio_nome']) ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">UF</label>
                            <input type="text" name="municipio_uf" class="form-control" maxlength="2" value="<?= h($form['municipio_uf']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Latitude Central do Mapa</label>
                            <input type="text" name="mapa_lat" class="form-control" value="<?= h($form['mapa_lat']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Longitude Central do Mapa</label>
                            <input type="text" name="mapa_lng" class="form-control" value="<?= h($form['mapa_lng']) ?>">
                        </div>
                        <div class="col-12">
                            <div class="form-check bg-light border rounded-3 p-3 ps-5">
                                <input class="form-check-input" type="checkbox" name="carregar_bairros" id="carregarBairros" value="1" <?= $form['carregar_bairros'] === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label" for="carregarBairros">
                                    <strong>Carregar lista oficial de bairros e regiões administrativas de Vitória/ES</strong><br>
                                    <span class="small text-muted">Insere apenas a malha nominal oficial do município (PMV/IBGE) para agilizar o uso. Nenhum registro operacional fictício (visitas, demandas ou contatos) será criado.</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="d-grid mt-4">
                        <button type="submit" class="btn btn-primary btn-lg" <?= !$allChecksOk ? 'disabled' : '' ?>>
                            <i class="bi bi-rocket-takeoff me-2"></i>Executar Instalação e Bloquear Instalador
                        </button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
</body>
</html>
