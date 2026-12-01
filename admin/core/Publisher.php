<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use RuntimeException;

/**
 * Unified Transactional Site Publisher & Dynamic Token Engine (Phase 5: Layers B0 & B1).
 *
 * Orchestrates whole-site or scoped publication in strict dependency order:
 *  1) Products & Articles catalog regions + detail pages (Generator)
 *  2) GlobalContent Business Profile / Navigation / Chrome SSOT
 *  3) TextSlots & PageMeta with B1 dynamic token resolution
 *  4) Seo (@graph JSON-LD, canonical/hreflang/OG, robots.txt, 404.html, custom 301 redirects)
 *  5) Registry::scan() & Sitemap::rebuild() + optional IndexNow ping
 *
 * Uses one atomic Snapshot + Rollback + unified `publish_log` record.
 */
final class Publisher
{
    public const ALL_SCOPES = ['global', 'products', 'articles', 'content', 'seo'];

    /** @var array<string, mixed>|null */
    private ?array $tokenCache = null;

    private ?Seo $seo = null;

    public function __construct(
        private readonly Config $config,
        private readonly Database $db,
        private readonly SafeWriter $writer,
        private readonly ProductStore $products,
        private readonly ArticleStore $articles,
        private readonly Generator $generator,
        private readonly TextSlots $textSlots,
        private readonly GlobalContent $globalContent,
        private readonly Registry $registry,
        private readonly Sitemap $sitemap,
        private readonly AuditLog $audit,
        private readonly Logger $logger
    ) {
    }

    public function setSeo(Seo $seo): void
    {
        $this->seo = $seo;
    }

    // =========================================================================
    // Layer B1: Dynamic Token Engine ({{products_count}}, {{jalali_year}}, etc.)
    // =========================================================================

    public function resetTokenCache(): void
    {
        $this->tokenCache = null;
    }

    /**
     * Catalog of all supported dynamic tokens with descriptions & live resolved previews.
     *
     * @return array<string, array{token: string, label: string, value: string}>
     */
    public function supportedTokens(): array
    {
        $vals = $this->computeTokenValues();
        $labels = [
            'products_count'          => 'تعداد محصولات منتشرشده (انگلیسی)',
            'products_count_fa'       => 'تعداد محصولات منتشرشده (ارقام فارسی)',
            'products_count_fa_words' => 'تعداد محصولات منتشرشده (حروف فارسی)',
            'articles_count'          => 'تعداد مقالات منتشرشده (انگلیسی)',
            'articles_count_fa'       => 'تعداد مقالات منتشرشده (ارقام فارسی)',
            'articles_count_fa_words' => 'تعداد مقالات منتشرشده (حروف فارسی)',
            'jalali_year'             => 'سال شمسی جاری (انگلیسی)',
            'jalali_year_fa'          => 'سال شمسی جاری (ارقام فارسی)',
            'year'                    => 'سال میلادی جاری',
            'phone'                   => 'شماره تماس اصلی کسب‌وکار',
            'messenger'               => 'نشانی پیام‌رسان کسب‌وکار',
            'email'                   => 'ایمیل کسب‌وکار',
            'hours_fa'                => 'ساعات کاری کوتاه (فارسی)',
            'hours_en'                => 'ساعات کاری کوتاه (انگلیسی)',
            'area_fa'                 => 'محدودهٔ خدمات (فارسی)',
            'area_en'                 => 'محدودهٔ خدمات (انگلیسی)',
            'business_name_fa'        => 'نام کسب‌وکار (فارسی)',
            'business_name_en'        => 'نام کسب‌وکار (انگلیسی)',
        ];

        $out = [];
        foreach ($labels as $key => $label) {
            $out[$key] = [
                'token' => '{{' . $key . '}}',
                'label' => $label,
                'value' => (string) ($vals[$key] ?? ''),
            ];
        }
        return $out;
    }

