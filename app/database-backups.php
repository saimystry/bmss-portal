<?php
declare(strict_types=1);

final class DatabaseBackups
{
    private static $requestLock = null;
    private static bool $exclusive = false;
    private PDO $db;
    private const ZONE = 'Asia/Karachi';

    public function __construct(PDO $db) { $this->db = $db; }

    public static function directory(): string
    {
        $root = (string)realpath(dirname(__DIR__));
        $base = getenv('BACKUP_DIR') ?: dirname($root, 2) . '/bmjs-backups';
        if (!is_dir($base) && !mkdir($base, 0700, true) && !is_dir($base)) throw new RuntimeException('Backup storage could not be created.');
        $base = (string)realpath($base);
        foreach ([$root, (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? $root)] as $web) {
            if ($web !== '' && (strcasecmp($base, $web) === 0 || str_starts_with(strtolower(str_replace('\\', '/', $base)) . '/', strtolower(str_replace('\\', '/', $web)) . '/'))) {
                throw new RuntimeException('BACKUP_DIR must be outside the website document root.');
            }
        }
        $scope = substr(hash('sha256', implode(':', [getenv('DB_HOST'), getenv('DB_PORT') ?: '3306', getenv('DB_NAME')])), 0, 20);
        $directory = $base . '/' . $scope;
        if (!is_dir($directory) && !mkdir($directory, 0700) && !is_dir($directory)) throw new RuntimeException('Backup storage is not writable.');
        return $directory;
    }

    // All portal requests hold a shared lock; a restore takes the exclusive lock.
    // Nonblocking acquisition lets teachers see a retryable maintenance response.
    public static function acquireRequestLock(bool $exclusive = false): void
    {
        if (is_resource(self::$requestLock)) return;
        $handle = fopen(self::directory() . '/portal.lock', 'c+b');
        if ($handle === false) throw new RuntimeException('The portal maintenance lock is unavailable.');
        if (!flock($handle, ($exclusive ? LOCK_EX : LOCK_SH) | LOCK_NB)) {
            fclose($handle);
            header('Retry-After: 5');
            throw new HttpError(503, 'A backup restore or another request is in progress. Wait a few seconds and try again.');
        }
        self::$requestLock = $handle;
        self::$exclusive = $exclusive;
    }

    public static function releaseRequestLock(): void
    {
        if (is_resource(self::$requestLock)) { flock(self::$requestLock, LOCK_UN); fclose(self::$requestLock); }
        self::$requestLock = null;
        self::$exclusive = false;
    }

    public static function sessionEpoch(): string
    {
        $file = self::directory() . '/session-epoch';
        return is_file($file) ? trim((string)file_get_contents($file)) : '';
    }

    private function operation(callable $callback): mixed
    {
        $handle = fopen(self::directory() . '/backup.lock', 'c+b');
        if ($handle === false) throw new RuntimeException('The backup operation lock is unavailable.');
        if (!flock($handle, LOCK_EX | LOCK_NB)) { fclose($handle); throw new HttpError(409, 'Another backup operation is already running.'); }
        try { return $callback(); } finally { flock($handle, LOCK_UN); fclose($handle); }
    }

    private function schema(): array
    {
        $tables = $this->db->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME")->fetchAll();
        $result = [];
        foreach ($tables as $table) {
            if (strtolower((string)$table['ENGINE']) !== 'innodb') throw new HttpError(409, 'Backups require transactional InnoDB tables.');
            $name = (string)$table['TABLE_NAME'];
            $sql = $this->db->query('SHOW CREATE TABLE ' . self::identifier($name))->fetch(PDO::FETCH_NUM)[1];
            // Data-only restoration preserves live AUTO_INCREMENT high-water marks.
            $sql = preg_replace('/ AUTO_INCREMENT=\d+/', '', $sql);
            $columns = $this->db->query('SHOW COLUMNS FROM ' . self::identifier($name))->fetchAll();
            if (array_filter($columns, static fn(array $c): bool => preg_match('/(?:VIRTUAL|STORED) GENERATED/', strtoupper($c['Extra'])) === 1)) throw new HttpError(409, 'Generated columns require a compatible backup format.');
            $result[$name] = ['columns' => array_column($columns, 'Field'), 'create_sql' => $sql];
        }
        if (!$result) throw new HttpError(409, 'There are no database tables to back up.');
        return $result;
    }

