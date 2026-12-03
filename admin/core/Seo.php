<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use DOMDocument;
use DOMXPath;

/**
 * Technical SEO, Unified @graph JSON-LD, Canonical/Hreflang/OG Sync,
 * Custom 301 Redirect Manager, Optional IndexNow, Site Quality Audit & GD Optimizer
 * (Phase 5: Layers B2 & B3).
 */
final class Seo
{
    public const LARGE_IMAGE_BYTES = 300 * 1024; // 300 KB threshold
    public const MAX_AUDIT_HTML_BYTES = 1024 * 1024;

    public function __construct(
        private readonly Config $config,
        private readonly Database $db,
        private readonly SafeWriter $writer,
        private readonly ProductStore $products,
        private readonly ArticleStore $articles,
        private readonly GlobalContent $globalContent,
        private readonly TextSlots $textSlots,
        private readonly Generator $generator,
        private readonly Media $media,
        private readonly Registry $registry,
        private readonly AuditLog $audit,
        private readonly Logger $logger
    ) {
    }

    // =========================================================================
    // Layer B2: Dependency-Composed SEO Plan (runs after Generator + Global + TextSlots)
    // =========================================================================

    /**
     * Build site-wide technical SEO updates layered cleanly over prior module buffers.
     *
     * @param array<string, string> $bufferOverrides
     * @return array{writes: array<string, string>, errors: array<int, string>, warnings: array<int, string>}
     */
    public function buildPlan(array $bufferOverrides = []): array
    {
        $writes = [];
        $errors = [];
        $warnings = [];

        $configuredBase = Validator::normalizeBaseUrl((string) $this->db->getSetting('base_url', ''));
        if ($configuredBase === '' || Validator::validateBaseUrl($configuredBase) !== null) {
            $configuredBase = Validator::detectRequestBaseUrl();
        }
        $hasValidBase = ($configuredBase !== '' && Validator::validateBaseUrl($configuredBase) === null);
        $baseUrl = $hasValidBase ? $configuredBase : 'https://YOUR-DOMAIN.com';
        $profile = $this->globalContent->getBusinessProfile();

        // 1. robots.txt (keep AI crawler Allow rules, enforce Disallow: /admin/, sync Sitemap URL)
        $robotsCur = $bufferOverrides['robots.txt'] ?? $this->writer->readSiteFile('robots.txt');
        if ($robotsCur !== null) {
            $robotsNext = $this->buildRobotsTxt($robotsCur, $baseUrl);
            if ($this->normalizeEol($robotsNext) !== $this->normalizeEol($robotsCur)) {
                $writes['robots.txt'] = $robotsNext;
            }
        }

        // 2. llms.txt & llms-full.txt domain normalization
        foreach (['llms.txt', 'llms-full.txt'] as $llmsFile) {
            $cur = $bufferOverrides[$llmsFile] ?? $this->writer->readSiteFile($llmsFile);
            if ($cur !== null && $hasValidBase) {
                $next = $this->replacePlaceholderBase($cur, $configuredBase);
                if ($this->normalizeEol($next) !== $this->normalizeEol($cur)) {
                    $writes[$llmsFile] = $next;
                }
            }
        }

        // 3. IndexNow key file when enabled
        if ($this->db->getSetting('indexnow_enabled', '0') === '1') {
            $key = $this->getIndexNowKey();
            if ($key !== '') {
                $keyFile = $key . '.txt';
                $curKeyFile = $bufferOverrides[$keyFile] ?? $this->writer->readSiteFile($keyFile);
                if ($curKeyFile !== $key . "\n") {
                    $writes[$keyFile] = $key . "\n";
                }
            }
        }

        // 4. Custom 301 Redirects region in root .htaccess (# NDT:region:seo_redirects:start/end)
        $issues = $this->detectRedirectIssues();
        foreach ($issues as $iss) {
            if (($iss['severity'] ?? 'warning') === 'critical') {
                $errors[] = (string) $iss['message'];
            } else {
                $warnings[] = (string) $iss['message'];
            }
        }

        $seoRedirects = $this->listSeoRedirects();
        $htCur = $bufferOverrides['.htaccess'] ?? $this->writer->readSiteFile('.htaccess');
        if ($seoRedirects !== [] || ($htCur !== null && str_contains($htCur, 'NDT:region:seo_redirects:start'))) {
            $htBody = $this->buildSeoRedirectBlock($seoRedirects);
            $htBase = $htCur ?? '';
            if ($htBase === '') {
                $htNext = "# NDT:region:seo_redirects:start\n" . $htBody . "\n# NDT:region:seo_redirects:end\n";
            } elseif (str_contains($htBase, 'NDT:region:seo_redirects:start')) {
                $htNext = $this->replaceMarkedRegion($htBase, 'seo_redirects', $htBody);
            } else {
                $htNext = rtrim($htBase) . "\n\n# NDT:region:seo_redirects:start\n" . $htBody . "\n# NDT:region:seo_redirects:end\n";
            }
            if ($this->normalizeEol($htNext) !== $this->normalizeEol($htBase)) {
                $writes['.htaccess'] = $htNext;
            }
        }

        // 5. HTML Pages: Canonical, Hreflang, OG/Twitter, Unified @graph JSON-LD, 404 noindex
        $htmlTargets = $this->textSlots->discoverEditableTargets(true);
        foreach ($htmlTargets as $relPath) {
            if (!str_ends_with($relPath, '.html')) {
                continue;
            }
            $raw = $bufferOverrides[$relPath] ?? $this->writer->readSiteFile($relPath);
            if ($raw === null || $raw === '' || $this->textSlots->isStarterStubHtml($raw)) {
                continue;
            }

            $next = $this->normalizeHtmlSeo($relPath, $raw, $baseUrl, $hasValidBase, $profile);
            if ($this->normalizeEol($next) !== $this->normalizeEol($raw)) {
                $writes[$relPath] = $next;
            }
        }

        if (!$hasValidBase) {
            $warnings[] = 'دامنهٔ اصلی سایت (base_url) در تنظیمات ثبت نشده است؛ نشانی‌های canonical و JSON-LD موقتاً روی YOUR-DOMAIN.com باقی می‌مانند.';
        }

        return [
            'writes' => $writes,
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    // =========================================================================
    // Redirect Manager (reason LIKE 'seo:%')
    // =========================================================================

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listSeoRedirects(): array
    {
        try {
            return $this->db->pdo()->query(
                "SELECT id, source_path, target_path, reason, created_at
                 FROM redirects
                 WHERE reason LIKE 'seo:%'
                 ORDER BY id DESC"
            )->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array{ok: bool, id?: int, error?: string}
     */
    public function addSeoRedirect(string $sourcePath, string $targetPath, string $note = ''): array
    {
        $src = $this->normalizeRedirectPath($sourcePath);
        $dst = $this->normalizeRedirectTarget($targetPath);

        if ($src === '' || str_starts_with($src, '/admin') || preg_match('/[\r\n\s"\'<>]/', $src)) {
            return ['ok' => false, 'error' => 'مسیر مبدأ معتبر نیست (باید با / شروع شود و مجاز به /admin نباشد).'];
        }
        if ($dst === '' || preg_match('/[\r\n\s"\'<>]/', $dst)) {
            return ['ok' => false, 'error' => 'مسیر مقصد معتبر نیست.'];
        }
        if ($src === $dst) {
            return ['ok' => false, 'error' => 'مسیر مبدأ و مقصد نمی‌توانند یکسان باشند (حلقهٔ ریدایرکت).'];
        }

        // Check duplicate or chain with existing redirects
        $existing = $this->db->pdo()->query('SELECT id, source_path, target_path FROM redirects')->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($existing as $ex) {
            if ((string) $ex['source_path'] === $src) {
                return ['ok' => false, 'error' => "برای مسیر {$src} قبلاً ریدایرکت ثبت شده است."];
            }
            if ((string) $ex['source_path'] === $dst && (string) $ex['target_path'] === $src) {
                return ['ok' => false, 'error' => "افزودن این ریدایرکت باعث حلقهٔ بی‌پایان با {$dst} می‌شود."];
            }
        }

        $cleanNote = trim(strip_tags($note));
        $reason = 'seo:' . ($cleanNote !== '' ? mb_substr($cleanNote, 0, 120, 'UTF-8') : 'ریدایرکت دستی سئو');

        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO redirects (source_path, target_path, reason, created_at) VALUES (:s, :t, :r, :ts)'
        );
        $stmt->execute([
            ':s' => $src,
            ':t' => $dst,
            ':r' => $reason,
            ':ts' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);

        return ['ok' => true, 'id' => (int) $this->db->pdo()->lastInsertId()];
    }

    public function deleteSeoRedirect(int $id): bool
    {
        $stmt = $this->db->pdo()->prepare("DELETE FROM redirects WHERE id = :id AND reason LIKE 'seo:%'");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Detect redirect loops or multi-hop chains across all rows in `redirects`.
     *
     * @return array<int, array{severity: string, message: string}>
     */
    public function detectRedirectIssues(): array
    {
        $issues = [];
        try {
            $rows = $this->db->pdo()->query('SELECT source_path, target_path FROM redirects')->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            return [];
        }

        $map = [];
        foreach ($rows as $r) {
            $s = (string) $r['source_path'];
            $t = (string) $r['target_path'];
            if ($s === $t) {
                $issues[] = ['severity' => 'critical', 'message' => "حلقهٔ مستقیم ریدایرکت روی {$s}"];
            }
            $map[$s] = $t;
        }

        foreach ($map as $src => $dst) {
            if (isset($map[$dst])) {
                if ($map[$dst] === $src) {
                    $issues[] = ['severity' => 'critical', 'message' => "حلقهٔ دوطرفهٔ ریدایرکت بین {$src} و {$dst}"];
                } else {
                    $issues[] = ['severity' => 'warning', 'message' => "زنجیرهٔ ریدایرکت (بیش از یک جهش): {$src} → {$dst} → {$map[$dst]}"];
                }
            }
        }

        return $issues;
    }

    // =========================================================================
    // IndexNow (Opt-in Only, Zero Crash without cURL/network)
    // =========================================================================

    public function getIndexNowKey(): string
    {
        return trim((string) $this->db->getSetting('indexnow_key', ''));
    }

    public function ensureIndexNowKey(): string
    {
        $cur = $this->getIndexNowKey();
        if (preg_match('/^[a-f0-9]{32}$/', $cur)) {
            return $cur;
        }
        $key = bin2hex(random_bytes(16));
        $this->db->setSetting('indexnow_key', $key);
        $this->writer->writeSiteFile($key . '.txt', $key . "\n");
        return $key;
    }

    /**
     * Notify IndexNow only when explicitly opted-in, HTTPS base_url is configured, and cURL exists.
     *
     * @param array<int, string> $urls
     */
    public function pingIndexNowIfEnabled(array $urls): ?string
    {
        if ($this->db->getSetting('indexnow_enabled', '0') !== '1' || $urls === []) {
            return null;
        }
        $baseUrl = Validator::normalizeBaseUrl((string) $this->db->getSetting('base_url', ''));
        if ($baseUrl === '' || Validator::validateBaseUrl($baseUrl) !== null || !str_starts_with(strtolower($baseUrl), 'https://')) {
            return 'IndexNow فعال است اما دامنهٔ HTTPS معتبر برای سایت تنظیم نشده است.';
        }
        $key = $this->ensureIndexNowKey();
        if (!function_exists('curl_init')) {
            $msg = 'ارسال IndexNow انجام نشد (افزونهٔ cURL روی PHP فعال نیست).';
            $this->db->setSetting('indexnow_last_status', gmdate('Y-m-d\TH:i:s\Z') . ' | ' . $msg);
            return $msg;
        }

        $host = (string) parse_url($baseUrl, PHP_URL_HOST);
        $payload = json_encode([
            'host' => $host,
            'key' => $key,
            'keyLocation' => $baseUrl . '/' . $key . '.txt',
            'urlList' => array_values(array_unique(array_slice($urls, 0, 50))),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $ch = @curl_init('https://api.indexnow.org/indexnow');
        if ($ch === false || !is_string($payload)) {
            return null;
        }

        @curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 6,
        ]);
        @curl_exec($ch);
        $code = (int) @curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = (string) @curl_error($ch);
        @curl_close($ch);

        if ($code >= 200 && $code < 300) {
            $status = "موفق (HTTP {$code}) — " . count($urls) . ' نشانی';
            $this->db->setSetting('indexnow_last_status', gmdate('Y-m-d\TH:i:s\Z') . ' | ' . $status);
            $this->logger->info('seo', 'IndexNow ping succeeded', ['code' => $code, 'count' => count($urls)]);
            return null;
        }

        $msg = 'اعلان IndexNow ناموفق بود (' . ($err !== '' ? $err : 'HTTP ' . $code) . ').';
        $this->db->setSetting('indexnow_last_status', gmdate('Y-m-d\TH:i:s\Z') . ' | ' . $msg);
        $this->logger->warning('seo', 'IndexNow ping failed', ['code' => $code, 'error' => $err]);
        return $msg;
    }

    // =========================================================================
    // Layer B3: Site-Wide Quality Audit Dashboard + GD Image Optimizer
    // =========================================================================

    /**
     * Audit entire public site (HTML pages, products, articles, media, redirects, settings).
     *
     * @return array<string, mixed>
     */
    public function auditSite(): array
    {
        $this->registry->scan();
        $this->products->ensureSeeded();
        $this->articles->ensureSeeded();

        $allProducts = $this->products->all('product');
        $allArticles = $this->articles->all('article');
        $mediaItems = $this->media->allWithUsage($allProducts, $allArticles);

        $critical = [];
        $warnings = [];
        $passed = [];
        $penalty = 0;

        $addIssue = static function (array &$bucket, string $category, string $target, string $message, string $fixRoute = '', array $fixParams = []) use (&$penalty, &$critical): void {
            $bucket[] = [
                'category' => $category,
                'target' => $target,
                'message' => $message,
                'fix_url_route' => $fixRoute,
                'fix_url_params' => $fixParams,
            ];
        };

        // 1. Base URL & Business Profile checks
        $baseUrl = Validator::normalizeBaseUrl((string) $this->db->getSetting('base_url', ''));
        if ($baseUrl === '' || Validator::validateBaseUrl($baseUrl) !== null) {
            $detectedBase = Validator::detectRequestBaseUrl();
            if ($detectedBase !== '') {
                $addIssue($warnings, 'پیکربندی دامنه', 'تنظیمات سایت', "دامنهٔ سایت به‌طور خودکار ({$detectedBase}) تشخیص داده شد، اما توصیه می‌شود آن را در تنظیمات ثبت کنید.", 'settings');
                $penalty += 4;
            } else {
                $addIssue($critical, 'پیکربندی دامنه', 'تنظیمات سایت', 'دامنهٔ اصلی سایت (Base URL) هنوز ثبت نشده یا معتبر نیست.', 'settings');
                $penalty += 12;
            }
        } else {
            $passed[] = "دامنهٔ اصلی سایت معتبر است ({$baseUrl}).";
        }

        $profile = $this->globalContent->getBusinessProfile();
        if (empty($profile['phones'][0]) || str_contains((string) ($profile['phones'][0] ?? ''), 'PLACEHOLDER')) {
            $addIssue($warnings, 'پروفایل کسب‌وکار', 'تلفن اصلی', 'شماره تماس اصلی در پروفایل کسب‌وکار هنوز با مقدار واقعی جایگزین نشده است.', 'global', ['tab' => 'profile']);
            $penalty += 4;
        } else {
            $passed[] = 'شماره تماس اصلی کسب‌وکار در SSOT تنظیم شده است.';
        }

        // 2. Broken internal links across site
        $brokenReport = $this->generator->scanBrokenLinks([], []);
        $blockingBroken = (array) ($brokenReport['errors'] ?? $brokenReport['blocking'] ?? []);
        foreach ($blockingBroken as $bl) {
            $addIssue(
                $critical,
                'لینک شکسته',
                (string) ($bl['source'] ?? ''),
                'لینک داخلی نامعتبر به ' . (string) ($bl['target'] ?? '') . ': ' . (string) ($bl['reason'] ?? ''),
                'articles'
            );
            $penalty += 8;
        }
        foreach ((array) ($brokenReport['warnings'] ?? []) as $bw) {
            $addIssue(
                $warnings,
                'لینک داخلی',
                (string) ($bw['source'] ?? ''),
                'لینک به مقالهٔ legacy یا مسیر غیرفعال: ' . (string) ($bw['target'] ?? ''),
                'articles'
            );
            $penalty += 2;
        }
        if ($blockingBroken === [] && empty($brokenReport['warnings'])) {
            $passed[] = 'هیچ لینک داخلی شکسته‌ای در صفحات و مقالات یافت نشد.';
        }

        // 3. Audit all public HTML files
        $htmlTargets = $this->textSlots->discoverEditableTargets(true);
        $titlesSeen = [];
        $descsSeen = [];
        $pagesChecked = 0;
        $stubSkipped = false;

        foreach ($htmlTargets as $relPath) {
            if (!str_ends_with($relPath, '.html')) {
                continue;
            }
            $raw = $this->writer->readSiteFile($relPath);
            if ($raw === null || $raw === '' || strlen($raw) > self::MAX_AUDIT_HTML_BYTES) {
                continue;
            }
            if ($this->textSlots->isStarterStubHtml($raw)) {
                $stubSkipped = true;
                continue;
            }
            $pagesChecked++;

            $fixRoute = 'content';
            $fixParams = ['page' => $relPath];
            if (str_starts_with($relPath, 'products/')) {
                $fixRoute = 'products';
                $fixParams = [];
            } elseif (str_starts_with($relPath, 'articles/')) {
                $fixRoute = 'articles';
                $fixParams = [];
            }

            // Placeholder & unresolved token check
            if (str_contains($raw, 'YOUR-DOMAIN.com') || preg_match('/\[PLACEHOLDER_[A-Z0-9_]+\]/', $raw)) {
                $addIssue($warnings, 'عبارت نمونه', $relPath, 'عبارت PLACEHOLDER یا YOUR-DOMAIN.com در فایل باقی مانده است.', $fixRoute, $fixParams);
                $penalty += 3;
            }
            $unresolved = Publisher::findUnresolvedTokens($raw);
            if ($unresolved !== []) {
                $addIssue($critical, 'توکن حل‌نشده', $relPath, 'توکن پویا حل‌نشده در خروجی HTML: ' . implode('، ', $unresolved), $fixRoute, $fixParams);
                $penalty += 10;
            }

            if (!class_exists(DOMDocument::class)) {
                continue;
            }
            $prev = libxml_use_internal_errors(true);
            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->loadHTML('<?xml encoding="utf-8" ?>' . $raw, LIBXML_NOWARNING | LIBXML_NOERROR);
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
            $xpath = new DOMXPath($dom);

            $is404 = ($relPath === '404.html');

            // Title & Meta Description
            $titleNode = $xpath->query('//head/title')->item(0);
            $title = trim((string) ($titleNode?->textContent ?? ''));
            if ($title === '') {
                $addIssue($critical, 'متای سئو', $relPath, 'تگ <title> صفحه خالی است.', $fixRoute, $fixParams + ['tab' => 'seo']);
                $penalty += 6;
            } else {
                $tLen = mb_strlen($title, 'UTF-8');
                if ($tLen < 15 || $tLen > 75) {
                    $addIssue($warnings, 'طول عنوان سئو', $relPath, "طول عنوان سئو ({$tLen} کاراکتر) خارج از بازهٔ بهینه (۱۵ تا ۷۵) است.", $fixRoute, $fixParams);
                    $penalty += 1;
                }
                if (!$is404) {
                    $titlesSeen[$title][] = $relPath;
                }
            }

            $descNode = $xpath->query('//head/meta[translate(@name,"DESCRIPTION","description")="description"]')->item(0);
            $desc = ($descNode instanceof \DOMElement) ? trim($descNode->getAttribute('content')) : '';
            if (!$is404 && $desc === '') {
                $addIssue($warnings, 'متای سئو', $relPath, 'متای description صفحه خالی است.', $fixRoute, $fixParams);
                $penalty += 3;
            } elseif (!$is404 && $desc !== '') {
                $dLen = mb_strlen($desc, 'UTF-8');
                if ($dLen < 50 || $dLen > 175) {
                    $addIssue($warnings, 'طول توضیحات سئو', $relPath, "طول meta description ({$dLen} کاراکتر) خارج از بازهٔ بهینه (۵۰ تا ۱۷۵) است.", $fixRoute, $fixParams);
                    $penalty += 1;
                }
                $descsSeen[$desc][] = $relPath;
            }

            // Canonical check on indexable pages
            if (!$is404) {
                $canonNode = $xpath->query('//head/link[translate(@rel,"CANONICAL","canonical")="canonical"]')->item(0);
                $canon = ($canonNode instanceof \DOMElement) ? trim($canonNode->getAttribute('href')) : '';
                if ($canon === '') {
                    $addIssue($warnings, 'Canonical', $relPath, 'تگ <link rel="canonical"> در صفحه وجود ندارد.', $fixRoute, $fixParams);
                    $penalty += 3;
                }
            }

            // H1 count & heading hierarchy check
            $h1Count = $xpath->query('//main//h1 | //body//h1')->length;
            if ($h1Count === 0) {
                $addIssue($critical, 'ساختار تیتر', $relPath, 'صفحه فاقد تیتر اصلی H1 است.', $fixRoute, $fixParams);
                $penalty += 5;
            } elseif ($h1Count > 1) {
                $addIssue($warnings, 'ساختار تیتر', $relPath, "در صفحه {$h1Count} عدد H1 وجود دارد (توصیه می‌شود دقیقاً ۱ عدد باشد).", $fixRoute, $fixParams);
                $penalty += 2;
            }

            $headings = $xpath->query('//main//*[self::h1 or self::h2 or self::h3 or self::h4]');
            $lastLvl = 0;
            if ($headings) {
                foreach ($headings as $h) {
                    $lvl = (int) substr(strtolower($h->nodeName), 1);
                    if ($lastLvl > 0 && $lvl > ($lastLvl + 1)) {
                        $addIssue($warnings, 'ترتیب تیترها', $relPath, "پرش سطح تیتر از H{$lastLvl} به H{$lvl} دیده شد.", $fixRoute, $fixParams);
                        $penalty += 1;
                        break;
                    }
                    $lastLvl = $lvl;
                }
            }

            // Image existence & alt checks
            foreach ($xpath->query('//img') ?: [] as $img) {
                if (!$img instanceof \DOMElement) {
                    continue;
                }
                $src = trim($img->getAttribute('src'));
                $alt = trim($img->getAttribute('alt'));
                if ($alt === '') {
                    $addIssue($warnings, 'متن جایگزین تصویر', $relPath, 'تصویر بدون صفت alt: ' . ($src ?: 'نامشخص'), $fixRoute, $fixParams);
                    $penalty += 1;
                }
                if ($src !== '' && !str_starts_with($src, 'data:') && !preg_match('/^https?:\/\//i', $src)) {
                    $resolved = $this->resolveRelativeAssetPath($relPath, $src);
                    if ($resolved !== null && !is_file($this->config->siteRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $resolved))) {
                        $addIssue($critical, 'تصویر ناموجود', $relPath, "فایل تصویر روی دیسک پیدا نشد: {$resolved}", $fixRoute, $fixParams);
                        $penalty += 7;
                    }
                }
            }
        }

        // Duplicate titles & descriptions
        foreach ($titlesSeen as $t => $files) {
            if (count($files) > 1) {
                $addIssue($warnings, 'عنوان تکراری', implode('، ', $files), 'عنوان سئو تکراری: ' . mb_substr($t, 0, 50, 'UTF-8'), 'content');
                $penalty += 3;
            }
        }
        foreach ($descsSeen as $d => $files) {
            if (count($files) > 1) {
                $addIssue($warnings, 'توضیحات تکراری', implode('، ', $files), 'توضیحات متا تکراری بین چند صفحه.', 'content');
                $penalty += 2;
            }
        }

        // 4. Redirect loops/chains
        foreach ($this->detectRedirectIssues() as $ri) {
            if (($ri['severity'] ?? '') === 'critical') {
                $addIssue($critical, 'ریدایرکت ۳۰۱', '.htaccess', (string) $ri['message'], 'quality');
                $penalty += 8;
            } else {
                $addIssue($warnings, 'ریدایرکت ۳۰۱', '.htaccess', (string) $ri['message'], 'quality');
                $penalty += 3;
            }
        }

        // 5. Media size (>300KB) & orphan audit
        $largeImages = [];
        $orphanImages = [];
        foreach ($mediaItems as $m) {
            $bytes = (int) ($m['size_bytes'] ?? 0);
            if ($bytes > self::LARGE_IMAGE_BYTES) {
                $largeImages[] = $m;
                $kb = round($bytes / 1024);
                $addIssue(
                    $warnings,
                    'حجم تصویر',
                    (string) $m['filename'],
                    "حجم تصویر {$kb} کیلوبایت است (بیش از ۳۰۰ کیلوبایت توصیه‌شده).",
                    'quality'
                );
                $penalty += 1;
            }
            if ((int) ($m['usage_count'] ?? 0) === 0) {
                $orphanImages[] = $m;
            }
        }
        if ($largeImages === []) {
            $passed[] = 'حجم همهٔ تصاویر کتابخانه در محدودهٔ بهینه (≤ ۳۰۰ کیلوبایت) است.';
        }

        $score = max(0, min(100, 100 - $penalty));

        return [
            'score' => $score,
            'pages_checked' => $pagesChecked,
            'stub_skipped' => $stubSkipped,
            'critical' => $critical,
            'warnings' => $warnings,
            'passed' => $passed,
            'large_images' => $largeImages,
            'orphan_images' => $orphanImages,
            'media_caps' => $this->media->capabilities(),
        ];
    }

    /**
     * Recompress/resize an oversized JPG, PNG, or WebP image in assets/projects-images/ using GD
     * with SafeWriter backup rotation.
     *
     * @return array{ok: bool, before_bytes?: int, after_bytes?: int, message: string}
     */
    public function optimizeLargeImage(string $filename, int $maxWidth = 1600, int $quality = 82): array
    {
        $cleanName = basename(trim($filename));
        if ($cleanName === '' || !preg_match('/^[a-zA-Z0-9._-]+$/', $cleanName)) {
            return ['ok' => false, 'message' => 'نام فایل تصویر معتبر نیست.'];
        }
        $caps = $this->media->capabilities();
        if (empty($caps['gd'])) {
            return ['ok' => false, 'message' => 'افزونهٔ GD روی PHP سرور فعال نیست؛ بهینه‌سازی خودکار تصویر در این محیط در دسترس نیست.'];
        }

        $relPath = 'assets/projects-images/' . $cleanName;
        $abs = $this->media->dirPath() . DIRECTORY_SEPARATOR . $cleanName;
        if (!is_file($abs)) {
            return ['ok' => false, 'message' => 'فایل تصویر روی دیسک پیدا نشد.'];
        }

        $beforeBytes = (int) (@filesize($abs) ?: 0);
        $info = @getimagesize($abs);
        if (!is_array($info) || empty($info['mime'])) {
            return ['ok' => false, 'message' => 'فایل انتخاب‌شده یک تصویر معتبر نیست.'];
        }

        $mime = (string) $info['mime'];
        $w = (int) ($info[0] ?? 0);
        $h = (int) ($info[1] ?? 0);
        if ($w <= 0 || $h <= 0) {
            return ['ok' => false, 'message' => 'ابعاد تصویر قابل خواندن نیست.'];
        }

        $src = match ($mime) {
            'image/jpeg' => !empty($caps['jpeg']) ? @imagecreatefromjpeg($abs) : false,
            'image/png'  => !empty($caps['png']) ? @imagecreatefrompng($abs) : false,
            'image/webp' => !empty($caps['webp']) ? @imagecreatefromwebp($abs) : false,
            default      => false,
        };
        if ($src === false) {
            return ['ok' => false, 'message' => "فرمت {$mime} توسط نسخهٔ فعلی GD پشتیبانی نمی‌شود."];
        }

        $targetW = $w;
        $targetH = $h;
        if ($w > $maxWidth) {
            $targetW = $maxWidth;
            $targetH = max(1, (int) round(($h * $maxWidth) / $w));
        }

        $dst = imagecreatetruecolor($targetW, $targetH);
        if ($dst === false) {
            imagedestroy($src);
            return ['ok' => false, 'message' => 'خطا در ایجاد تصویر موقت GD.'];
        }

        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
        }
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $targetW, $targetH, $w, $h);
        imagedestroy($src);

        ob_start();
        $encoded = match ($mime) {
            'image/jpeg' => imagejpeg($dst, null, max(50, min(95, $quality))),
            'image/png'  => imagepng($dst, null, 7),
            'image/webp' => imagewebp($dst, null, max(50, min(95, $quality))),
            default      => false,
        };
        $bytes = ob_get_clean();
        imagedestroy($dst);

        if (!$encoded || !is_string($bytes) || $bytes === '') {
            return ['ok' => false, 'message' => 'فشرده‌سازی تصویر با GD ناموفق بود.'];
        }

        $afterBytes = strlen($bytes);
        if ($afterBytes >= $beforeBytes && $w <= $maxWidth) {
            return [
                'ok' => true,
                'before_bytes' => $beforeBytes,
                'after_bytes' => $beforeBytes,
                'message' => "تصویر {$cleanName} هم‌اکنون در بهترین اندازه قرار دارد و بدون افت کیفیت حفظ شد.",
            ];
        }

        $this->writer->writeSiteFile($relPath, $bytes);
        $this->media->syncFromDisk();

        $savedPct = $beforeBytes > 0 ? round((1 - ($afterBytes / $beforeBytes)) * 100) : 0;
        return [
            'ok' => true,
            'before_bytes' => $beforeBytes,
            'after_bytes' => $afterBytes,
            'message' => "تصویر {$cleanName} با موفقیت بهینه‌سازی شد ({$savedPct}% کاهش حجم، بکاپ نسخهٔ قبلی ذخیره شد).",
        ];
    }

    // =========================================================================
    // Internal HTML / JSON-LD / Robots / Htaccess Transformers
    // =========================================================================

    private function buildRobotsTxt(string $current, string $baseUrl): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $this->normalizeEol($current)) ?: [];
        $out = [];
        $hasAdminDisallow = false;
        $hasSitemap = false;
        $inWildcardAgent = false;

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (preg_match('/^User-agent:\s*\*\s*$/i', $trimmed)) {
                $inWildcardAgent = true;
                $out[] = $line;
                continue;
            }
            if (preg_match('/^User-agent:/i', $trimmed)) {
                if ($inWildcardAgent && !$hasAdminDisallow) {
                    $out[] = 'Disallow: /admin/';
                    $hasAdminDisallow = true;
                }
                $inWildcardAgent = false;
                $out[] = $line;
                continue;
            }
            if ($inWildcardAgent && preg_match('/^Disallow:\s*\/admin\/?\s*$/i', $trimmed)) {
                $hasAdminDisallow = true;
            }
            if (preg_match('/^Sitemap:/i', $trimmed)) {
                if (!$hasSitemap) {
                    $out[] = 'Sitemap: ' . $baseUrl . '/sitemap.xml';
                    $hasSitemap = true;
                }
                continue;
            }
            $out[] = $line;
        }

