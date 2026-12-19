<?php
declare(strict_types=1);

/**
 * Configuração de conexão com o banco de dados (PDO MySQL / MariaDB).
 * As credenciais reais são armazenadas em config/config.local.php (gerado pelo instalador)
 * ou carregadas via variáveis de ambiente, nunca expostas no repositório público.
 */

if (!defined('SGT_ROOT')) {
    define('SGT_ROOT', dirname(__DIR__));
}

/**
 * Retorna as credenciais configuradas ou null se o sistema ainda não foi instalado.
 *
 * @return array<string, mixed>|null
 */
function sgt_db_config(): ?array
{
    $localFile = __DIR__ . '/config.local.php';
    if (is_file($localFile)) {
        $cfg = require $localFile;
        if (is_array($cfg) && !empty($cfg['db_name'])) {
            return $cfg;
        }
    }

    // Suporte opcional a variáveis de ambiente (útil para CI/Plesk avançado)
    $envDb = getenv('SGT_DB_NAME');
    if ($envDb !== false && $envDb !== '') {
        return [
            'db_host'    => getenv('SGT_DB_HOST') ?: 'localhost',
            'db_port'    => getenv('SGT_DB_PORT') ?: '3306',
            'db_name'    => $envDb,
            'db_user'    => getenv('SGT_DB_USER') ?: '',
            'db_pass'    => getenv('SGT_DB_PASS') ?: '',
            'db_charset' => 'utf8mb4',
            'app_secret' => getenv('SGT_APP_SECRET') ?: hash('sha256', __DIR__),
        ];
    }

    return null;
}

/**
 * Indica se o sistema já possui arquivo de configuração válido.
 */
function sgt_is_installed(): bool
{
    return sgt_db_config() !== null;
}

/**
 * Retorna a instância singleton PDO configurada com prepared statements nativos.
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = sgt_db_config();
    if ($cfg === null) {
        throw new RuntimeException('Sistema ainda não configurado. Execute o instalador em /install/.');
    }

    $driver = $cfg['db_driver'] ?? 'mysql';

    if ($driver === 'sqlite' && !empty($cfg['db_sqlite_path'])) {
        // Suporte auxiliar apenas para validação automatizada local quando explicitamente configurado
        $dsn = 'sqlite:' . $cfg['db_sqlite_path'];
        $pdo = new PDO($dsn, null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON;');
        return $pdo;
    }

    $host    = (string)($cfg['db_host'] ?? 'localhost');
    $port    = (string)($cfg['db_port'] ?? '3306');
    $name    = (string)($cfg['db_name'] ?? '');
    $user    = (string)($cfg['db_user'] ?? '');
    $pass    = (string)($cfg['db_pass'] ?? '');
    $charset = (string)($cfg['db_charset'] ?? 'utf8mb4');

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $host, $port, $name, $charset);

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
        $options[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET NAMES {$charset} COLLATE utf8mb4_unicode_ci";
    }

    $pdo = new PDO($dsn, $user, $pass, $options);
    return $pdo;
}