    private static function identifier(string $name): string { return '`' . str_replace('`', '``', $name) . '`'; }
    private static function encode(array $value): string { return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n"; }
    private static function atomicFile(string $name, string $contents): void
    {
        $temporary = tempnam(self::directory(), 'write-');
        if ($temporary === false) throw new RuntimeException('Backup storage is not writable.');
        try {
            if (file_put_contents($temporary, $contents) !== strlen($contents) || !rename($temporary, self::directory() . '/' . $name)) throw new RuntimeException('Backup metadata could not be saved.');
        } finally { if (is_file($temporary)) unlink($temporary); }
    }

    private function capture(string $id, string $trigger, ?DateTimeImmutable $clock = null): array
    {
        $clock ??= new DateTimeImmutable('now', new DateTimeZone(self::ZONE));
        $schema = $this->schema();
        $header = ['format' => 'bmjs-database-v1', 'id' => $id, 'created_at' => $clock->setTimezone(new DateTimeZone(self::ZONE))->format(DateTimeInterface::ATOM),
            'timezone' => self::ZONE, 'trigger' => $trigger, 'database' => $this->db->query('SELECT DATABASE()')->fetchColumn(),
            'schema_hash' => hash('sha256', self::encode($schema)), 'tables' => $schema];
        $temporary = tempnam(self::directory(), 'capture-');
        if ($temporary === false) throw new RuntimeException('Backup storage is not writable.');
        $stream = gzopen($temporary, 'wb6');
        if ($stream === false) { unlink($temporary); throw new RuntimeException('Backup compression is unavailable.'); }
        $hash = hash_init('sha256'); $counts = [];
        $write = static function (array $value) use ($stream, $hash): void {
            $line = self::encode($value); hash_update($hash, $line);
            if (gzwrite($stream, $line) !== strlen($line)) throw new RuntimeException('Backup storage is full or unavailable.');
        };
        try {
            $this->db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $this->db->beginTransaction();
            $write($header);
            foreach ($schema as $table => $definition) {
                $counts[$table] = 0;
                $this->db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
                $query = null;
                try {
                    $query = $this->db->query('SELECT * FROM ' . self::identifier($table));
                    while ($row = $query->fetch(PDO::FETCH_NUM)) {
                        $write(['table' => $table, 'values' => array_map(static fn($value): ?string => $value === null ? null : base64_encode((string)$value), $row)]);
                        $counts[$table]++;
                    }
                } finally {
                    if ($query instanceof PDOStatement) $query->closeCursor();
                    $this->db->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
                }
            }
            $this->db->commit();
            $footer = self::encode(['end' => true, 'sha256' => hash_final($hash), 'counts' => $counts]);
            if (gzwrite($stream, $footer) !== strlen($footer)) throw new RuntimeException('The backup could not be completed.');
            if (!gzclose($stream)) throw new RuntimeException('The backup could not be closed.');
            $stream = null;
            // Read and verify every byte before replacing any retained snapshot.
            $this->readSnapshot($temporary);
            if (!rename($temporary, self::directory() . '/' . $id . '.snapshot.gz')) throw new RuntimeException('The backup could not be published.');
            return $header + ['rows' => array_sum($counts), 'table_count' => count($counts)];
        } finally {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if (is_resource($stream)) gzclose($stream);
            if (is_file($temporary)) unlink($temporary);
        }
    }

    private function readSnapshot(string $file, ?callable $consume = null): array
    {
        $stream = @gzopen($file, 'rb');
        if ($stream === false) throw new HttpError(409, 'The selected backup cannot be read.');
        $hash = hash_init('sha256'); $header = null; $end = false; $counts = [];
        try {
            while (($line = gzgets($stream)) !== false) {
                if ($end) throw new HttpError(409, 'The backup has unexpected trailing data.');
                try { $entry = json_decode($line, true, 64, JSON_THROW_ON_ERROR); }
                catch (JsonException) { throw new HttpError(409, 'The backup is damaged or incomplete.'); }
                if (!is_array($entry)) throw new HttpError(409, 'The backup is invalid.');
                if ($header === null) {
                    if (($entry['format'] ?? '') !== 'bmjs-database-v1' || !is_array($entry['tables'] ?? null) || !$entry['tables']) throw new HttpError(409, 'The backup format is not supported.');
                    $header = $entry;
                    foreach ($entry['tables'] as $table => $_) $counts[$table] = 0;
                } elseif (($entry['end'] ?? false) === true) {
                    if (!hash_equals(hash_final($hash), (string)($entry['sha256'] ?? '')) || $counts !== ($entry['counts'] ?? null)) throw new HttpError(409, 'The backup failed its integrity check.');
                    $end = true; continue;
                } else {
                    $table = $entry['table'] ?? '';
                    if (!isset($header['tables'][$table]) || !is_array($entry['values'] ?? null) || count($entry['values']) !== count($header['tables'][$table]['columns'])) throw new HttpError(409, 'The backup contains invalid table data.');
                    $values = [];
                    foreach ($entry['values'] as $value) {
                        if ($value !== null && (!is_string($value) || base64_decode($value, true) === false)) throw new HttpError(409, 'The backup contains invalid field data.');
                        $values[] = $value === null ? null : base64_decode($value, true);
                    }
                    $counts[$table]++;
                    if ($consume !== null) $consume($table, $values);
                }
                hash_update($hash, $line);
            }
            if (!$end || $header === null) throw new HttpError(409, 'The backup is incomplete.');
            return $header + ['rows' => array_sum($counts), 'table_count' => count($counts)];
        } finally { gzclose($stream); }
    }

    public function daily(string $trigger = 'scheduled', ?DateTimeImmutable $clock = null): array
    {
        set_time_limit(0);
        self::acquireRequestLock();
        return $this->operation(function () use ($trigger, $clock): array {
            $clock ??= new DateTimeImmutable('now', new DateTimeZone(self::ZONE));
            $id = $clock->setTimezone(new DateTimeZone(self::ZONE))->format('Y-m-d');
            $file = self::directory() . '/' . $id . '.snapshot.gz';
            try {
                if (is_file($file)) {
                    $backup = $this->readSnapshot($file);
                    if(!hash_equals((string)$backup['schema_hash'],hash('sha256',self::encode($this->schema())))) {
                        $archive=self::directory().'/checkpoint-schema-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)).'.snapshot.gz';
                        if(!copy($file,$archive))throw new RuntimeException('The previous-schema backup could not be preserved.');
                        $backup=$this->capture($id,'after_schema_update',$clock);
                    }
                } else $backup = $this->capture($id, $trigger, $clock);
                $files = glob(self::directory() . '/????-??-??.snapshot.gz') ?: []; rsort($files, SORT_STRING);
                foreach (array_slice($files, 3) as $old) if (!unlink($old)) throw new RuntimeException('An expired daily backup could not be removed.');
                self::atomicFile('job-status.json', self::encode(['last_checked_at' => (new DateTimeImmutable('now', new DateTimeZone(self::ZONE)))->format(DateTimeInterface::ATOM), 'last_success' => $backup['created_at'], 'error' => null]));
                return $backup;
            } catch (Throwable $error) {
                self::atomicFile('job-status.json', self::encode(['last_checked_at' => date(DateTimeInterface::ATOM), 'error' => 'Daily backup failed. Check storage and the server backup log.']));
                throw $error;
            }
        });
    }

    private function snapshotFile(string $id): string
    {
        if ($id !== 'recovery' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $id) || !checkdate((int)substr($id, 5, 2), (int)substr($id, 8, 2), (int)substr($id, 0, 4)))) throw new HttpError(422, 'Select a valid retained backup.');
        $file = self::directory() . '/' . $id . '.snapshot.gz';
        if (!is_file($file)) throw new HttpError(404, 'This backup is no longer available.');
        return $file;
    }

    // The banner only needs verified metadata. A changed compressed file,
    // job or schedule invalidates the cache. Recheck schema at least hourly. Listing and restores always verify fully.
    public function noticeStatus(): array
    {
        $dir = self::directory();
        $fingerprint = function () use ($dir): string {
            $hashes = [];
            foreach (['????-??-??.snapshot.gz','recovery.snapshot.gz','job-status.json','schedule.json'] as $pattern) {
                foreach (glob($dir . '/' . $pattern) ?: [] as $file) {
                    $hashes[basename($file)] = hash_file('sha256', $file);
                }
            }
            return hash('sha256', self::encode($hashes));
        };
        $key = $fingerprint();
        $path = $dir . '/notice-status.json';
        $cache = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
        if (($cache['key'] ?? null) === $key && time() - ($cache['verified'] ?? 0) < 3600 && is_array($cache['state'] ?? null)) return $cache['state'];
        $state = $this->listing();
        if ($key === $fingerprint()) {
            try { self::atomicFile('notice-status.json', self::encode(['key'=>$key,'verified'=>time(),'state'=>$state])); }
            catch (Throwable $error) { error_log('Backup notice cache: '.$error->getMessage()); }
        }
        return $state;
    }

    public function listing(): array
    {
        $currentHash=hash('sha256',self::encode($this->schema()));
        $files = glob(self::directory() . '/????-??-??.snapshot.gz') ?: []; rsort($files, SORT_STRING);
        if (is_file(self::directory() . '/recovery.snapshot.gz')) $files[] = self::directory() . '/recovery.snapshot.gz';
        $backups = [];
        foreach ($files as $file) {
            $id = basename($file, '.snapshot.gz');
            try {
                $meta = $this->readSnapshot($file);
                $backups[] = ['id' => $id, 'created_at' => $meta['created_at'], 'rows' => $meta['rows'], 'tables' => $meta['table_count'], 'bytes' => filesize($file), 'valid' => true, 'compatible'=>hash_equals($currentHash,(string)$meta['schema_hash']), 'kind' => $id === 'recovery' ? 'Before last restore' : 'Daily'];
            } catch (Throwable) { $backups[] = ['id' => $id, 'valid' => false, 'kind' => $id === 'recovery' ? 'Before last restore' : 'Daily']; }
        }
        $readJson = static function (string $file): ?array { $path = self::directory() . '/' . $file; return is_file($path) ? json_decode((string)file_get_contents($path), true) : null; };
        return ['backups' => $backups, 'schedule' => $readJson('schedule.json'), 'job' => $readJson('job-status.json'), 'time' => '00:00', 'timezone' => self::ZONE, 'retention' => 3];
    }

    public function restore(string $id, array $actor): void
    {
        if (!is_resource(self::$requestLock) || !self::$exclusive) throw new LogicException('Restore requires the exclusive portal lock.');
        set_time_limit(0);
        ignore_user_abort(true);
        $this->operation(function () use ($id, $actor): void {
            $file = $this->snapshotFile($id);
            $backup = $this->readSnapshot($file);
            $schema = $this->schema();
            if (($backup['database'] ?? '') !== $this->db->query('SELECT DATABASE()')->fetchColumn() ||
                ($backup['schema_hash'] ?? '') !== hash('sha256', self::encode($schema)) || $schema !== $backup['tables']) {
                throw new HttpError(409, 'This backup belongs to a different database or application schema. Restore it using its matching application version.');
            }
            $staged = tempnam(self::directory(), 'restore-');
            if ($staged === false || !copy($file, $staged)) throw new RuntimeException('The backup could not be staged.');
            try {
                // Preserve current data separately; daily retention slots are untouched.
                $this->capture('recovery', 'before_restore');
                $queries = [];
                foreach ($schema as $table => $definition) $queries[$table] = $this->db->prepare('INSERT INTO ' . self::identifier($table) . ' (' . implode(',', array_map([self::class, 'identifier'], $definition['columns'])) . ') VALUES (' . implode(',', array_fill(0, count($definition['columns']), '?')) . ')');
                $this->db->exec('SET FOREIGN_KEY_CHECKS = 0');
                $this->db->beginTransaction();
                try {
                    foreach ($schema as $table => $_) $this->db->exec('DELETE FROM ' . self::identifier($table));
                    $this->readSnapshot($staged, static function (string $table, array $values) use ($queries): void { $queries[$table]->execute($values); });
                    self::verifyForeignKeys($this->db);
                    // Ensure at least one usable Super Admin remains after restoration.
                    if (!(int)$this->db->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin' AND is_active = 1")->fetchColumn()) throw new HttpError(409, 'This backup has no active Super Admin account.');
                    $lookup = $this->db->prepare('SELECT id FROM users WHERE id = ? AND username = ?');
                    $lookup->execute([$actor['id'], $actor['username']]);
                    $actorId = $lookup->fetchColumn();
                    $this->db->prepare("INSERT INTO audit_events (actor_id,actor_role,action,entity_type,entity_id,details) VALUES (?,'super_admin','database_restored','backup',?,?)")->execute([$actorId === false ? null : $actorId, $id, json_encode(['restored_at' => date(DateTimeInterface::ATOM), 'actor_username' => $actor['username'], 'actor_display_name' => $actor['name'] ?? $actor['username'], 'backup_created_at' => $backup['created_at']], JSON_THROW_ON_ERROR)]);
                    // Invalidate every pre-restore browser session before commit.
                    self::atomicFile('session-epoch', bin2hex(random_bytes(24)));
                    $this->db->commit();
                } catch (Throwable $error) { if ($this->db->inTransaction()) $this->db->rollBack(); throw $error; }
                finally { $this->db->exec('SET FOREIGN_KEY_CHECKS = 1'); }
                self::atomicFile('last-restore.json', self::encode(['id' => $id, 'restored_at' => date(DateTimeInterface::ATOM), 'actor' => $actor['username']]));
            } finally { if (is_file($staged)) unlink($staged); }
        });
    }

    public static function verifyForeignKeys(PDO $db): void
    {
        $rows=$db->query('SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION')->fetchAll();
        $groups=[];foreach($rows as$r)$groups[$r['TABLE_NAME'].':'.$r['CONSTRAINT_NAME']][]=$r;
        foreach($groups as$columns){$first=$columns[0];$join=[];$present=[];foreach($columns as$c){$join[]='child.'.self::identifier($c['COLUMN_NAME']).'=parent.'.self::identifier($c['REFERENCED_COLUMN_NAME']);$present[]='child.'.self::identifier($c['COLUMN_NAME']).' IS NOT NULL';}
            $sql='SELECT 1 FROM '.self::identifier($first['TABLE_NAME']).' child LEFT JOIN '.self::identifier($first['REFERENCED_TABLE_NAME']).' parent ON '.implode(' AND ',$join).' WHERE '.implode(' AND ',$present).' AND parent.'.self::identifier($first['REFERENCED_COLUMN_NAME']).' IS NULL LIMIT 1';
            if($db->query($sql)->fetchColumn())throw new HttpError(409,'Backup relationships failed verification. Current school data was preserved.');
        }
    }

    public function rehearse(string $id): array
    {
        set_time_limit(0);
        return $this->operation(function()use($id):array{
            $file=$this->snapshotFile($id);$backup=$this->readSnapshot($file);$name='bmjs_rehearsal_'.bin2hex(random_bytes(8));$created=false;$clone=null;
            $rehearsalUser = getenv('DB_REHEARSAL_USER') ?: getenv('DB_USER');
            $rehearsalPassword = getenv('DB_REHEARSAL_USER') ? (getenv('DB_REHEARSAL_PASSWORD') ?: '') : (getenv('DB_PASSWORD') ?: '');
            $adminDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', getenv('DB_HOST'), getenv('DB_PORT') ?: '3306');
            $admin = new PDO($adminDsn, $rehearsalUser, $rehearsalPassword, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
            try{
                $admin->exec('CREATE DATABASE '.self::identifier($name).' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$created=true;
                $dsn=sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',getenv('DB_HOST'),getenv('DB_PORT')?:'3306',$name);
                $clone=new PDO($dsn,$rehearsalUser,$rehearsalPassword,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);$clone->exec('SET FOREIGN_KEY_CHECKS=0');$queries=[];
                foreach($backup['tables']as$table=>$definition){$clone->exec($definition['create_sql']);$queries[$table]=$clone->prepare('INSERT INTO '.self::identifier($table).'('.implode(',',array_map([self::class,'identifier'],$definition['columns'])).')VALUES('.implode(',',array_fill(0,count($definition['columns']),'?')).')');}
                $clone->beginTransaction();$this->readSnapshot($file,static function(string$table,array$values)use($queries):void{$queries[$table]->execute($values);});
                self::verifyForeignKeys($clone);$clone->commit();$clone->exec('SET FOREIGN_KEY_CHECKS=1');
                $result=['backup_id'=>$id,'verified_at'=>date(DateTimeInterface::ATOM),'rows'=>$backup['rows'],'tables'=>$backup['table_count'],'relationships_valid'=>true,'school_data_unchanged'=>true];
                self::atomicFile('last-rehearsal.json',self::encode($result));return$result;
            }finally{
                if($clone instanceof PDO&&$clone->inTransaction())$clone->rollBack();$clone=null;
                if($created&&preg_match('/^bmjs_rehearsal_[a-f0-9]{16}$/',$name))$admin->exec('DROP DATABASE '.self::identifier($name));
            }
        });
    }

    public function checkpoint(): array
    {
        self::acquireRequestLock();
        return $this->operation(fn():array=>$this->capture('checkpoint-'.date('Ymd-His').'-'.bin2hex(random_bytes(3)),'before_schema_change'));
    }
    public static function recordJobFailure(): void
    {
        self::atomicFile('job-status.json',self::encode(['last_checked_at'=>date(DateTimeInterface::ATOM),'error'=>'Daily backup failed. Check database availability, storage and the server backup log.']));
    }

}
