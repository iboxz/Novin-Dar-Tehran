<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use PDO;

// ============================================================================
// Logger
// ============================================================================

/**
 * Structured file logger stored inside resolved storage/logs directory.
 * Never logs passwords, session IDs, or raw tokens.
 */
final class Logger
{
    public function __construct(private readonly Config $config)
    {
    }

    public function info(string $channel, string $message, array $context = []): void
    {
        $this->write('INFO', $channel, $message, $context);
    }

    public function warning(string $channel, string $message, array $context = []): void
    {
        $this->write('WARNING', $channel, $message, $context);
    }

    public function error(string $channel, string $message, array $context = []): void
    {
        $this->write('ERROR', $channel, $message, $context);
    }

    public function currentLogFilePath(): string
    {
        return $this->config->logsPath . DIRECTORY_SEPARATOR . 'admin-' . gmdate('Y-m') . '.log';
    }

    /**
     * Read the last N lines of the active monthly log file safely without loading large files.
     *
     * @return array{path: string, exists: bool, readable: bool, lines: array<int, string>}
     */
    public function tailCurrentLog(int $maxLines = 50): array
    {
        $path = $this->currentLogFilePath();
        $maxLines = max(1, min(200, $maxLines));

        if (!is_file($path)) {
            return ['path' => $path, 'exists' => false, 'readable' => false, 'lines' => []];
        }
        if (!is_readable($path)) {
            return ['path' => $path, 'exists' => true, 'readable' => false, 'lines' => []];
        }

        $fp = @fopen($path, 'rb');
        if ($fp === false) {
            return ['path' => $path, 'exists' => true, 'readable' => false, 'lines' => []];
        }

        try {
            $size = (int) (@filesize($path) ?: 0);
            $chunkSize = min($size, 65536);
            if ($chunkSize > 0) {
                @fseek($fp, -$chunkSize, SEEK_END);
            }
            $buffer = $chunkSize > 0 ? (string) @fread($fp, $chunkSize) : '';
        } finally {
            @fclose($fp);
        }

        $rawLines = preg_split("/\r\n|\n|\r/", $buffer) ?: [];
        // If we started mid-file, drop the potentially truncated first partial line
        if ($size > 65536 && count($rawLines) > 1) {
            array_shift($rawLines);
        }
        $nonEmpty = array_values(array_filter($rawLines, static fn (string $ln): bool => trim($ln) !== ''));
        $tail = array_slice($nonEmpty, -$maxLines);

        return [
            'path' => $path,
            'exists' => true,
            'readable' => true,
            'lines' => $tail,
        ];
    }

    private function write(string $level, string $channel, string $message, array $context): void
    {
        if (!is_dir($this->config->logsPath)) {
            @mkdir($this->config->logsPath, 0750, true);
        }
        $logFile = $this->currentLogFilePath();
        $entry = [
            'ts' => gmdate('Y-m-d\TH:i:s\Z'),
            'level' => $level,
            'channel' => $channel,
            'ip' => $this->config->clientIp(),
            'message' => $message,
            'context' => $this->sanitizeContext($context),
        ];
        $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
        @chmod($logFile, 0640);
    }

    private function sanitizeContext(array $context): array
    {
        $blocked = ['password', 'password_hash', 'token', 'validator', 'secret', 'csrf'];
        $clean = [];
        foreach ($context as $k => $v) {
            $keyLower = strtolower((string) $k);
            $isSensitive = false;
            foreach ($blocked as $word) {
                if (str_contains($keyLower, $word)) {
                    $isSensitive = true;
                    break;
                }
            }
            $clean[$k] = $isSensitive ? '[REDACTED]' : (is_array($v) ? $this->sanitizeContext($v) : $v);
        }
        return $clean;
    }
}

// ============================================================================
// AuditLog
// ============================================================================

/**
 * Persistent Audit Log stored in SQLite (who, what, when, IP).
 */
final class AuditLog
{
    public function __construct(
        private readonly Database $db,
        private readonly Config $config
    ) {
    }

    /**
     * @param array<string, mixed> $details
     */
    public function record(
        ?int $userId,
        string $username,
        string $action,
        string $targetType,
        string $targetId = '',
        array $details = []
    ): void {
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO audit_logs (user_id, username, action, target_type, target_id, details_json, ip_address, user_agent, created_at)
             VALUES (:user_id, :username, :action, :target_type, :target_id, :details_json, :ip_address, :user_agent, :created_at)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':username' => $username,
            ':action' => $action,
            ':target_type' => $targetType,
            ':target_id' => $targetId,
            ':details_json' => json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
            ':ip_address' => $this->config->clientIp(),
            ':user_agent' => $this->config->userAgent(),
            ':created_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function latest(int $limit = 50, string $actionFilter = '', string $search = ''): array
    {
        $where = [];
        $params = [];

        if ($actionFilter !== '') {
            $where[] = 'action = :action';
            $params[':action'] = $actionFilter;
        }
        if ($search !== '') {
            $where[] = '(username LIKE :q1 OR target_id LIKE :q2 OR ip_address LIKE :q3 OR details_json LIKE :q4)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
        }

        $sql = 'SELECT * FROM audit_logs';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY id DESC LIMIT :limit';

        $stmt = $this->db->pdo()->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', max(1, min(500, $limit)), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * @return array<int, string>
     */
    public function distinctActions(): array
    {
        $stmt = $this->db->pdo()->query('SELECT DISTINCT action FROM audit_logs ORDER BY action ASC');
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
}