    /**
     * Resolve supported `{{token}}` placeholders against live SQLite SSOT data.
     */
    public function resolveTokens(string $text, string $relPath = ''): string
    {
        unset($relPath);
        if ($text === '' || (!str_contains($text, '{{') && !str_contains($text, '{year}') && !str_contains($text, '{jalali_year}'))) {
            return $text;
        }

        $vals = $this->computeTokenValues();
        $search = [];
        $replace = [];
        foreach ($vals as $k => $v) {
            $search[] = '{{' . $k . '}}';
            $replace[] = (string) $v;
        }

        // Backward compatibility with legacy single-brace GlobalContent year tokens
        $search[] = '{jalali_year}';
        $replace[] = (string) ($vals['jalali_year_fa'] ?? '');
        $search[] = '{year}';
        $replace[] = (string) ($vals['year'] ?? '');

        return str_replace($search, $replace, $text);
    }

    /**
     * Detect any unresolved `{{token}}` markers remaining in rendered text or HTML/JS.
     *
     * @return array<int, string>
     */
    public static function findUnresolvedTokens(string $content): array
    {
        if (!str_contains($content, '{{')) {
            return [];
        }
        if (preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', $content, $matches)) {
            return array_values(array_unique($matches[0]));
        }
        return [];
    }

    /**
     * Convert integers 0..999 into clean Persian words (e.g. 7 => هفت، 12 => دوازده).
     */
    public static function numberToPersianWords(int $num): string
    {
        if ($num < 0 || $num > 999) {
            return JalaliDate::toPersianDigits((string) $num);
        }
        if ($num === 0) {
            return 'صفر';
        }

        $ones = [
            1 => 'یک', 2 => 'دو', 3 => 'سه', 4 => 'چهار', 5 => 'پنج',
            6 => 'شش', 7 => 'هفت', 8 => 'هشت', 9 => 'نه', 10 => 'ده',
            11 => 'یازده', 12 => 'دوازده', 13 => 'سیزده', 14 => 'چهارده', 15 => 'پانزده',
            16 => 'شانزده', 17 => 'هفده', 18 => 'هجده', 19 => 'نوزده',
        ];
        $tens = [
            20 => 'بیست', 30 => 'سی', 40 => 'چهل', 50 => 'پنجاه',
            60 => 'شصت', 70 => 'هفتاد', 80 => 'هشتاد', 90 => 'نود',
        ];
        $hundreds = [
            100 => 'صد', 200 => 'دویست', 300 => 'سیصد', 400 => 'چهارصد', 500 => 'پانصد',
            600 => 'ششصد', 700 => 'هفتصد', 800 => 'هشتصد', 900 => 'نهصد',
        ];

        $parts = [];
        if ($num >= 100) {
            $h = intdiv($num, 100) * 100;
            $parts[] = $hundreds[$h] ?? JalaliDate::toPersianDigits((string) $h);
            $num %= 100;
        }
        if ($num >= 20) {
            $t = intdiv($num, 10) * 10;
            $parts[] = $tens[$t] ?? JalaliDate::toPersianDigits((string) $t);
            $num %= 10;
        }
        if ($num > 0 && isset($ones[$num])) {
            $parts[] = $ones[$num];
        }

        return implode(' و ', $parts);
    }

    /**
     * @return array<string, string>
     */
    private function computeTokenValues(): array
    {
        if ($this->tokenCache !== null) {
            return $this->tokenCache;
        }

        $this->products->ensureSeeded();
        $this->articles->ensureSeeded();
        $this->globalContent->ensureSeeded();

        $prodCount = 0;
        foreach ($this->products->all('product') as $p) {
            if (($p['status'] ?? '') === ProductStore::STATUS_PUBLISHED) {
                $prodCount++;
            }
        }

        $artCount = 0;
        foreach ($this->articles->all('article') as $a) {
            $st = (string) ($a['status'] ?? '');
            if ($st === ArticleStore::STATUS_PUBLISHED || $st === ArticleStore::STATUS_LEGACY_CARD) {
                $artCount++;
            }
        }

        $tzName = $this->db->getSetting('timezone', Config::DEFAULT_TIMEZONE) ?: Config::DEFAULT_TIMEZONE;
        try {
            $tz = new \DateTimeZone($tzName);
        } catch (\Throwable) {
            $tz = new \DateTimeZone(Config::DEFAULT_TIMEZONE);
        }
        $now = new \DateTimeImmutable('now', $tz);
        $j = JalaliDate::gregorianToJalali((int) $now->format('Y'), (int) $now->format('n'), (int) $now->format('j'));
        $jalaliYear = (string) $j['year'];
        $profile = $this->globalContent->getBusinessProfile();

        $this->tokenCache = [
            'products_count'          => (string) $prodCount,
            'products_count_fa'       => JalaliDate::toPersianDigits((string) $prodCount),
            'products_count_fa_words' => self::numberToPersianWords($prodCount),
            'articles_count'          => (string) $artCount,
            'articles_count_fa'       => JalaliDate::toPersianDigits((string) $artCount),
            'articles_count_fa_words' => self::numberToPersianWords($artCount),
            'jalali_year'             => $jalaliYear,
            'jalali_year_fa'          => JalaliDate::toPersianDigits($jalaliYear),
            'year'                    => $now->format('Y'),
            'phone'                   => (string) ($profile['phones'][0] ?? ''),
            'messenger'               => (string) ($profile['messenger'] ?? ''),
            'email'                   => (string) ($profile['email'] ?? ''),
            'hours_fa'                => (string) ($profile['hours_short_fa'] ?? ''),
            'hours_en'                => (string) ($profile['hours_short_en'] ?? ''),
            'area_fa'                 => (string) ($profile['area_served_fa'] ?? ''),
            'area_en'                 => (string) ($profile['area_served_en'] ?? ''),
            'business_name_fa'        => (string) ($profile['name_fa'] ?? ''),
            'business_name_en'        => (string) ($profile['name_en'] ?? ''),
        ];

        return $this->tokenCache;
    }

