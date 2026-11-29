<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use PDO;
use RuntimeException;
use ZipArchive;

/**
 * Full-Site & SQLite Zip Backup / Verified Restore Service (Phase 5: Layer B4).
 *
 * - Produces self-contained ZIP archives with SHA-256 `manifest.json`
 * - Uses WAL-safe SQLite `VACUUM INTO` snapshot (with checkpoint+copy fallback)
 * - Enforces 14-archive rotation, path-traversal protection, and one-time download tokens
 * - Supports pre-restore safety backup before any destructive rollback
 */
final class Backup
{
    public const MAX_ARCHIVES = 14;
    private const ALLOWED_ARCHIVE_REGEX = '/^backup_\d{8}_\d{6}_[a-f0-9]{4,8}\.zip$/';

    private const EXCLUDED_PREFIXES = [
        'node_modules/',
        'dist/',
        '.git/',
        '.aistudio/',
        'ndt-data/',
        'admin/storage/',
    ];

    public function __construct(
        private readonly Config $config,
        private readonly Database $db,
        private readonly SafeWriter $writer,
        private readonly AuditLog $audit,
        private readonly Logger $logger
    ) {
    }

    public function isZipAvailable(): bool
    {
        return class_exists(ZipArchive::class);
    }

    public function archivesDir(): string
    {
        $dir = $this->config->backupsPath . DIRECTORY_SEPARATOR . 'archives';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        return $dir;
    }

    /**
     * Create full site + SQLite database backup ZIP with SHA-256 manifest.
     *
     * @return array{ok: bool, filename?: string, size_bytes?: int, files_count?: int, error?: string}
     */
    public function createFullBackup(int $actorUserId = 0, string $actorUsername = 'system', string $trigger = 'manual'): array
    {
        if (!$this->isZipAvailable()) {
            return ['ok' => false, 'error' => 'افزونهٔ PHP ZipArchive روی سرور فعال نیست.'];
        }

        $archivesDir = $this->archivesDir();
        $archiveName = 'backup_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(2)) . '.zip';
        $zipPath = $archivesDir . DIRECTORY_SEPARATOR . $archiveName;
        $tmpZip = $zipPath . '.tmp.' . bin2hex(random_bytes(3));
        $tmpDb = $this->config->locksPath . DIRECTORY_SEPARATOR . 'db_snap_' . bin2hex(random_bytes(4)) . '.sqlite';

        $zip = new ZipArchive();
        if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return ['ok' => false, 'error' => 'امکان ایجاد فایل Zip موقت در مسیر بکاپ وجود ندارد.'];
        }

        $manifestFiles = [];
        $filesCount = 0;

