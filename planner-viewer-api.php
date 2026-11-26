<?php
declare(strict_types=1);
require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/api-controller.php';
try {
    DatabaseBackups::acquireRequestLock(false);
    (new ApiController(Database::connection()))->plannerViewer((string)($_GET['action'] ?? ''), Http::method());
} catch (HttpError $error) {
    Http::json(['ok' => false, 'error' => $error->getMessage()], $error->status);
} catch (Throwable $error) {
    error_log($error->__toString());
    Http::json(['ok' => false, 'error' => 'The viewer is unavailable. Contact IT Support.'], 500);
}