    // =========================================================================
    // Layer B0: Pending Queue Collection & Transactional Unified Publish
    // =========================================================================

    /**
     * Collect detailed pending publish queue across all modules.
     *
     * @return array<string, mixed>
     */
    public function collectPendingSummary(): array
    {
        $this->products->ensureSeeded();
        $this->articles->ensureSeeded();
        $this->globalContent->ensureSeeded();

        $pendingProducts = [];
        foreach ($this->products->all('product') as $p) {
            if (!empty($p['has_unpublished_changes'])) {
                $pendingProducts[] = [
                    'id' => (int) $p['id'],
                    'slug' => (string) $p['slug'],
                    'title' => (string) $p['title'],
                    'status' => (string) $p['status'],
                ];
            }
        }

        $pendingArticles = [];
        foreach ($this->articles->all('article') as $a) {
            if (!empty($a['has_unpublished_changes'])) {
                $pendingArticles[] = [
                    'id' => (int) $a['id'],
                    'slug' => (string) $a['slug'],
                    'title' => (string) $a['title'],
                    'status' => (string) $a['status'],
                ];
            }
        }

        $slotRows = $this->textSlots->getPendingEdits(null, true);
        $slotsByPage = [];
        foreach ($slotRows as $sr) {
            $pp = (string) $sr['page_path'];
            $slotsByPage[$pp] = ($slotsByPage[$pp] ?? 0) + 1;
        }
        $metaRows = [];
        try {
            $metaRows = $this->db->pdo()->query('SELECT page_path FROM page_meta')->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\Throwable) {
            $metaRows = [];
        }
        foreach ($metaRows as $mp) {
            $mpStr = (string) $mp;
            if (!isset($slotsByPage[$mpStr])) {
                $built = $this->textSlots->buildUpdatedContent($mpStr, true, [$this, 'resolveTokens']);
                if (!empty($built['has_changes'])) {
                    $slotsByPage[$mpStr] = max(1, (int) $built['applied']);
                }
            }
        }

        $globalSync = $this->globalContent->buildSyncFiles();
        $globalFiles = [];
        foreach ($globalSync as $f => $info) {
            if (!empty($info['changed'])) {
                $globalFiles[] = $f;
            }
        }

        $seoChangedFiles = [];
        if ($this->seo !== null) {
            $seoPlan = $this->seo->buildPlan([]);
            foreach ($seoPlan['writes'] as $relPath => $content) {
                $cur = $this->writer->readSiteFile($relPath) ?? '';
                if ($this->normalizeEol($cur) !== $this->normalizeEol($content)) {
                    $seoChangedFiles[] = $relPath;
                }
            }
        }

        $totalPendingItems = count($pendingProducts) + count($pendingArticles) + count($slotRows) + count($globalFiles) + count($seoChangedFiles);

        return [
            'total_pending_items' => $totalPendingItems,
            'modules' => [
                'global' => [
                    'label' => 'پروفایل کسب‌وکار و ناوبری',
                    'count' => count($globalFiles),
                    'items' => $globalFiles,
                    'route' => 'global',
                ],
                'products' => [
                    'label' => 'محصولات و خدمات',
                    'count' => count($pendingProducts),
                    'items' => $pendingProducts,
                    'route' => 'products',
                ],
                'articles' => [
                    'label' => 'مقالات فنی',
                    'count' => count($pendingArticles),
                    'items' => $pendingArticles,
                    'route' => 'articles',
                ],
                'content' => [
                    'label' => 'متن صفحات و تنظیمات JS',
                    'count' => count($slotRows),
                    'pages' => $slotsByPage,
                    'route' => 'content',
                ],
                'seo' => [
                    'label' => 'سئو، JSON-LD و ریدایرکت‌ها',
                    'count' => count($seoChangedFiles),
                    'items' => $seoChangedFiles,
                    'route' => 'quality',
                ],
            ],
        ];
    }