        try {
            // 1. WAL-safe SQLite database snapshot
            $this->exportSafeSqliteSnapshot($tmpDb);
            if (!is_file($tmpDb)) {
                throw new RuntimeException('خطا در تهیهٔ کپی ایمن از پایگاه داده SQLite.');
            }
            $dbSha = hash_file('sha256', $tmpDb);
            if (!is_string($dbSha)) {
                throw new RuntimeException('خطا در محاسبهٔ SHA-256 پایگاه داده.');
            }
            $zip->addFile($tmpDb, '_storage/ndt_admin.sqlite');
            $manifestFiles['_storage/ndt_admin.sqlite'] = $dbSha;
            $filesCount++;

            if (is_file($this->config->lockFilePath)) {
                $lockSha = hash_file('sha256', $this->config->lockFilePath);
                if (is_string($lockSha)) {
                    $zip->addFile($this->config->lockFilePath, '_storage/setup.lock');
                    $manifestFiles['_storage/setup.lock'] = $lockSha;
                    $filesCount++;
                }
            }

            // 2. Public website files (site/ prefix cleanly isolates from _storage/)
            $siteRoot = realpath($this->config->siteRoot);
            if ($siteRoot === false) {
                throw new RuntimeException('مسیر ریشهٔ سایت قابل دسترسی نیست.');
            }

            $dirIter = new \RecursiveDirectoryIterator($siteRoot, \RecursiveDirectoryIterator::SKIP_DOTS);
            $filterIter = new \RecursiveCallbackFilterIterator(
                $dirIter,
                function (\SplFileInfo $current) use ($siteRoot): bool {
                    $abs = $current->getPathname();
                    $rel = ltrim(str_replace('\\', '/', substr($abs, strlen($siteRoot))), '/');
                    if ($rel === '' || str_starts_with($current->getFilename(), '.') && $rel !== '.htaccess') {
                        return false;
                    }
                    foreach (self::EXCLUDED_PREFIXES as $prefix) {
                        if (str_starts_with($rel . '/', $prefix) || str_starts_with($rel, $prefix)) {
                            return false;
                        }
                    }
                    if ($current->isLink()) {
                        return false;
                    }
                    return true;
                }
            );
            $iterator = new \RecursiveIteratorIterator($filterIter, \RecursiveIteratorIterator::LEAVES_ONLY);
            foreach ($iterator as $fileInfo) {
                /** @var \SplFileInfo $fileInfo */
                if (!$fileInfo->isFile()) {
                    continue;
                }
                $abs = $fileInfo->getRealPath();
                if ($abs === false || !str_starts_with($abs, $siteRoot)) {
                    continue;
                }
                $rel = ltrim(str_replace('\\', '/', substr($abs, strlen($siteRoot))), '/');
                if ($rel === '' || str_ends_with($rel, '.zip')) {
                    continue;
                }
                $entryPath = 'site/' . $rel;
                $sha = @hash_file('sha256', $abs);
                if (!is_string($sha)) {
                    continue;
                }
                $zip->addFile($abs, $entryPath);
                $manifestFiles[$entryPath] = $sha;
                $filesCount++;
            }

            $manifest = [
                'version' => 1,
                'app_version' => Config::APP_VERSION,
                'trigger' => $trigger,
                'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
                'actor' => $actorUsername,
                'files_count' => $filesCount,
                'checksums' => $manifestFiles,
            ];
            $manifestJson = json_encode($manifest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            $zip->addFromString('manifest.json', is_string($manifestJson) ? $manifestJson : '{}');
            $zip->close();

            if (!@rename($tmpZip, $zipPath)) {
                throw new RuntimeException('انتقال فایل بکاپ نهایی ناموفق بود.');
            }
            @chmod($zipPath, 0640);
        } catch (\Throwable $e) {
            @$zip->close();
            if (is_file($tmpZip)) {
                @unlink($tmpZip);
            }
            if (is_file($tmpDb)) {
                @unlink($tmpDb);
            }
            $this->logger->error('backup', 'Full backup failed', ['error' => $e->getMessage()]);
            return ['ok' => false, 'error' => $e->getMessage()];
        }

        if (is_file($tmpDb)) {
            @unlink($tmpDb);
        }

        $sizeBytes = (int) (@filesize($zipPath) ?: 0);
        $this->pruneOldArchives();

        $this->db->setSetting('last_backup_at', gmdate('Y-m-d\TH:i:s\Z'));
        $this->db->setSetting('last_backup_file', $archiveName);
        $this->db->setSetting('last_backup_size', (string) $sizeBytes);

        $this->audit->record($actorUserId ?: null, $actorUsername, 'backup_created', 'backup', $archiveName, [
            'trigger' => $trigger,
            'size_bytes' => $sizeBytes,
            'files_count' => $filesCount,
        ]);

        return [
            'ok' => true,
            'filename' => $archiveName,
            'size_bytes' => $sizeBytes,
            'files_count' => $filesCount,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listBackups(): array
    {
        $dir = $this->archivesDir();
        $entries = @scandir($dir);
        if (!is_array($entries)) {
            return [];
        }

        $items = [];
        foreach ($entries as $entry) {
            if (!preg_match(self::ALLOWED_ARCHIVE_REGEX, $entry)) {
                continue;
            }
            $abs = $dir . DIRECTORY_SEPARATOR . $entry;
            if (!is_file($abs)) {
                continue;
            }
            $meta = ['trigger' => '—', 'files_count' => 0, 'created_at' => gmdate('Y-m-d\TH:i:s\Z', (int) (@filemtime($abs) ?: time()))];
            if ($this->isZipAvailable()) {
                $zip = new ZipArchive();
                if ($zip->open($abs) === true) {
                    $rawManifest = $zip->getFromName('manifest.json');
                    $zip->close();
                    if (is_string($rawManifest)) {
                        $decoded = json_decode($rawManifest, true);
                        if (is_array($decoded)) {
                            $meta['trigger'] = (string) ($decoded['trigger'] ?? '—');
                            $meta['files_count'] = (int) ($decoded['files_count'] ?? 0);
                            if (!empty($decoded['created_at'])) {
                                $meta['created_at'] = (string) $decoded['created_at'];
                            }
                        }
                    }
                }
            }

            $items[] = [
                'filename' => $entry,
                'size_bytes' => (int) (@filesize($abs) ?: 0),
                'trigger' => $meta['trigger'],
                'files_count' => $meta['files_count'],
                'created_at' => $meta['created_at'],
            ];
        }

        usort($items, static fn (array $a, array $b): int => strcmp((string) $b['filename'], (string) $a['filename']));
        return $items;
    }

    public function createDownloadToken(string $archiveName, int $actorUserId): ?string
    {
        if (!preg_match(self::ALLOWED_ARCHIVE_REGEX, $archiveName)) {
            return null;
        }
        $abs = $this->archivesDir() . DIRECTORY_SEPARATOR . $archiveName;
        if (!is_file($abs)) {
            return null;
        }

        $this->purgeExpiredDownloadTokens();
        $token = bin2hex(random_bytes(24));
        $key = 'backup_dl_' . hash('sha256', $token);
        $payload = json_encode([
            'archive' => $archiveName,
            'user_id' => $actorUserId,
            'expires' => time() + 300,
        ], JSON_UNESCAPED_UNICODE);

        $this->db->setSetting($key, is_string($payload) ? $payload : '{}');
        return $token;
    }

    public function consumeDownloadToken(string $token, int $currentUserId): ?string
    {
        $clean = trim($token);
        if (!preg_match('/^[a-f0-9]{48}$/', $clean)) {
            return null;
        }
        $key = 'backup_dl_' . hash('sha256', $clean);
        $raw = $this->db->getSetting($key, '');

        // Always delete token immediately (strictly one-time use)
        $del = $this->db->pdo()->prepare('DELETE FROM settings WHERE key = :k');
        $del->execute([':k' => $key]);

        if ($raw === null || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return null;
        }
        if ((int) ($decoded['user_id'] ?? -1) !== $currentUserId) {
            return null;
        }
        if ((int) ($decoded['expires'] ?? 0) < time()) {
            return null;
        }
        $archive = (string) ($decoded['archive'] ?? '');
        if (!preg_match(self::ALLOWED_ARCHIVE_REGEX, $archive)) {
            return null;
        }
        $abs = $this->archivesDir() . DIRECTORY_SEPARATOR . $archive;
        return is_file($abs) ? $abs : null;
    }

    public function streamArchive(string $absPath, string $downloadName): never
    {
        $cleanName = basename($downloadName);
        if (!is_file($absPath)) {
            http_response_code(404);
            exit;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $cleanName . '"');
        header('Content-Length: ' . (string) filesize($absPath));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        readfile($absPath);
        exit;
    }

    /**
     * Verify SHA-256 manifest & restore public site files + SQLite DB safely with pre-restore backup.
     *
     * @return array{ok: bool, restored_files?: int, safety_backup?: string, error?: string}
     */
    public function restore(string $archiveName, int $actorUserId = 0, string $actorUsername = 'system'): array
    {
        if (!$this->isZipAvailable()) {
            return ['ok' => false, 'error' => 'افزونهٔ ZipArchive فعال نیست.'];
        }
        if (!preg_match(self::ALLOWED_ARCHIVE_REGEX, $archiveName)) {
            return ['ok' => false, 'error' => 'نام فایل بکاپ نامعتبر است.'];
        }

        $zipPath = $this->archivesDir() . DIRECTORY_SEPARATOR . $archiveName;
        if (!is_file($zipPath)) {
            return ['ok' => false, 'error' => 'فایل بکاپ روی دیسک یافت نشد.'];
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['ok' => false, 'error' => 'باز کردن آرشیو Zip ناموفق بود.'];
        }

        $manifestRaw = $zip->getFromName('manifest.json');
        if (!is_string($manifestRaw)) {
            $zip->close();
            return ['ok' => false, 'error' => 'فایل manifest.json در آرشیو یافت نشد؛ بازیابی متوقف شد.'];
        }
        $manifest = json_decode($manifestRaw, true);
        if (!is_array($manifest) || !is_array($manifest['checksums'] ?? null)) {
            $zip->close();
            return ['ok' => false, 'error' => 'ساختار manifest.json نامعتبر است.'];
        }

        $checksums = $manifest['checksums'];
        // 1. Pre-flight verification of EVERY entry & SHA-256 checksum
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);
            if (!is_string($entryName) || $entryName === '' || $entryName === 'manifest.json') {
                continue;
            }
            if (str_contains($entryName, '..') || str_contains($entryName, '\\') || str_starts_with($entryName, '/')) {
                $zip->close();
                return ['ok' => false, 'error' => "مسیر غیرمجاز در آرشیو شناسایی شد: {$entryName}"];
            }
            if (!str_starts_with($entryName, 'site/') && !str_starts_with($entryName, '_storage/')) {
                $zip->close();
                return ['ok' => false, 'error' => "محتوای ناشناس در آرشیو: {$entryName}"];
            }
            $expectedSha = $checksums[$entryName] ?? null;
            if (!is_string($expectedSha)) {
                $zip->close();
                return ['ok' => false, 'error' => "فایل بدون امضای SHA-256 در آرشیو: {$entryName}"];
            }
            $bytes = $zip->getFromIndex($i);
            if (!is_string($bytes) || !hash_equals($expectedSha, hash('sha256', $bytes))) {
                $zip->close();
                return ['ok' => false, 'error' => "عدم تطابق SHA-256 برای {$entryName} — آرشیو ممکن است آسیب‌دیده باشد."];
            }
        }

        // Verify SQLite snapshot inside archive before modifying disk
        $dbBytes = $zip->getFromName('_storage/ndt_admin.sqlite');
        if (!is_string($dbBytes) || $dbBytes === '') {
            $zip->close();
            return ['ok' => false, 'error' => 'نسخهٔ پایگاه داده در بکاپ وجود ندارد.'];
        }

        $tmpDbCheck = $this->config->locksPath . DIRECTORY_SEPARATOR . 'restore_db_' . bin2hex(random_bytes(4)) . '.sqlite';
        file_put_contents($tmpDbCheck, $dbBytes);
        try {
            $checkPdo = new PDO('sqlite:' . $tmpDbCheck);
            $integrity = (string) $checkPdo->query('PRAGMA integrity_check')->fetchColumn();
            unset($checkPdo);
            if (strtolower(trim($integrity)) !== 'ok') {
                @unlink($tmpDbCheck);
                $zip->close();
                return ['ok' => false, 'error' => 'بررسی سلامت SQLite داخل بکاپ ناموفق بود.'];
            }
        } catch (\Throwable $e) {
            @unlink($tmpDbCheck);
            $zip->close();
            return ['ok' => false, 'error' => 'پایگاه دادهٔ داخل بکاپ معتبر نیست: ' . $e->getMessage()];
        }

        // 2. Automatic pre-restore safety backup
        $safetyRes = $this->createFullBackup($actorUserId, $actorUsername, 'pre_restore');
        if (empty($safetyRes['ok'])) {
            @unlink($tmpDbCheck);
            $zip->close();
            return ['ok' => false, 'error' => 'ایجاد بکاپ ایمنی پیش از بازیابی ناموفق بود: ' . ($safetyRes['error'] ?? '')];
        }

        // 3. Extract public site files (excluding admin/* code files to protect running app)
        $restoredCount = 0;
        $siteRoot = realpath($this->config->siteRoot) ?: $this->config->siteRoot;

        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = $zip->getNameIndex($i);
                if (!is_string($entryName) || !str_starts_with($entryName, 'site/')) {
                    continue;
                }
                $relPath = substr($entryName, 5);
                if ($relPath === '' || str_starts_with($relPath, 'admin/')) {
                    continue;
                }
                $bytes = $zip->getFromIndex($i);
                if (!is_string($bytes)) {
                    continue;
                }
                $absTarget = $siteRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
                $dir = dirname($absTarget);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
                $tmpTarget = $absTarget . '.restore_' . bin2hex(random_bytes(3));
                if (file_put_contents($tmpTarget, $bytes, LOCK_EX) !== false) {
                    @rename($tmpTarget, $absTarget);
                    $restoredCount++;
                }
            }
            $zip->close();

