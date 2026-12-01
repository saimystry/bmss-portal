<?php
declare(strict_types=1);

final class RateLimiter
{
    private PDO $db;
    private const DEFAULT_LIMIT = 100;
    private const DEFAULT_WINDOW = 60; // seconds

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function checkLimit(string $identifier, int $limit = self::DEFAULT_LIMIT, int $window = self::DEFAULT_WINDOW): void
    {
        $bucket = hash('sha256', "ratelimit\0" . $identifier);
        
        $stmt = $this->db->prepare('
            INSERT INTO rate_limits (bucket_hash, request_count, window_started_at)
            VALUES (?, 1, UTC_TIMESTAMP())
            ON DUPLICATE KEY UPDATE
                request_count = IF(
                    window_started_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? SECOND),
                    1,
                    LEAST(request_count + 1, 65535)
                ),
                window_started_at = IF(
                    window_started_at <= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? SECOND),
                    UTC_TIMESTAMP(),
                    window_started_at
                )
        ');
        $stmt->execute([$bucket, $window, $window]);

        $stmt = $this->db->prepare('SELECT request_count > ? FROM rate_limits WHERE bucket_hash = ?');
        $stmt->execute([$limit, $bucket]);
        
        if ((bool)$stmt->fetchColumn()) {
            header('Retry-After: ' . $window);
            throw new HttpError(429, 'Too many requests. Please wait before trying again.');
        }
    }

    public function getRemainingRequests(string $identifier, int $limit = self::DEFAULT_LIMIT, int $window = self::DEFAULT_WINDOW): int
    {
        $bucket = hash('sha256', "ratelimit\0" . $identifier);
        
        $stmt = $this->db->prepare('
            SELECT request_count, window_started_at
            FROM rate_limits
            WHERE bucket_hash = ?
        ');
        $stmt->execute([$bucket]);
        $row = $stmt->fetch();
        
        if (!$row || $row['window_started_at'] <= date('Y-m-d H:i:s', time() - $window)) {
            return $limit;
        }
        
        return max(0, $limit - (int)$row['request_count']);
    }
}