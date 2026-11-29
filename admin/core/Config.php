<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

// ============================================================================
// StorageResolver
// ============================================================================

/**
 * Resolves the sensitive data directory automatically:
 * 1) Prefers ../ndt-data outside public_html when writable/creatable.
 * 2) Falls back to admin/storage (protected by .htaccess Deny) if parent is restricted.
 */
final class StorageResolver
{
    /**
     * @return array{
     *   path: string,
     *   is_external: bool,
     *   is_writable: bool,
     *   external_candidate: string,
     *   fallback_candidate: string,
     *   reason: string
     * }
     */
    public static function resolve(string $siteRoot, string $adminRoot): array
    {
        $parentDir = dirname($siteRoot);
        $externalCandidate = $parentDir . DIRECTORY_SEPARATOR . 'ndt-data';
        $fallbackCandidate = $adminRoot . DIRECTORY_SEPARATOR . 'storage';

        $selected = $fallbackCandidate;
        $isExternal = false;
        $reason = 'fallback_used';

        if (
            @is_dir($externalCandidate) &&
            (@is_file($externalCandidate . DIRECTORY_SEPARATOR . 'setup.lock') ||
             @is_file($externalCandidate . DIRECTORY_SEPARATOR . 'ndt_admin.sqlite'))
        ) {
            if (@is_writable($externalCandidate)) {
                $selected = $externalCandidate;
                $isExternal = true;
                $reason = 'existing_external';
            }
        } elseif (@is_dir($externalCandidate)) {
            if (@is_writable($externalCandidate)) {
                $selected = $externalCandidate;
                $isExternal = true;
                $reason = 'writable_external_dir';
            }
        } elseif (@is_writable($parentDir)) {
            if (@mkdir($externalCandidate, 0750, true) || @is_dir($externalCandidate)) {
                @chmod($externalCandidate, 0750);
                if (@is_writable($externalCandidate)) {
                    $selected = $externalCandidate;
                    $isExternal = true;
                    $reason = 'created_external_dir';
                }
            }
        }

        if (!$isExternal) {
            if (!is_dir($fallbackCandidate)) {
                @mkdir($fallbackCandidate, 0750, true);
            }
            $reason = @is_dir($externalCandidate) || @is_writable($parentDir)
                ? 'external_not_writable_fallback'
                : 'open_basedir_or_parent_unwritable_fallback';
        }

        self::ensureSubdirs($selected);

        return [
            'path' => $selected,
            'is_external' => $isExternal,
            'is_writable' => @is_dir($selected) && @is_writable($selected),
            'external_candidate' => $externalCandidate,
            'fallback_candidate' => $fallbackCandidate,
            'reason' => $reason,
        ];
    }

    private static function ensureSubdirs(string $basePath): void
    {
        foreach (['backups', 'logs', 'locks', 'snapshots'] as $sub) {
            $dir = $basePath . DIRECTORY_SEPARATOR . $sub;
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
        }
    }
}

// ============================================================================
// Config
// ============================================================================

/**
 * Runtime configuration container with zero hardcoded credentials.
 */
final class Config
{
    public const APP_NAME = 'پنل مدیریت نوین درب تهران';
    public const APP_VERSION = '5.0.0';
    public const DEFAULT_TIMEZONE = 'Asia/Tehran';
    public const MAX_BACKUPS = 30;
    public const MAX_SNAPSHOTS = 30;
    public const COOKIE_NAME = 'ndt_admin_device';
    public const COOKIE_MAX_AGE_SECONDS = 400 * 86400; // Browser upper limit (400 days)
    public const RESET_TOKEN_FILENAME = 'reset-password.token';
    public const RESET_TOKEN_MAX_AGE = 3600; // 1 hour

    public readonly string $siteRoot;
    public readonly string $adminRoot;
    public readonly string $viewsPath;
    public readonly string $storagePath;
    public readonly bool $storageIsExternal;
    public readonly bool $storageIsWritable;
    public readonly string $storageReason;
    public readonly string $externalCandidate;
    public readonly string $fallbackCandidate;
    public readonly string $dbPath;
    public readonly string $backupsPath;
    public readonly string $snapshotsPath;
    public readonly string $logsPath;
    public readonly string $locksPath;
    public readonly string $lockFilePath;
    public readonly string $resetTokenPath;
    public readonly string $adminBaseUrl;
    public readonly string $siteBaseUrlPath;

