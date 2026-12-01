<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use RuntimeException;

/**
 * Media Library service managing images under assets/projects-images/.
 * Enforces strict MIME/extension/dimension validation, optional GD resize + WebP,
 * cross-product usage checks, and SafeWriter storage.
 */
final class Media
{
    public const MAX_UPLOAD_BYTES = 8 * 1024 * 1024; // 8 MB
    public const MAX_WIDTH = 1920;

    private const ALLOWED_MIME_EXT = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];

    public function __construct(
        private readonly Config $config,
        private readonly Database $db,
        private readonly SafeWriter $writer,
        private readonly Logger $logger
    ) {
    }

    /**
     * Directory path on disk containing product images.
     */
    public function dirPath(): string
    {
        return $this->config->siteRoot . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'projects-images';
    }

    /**
     * Check whether GD extension supports resize/WebP.
     *
     * @return array{gd: bool, webp: bool, jpeg: bool, png: bool}
     */
    public function capabilities(): array
    {
        $gd = extension_loaded('gd');
        return [
            'gd' => $gd,
            'webp' => $gd && function_exists('imagewebp'),
            'jpeg' => $gd && function_exists('imagecreatefromjpeg') && function_exists('imagejpeg'),
            'png' => $gd && function_exists('imagecreatefrompng') && function_exists('imagepng'),
        ];
    }

    /**
     * Sync disk files in assets/projects-images/ into SQLite media table.
     *
     * @return int Number of files synced
     */
    public function syncFromDisk(): int
    {
        $dir = $this->dirPath();
        if (!is_dir($dir)) {
            return 0;
        }

        $entries = @scandir($dir);
        if (!is_array($entries)) {
            return 0;
        }

        $pdo = $this->db->pdo();
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $seen = [];

        $upsert = $pdo->prepare(
            'INSERT INTO media (filename, rel_path, mime, size_bytes, width, height, webp_filename, default_alt, created_at)
             VALUES (:filename, :rel_path, :mime, :size_bytes, :width, :height, :webp_filename, :default_alt, :created_at)
             ON CONFLICT(filename) DO UPDATE SET
               rel_path = excluded.rel_path,
               mime = excluded.mime,
               size_bytes = excluded.size_bytes,
               width = excluded.width,
               height = excluded.height,
               webp_filename = COALESCE(media.webp_filename, excluded.webp_filename)'
        );

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '.')) {
                continue;
            }
            $abs = $dir . DIRECTORY_SEPARATOR . $entry;
            if (!is_file($abs) || is_link($abs)) {
                continue;
            }
            $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                continue;
            }
            $info = @getimagesize($abs);
            $mime = is_array($info) && !empty($info['mime']) ? (string) $info['mime'] : ('image/' . ($ext === 'jpg' ? 'jpeg' : $ext));
            $width = is_array($info) ? (int) ($info[0] ?? 0) : 0;
            $height = is_array($info) ? (int) ($info[1] ?? 0) : 0;

            $baseName = pathinfo($entry, PATHINFO_FILENAME);
            $webpCandidate = $baseName . '.webp';
            $hasWebpSibling = $ext !== 'webp' && is_file($dir . DIRECTORY_SEPARATOR . $webpCandidate) ? $webpCandidate : null;

            $seen[] = $entry;
            $upsert->execute([
                ':filename' => $entry,
                ':rel_path' => 'assets/projects-images/' . $entry,
                ':mime' => $mime,
                ':size_bytes' => (int) (@filesize($abs) ?: 0),
                ':width' => $width,
                ':height' => $height,
                ':webp_filename' => $hasWebpSibling,
                ':default_alt' => '',
                ':created_at' => $now,
            ]);
        }

        if ($seen === []) {
            $pdo->exec('DELETE FROM media');
        } else {
            $placeholders = implode(',', array_fill(0, count($seen), '?'));
            $del = $pdo->prepare("DELETE FROM media WHERE filename NOT IN ($placeholders)");
            $del->execute($seen);
        }

        return count($seen);
    }

    /**
     * List all media records enriched with product and article usage map.
     *
     * @param array<int, array<string, mixed>> $products
     * @param array<int, array<string, mixed>> $articles
     * @return array<int, array<string, mixed>>
     */
    public function allWithUsage(array $products, array $articles = []): array
    {
        $this->syncFromDisk();
        $usage = $this->computeUsageMap($products, $articles);

        $rows = $this->db->pdo()->query('SELECT * FROM media ORDER BY created_at DESC, filename ASC')->fetchAll();
        foreach ($rows as &$row) {
            $fn = (string) $row['filename'];
            $row['used_by'] = $usage[$fn] ?? [];
            $row['usage_count'] = count($row['used_by']);
        }
        unset($row);

        return $rows;
    }

    /**
     * Map filename => list of ['type' => 'product'|'article', 'slug' => ..., 'title' => ..., 'role' => ...].
     *
     * @param array<int, array<string, mixed>> $products
     * @param array<int, array<string, mixed>> $articles
     * @return array<string, array<int, array{type: string, slug: string, title: string, role: string}>>
     */
    public function computeUsageMap(array $products, array $articles = []): array
    {
        $map = [];
        $add = static function (string $filename, string $type, string $slug, string $title, string $role) use (&$map): void {
            $fn = basename(trim($filename));
            if ($fn === '') {
                return;
            }
            $map[$fn][] = ['type' => $type, 'slug' => $slug, 'title' => $title, 'role' => $role];
        };

        foreach ($products as $product) {
            $slug = (string) ($product['slug'] ?? '');
            $title = (string) ($product['title'] ?? $slug);
            $data = is_array($product['data'] ?? null) ? $product['data'] : [];

            if (!empty($data['cover_image'])) {
                $add((string) $data['cover_image'], 'product', $slug, $title, 'تصویر شاخص محصول');
            }
            if (!empty($data['chrome_nav_img'])) {
                $add((string) $data['chrome_nav_img'], 'product', $slug, $title, 'تصویر منوی کشویی');
            }
            if (!empty($data['seo']['og_image'])) {
                $add((string) $data['seo']['og_image'], 'product', $slug, $title, 'تصویر سئو محصول');
            }
            foreach ((array) ($data['images_fa'] ?? []) as $img) {
                if (!empty($img['src'])) {
                    $add((string) $img['src'], 'product', $slug, $title, 'گالری فارسی');
                }
            }
            foreach ((array) ($data['en']['images'] ?? []) as $img) {
                if (!empty($img['src'])) {
                    $add((string) $img['src'], 'product', $slug, $title, 'گالری انگلیسی');
                }
            }
        }

        foreach ($articles as $article) {
            $slug = (string) ($article['slug'] ?? '');
            $title = (string) ($article['title'] ?? $slug);
            $data = is_array($article['draft_data'] ?? null)
                ? $article['draft_data']
                : (is_array($article['data'] ?? null) ? $article['data'] : []);

            if (!empty($data['cover_image'])) {
                $add((string) $data['cover_image'], 'article', $slug, $title, 'تصویر کاور مقاله');
            }
            if (!empty($data['seo']['og_image'])) {
                $add((string) $data['seo']['og_image'], 'article', $slug, $title, 'تصویر سئو مقاله');
            }
            foreach ((array) ($data['blocks'] ?? []) as $block) {
                if (!is_array($block)) {
                    continue;
                }
                if (($block['type'] ?? '') === 'image' && !empty($block['src'])) {
                    $add((string) $block['src'], 'article', $slug, $title, 'تصویر متن مقاله');
                } elseif (($block['type'] ?? '') === 'gallery') {
                    foreach ((array) ($block['items'] ?? []) as $gItem) {
                        if (is_array($gItem) && !empty($gItem['src'])) {
                            $add((string) $gItem['src'], 'article', $slug, $title, 'گالری متن مقاله');
                        }
                    }
                }
            }
        }

        // Deduplicate entries per filename + type:slug
        foreach ($map as $fn => $refs) {
            $seenKey = [];
            $unique = [];
            foreach ($refs as $ref) {
                $k = $ref['type'] . ':' . $ref['slug'];
                if (!isset($seenKey[$k])) {
                    $seenKey[$k] = $ref;
                    $unique[] = $ref;
                } elseif (!str_contains($seenKey[$k]['role'], $ref['role'])) {
                    foreach ($unique as &$u) {
                        if (($u['type'] . ':' . $u['slug']) === $k) {
                            $u['role'] .= '، ' . $ref['role'];
                        }
                    }
                    unset($u);
                }
            }
            $map[$fn] = $unique;
        }

        return $map;
    }

    /**
     * Validate and store an uploaded product image safely.
     *
     * @param array<string, mixed> $file $_FILES['image']
     * @return array{ok: bool, filename?: string, webp_filename?: ?string, width?: int, height?: int, warnings?: array<int, string>, error?: string}
     */
    public function upload(
        array $file,
        string $defaultAlt,
        string $baseSlugHint = '',
        bool $autoResize = true,
        bool $makeWebp = false
    ): array {
        $errCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errCode !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => $this->uploadErrorMessage($errCode)];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $origName = (string) ($file['name'] ?? '');
        $size = (int) ($file['size'] ?? 0);

        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['ok' => false, 'error' => 'فایل آپلودشده معتبر نیست.'];
        }
        if ($size <= 0 || $size > self::MAX_UPLOAD_BYTES) {
            return ['ok' => false, 'error' => 'حجم تصویر باید بیشتر از ۰ و حداکثر ۸ مگابایت باشد.'];
        }

        $alt = trim($defaultAlt);
        if (mb_strlen($alt, 'UTF-8') < 3) {
            return ['ok' => false, 'error' => 'متن جایگزین تصویر (Alt) برای دسترس‌پذیری و سئو الزامی است.'];
        }

        // Strict blocklist against dangerous extensions
        if (preg_match('/\.(php\d*|phtml|phar|svg|html?|js|exe|sh|cgi|pl|htaccess)$/i', $origName)) {
            return ['ok' => false, 'error' => 'پسوند فایل مجاز نیست. فقط JPG، PNG و WebP پذیرفته می‌شود.'];
        }

        $mime = $this->detectMime($tmpPath);
        if (!isset(self::ALLOWED_MIME_EXT[$mime])) {
            return ['ok' => false, 'error' => 'فرمت واقعی فایل معتبر نیست. فقط تصاویر JPEG، PNG و WebP مجاز هستند.'];
        }

        $imgInfo = @getimagesize($tmpPath);
        if (!is_array($imgInfo) || empty($imgInfo[0]) || empty($imgInfo[1])) {
            return ['ok' => false, 'error' => 'فایل تصویر خراب است یا ابعاد آن قابل تشخیص نیست.'];
        }

        $width = (int) $imgInfo[0];
        $height = (int) $imgInfo[1];
        if ($width < 120 || $height < 120 || $width > 12000 || $height > 12000) {
            return ['ok' => false, 'error' => 'ابعاد تصویر باید بین ۱۲۰ تا ۱۲۰۰۰ پیکسل باشد.'];
        }

        $ext = self::ALLOWED_MIME_EXT[$mime];
        $stem = $this->sanitizeFileStem($baseSlugHint !== '' ? $baseSlugHint : pathinfo($origName, PATHINFO_FILENAME));
        $filename = $this->uniqueFilename($stem, $ext);

        $rawBytes = @file_get_contents($tmpPath);
        if ($rawBytes === false || $rawBytes === '') {
            return ['ok' => false, 'error' => 'خواندن محتوای تصویر ممکن نشد.'];
        }

        $warnings = [];
        $webpFilename = null;
        $caps = $this->capabilities();

        if (($autoResize || $makeWebp) && $caps['gd']) {
            $processed = $this->processWithGd($tmpPath, $mime, $width, $height, $autoResize, $makeWebp, $stem);
            if ($processed['bytes'] !== null) {
                $rawBytes = $processed['bytes'];
                $width = $processed['width'];
                $height = $processed['height'];
            }
            if ($processed['webp_bytes'] !== null && $ext !== 'webp') {
                $webpFilename = $this->uniqueFilename(pathinfo($filename, PATHINFO_FILENAME), 'webp');
                $this->writer->writeSiteFile('assets/projects-images/' . $webpFilename, $processed['webp_bytes']);
            }
            if ($processed['warning'] !== null) {
                $warnings[] = $processed['warning'];
            }
        } elseif (($autoResize && $width > self::MAX_WIDTH) || $makeWebp) {
            $warnings[] = 'افزونهٔ GD روی PHP فعال نیست؛ تصویر با ابعاد و فرمت اصلی ذخیره شد.';
        }

        $relPath = 'assets/projects-images/' . $filename;
        $this->writer->writeSiteFile($relPath, $rawBytes);

        $now = gmdate('Y-m-d\TH:i:s\Z');
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO media (filename, rel_path, mime, size_bytes, width, height, webp_filename, default_alt, created_at)
             VALUES (:filename, :rel_path, :mime, :size_bytes, :width, :height, :webp_filename, :default_alt, :created_at)
             ON CONFLICT(filename) DO UPDATE SET
               mime = excluded.mime,
               size_bytes = excluded.size_bytes,
               width = excluded.width,
               height = excluded.height,
               webp_filename = excluded.webp_filename,
               default_alt = excluded.default_alt'
        );
        $stmt->execute([
            ':filename' => $filename,
            ':rel_path' => $relPath,
            ':mime' => $mime,
            ':size_bytes' => strlen($rawBytes),
            ':width' => $width,
            ':height' => $height,
            ':webp_filename' => $webpFilename,
            ':default_alt' => $alt,
            ':created_at' => $now,
        ]);

        $this->logger->info('media', 'Product image uploaded', [
            'filename' => $filename,
            'webp' => $webpFilename,
            'width' => $width,
            'height' => $height,
        ]);

        return [
            'ok' => true,
            'filename' => $filename,
            'url' => '../assets/projects-images/' . rawurlencode($filename),
            'webp_filename' => $webpFilename,
            'width' => $width,
            'height' => $height,
            'warnings' => $warnings,
        ];
    }

    /**
     * Delete an unused media file via SafeWriter (creates backup first).
     *
     * @param array<int, array<string, mixed>> $products
     * @param array<int, array<string, mixed>> $articles
     * @return array{ok: bool, error?: string}
     */
    public function deleteUnused(string $filename, array $products, array $articles = []): array
    {
        $clean = basename(trim($filename));
        if ($clean === '' || !preg_match('/^[a-zA-Z0-9._-]+$/', $clean)) {
            return ['ok' => false, 'error' => 'نام فایل نامعتبر است.'];
        }

        $usage = $this->computeUsageMap($products, $articles);
        if (!empty($usage[$clean])) {
            $titles = array_column($usage[$clean], 'title');
            return ['ok' => false, 'error' => 'این تصویر در محصول/مقالهٔ مقابل استفاده شده و قابل حذف نیست: ' . implode('، ', $titles)];
        }

        $rel = 'assets/projects-images/' . $clean;
        $this->writer->deleteSiteFile($rel);

        $stmt = $this->db->pdo()->prepare('DELETE FROM media WHERE filename = :filename');
        $stmt->execute([':filename' => $clean]);

        return ['ok' => true];
    }

    /**
     * Clean up multiple unused files safely.
     *
     * @param array<int, string> $filenames
     * @param array<int, array<string, mixed>> $products
     * @param array<int, array<string, mixed>> $articles
     * @return array{deleted: int, skipped: array<int, string>}
     */
    public function pruneOrphans(array $filenames, array $products, array $articles = []): array
    {
        $deleted = 0;
        $skipped = [];
        foreach ($filenames as $fn) {
            $res = $this->deleteUnused((string) $fn, $products, $articles);
            if ($res['ok']) {
                $deleted++;
            } else {
                $skipped[] = $fn;
            }
        }
        return ['deleted' => $deleted, 'skipped' => $skipped];
    }

    private function detectMime(string $filePath): string
    {
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = (string) @finfo_file($finfo, $filePath);
                finfo_close($finfo);
                if ($detected !== '') {
                    return strtolower(trim($detected));
                }
            }
        }
        $info = @getimagesize($filePath);
        return is_array($info) && !empty($info['mime']) ? strtolower((string) $info['mime']) : '';
    }

    private function sanitizeFileStem(string $raw): string
    {
        $slug = strtolower(trim($raw));
        $slug = preg_replace('/[^a-z0-9_-]+/', '-', $slug) ?? '';
        $slug = trim($slug, '-_');
        if ($slug === '' || strlen($slug) < 2) {
            $slug = 'product-' . gmdate('Ymd-His');
        }
        return substr($slug, 0, 48);
    }

    private function uniqueFilename(string $stem, string $ext): string
    {
        $dir = $this->dirPath();
        $candidate = $stem . '.' . $ext;
        if (!file_exists($dir . DIRECTORY_SEPARATOR . $candidate)) {
            return $candidate;
        }
        for ($i = 2; $i <= 999; $i++) {
            $candidate = $stem . '-' . $i . '.' . $ext;
            if (!file_exists($dir . DIRECTORY_SEPARATOR . $candidate)) {
                return $candidate;
            }
        }
        return $stem . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
    }

    /**
     * @return array{bytes: ?string, webp_bytes: ?string, width: int, height: int, warning: ?string}
     */
    private function processWithGd(
        string $tmpPath,
        string $mime,
        int $width,
        int $height,
        bool $autoResize,
        bool $makeWebp,
        string $stem
    ): array {
        $srcImg = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmpPath),
            'image/png'  => @imagecreatefrompng($tmpPath),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpPath) : false,
            default => false,
        };
        if (!$srcImg) {
            return ['bytes' => null, 'webp_bytes' => null, 'width' => $width, 'height' => $height, 'warning' => 'پردازش تصویر با GD ناموفق بود؛ فایل اصلی ذخیره شد.'];
        }

        $targetImg = $srcImg;
        $newWidth = $width;
        $newHeight = $height;
        $resized = false;

        if ($autoResize && $width > self::MAX_WIDTH) {
            $newWidth = self::MAX_WIDTH;
            $newHeight = max(1, (int) round(($height / $width) * $newWidth));
            $dst = imagecreatetruecolor($newWidth, $newHeight);
            if ($dst) {
                if ($mime === 'image/png' || $mime === 'image/webp') {
                    imagealphablending($dst, false);
                    imagesavealpha($dst, true);
                    $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                    imagefilledrectangle($dst, 0, 0, $newWidth, $newHeight, $transparent);
                }
                imagecopyresampled($dst, $srcImg, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                imagedestroy($srcImg);
                $targetImg = $dst;
                $resized = true;
            }
        }

        $mainBytes = null;
        if ($resized) {
            ob_start();
            $ok = match ($mime) {
                'image/jpeg' => @imagejpeg($targetImg, null, 86),
                'image/png'  => @imagepng($targetImg, null, 6),
                'image/webp' => function_exists('imagewebp') ? @imagewebp($targetImg, null, 84) : false,
                default => false,
            };
            $buf = ob_get_clean();
            if ($ok && is_string($buf) && $buf !== '' && is_array(@getimagesizefromstring($buf))) {
                $mainBytes = $buf;
            }
        }

        $webpBytes = null;
        $warning = null;
        if ($makeWebp && $mime !== 'image/webp') {
            if (function_exists('imagewebp')) {
                ob_start();
                $ok = @imagewebp($targetImg, null, 84);
                $buf = ob_get_clean();
                if ($ok && is_string($buf) && $buf !== '' && is_array(@getimagesizefromstring($buf))) {
                    $webpBytes = $buf;
                }
            } else {
                $warning = 'تبدیل به WebP روی این سرور در دسترس نیست.';
            }
        }

        imagedestroy($targetImg);
        unset($stem);

        return [
            'bytes' => $mainBytes,
            'webp_bytes' => $webpBytes,
            'width' => $newWidth,
            'height' => $newHeight,
            'warning' => $warning,
        ];
    }

    private function uploadErrorMessage(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'حجم فایل از حد مجاز سرور یا فرم بیشتر است.',
            UPLOAD_ERR_PARTIAL => 'فایل به صورت ناقص آپلود شد. لطفاً دوباره تلاش کنید.',
            UPLOAD_ERR_NO_FILE => 'هیچ فایلی انتخاب نشده است.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'خطای دسترسی موقت سرور هنگام آپلود.',
            default => 'خطای نامشخص هنگام آپلود تصویر.',
        };
    }
}