    /**
     * Build complete dependency-ordered in-memory plan & diagnostics without writing disk.
     *
     * @param array<int, string> $scopes Subset of ALL_SCOPES; empty means all scopes
     * @param array<string, string> $conflictChoices
     * @return array<string, mixed>
     */
    public function preview(array $scopes = [], array $conflictChoices = []): array
    {
        $this->resetTokenCache();
        $activeScopes = $this->normalizeScopes($scopes);
        $plan = $this->composePlan($activeScopes, $conflictChoices);

        $diffs = [];
        foreach ($plan['writes'] as $relPath => $newContent) {
            $oldContent = $this->writer->readSiteFile($relPath) ?? '';
            if ($this->normalizeEol($oldContent) !== $this->normalizeEol($newContent)) {
                $diff = SafeWriter::computeDiff($oldContent, $newContent);
                $added = 0;
                $removed = 0;
                foreach ($diff as $d) {
                    if ($d['type'] === 'add') {
                        $added++;
                    } elseif ($d['type'] === 'del') {
                        $removed++;
                    }
                }
                $diffs[] = [
                    'file' => $relPath,
                    'action' => $oldContent === '' ? 'create' : 'update',
                    'added' => $added,
                    'removed' => $removed,
                    'diff' => $diff,
                ];
            }
        }
        foreach ($plan['deletes'] as $relPath) {
            $diffs[] = [
                'file' => $relPath,
                'action' => 'delete',
                'added' => 0,
                'removed' => 1,
                'diff' => [['type' => 'del', 'old_line' => 1, 'new_line' => null, 'text' => 'حذف فایل ' . $relPath]],
            ];
        }

        // Check Sitemap preview diff when base_url is configured or auto-detected
        $sitemapPreview = null;
        $baseUrl = $this->generator->effectiveBaseUrl();
        if ($baseUrl !== '' && !str_contains($baseUrl, 'YOUR-DOMAIN.com') && Validator::validateBaseUrl($baseUrl) === null) {
            $sitemapPreview = $this->sitemap->generate($baseUrl, false);
        }

        return [
            'ok' => $plan['errors'] === [] && $plan['conflicts'] === [],
            'scopes' => $activeScopes,
            'errors' => $plan['errors'],
            'warnings' => $plan['warnings'],
            'conflicts' => $plan['conflicts'],
            'roundTrip' => $plan['roundTrip'],
            'countWarnings' => $plan['countWarnings'],
            'brokenLinks' => $plan['brokenLinks'],
            'unresolvedTokens' => $plan['unresolvedTokens'],
            'changes_count' => count($diffs),
            'diffs' => $diffs,
            'sitemapPreview' => $sitemapPreview,
            'published_products_count' => count($plan['target_products']),
            'published_articles_count' => count($plan['target_articles']),
            'applied_content_pages' => $plan['applied_content_pages'],
        ];
    }

