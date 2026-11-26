<?php
declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

try {
    $db = Database::connection();
    $db->exec(
        'CREATE TABLE IF NOT EXISTS schema_migrations (
            version VARCHAR(120) NOT NULL,
            checksum CHAR(64) NOT NULL,
            applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (version)
        ) ENGINE=InnoDB'
    );
    $directory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations';
    $files = glob($directory . DIRECTORY_SEPARATOR . '*.sql') ?: [];
    sort($files, SORT_STRING);
    $lookup = $db->prepare('SELECT checksum FROM schema_migrations WHERE version = ?');
    $record = $db->prepare('INSERT INTO schema_migrations (version, checksum) VALUES (?, ?)');
    foreach ($files as $file) {
        $version = basename($file, '.sql');
        if (!preg_match('/^[0-9]{3,}-[a-z0-9-]+$/', $version)) {
            throw new RuntimeException('Invalid migration filename: ' . basename($file));
        }
        $sql = file_get_contents($file);
        if ($sql === false) throw new RuntimeException('Unable to read migration: ' . basename($file));
        $checksum = hash('sha256', $sql);
        $lookup->execute([$version]);
        $appliedChecksum = $lookup->fetchColumn();
        if ($appliedChecksum !== false) {
            if (!hash_equals((string)$appliedChecksum, $checksum)) {
                throw new RuntimeException('Applied migration was modified: ' . $version);
            }
            fwrite(STDOUT, "Already applied: $version\n");
            continue;
        }

        if ($version === '001-subject-grade-only' && migration001IsComplete($db)) {
            $record->execute([$version, $checksum]);
            fwrite(STDOUT, "Recorded previously applied migration: $version\n");
            continue;
        }

        foreach (preg_split('/;\s*(?:\r?\n|$)/', trim($sql)) ?: [] as $statement) {
            $statement = trim($statement);
            if ($statement === '' || preg_match('/^USE\s+[a-zA-Z0-9_]+$/i', $statement)) continue;
            if (preg_match('/^ALTER\s+TABLE\s+([a-zA-Z0-9_]+)\s+ADD\s+COLUMN\s+([a-zA-Z0-9_]+)/i', $statement, $match)) {
                if (columnExists($db, $match[1], $match[2])) continue;
            } elseif (preg_match('/^CREATE\s+TABLE\s+([a-zA-Z0-9_]+)/i', $statement, $match)) {
                if (tableExists($db, $match[1])) continue;
            }
            $db->exec($statement);
        }
        if ($version === '001-subject-grade-only' && !migration001IsComplete($db)) {
            throw new RuntimeException('Migration did not produce the expected grade-only schema: ' . $version);
        }
        $record->execute([$version, $checksum]);
        fwrite(STDOUT, "Applied: $version\n");
    }
} catch (Throwable $error) {
    fwrite(STDERR, "Database migrations failed: " . $error->getMessage() . PHP_EOL);
    error_log($error->__toString());
    exit(1);
}

function tableExists(PDO $db, string $table): bool
{
    $query = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $query->execute([$table]);
    return (int)$query->fetchColumn() > 0;
}

function columnExists(PDO $db, string $table, string $column): bool
{
    $query = $db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $query->execute([$table, $column]);
    return (int)$query->fetchColumn() > 0;
}

function migration001IsComplete(PDO $db): bool
{
    return tableExists($db, 'subject_grade_options')
        && columnExists($db, 'subjects', 'grading_mode')
        && columnExists($db, 'exam_attendance_cases', 'awarded_grade');
}
