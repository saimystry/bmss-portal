<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/bootstrap.php';
try {
    if (in_array('--directory', $argv, true)) { echo DatabaseBackups::directory(); exit; }
    $rehearse = array_search('--rehearse', $argv, true);
    if ($rehearse !== false) {
        $id = $argv[$rehearse + 1] ?? '';
        if ($id === '' || str_starts_with($id, '--')) throw new RuntimeException('Usage: php bin/backup.php --rehearse <backup-id>');
        echo json_encode((new DatabaseBackups(Database::connection()))->rehearse($id), JSON_THROW_ON_ERROR) . PHP_EOL;
        exit;
    }
    if (in_array('--checkpoint', $argv, true)) { $snapshot=(new DatabaseBackups(Database::connection()))->checkpoint();echo 'Checkpoint saved: '.$snapshot['id'].PHP_EOL;exit; }
    if (!in_array('--daily', $argv, true)) throw new RuntimeException('Usage: php bin/backup.php --daily');
    // Exit nonzero on failure so the scheduler can retry and report the error.
    set_time_limit(0);
    $snapshot = (new DatabaseBackups(Database::connection()))->daily();
    fwrite(STDOUT, sprintf("Backup ready: %s (%s), %d rows across %d tables\n", $snapshot['id'], $snapshot['created_at'], $snapshot['rows'], $snapshot['table_count']));
} catch (Throwable $error) {
    try { DatabaseBackups::recordJobFailure(); } catch(Throwable) {}
    fwrite(STDERR, 'Daily backup failed: ' . $error->getMessage() . PHP_EOL);
    error_log('[BMJS backup] ' . $error->__toString());
    exit(1);
} finally { DatabaseBackups::releaseRequestLock(); }
