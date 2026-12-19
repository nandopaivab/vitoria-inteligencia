<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !verify_csrf()) {
    flash_set('danger', 'Falha na verificação CSRF ao encerrar sessão.');
    redirect('admin/dashboard.php');
}

logout_user(true);
flash_set('info', 'Você saiu do sistema com segurança.');
redirect('login.php');