            // 4. Swap SQLite DB atomically
            try {
                $this->db->pdo()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
            } catch (\Throwable) {
            }
            if (!@rename($tmpDbCheck, $this->config->dbPath)) {
                throw new RuntimeException('جایگزینی فایل پایگاه داده ناموفق بود.');
            }
            @chmod($this->config->dbPath, 0640);
            foreach (['-wal', '-shm'] as $suffix) {
                $side = $this->config->dbPath . $suffix;
                if (is_file($side)) {
                    @unlink($side);
                }
            }

            $this->logger->info('backup', 'Backup restored successfully', [
                'archive' => $archiveName,
                'restored_files' => $restoredCount,
                'safety_backup' => $safetyRes['filename'] ?? '',
            ]);
            return [
                'ok' => true,
                'restored_files' => $restoredCount,
                'safety_backup' => (string) ($safetyRes['filename'] ?? ''),
            ];
        } catch (\Throwable $e) {
            @$zip->close();
            if (is_file($tmpDbCheck)) {
                @unlink($tmpDbCheck);
            }
            return ['ok' => false, 'error' => 'خطا هنگام بازیابی بکاپ: ' . $e->getMessage()];
        }
    }

    public function deleteBackup(string $archiveName, int $actorUserId = 0, string $actorUsername = 'system'): bool
    {
        if (!preg_match(self::ALLOWED_ARCHIVE_REGEX, $archiveName)) {
            return false;
        }
        $abs = $this->archivesDir() . DIRECTORY_SEPARATOR . $archiveName;
        if (!is_file($abs)) {
            return false;
        }
        $ok = @unlink($abs);
        if ($ok) {
            $this->audit->record($actorUserId ?: null, $actorUsername, 'backup_deleted', 'backup', $archiveName, []);
        }
        return $ok;
    }

    // =========================================================================
    // Cron Token Management (timing-safe hash_equals)
    // =========================================================================

    public function ensureCronToken(bool $rotate = false): string
    {
        $cur = trim((string) $this->db->getSetting('cron_token', ''));
        if (!$rotate && preg_match('/^[a-f0-9]{48}$/', $cur)) {
            return $cur;
        }
        $token = bin2hex(random_bytes(24));
        $this->db->setSetting('cron_token', $token);
        return $token;
    }

    public function verifyCronToken(string $candidate): bool
    {
        $expected = trim((string) $this->db->getSetting('cron_token', ''));
        if ($expected === '' || $candidate === '') {
            return false;
        }
        return hash_equals($expected, trim($candidate));
    }

    // =========================================================================
    // Internal Helpers
    // =========================================================================

    private function exportSafeSqliteSnapshot(string $destPath): void
    {
        if (is_file($destPath)) {
            @unlink($destPath);
        }
        $pdo = $this->db->pdo();
        try {
            $quoted = $pdo->quote($destPath);
            $pdo->exec("VACUUM INTO {$quoted}");
            if (is_file($destPath) && filesize($destPath) > 0) {
                return;
            }
        } catch (\Throwable) {
        }

        // Fallback if SQLite build is older than 3.27
        $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
        if (!@copy($this->config->dbPath, $destPath)) {
            throw new RuntimeException('کپی ایمن از پایگاه داده انجام نشد.');
        }
    }

    private function pruneOldArchives(): void
    {
        $all = $this->listBackups();
        if (count($all) <= self::MAX_ARCHIVES) {
            return;
        }
        $dir = $this->archivesDir();
        foreach (array_slice($all, self::MAX_ARCHIVES) as $old) {
            $abs = $dir . DIRECTORY_SEPARATOR . (string) $old['filename'];
            if (is_file($abs)) {
                @unlink($abs);
            }
        }
    }

    private function purgeExpiredDownloadTokens(): void
    {
        try {
            $rows = $this->db->pdo()->query("SELECT key, value FROM settings WHERE key LIKE 'backup_dl_%'")->fetchAll(PDO::FETCH_ASSOC);
            $now = time();
            $del = $this->db->pdo()->prepare('DELETE FROM settings WHERE key = :k');
            foreach ($rows as $r) {
                $decoded = json_decode((string) ($r['value'] ?? '{}'), true);
                if (!is_array($decoded) || (int) ($decoded['expires'] ?? 0) < $now) {
                    $del->execute([':k' => $r['key']]);
                }
            }
        } catch (\Throwable) {
        }
    }
}
