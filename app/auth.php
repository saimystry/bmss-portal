<?php
declare(strict_types=1);

final class Auth
{
    public const CAMPUS_STAFF_ROLES = [
        'principal' => 'Principal / Headmaster / Headmistress',
        'curriculum_team' => 'Curriculum Team',
        'accounts' => 'Accounts',
        'hr' => 'HR',
        'admission_officer' => 'Admission Officer',
    ];

    public const ROLE_LABELS = [
        'teacher' => 'Teacher',
        'admin' => 'Admin',
        'super_admin' => 'Super Admin',
        'principal' => self::CAMPUS_STAFF_ROLES['principal'],
        'curriculum_team' => self::CAMPUS_STAFF_ROLES['curriculum_team'],
        'accounts' => self::CAMPUS_STAFF_ROLES['accounts'],
        'hr' => self::CAMPUS_STAFF_ROLES['hr'],
        'admission_officer' => self::CAMPUS_STAFF_ROLES['admission_officer'],
    ];
    public const SWITCHABLE_ROLES = ['admission_officer', 'accounts', 'hr'];
    private const LOGIN_WINDOW_MINUTES = 15;
    private const ACCOUNT_LOGIN_LIMIT = 5;
    private const CLIENT_LOGIN_LIMIT = 30;

    public static function user(): ?array
    {
        return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
    }

    public static function requireUser(): array
    {
        $user = self::user();
        if ($user === null) {
            throw new HttpError(401, 'Sign in is required.');
        }
        return $user;
    }

    public static function refreshUser(PDO $db): array
    {
        $user = self::requireUser();
        if (!hash_equals(DatabaseBackups::sessionEpoch(), (string)($_SESSION['restore_epoch'] ?? ''))) {
            self::logout();
            throw new HttpError(401, 'The database was restored. Sign in again.');
        }
        $query = $db->prepare('SELECT username, role, display_name, is_active, must_change_password, password_hash FROM users WHERE id = ? LIMIT 1');
        $query->execute([$user['id']]);
        $current = $query->fetch();
        if (!$current || !(bool)$current['is_active']) {
            self::logout();
            throw new HttpError(401, 'Your account is inactive. Contact the system administrator.');
        }
        if (!isset($_SESSION['credential_stamp']) || !hash_equals($_SESSION['credential_stamp'], hash('sha256', $current['password_hash']))) {
            self::logout();
            throw new HttpError(401, 'Your password changed. Sign in again.');
        }
        $roles = self::workspaceRoles($db, (int)$user['id'], $current['role']);
        $_SESSION['user'] = [
            'id' => (int)$user['id'],
            'username' => $current['username'],
            'role' => in_array($user['role'], $roles, true) ? $user['role'] : $current['role'],
            'workspace_roles' => $roles,
            'name' => $current['display_name'],
            'must_change_password' => (bool)$current['must_change_password'],
        ];
        return $_SESSION['user'];
    }

    private static function workspaceRoles(PDO $db, int $id, string $primary): array
    {
        if (!in_array($primary, self::SWITCHABLE_ROLES, true)) return [$primary];
        $query = $db->prepare('SELECT role FROM user_workspace_roles WHERE user_id=? ORDER BY role');
        $query->execute([$id]);
        return array_values(array_unique([$primary, ...$query->fetchAll(PDO::FETCH_COLUMN)]));
    }

    public static function switchWorkspace(PDO $db, mixed $role): array
    {
        $user = self::refreshUser($db);
        if ($user['must_change_password'] || !is_string($role) || !in_array($role, $user['workspace_roles'], true)) {
            throw new HttpError(403, 'This workspace is unavailable for your login.');
        }
        $_SESSION['user']['role'] = $role;
        return $_SESSION['user'];
    }

    public static function requireRole(string ...$roles): array
    {
        $user = self::requireUser();
        if (!in_array($user['role'] ?? '', $roles, true)) {
            throw new HttpError(403, 'You do not have permission to perform this action.');
        }
        return $user;
    }