        if ($inWildcardAgent && !$hasAdminDisallow) {
            $out[] = 'Disallow: /admin/';
        }
        if (!$hasSitemap) {
            if ($out !== [] && end($out) !== '') {
                $out[] = '';
            }
            $out[] = 'Sitemap: ' . $baseUrl . '/sitemap.xml';
        }

        return rtrim(implode("\n", $out)) . "\n";
    }

    /**
     * @param array<string, mixed> $profile
     */
    private function normalizeHtmlSeo(string $relPath, string $html, string $baseUrl, bool $hasValidBase, array $profile): string
    {
        $updated = $html;

        if ($hasValidBase) {
            $updated = $this->replacePlaceholderBase($updated, $baseUrl);
        }

        // Enforce noindex,follow on 404.html
        if ($relPath === '404.html') {
            if (!preg_match('/<meta\b[^>]*name=["\']robots["\']/i', $updated)) {
                $updated = preg_replace('/(<meta\b[^>]*name=["\']viewport["\'][^>]*>)/i', "$1\n<meta name=\"robots\" content=\"noindex,follow\">", $updated, 1) ?? $updated;
            }
            return $updated;
        }

        // Sync canonical & og:url when page_meta didn't set a custom canonical
        $meta = $this->textSlots->getPageMeta($relPath);
        $customCanonical = is_array($meta) ? trim((string) ($meta['canonical'] ?? '')) : '';
        $expectedCanonical = $customCanonical !== '' ? $customCanonical : ($baseUrl . Registry::pathToUrlPath($relPath));
        $ogSiteName = str_starts_with($relPath, 'en/')
            ? (string) ($profile['name_en'] ?? 'Novin Darb Tehran')
            : (string) ($profile['name_fa'] ?? 'نوین درب تهران');

        if ($hasValidBase) {
            $updated = $this->upsertHeadTag($updated, '/<link\b[^>]*rel=["\']canonical["\'][^>]*>/i', '<link rel="canonical" href="' . htmlspecialchars($expectedCanonical, ENT_QUOTES, 'UTF-8') . '">');
            $updated = $this->upsertHeadTag($updated, '/<meta\b[^>]*property=["\']og:url["\'][^>]*>/i', '<meta property="og:url" content="' . htmlspecialchars($expectedCanonical, ENT_QUOTES, 'UTF-8') . '">');
        }
        $updated = $this->upsertHeadTag($updated, '/<meta\b[^>]*property=["\']og:site_name["\'][^>]*>/i', '<meta property="og:site_name" content="' . htmlspecialchars($ogSiteName, ENT_QUOTES, 'UTF-8') . '">');

        // Normalize @graph JSON-LD LocalBusiness/WebSite blocks inside any application/ld+json script
        $updated = preg_replace_callback(
            '/(<script\b[^>]*type=["\']application\/ld\+json["\'][^>]*>)(.*?)(<\/script>)/is',
            function (array $m) use ($baseUrl, $hasValidBase, $profile, $relPath): string {
                $decoded = json_decode(trim($m[2]), true);
                if (!is_array($decoded)) {
                    return $m[0];
                }
                $synced = $this->syncJsonLdPayload($decoded, $baseUrl, $hasValidBase, $profile, str_starts_with($relPath, 'en/') ? 'en' : 'fa');
                $encoded = json_encode($synced, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
                if (!is_string($encoded)) {
                    return $m[0];
                }
                return $m[1] . "\n" . $encoded . "\n" . $m[3];
            },
            $updated
        ) ?? $updated;

        return $updated;
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $profile
     * @return array<string, mixed>
     */
    private function syncJsonLdPayload(array $payload, string $baseUrl, bool $hasValidBase, array $profile, string $lang): array
    {
        $syncNode = function (array $node) use ($baseUrl, $hasValidBase, $profile, $lang): array {
            $type = $node['@type'] ?? '';
            $isOrg = $type === 'LocalBusiness' || $type === 'Organization' || (is_array($type) && (in_array('LocalBusiness', $type, true) || in_array('Organization', $type, true)));
            if ($isOrg) {
                $node['name'] = (string) ($profile['name_fa'] ?? 'نوین درب تهران');
                $altName = array_values(array_filter([
                    (string) ($profile['short_en'] ?? 'NDT'),
                    (string) ($profile['name_en'] ?? 'Novin Darb Tehran'),
                ]));
                if ($altName !== []) {
                    $node['alternateName'] = $altName;
                }
                $node['url'] = $baseUrl . '/';

                $telephones = [];
                foreach ((array) ($profile['phones'] ?? []) as $rawPh) {
                    $ph = trim((string) $rawPh);
                    if ($ph === '' || str_contains($ph, 'PLACEHOLDER')) {
                        continue;
                    }
                    $e164 = $this->formatPhoneE164($ph);
                    if ($e164 !== '') {
                        $telephones[] = $e164;
                    }
                }
                if (count($telephones) === 1) {
                    $node['telephone'] = $telephones[0];
                } elseif (count($telephones) > 1) {
                    $node['telephone'] = array_values(array_unique($telephones));
                }

                $email = trim((string) ($profile['email'] ?? ''));
                if ($email !== '' && !str_contains($email, 'PLACEHOLDER')) {
                    $node['email'] = $email;
                }

                $street = $lang === 'en'
                    ? trim((string) ($profile['address']['street_en'] ?? ''))
                    : trim((string) ($profile['address']['street'] ?? ''));
                if ($street === '' && $lang === 'en') {
                    $street = trim((string) ($profile['address']['street'] ?? '')) !== ''
                        ? 'Unit 4 South, No. 34, 2nd Alley, Shah Nazari St., MirDamad Blvd., Tehran, Iran'
                        : '';
                }
                if ($street !== '') {
                    $addrNode = [
                        '@type' => 'PostalAddress',
                        'streetAddress' => $street,
                        'addressLocality' => $lang === 'en' ? 'Tehran' : ((string) ($profile['address']['city'] ?? 'تهران') ?: 'تهران'),
                        'addressRegion' => $lang === 'en' ? 'Tehran' : ((string) ($profile['address']['province'] ?? 'تهران') ?: 'تهران'),
                        'addressCountry' => 'IR',
                    ];
                    $postal = trim((string) ($profile['address']['postal_code'] ?? ''));
                    if ($postal !== '') {
                        $addrNode['postalCode'] = $postal;
                    }
                    $node['address'] = $addrNode;
                }

                $hs = (array) ($profile['hours_structured'] ?? []);
                if (!empty($hs['dayOfWeek']) && !empty($hs['opens']) && !empty($hs['closes'])) {
                    $node['openingHoursSpecification'] = [
                        '@type' => 'OpeningHoursSpecification',
                        'dayOfWeek' => array_values((array) $hs['dayOfWeek']),
                        'opens' => (string) $hs['opens'],
                        'closes' => (string) $hs['closes'],
                    ];
                }

                $area = $lang === 'en'
                    ? (string) ($profile['area_served_en'] ?? 'Tehran')
                    : (string) ($profile['area_served_fa'] ?? 'تهران');
                if ($area !== '') {
                    $node['areaServed'] = ['@type' => 'City', 'name' => $area];
                }

                $sameAs = array_values(array_filter(array_map(
                    static fn ($u): string => trim((string) $u),
                    (array) ($profile['socials'] ?? ($profile['same_as'] ?? []))
                ), static fn (string $u): bool => $u !== '' && !str_contains($u, 'PLACEHOLDER')));
                if ($sameAs !== []) {
                    $node['sameAs'] = $sameAs;
                }
            }

            if ($type === 'WebSite') {
                $node['name'] = $lang === 'en'
                    ? (string) ($profile['name_en'] ?? 'NDT - Novin Darb Tehran')
                    : (string) ($profile['name_fa'] ?? 'نوین درب تهران');
                $node['url'] = $baseUrl . '/';
            }

            return $node;
        };

        if (isset($payload['@graph']) && is_array($payload['@graph'])) {
            foreach ($payload['@graph'] as $idx => $item) {
                if (is_array($item)) {
                    $payload['@graph'][$idx] = $syncNode($item);
                }
            }
        } elseif (isset($payload['@type'])) {
            $payload = $syncNode($payload);
        }

        if ($hasValidBase) {
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (is_string($json)) {
                $json = $this->replacePlaceholderBase($json, $baseUrl);
                $decoded = json_decode($json, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        return $payload;
    }

    private function upsertHeadTag(string $html, string $pattern, string $replacement): string
    {
        if (preg_match($pattern, $html)) {
            return preg_replace($pattern, $replacement, $html, 1) ?? $html;
        }
        return preg_replace('/<\/head>/i', $replacement . "\n</head>", $html, 1) ?? $html;
    }

    private function replacePlaceholderBase(string $text, string $baseUrl): string
    {
        return str_ireplace('https://YOUR-DOMAIN.com', $baseUrl, $text);
    }

    /**
     * @param array<int, array<string, mixed>> $redirects
     */
    private function buildSeoRedirectBlock(array $redirects): string
    {
        if ($redirects === []) {
            return '# No active SEO redirects';
        }
        $lines = ['<IfModule mod_rewrite.c>', 'RewriteEngine On'];
        foreach ($redirects as $r) {
            $src = ltrim((string) ($r['source_path'] ?? ''), '/');
            $dst = (string) ($r['target_path'] ?? '');
            if ($src !== '' && $dst !== '') {
                $escapedSrc = preg_replace('/([.+*?^$()\[\]{}|\\\\])/', '\\\\$1', $src) ?? $src;
                $lines[] = 'RewriteRule ^' . $escapedSrc . '$ ' . $dst . ' [R=301,L]';
            }
        }
        $lines[] = '</IfModule>';
        return implode("\n", $lines);
    }

    private function replaceMarkedRegion(string $content, string $region, string $innerBody): string
    {
        $pattern = '/(# NDT:region:' . preg_quote($region, '/') . ':start\r?\n)(.*?)(\r?\n# NDT:region:' . preg_quote($region, '/') . ':end)/s';
        if (preg_match($pattern, $content)) {
            return preg_replace_callback($pattern, static fn (array $m): string => $m[1] . $innerBody . $m[3], $content, 1) ?? $content;
        }
        return $content;
    }

    private function normalizeRedirectPath(string $path): string
    {
        $p = trim(str_replace('\\', '/', $path));
        if ($p === '') {
            return '';
        }
        $parsed = parse_url($p, PHP_URL_PATH);
        $clean = is_string($parsed) ? $parsed : $p;
        return str_starts_with($clean, '/') ? $clean : ('/' . $clean);
    }

    private function normalizeRedirectTarget(string $target): string
    {
        $t = trim($target);
        if ($t === '') {
            return '';
        }
        if (preg_match('/^https?:\/\//i', $t)) {
            return filter_var($t, FILTER_VALIDATE_URL) ? $t : '';
        }
        return $this->normalizeRedirectPath($t);
    }

    private function resolveRelativeAssetPath(string $pageRelPath, string $src): ?string
    {
        $cleanSrc = explode('#', explode('?', $src)[0])[0];
        if ($cleanSrc === '') {
            return null;
        }
        if (str_starts_with($cleanSrc, '/')) {
            return ltrim($cleanSrc, '/');
        }
        $dir = dirname($pageRelPath);
        $combined = ($dir === '.' ? '' : $dir . '/') . $cleanSrc;
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $combined)) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $seg;
        }
        return implode('/', $parts);
    }

    private function formatPhoneE164(string $raw): string
    {
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $ascii = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $digits = preg_replace('/[^\d+]/', '', str_replace($persian, $ascii, $raw)) ?? '';
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '0098')) {
            $digits = '+98' . substr($digits, 4);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '+98' . substr($digits, 1);
        } elseif (!str_starts_with($digits, '+')) {
            $digits = '+98' . $digits;
        }
        if (preg_match('/^\+9821(\d{8})$/', $digits, $m)) {
            return '+98-21-' . $m[1];
        }
        if (preg_match('/^\+98(9\d{2})(\d{3})(\d{4})$/', $digits, $m)) {
            return '+98-' . $m[1] . '-' . $m[2] . '-' . $m[3];
        }
        return $digits;
    }

    private function normalizeEol(string $s): string
    {
        return str_replace(["\r\n", "\r"], "\n", $s);
    }
}
