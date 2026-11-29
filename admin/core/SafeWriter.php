<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use RuntimeException;

/**
 * Atomic, locked, backup-rotated file writer for public site files.
 * Enforces strict path traversal protection and site allowlist.
 */
final class SafeWriter
{
    public function __construct(
        private readonly Config $config,
        private readonly Logger $logger
    ) {
    }

    /**
     * Write content safely to a site-root relative path (e.g., 'sitemap.xml', 'robots.txt').
     *
     * @return array{path: string, bytes: int, backup: ?string}
     */
    public function writeSiteFile(string $relativePath, string $content): array
    {
        $normalized = $this->normalizeRelativePath($relativePath);

        if (!$this->config->isWritableSitePath($normalized)) {
            throw new RuntimeException('مسیر در فهرست مجاز SafeWriter نیست: ' . $normalized);
        }

        $siteRootReal = realpath($this->config->siteRoot);
        if ($siteRootReal === false) {
            throw new RuntimeException('مسیر ریشهٔ سایت قابل تشخیص نیست.');
        }

        $targetPath = $siteRootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
        $targetDir = dirname($targetPath);

        if (!is_dir($targetDir)) {
            if (!@mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
                throw new RuntimeException('ساخت پوشهٔ مقصد ممکن نشد: ' . $normalized);
            }
        }
        @chmod($targetDir, 0755);

        $targetDirReal = realpath($targetDir);
        if ($targetDirReal === false || !$this->isWithinRoot($targetDirReal, $siteRootReal)) {
            throw new RuntimeException('مسیر مقصد خارج از ریشهٔ مجاز سایت است.');
        }

        if (is_link($targetPath)) {
            throw new RuntimeException('نوشتن روی symlink مجاز نیست.');
        }

        if (file_exists($targetPath)) {
            $targetReal = realpath($targetPath);
            if ($targetReal === false || !$this->isWithinRoot($targetReal, $siteRootReal)) {
                throw new RuntimeException('فایل مقصد خارج از ریشهٔ سایت است.');
            }
        }

        if (!is_dir($this->config->locksPath)) {
            @mkdir($this->config->locksPath, 0750, true);
        }

        $lockPath = $this->config->locksPath . DIRECTORY_SEPARATOR . sha1($normalized) . '.lock';
        $lockFp = @fopen($lockPath, 'c');
        if ($lockFp === false) {
            throw new RuntimeException('امکان باز کردن فایل قفل وجود ندارد.');
        }

        try {
            if (!flock($lockFp, LOCK_EX)) {
                throw new RuntimeException('گرفتن قفل انحصاری فایل ناموفق بود.');
            }

            $backupFile = null;
            if (is_file($targetPath)) {
                $backupFile = $this->createBackup($normalized, $targetPath);
            }

            $tmpName = '.' . basename($targetPath) . '.tmp.' . bin2hex(random_bytes(6));
            $tmpPath = $targetDirReal . DIRECTORY_SEPARATOR . $tmpName;

            $fp = @fopen($tmpPath, 'wb');
            if ($fp === false) {
                throw new RuntimeException('ساخت فایل موقت برای نوشتن اتمیک ناموفق بود.');
            }

            $totalBytes = strlen($content);
            $written = 0;
            while ($written < $totalBytes) {
                $chunk = fwrite($fp, substr($content, $written));
                if ($chunk === false || $chunk === 0) {
                    fclose($fp);
                    @unlink($tmpPath);
                    throw new RuntimeException('نوشتن کامل محتوا روی دیسک با خطا مواجه شد.');
                }
                $written += $chunk;
            }
            fflush($fp);
            fclose($fp);

            @chmod($tmpPath, 0644);

            if (!@rename($tmpPath, $targetPath)) {
                @unlink($tmpPath);
                throw new RuntimeException('جایگزینی اتمیک فایل ناموفق بود. دسترسی نوشتن مسیر را بررسی کنید.');
            }

            @chmod($targetPath, 0644);
            $this->logger->info('safe_writer', 'Atomic write succeeded', [
                'path' => $normalized,
                'bytes' => $totalBytes,
                'backup' => $backupFile ? basename($backupFile) : null,
            ]);

            return [
                'path' => $normalized,
                'bytes' => $totalBytes,
                'backup' => $backupFile,
            ];
        } finally {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
    }

    /**
     * Delete a public site file safely within writable allowlist after creating a backup copy.
     */
    public function deleteSiteFile(string $relativePath): ?string
    {
        $normalized = $this->normalizeRelativePath($relativePath);
        if (!$this->config->isWritableSitePath($normalized)) {
            throw new RuntimeException('حذف این مسیر مجاز نیست: ' . $normalized);
        }
        $siteRootReal = realpath($this->config->siteRoot);
        if ($siteRootReal === false) {
            throw new RuntimeException('مسیر ریشهٔ سایت قابل تشخیص نیست.');
        }
        $targetPath = $siteRootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
        if (!file_exists($targetPath)) {
            return null;
        }
        if (is_link($targetPath)) {
            throw new RuntimeException('حذف symlink مجاز نیست.');
        }
        $targetReal = realpath($targetPath);
        if ($targetReal === false || !$this->isWithinRoot($targetReal, $siteRootReal)) {
            throw new RuntimeException('فایل مقصد خارج از ریشهٔ سایت است.');
        }

        if (!is_dir($this->config->locksPath)) {
            @mkdir($this->config->locksPath, 0750, true);
        }
        $lockPath = $this->config->locksPath . DIRECTORY_SEPARATOR . sha1($normalized) . '.lock';
        $lockFp = @fopen($lockPath, 'c');
        if ($lockFp === false) {
            throw new RuntimeException('امکان باز کردن فایل قفل وجود ندارد.');
        }
        try {
            if (!flock($lockFp, LOCK_EX)) {
                throw new RuntimeException('گرفتن قفل انحصاری فایل ناموفق بود.');
            }
            $backup = is_file($targetReal) ? $this->createBackup($normalized, $targetReal) : null;
            if (is_file($targetReal) && !@unlink($targetReal)) {
                throw new RuntimeException('حذف فایل ناموفق بود: ' . $normalized);
            }
            $this->logger->info('safe_writer', 'Safe delete succeeded', [
                'path' => $normalized,
                'backup' => $backup ? basename($backup) : null,
            ]);
            return $backup;
        } finally {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
    }

    /**
     * Read a public site file safely if it exists within site root.
     */
    public function readSiteFile(string $relativePath): ?string
    {
        $normalized = $this->normalizeRelativePath($relativePath);
        $siteRootReal = realpath($this->config->siteRoot);
        if ($siteRootReal === false) {
            return null;
        }
        $targetPath = $siteRootReal . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $normalized);
        if (!is_file($targetPath) || is_link($targetPath)) {
            return null;
        }
        $targetReal = realpath($targetPath);
        if ($targetReal === false || !$this->isWithinRoot($targetReal, $siteRootReal)) {
            return null;
        }
        $data = @file_get_contents($targetReal);
        return $data === false ? null : $data;
    }

    /**
     * List existing backups for a given site-relative file.
     *
     * @return array<int, array{name: string, size: int, mtime: int}>
     */
    public function listBackups(string $relativePath): array
    {
        $normalized = $this->normalizeRelativePath($relativePath);
        $dir = $this->backupDirFor($normalized);
        if (!is_dir($dir)) {
            return [];
        }
        $files = glob($dir . DIRECTORY_SEPARATOR . '*.bak') ?: [];
        usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));
        $result = [];
        foreach ($files as $file) {
            $result[] = [
                'name' => basename($file),
                'size' => (int) filesize($file),
                'mtime' => (int) filemtime($file),
            ];
        }
        return $result;
    }

    /**
     * Compute a line-by-line diff between old and new strings for UI preview.
     *
     * @return array<int, array{type: string, old_line: ?int, new_line: ?int, text: string}>
     */
    public static function computeDiff(string $oldText, string $newText): array
    {
        $oldLines = $oldText === '' ? [] : preg_split("/\r\n|\n|\r/", $oldText);
        $newLines = $newText === '' ? [] : preg_split("/\r\n|\n|\r/", $newText);

        $n = count($oldLines);
        $m = count($newLines);

        // Guard memory for very large files by falling back to simple summary diff
        if ($n * $m > 400000) {
            $diff = [];
            foreach ($oldLines as $idx => $line) {
                $diff[] = ['type' => 'del', 'old_line' => $idx + 1, 'new_line' => null, 'text' => $line];
            }
            foreach ($newLines as $idx => $line) {
                $diff[] = ['type' => 'add', 'old_line' => null, 'new_line' => $idx + 1, 'text' => $line];
            }
            return $diff;
        }

        // Classic LCS table
        $dp = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                if ($oldLines[$i] === $newLines[$j]) {
                    $dp[$i][$j] = $dp[$i + 1][$j + 1] + 1;
                } else {
                    $dp[$i][$j] = max($dp[$i + 1][$j], $dp[$i][$j + 1]);
                }
            }
        }

        $diff = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($oldLines[$i] === $newLines[$j]) {
                $diff[] = ['type' => 'equal', 'old_line' => $i + 1, 'new_line' => $j + 1, 'text' => $oldLines[$i]];
                $i++;
                $j++;
            } elseif ($dp[$i + 1][$j] >= $dp[$i][$j + 1]) {
                $diff[] = ['type' => 'del', 'old_line' => $i + 1, 'new_line' => null, 'text' => $oldLines[$i]];
                $i++;
            } else {
                $diff[] = ['type' => 'add', 'old_line' => null, 'new_line' => $j + 1, 'text' => $newLines[$j]];
                $j++;
            }
        }
        while ($i < $n) {
            $diff[] = ['type' => 'del', 'old_line' => $i + 1, 'new_line' => null, 'text' => $oldLines[$i]];
            $i++;
        }
        while ($j < $m) {
            $diff[] = ['type' => 'add', 'old_line' => null, 'new_line' => $j + 1, 'text' => $newLines[$j]];
            $j++;
        }

        return $diff;
    }

    private function createBackup(string $normalizedPath, string $targetPath): ?string
    {
        $backupDir = $this->backupDirFor($normalizedPath);
        if (!is_dir($backupDir)) {
            @mkdir($backupDir, 0750, true);
        }

        $backupName = gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.bak';
        $backupPath = $backupDir . DIRECTORY_SEPARATOR . $backupName;

        if (!@copy($targetPath, $backupPath)) {
            throw new RuntimeException('تهیهٔ نسخهٔ پشتیبان پیش از ذخیره ناموفق بود.');
        }
        @chmod($backupPath, 0640);

        // Rotate backups keeping newest Config::MAX_BACKUPS (30)
        $files = glob($backupDir . DIRECTORY_SEPARATOR . '*.bak') ?: [];
        if (count($files) > Config::MAX_BACKUPS) {
            usort($files, static fn (string $a, string $b): int => strcmp(basename($b), basename($a)));
            foreach (array_slice($files, Config::MAX_BACKUPS) as $old) {
                @unlink($old);
            }
        }

        return $backupPath;
    }

    private function backupDirFor(string $normalizedPath): string
    {
        $slug = str_replace('/', '__', $normalizedPath);
        return $this->config->backupsPath . DIRECTORY_SEPARATOR . $slug;
    }

    private function normalizeRelativePath(string $path): string
    {
        if (str_contains($path, "\0")) {
            throw new RuntimeException('مسیر نامعتبر است.');
        }
        $clean = str_replace('\\', '/', trim($path));
        $clean = ltrim($clean, '/');
        if ($clean === '' || str_contains($clean, '..')) {
            throw new RuntimeException('تلاش برای خروج از ریشهٔ سایت مسدود شد.');
        }
        $segments = explode('/', $clean);
        foreach ($segments as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..') {
                throw new RuntimeException('ساختار مسیر نامعتبر است.');
            }
        }
        return implode('/', $segments);
    }

    private function isWithinRoot(string $resolvedPath, string $resolvedRoot): bool
    {
        if ($resolvedPath === $resolvedRoot) {
            return true;
        }
        return str_starts_with($resolvedPath, rtrim($resolvedRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
    }
}