    /** @var array<int, string> */
    public readonly array $writableSiteFiles;

    public function __construct()
    {
        $this->adminRoot = dirname(__DIR__);
        $this->siteRoot = dirname($this->adminRoot);
        $this->viewsPath = $this->adminRoot . DIRECTORY_SEPARATOR . 'views';

        $storage = StorageResolver::resolve($this->siteRoot, $this->adminRoot);
        $this->storagePath = $storage['path'];
        $this->storageIsExternal = $storage['is_external'];
        $this->storageIsWritable = $storage['is_writable'];
        $this->storageReason = $storage['reason'];
        $this->externalCandidate = $storage['external_candidate'];
        $this->fallbackCandidate = $storage['fallback_candidate'];

        $this->dbPath = $this->storagePath . DIRECTORY_SEPARATOR . 'ndt_admin.sqlite';
        $this->backupsPath = $this->storagePath . DIRECTORY_SEPARATOR . 'backups';
        $this->snapshotsPath = $this->storagePath . DIRECTORY_SEPARATOR . 'snapshots';
        $this->logsPath = $this->storagePath . DIRECTORY_SEPARATOR . 'logs';
        $this->locksPath = $this->storagePath . DIRECTORY_SEPARATOR . 'locks';
        $this->lockFilePath = $this->storagePath . DIRECTORY_SEPARATOR . 'setup.lock';
        $this->resetTokenPath = $this->storagePath . DIRECTORY_SEPARATOR . self::RESET_TOKEN_FILENAME;

        // Detect admin URL prefix reliably (works for /admin or nested subfolder installs)
        $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/admin/index.php');
        $dir = str_replace('\\', '/', dirname($scriptName));
        if ($dir === '/' || $dir === '.' || $dir === '') {
            $dir = '/admin';
        }
        $this->adminBaseUrl = rtrim($dir, '/');
        $siteDir = str_replace('\\', '/', dirname($this->adminBaseUrl));
        $this->siteBaseUrlPath = ($siteDir === '/' || $siteDir === '.') ? '' : rtrim($siteDir, '/');

        // SafeWriter strict allowlist for public site files (Phases 1-5)
        $this->writableSiteFiles = [
            'sitemap.xml',
            'robots.txt',
            '.htaccess',
            'index.html',
            'en/index.html',
            'products.html',
            'articles.html',
            'contact.html',
            '404.html',
            'site.webmanifest',
            'llms.txt',
            'llms-full.txt',
            'src/chrome.js',
            'src/products.js',
            'src/gallery.js',
            'src/ui.js',
            'src/contact.js',
            'src/splash.js',
            'src/hero-arc.js',
        ];
    }

    public function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
            return true;
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
            return true;
        }
        return false;
    }

    public function clientIp(): string
    {
        // Only trust REMOTE_ADDR directly to avoid header spoofing in rate-limits
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    public function userAgent(): string
    {
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        return mb_substr(trim($ua), 0, 500, 'UTF-8');
    }

    public function isSetupLocked(): bool
    {
        return is_file($this->lockFilePath);
    }

    public function cookiePath(): string
    {
        return $this->adminBaseUrl . '/';
    }

    public function isWritableSitePath(string $relativePath): bool
    {
        if (in_array($relativePath, $this->writableSiteFiles, true)) {
            return true;
        }
        if (preg_match('/^sitemap-\d+\.xml$/', $relativePath)) {
            return true;
        }
        if (preg_match('/^[a-f0-9]{32}\.txt$/', $relativePath)) {
            return true;
        }
        if (preg_match('/^products\/[a-z][a-z0-9-]{1,40}\.html$/', $relativePath)) {
            return true;
        }
        if (preg_match('/^articles\/[a-z][a-z0-9-]{1,80}\.html$/', $relativePath)) {
            return true;
        }
        if (preg_match('/^assets\/projects-images\/[a-zA-Z0-9._-]+$/', $relativePath)) {
            return true;
        }
        return false;
    }
}
