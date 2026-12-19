<?php
declare(strict_types=1);

/**
 * Bootstrap central da aplicação SGT.
 * Inicializa timezone, headers de segurança, sessão protegida e carregamento de módulos core.
 */

if (!defined('SGT_ROOT')) {
    define('SGT_ROOT', dirname(__DIR__));
}

date_default_timezone_set('America/Sao_Paulo');

// Em produção não exibir erros brutos na tela; manter log seguro
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

require_once SGT_ROOT . '/config/database.php';
require_once SGT_ROOT . '/includes/functions.php';

// Cabeçalhos de segurança HTTP (reforço independente do servidor web)
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(self), microphone=(), camera=()');
}

// Iniciar sessão com parâmetros endurecidos
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    $isHttps = is_https_request();
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    if ($isHttps) {
        ini_set('session.cookie_secure', '1');
    }

    session_name('SGT_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => app_base_path() . '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once SGT_ROOT . '/includes/auth.php';
require_once SGT_ROOT . '/includes/permissions.php';
require_once SGT_ROOT . '/includes/migrations.php';

if (sgt_is_installed() && PHP_SAPI !== 'cli') {
    ensure_v2_schema();
}
