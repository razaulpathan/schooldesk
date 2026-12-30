<?php
declare(strict_types=1);

require_once __DIR__ . '/app.php';

/**
 * Returns a shared PDO MySQL connection configured with prepared statements and strict error mode.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfgFile = __DIR__ . '/db_config.php';
    if (file_exists($cfgFile)) {
        $cfg = require $cfgFile;
    } else {
        $cfg = [
            'host'     => getenv('SD_DB_HOST') ?: '127.0.0.1',
            'port'     => getenv('SD_DB_PORT') ?: '3306',
            'database' => getenv('SD_DB_NAME') ?: 'schooldesk',
            'username' => getenv('SD_DB_USER') ?: 'schooldesk',
            'password' => getenv('SD_DB_PASS') ?: '',
            'charset'  => 'utf8mb4',
        ];
    }

    $host = $cfg['host'] ?? '127.0.0.1';
    $port = $cfg['port'] ?? '3306';
    $dbName = $cfg['database'] ?? 'schooldesk';
    $charset = $cfg['charset'] ?? 'utf8mb4';

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $host, $port, $dbName, $charset);
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    $pdo = new PDO($dsn, (string)($cfg['username'] ?? ''), (string)($cfg['password'] ?? ''), $options);
    return $pdo;
}

/**
 * Tests a raw MySQL connection using provided credentials (used by install.php).
 */
function db_test_connection(string $host, string $port, string $database, string $username, string $password): PDO
{
    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $database);
    return new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
}
