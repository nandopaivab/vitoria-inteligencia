<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (!sgt_is_installed()) {
    redirect('install/index.php');
}

if (current_user() !== null) {
    redirect('admin/dashboard.php');
}

redirect('login.php');
