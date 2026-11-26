<?php
declare(strict_types=1);

final class Database
{
    private static ?PDO $connection = null;

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $host = self::setting('DB_HOST');
        $name = self::setting('DB_NAME');
        $user = self::setting('DB_USER');
        $password = self::setting('DB_PASSWORD', '');
        $port = self::setting('DB_PORT', '3306');
        $missing = [];
        if ($host === '') $missing[] = 'DB_HOST';
        if ($name === '') $missing[] = 'DB_NAME';
        if ($user === '') $missing[] = 'DB_USER';
        if ($missing !== []) {
            throw new RuntimeException('Database configuration is incomplete: ' . implode(', ', $missing) . '. Copy .env.example to .env and configure these values.');
        }
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $name) || !preg_match('/^[0-9]{1,5}$/', $port)) {
            throw new RuntimeException('Database name or port configuration is invalid.');
        }

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);
        self::$connection = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::MYSQL_ATTR_FOUND_ROWS => true,
        ]);
        return self::$connection;
    }

    private static function setting(string $name, string $default = ''): string
    {
        $value = getenv($name);
        if ($value !== false) return $value;

        $file = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
            [$key, $configured] = explode('=', $line, 2);
            if (trim($key) !== $name) continue;
            $configured = trim($configured);
            if (strlen($configured) >= 2 && (($configured[0] === '"' && str_ends_with($configured, '"')) || ($configured[0] === "'" && str_ends_with($configured, "'")))) {
                $configured = substr($configured, 1, -1);
            }
            return $configured;
        }
        return $default;
    }
}
