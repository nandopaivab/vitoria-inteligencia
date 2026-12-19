<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (!sgt_is_installed()) {
    redirect('install/index.php');
}

if (current_user() !== null) {
    redirect('admin/dashboard.php');
}

$erro = '';
$emailPreenchido = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailPreenchido = trim((string)($_POST['email'] ?? ''));
    $senha = (string)($_POST['senha'] ?? '');

    if (!verify_csrf()) {
        $erro = 'Sessão do formulário expirada. Recarregue a página e tente novamente.';
    } else {
        $res = attempt_login($emailPreenchido, $senha);
        if ($res['ok']) {
            $next = (string)($_SESSION['redirect_after_login'] ?? '');
            unset($_SESSION['redirect_after_login']);
            // Permite apenas redirecionamento interno seguro
            if ($next !== '' && str_starts_with($next, '/') && !str_starts_with($next, '//') && !str_contains($next, 'logout.php')) {
                header('Location: ' . $next);
                exit;
            }
            redirect('admin/dashboard.php');
        } else {
            $erro = (string)($res['erro'] ?? 'Não foi possível autenticar.');
        }
    }
}

$sistemaNome = get_config('sistema_nome', 'SGT — Gestão Territorial e Administrativa');
$sistemaSub  = get_config('sistema_subtitulo', 'Plataforma Privada de Acompanhamento Territorial');
$municipio   = get_config('municipio_nome', 'Vitória') . '/' . get_config('municipio_uf', 'ES');
$flashes     = flash_consume();
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Acesso Administrativo — <?= e($sistemaNome) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(url('assets/img/favicon.svg')) ?>">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="login-body">
<div class="login-wrapper">
    <div class="login-shell shadow-lg">
        <div class="login-brand-pane d-none d-lg-flex flex-column justify-content-between">
            <div>
                <div class="d-flex align-items-center gap-3 mb-4">
                    <img src="<?= e(url('assets/img/logo.svg')) ?>" alt="Emblema institucional" width="46" height="46">
                    <div>
                        <div class="fw-bold fs-5 text-white lh-sm">SGT Territorial</div>
                        <div class="small text-white-50"><?= e($municipio) ?></div>
                    </div>
                </div>
                <h1 class="h3 fw-bold text-white mb-3"><?= e($sistemaNome) ?></h1>
                <p class="text-white-50 mb-4"><?= e($sistemaSub) ?></p>
                <div class="d-flex flex-column gap-3 mt-4">
                    <div class="login-feature">
                        <i class="bi bi-map"></i>
                        <span>Mapeamento territorial georreferenciado com Leaflet e GeoJSON</span>
                    </div>
                    <div class="login-feature">
                        <i class="bi bi-clipboard-check"></i>
                        <span>Controle de visitas, atividades de campo e demandas comunitárias</span>
                    </div>
                    <div class="login-feature">
                        <i class="bi bi-shield-check"></i>
                        <span>Acesso restrito com controle por perfil, auditoria e conformidade LGPD</span>
                    </div>
                </div>
            </div>
            <div class="small text-white-50 border-top border-white border-opacity-10 pt-3">
                Ambiente administrativo privado · Uso exclusivo de equipe autorizada
            </div>
        </div>

        <div class="login-form-pane">
            <div class="d-lg-none text-center mb-4">
                <img src="<?= e(url('assets/img/logo.svg')) ?>" alt="Logo" width="44" height="44" class="mb-2">
                <h1 class="h5 fw-bold text-navy mb-0"><?= e($sistemaNome) ?></h1>
                <div class="small text-muted"><?= e($municipio) ?></div>
            </div>

            <div class="mb-4">
                <h2 class="h4 fw-bold text-navy mb-1">Acesso Restrito</h2>
                <p class="text-muted small mb-0">Informe suas credenciais administrativas para entrar na plataforma.</p>
            </div>

            <?php foreach ($flashes as $fl): ?>
                <div class="alert alert-<?= e($fl['type']) ?> py-2 small"><?= e($fl['message']) ?></div>
            <?php endforeach; ?>

            <?php if ($erro !== ''): ?>
                <div class="alert alert-danger py-2 small d-flex align-items-center gap-2">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    <span><?= e($erro) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" novalidate>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="email" class="form-label fw-semibold small">E-mail institucional</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light"><i class="bi bi-envelope text-muted"></i></span>
                        <input type="email" class="form-control" id="email" name="email" required autofocus
                               value="<?= e($emailPreenchido) ?>" placeholder="nome@instituicao.gov.br">
                    </div>
                </div>

                <div class="mb-4">
                    <label for="senha" class="form-label fw-semibold small">Senha</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light"><i class="bi bi-lock text-muted"></i></span>
                        <input type="password" class="form-control" id="senha" name="senha" required placeholder="••••••••">
                        <button class="btn btn-outline-secondary" type="button" id="toggleSenha" aria-label="Mostrar ou ocultar senha">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="d-grid">
                    <button type="submit" class="btn btn-primary btn-lg fw-semibold">
                        <i class="bi bi-box-arrow-in-right me-2"></i>Entrar no Sistema
                    </button>
                </div>
            </form>

            <div class="mt-4 pt-3 border-top text-center small text-muted">
                <i class="bi bi-lock-fill me-1 text-teal"></i>Conexão protegida por sessão segura e registro de auditoria.
            </div>
        </div>
    </div>
</div>

<script>
document.getElementById('toggleSenha')?.addEventListener('click', function () {
    const input = document.getElementById('senha');
    const icon = this.querySelector('i');
    if (!input) return;
    if (input.type === 'password') {
        input.type = 'text';
        icon.className = 'bi bi-eye-slash';
    } else {
        input.type = 'password';
        icon.className = 'bi bi-eye';
    }
});
</script>
</body>
</html>
