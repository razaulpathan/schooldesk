<?php
declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', dirname(__DIR__));
}

define('APP_NAME', 'SchoolDesk');
define('APP_VERSION', '1.0.0');
define('UPLOAD_ROOT', APP_ROOT . '/uploads');
define('MAX_UPLOAD_BYTES', 5 * 1024 * 1024); // 5 MB

define('IMAGE_MIME_TYPES', [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
]);

define('DOC_MIME_TYPES', [
    'application/pdf' => 'pdf',
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
    'image/webp'      => 'webp',
    'text/plain'      => 'txt',
    'application/msword' => 'doc',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
]);

/**
 * Auto-detect base URL path whether deployed at document root or in a subfolder.
 */
function app_base_url(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }
    if (PHP_SAPI === 'cli') {
        $base = '';
        return $base;
    }
    $appRoot = str_replace('\\', '/', realpath(APP_ROOT) ?: APP_ROOT);
    $scriptFile = str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

    if ($scriptFile !== '' && str_starts_with($scriptFile, $appRoot)) {
        $relScript = substr($scriptFile, strlen($appRoot)); // e.g. /admin/students.php
        if ($relScript !== '' && str_ends_with($scriptName, $relScript)) {
            $detected = substr($scriptName, 0, strlen($scriptName) - strlen($relScript));
            $base = rtrim($detected, '/');
            return $base;
        }
    }
    $base = '';
    return $base;
}

function app_url(string $path = '/'): string
{
    $base = app_base_url();
    if ($path === '' || $path === '/') {
        return $base === '' ? '/' : $base . '/';
    }
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        return $path;
    }
    if ($path[0] !== '/') {
        $path = '/' . $path;
    }
    return $base . $path;
}

function is_installed(): bool
{
    return file_exists(APP_ROOT . '/config/installed.lock')
        && file_exists(APP_ROOT . '/config/db_config.php');
}