    public static function csrfToken(): string
    {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(): void
    {
        if (in_array(Http::method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $expected = $_SESSION['csrf_token'] ?? '';
        if (!is_string($provided) || !is_string($expected) || $expected === '' || !hash_equals($expected, $provided)) {
            throw new HttpError(419, 'Your session security token expired. Refresh the page and try again.');
        }
    }

    public static function login(PDO $db, string $username, string $password): array
    {
        $username = trim($username);
        if ($username === '' || $password === '' || mb_strlen($username) > 80 || mb_strlen($password) > 4096) {
            throw new HttpError(422, 'Enter a valid username and password.');
        }
        $buckets = self::loginBuckets($username);
        self::assertLoginAllowed($db, $buckets);
        $query = $db->prepare('SELECT id, username, password_hash, role, display_name, is_active, must_change_password FROM users WHERE username = ? LIMIT 1');
        $query->execute([$username]);
        $row = $query->fetch();
        if (!$row || !(bool)$row['is_active'] || !password_verify($password, $row['password_hash'])) {
            self::recordLoginFailure($db, $buckets);
            usleep(180000);
            throw new HttpError(401, 'The username or password is incorrect.');
        }
        self::clearAccountLoginFailures($db, $buckets['account']);
        session_regenerate_id(true);
        $_SESSION['credential_stamp'] = hash('sha256', $row['password_hash']);
        $_SESSION['restore_epoch'] = DatabaseBackups::sessionEpoch();
        $_SESSION['user'] = [
            'id' => (int)$row['id'],
            'username' => $row['username'],
            'role' => $row['role'],
            'workspace_roles' => self::workspaceRoles($db, (int)$row['id'], $row['role']),
            'name' => $row['display_name'],
            'must_change_password' => (bool)$row['must_change_password'],
        ];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $db->prepare('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$row['id']]);
        return $_SESSION['user'];
    }

    public static function verifyCurrentPassword(PDO $db, array $user, string $password): void
    {
        $buckets = self::loginBuckets($user['username']);
        self::assertLoginAllowed($db, $buckets);
        $query = $db->prepare('SELECT password_hash FROM users WHERE id = ? AND is_active = 1');
        $query->execute([$user['id']]);
        $hash = $query->fetchColumn();
        if ($password === '' || strlen($password) > 4096 || !is_string($hash) || !password_verify($password, $hash)) {
            self::recordLoginFailure($db, $buckets);
            throw new HttpError(422, 'Your current password is incorrect.');
        }
        self::clearAccountLoginFailures($db, $buckets['account']);
    }

    private static function loginBuckets(string $username): array
    {
        // Clients connect directly to Apache. Do not trust spoofable forwarded
        // headers when choosing the source-IP rate-limit bucket.
        $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';
        $packedAddress = is_string($remoteAddress) ? inet_pton($remoteAddress) : false;
        $client = $packedAddress === false ? 'unknown' : inet_ntop($packedAddress);
        return [
            'account' => hash('sha256', "account\0" . mb_strtolower($username), true),
            'client' => hash('sha256', "client\0" . $client, true),
        ];
    }

    private static function assertLoginAllowed(PDO $db, array $buckets): void
    {
        $query = $db->prepare('SELECT blocked_until > UTC_TIMESTAMP() FROM login_attempt_limits WHERE bucket_hash = ?');
        foreach ($buckets as $bucket) {
            $query->execute([$bucket]);
            if ((bool)$query->fetchColumn()) {
                header('Retry-After: ' . (self::LOGIN_WINDOW_MINUTES * 60));
                throw new HttpError(429, 'Too many sign-in attempts. Wait 15 minutes before trying again.');
            }
        }
    }

    private static function recordLoginFailure(PDO $db, array $buckets): void
    {
        $query = $db->prepare(
            'INSERT INTO login_attempt_limits (bucket_hash, failure_count, window_started_at)
             VALUES (?, 1, UTC_TIMESTAMP())
             ON DUPLICATE KEY UPDATE
                blocked_until = IF(
                    window_started_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE),
                    NULL,
                    IF(failure_count + 1 >= ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), blocked_until)
                ),
                failure_count = IF(
                    window_started_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE),
                    1,
                    LEAST(failure_count + 1, 65535)
                ),
                window_started_at = IF(
                    window_started_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 15 MINUTE),
                    UTC_TIMESTAMP(),
                    window_started_at
                )'
        );
        $query->execute([$buckets['account'], self::ACCOUNT_LOGIN_LIMIT]);
        $query->execute([$buckets['client'], self::CLIENT_LOGIN_LIMIT]);

        if (random_int(1, 100) === 1) {
            $db->exec('DELETE FROM login_attempt_limits WHERE updated_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 2 DAY)');
        }
    }

    private static function clearAccountLoginFailures(PDO $db, string $accountBucket): void
    {
        $query = $db->prepare('DELETE FROM login_attempt_limits WHERE bucket_hash = ?');
        $query->execute([$accountBucket]);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
    }

    public static function validateRole(mixed $role): string
    {
        if (!is_string($role) || !isset(self::ROLE_LABELS[$role])) {
            throw new HttpError(422, 'The requested user role is invalid.');
        }
        return $role;
    }
}
