<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/api-controller.php';

try {
    DatabaseBackups::acquireRequestLock(false);
    $controller = new ApiController(Database::connection());
    $result = $controller->runAccountsAutomation();
    echo json_encode($result, JSON_THROW_ON_ERROR) . PHP_EOL;
    if (in_array('failed', array_column($result,'outcome'), true)) exit(1);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
