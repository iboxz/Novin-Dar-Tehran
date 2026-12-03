<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use DOMDocument;
use DOMElement;
use DOMXPath;
use NdtAdmin\Core\Contracts\GeneratorInterface;
use RuntimeException;

/**
 * Transactional Static Site Generator for Products (Phase 2) & Articles (Phase 3).
 * Renders detail HTML pages and updates ONLY designated NDT:region:* blocks
 * in overview HTML, JS catalog modules, llms*.txt, .htaccess, and Sitemap via SafeWriter.
 */
final class Generator implements GeneratorInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly Database $db,
        private readonly ProductStore $products,
        private readonly ArticleStore $articles,
        private readonly SafeWriter $writer,
        private readonly Registry $registry,
        private readonly Sitemap $sitemap,
        private readonly AuditLog $audit,
        private readonly Logger $logger
    ) {
    }

    /**
     * Render a single product detail HTML page (published file or signed preview).
     *
     * @param array<string, mixed> $product
     * @param array<int, array<string, mixed>> $allPublishedProducts
     */
    public function renderProductHtml(
        array $product,
        array $allPublishedProducts,
        string $baseUrl,
        bool $isPreview = false,
        string $editUrl = ''
    ): string {
        $templatePath = $this->config->viewsPath . DIRECTORY_SEPARATOR . 'product-page.template.php';
        if (!is_file($templatePath)) {
            throw new RuntimeException('قالب صفحهٔ محصول یافت نشد: views/product-page.template.php');
        }

        $renderFn = static function (
            string $tplPath,
            array $product,
            array $allPublishedProducts,
            string $baseUrl,
            bool $isPreview,
            string $editUrl
        ): string {
            ob_start();
            require $tplPath;
            return (string) ob_get_clean();
        };

        return $renderFn($templatePath, $product, $allPublishedProducts, $baseUrl, $isPreview, $editUrl);
    }

    /**
     * Render a single article detail HTML page (published file or signed preview).
     *
     * @param array<string, mixed> $article
     * @param array<int, array<string, mixed>> $allCatalogArticles
     * @param array<string, string> $categoryTitles
     * @param array<string, string> $productTitles
     * @param array<string, array<string, string>> $productsMap
     */
    public function renderArticleHtml(
        array $article,
        array $allCatalogArticles,
        array $categoryTitles,
        array $productTitles,
        string $baseUrl,
        bool $isPreview = false,
        string $editUrl = '',
        array $productsMap = []
    ): string {
        $templatePath = $this->config->viewsPath . DIRECTORY_SEPARATOR . 'article-page.template.php';
        if (!is_file($templatePath)) {
            throw new RuntimeException('قالب صفحهٔ مقاله یافت نشد: views/article-page.template.php');
        }

        if ($productsMap === []) {
            foreach ($this->products->all('product') as $p) {
                $ps = (string) ($p['slug'] ?? '');
                if ($ps === '') {
                    continue;
                }
                $pd = is_array($p['data'] ?? null) ? $p['data'] : [];
                $productsMap[$ps] = [
                    'title' => (string) ($pd['title_fa'] ?? ($p['title'] ?? $ps)),
                    'lead' => (string) ($pd['lead_fa'] ?? ($pd['card_summary_fa'] ?? '')),
                    'cover_image' => basename((string) ($pd['cover_image'] ?? '')),
                ];
            }
        }

        $renderFn = static function (
            string $tplPath,
            array $article,
            array $allCatalogArticles,
            array $categoryTitles,
            array $productTitles,
            string $baseUrl,
            bool $isPreview,
            string $editUrl,
            array $productsMap
        ): string {
            ob_start();
            require $tplPath;
            return (string) ob_get_clean();
        };

        return $renderFn($templatePath, $article, $allCatalogArticles, $categoryTitles, $productTitles, $baseUrl, $isPreview, $editUrl, $productsMap);
    }

    /**
     * Resolve effective canonical base URL: configured base_url in settings, or disk placeholder.
     */
    public function effectiveBaseUrl(): string
    {
        $configured = Validator::normalizeBaseUrl((string) $this->db->getSetting('base_url', ''));
        if ($configured !== '' && Validator::validateBaseUrl($configured) === null) {
            return $configured;
        }
        $detected = Validator::detectRequestBaseUrl();
        if ($detected !== '') {
            $prefix = rtrim($this->config->siteBaseUrlPath, '/');
            $candidate = $prefix !== '' ? ($detected . $prefix) : $detected;
            if (Validator::validateBaseUrl($candidate) === null) {
                return $candidate;
            }
        }
        return 'https://YOUR-DOMAIN.com';
    }

    /**
     * Verify Round-Trip accuracy for currently published product detail pages against
     * product-page.template.php so parser/template drift never corrupts existing pages.
     *
     * @return array{passed: bool, total: int, checked: int, results: array<int, array<string, mixed>>}
     */
    public function verifyRoundTrip(): array
    {
        $published = $this->products->published(true);
        $results = [];
        $passedCount = 0;
        $checked = 0;

        foreach ($published as $product) {
            $slug = (string) ($product['slug'] ?? '');
            $diskPath = $this->config->siteRoot . DIRECTORY_SEPARATOR . 'products' . DIRECTORY_SEPARATOR . $slug . '.html';
            if (!is_file($diskPath)) {
                continue;
            }
            $checked++;
            $diskRaw = (string) @file_get_contents($diskPath);
            $diskHost = $this->detectCanonicalHost($diskRaw) ?: $this->effectiveBaseUrl();

            // Render using the stored published snapshot + all currently published items
            $pubProduct = $product;
            if (!empty($product['published_data']) && is_array($product['published_data'])) {
                $pubProduct['data'] = $product['published_data'];
            }
            $rendered = $this->renderProductHtml($pubProduct, $published, $diskHost, false);

            $mismatch = $this->compareProductDocuments($diskRaw, $rendered);
            $ok = $mismatch === [];
            if ($ok) {
                $passedCount++;
            }

            $results[] = [
                'slug' => $slug,
                'title' => (string) ($product['title'] ?? $slug),
                'ok' => $ok,
                'issues' => $mismatch,
                'diff' => $ok ? [] : SafeWriter::computeDiff($diskRaw, $rendered),
            ];
        }

        return [
            'passed' => $checked === 0 || $passedCount === $checked,
            'total' => $checked,
            'passed_count' => $passedCount,
            'results' => $results,
        ];
    }

    /**
     * Verify Round-Trip accuracy for published articles on disk + articles.html catalog parity.
     *
     * @return array{passed: bool, total: int, passed_count: int, results: array<int, array<string, mixed>>}
     */
    public function verifyArticleRoundTrip(): array
    {
        $this->articles->ensureSeeded();
        $published = $this->articles->published(true);
        $catalog = $this->articles->catalogItems(true);
        $catTitles = $this->articleCategoryTitleMap();
        $prodTitles = $this->productTitleMap();

        $results = [];
        $passedCount = 0;
        $checked = 0;

        foreach ($published as $art) {
            $slug = (string) ($art['slug'] ?? '');
            $diskPath = $this->config->siteRoot . DIRECTORY_SEPARATOR . 'articles' . DIRECTORY_SEPARATOR . $slug . '.html';
            if (!is_file($diskPath)) {
                continue;
            }
            $checked++;
            $diskRaw = (string) @file_get_contents($diskPath);
            $diskHost = $this->detectCanonicalHost($diskRaw, '/articles/') ?: $this->effectiveBaseUrl();

            $pubArt = $art;
            if (!empty($art['published_data']) && is_array($art['published_data'])) {
                $pubArt['data'] = $art['published_data'];
            }
            $rendered = $this->renderArticleHtml($pubArt, $catalog, $catTitles, $prodTitles, $diskHost, false);
            $mismatch = $this->compareArticleDocuments($diskRaw, $rendered);
            $ok = $mismatch === [];
            if ($ok) {
                $passedCount++;
            }

            $results[] = [
                'slug' => $slug,
                'title' => (string) ($art['title'] ?? $slug),
                'ok' => $ok,
                'issues' => $mismatch,
                'diff' => $ok ? [] : SafeWriter::computeDiff($diskRaw, $rendered),
            ];
        }

        return [
            'passed' => $checked === 0 || $passedCount === $checked,
            'total' => $checked,
            'passed_count' => $passedCount,
            'results' => $results,
        ];
    }

    /**
     * Ensure region_state table has baseline hashes for every managed region on disk
     * so clean untouched sites do not report false conflicts on first publish.
     */
    public function syncRegionBaselines(): void
    {
        $pdo = $this->db->pdo();
        $regions = $this->managedRegionsList();
        $check = $pdo->prepare('SELECT last_published_hash FROM region_state WHERE region_key = :r LIMIT 1');
        $insert = $pdo->prepare(
            'INSERT INTO region_state (file_path, region_key, last_published_hash, updated_at)
             VALUES (:f, :r, :h, :ts)
             ON CONFLICT(region_key) DO NOTHING'
        );
        $now = gmdate('Y-m-d\TH:i:s\Z');

        foreach ($regions as [$relFile, $regionKey, $type]) {
            $check->execute([':r' => $regionKey]);
            if ($check->fetchColumn() !== false) {
                continue;
            }
            $raw = $this->writer->readSiteFile($relFile);
            if ($raw === null) {
                continue;
            }
            $inner = $this->extractRegionInner($raw, $regionKey, $type);
            if ($inner === null) {
                continue;
            }
            $insert->execute([
                ':f' => $relFile,
                ':r' => $regionKey,
                ':h' => hash('sha256', $this->normalizeEol($inner)),
                ':ts' => $now,
            ]);
        }
    }

    /**
     * Detect any external manual edits made to managed regions on disk since last publish.
     *
     * @return array<int, array{id: string, file: string, region: string, expected_hash: string, actual_hash: string}>
     */
    public function checkConflicts(?string $scope = null): array
    {
        $this->syncRegionBaselines();
        $pdo = $this->db->pdo();
        $rows = $pdo->query('SELECT file_path, region_key, last_published_hash FROM region_state')->fetchAll();

        $allowedRegions = null;
        if ($scope !== null) {
            $allowedRegions = [];
            foreach ($this->managedRegionsList($scope) as [$rf, $rk]) {
                $allowedRegions[$rf . ':' . $rk] = true;
            }
        }

        $conflicts = [];
        foreach ($rows as $row) {
            $file = (string) $row['file_path'];
            $region = (string) $row['region_key'];
            $expected = (string) $row['last_published_hash'];
            if ($expected === '') {
                continue;
            }
            if ($allowedRegions !== null && !isset($allowedRegions[$file . ':' . $region])) {
                continue;
            }

            $raw = $this->writer->readSiteFile($file);
            if ($raw === null) {
                continue;
            }
            $type = $this->regionSyntaxForFile($file);
            $inner = $this->extractRegionInner($raw, $region, $type);
            if ($inner === null) {
                $conflicts[] = [
                    'id' => $file . ':' . $region,
                    'file' => $file,
                    'region' => $region,
                    'expected_hash' => $expected,
                    'actual_hash' => 'MISSING_MARKER',
                ];
                continue;
            }
            $actual = hash('sha256', $this->normalizeEol($inner));
            if (!hash_equals($expected, $actual)) {
                $conflicts[] = [
                    'id' => $file . ':' . $region,
                    'file' => $file,
                    'region' => $region,
                    'expected_hash' => $expected,
                    'actual_hash' => $actual,
                ];
            }
        }

        return $conflicts;
    }

    /**
     * Preview all pending changes, diffs, validations, conflicts, broken links, and Round-Trip health without writing disk.
     *
     * @return array<string, mixed>
     */
    public function preview(?string $scope = null): array
    {
        $this->products->ensureSeeded();
        $this->articles->ensureSeeded();
        $plan = $this->buildInMemoryPlan([], $scope);
        $roundTrip = $scope === 'articles' ? $this->verifyArticleRoundTrip() : $this->verifyRoundTrip();
        $articleRoundTrip = $scope === 'products' ? ['passed' => true, 'total' => 0, 'passed_count' => 0, 'results' => []] : $this->verifyArticleRoundTrip();
        $conflicts = $this->checkConflicts($scope);
        $countWarnings = $scope === 'articles' ? [] : $this->products->scanCountWarnings();
        $linkReport = $this->scanBrokenLinks($plan['writes'], $plan['deletes']);

        $diffs = [];
        foreach ($plan['writes'] as $relPath => $newContent) {
            $oldContent = $this->writer->readSiteFile($relPath) ?? '';
            if ($this->normalizeEol($oldContent) !== $this->normalizeEol($newContent)) {
                $diffs[] = [
                    'file' => $relPath,
                    'action' => $oldContent === '' ? 'create' : 'update',
                    'diff' => SafeWriter::computeDiff($oldContent, $newContent),
                ];
            }
        }
        foreach ($plan['deletes'] as $relPath) {
            $diffs[] = [
                'file' => $relPath,
                'action' => 'delete',
                'diff' => [['type' => 'del', 'old_line' => 1, 'new_line' => null, 'text' => 'حذف فایل ' . $relPath]],
            ];
        }

        return [
            'ok' => $plan['errors'] === [],
            'errors' => $plan['errors'],
            'warnings' => $plan['warnings'] ?? [],
            'roundTrip' => $roundTrip,
            'articleRoundTrip' => $articleRoundTrip,
            'conflicts' => $conflicts,
            'countWarnings' => $countWarnings,
            'brokenLinks' => $linkReport,
            'changes_count' => count($diffs),
            'diffs' => $diffs,
            'published_count' => count($plan['target_products']),
            'published_articles_count' => count($plan['target_articles']),
        ];
    }

    /**
     * Transactionally publish all target products across HTML detail pages, overview HTMLs,
     * JS modules, .htaccess redirects, and Sitemap with pre-write snapshots & auto-rollback.
     *
     * @param array<string, string> $conflictChoices map of 'file:region' => 'overwrite'|'keep'|'abort'
     * @return array<string, mixed>
     */
    public function publish(
        ?string $scope = null,
        int $actorUserId = 0,
        string $actorUsername = 'system',
        array $conflictChoices = []
    ): array {
        $this->products->ensureSeeded();
        $this->articles->ensureSeeded();

        // 1. Round-Trip verification gate
        if ($scope !== 'articles') {
            $roundTrip = $this->verifyRoundTrip();
            if (!$roundTrip['passed']) {
                return [
                    'ok' => false,
                    'errors' => ['آزمون تطابق قالب (Round-Trip) برای یک یا چند صفحهٔ محصول ناموفق بود. پیش از انتشار، گزارش تطابق را بررسی کنید.'],
                    'roundTrip' => $roundTrip,
                ];
            }
        }
        if ($scope !== 'products') {
            $artRoundTrip = $this->verifyArticleRoundTrip();
            if (!$artRoundTrip['passed']) {
                return [
                    'ok' => false,
                    'errors' => ['آزمون تطابق قالب (Round-Trip) برای مقالات ناموفق بود. پیش از انتشار، گزارش تطابق را بررسی کنید.'],
                    'roundTrip' => $artRoundTrip,
                ];
            }
        }

        // 2. External conflict gate
        $conflicts = $this->checkConflicts($scope);
        $skipRegions = [];
        if ($conflicts !== []) {
            foreach ($conflicts as $c) {
                $id = $c['id'];
                $choice = $conflictChoices[$id] ?? 'abort';
                if ($choice === 'abort') {
                    return [
                        'ok' => false,
                        'errors' => ['تغییرات خارجی (دستی) روی برخی بخش‌های مدیریت‌شده شناسایی شد. تکلیف هر مورد را مشخص کنید (بازنویسی یا حفظ نسخهٔ فعلی دیسک).'],
                        'conflicts' => $conflicts,
                    ];
                }
                if ($choice === 'keep') {
                    $skipRegions[$id] = true;
                }
            }
        }

        // 3. Build complete in-memory target outputs & validate everything before touching disk
        $plan = $this->buildInMemoryPlan($skipRegions, $scope);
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

        // 4. Snapshot before any disk mutation
        $snapshotId = 'pub_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3));
        $affectedPaths = array_values(array_unique(array_merge(
            array_keys($filesToWrite),
            $filesToDelete,
            ['sitemap.xml']
        )));
        $this->createSnapshot($snapshotId, $affectedPaths, $actorUsername);

        // 5. Execute writes & deletes with immediate rollback on exception
        try {
            $pdo = $this->db->pdo();
            $hashesBefore = [];
            foreach ($pdo->query('SELECT region_key, last_published_hash FROM region_state')->fetchAll() as $rs) {
                $hashesBefore[(string) $rs['region_key']] = (string) $rs['last_published_hash'];
            }

            foreach ($filesToWrite as $relPath => $content) {
                $this->writer->writeSiteFile($relPath, $content);
            }
            foreach ($filesToDelete as $relPath) {
                $this->writer->deleteSiteFile($relPath);
            }

            // Mark published states in SQLite
            $pdo->beginTransaction();
            try {
                foreach ($plan['target_products'] as $prod) {
                    $this->products->markPublishedInDb((int) $prod['id']);
                }
                foreach ($plan['target_articles'] as $art) {
                    $this->articles->markPublishedInDb((int) $art['id']);
                }
                // Record updated region_state hashes
                $now = gmdate('Y-m-d\TH:i:s\Z');
                $upsertRegion = $pdo->prepare(
                    'INSERT INTO region_state (file_path, region_key, last_published_hash, updated_at)
                     VALUES (:f, :r, :h, :ts)
                     ON CONFLICT(region_key) DO UPDATE SET
                       file_path = excluded.file_path,
                       last_published_hash = excluded.last_published_hash,
                       updated_at = excluded.updated_at'
                );
                foreach ($plan['region_hashes'] as $keyPair => $hash) {
                    [$f, $r] = explode(':', $keyPair, 2);
                    $upsertRegion->execute([':f' => $f, ':r' => $r, ':h' => $hash, ':ts' => $now]);
                }
                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }

            // Refresh Registry and rebuild Sitemap
            $this->registry->scan();
            $warningsList = $plan['warnings'] ?? [];
            $baseUrl = $this->effectiveBaseUrl();
            if ($baseUrl !== '' && !str_contains($baseUrl, 'YOUR-DOMAIN.com') && Validator::validateBaseUrl($baseUrl) === null) {
                $sRes = $this->sitemap->generate($baseUrl, true, $actorUserId, $actorUsername);
                if (empty($sRes['ok'])) {
                    $warningsList[] = 'انتشار انجام شد اما بازسازی نقشهٔ سایت با خطا مواجه شد: ' . implode(' ', $sRes['errors'] ?? []);
                }
            } else {
                $warningsList[] = 'انتشار فایل‌ها انجام شد. برای بازسازی خودکار sitemap.xml، دامنهٔ اصلی را در تنظیمات وارد کنید.';
            }

            // Record publish log
            $summaryParts = [];
            if ($scope !== 'articles') {
                $summaryParts[] = count($plan['target_products']) . ' محصول';
            }
            if ($scope !== 'products') {
                $summaryParts[] = count($plan['target_articles']) . ' مقاله';
            }
            $summary = sprintf(
                'انتشار %s (%d فایل نوشته‌شده، %d فایل حذف‌شده)',
                implode(' و ', $summaryParts),
                count($filesToWrite),
                count($filesToDelete)
            );
            $changedFiles = array_merge(
                array_keys($filesToWrite),
                array_map(static fn (string $d): string => '-' . $d, $filesToDelete)
            );
            $logStmt = $pdo->prepare(
                'INSERT INTO publish_log (snapshot_id, user_id, username, action, summary, files_json, hashes_before_json, hashes_after_json, snapshot_path, created_at)
                 VALUES (:sid, :uid, :uname, :act, :sum, :files, :hb, :ha, :spath, :ts)'
            );
            $logStmt->execute([
                ':sid' => $snapshotId,
                ':uid' => $actorUserId ?: null,
                ':uname' => $actorUsername,
                ':act' => 'published',
                ':sum' => $summary,
                ':files' => json_encode($changedFiles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]',
                ':hb' => json_encode($hashesBefore, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                ':ha' => json_encode($plan['region_hashes'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                ':spath' => 'snapshots/' . $snapshotId,
                ':ts' => gmdate('Y-m-d\TH:i:s\Z'),
            ]);

            $this->audit->record($actorUserId ?: null, $actorUsername, $scope === 'articles' ? 'articles_published' : 'products_published', 'publish', $snapshotId, [
                'scope' => $scope ?? 'all',
                'written' => array_keys($filesToWrite),
                'deleted' => $filesToDelete,
                'published_products' => count($plan['target_products']),
                'published_articles' => count($plan['target_articles']),
            ]);

            return [
                'ok' => true,
                'snapshot_id' => $snapshotId,
                'written' => array_keys($filesToWrite),
                'deleted' => $filesToDelete,
                'published_count' => count($plan['target_products']),
                'published_articles_count' => count($plan['target_articles']),
                'warning' => $warningsList !== [] ? implode(' | ', $warningsList) : null,
            ];
        } catch (\Throwable $e) {
            $this->logger->error('generator', 'Publish failed; rolling back snapshot', [
                'snapshot_id' => $snapshotId,
                'error' => $e->getMessage(),
            ]);
            try {
                $this->restoreSnapshotFiles($snapshotId);
            } catch (\Throwable $rbErr) {
                $this->logger->error('generator', 'Automatic rollback failed', ['error' => $rbErr->getMessage()]);
            }
            return [
                'ok' => false,
                'errors' => ['خطا هنگام انتشار فایل‌ها (بازگشت خودکار به وضعیت قبل انجام شد): ' . $e->getMessage()],
            ];
        }
    }

    /**
     * Roll back site files to a recorded snapshot.
     *
     * @return array{ok: bool, restored?: int, error?: string}
     */
    public function rollback(string $snapshotId, int $actorUserId = 0, string $actorUsername = 'system'): array
    {
        if (!preg_match('/^pub_[0-9_]+_[a-f0-9]+$/', $snapshotId)) {
            return ['ok' => false, 'error' => 'شناسهٔ اسنپ‌شات نامعتبر است.'];
        }

        try {
            $restored = $this->restoreSnapshotFiles($snapshotId);
            // Update region_state hashes to match restored disk files
            $pdo = $this->db->pdo();
            $now = gmdate('Y-m-d\TH:i:s\Z');
            $upd = $pdo->prepare(
                'INSERT INTO region_state (file_path, region_key, last_published_hash, updated_at)
                 VALUES (:f, :r, :h, :ts)
                 ON CONFLICT(region_key) DO UPDATE SET
                   file_path = excluded.file_path,
                   last_published_hash = excluded.last_published_hash,
                   updated_at = excluded.updated_at'
            );
            foreach ($this->managedRegionsList() as [$relFile, $regionKey, $type]) {
                $raw = $this->writer->readSiteFile($relFile);
                if ($raw === null) {
                    continue;
                }
                $inner = $this->extractRegionInner($raw, $regionKey, $type);
                if ($inner !== null) {
                    $upd->execute([':f' => $relFile, ':r' => $regionKey, ':h' => hash('sha256', $this->normalizeEol($inner)), ':ts' => $now]);
                }
            }

            $this->registry->scan();
            $baseUrl = $this->effectiveBaseUrl();
            if ($baseUrl !== '' && !str_contains($baseUrl, 'YOUR-DOMAIN.com') && Validator::validateBaseUrl($baseUrl) === null) {
                $this->sitemap->generate($baseUrl, true, $actorUserId, $actorUsername);
            }

            $stmt = $pdo->prepare('UPDATE publish_log SET action = :act WHERE snapshot_id = :sid');
            $stmt->execute([':act' => 'rolled_back', ':sid' => $snapshotId]);

            $this->audit->record($actorUserId ?: null, $actorUsername, 'publish_rolled_back', 'publish', $snapshotId, [
                'restored_files' => $restored,
            ]);

            return ['ok' => true, 'restored' => $restored];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'خطا در بازگردانی اسنپ‌شات: ' . $e->getMessage()];
        }
    }

    /**
     * Fetch recent publish history rows.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listPublishHistory(int $limit = 30): array
    {
        $stmt = $this->db->pdo()->prepare('SELECT * FROM publish_log ORDER BY id DESC LIMIT :lim');
        $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    // =========================================================================
    // In-Memory Full Plan Builder
    // =========================================================================

    /**
     * Persist published DB flags & region_state hashes inside a transaction (reused by Publisher).
     *
     * @param array<int, array<string, mixed>> $targetProducts
     * @param array<int, array<string, mixed>> $targetArticles
     * @param array<string, string> $regionHashes
     */
    public function markPublishedState(array $targetProducts, array $targetArticles, array $regionHashes): void
    {
        $pdo = $this->db->pdo();
        $pdo->beginTransaction();
        try {
            foreach ($targetProducts as $prod) {
                $this->products->markPublishedInDb((int) $prod['id']);
            }
            foreach ($targetArticles as $art) {
                $this->articles->markPublishedInDb((int) $art['id']);
            }
            $now = gmdate('Y-m-d\TH:i:s\Z');
            $upsertRegion = $pdo->prepare(
                'INSERT INTO region_state (file_path, region_key, last_published_hash, updated_at)
                 VALUES (:f, :r, :h, :ts)
                 ON CONFLICT(region_key) DO UPDATE SET
                   file_path = excluded.file_path,
                   last_published_hash = excluded.last_published_hash,
                   updated_at = excluded.updated_at'
            );
            foreach ($regionHashes as $keyPair => $hash) {
                [$f, $r] = explode(':', $keyPair, 2);
                $upsertRegion->execute([':f' => $f, ':r' => $r, ':h' => $hash, ':ts' => $now]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<string, bool> $skipRegions
     * @return array{writes: array<string, string>, deletes: array<int, string>, errors: array<int, string>, warnings: array<int, string>, target_products: array<int, array<string, mixed>>, target_articles: array<int, array<string, mixed>>, region_hashes: array<string, string>}
     */
    public function buildInMemoryPlan(array $skipRegions = [], ?string $scope = null): array
    {
        $includeProducts = $scope === null || $scope === 'products';
        $includeArticles = $scope === null || $scope === 'articles';

        $allProducts = $this->products->all('product');
        $targetProducts = [];
        $activeProductSlugs = [];
        foreach ($allProducts as $p) {
            if ($p['status'] === ProductStore::STATUS_PUBLISHED) {
                $p['data'] = $p['draft_data'];
                $targetProducts[] = $p;
                $activeProductSlugs[(string) $p['slug']] = true;
            }
        }

        $allArticles = $this->articles->all('article');
        $targetArticles = [];
        $catalogArticles = [];
        $activeArticleSlugs = [];
        $legacyCardSlugs = [];
        foreach ($allArticles as $a) {
            if ($a['status'] === ArticleStore::STATUS_PUBLISHED) {
                $a['data'] = $a['draft_data'];
                $targetArticles[] = $a;
                $catalogArticles[] = $a;
                $activeArticleSlugs[(string) $a['slug']] = true;
            } elseif ($a['status'] === ArticleStore::STATUS_LEGACY_CARD) {
                $a['data'] = $a['draft_data'];
                $catalogArticles[] = $a;
                $legacyCardSlugs[(string) $a['slug']] = true;
            }
        }
        // Sort catalog articles: featured first, then published_at ASC (matches articles.html order cleanly)
        usort($catalogArticles, static function (array $x, array $y): int {
            $fx = !empty($x['featured']) ? 1 : 0;
            $fy = !empty($y['featured']) ? 1 : 0;
            if ($fx !== $fy) {
                return $fy <=> $fx;
            }
            return strcmp((string) ($x['published_at'] ?? ''), (string) ($y['published_at'] ?? ''));
        });

        $productCategories = $this->products->categories();
        $articleCategories = $this->articles->categories();
        $articleCatTitles = $this->articleCategoryTitleMap();
        $productTitles = $this->productTitleMap($targetProducts);

        $baseUrl = $this->effectiveBaseUrl();
        $writes = [];
        $deletes = [];
        $errors = [];
        $warnings = [];
        $regionHashes = [];

        if ($includeProducts && $targetProducts === []) {
            $errors[] = 'حداقل یک محصول با وضعیت «منتشرشده» باید وجود داشته باشد.';
        }

        $applyRegions = function (string $relFile, array $regions, string $syntax, bool $optional = false) use (&$writes, &$errors, &$warnings, &$regionHashes, $skipRegions): void {
            $orig = $writes[$relFile] ?? $this->writer->readSiteFile($relFile);
            if ($orig === null) {
                if ($optional) {
                    $warnings[] = "فایل اختیاری {$relFile} یافت نشد و به‌روزرسانی نشد.";
                }
                return;
            }
            $updated = $orig;
            foreach ($regions as $regionKey => $inner) {
                $pairId = $relFile . ':' . $regionKey;
                if (!empty($skipRegions[$pairId])) {
                    continue;
                }
                $replaced = $this->replaceRegionInner($updated, $regionKey, $inner, $syntax);
                if ($replaced === null) {
                    if ($optional) {
                        $warnings[] = "مارکر «{$regionKey}» در فایل {$relFile} وجود ندارد (نادیده گرفته شد).";
                        continue;
                    }
                    $errors[] = "مارکر «{$regionKey}» در فایل {$relFile} یافت نشد.";
                    return;
                }
                $updated = $replaced;
                $regionHashes[$pairId] = hash('sha256', $this->normalizeEol($inner));
            }
            if ($syntax === 'html') {
                $vErr = $this->validateHtmlDocument($relFile, $updated);
                if ($vErr !== null) {
                    $errors[] = $vErr;
                    return;
                }
            } elseif ($syntax === 'js') {
                $vErr = $this->validateJsDocument($relFile, $updated);
                if ($vErr !== null) {
                    $errors[] = $vErr;
                    return;
                }
            }
            $writes[$relFile] = $updated;
        };

        // ---------------------------------------------------------------------
        // Products Plan (Phase 2)
        // ---------------------------------------------------------------------
        if ($includeProducts && $targetProducts !== []) {
            foreach ($targetProducts as $product) {
                $slug = (string) $product['slug'];
                $html = $this->renderProductHtml($product, $targetProducts, $baseUrl, false);
                $vErr = $this->validateHtmlDocument('products/' . $slug . '.html', $html);
                if ($vErr !== null) {
                    $errors[] = $vErr;
                }
                $writes['products/' . $slug . '.html'] = $html;
            }

            $productsDir = $this->config->siteRoot . DIRECTORY_SEPARATOR . 'products';
            if (is_dir($productsDir)) {
                foreach (glob($productsDir . DIRECTORY_SEPARATOR . '*.html') ?: [] as $absFile) {
                    $slug = basename($absFile, '.html');
                    if (!isset($activeProductSlugs[$slug])) {
                        $deletes[] = 'products/' . $slug . '.html';
                    }
                }
            }

            $applyRegions('products.html', [
                'products_jsonld' => $this->renderProductsHtmlJsonLd($targetProducts, $baseUrl),
                'products_filters' => $this->renderProductsFiltersHtml($productCategories),
                'catalog_cards' => $this->renderCatalogCardsHtml($targetProducts, $productCategories),
                'products_noscript_nav' => $this->renderProductsNoscriptNav($targetProducts),
            ], 'html');

            $applyRegions('index.html', [
                'home_jsonld' => $this->renderHomeJsonLd($targetProducts, $baseUrl),
                'home_catalog_nav' => $this->renderHomeCatalogNav($targetProducts, 'fa'),
                'home_services' => $this->renderHomeServices($targetProducts, 'fa'),
                'home_quote_options' => $this->renderQuoteOptions($targetProducts, 'fa'),
            ], 'html', true);

            $enProducts = array_values(array_filter($targetProducts, static fn ($p) => !empty($p['data']['en']['enabled'])));
            if ($enProducts !== []) {
                $applyRegions('en/index.html', [
                    'en_jsonld' => $this->renderEnJsonLd($enProducts, $baseUrl),
                    'en_catalog_nav' => $this->renderHomeCatalogNav($enProducts, 'en'),
                    'en_services' => $this->renderHomeServices($enProducts, 'en'),
                    'en_quote_options' => $this->renderQuoteOptions($enProducts, 'en'),
                    'en_noscript_nav' => $this->renderEnNoscriptNav($enProducts),
                ], 'html');
            }

            $applyRegions('contact.html', [
                'contact_quote_options' => $this->renderQuoteOptions($targetProducts, 'fa', '              '),
            ], 'html');

            $applyRegions('src/chrome.js', [
                'chrome_services_fa' => $this->renderChromeServicesJs($targetProducts, 'fa'),
                'chrome_services_en' => $this->renderChromeServicesJs($enProducts !== [] ? $enProducts : $targetProducts, 'en'),
            ], 'js');

            $applyRegions('src/products.js', [
                'products_catalog_js' => $this->renderProductsCatalogJs($targetProducts),
            ], 'js');

            $applyRegions('src/gallery.js', [
                'gallery_images_fa' => $this->renderGalleryImagesJs($targetProducts, 'fa'),
                'gallery_images_en' => $this->renderGalleryImagesJs($enProducts !== [] ? $enProducts : $targetProducts, 'en'),
            ], 'js');

            $applyRegions('src/ui.js', [
                'ui_product_details_en' => $this->renderUiProductDetailsEnJs($enProducts !== [] ? $enProducts : $targetProducts),
            ], 'js');

            $applyRegions('llms-full.txt', [
                'llms_full_products' => $this->renderLlmsFullProducts($targetProducts, $baseUrl),
            ], 'text', true);
        }

        // ---------------------------------------------------------------------
        // Articles Plan (Phase 3)
        // ---------------------------------------------------------------------
        if ($includeArticles) {
            foreach ($targetArticles as $article) {
                $slug = (string) $article['slug'];
                $d = is_array($article['data'] ?? null) ? $article['data'] : [];
                $placeholders = ArticleStore::detectPlaceholders(array_merge($d, ['slug' => $slug]));
                if ($placeholders !== []) {
                    $errors[] = "مقالهٔ «{$article['title']}» هنوز دارای متن نمونه/جایگزین است (" . implode('، ', $placeholders) . ') و قابل انتشار نیست.';
                }
                $metrics = ArticleStore::computeMetrics($d);
                if ($metrics['h2_count'] < 3) {
                    $errors[] = "مقالهٔ «{$article['title']}» باید حداقل ۳ زیرتیتر H2 داشته باشد.";
                }
                if (trim((string) ($d['cover_image'] ?? '')) === '' || trim((string) ($d['cover_alt'] ?? '')) === '') {
                    $errors[] = "مقالهٔ «{$article['title']}» فاقد تصویر کاور یا متن Alt کاور است.";
                }

                $html = $this->renderArticleHtml($article, $catalogArticles, $articleCatTitles, $productTitles, $baseUrl, false);
                $vErr = $this->validateHtmlDocument('articles/' . $slug . '.html', $html);
                if ($vErr !== null) {
                    $errors[] = $vErr;
                }
                $writes['articles/' . $slug . '.html'] = $html;
            }

            // Orphan articles/*.html cleanup
            $articlesDir = $this->config->siteRoot . DIRECTORY_SEPARATOR . 'articles';
            if (is_dir($articlesDir)) {
                foreach (glob($articlesDir . DIRECTORY_SEPARATOR . '*.html') ?: [] as $absFile) {
                    $slug = basename($absFile, '.html');
                    if ($slug !== '' && !isset($activeArticleSlugs[$slug])) {
                        $deletes[] = 'articles/' . $slug . '.html';
                    }
                }
            }

            // articles.html
            $applyRegions('articles.html', [
                'articles_jsonld' => $this->renderArticlesHtmlJsonLd($catalogArticles, $baseUrl),
                'articles_filters' => $this->renderArticlesFiltersHtml($articleCategories),
                'articles_list' => $this->renderArticlesListHtml($catalogArticles, $articleCatTitles),
            ], 'html');

            // Optional index.html:home_articles
            $indexRaw = $writes['index.html'] ?? $this->writer->readSiteFile('index.html') ?? '';
            if (str_contains($indexRaw, 'NDT:region:home_articles:start')) {
                $applyRegions('index.html', [
                    'home_articles' => $this->renderHomeArticlesHtml($catalogArticles, $articleCatTitles),
                ], 'html', true);
            } else {
                $warnings[] = 'مارکر home_articles در index.html یافت نشد؛ بخش مقالات صفحهٔ اصلی تغییر داده نشد.';
            }

            // llms.txt & llms-full.txt
            $applyRegions('llms.txt', [
                'llms_articles' => $this->renderLlmsArticles($targetArticles, $baseUrl),
            ], 'text', true);

            $applyRegions('llms-full.txt', [
                'llms_full_articles' => $this->renderLlmsFullArticles($targetArticles, $articleCatTitles, $baseUrl),
            ], 'text', true);

            // Check internal links inside target published articles before touching disk
            $articleLinkIssues = $this->scanBrokenLinks($writes, $deletes, true);
            foreach ($articleLinkIssues['errors'] as $li) {
                $errors[] = 'لینک داخلی نامعتبر در ' . $li['source'] . ' ← ' . $li['href'] . ' (' . $li['reason'] . ')';
            }
        }

        // Unified Root .htaccess 301 Redirects (Products + Articles; excludes custom seo: redirects managed by Seo)
        $redirects = array_values(array_filter(
            $this->products->redirects(),
            static fn (array $r): bool => !str_starts_with((string) ($r['reason'] ?? ''), 'seo:')
        ));
        $existingHtaccess = $this->writer->readSiteFile('.htaccess');
        if ($redirects !== [] || ($existingHtaccess !== null && str_contains($existingHtaccess, 'NDT:region:product_redirects:start'))) {
            $htBody = $this->renderHtaccessRedirects($redirects);
            if ($existingHtaccess === null) {
                $writes['.htaccess'] = "# NDT:region:product_redirects:start\n" . $htBody . "\n# NDT:region:product_redirects:end\n";
            } elseif (str_contains($existingHtaccess, 'NDT:region:product_redirects:start')) {
                $updatedHt = $this->replaceRegionInner($existingHtaccess, 'product_redirects', $htBody, 'hash');
                if ($updatedHt !== null) {
                    $writes['.htaccess'] = $updatedHt;
                }
            } else {
                $writes['.htaccess'] = "# NDT:region:product_redirects:start\n" . $htBody . "\n# NDT:region:product_redirects:end\n\n" . $existingHtaccess;
            }
            $regionHashes['.htaccess:product_redirects'] = hash('sha256', $this->normalizeEol($htBody));
        }

        return [
            'writes' => $writes,
            'deletes' => $deletes,
            'errors' => $errors,
            'warnings' => $warnings,
            'target_products' => $includeProducts ? $targetProducts : [],
            'target_articles' => $includeArticles ? $targetArticles : [],
            'region_hashes' => $regionHashes,
        ];
    }

    // =========================================================================
    // Region Renderers
    // =========================================================================

    /**
     * @param array<int, array<string, mixed>> $products
     */
    private function renderProductsHtmlJsonLd(array $products, string $baseUrl): string
    {
        $items = [];
        $pos = 1;
        foreach ($products as $p) {
            $slug = (string) $p['slug'];
            $d = is_array($p['data'] ?? null) ? $p['data'] : [];
            $seo = is_array($d['seo'] ?? null) ? $d['seo'] : [];
            $cover = $this->resolveProductCoverImage($d);
            $imgUrl = $cover !== ''
                ? ($baseUrl . '/assets/projects-images/' . rawurlencode($cover))
                : ($baseUrl . '/assets/logo/NDT-logo-white-bg.png');
            $items[] = [
                '@type' => 'ListItem',
                'position' => $pos++,
                'item' => [
                    '@type' => 'Service',
                    'name' => (string) (($d['title_fa'] ?? '') !== '' ? $d['title_fa'] : $p['title']),
                    'description' => (string) ($seo['jsonld_list_desc'] ?? ($d['catalog_use_fa'] ?? '')),
                    'url' => $baseUrl . '/products/' . $slug,
                    'image' => $imgUrl,
                    'provider' => ['@id' => $baseUrl . '/#organization'],
                ],
            ];
        }

        $doc = [
            '@context' => 'https://schema.org',
            '@graph' => [
                $this->localBusinessNode($baseUrl, false, false),
                [
                    '@type' => 'WebSite',
                    '@id' => $baseUrl . '/#website',
                    'url' => $baseUrl . '/',
                    'name' => 'نوین درب تهران',
                    'inLanguage' => 'fa-IR',
                    'publisher' => ['@id' => $baseUrl . '/#organization'],
                ],
                [
                    '@type' => 'CollectionPage',
                    '@id' => $baseUrl . '/products#webpage',
                    'url' => $baseUrl . '/products',
                    'name' => 'محصولات و خدمات | نوین درب تهران',
                    'description' => 'نصب، فروش، عیب‌یابی و سرویس دوره‌ای هفت خانوادهٔ درب‌های اتوماتیک و حفاظتی در تهران.',
                    'inLanguage' => 'fa-IR',
                    'isPartOf' => ['@id' => $baseUrl . '/#website'],
                    'breadcrumb' => ['@id' => $baseUrl . '/products#breadcrumb'],
                    'mainEntity' => ['@id' => $baseUrl . '/products#product-list'],
                ],
                [
                    '@type' => 'BreadcrumbList',
                    '@id' => $baseUrl . '/products#breadcrumb',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'صفحه اصلی', 'item' => $baseUrl . '/'],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => 'محصولات و خدمات', 'item' => $baseUrl . '/products'],
                    ],
                ],
                [
                    '@type' => 'ItemList',
                    '@id' => $baseUrl . '/products#product-list',
                    'name' => 'سبد محصولات و راهکارهای نوین درب تهران',
                    'numberOfItems' => count($items),
                    'itemListElement' => $items,
                ],
            ],
        ];

        $json = json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return "<script type=\"application/ld+json\">\n" . $json . "\n</script>";
    }

    /**
     * @param array<int, array<string, mixed>> $categories
     */
    private function renderProductsFiltersHtml(array $categories): string
    {
        $lines = ['          <button class="filter-btn" type="button" data-filter="all" aria-pressed="true">همه</button>'];
        foreach ($categories as $cat) {
            $k = View::e((string) $cat['key']);
            $t = View::e((string) $cat['title_fa']);
            $lines[] = '          <button class="filter-btn" type="button" data-filter="' . $k . '" aria-pressed="false">' . $t . '</button>';
        }
        return implode("\n", $lines);
    }

    /**
     * @param array<int, array<string, mixed>> $products
     * @param array<int, array<string, mixed>> $categories
     */
    private function renderCatalogCardsHtml(array $products, array $categories): string
    {
        $catLabels = [];
        foreach ($categories as $cat) {
            $catLabels[(string) $cat['key']] = (string) $cat['meta_label_fa'];
        }

        $cards = [];
        foreach ($products as $idx => $p) {
            $num = str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT);
            $slug = View::e((string) $p['slug']);
            $d = $p['data'];
            $cats = (array) ($d['catalog_categories'] ?? ['vehicle']);
            $catAttr = View::e(implode(' ', $cats));
            $cover = $this->resolveProductCoverImage($d);
            $cardImgSrc = View::e($cover !== '' ? ('./assets/projects-images/' . rawurlencode($cover)) : './assets/logo/NDT-logo-white-bg.png');
            $coverAlt = View::e((string) ($d['cover_alt'] ?? ($d['title_fa'] ?? '')));
            $w = (int) ($d['cover_width'] ?? 1200);
            $h = (int) ($d['cover_height'] ?? 896);
            $loading = $idx < 3 ? 'eager' : 'lazy';
            $fetchPrio = $idx === 0 ? ' fetchpriority="high"' : '';
            $metaLabel = (string) ($d['catalog_meta_label_fa'] ?? ($catLabels[$cats[0] ?? ''] ?? 'محصول تخصصی'));
            $title = View::e((string) ($d['title_fa'] ?? $p['title']));
            $use = View::e((string) ($d['catalog_use_fa'] ?? ''));
            $features = (array) ($d['catalog_features'] ?? []);

            $featLines = [];
            foreach ($features as $feat) {
                $featLines[] = '            <li>' . View::e((string) $feat) . '</li>';
            }
            $featHtml = $featLines !== []
                ? "\n          <ul class=\"product-card-features\">\n" . implode("\n", $featLines) . "\n          </ul>"
                : '';

            $cards[] = "      <article id=\"product-{$num}\" class=\"product-card\" data-category=\"{$catAttr}\">\n"
                . "        <a class=\"product-card-media\" href=\"./products/{$slug}\">\n"
                . "          <img src=\"{$cardImgSrc}\" alt=\"{$coverAlt}\" width=\"{$w}\" height=\"{$h}\" sizes=\"(max-width: 63.99em) 100vw, 33vw\" loading=\"{$loading}\"{$fetchPrio} decoding=\"async\">\n"
                . "        </a>\n"
                . "        <div class=\"product-card-body\">\n"
                . "          <div class=\"product-card-meta\">\n"
                . "            <span>" . View::e($metaLabel) . "</span>\n"
                . "          </div>\n"
                . "          <h2 class=\"product-card-title\"><a href=\"./products/{$slug}\">{$title}</a></h2>\n"
                . "          <p class=\"product-card-use\">{$use}</p>{$featHtml}\n"
                . "        </div>\n"
                . "        <div class=\"product-card-actions\">\n"
                . "          <a class=\"btn btn--primary\" href=\"./products/{$slug}\">جزئیات</a>\n"
                . "          <a class=\"btn btn--secondary\" href=\"./contact?service={$slug}\">مشاوره</a>\n"
                . "        </div>\n"
                . "      </article>";
        }

        return implode("\n\n", $cards);
    }

    /**
     * @param array<int, array<string, mixed>> $products
     */
    private function renderProductsNoscriptNav(array $products): string
    {
        $lines = [];
        foreach ($products as $p) {
            $slug = View::e((string) $p['slug']);
            $title = View::e((string) ($p['data']['title_fa'] ?? $p['title']));
            $lines[] = "      <a href=\"./products/{$slug}\">{$title}</a> |";
        }
        return implode("\n", $lines);
    }

    /**
     * @param array<int, array<string, mixed>> $products
     */
    private function renderHomeJsonLd(array $products, string $baseUrl): string
    {
        $items = [];
        $pos = 1;
        foreach ($products as $p) {
            $slug = (string) $p['slug'];
            $d = $p['data'];
            $seo = $d['seo'] ?? [];
            $items[] = [
                '@type' => 'ListItem',
                'position' => $pos++,
                'item' => [
                    '@type' => 'Service',
                    'name' => (string) ($d['title_fa'] ?? $p['title']),
                    'description' => (string) ($seo['home_jsonld_desc'] ?? ($d['home_summary_fa'] ?? '')),
                    'url' => $baseUrl . '/products/' . $slug,
                    'provider' => ['@id' => $baseUrl . '/#organization'],
                    'areaServed' => ['@type' => 'City', 'name' => 'تهران'],
                ],
            ];
        }

        $doc = [
            '@context' => 'https://schema.org',
            '@graph' => [
                $this->localBusinessNode($baseUrl, false, true),
                [
                    '@type' => 'WebSite',
                    '@id' => $baseUrl . '/#website',
                    'url' => $baseUrl . '/',
                    'name' => 'نوین درب تهران',
                    'inLanguage' => 'fa-IR',
                    'publisher' => ['@id' => $baseUrl . '/#organization'],
                ],
                [
                    '@type' => 'WebPage',
                    '@id' => $baseUrl . '/#webpage',
                    'url' => $baseUrl . '/',
                    'name' => 'نوین درب تهران | فروش، نصب و سرویس درب‌های اتوماتیک',
                    'description' => 'فروش، نصب، تعمیر و سرویس دوره‌ای جک پارکینگی، درب شیشه‌ای اتوماتیک، کرکره برقی، راهبند، شیشه بالکنی، فولدینگ و سکشنال با بازدید فنی در تهران.',
                    'inLanguage' => 'fa-IR',
                    'isPartOf' => ['@id' => $baseUrl . '/#website'],
                    'about' => ['@id' => $baseUrl . '/#organization'],
                    'mainEntity' => ['@id' => $baseUrl . '/#services'],
                ],
                [
                    '@type' => 'ItemList',
                    '@id' => $baseUrl . '/#services',
                    'name' => 'محصولات و خدمات درب‌های اتوماتیک نوین درب تهران',
                    'numberOfItems' => count($items),
                    'itemListElement' => $items,
                ],
            ],
        ];

        return "<script type=\"application/ld+json\">\n" . json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n</script>";
    }

    /**
     * @param array<int, array<string, mixed>> $products
     */
    private function renderEnJsonLd(array $products, string $baseUrl): string
    {
        $items = [];
        $pos = 1;
        foreach ($products as $p) {
            $slug = (string) $p['slug'];
            $en = $p['data']['en'] ?? [];
            $items[] = [
                '@type' => 'ListItem',
                'position' => $pos++,
                'item' => [
                    '@type' => 'Service',
                    'name' => (string) ($en['title'] ?? $slug),
                    'description' => (string) ($en['jsonld_description'] ?? ($en['home_summary'] ?? '')),
                    'url' => $baseUrl . '/en/#svc-' . $slug,
                    'provider' => ['@id' => $baseUrl . '/#organization'],
                    'areaServed' => ['@type' => 'City', 'name' => 'Tehran'],
                ],
            ];
        }

        $doc = [
            '@context' => 'https://schema.org',
            '@graph' => [
                $this->localBusinessNode($baseUrl, true, true),
                [
                    '@type' => 'WebSite',
                    '@id' => $baseUrl . '/#website',
                    'url' => $baseUrl . '/',
                    'name' => 'NDT - Novin Darb Tehran',
                    'inLanguage' => 'en-US',
                    'publisher' => ['@id' => $baseUrl . '/#organization'],
                ],
                [
                    '@type' => 'WebPage',
                    '@id' => $baseUrl . '/en/#webpage',
                    'url' => $baseUrl . '/en/',
                    'name' => 'NDT - Novin Darb Tehran | Automatic Doors, Gates & Service',
                    'description' => 'Sales, installation, repair, and periodic service for parking gate openers, automatic glass doors, rolling shutters, boom barriers, and garage doors in Tehran.',
                    'inLanguage' => 'en-US',
                    'isPartOf' => ['@id' => $baseUrl . '/#website'],
                    'about' => ['@id' => $baseUrl . '/#organization'],
                    'mainEntity' => ['@id' => $baseUrl . '/en/#services'],
                ],
                [
                    '@type' => 'ItemList',
                    '@id' => $baseUrl . '/en/#services',
                    'name' => 'Automatic Door Systems & Services by NDT - Novin Darb Tehran',
                    'numberOfItems' => count($items),
                    'itemListElement' => $items,
                ],
            ],
        ];

        return "<script type=\"application/ld+json\">\n" . json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n</script>";
    }

    /**
     * @param array<int, array<string, mixed>> $products
     */
    private function renderHomeCatalogNav(array $products, string $lang): string
    {
        $lines = [];
        foreach ($products as $idx => $p) {
            $slug = View::e((string) $p['slug']);
            $title = $lang === 'en'
                ? View::e((string) ($p['data']['en']['title'] ?? $slug))
                : View::e((string) ($p['data']['title_fa'] ?? $p['title']));
            $cur = $idx === 0 ? ' aria-current="true"' : '';
            $lines[] = "          <a href=\"#svc-{$slug}\"{$cur}>{$title}</a>";
        }
        return implode("\n", $lines);
    }

    /**
     * @param array<int, array<string, mixed>> $products
     */
    private function renderHomeServices(array $products, string $lang): string
    {
        $articles = [];
        $isEn = $lang === 'en';
        $roleDesc = $isEn ? 'Gallery' : 'گالری';
        $sliderRole = $isEn ? 'Slider' : 'اسلایدر';
        $slideRole = $isEn ? 'Slide' : 'اسلاید';
        $prevLbl = $isEn ? 'Previous slide' : 'اسلاید قبلی';
        $nextLbl = $isEn ? 'Next slide' : 'اسلاید بعدی';
        $dotsLbl = $isEn ? 'Choose slide' : 'انتخاب اسلاید';

        foreach ($products as $p) {
            $slug = View::e((string) $p['slug']);
            $d = $p['data'];
            $render = $d['rendering'] ?? [];
            $has3d = !empty($render['has_3d']);
            $en = $d['en'] ?? [];
            $title = View::e($isEn ? (string) ($en['title'] ?? $slug) : (string) ($d['title_fa'] ?? $p['title']));
            $stageLabel = View::e($isEn ? ($title . ' gallery') : ('گالری ' . $title));

            if ($has3d) {
                $renderLabel = View::e($isEn ? (string) ($en['model_aria_label'] ?: ($title . ' 3D model')) : (string) ($render['render_label_fa'] ?: ('مدل سه‌بعدی ' . $title)));
                $toggleLabel = View::e($isEn ? (string) ($en['toggle_aria_label'] ?: ('Open and close ' . $title)) : (string) ($render['toggle_label_fa'] ?: ('باز و بسته کردن ' . $title)));
                $view3dLbl = $isEn ? '3D View' : 'نمای سه‌بعدی';
                $openGalleryBtn = $isEn ? 'Photo Gallery' : 'گالری تصاویر';

                $stageHtml = "          <div class=\"product-stage\" data-gallery data-slide-kind=\"3d\" aria-roledescription=\"{$roleDesc}\" aria-label=\"{$stageLabel}\">\n"
                    . "            <div class=\"gallery-viewport\" id=\"gallery-{$slug}\" data-gallery-viewport role=\"group\" aria-roledescription=\"{$sliderRole}\" tabindex=\"0\" aria-label=\"{$stageLabel}\">\n"
                    . "              <div class=\"gallery-track\" data-gallery-track>\n"
                    . "                <div class=\"gallery-slide gallery-slide--3d is-active\" role=\"group\" aria-roledescription=\"{$slideRole}\" aria-label=\"{$view3dLbl}\">\n"
                    . "                  <div class=\"render-host\" role=\"group\" aria-label=\"{$renderLabel}\">\n"
                    . "                    <svg class=\"model-fallback\" viewBox=\"0 0 400 260\" aria-hidden=\"true\"><use href=\"#fallback-{$slug}\"/></svg>\n"
                    . "                    <button class=\"model-toggle model-toggle--overlay\" type=\"button\" aria-pressed=\"false\" aria-label=\"{$toggleLabel}\" hidden>\n"
                    . "                      <svg class=\"model-icon model-icon--open\" viewBox=\"0 0 24 24\" aria-hidden=\"true\"><path d=\"M10 6 4 12l6 6M14 6l6 6-6 6\"/></svg>\n"
                    . "                      <svg class=\"model-icon model-icon--close\" viewBox=\"0 0 24 24\" aria-hidden=\"true\"><path d=\"m4 6 6 6-6 6M20 6l-6 6 6 6\"/></svg>\n"
                    . "                    </button>\n"
                    . "                  </div>\n"
                    . "                  <button class=\"gallery-open\" type=\"button\" data-gallery-open>{$openGalleryBtn} <svg viewBox=\"0 0 24 24\" aria-hidden=\"true\"><use href=\"#gallery-next\"/></svg></button>\n"
                    . "                </div>\n"
                    . "              </div>\n"
                    . "            </div>\n"
                    . "            <div class=\"gallery-progress\" aria-hidden=\"true\"><span></span></div>\n"
                    . "            <div class=\"gallery-deck\">\n"
                    . "              <div class=\"gallery-dots\" role=\"group\" aria-label=\"{$dotsLbl}\"></div>\n"
                    . "              <div class=\"gallery-nav\">\n"
                    . "                <button class=\"gallery-arrow\" type=\"button\" data-gallery-prev aria-label=\"{$prevLbl}\" aria-controls=\"gallery-{$slug}\" disabled><svg viewBox=\"0 0 24 24\" aria-hidden=\"true\"><use href=\"#gallery-prev\"/></svg></button>\n"
                    . "                <button class=\"gallery-arrow\" type=\"button\" data-gallery-next aria-label=\"{$nextLbl}\" aria-controls=\"gallery-{$slug}\"><svg viewBox=\"0 0 24 24\" aria-hidden=\"true\"><use href=\"#gallery-next\"/></svg></button>\n"
                    . "              </div>\n"
                    . "            </div>\n"
                    . "            <p class=\"vh\" role=\"status\" aria-live=\"polite\" data-gallery-live></p>\n"
                    . "          </div>";
            } else {
                // Image-only photo gallery for newly created products
                $rawPhotos = $isEn ? ($en['images'] ?? $d['images_fa'] ?? []) : ($d['images_fa'] ?? []);
                $photos = [];
                foreach ((array) $rawPhotos as $img) {
                    if (!is_array($img)) {
                        continue;
                    }
                    $fn = basename((string) preg_replace('/[?#].*$/', '', trim((string) ($img['src'] ?? ''))));
                    if ($fn === '') {
                        continue;
                    }
                    $photos[] = [
                        'src' => $fn,
                        'title' => (string) ($img['title'] ?? ''),
                        'alt' => (string) ($img['alt'] ?? ''),
                    ];
                }
                if ($photos === []) {
                    $fallbackCover = $this->resolveProductCoverImage($d);
                    if ($fallbackCover !== '') {
                        $photos[] = ['src' => $fallbackCover, 'title' => $title, 'alt' => (string) ($d['cover_alt'] ?? $title)];
                    }
                }
                $slideFigs = [];
                $totalPhotos = count($photos);
                $prefix = $isEn ? '../' : './';
                foreach ($photos as $pIdx => $img) {
                    $imgSrc = View::e(rawurlencode($img['src']));
                    $imgAlt = View::e($img['alt'] !== '' ? $img['alt'] : $title);
                    $imgTitle = View::e($img['title'] !== '' ? $img['title'] : $title);
                    $actCls = $pIdx === 0 ? ' is-active' : '';
                    $sLabel = $isEn ? (($pIdx + 1) . ' of ' . $totalPhotos . ': ' . $imgTitle) : (($pIdx + 1) . ' از ' . $totalPhotos . ': ' . $imgTitle);
                    $slideFigs[] = "                <figure class=\"gallery-slide gallery-slide--photo{$actCls}\" role=\"group\" aria-roledescription=\"{$slideRole}\" aria-label=\"{$sLabel}\"><img src=\"{$prefix}assets/projects-images/{$imgSrc}\" alt=\"{$imgAlt}\" loading=\"lazy\" decoding=\"async\"></figure>";
                }
                if ($slideFigs === []) {
                    $fallbackLabel = $isEn ? ('1 of 1: ' . $title) : ('1 از 1: ' . $title);
                    $slideFigs[] = "                <figure class=\"gallery-slide gallery-slide--photo is-active\" role=\"group\" aria-roledescription=\"{$slideRole}\" aria-label=\"{$fallbackLabel}\"><img src=\"{$prefix}assets/logo/NDT-logo-white-bg.png\" alt=\"{$title}\" loading=\"lazy\" decoding=\"async\"></figure>";
                }
                $deckHtml = count($slideFigs) > 1
                    ? "            <div class=\"gallery-progress\" aria-hidden=\"true\"><span></span></div>\n"
                    . "            <div class=\"gallery-deck\">\n"
                    . "              <div class=\"gallery-dots\" role=\"group\" aria-label=\"{$dotsLbl}\"></div>\n"
                    . "              <div class=\"gallery-nav\">\n"
                    . "                <button class=\"gallery-arrow\" type=\"button\" data-gallery-prev aria-label=\"{$prevLbl}\" aria-controls=\"gallery-{$slug}\" disabled><svg viewBox=\"0 0 24 24\" aria-hidden=\"true\"><use href=\"#gallery-prev\"/></svg></button>\n"
                    . "                <button class=\"gallery-arrow\" type=\"button\" data-gallery-next aria-label=\"{$nextLbl}\" aria-controls=\"gallery-{$slug}\"><svg viewBox=\"0 0 24 24\" aria-hidden=\"true\"><use href=\"#gallery-next\"/></svg></button>\n"
                    . "              </div>\n"
                    . "            </div>\n"
                    : '';

                $stageHtml = "          <div class=\"product-stage\" data-gallery data-slide-kind=\"photo\" aria-roledescription=\"{$roleDesc}\" aria-label=\"{$stageLabel}\">\n"
                    . "            <div class=\"gallery-viewport\" id=\"gallery-{$slug}\" data-gallery-viewport role=\"group\" aria-roledescription=\"{$sliderRole}\" tabindex=\"0\" aria-label=\"{$stageLabel}\">\n"
                    . "              <div class=\"gallery-track\" data-gallery-track>\n"
                    . implode("\n", $slideFigs) . "\n"
                    . "              </div>\n"
                    . "            </div>\n"
                    . $deckHtml
                    . "            <p class=\"vh\" role=\"status\" aria-live=\"polite\" data-gallery-live></p>\n"
                    . "          </div>";
            }

            if ($isEn) {
                $summary = View::e((string) ($en['home_summary'] ?? ''));
                $specLis = [];
                foreach ((array) ($en['specs'] ?? []) as $pair) {
                    if (!is_array($pair)) {
                        continue;
                    }
                    $k = View::e((string) ($pair[0] ?? ($pair['label'] ?? '')));
                    $v = View::e((string) ($pair[1] ?? ($pair['value'] ?? '')));
                    $specLis[] = "              <li><span><strong>{$k}:</strong> {$v}</span></li>";
                }
                $specsBlock = $specLis !== []
                    ? "\n            <ul class=\"svc-specs\">\n" . implode("\n", $specLis) . "\n            </ul>"
                    : '';
                $bodyHtml = "          <div class=\"svc-body\">\n"
                    . "            <h3 class=\"service-select\">{$title}</h3>\n"
                    . "            <p>{$summary}</p>{$specsBlock}\n"
                    . "            <div class=\"hero-actions\">\n"
                    . "              <button class=\"btn btn--secondary product-consult\" type=\"button\" data-details=\"{$slug}\">Product Details</button>\n"
                    . "              <a class=\"btn btn--primary product-consult\" href=\"#contact\" data-consult=\"{$slug}\">Request Consultation</a>\n"
                    . "            </div>\n"
                    . "          </div>";
            } else {
                $summary = View::e((string) ($d['home_summary_fa'] ?? ($d['catalog_use_fa'] ?? '')));
                $bodyHtml = "          <div class=\"svc-body\">\n"
                    . "            <h3 class=\"service-select\">{$title}</h3>\n"
                    . "            <p>{$summary}</p>\n"
                    . "            <div class=\"hero-actions\">\n"
                    . "              <a class=\"btn btn--secondary product-consult\" href=\"./products/{$slug}\">جزئیات محصول</a>\n"
                    . "              <a class=\"btn btn--primary product-consult\" href=\"#contact\" data-consult=\"{$slug}\">درخواست مشاوره</a>\n"
                    . "            </div>\n"
                    . "          </div>";
            }

            $articles[] = "        <article id=\"svc-{$slug}\" class=\"svc-item\" data-service=\"{$slug}\">\n{$stageHtml}\n{$bodyHtml}\n        </article>";
        }

        return implode("\n\n", $articles);
    }

    /**
     * @param array<int, array<string, mixed>> $products
     */
    private function renderQuoteOptions(array $products, string $lang, string $indent = '                '): string
    {
        $lines = [];
        foreach ($products as $p) {
            $slug = View::e((string) $p['slug']);
            $title = $lang === 'en'
                ? View::e((string) ($p['data']['en']['title'] ?? $slug))
                : View::e((string) ($p['data']['title_fa'] ?? $p['title']));
            $lines[] = "{$indent}<option value=\"{$slug}\">{$title}</option>";
        }
        return implode("\n", $lines);
    }

    /**
     * @param array<int, array<string, mixed>> $products
     */
    private function renderEnNoscriptNav(array $products): string
    {
        $lines = [];
        foreach ($products as $p) {
            $slug = View::e((string) $p['slug']);
            $title = View::e((string) ($p['data']['en']['title'] ?? $slug));
            $lines[] = "      <a href=\"#svc-{$slug}\">{$title}</a> |";
        }
        return implode("\n", $lines);
    }

    /**
     * @param array<int, array<string, mixed>> $products
     */
    private function renderChromeServicesJs(array $products, string $lang): string
    {
        $lines = [];
        foreach ($products as $p) {
            $slug = (string) $p['slug'];
            $d = $p['data'];
            $navImg = basename((string) preg_replace('/[?#].*$/', '', trim((string) ($d['chrome_nav_img'] ?? ''))));
            $resolvedImg = $navImg !== '' ? $navImg : $this->resolveProductCoverImage($d);
            $img = $resolvedImg !== ''
                ? ('assets/projects-images/' . rawurlencode($resolvedImg))
                : 'assets/logo/NDT-logo-white-bg.png';
            if ($lang === 'en') {
                $title = (string) ($d['en']['chrome_title'] ?: ($d['en']['title'] ?? $slug));
                $href = '#svc-' . $slug;
            } else {
                $title = (string) ($d['title_fa'] ?? $p['title']);
                $href = 'products/' . $slug;
            }
            $lines[] = '      { id: ' . $this->jsStr($slug) . ', title: ' . $this->jsStr($title) . ', href: ' . $this->jsStr($href) . ', img: ' . $this->jsStr($img) . ' },';
        }
        return implode("\n", $lines);
    }

    /**
     * @param array<int, array<string, mixed>> $products
     */
    private function renderProductsCatalogJs(array $products): string
    {
        $blocks = [];
        foreach ($products as $p) {
            $slug = (string) $p['slug'];
            $d = $p['data'];
            $title = (string) ($d['title_fa'] ?? $p['title']);
            $sum = (string) ($d['products_js_summary'] ?? ($d['home_summary_fa'] ?? ''));
            $blocks[] = "  {\n"
                . "    key: " . $this->jsStr($slug) . ",\n"
                . "    title: " . $this->jsStr($title) . ",\n"
                . "    summary: " . $this->jsStr($sum) . ",\n"
                . "    href: " . $this->jsStr($slug) . ",\n"
                . "  },";
        }
        return implode("\n", $blocks);
    }

    /**
     * @param array<int, array<string, mixed>> $products
     */
    private function renderGalleryImagesJs(array $products, string $lang): string
    {
        $groups = [];
        foreach ($products as $p) {
            $slug = (string) $p['slug'];
            $d = $p['data'];
            $imgs = $lang === 'en' ? ($d['en']['images'] ?? $d['images_fa'] ?? []) : ($d['images_fa'] ?? []);
            $rows = [];
            foreach ((array) $imgs as $img) {
                if (!is_array($img)) {
                    continue;
                }
                $src = basename((string) preg_replace('/[?#].*$/', '', trim((string) ($img['src'] ?? ''))));
                if ($src === '') {
                    continue;
                }
                $rows[] = '    { src: ' . $this->jsStr($src)
                    . ', title: ' . $this->jsStr((string) ($img['title'] ?? ''))
                    . ', alt: ' . $this->jsStr((string) ($img['alt'] ?? '')) . ' },';
            }
            if ($rows === []) {
                $fallback = $this->resolveProductCoverImage($d);
                if ($fallback !== '') {
                    $titleVal = (string) ($lang === 'en' ? ($d['en']['title'] ?? $slug) : ($d['title_fa'] ?? $slug));
                    $altVal = (string) ($d['cover_alt'] ?? $titleVal);
                    $rows[] = '    { src: ' . $this->jsStr($fallback)
                        . ', title: ' . $this->jsStr($titleVal)
                        . ', alt: ' . $this->jsStr($altVal) . ' },';
                }
            }
            // Quote slug cleanly if hyphenated
            $jsKey = preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $slug) ? $slug : $this->jsStr($slug);
            $groups[] = "  {$jsKey}: [\n" . implode("\n", $rows) . "\n  ],";
        }
        return implode("\n", $groups);
    }

    /**
     * @param array<int, array<string, mixed>> $products
     */
    private function renderUiProductDetailsEnJs(array $products): string
    {
        $entries = [];
        foreach ($products as $p) {
            $slug = (string) $p['slug'];
            $en = is_array($p['data']['en'] ?? null) ? $p['data']['en'] : [];
            $overview = (string) ($en['overview'] ?? ($en['home_summary'] ?? ''));
            $detailSpecs = (array) ($en['detail_specs'] ?? ($en['specs'] ?? []));
            $apps = (array) ($en['applications'] ?? []);
            $scope = (array) ($en['scope'] ?? []);

            $specLines = [];
            foreach ($detailSpecs as $pair) {
                if (!is_array($pair)) {
                    continue;
                }
                $specLines[] = '      [' . $this->jsStr((string) ($pair[0] ?? ($pair['label'] ?? ''))) . ', ' . $this->jsStr((string) ($pair[1] ?? ($pair['value'] ?? ''))) . '],';
            }
            $appLines = [];
            foreach ($apps as $a) {
                $appLines[] = '      ' . $this->jsStr((string) $a) . ',';
            }
            $scopeLines = [];
            foreach ($scope as $s) {
                $scopeLines[] = '      ' . $this->jsStr((string) $s) . ',';
            }

            $jsKey = preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $slug) ? $slug : $this->jsStr($slug);
            $entries[] = "  {$jsKey}: {\n"
                . "    overview:\n"
                . "      " . $this->jsStr($overview) . ",\n"
                . "    specs: [\n" . implode("\n", $specLines) . "\n    ],\n"
                . "    applications: [\n" . implode("\n", $appLines) . "\n    ],\n"
                . "    scope: [\n" . implode("\n", $scopeLines) . "\n    ],\n"
                . "  },";
        }
        return implode("\n", $entries);
    }

    /**
     * @param array<int, array<string, mixed>> $redirects
     */
    private function renderHtaccessRedirects(array $redirects): string
    {
        if ($redirects === []) {
            return "# No active product redirects";
        }
        $lines = ['<IfModule mod_rewrite.c>', 'RewriteEngine On'];
        foreach ($redirects as $r) {
            $src = ltrim((string) ($r['source_path'] ?? ''), '/');
            $tgt = (string) ($r['target_path'] ?? '/products');
            if ($src === '' || !str_starts_with($tgt, '/')) {
                continue;
            }
            $escaped = preg_replace('/([.+*?^$()\[\]{}|\\\\])/', '\\\\$1', $src) ?? $src;
            $lines[] = 'RewriteRule ^' . $escaped . '$ ' . $tgt . ' [R=301,L]';
        }
        $lines[] = '</IfModule>';
        return implode("\n", $lines);
    }

    // =========================================================================
    // Article Region Renderers, Link Scanner & Helpers (Phase 3)
    // =========================================================================

    /**
     * @param array<int, array<string, mixed>> $catalogArticles
     */
    private function renderArticlesHtmlJsonLd(array $catalogArticles, string $baseUrl): string
    {
        $posts = [];
        foreach ($catalogArticles as $art) {
            $slug = (string) $art['slug'];
            $d = is_array($art['data'] ?? null) ? $art['data'] : [];
            $cover = basename((string) preg_replace('/[?#].*$/', '', trim((string) ($d['cover_image'] ?? ''))));
            $imgUrl = $cover !== ''
                ? ($baseUrl . '/assets/projects-images/' . rawurlencode($cover))
                : ($baseUrl . '/assets/logo/NDT-logo-white-bg.png');
            $posts[] = [
                '@type' => 'BlogPosting',
                'headline' => (string) ($d['title'] ?? $art['title']),
                'url' => $baseUrl . '/articles/' . $slug,
                'image' => $imgUrl,
                'datePublished' => (string) ($d['published_at'] ?? ($art['published_at'] ?? '2026-04-04')),
                'author' => ['@id' => $baseUrl . '/#organization'],
                'publisher' => ['@id' => $baseUrl . '/#organization'],
            ];
        }

        $doc = [
            '@context' => 'https://schema.org',
            '@graph' => [
                $this->localBusinessNode($baseUrl, false, false),
                [
                    '@type' => 'WebSite',
                    '@id' => $baseUrl . '/#website',
                    'url' => $baseUrl . '/',
                    'name' => 'نوین درب تهران',
                    'inLanguage' => 'fa-IR',
                    'publisher' => ['@id' => $baseUrl . '/#organization'],
                ],
                [
                    '@type' => 'CollectionPage',
                    '@id' => $baseUrl . '/articles#webpage',
                    'url' => $baseUrl . '/articles',
                    'name' => 'مقالات و راهنمای درب‌های اتوماتیک | نوین درب تهران',
                    'description' => 'راهنمای کاربردی انتخاب، نصب، سرویس دوره‌ای و ایمنی سیستم‌های تردد و درب‌های اتوماتیک.',
                    'inLanguage' => 'fa-IR',
                    'isPartOf' => ['@id' => $baseUrl . '/#website'],
                    'breadcrumb' => ['@id' => $baseUrl . '/articles#breadcrumb'],
                    'mainEntity' => ['@id' => $baseUrl . '/articles#blog'],
                ],
                [
                    '@type' => 'BreadcrumbList',
                    '@id' => $baseUrl . '/articles#breadcrumb',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'صفحه اصلی', 'item' => $baseUrl . '/'],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => 'مقالات', 'item' => $baseUrl . '/articles'],
                    ],
                ],
                [
                    '@type' => 'Blog',
                    '@id' => $baseUrl . '/articles#blog',
                    'name' => 'مقالات فنی نوین درب تهران',
                    'url' => $baseUrl . '/articles',
                    'inLanguage' => 'fa-IR',
                    'publisher' => ['@id' => $baseUrl . '/#organization'],
                    'blogPost' => $posts,
                ],
            ],
        ];

        return "<script type=\"application/ld+json\">\n"
            . json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . "\n</script>";
    }

    /**
     * @param array<int, array<string, mixed>> $categories
     */
    private function renderArticlesFiltersHtml(array $categories): string
    {
        if ($categories === []) {
            return '';
        }
        $lines = ['          <button class="filter-btn" type="button" data-filter="all" aria-pressed="true">همه</button>'];
        foreach ($categories as $cat) {
            $k = View::e((string) $cat['key']);
            $t = View::e((string) $cat['title_fa']);
            $lines[] = '          <button class="filter-btn" type="button" data-filter="' . $k . '" aria-pressed="false">' . $t . '</button>';
        }
        return implode("\n", $lines);
    }

    /**
     * @param array<int, array<string, mixed>> $catalogArticles
     * @param array<string, string> $catTitles
     */
    private function renderArticlesListHtml(array $catalogArticles, array $catTitles): string
    {
        if ($catalogArticles === []) {
            return '';
        }

        // First featured article becomes featured card; fallback to first item
        $featuredIdx = 0;
        foreach ($catalogArticles as $idx => $art) {
            if (!empty($art['featured'])) {
                $featuredIdx = $idx;
                break;
            }
        }
        $featuredArt = $catalogArticles[$featuredIdx];
        $gridArts = [];
        foreach ($catalogArticles as $idx => $art) {
            if ($idx !== $featuredIdx) {
                $gridArts[] = $art;
            }
        }

        $renderCard = static function (array $art, bool $isFeatured) use ($catTitles): string {
            $slug = View::e((string) $art['slug']);
            $d = is_array($art['data'] ?? null) ? $art['data'] : [];
            $title = View::e(trim((string) ($d['title'] ?? $art['title'])));
            $catKey = trim((string) ($d['category'] ?? ($art['category'] ?? '')));
            $catTitleRaw = $catKey !== '' ? trim((string) ($catTitles[$catKey] ?? '')) : '';
            $catTitle = $catTitleRaw !== '' ? View::e($catTitleRaw) : '';
            $catAttr = $catTitle !== '' ? View::e($catKey) : '';
            $pubDate = trim((string) ($d['published_at'] ?? ($art['published_at'] ?? '2026-04-04')));
            $pubJalali = View::e(JalaliDate::formatDate($pubDate, 'Asia/Tehran', true));
            $readMin = max(1, (int) ($d['reading_minutes'] ?? 4));
            $readMinFa = View::faNum($readMin);
            $excerpt = View::e(trim((string) ($d['excerpt'] ?? ($d['lead'] ?? ''))));
            $author = View::e(trim((string) ($d['author'] ?? ($art['author'] ?? 'تیم فنی نوین درب'))));
            $coverRaw = basename((string) preg_replace('/[?#].*$/', '', trim((string) ($d['cover_image'] ?? ''))));
            $cover = View::e(rawurlencode($coverRaw));
            $coverAlt = View::e(trim((string) ($d['cover_alt'] ?? $title)));
            $w = max(120, (int) ($d['cover_width'] ?? 1200));
            $h = max(120, (int) ($d['cover_height'] ?? 896));
            $indent = $isFeatured ? '      ' : '        ';
            $cls = $isFeatured ? 'article-card article-card--featured' : 'article-card';
            $sizes = $isFeatured ? '(max-width: 47.99em) 100vw, 55vw' : '(max-width: 39.99em) 100vw, (max-width: 63.99em) 50vw, 33vw';
            $imgAttrs = $isFeatured ? 'loading="eager" fetchpriority="high" decoding="async"' : 'loading="lazy" decoding="async"';

            $catMetaHtml = $catTitle !== ''
                ? "{$indent}      <span class=\"article-card-cat\">{$catTitle}</span>\n{$indent}      <span aria-hidden=\"true\">·</span>\n"
                : '';

            return "{$indent}<article class=\"{$cls}\" data-category=\"{$catAttr}\">\n"
                . "{$indent}  <a class=\"article-card-media\" href=\"./articles/{$slug}\">\n"
                . "{$indent}    <img src=\"./assets/projects-images/{$cover}\" alt=\"{$coverAlt}\" width=\"{$w}\" height=\"{$h}\" sizes=\"{$sizes}\" {$imgAttrs}>\n"
                . "{$indent}  </a>\n"
                . "{$indent}  <div class=\"article-card-body\">\n"
                . "{$indent}    <div class=\"article-card-meta\">\n"
                . $catMetaHtml
                . "{$indent}      <time datetime=\"" . View::e($pubDate) . "\">{$pubJalali}</time>\n"
                . "{$indent}      <span aria-hidden=\"true\">·</span>\n"
                . "{$indent}      <span>{$readMinFa} دقیقه</span>\n"
                . "{$indent}    </div>\n"
                . "{$indent}    <h3 class=\"article-card-title\"><a href=\"./articles/{$slug}\">{$title}</a></h3>\n"
                . "{$indent}    <p class=\"article-card-excerpt\">{$excerpt}</p>\n"
                . "{$indent}    <div class=\"article-card-foot\">\n"
                . "{$indent}      <span>{$author}</span>\n"
                . "{$indent}      <a class=\"article-card-more\" href=\"./articles/{$slug}\">مطالعه مقاله<span class=\"vh\"> درباره {$title}</span> <svg class=\"arw\" viewBox=\"0 0 24 24\" aria-hidden=\"true\"><path d=\"M5 19 19 5M5 5h14v14\"/></svg></a>\n"
                . "{$indent}    </div>\n"
                . "{$indent}  </div>\n"
                . "{$indent}</article>";
        };

        $out = [$renderCard($featuredArt, true)];
        if ($gridArts !== []) {
            $cardsHtml = [];
            foreach ($gridArts as $ga) {
                $cardsHtml[] = $renderCard($ga, false);
            }
            $out[] = "      <div class=\"article-grid\">\n" . implode("\n\n", $cardsHtml) . "\n      </div>";
        }
        return implode("\n\n", $out);
    }

    /**
     * @param array<int, array<string, mixed>> $catalogArticles
     * @param array<string, string> $catTitles
     */
    private function renderHomeArticlesHtml(array $catalogArticles, array $catTitles): string
    {
        $subset = array_slice($catalogArticles, 0, 4);
        return $this->renderArticlesListHtml($subset, $catTitles);
    }

    /**
     * @param array<int, array<string, mixed>> $publishedArticles
     */
    private function renderLlmsArticles(array $publishedArticles, string $baseUrl): string
    {
        $lines = [];
        foreach ($publishedArticles as $art) {
            $slug = (string) $art['slug'];
            $d = is_array($art['data'] ?? null) ? $art['data'] : [];
            $title = trim((string) ($d['short_title'] ?? ($d['title'] ?? $slug)));
            $summary = trim((string) ($d['excerpt'] ?? ($d['lead'] ?? '')));
            $lines[] = "- [{$title}]({$baseUrl}/articles/{$slug}): {$summary}";
        }
        return implode("\n", $lines);
    }

    /**
     * @return array<string, mixed>
     */
    private function localBusinessNode(string $baseUrl, bool $isEn = false, bool $includeImage = false): array
    {
        $node = [
            '@type' => 'LocalBusiness',
            '@id' => $baseUrl . '/#organization',
            'name' => 'نوین درب تهران',
            'alternateName' => ['NDT', 'Novin Darb Tehran'],
            'url' => $baseUrl . '/',
            'telephone' => ['+98-21-22223221', '+98-912-775-8006', '+98-912-522-6593'],
            'logo' => [
                '@type' => 'ImageObject',
                'url' => $baseUrl . '/assets/logo/NDT-logo.png',
                'width' => 2400,
                'height' => 1628,
            ],
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => $isEn
                    ? 'Unit 4 South, No. 34, 2nd Alley, Shah Nazari St., MirDamad Blvd., Tehran, Iran'
                    : 'بلوار میرداماد، خیابان شاه نظری، کوچه دوم، نرسیده به حصاری، پلاک ۳۴، طبقه چهارم جنوبی',
                'addressLocality' => $isEn ? 'Tehran' : 'تهران',
                'addressRegion' => $isEn ? 'Tehran' : 'تهران',
                'addressCountry' => 'IR',
            ],
            'openingHoursSpecification' => [[
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
                'opens' => '00:00',
                'closes' => '23:59',
            ]],
            'areaServed' => ['@type' => 'City', 'name' => $isEn ? 'Tehran' : 'تهران'],
        ];
        if ($includeImage) {
            $node['image'] = $baseUrl . '/assets/logo/NDT-logo-white-bg.png';
        }
        return $node;
    }

    /**
     * @param array<int, array<string, mixed>> $products
     */
    private function renderLlmsFullProducts(array $products, string $baseUrl): string
    {
        $sections = [];
        foreach ($products as $idx => $p) {
            $num = JalaliDate::toPersianDigits($idx + 1);
            $slug = (string) $p['slug'];
            $d = is_array($p['data'] ?? null) ? $p['data'] : [];
            $title = trim((string) ($d['title_fa'] ?? $p['title']));
            $summary = trim((string) ($d['home_summary_fa'] ?? ($d['catalog_use_fa'] ?? '')));
            $features = implode('، ', array_map('strval', (array) ($d['catalog_features'] ?? [])));
            $block = "## {$num}. {$title} (`{$baseUrl}/products/{$slug}`)\n";
            if ($summary !== '') {
                $block .= "- **کاربرد**: {$summary}\n";
            }
            if ($features !== '') {
                $block .= "- **ویژگی‌ها**: {$features}.\n";
            }
            if (!empty($d['specs']) && is_array($d['specs'])) {
                $specParts = [];
                foreach ($d['specs'] as $sp) {
                    if (is_array($sp) && !empty($sp['label']) && !empty($sp['value'])) {
                        $specParts[] = trim((string) $sp['label']) . ': ' . trim((string) $sp['value']);
                    }
                }
                if ($specParts !== []) {
                    $block .= '- **مشخصات فنی**: ' . implode(' | ', $specParts) . "\n";
                }
            }
            foreach ((array) ($d['custom_sections'] ?? []) as $cSec) {
                if (!is_array($cSec)) {
                    continue;
                }
                $cH = trim(ProductStore::stripEmMarkers((string) ($cSec['heading'] ?? '')));
                $cKind = (string) ($cSec['kind'] ?? 'specs');
                $parts = [];
                foreach ((array) ($cSec['items'] ?? []) as $it) {
                    if (!is_array($it)) {
                        continue;
                    }
                    if ($cKind === 'specs' && !empty($it['label']) && !empty($it['value'])) {
                        $parts[] = trim((string) $it['label']) . ': ' . trim((string) $it['value']);
                    } elseif (!empty($it['title']) && !empty($it['text'])) {
                        $parts[] = trim((string) $it['title']) . ' (' . trim((string) $it['text']) . ')';
                    }
                }
                if ($cH !== '' && $parts !== []) {
                    $block .= "- **{$cH}**: " . implode('؛ ', $parts) . "\n";
                }
            }
            if (!empty($d['faqs']) && is_array($d['faqs'])) {
                $faqQ = [];
                foreach ($d['faqs'] as $fq) {
                    if (is_array($fq) && !empty($fq['question'])) {
                        $faqQ[] = trim((string) $fq['question']);
                    }
                }
                if ($faqQ !== []) {
                    $block .= '- **پرسش‌های کلیدی**: ' . implode(' | ', $faqQ) . "\n";
                }
            }
            $sections[] = rtrim($block);
        }
        return implode("\n\n", $sections);
    }

    /**
     * @param array<int, array<string, mixed>> $publishedArticles
     * @param array<string, string> $catTitles
     */
    private function renderLlmsFullArticles(array $publishedArticles, array $catTitles, string $baseUrl): string
    {
        if ($publishedArticles === []) {
            return '- هنوز مقاله‌ای منتشر نشده است.';
        }
        $lines = [];
        foreach ($publishedArticles as $art) {
            $slug = (string) $art['slug'];
            $d = is_array($art['data'] ?? null) ? $art['data'] : [];
            $title = trim((string) ($d['title'] ?? $art['title']));
            $cat = $catTitles[(string) ($d['category'] ?? 'guide')] ?? 'مقاله';
            $summary = trim((string) ($d['excerpt'] ?? ($d['lead'] ?? '')));
            $lines[] = "- [{$title}]({$baseUrl}/articles/{$slug}) (`{$cat}`): {$summary}";
        }
        return implode("\n", $lines);
    }

    /**
     * Scan internal links across published articles (and public catalog HTMLs) for missing targets.
     * Links inside `articles.html` or `article-related` pointing to `legacy_card` slugs are reported as warnings;
     * links pointing to nonexistent/archived products or missing pages in prose/CTAs are reported as errors.
     *
     * @param array<string, string> $plannedWrites
     * @param array<int, string> $plannedDeletes
     * @return array{errors: array<int, array<string, string>>, warnings: array<int, array<string, string>>}
     */
    public function scanBrokenLinks(array $plannedWrites = [], array $plannedDeletes = [], bool $onlyTargetArticles = false): array
    {
        $this->products->ensureSeeded();
        $this->articles->ensureSeeded();

        $legacyMap = [];
        foreach ($this->articles->all('article') as $a) {
            if (($a['status'] ?? '') === ArticleStore::STATUS_LEGACY_CARD) {
                $legacyMap['articles/' . $a['slug'] . '.html'] = true;
                $legacyMap['articles/' . $a['slug']] = true;
            }
        }
        $deletedSet = array_flip($plannedDeletes);

        $checkTargetExists = function (string $relTarget) use ($plannedWrites, $deletedSet): bool {
            $relTarget = ltrim(preg_replace('/[?#].*$/', '', $relTarget) ?? '', './');
            $relTarget = rtrim($relTarget, '/');
            $candidates = [];
            if ($relTarget === '' || $relTarget === '/') {
                $candidates[] = 'index.html';
            } else {
                $candidates[] = $relTarget;
                if (!str_contains(basename($relTarget), '.')) {
                    $candidates[] = $relTarget . '.html';
                    $candidates[] = $relTarget . '/index.html';
                }
            }
            foreach ($candidates as $cand) {
                if (isset($deletedSet[$cand])) {
                    continue;
                }
                if (isset($plannedWrites[$cand]) || is_file($this->config->siteRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cand))) {
                    return true;
                }
            }
            return false;
        };

        $errors = [];
        $warnings = [];

        $sources = [];
        if ($onlyTargetArticles) {
            foreach ($plannedWrites as $path => $content) {
                if (str_starts_with($path, 'articles/') && str_ends_with($path, '.html')) {
                    $sources[$path] = $content;
                }
            }
        } else {
            $articlesDir = $this->config->siteRoot . DIRECTORY_SEPARATOR . 'articles';
            if (is_dir($articlesDir)) {
                foreach (glob($articlesDir . DIRECTORY_SEPARATOR . '*.html') ?: [] as $abs) {
                    $rel = 'articles/' . basename($abs);
                    if (!isset($deletedSet[$rel])) {
                        $sources[$rel] = $plannedWrites[$rel] ?? (string) @file_get_contents($abs);
                    }
                }
            }
            foreach (['articles.html', 'products.html'] as $pub) {
                if (isset($plannedWrites[$pub]) || is_file($this->config->siteRoot . DIRECTORY_SEPARATOR . $pub)) {
                    $sources[$pub] = $plannedWrites[$pub] ?? (string) @file_get_contents($this->config->siteRoot . DIRECTORY_SEPARATOR . $pub);
                }
            }
            foreach ($plannedWrites as $path => $content) {
                if (!isset($sources[$path]) && str_ends_with($path, '.html')) {
                    $sources[$path] = $content;
                }
            }
        }

        foreach ($sources as $sourceRel => $html) {
            if (trim($html) === '') {
                continue;
            }
            $xp = $this->buildXPath($html);
            if ($xp === null) {
                continue;
            }
            $dirPrefix = str_contains($sourceRel, '/') ? dirname($sourceRel) . '/' : '';
            foreach ($xp->query('//a[@href]') ?: [] as $aNode) {
                if (!$aNode instanceof DOMElement) {
                    continue;
                }
                $href = trim((string) $aNode->getAttribute('href'));
                if ($href === '' || str_starts_with($href, '#') || preg_match('/^(https?:|mailto:|tel:)/i', $href)) {
                    continue;
                }
                // Resolve relative to $sourceRel
                $pathOnly = preg_replace('/[?#].*$/', '', $href) ?? $href;
                if ($pathOnly === '') {
                    continue;
                }
                $resolved = $this->resolveRelativePath($dirPrefix, $pathOnly);
                if ($resolved === '' || str_starts_with($resolved, 'en/')) {
                    if ($resolved === 'en/' || $resolved === 'en') {
                        $resolved = 'en/index.html';
                    }
                }
                if ($checkTargetExists($resolved)) {
                    continue;
                }
                if (isset($legacyMap[$resolved])) {
                    $warnings[] = [
                        'source' => $sourceRel,
                        'href' => $href,
                        'target' => $resolved,
                        'reason' => 'کارت قدیمی بدون صفحهٔ اختصاصی (نیاز به نگارش)',
                    ];
                } else {
                    $errors[] = [
                        'source' => $sourceRel,
                        'href' => $href,
                        'target' => $resolved,
                        'reason' => 'فایل مقصد در سایت وجود ندارد یا حذف/آرشیو شده است',
                    ];
                }
            }
        }

        return ['errors' => $errors, 'warnings' => $warnings];
    }

    /**
     * @return array<string, string>
     */
    private function articleCategoryTitleMap(): array
    {
        $map = [];
        foreach ($this->articles->categories() as $cat) {
            $map[(string) $cat['key']] = (string) $cat['title_fa'];
        }
        return $map;
    }

    /**
     * @param array<int, array<string, mixed>>|null $products
     * @return array<string, string>
     */
    private function productTitleMap(?array $products = null): array
    {
        $list = $products ?? $this->products->all('product');
        $map = [];
        foreach ($list as $p) {
            $d = is_array($p['data'] ?? null) ? $p['data'] : [];
            $map[(string) $p['slug']] = (string) (($d['title_fa'] ?? '') !== '' ? $d['title_fa'] : $p['title']);
        }
        return $map;
    }

    private function resolveRelativePath(string $baseDir, string $rel): string
    {
        if (str_starts_with($rel, '/')) {
            return ltrim($rel, '/');
        }
        $combined = $baseDir . $rel;
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $combined)) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($parts);
            } else {
                $parts[] = $seg;
            }
        }
        return implode('/', $parts);
    }

    /**
     * Compare two HTML article pages for structural & JSON-LD equivalence.
     *
     * @return array<int, string>
     */
    private function compareArticleDocuments(string $expectedHtml, string $actualHtml): array
    {
        $issues = [];
        $xpA = $this->buildXPath($expectedHtml);
        $xpB = $this->buildXPath($actualHtml);
        if ($xpA === null || $xpB === null) {
            return $issues;
        }

        $titleA = trim((string) ($xpA->query('//head/title')->item(0)?->textContent ?? ''));
        $titleB = trim((string) ($xpB->query('//head/title')->item(0)?->textContent ?? ''));
        if ($titleA !== $titleB) {
            $issues[] = "اختلاف عنوان صفحه (<title>): «{$titleA}» != «{$titleB}»";
        }

        $h1A = $this->normalizeWs((string) ($xpA->query('//h1[@id="article-title"]')->item(0)?->textContent ?? ''));
        $h1B = $this->normalizeWs((string) ($xpB->query('//h1[@id="article-title"]')->item(0)?->textContent ?? ''));
        if ($h1A !== $h1B) {
            $issues[] = "اختلاف تیتر H1: «{$h1A}» != «{$h1B}»";
        }

        $secA = $xpA->query('//div[contains(@class,"article-prose")]/section')->length;
        $secB = $xpB->query('//div[contains(@class,"article-prose")]/section')->length;
        if ($secA !== $secB) {
            $issues[] = "اختلاف تعداد بخش‌های H2 مقاله: {$secA} != {$secB}";
        }

        $tocA = $xpA->query('//ol[contains(@class,"article-toc-list")]/li')->length;
        $tocB = $xpB->query('//ol[contains(@class,"article-toc-list")]/li')->length;
        if ($tocA !== $tocB) {
            $issues[] = "اختلاف فهرست مطالب (TOC): {$tocA} != {$tocB}";
        }

        $ldA = json_decode((string) ($xpA->query('//script[@type="application/ld+json"]')->item(0)?->textContent ?? '{}'), true);
        $ldB = json_decode((string) ($xpB->query('//script[@type="application/ld+json"]')->item(0)?->textContent ?? '{}'), true);
        if (!is_array($ldA) || !is_array($ldB) || count($ldA['@graph'] ?? []) !== count($ldB['@graph'] ?? [])) {
            $issues[] = 'اختلاف تعداد گره‌های اسکیما JSON-LD (@graph).';
        }

        return $issues;
    }

    // =========================================================================
    // Markers, Validation, Snapshot, Round-Trip Compare Helpers
    // =========================================================================

    /**
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function managedRegionsList(?string $scope = null): array
    {
        $productRegions = [
            ['products.html', 'products_jsonld', 'html'],
            ['products.html', 'products_filters', 'html'],
            ['products.html', 'catalog_cards', 'html'],
            ['products.html', 'products_noscript_nav', 'html'],
            ['index.html', 'home_jsonld', 'html'],
            ['index.html', 'home_catalog_nav', 'html'],
            ['index.html', 'home_services', 'html'],
            ['index.html', 'home_quote_options', 'html'],
            ['en/index.html', 'en_jsonld', 'html'],
            ['en/index.html', 'en_catalog_nav', 'html'],
            ['en/index.html', 'en_services', 'html'],
            ['en/index.html', 'en_quote_options', 'html'],
            ['en/index.html', 'en_noscript_nav', 'html'],
            ['contact.html', 'contact_quote_options', 'html'],
            ['src/chrome.js', 'chrome_services_fa', 'js'],
            ['src/chrome.js', 'chrome_services_en', 'js'],
            ['src/products.js', 'products_catalog_js', 'js'],
            ['src/gallery.js', 'gallery_images_fa', 'js'],
            ['src/gallery.js', 'gallery_images_en', 'js'],
            ['src/ui.js', 'ui_product_details_en', 'js'],
            ['llms-full.txt', 'llms_full_products', 'text'],
        ];
        $articleRegions = [
            ['articles.html', 'articles_jsonld', 'html'],
            ['articles.html', 'articles_filters', 'html'],
            ['articles.html', 'articles_list', 'html'],
            ['index.html', 'home_articles', 'html'],
            ['llms.txt', 'llms_articles', 'text'],
            ['llms-full.txt', 'llms_full_articles', 'text'],
        ];

        if ($scope === 'products') {
            return $productRegions;
        }
        if ($scope === 'articles') {
            return $articleRegions;
        }
        return array_merge($productRegions, $articleRegions);
    }

    private function regionSyntaxForFile(string $relFile): string
    {
        if (str_ends_with($relFile, '.js')) {
            return 'js';
        }
        if ($relFile === '.htaccess') {
            return 'hash';
        }
        if (str_ends_with($relFile, '.txt')) {
            return 'text';
        }
        return 'html';
    }

    private function regionMarkers(string $regionKey, string $syntax): array
    {
        return match ($syntax) {
            'js' => ["/* NDT:region:{$regionKey}:start */", "/* NDT:region:{$regionKey}:end */"],
            'hash' => ["# NDT:region:{$regionKey}:start", "# NDT:region:{$regionKey}:end"],
            default => ["<!-- NDT:region:{$regionKey}:start -->", "<!-- NDT:region:{$regionKey}:end -->"],
        };
    }

    private function extractRegionInner(string $content, string $regionKey, string $syntax): ?string
    {
        [$startMarker, $endMarker] = $this->regionMarkers($regionKey, $syntax);
        $sPos = strpos($content, $startMarker);
        if ($sPos === false) {
            return null;
        }
        $afterStart = $sPos + strlen($startMarker);
        $ePos = strpos($content, $endMarker, $afterStart);
        if ($ePos === false) {
            return null;
        }
        return trim(substr($content, $afterStart, $ePos - $afterStart), "\r\n");
    }

    private function replaceRegionInner(string $content, string $regionKey, string $newInner, string $syntax): ?string
    {
        [$startMarker, $endMarker] = $this->regionMarkers($regionKey, $syntax);
        $sPos = strpos($content, $startMarker);
        if ($sPos === false) {
            return null;
        }
        $afterStart = $sPos + strlen($startMarker);
        $ePos = strpos($content, $endMarker, $afterStart);
        if ($ePos === false) {
            return null;
        }

        // Preserve leading indentation before endMarker cleanly
        $lineStart = strrpos(substr($content, 0, $ePos), "\n");
        $indentBeforeEnd = $lineStart === false ? '' : substr($content, $lineStart + 1, $ePos - ($lineStart + 1));
        if (preg_match('/^[ \t]*$/', $indentBeforeEnd) !== 1) {
            $indentBeforeEnd = '';
        }

        $after = substr($content, $ePos);
        $nl = str_contains($content, "\r\n") ? "\r\n" : "\n";
        $normalizedInner = str_contains($content, "\r\n") ? str_replace("\n", "\r\n", $this->normalizeEol($newInner)) : $this->normalizeEol($newInner);

        return substr($content, 0, $afterStart) . $nl . $normalizedInner . $nl . $indentBeforeEnd . $after;
    }

    public function validateHtmlDocument(string $label, string $html): ?string
    {
        if (!mb_check_encoding($html, 'UTF-8') || trim($html) === '') {
            return "{$label}: خروجی HTML خالی یا دارای کدگذاری نامعتبر است.";
        }
        foreach (['<main', '</main>', '<body', '</body>', '</html>'] as $tag) {
            if (!str_contains($html, $tag)) {
                return "{$label}: ساختار اصلی HTML ناقص است (نبود {$tag}).";
            }
        }
        if (preg_match_all('/<script\s+type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches)) {
            foreach ($matches[1] as $jsonBlock) {
                json_decode(trim($jsonBlock), true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    return "{$label}: بلوک JSON-LD نامعتبر است (" . json_last_error_msg() . ').';
                }
            }
        }
        return null;
    }

    public function validateJsDocument(string $label, string $js): ?string
    {
        if (!mb_check_encoding($js, 'UTF-8') || trim($js) === '') {
            return "{$label}: خروجی JavaScript خالی یا دارای کدگذاری نامعتبر است.";
        }
        if (str_contains($js, '</script>')) {
            return "{$label}: رشتهٔ غیرمجاز در ماژول JS شناسایی شد.";
        }
        return null;
    }

    /**
     * Compare two HTML product pages for semantic/structural equivalence (DOM + JSON-LD + head metas).
     *
     * @return array<int, string>
     */
    private function compareProductDocuments(string $expectedHtml, string $actualHtml): array
    {
        $issues = [];
        $xpA = $this->buildXPath($expectedHtml);
        $xpB = $this->buildXPath($actualHtml);
        if ($xpA === null || $xpB === null) {
            return $issues;
        }

        $titleA = trim((string) ($xpA->query('//head/title')->item(0)?->textContent ?? ''));
        $titleB = trim((string) ($xpB->query('//head/title')->item(0)?->textContent ?? ''));
        if ($titleA !== $titleB) {
            $issues[] = "اختلاف عنوان صفحه (<title>): «{$titleA}» != «{$titleB}»";
        }

        $h1A = $this->normalizeWs((string) ($xpA->query('//h1[@id="product-title"]')->item(0)?->textContent ?? ''));
        $h1B = $this->normalizeWs((string) ($xpB->query('//h1[@id="product-title"]')->item(0)?->textContent ?? ''));
        if ($h1A !== $h1B) {
            $issues[] = "اختلاف تیتر H1: «{$h1A}» != «{$h1B}»";
        }

        $faqA = $xpA->query('//details[contains(@class,"faq-item")]')->length;
        $faqB = $xpB->query('//details[contains(@class,"faq-item")]')->length;
        if ($faqA !== $faqB) {
            $issues[] = "اختلاف تعداد سوالات متداول: {$faqA} != {$faqB}";
        }

        $specsA = $xpA->query('//div[contains(@class,"specs-row")]')->length;
        $specsB = $xpB->query('//div[contains(@class,"specs-row")]')->length;
        if ($specsA !== $specsB) {
            $issues[] = "اختلاف ردیف‌های مشخصات فنی: {$specsA} != {$specsB}";
        }

        $ldA = json_decode((string) ($xpA->query('//script[@type="application/ld+json"]')->item(0)?->textContent ?? '{}'), true);
        $ldB = json_decode((string) ($xpB->query('//script[@type="application/ld+json"]')->item(0)?->textContent ?? '{}'), true);
        if (!is_array($ldA) || !is_array($ldB) || count($ldA['@graph'] ?? []) !== count($ldB['@graph'] ?? [])) {
            $issues[] = 'اختلاف تعداد گره‌های اسکیما JSON-LD (@graph).';
        }

        return $issues;
    }

    private function detectCanonicalHost(string $html, string $pathPrefix = '/products/'): ?string
    {
        $q = preg_quote($pathPrefix, '/');
        if (preg_match('/<link\s+rel="canonical"\s+href="(https?:\/\/[^"\/]+)' . $q . '/i', $html, $m)) {
            return $m[1];
        }
        return null;
    }

    private function buildXPath(string $html): ?DOMXPath
    {
        if (!class_exists(DOMDocument::class) || !function_exists('libxml_use_internal_errors')) {
            return null;
        }
        $prev = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        return new DOMXPath($dom);
    }

    public function createSnapshot(string $snapshotId, array $relativePaths, string $actorUsername): void
    {
        $dir = $this->config->snapshotsPath . DIRECTORY_SEPARATOR . $snapshotId;
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $filesMeta = [];
        foreach ($relativePaths as $rel) {
            $rel = ltrim(str_replace('\\', '/', $rel), '/');
            if ($rel === '' || str_contains($rel, '..')) {
                continue;
            }
            $content = $this->writer->readSiteFile($rel);
            $existed = $content !== null;
            $storedName = $existed ? (sha1($rel) . '.snap') : null;
            if ($existed && $storedName !== null) {
                @file_put_contents($dir . DIRECTORY_SEPARATOR . $storedName, $content);
                @chmod($dir . DIRECTORY_SEPARATOR . $storedName, 0640);
            }
            $filesMeta[] = [
                'rel_path' => $rel,
                'existed' => $existed,
                'snap_file' => $storedName,
            ];
        }
        $manifest = [
            'snapshot_id' => $snapshotId,
            'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'actor' => $actorUsername,
            'files' => $filesMeta,
        ];
        @file_put_contents($dir . DIRECTORY_SEPARATOR . 'manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        @chmod($dir . DIRECTORY_SEPARATOR . 'manifest.json', 0640);

        // Rotate oldest snapshots preserving newest Config::MAX_SNAPSHOTS (30)
        $dirs = glob($this->config->snapshotsPath . DIRECTORY_SEPARATOR . 'pub_*', GLOB_ONLYDIR) ?: [];
        if (count($dirs) > Config::MAX_SNAPSHOTS) {
            usort($dirs, static fn (string $a, string $b): int => strcmp(basename($b), basename($a)));
            foreach (array_slice($dirs, Config::MAX_SNAPSHOTS) as $oldDir) {
                $this->removeDirectory($oldDir);
            }
        }
    }

    public function restoreSnapshotFiles(string $snapshotId): int
    {
        $dir = $this->config->snapshotsPath . DIRECTORY_SEPARATOR . $snapshotId;
        $manifestPath = $dir . DIRECTORY_SEPARATOR . 'manifest.json';
        if (!is_file($manifestPath)) {
            throw new RuntimeException('فایل مانیفست اسنپ‌شات یافت نشد.');
        }
        $manifest = json_decode((string) file_get_contents($manifestPath), true);
        if (!is_array($manifest) || !is_array($manifest['files'] ?? null)) {
            throw new RuntimeException('ساختار مانیفست اسنپ‌شات معتبر نیست.');
        }
        $restored = 0;
        foreach ($manifest['files'] as $entry) {
            $rel = (string) ($entry['rel_path'] ?? '');
            $existed = !empty($entry['existed']);
            $snapFile = (string) ($entry['snap_file'] ?? '');
            if ($rel === '') {
                continue;
            }
            if ($existed && $snapFile !== '' && is_file($dir . DIRECTORY_SEPARATOR . $snapFile)) {
                $bytes = (string) file_get_contents($dir . DIRECTORY_SEPARATOR . $snapFile);
                $this->writer->writeSiteFile($rel, $bytes);
                $restored++;
            } elseif (!$existed && $this->writer->readSiteFile($rel) !== null) {
                $this->writer->deleteSiteFile($rel);
                $restored++;
            }
        }
        return $restored;
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = @scandir($dir);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $path = $dir . DIRECTORY_SEPARATOR . $item;
                if (is_dir($path)) {
                    $this->removeDirectory($path);
                } else {
                    @unlink($path);
                }
            }
        }
        @rmdir($dir);
    }

    private function jsStr(string $value): string
    {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $encoded !== false ? $encoded : '""';
    }

    private function normalizeEol(string $s): string
    {
        return str_replace(["\r\n", "\r"], "\n", $s);
    }

    private function resolveProductCoverImage(array $d): string
    {
        $candidates = [(string) ($d['cover_image'] ?? '')];
        foreach ((array) ($d['images_fa'] ?? []) as $im) {
            if (is_array($im) && !empty($im['src'])) {
                $candidates[] = (string) $im['src'];
                break;
            }
        }
        $candidates[] = (string) ($d['chrome_nav_img'] ?? '');
        if (is_array($d['seo'] ?? null)) {
            $candidates[] = (string) ($d['seo']['og_image'] ?? '');
        }
        foreach ($candidates as $raw) {
            $clean = basename((string) preg_replace('/[?#].*$/', '', trim($raw)));
            if ($clean !== '') {
                return $clean;
            }
        }
        return '';
    }

    private function normalizeWs(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    }
}
