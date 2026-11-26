<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$username = trim($argv[1] ?? '');
$displayName = trim($argv[2] ?? '');
$password = $argv[3] ?? '';
if ($username === '' || $displayName === '' || $password === '') {
    fwrite(STDERR, "Usage: php bin/create-super-admin.php <username> <display-name> <password>\n");
    exit(2);
}
if (!preg_match('/^[A-Za-z0-9._-]{3,80}$/', $username) || mb_strlen($displayName) > 150 || mb_strlen($password) < 4 || strlen($password) > 4096) {
    fwrite(STDERR, "Username must be 3-80 valid characters, display name at most 150 characters, and password at least 4 characters.\n");
    exit(2);
}

try {
    $db = Database::connection();
    $check = $db->prepare('SELECT id FROM users WHERE username = ?');
    $check->execute([$username]);
    if ($check->fetch()) {
        fwrite(STDERR, "That username already exists.\n");
        exit(1);
    }
    $insert = $db->prepare("INSERT INTO users (username, password_hash, role, display_name, is_active) VALUES (?, ?, 'super_admin', ?, 1)");
    $insert->execute([$username, password_hash($password, PASSWORD_DEFAULT), $displayName]);
    $userId = (int)$db->lastInsertId();
    $event = $db->prepare("INSERT INTO audit_events (actor_id, actor_role, action, entity_type, entity_id, details) VALUES (?, 'super_admin', 'initial_super_admin_created', 'user', ?, ?)");
    $event->execute([$userId, (string)$userId, json_encode(['username' => $username], JSON_THROW_ON_ERROR)]);
    fwrite(STDOUT, "Super Admin account created.\n");
} catch (Throwable $error) {
    fwrite(STDERR, "Super Admin account could not be created. Check the database configuration and schema.\n");
    error_log($error->__toString());
    exit(1);
}
