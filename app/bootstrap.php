<?php
declare(strict_types=1);

const BMJS_ROOT = __DIR__ . DIRECTORY_SEPARATOR . '..';

function bmjs_load_environment(): void
{
    $file = BMJS_ROOT . DIRECTORY_SEPARATOR . '.env';
    if (!is_file($file) || !is_readable($file)) {
        return;
    }

    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        if ($name === '' || getenv($name) !== false) {
            continue;
        }
        if (strlen($value) >= 2 && (($value[0] === '"' && str_ends_with($value, '"')) || ($value[0] === "'" && str_ends_with($value, "'")))) {
            $value = substr($value, 1, -1);
        }
        putenv($name . '=' . $value);
        $_ENV[$name] = $value;
    }
}

bmjs_load_environment();

date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'Asia/Karachi');

// This deployment connects clients directly to Apache. Forwarding headers are
// untrusted client input, not evidence of TLS or a client's source address.
$isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$isProduction = getenv('APP_ENV') === 'production';
if ($isProduction && PHP_SAPI !== 'cli' && !$isHttps) {
    http_response_code(403);
    exit('HTTPS is required for this portal.');
}
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
if ($isProduction) ini_set('display_errors', '0');
session_name(getenv('SESSION_NAME') ?: 'bmjs_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps || $isProduction,
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'database.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'http.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'database-backups.php';