    /**
     * Execute unified atomic publication with dependency ordering, pre-flight gates,
     * single Snapshot backup, automatic rollback on error, Registry/Sitemap rebuild, and publish_log.
     *
     * @param array<int, string> $scopes
     * @param array<string, string> $conflictChoices
     * @return array<string, mixed>
     */
    public function publish(
        array $scopes = [],
        array $conflictChoices = [],
        int $actorUserId = 0,
        string $actorUsername = 'system'
    ): array {
        $this->resetTokenCache();
        $activeScopes = $this->normalizeScopes($scopes);

        $plan = $this->composePlan($activeScopes, $conflictChoices, true);

        if ($plan['conflicts'] !== []) {
            return [
                'ok' => false,
                'errors' => ['تضاد تغییرات دستی روی برخی فایل‌ها/نواحی شناسایی شد. تکلیف هر مورد را مشخص کنید.'],
                'conflicts' => $plan['conflicts'],
            ];
        }
        if ($plan['errors'] !== []) {
            return [
                'ok' => false,
                'errors' => $plan['errors'],
            ];
        }

        $filesToWrite = [];
        foreach ($plan['writes'] as $relPath => $newContent) {
            $oldContent = $this->writer->readSiteFile($relPath) ?? '';
            if ($this->normalizeEol($oldContent) !== $this->normalizeEol($newContent)) {
                $filesToWrite[$relPath] = $newContent;
            }
        }
        $filesToDelete = $plan['deletes'];

        $snapshotId = 'pub_unified_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3));
        $affectedPaths = array_values(array_unique(array_merge(
            array_keys($filesToWrite),
            $filesToDelete,
            ['sitemap.xml']
        )));
        $this->generator->createSnapshot($snapshotId, $affectedPaths, $actorUsername);

        $beforeHashes = [];
        foreach ($affectedPaths as $ap) {
            $cur = $this->writer->readSiteFile($ap);
            if ($cur !== null) {
                $beforeHashes[$ap] = hash('sha256', $cur);
            }
        }

        try {
            foreach ($filesToWrite as $relPath => $bytes) {
                $this->writer->writeSiteFile($relPath, $bytes);
            }
            foreach ($filesToDelete as $relPath) {
                $this->writer->deleteSiteFile($relPath);
            }

            // Commit module publish state in SQLite
            if (in_array('products', $activeScopes, true) || in_array('articles', $activeScopes, true)) {
                $this->generator->markPublishedState(
                    $plan['target_products'],
                    $plan['target_articles'],
                    $plan['region_hashes']
                );
            }
            if (in_array('global', $activeScopes, true)) {
                $this->globalContent->markPublished();
            }
            if (in_array('content', $activeScopes, true)) {
                foreach ($plan['applied_content_pages'] as $cp) {
                    $this->textSlots->markPublished($cp);
                }
            }

            // Refresh Registry & Rebuild Sitemap
            $this->registry->scan();
            $warnings = $plan['warnings'];
            $baseUrl = $this->generator->effectiveBaseUrl();
            $changedUrls = [];
            if ($baseUrl !== '' && !str_contains($baseUrl, 'YOUR-DOMAIN.com') && Validator::validateBaseUrl($baseUrl) === null) {
                $sRes = $this->sitemap->generate($baseUrl, true, $actorUserId, $actorUsername);
                if (empty($sRes['ok'])) {
                    $warnings[] = 'انتشار فایل‌ها انجام شد اما بازسازی sitemap.xml با خطا روبه‌رو شد: ' . implode(' ', $sRes['errors'] ?? []);
                }
                foreach (array_keys($filesToWrite) as $wp) {
                    if (str_ends_with($wp, '.html') && $wp !== '404.html') {
                        $changedUrls[] = $baseUrl . Registry::pathToUrlPath($wp);
                    }
                }
            } else {
                $warnings[] = 'دامنهٔ اصلی سایت تنظیم نشده است؛ sitemap.xml بازتولید نشد.';
            }

            // Optional IndexNow notification (strictly opt-in via settings)
            if ($this->seo !== null && $changedUrls !== []) {
                $idxNote = $this->seo->pingIndexNowIfEnabled($changedUrls);
                if ($idxNote !== null) {
                    $warnings[] = $idxNote;
                }
            }

            // Record unified publish_log + audit_logs
            $afterHashes = [];
            foreach (array_keys($filesToWrite) as $wp) {
                $afterHashes[$wp] = hash('sha256', $filesToWrite[$wp]);
            }
            $changedList = array_merge(
                array_keys($filesToWrite),
                array_map(static fn (string $d): string => '-' . $d, $filesToDelete)
            );
            $summary = sprintf(
                'انتشار یکپارچه [%s] (%d فایل نوشته‌شده، %d فایل حذف‌شده)',
                implode('+', $activeScopes),
                count($filesToWrite),
                count($filesToDelete)
            );

            $stmt = $this->db->pdo()->prepare(
                'INSERT INTO publish_log (snapshot_id, user_id, username, action, summary, files_json, hashes_before_json, hashes_after_json, snapshot_path, created_at)
                 VALUES (:sid, :uid, :uname, :act, :sum, :files, :hb, :ha, :spath, :ts)'
            );
            $stmt->execute([
                ':sid' => $snapshotId,
                ':uid' => $actorUserId > 0 ? $actorUserId : null,
                ':uname' => $actorUsername,
                ':act' => 'unified_publish',
                ':sum' => $summary,
                ':files' => json_encode($changedList, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]',
                ':hb' => json_encode($beforeHashes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                ':ha' => json_encode($afterHashes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                ':spath' => 'snapshots/' . $snapshotId,
                ':ts' => gmdate('Y-m-d\TH:i:s\Z'),
            ]);

            $this->audit->record($actorUserId ?: null, $actorUsername, 'unified_published', 'publish', $snapshotId, [
                'scopes' => $activeScopes,
                'written' => array_keys($filesToWrite),
                'deleted' => $filesToDelete,
            ]);

            return [
                'ok' => true,
                'snapshot_id' => $snapshotId,
                'written' => array_keys($filesToWrite),
                'deleted' => $filesToDelete,
                'warning' => $warnings !== [] ? implode(' | ', $warnings) : null,
            ];
        } catch (\Throwable $e) {
            $this->logger->error('publisher', 'Unified publish failed; rolling back snapshot', [
                'snapshot_id' => $snapshotId,
                'error' => $e->getMessage(),
            ]);
            try {
                $this->generator->restoreSnapshotFiles($snapshotId);
            } catch (\Throwable $rbErr) {
                $this->logger->error('publisher', 'Unified publish rollback failed', ['error' => $rbErr->getMessage()]);
            }
            return [
                'ok' => false,
                'errors' => ['خطا هنگام انتشار یکپارچه (بازگشت خودکار به وضعیت قبل انجام شد): ' . $e->getMessage()],
            ];
        }
    }

    /**
     * Roll back any snapshot ID cleanly and rebuild Registry + Sitemap.
     *
     * @return array{ok: bool, restored?: int, error?: string}
     */
    public function rollback(string $snapshotId, int $actorUserId = 0, string $actorUsername = 'system'): array
    {
        if (!preg_match('/^pub_[a-z0-9_]+$/i', $snapshotId)) {
            return ['ok' => false, 'error' => 'شناسهٔ اسنپ‌شات نامعتبر است.'];
        }
        try {
            $restored = $this->generator->restoreSnapshotFiles($snapshotId);
            $this->generator->syncRegionBaselines();
            $this->registry->scan();
            $baseUrl = $this->generator->effectiveBaseUrl();
            if ($baseUrl !== '' && !str_contains($baseUrl, 'YOUR-DOMAIN.com') && Validator::validateBaseUrl($baseUrl) === null) {
                $this->sitemap->generate($baseUrl, true, $actorUserId, $actorUsername);
            }
            $stmt = $this->db->pdo()->prepare('UPDATE publish_log SET action = :act WHERE snapshot_id = :sid');
            $stmt->execute([':act' => 'rolled_back', ':sid' => $snapshotId]);
            $this->audit->record($actorUserId ?: null, $actorUsername, 'unified_rollback', 'publish', $snapshotId, ['restored' => $restored]);
            return ['ok' => true, 'restored' => $restored];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'خطا در بازگردانی اسنپ‌شات: ' . $e->getMessage()];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listUnifiedHistory(int $limit = 30): array
    {
        return $this->generator->listPublishHistory($limit);
    }

    // =========================================================================
    // Dependency-Ordered In-Memory Plan Composition
    // =========================================================================

    /**
     * @param array<int, string> $activeScopes
     * @param array<string, string> $conflictChoices
     * @return array<string, mixed>
     */
    private function composePlan(array $activeScopes, array $conflictChoices, bool $enforceStrict = false): array
    {
        $this->products->ensureSeeded();
        $this->articles->ensureSeeded();
        $this->globalContent->ensureSeeded();

        $buffers = [];
        $deletes = [];
        $errors = [];
        $warnings = [];
        $conflicts = [];
        $targetProducts = [];
        $targetArticles = [];
        $regionHashes = [];
        $appliedContentPages = [];

        $runProducts = in_array('products', $activeScopes, true);
        $runArticles = in_array('articles', $activeScopes, true);
        $runGlobal = in_array('global', $activeScopes, true);
        $runContent = in_array('content', $activeScopes, true);
        $runSeo = in_array('seo', $activeScopes, true);

        // 0. Round-Trip verification gates
        $rtProducts = ['passed' => true, 'results' => []];
        $rtArticles = ['passed' => true, 'results' => []];
        $rtSlots = ['ok' => true, 'checked' => 0, 'results' => []];

        if ($runProducts) {
            $rtProducts = $this->generator->verifyRoundTrip();
            if (!$rtProducts['passed'] && $enforceStrict) {
                $errors[] = 'آزمون تطابق قالب (Round-Trip) محصولات ناموفق بود.';
            }
        }
        if ($runArticles) {
            $rtArticles = $this->generator->verifyArticleRoundTrip();
            if (!$rtArticles['passed'] && $enforceStrict) {
                $errors[] = 'آزمون تطابق قالب (Round-Trip) مقالات ناموفق بود.';
            }
        }
        if ($runContent) {
            $rtSlots = $this->textSlots->verifyNoOpRoundTrip();
            if (empty($rtSlots['ok']) && $enforceStrict) {
                $errors[] = 'آزمون تطابق بایت‌به‌بایت ویرایشگر متن صفحات ناموفق بود.';
            }
        }

        // 1. Products & Articles Generator (strictly first so region markers exist for subsequent layers)
        $genScope = null;
        if ($runProducts && !$runArticles) {
            $genScope = 'products';
        } elseif ($runArticles && !$runProducts) {
            $genScope = 'articles';
        }

        if ($runProducts || $runArticles) {
            $skipRegions = [];
            $genConflicts = $this->generator->checkConflicts($genScope);
            foreach ($genConflicts as $gc) {
                $id = 'region:' . $gc['id'];
                $choice = ($conflictChoices['__auto_overwrite'] ?? '') === '1'
                    ? 'overwrite'
                    : ($conflictChoices[$id] ?? ($conflictChoices[$gc['id']] ?? 'abort'));
                if ($choice === 'keep') {
                    $skipRegions[$gc['id']] = true;
                } elseif ($choice !== 'overwrite') {
                    $conflicts[] = [
                        'id' => $id,
                        'source' => 'region',
                        'file' => $gc['file'],
                        'label' => 'ناحیهٔ ' . $gc['region'],
                        'reason' => 'تغییر خارجی (دستی) روی دیسک خارج از پنل',
                    ];
                }
            }

            $genPlan = $this->generator->buildInMemoryPlan($skipRegions, $genScope);
            foreach ($genPlan['writes'] as $rp => $bytes) {
                $buffers[$rp] = $bytes;
            }
            $deletes = array_values(array_unique(array_merge($deletes, $genPlan['deletes'])));
            $errors = array_merge($errors, $genPlan['errors']);
            $warnings = array_merge($warnings, $genPlan['warnings'] ?? []);
            $targetProducts = $genPlan['target_products'];
            $targetArticles = $genPlan['target_articles'];
            $regionHashes = $genPlan['region_hashes'];
        }

        // 2. GlobalContent SSOT (composes cleanly on top of Generator buffers)
        if ($runGlobal) {
            $globalSync = $this->globalContent->buildSyncFiles(null, $buffers);
            foreach ($globalSync as $rp => $info) {
                if (!empty($info['changed'])) {
                    $buffers[$rp] = (string) $info['proposed'];
                }
            }
        }

        // 3. TextSlots & PageMeta (byte-offset overlay + B1 dynamic tokens on non-locked slots)
        if ($runContent) {
            $targets = $this->textSlots->discoverEditableTargets(false);
            foreach ($targets as $rp) {
                $baseRaw = $buffers[$rp] ?? $this->writer->readSiteFile($rp);
                if ($baseRaw === null) {
                    continue;
                }
                if (str_ends_with($rp, '.html') && $this->textSlots->isStarterStubHtml($baseRaw)) {
                    continue;
                }
                $slotChoice = ($conflictChoices['__auto_overwrite'] ?? '') === '1'
                    ? 'overwrite'
                    : ($conflictChoices['slots:' . $rp] ?? 'abort');
                $ignoreSlotConflict = $slotChoice === 'overwrite';

                $built = $this->textSlots->buildUpdatedContentFromRaw(
                    $rp,
                    $baseRaw,
                    $ignoreSlotConflict,
                    [$this, 'resolveTokens']
                );

                if (!empty($built['conflicts'])) {
                    if ($slotChoice === 'keep') {
                        continue;
                    }
                    foreach ($built['conflicts'] as $sc) {
                        $conflicts[] = [
                            'id' => 'slots:' . $rp,
                            'source' => 'slot',
                            'file' => $rp,
                            'label' => (string) ($sc['label'] ?? $sc['slot_id'] ?? $rp),
                            'reason' => (string) ($sc['reason'] ?? 'تضاد تغییر خارجی با پیش‌نویس'),
                        ];
                    }
                    continue;
                }

                if (!empty($built['has_changes'])) {
                    $buffers[$rp] = (string) $built['updated'];
                    $appliedContentPages[] = $rp;
                }
            }
        }

        // 4. Seo (@graph JSON-LD, canonical/hreflang/OG, robots.txt, 404.html, custom 301s)
        if ($runSeo && $this->seo !== null) {
            $seoPlan = $this->seo->buildPlan($buffers);
            foreach ($seoPlan['writes'] as $rp => $bytes) {
                $buffers[$rp] = $bytes;
            }
            $errors = array_merge($errors, $seoPlan['errors']);
            $warnings = array_merge($warnings, $seoPlan['warnings']);
        }

        // 5. Final validations on every buffered write + unresolved token check
        $unresolvedTokens = [];
        foreach ($buffers as $rp => $bytes) {
            // Validate HTML/JS syntax safety
            if (str_ends_with($rp, '.html')) {
                $err = $this->generator->validateHtmlDocument($rp, $bytes);
                if ($err !== null) {
                    $errors[] = $err;
                }
            } elseif (str_ends_with($rp, '.js')) {
                $err = $this->generator->validateJsDocument($rp, $bytes);
                if ($err !== null) {
                    $errors[] = $err;
                }
            }

            // Detect any accidental unresolved {{token}} left in edited files
            if (!str_ends_with($rp, '.xml')) {
                $leftover = self::findUnresolvedTokens($bytes);
                if ($leftover !== []) {
                    $unresolvedTokens[$rp] = $leftover;
                    if ($enforceStrict) {
                        $errors[] = "توکن‌های پویا حل‌نشده در {$rp}: " . implode('، ', $leftover);
                    }
                }
            }
        }

        $countWarnings = $this->products->scanCountWarnings();
        $brokenLinks = $this->generator->scanBrokenLinks($buffers, $deletes);

        return [
            'writes' => $buffers,
            'deletes' => $deletes,
            'errors' => array_values(array_unique($errors)),
            'warnings' => array_values(array_unique($warnings)),
            'conflicts' => $conflicts,
            'roundTrip' => [
                'products' => $rtProducts,
                'articles' => $rtArticles,
                'slots' => $rtSlots,
            ],
            'countWarnings' => $countWarnings,
            'brokenLinks' => $brokenLinks,
            'unresolvedTokens' => $unresolvedTokens,
            'target_products' => $targetProducts,
            'target_articles' => $targetArticles,
            'region_hashes' => $regionHashes,
            'applied_content_pages' => $appliedContentPages,
        ];
    }

    /**
     * @param array<int, string> $scopes
     * @return array<int, string>
     */
    private function normalizeScopes(array $scopes): array
    {
        if ($scopes === [] || in_array('all', $scopes, true)) {
            return self::ALL_SCOPES;
        }
        $clean = array_values(array_intersect(self::ALL_SCOPES, $scopes));
        return $clean !== [] ? $clean : self::ALL_SCOPES;
    }

    private function normalizeEol(string $s): string
    {
        return str_replace(["\r\n", "\r"], "\n", $s);
    }
}
