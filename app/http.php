<?php
declare(strict_types=1);

final class HttpError extends RuntimeException
{
    public int $status;

    public function __construct(int $status, string $message)
    {
        $this->status = $status;
        parent::__construct($message);
    }
}

final class Http
{
    public static function csv(string $filename, array $columns, Iterator $rows): void
    {
        // Validate filters and open the query before committing download headers.
        $rows->rewind();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, private');
        $output = fopen('php://output', 'wb');
        if ($output === false) throw new RuntimeException('CSV output is unavailable.');
        fwrite($output, "\xEF\xBB\xBF"); // Excel-compatible UTF-8, including Urdu.
        $write = static function (array $values) use ($output): void {
            $safe = array_map(static function ($value): string {
                $text = (string)($value ?? '');
                // Untrusted names/references must not become spreadsheet formulas.
                if (preg_match('/^[\x00-\x20]*[=+@-]/u', $text)
                    && !preg_match('/^-?[0-9]+(?:\.[0-9]+)?$/D', $text)) $text = "'" . $text;
                return $text;
            }, $values);
            fputcsv($output, $safe, ',', '"', '', "\r\n");
        };
        $write($columns);
        while ($rows->valid()) {
            $write($rows->current());
            $rows->next();
        }
        fclose($output);
        exit;
    }

    public static function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        echo json_encode(self::utcTimestamps($data), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        exit;
    }

    private static function utcTimestamps(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_array($value)) $data[$key] = self::utcTimestamps($value);
            elseif (in_array($key, ['submitted_at', 'approved_at', 'decided_at', 'resolved_at', 'last_login_at', 'entry_deadline', 'blocked_until'], true)
                && is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
                $data[$key] = str_replace(' ', 'T', $value) . 'Z';
            }
        }
        return $data;
    }

    public static function body(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        try {
            $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new HttpError(400, 'Request body must be valid JSON.');
        }
        if (!is_array($data)) {
            throw new HttpError(400, 'Request body must be a JSON object.');
        }
        return $data;
    }

    public static function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public static function requireMethod(string ...$allowed): void
    {
        if (!in_array(self::method(), $allowed, true)) {
            header('Allow: ' . implode(', ', $allowed));
            throw new HttpError(405, 'HTTP method is not supported for this endpoint.');
        }
    }

    public static function requestId(): string
    {
        static $requestId = null;
        if ($requestId === null) {
            $provided = $_SERVER['HTTP_X_REQUEST_ID'] ?? '';
            $requestId = is_string($provided) && preg_match('/^[A-Za-z0-9_-]{1,36}$/', $provided)
                ? $provided : bin2hex(random_bytes(16));
        }
        return $requestId;
    }
}
