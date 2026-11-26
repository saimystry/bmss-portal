<?php
declare(strict_types=1);

ini_set('display_errors', '0');
require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

header('X-Request-ID: ' . Http::requestId());

try {
    $path = (string)($_GET['path'] ?? '');
    if ($path === 'auth/csrf' && Http::method() === 'GET') {
        Http::json(['csrf_token' => Auth::csrfToken()]);
    }
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'api-controller.php';
    DatabaseBackups::acquireRequestLock(Http::method() === 'POST' && in_array(trim($path, '/'), ['backups/restore','operations/imports/commit'], true));
    $controller = new ApiController(Database::connection());
    $controller->dispatch(Http::method(), $path);
} catch (HttpError $error) {
    Http::json(['error' => $error->getMessage()], $error->status);
} catch (Throwable $error) {
    try {
        Database::connection()->prepare('INSERT INTO application_errors(request_id,route,error_type,created_at)VALUES(?,?,?,UTC_TIMESTAMP())')->execute([Http::requestId(),substr((string)($_GET['path']??''),0,250),substr(get_class($error),0,150)]);
    } catch (Throwable) { /* Database failures and pre-migration errors still go to PHP's log. */ }
    error_log(sprintf('[BMJS API] %s %s: %s', Http::method(), (string)($_GET['path'] ?? ''), $error->__toString()));
    Http::json(['error' => 'The request could not be completed. Check server configuration and try again.'], 500);
}
