<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use DOMDocument;
use DOMElement;
use DOMXPath;
use NdtAdmin\Core\Contracts\ContentStoreInterface;
use RuntimeException;

/**
 * Single Source of Truth (SSOT) store for Products & Categories backed by SQLite.
 * Automatically seeds existing site products cleanly by parsing live public files
 * on first access so Phase 2 starts synchronized with zero fabricated data.
 */
final class ProductStore implements ContentStoreInterface
{
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_DRAFT     = 'draft';
    public const STATUS_ARCHIVED  = 'archived';

    public function __construct(
        private readonly Config $config,
        private readonly Database $db,
        private readonly AuditLog $audit,
        private readonly Logger $logger
    ) {
    }

    /**
     * Ensure categories and initial products are seeded from the live site if DB is empty.
     *
     * @return array{seeded: bool, count: int, warnings: array<int, string>}
     */
    public function ensureSeeded(): array
    {
        $pdo = $this->db->pdo();
        $count = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
        $catCount = (int) $pdo->query("SELECT COUNT(*) FROM categories WHERE type = 'product'")->fetchColumn();

        if ($catCount === 0) {
            $this->seedDefaultCategories();
        }

        if ($count > 0) {
            return ['seeded' => false, 'count' => $count, 'warnings' => []];
        }

        $report = $this->importFromSiteFiles();
        return ['seeded' => true, 'count' => $report['imported'], 'warnings' => $report['warnings']];
    }

    /**
     * Fetch all products (or categories if entityType === 'category').
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(string $entityType = 'product', ?string $lang = null): array
    {
        if ($entityType === 'category') {
            return $this->categories();
        }
        $this->ensureSeeded();
        $stmt = $this->db->pdo()->query(
            'SELECT * FROM products ORDER BY sort_order ASC, id ASC'
        );
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row = $this->hydrateProductRow($row);
        }
        unset($row);
        unset($lang);
        return $rows;
    }

    /**
     * Fetch published products ordered by sort_order ASC.
     *
     * @return array<int, array<string, mixed>>
     */
    public function published(bool $usePublishedSnapshot = true): array
    {
        $this->ensureSeeded();
        $stmt = $this->db->pdo()->query(
            "SELECT * FROM products WHERE status = 'published' ORDER BY sort_order ASC, id ASC"
        );
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row = $this->hydrateProductRow($row, $usePublishedSnapshot);
        }
        unset($row);
        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $entityType, string $key, ?string $lang = null): ?array
    {
        unset($lang);
        if ($entityType === 'category') {
            $stmt = $this->db->pdo()->prepare("SELECT * FROM categories WHERE key = :k AND type = 'product' LIMIT 1");
            $stmt->execute([':k' => $key]);
            $row = $stmt->fetch();
            return $row ?: null;
        }
        $this->ensureSeeded();
        $stmt = $this->db->pdo()->prepare('SELECT * FROM products WHERE slug = :slug LIMIT 1');
        $stmt->execute([':slug' => $key]);
        $row = $stmt->fetch();
        return $row ? $this->hydrateProductRow($row) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $this->ensureSeeded();
        $stmt = $this->db->pdo()->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ? $this->hydrateProductRow($row) : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function categories(): array
    {
        $catCount = (int) $this->db->pdo()->query("SELECT COUNT(*) FROM categories WHERE type = 'product'")->fetchColumn();
        if ($catCount === 0) {
            $this->seedDefaultCategories();
        }
        return $this->db->pdo()->query("SELECT * FROM categories WHERE type = 'product' ORDER BY sort_order ASC, id ASC")->fetchAll();
    }

    public function save(string $entityType, string $key, array $payload, int $actorUserId): bool
    {
        if ($entityType === 'category') {
            $stmt = $this->db->pdo()->prepare(
                "INSERT INTO categories (key, title_fa, title_en, meta_label_fa, sort_order, type)
                 VALUES (:key, :title_fa, :title_en, :meta_label_fa, :sort_order, 'product')
                 ON CONFLICT(key) DO UPDATE SET
                   title_fa = excluded.title_fa,
                   title_en = excluded.title_en,
                   meta_label_fa = excluded.meta_label_fa,
                   sort_order = excluded.sort_order"
            );
            return $stmt->execute([
                ':key' => $this->normalizeSlug($key),
                ':title_fa' => trim((string) ($payload['title_fa'] ?? $key)),
                ':title_en' => trim((string) ($payload['title_en'] ?? '')),
                ':meta_label_fa' => trim((string) ($payload['meta_label_fa'] ?? '')),
                ':sort_order' => (int) ($payload['sort_order'] ?? 0),
            ]);
        }

        $res = $this->saveProduct($payload, $actorUserId, 'system', isset($payload['id']) ? (int) $payload['id'] : null);
        return $res['ok'];
    }

    /**
     * Save (create or update) a product with optimistic locking and full validation.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, id?: int, slug?: string, version?: int, errors?: array<int, string>}
     */
    public function saveProduct(
        array $input,
        int $actorUserId,
        string $actorUsername,
        ?int $productId = null,
        bool $markPublishedImmediately = false
    ): array {
        $this->ensureSeeded();
        $pdo = $this->db->pdo();

        $existing = $productId ? $this->findById($productId) : null;
        if ($productId !== null && $existing === null) {
            return ['ok' => false, 'errors' => ['محصول موردنظر یافت نشد.']];
        }

        $submittedVersion = isset($input['version']) ? (int) $input['version'] : 1;
        if ($existing !== null && $submittedVersion !== (int) $existing['version']) {
            return ['ok' => false, 'errors' => ['این محصول هم‌زمان در پنجره یا نشست دیگری تغییر کرده است. لطفاً صفحه را تازه کرده و دوباره ذخیره کنید.']];
        }

        // Derive title_fa from hero_title_fa if omitted
        $dIn = is_array($input['data'] ?? null) ? $input['data'] : $input;
        if (trim((string) ($dIn['title_fa'] ?? '')) === '' && trim((string) ($dIn['hero_title_fa'] ?? '')) !== '') {
            $derived = trim(strip_tags(self::stripEmMarkers((string) $dIn['hero_title_fa'])));
            if ($derived !== '') {
                if (is_array($input['data'] ?? null)) {
                    $input['data']['title_fa'] = $derived;
                } else {
                    $input['title_fa'] = $derived;
                }
                $dIn['title_fa'] = $derived;
            }
        }

        // Slug handling: immutable once ever published; auto-generate for new products if empty
        $rawSlug = trim((string) ($input['slug'] ?? ($existing['slug'] ?? '')));
        if ($existing !== null && !empty($existing['published_at'])) {
            $slug = (string) $existing['slug'];
        } else {
            $slug = $this->normalizeSlug($rawSlug);
            if ($existing === null && ($slug === '' || !preg_match('/^[a-z][a-z0-9-]{1,40}$/', $slug))) {
                $baseSlug = $this->normalizeSlug(ArticleStore::transliterateSlug((string) ($dIn['title_fa'] ?? '')));
                if (!preg_match('/^[a-z]/', $baseSlug)) {
                    $baseSlug = 'product-' . $baseSlug;
                }
                $baseSlug = trim(substr($baseSlug, 0, 34), '-');
                if (strlen($baseSlug) < 2) {
                    $baseSlug = 'product-' . substr(bin2hex(random_bytes(3)), 0, 6);
                }
                $reserved = ['all', 'new', 'edit', 'delete', 'admin', 'index', 'general'];
                $cand = in_array($baseSlug, $reserved, true) ? ('item-' . $baseSlug) : $baseSlug;
                $checkStmt = $pdo->prepare('SELECT 1 FROM products WHERE slug = :s LIMIT 1');
                $suffix = 2;
                while (true) {
                    $checkStmt->execute([':s' => $cand]);
                    if ($checkStmt->fetchColumn() === false && !in_array($cand, $reserved, true)) {
                        break;
                    }
                    $cand = substr($baseSlug, 0, 34) . '-' . $suffix++;
                }
                $slug = $cand;
            }
        }

        $errors = $this->validateProductInput($slug, $input, $existing);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        // Normalize structured payload
        $structured = $this->buildStructuredPayload($slug, $input, $existing);

        $status = (string) ($input['status'] ?? ($existing['status'] ?? self::STATUS_DRAFT));
        if (!in_array($status, [self::STATUS_DRAFT, self::STATUS_PUBLISHED, self::STATUS_ARCHIVED], true)) {
            $status = self::STATUS_DRAFT;
        }
        if ($markPublishedImmediately) {
            $status = self::STATUS_PUBLISHED;
        }

        $now = gmdate('Y-m-d\TH:i:s\Z');
        $dataJson = json_encode($structured, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($dataJson === false) {
            return ['ok' => false, 'errors' => ['خطا در کدگذاری JSON اطلاعات محصول.']];
        }

        $primaryCategory = (string) ($structured['catalog_categories'][0] ?? ($input['category_key'] ?? 'vehicle'));
        $has3d = !empty($structured['rendering']['has_3d']) ? 1 : 0;

        if ($existing === null) {
            $maxOrder = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM products')->fetchColumn();
            $sortOrder = isset($input['sort_order']) ? (int) $input['sort_order'] : ($maxOrder + 1);
            $pubJson = $markPublishedImmediately ? $dataJson : null;
            $pubAt = $markPublishedImmediately ? $now : null;
            $pubHash = $markPublishedImmediately ? hash('sha256', $dataJson) : '';

            $stmt = $pdo->prepare(
                'INSERT INTO products (slug, status, title, category_key, sort_order, version, has_3d, data_json, published_data_json, published_hash, created_at, updated_at, published_at)
                 VALUES (:slug, :status, :title, :category_key, :sort_order, 1, :has_3d, :data_json, :pub_json, :pub_hash, :created_at, :updated_at, :published_at)'
            );
            $stmt->execute([
                ':slug' => $slug,
                ':status' => $status,
                ':title' => $structured['title_fa'],
                ':category_key' => $primaryCategory,
                ':sort_order' => $sortOrder,
                ':has_3d' => $has3d,
                ':data_json' => $dataJson,
                ':pub_json' => $pubJson,
                ':pub_hash' => $pubHash,
                ':created_at' => $now,
                ':updated_at' => $now,
                ':published_at' => $pubAt,
            ]);
            $newId = (int) $pdo->lastInsertId();
            $this->audit->record($actorUserId ?: null, $actorUsername, 'product_created', 'product', $slug, ['id' => $newId, 'status' => $status]);
            return ['ok' => true, 'id' => $newId, 'slug' => $slug, 'version' => 1];
        }

        $newVersion = ((int) $existing['version']) + 1;
        $pubJson = $existing['published_data_json'] ?? null;
        $pubAt = $existing['published_at'] ?? null;
        $pubHash = (string) ($existing['published_hash'] ?? '');

        if ($markPublishedImmediately) {
            $pubJson = $dataJson;
            $pubAt = $now;
            $pubHash = hash('sha256', $dataJson);
        } elseif ($status === self::STATUS_ARCHIVED) {
            $status = self::STATUS_ARCHIVED;
        }

        $stmt = $pdo->prepare(
            'UPDATE products
             SET slug = :slug,
                 status = :status,
                 title = :title,
                 category_key = :category_key,
                 version = :version,
                 has_3d = :has_3d,
                 data_json = :data_json,
                 published_data_json = :pub_json,
                 published_hash = :pub_hash,
                 updated_at = :updated_at,
                 published_at = :published_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':slug' => $slug,
            ':status' => $status,
            ':title' => $structured['title_fa'],
            ':category_key' => $primaryCategory,
            ':version' => $newVersion,
            ':has_3d' => $has3d,
            ':data_json' => $dataJson,
            ':pub_json' => $pubJson,
            ':pub_hash' => $pubHash,
            ':updated_at' => $now,
            ':published_at' => $pubAt,
            ':id' => (int) $existing['id'],
        ]);

        $this->audit->record($actorUserId ?: null, $actorUsername, 'product_updated', 'product', $slug, [
            'id' => (int) $existing['id'],
            'version' => $newVersion,
            'status' => $status,
        ]);

        return ['ok' => true, 'id' => (int) $existing['id'], 'slug' => $slug, 'version' => $newVersion];
    }

    /**
     * Promote a product's current draft data_json into published state in DB.
     */
    public function markPublishedInDb(int $id): void
    {
        $row = $this->findById($id);
        if (!$row) {
            return;
        }
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $rawJson = (string) $row['data_json'];
        $stmt = $this->db->pdo()->prepare(
            "UPDATE products
             SET status = 'published',
                 published_data_json = :pub_json,
                 published_hash = :pub_hash,
                 published_at = :pub_at,
                 updated_at = :updated_at
             WHERE id = :id"
        );
        $stmt->execute([
            ':pub_json' => $rawJson,
            ':pub_hash' => hash('sha256', $rawJson),
            ':pub_at' => $now,
            ':updated_at' => $now,
            ':id' => $id,
        ]);
    }

    /**
     * Set status ('draft' or 'archived') without deleting database row.
     */
    public function setStatus(int $id, string $status, int $actorUserId, string $actorUsername): bool
    {
        if (!in_array($status, [self::STATUS_DRAFT, self::STATUS_PUBLISHED, self::STATUS_ARCHIVED], true)) {
            return false;
        }
        $row = $this->findById($id);
        if (!$row) {
            return false;
        }
        $stmt = $this->db->pdo()->prepare(
            'UPDATE products SET status = :status, version = version + 1, updated_at = :updated_at WHERE id = :id'
        );
        $stmt->execute([
            ':status' => $status,
            ':updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            ':id' => $id,
        ]);
        $this->audit->record($actorUserId ?: null, $actorUsername, 'product_status_changed', 'product', (string) $row['slug'], ['status' => $status]);
        return true;
    }

    /**
     * Duplicate an existing product as a new draft with unique slug.
     *
     * @return array{ok: bool, id?: int, error?: string}
     */
    public function duplicate(int $id, int $actorUserId, string $actorUsername): array
    {
        $source = $this->findById($id);
        if (!$source) {
            return ['ok' => false, 'error' => 'محصول مبدا یافت نشد.'];
        }
        $baseSlug = $source['slug'] . '-copy';
        $slug = $baseSlug;
        for ($i = 2; $i <= 50; $i++) {
            if ($this->find('product', $slug) === null) {
                break;
            }
            $slug = $baseSlug . '-' . $i;
        }

        $data = $source['data'];
        $data['slug'] = $slug;
        $data['title_fa'] = 'کپی — ' . ($data['title_fa'] ?? $source['title']);
        $data['hero_title_fa'] = 'کپی — ' . ($data['hero_title_fa'] ?? $data['title_fa']);
        // New duplicate never inherits existing product's hardcoded 3D model factory
        $data['rendering']['has_3d'] = false;
        $data['rendering']['svg_fallback_inner'] = '';

        $res = $this->saveProduct([
            'slug' => $slug,
            'status' => self::STATUS_DRAFT,
            'data' => $data,
        ], $actorUserId, $actorUsername, null, false);

        if (!$res['ok']) {
            return ['ok' => false, 'error' => implode(' ', $res['errors'] ?? ['خطا در تکثیر محصول.'])];
        }
        return ['ok' => true, 'id' => (int) $res['id']];
    }

    /**
     * Reorder products atomically given ordered array of product IDs.
     *
     * @param array<int, int|string> $orderedIds
     */
    public function reorder(array $orderedIds, int $actorUserId, string $actorUsername): void
    {
        $pdo = $this->db->pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('UPDATE products SET sort_order = :ord WHERE id = :id');
            $pos = 1;
            foreach ($orderedIds as $rawId) {
                $id = (int) $rawId;
                if ($id > 0) {
                    $stmt->execute([':ord' => $pos++, ':id' => $id]);
                }
            }
            $pdo->commit();
            $this->audit->record($actorUserId ?: null, $actorUsername, 'products_reordered', 'product', 'order', ['order' => array_map('intval', $orderedIds)]);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Delete by slug (ContentStoreInterface).
     */
    public function delete(string $entityType, string $key, int $actorUserId): bool
    {
        if ($entityType === 'category') {
            $stmt = $this->db->pdo()->prepare('DELETE FROM categories WHERE key = :k');
            return $stmt->execute([':k' => $key]);
        }
        $row = $this->find('product', $key);
        if (!$row) {
            return false;
        }
        return $this->permanentlyDelete((int) $row['id'], '/products', $actorUserId, 'system');
    }

    /**
     * Permanently delete product row and optionally record a 301 redirect.
     */
    public function permanentlyDelete(int $id, string $redirectTarget, int $actorUserId, string $actorUsername): bool
    {
        $row = $this->findById($id);
        if (!$row) {
            return false;
        }
        $slug = (string) $row['slug'];
        $pdo = $this->db->pdo();

        $pdo->beginTransaction();
        try {
            if ($redirectTarget !== '' && str_starts_with($redirectTarget, '/')) {
                $redir = $pdo->prepare(
                    'INSERT INTO redirects (source_path, target_path, status_code, reason, created_at)
                     VALUES (:src, :tgt, 301, :reason, :ts)
                     ON CONFLICT(source_path) DO UPDATE SET target_path = excluded.target_path, reason = excluded.reason, created_at = excluded.created_at'
                );
                $nowTs = gmdate('Y-m-d\TH:i:s\Z');
                foreach (['/products/' . $slug, '/products/' . $slug . '.html'] as $sourcePath) {
                    $redir->execute([
                        ':src' => $sourcePath,
                        ':tgt' => $redirectTarget,
                        ':reason' => 'حذف محصول ' . $row['title'],
                        ':ts' => $nowTs,
                    ]);
                }
            }

            $del = $pdo->prepare('DELETE FROM products WHERE id = :id');
            $del->execute([':id' => $id]);
            $pdo->commit();

            $this->audit->record($actorUserId ?: null, $actorUsername, 'product_deleted', 'product', $slug, [
                'title' => $row['title'],
                'redirect' => $redirectTarget,
            ]);
            return true;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Active 301 redirects recorded in DB.
     *
     * @return array<int, array<string, mixed>>
     */
    public function redirects(): array
    {
        return $this->db->pdo()->query('SELECT * FROM redirects ORDER BY id ASC')->fetchAll();
    }

    /**
     * Count how many products have unpublished draft changes.
     */
    public function countPendingChanges(): int
    {
        $all = $this->all();
        $pending = 0;
        foreach ($all as $p) {
            if (!empty($p['has_unpublished_changes'])) {
                $pending++;
            }
        }
        return $pending;
    }

    /**
     * Scan static text occurrences of hardcoded counts ("۷" / "هفت" / "seven" / "7")
     * across index.html, en/index.html, and products.html when published product count != 7.
     *
     * @return array<int, array{file: string, line: int, match: string, excerpt: string}>
     */
    public function scanCountWarnings(): array
    {
        $publishedCount = count($this->published(false));
        if ($publishedCount === 7) {
            return [];
        }

        $targets = [
            'index.html' => '/(هفت|<dd>۷<\/dd>|۷\s*خانواده)/u',
            'en/index.html' => '/(\bseven\b|<dd>7<\/dd>)/i',
            'products.html' => '/(هفت|۷)/u',
        ];

        $warnings = [];
        foreach ($targets as $rel => $pattern) {
            $abs = $this->config->siteRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
            if (!is_file($abs)) {
                continue;
            }
            $lines = @file($abs, FILE_IGNORE_NEW_LINES);
            if (!is_array($lines)) {
                continue;
            }
            foreach ($lines as $idx => $lineText) {
                $lineNo = $idx + 1;
                if (preg_match($pattern, $lineText, $m)) {
                    // Skip HTML comment markers or URL paths
                    if (str_contains($lineText, 'NDT:region:') || str_contains($lineText, 'IR-07') || str_contains($lineText, 'position": 7')) {
                        continue;
                    }
                    $warnings[] = [
                        'file' => $rel,
                        'line' => $lineNo,
                        'match' => $m[0],
                        'excerpt' => mb_substr(trim(strip_tags($lineText)), 0, 110, 'UTF-8'),
                    ];
                }
            }
        }
        return $warnings;
    }

    /**
     * Convert plain-text *word* emphasis safely to <em>word</em> with full HTML escaping.
     */
    public static function formatTitleEm(string $text): string
    {
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return preg_replace('/\*([^*\r\n]+)\*/u', '<em>$1</em>', $escaped) ?? $escaped;
    }

    /**
     * Strip *...* markers to plain text.
     */
    public static function stripEmMarkers(string $text): string
    {
        return str_replace('*', '', $text);
    }

    /**
     * Reconstruct `foo *bar*` from DOM element containing text and <em>bar</em>.
     */
    private static function domInnerToMarked(?\DOMNode $node): string
    {
        if (!$node) {
            return '';
        }
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $out .= $child->nodeValue;
            } elseif ($child->nodeName === 'em') {
                $out .= '*' . trim((string) $child->textContent) . '*';
            } else {
                $out .= $child->textContent;
            }
        }
        return trim(preg_replace('/\s+/u', ' ', $out) ?? $out);
    }

    /**
     * Import all existing products from live site HTML & JS files into SQLite cleanly.
     *
     * @return array{imported: int, warnings: array<int, string>}
     */
    public function importFromSiteFiles(): array
    {
        $siteRoot = $this->config->siteRoot;
        $warnings = [];

        $productsJs = (string) @file_get_contents($siteRoot . '/src/products.js');
        $chromeJs   = (string) @file_get_contents($siteRoot . '/src/chrome.js');
        $galleryJs  = (string) @file_get_contents($siteRoot . '/src/gallery.js');
        $uiJs       = (string) @file_get_contents($siteRoot . '/src/ui.js');
        $indexHtml  = (string) @file_get_contents($siteRoot . '/index.html');
        $enHtml     = (string) @file_get_contents($siteRoot . '/en/index.html');
        $catalogHtml = (string) @file_get_contents($siteRoot . '/products.html');

        // 1. Parse JS data structures
        $catalogOrder = $this->parseProductsJs($productsJs);
        if ($catalogOrder === []) {
            $warnings[] = 'آرایهٔ PRODUCTS_CATALOG در src/products.js پارس نشد.';
        }
        $chromeFa = $this->parseChromeServices($chromeJs, 'CHROME_CONFIG_FA');
        $chromeEn = $this->parseChromeServices($chromeJs, 'CHROME_CONFIG_EN');
        $galleryFa = $this->parseGalleryJs($galleryJs, 'GALLERY_IMAGES');
        $galleryEn = $this->parseGalleryJs($galleryJs, 'GALLERY_IMAGES_EN');
        $uiEn = $this->parseUiEnJs($uiJs);

        // 2. Parse HTML overview pages
        $catalogCards = $this->parseCatalogCardsHtml($catalogHtml, $warnings);
        $homeServices = $this->parseHomeServices($indexHtml, 'fa');
        $enServices   = $this->parseHomeServices($enHtml, 'en');

        $slugs = array_keys($catalogOrder);
        if ($slugs === []) {
            foreach (glob($siteRoot . '/products/*.html') ?: [] as $f) {
                $slugs[] = basename($f, '.html');
            }
        }

        $pdo = $this->db->pdo();
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $imported = 0;

        $pdo->beginTransaction();
        try {
            $insert = $pdo->prepare(
                'INSERT INTO products (slug, status, title, category_key, sort_order, version, has_3d, data_json, published_data_json, published_hash, created_at, updated_at, published_at)
                 VALUES (:slug, :status, :title, :category_key, :sort_order, 1, :has_3d, :data_json, :pub_json, :pub_hash, :created_at, :updated_at, :published_at)'
            );

            $order = 1;
            foreach ($slugs as $slug) {
                $detailPath = $siteRoot . '/products/' . $slug . '.html';
                $detailRaw = is_file($detailPath) ? (string) @file_get_contents($detailPath) : '';
                if ($detailRaw === '') {
                    $warnings[] = 'فایل جزئیات محصول یافت نشد: products/' . $slug . '.html';
                    continue;
                }

                $parsedDetail = $this->parseProductDetailHtml($slug, $detailRaw);
                $card = $catalogCards[$slug] ?? [];
                $homeItem = $homeServices[$slug] ?? [];
                $enItem = $enServices[$slug] ?? [];
                $enDetail = $uiEn[$slug] ?? [];
                $catJs = $catalogOrder[$slug] ?? [];

                $cats = $card['categories'] ?? ['vehicle'];
                $coverImg = $card['cover_image'] ?? ($parsedDetail['og_image'] ?? '');
                $chromeImg = $chromeFa[$slug]['img'] ?? $coverImg;
                if ($chromeImg !== '') {
                    $chromeImg = basename($chromeImg);
                }

                $structured = [
                    'slug' => $slug,
                    'title_fa' => $parsedDetail['breadcrumb_title'] ?: ($catJs['title'] ?? $slug),
                    'hero_title_fa' => $parsedDetail['hero_title_marked'] ?: ($catJs['title'] ?? $slug),
                    'kicker_fa' => $parsedDetail['kicker_fa'],
                    'lead_fa' => $parsedDetail['lead_fa'],
                    'short_intro_title_fa' => $parsedDetail['short_intro_title_fa'],
                    'short_intro_fa' => $parsedDetail['short_intro_fa'],
                    'layout_variant' => $parsedDetail['layout_variant'],
                    'hero_primary_cta_label' => $parsedDetail['hero_primary_cta_label'],
                    'hero_secondary_cta_label' => $parsedDetail['hero_secondary_cta_label'],
                    'hero_secondary_cta_href' => $parsedDetail['hero_secondary_cta_href'],
                    'home_summary_fa' => $homeItem['summary'] ?? ($card['use'] ?? ''),
                    'catalog_use_fa' => $card['use'] ?? ($homeItem['summary'] ?? ''),
                    'catalog_meta_label_fa' => $card['meta_label'] ?? 'محصولات تخصصی',
                    'catalog_categories' => $cats,
                    'catalog_features' => $card['features'] ?? [],
                    'products_js_summary' => $catJs['summary'] ?? ($homeItem['summary'] ?? ''),
                    'audience_kicker_fa' => $parsedDetail['audience_kicker_fa'],
                    'audience_heading_fa' => $parsedDetail['audience_heading_fa'],
                    'suitable_spaces' => $parsedDetail['suitable_spaces'],
                    'prose_kicker_fa' => $parsedDetail['prose_kicker_fa'],
                    'prose_heading_fa' => $parsedDetail['prose_heading_fa'],
                    'prose_blocks' => $parsedDetail['prose_blocks'],
                    'specs_kicker_fa' => $parsedDetail['specs_kicker_fa'],
                    'specs_heading_fa' => $parsedDetail['specs_heading_fa'],
                    'specs' => $parsedDetail['specs'],
                    'scope_kicker_fa' => $parsedDetail['scope_kicker_fa'],
                    'scope_heading_fa' => $parsedDetail['scope_heading_fa'],
                    'scope_items' => $parsedDetail['scope_items'],
                    'faq_kicker_fa' => $parsedDetail['faq_kicker_fa'],
                    'faq_heading_fa' => $parsedDetail['faq_heading_fa'],
                    'faqs' => $parsedDetail['faqs'],
                    'custom_sections' => $parsedDetail['custom_sections'] ?? [],
                    'final_cta_title' => $parsedDetail['final_cta_title'],
                    'final_cta_text' => $parsedDetail['final_cta_text'],
                    'final_cta_button' => $parsedDetail['final_cta_button'],
                    'related_title' => $parsedDetail['related_title'],
                    'related_mode' => $parsedDetail['related_mode'],
                    'related_slugs' => $parsedDetail['related_slugs'],
                    'related_notes' => $parsedDetail['related_notes'],
                    'cover_image' => $coverImg,
                    'cover_alt' => $card['cover_alt'] ?? ($parsedDetail['og_image_alt'] ?? ''),
                    'cover_width' => $card['cover_width'] ?? ($parsedDetail['og_image_width'] ?? 1200),
                    'cover_height' => $card['cover_height'] ?? ($parsedDetail['og_image_height'] ?? 896),
                    'chrome_nav_img' => $chromeImg,
                    'images_fa' => $galleryFa[$slug] ?? [],
                    'seo' => [
                        'meta_title' => $parsedDetail['meta_title'],
                        'meta_description' => $parsedDetail['meta_description'],
                        'og_title' => $parsedDetail['og_title'],
                        'og_description' => $parsedDetail['og_description'],
                        'twitter_title' => $parsedDetail['twitter_title'],
                        'twitter_description' => $parsedDetail['twitter_description'],
                        'og_image' => $parsedDetail['og_image'],
                        'og_image_width' => $parsedDetail['og_image_width'],
                        'og_image_height' => $parsedDetail['og_image_height'],
                        'og_image_alt' => $parsedDetail['og_image_alt'],
                        'service_type' => $parsedDetail['service_type'],
                        'service_description' => $parsedDetail['service_description'],
                        'jsonld_list_desc' => $catalogCards[$slug]['jsonld_desc'] ?? ($card['use'] ?? ''),
                        'home_jsonld_desc' => $homeItem['jsonld_desc'] ?? ($homeItem['summary'] ?? ''),
                    ],
                    'en' => [
                        'enabled' => $enItem !== [] || $enDetail !== [],
                        'title' => $enItem['title'] ?? ($chromeEn[$slug]['title'] ?? ''),
                        'chrome_title' => $chromeEn[$slug]['title'] ?? ($enItem['title'] ?? ''),
                        'home_summary' => $enItem['summary'] ?? '',
                        'specs' => $enItem['specs'] ?? [],
                        'overview' => $enDetail['overview'] ?? '',
                        'detail_specs' => $enDetail['specs'] ?? [],
                        'applications' => $enDetail['applications'] ?? [],
                        'scope' => $enDetail['scope'] ?? [],
                        'jsonld_description' => $enItem['jsonld_desc'] ?? ($enDetail['overview'] ?? ''),
                        'images' => $galleryEn[$slug] ?? [],
                        'model_aria_label' => $enItem['model_aria_label'] ?? '',
                        'toggle_aria_label' => $enItem['toggle_aria_label'] ?? '',
                    ],
                    'rendering' => [
                        'has_3d' => true,
                        'svg_fallback_viewbox' => $parsedDetail['svg_viewbox'],
                        'svg_fallback_inner' => $parsedDetail['svg_inner'],
                        'render_label_fa' => $parsedDetail['render_label_fa'],
                        'toggle_label_fa' => $parsedDetail['toggle_label_fa'],
                        'scrubber_label_fa' => $parsedDetail['scrubber_label_fa'],
                        'noscript_footer_text_fa' => $parsedDetail['noscript_footer_text_fa'],
                        'noscript_footer_guide_label' => $parsedDetail['noscript_footer_guide_label'],
                        'noscript_footer_guide_href' => $parsedDetail['noscript_footer_guide_href'],
                    ],
                ];

                $json = json_encode($structured, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($json === false) {
                    throw new RuntimeException('JSON encode error on seed for ' . $slug);
                }

                $insert->execute([
                    ':slug' => $slug,
                    ':status' => self::STATUS_PUBLISHED,
                    ':title' => $structured['title_fa'],
                    ':category_key' => $cats[0] ?? 'vehicle',
                    ':sort_order' => $order++,
                    ':has_3d' => 1,
                    ':data_json' => $json,
                    ':pub_json' => $json,
                    ':pub_hash' => hash('sha256', $json),
                    ':created_at' => $now,
                    ':updated_at' => $now,
                    ':published_at' => $now,
                ]);
                $imported++;
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $this->logger->info('product_store', 'Imported initial products from public files', [
            'imported' => $imported,
            'warnings' => $warnings,
        ]);

        return ['imported' => $imported, 'warnings' => $warnings];
    }

    /**
     * Re-sync `published_data_json` when needed or fetch structured array.
     *
     * @return array<string, mixed>
     */
    private function hydrateProductRow(array $row, bool $preferPublished = false): array
    {
        $draftData = json_decode((string) ($row['data_json'] ?? '{}'), true);
        if (!is_array($draftData)) {
            $draftData = [];
        }
        $pubData = null;
        if (!empty($row['published_data_json'])) {
            $decodedPub = json_decode((string) $row['published_data_json'], true);
            if (is_array($decodedPub)) {
                $pubData = $decodedPub;
            }
        }

        $activeData = ($preferPublished && $pubData !== null) ? $pubData : $draftData;
        $draftHash = hash('sha256', (string) ($row['data_json'] ?? ''));
        $pubHash = (string) ($row['published_hash'] ?? '');

        $row['data'] = $activeData;
        $row['draft_data'] = $draftData;
        $row['published_data'] = $pubData;
        $row['has_unpublished_changes'] = $row['status'] !== self::STATUS_ARCHIVED && ($pubHash === '' || $draftHash !== $pubHash);
        $row['has_3d'] = (bool) $row['has_3d'];
        return $row;
    }

    private function seedDefaultCategories(): void
    {
        $pdo = $this->db->pdo();
        $defaults = [
            ['vehicle',  'پارکینگی و خودرو',        'Parking & Vehicle Access',    'پارکینگی و خودرو',        1],
            ['entrance', 'ورودی ساختمان و فروشگاه', 'Commercial & Building Entry', 'ورودی ساختمان و فروشگاه', 2],
            ['facade',   'بالکن، تراس و نما',       'Balcony, Terrace & Facade',   'بالکن، تراس و نما',       3],
        ];
        $stmt = $pdo->prepare(
            "INSERT OR IGNORE INTO categories (key, title_fa, title_en, meta_label_fa, sort_order, type) VALUES (?, ?, ?, ?, ?, 'product')"
        );
        foreach ($defaults as $d) {
            $stmt->execute($d);
        }
    }

    private function normalizeSlug(string $raw): string
    {
        $s = strtolower(trim($raw));
        $s = preg_replace('/[^a-z0-9-]+/', '-', $s) ?? '';
        $s = preg_replace('/-+/', '-', $s) ?? '';
        return trim($s, '-');
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existing
     * @return array<int, string>
     */
    private function validateProductInput(string $slug, array $input, ?array $existing): array
    {
        $errors = [];
        if ($slug === '' || !preg_match('/^[a-z][a-z0-9-]{1,40}$/', $slug)) {
            $errors[] = 'اسلاگ باید با حرف کوچک انگلیسی شروع شود و فقط شامل حروف کوچک انگلیسی، اعداد و خط تیره (۲ تا ۴۱ کاراکتر) باشد.';
        }
        $reserved = ['all', 'new', 'edit', 'delete', 'admin', 'index', 'general'];
        if (in_array($slug, $reserved, true)) {
            $errors[] = 'این اسلاگ رزرو شده است و قابل استفاده نیست.';
        }

        // Duplicate slug check
        $stmt = $this->db->pdo()->prepare('SELECT id FROM products WHERE slug = :s LIMIT 1');
        $stmt->execute([':s' => $slug]);
        $foundId = $stmt->fetchColumn();
        if ($foundId !== false && ($existing === null || (int) $foundId !== (int) $existing['id'])) {
            $errors[] = 'اسلاگ انتخاب‌شده قبلاً برای محصول دیگری ثبت شده است.';
        }

        $d = is_array($input['data'] ?? null) ? $input['data'] : $input;
        $title = trim((string) ($d['title_fa'] ?? ''));
        if ($title === '' && trim((string) ($d['hero_title_fa'] ?? '')) !== '') {
            $title = trim(strip_tags(self::stripEmMarkers((string) $d['hero_title_fa'])));
        }
        if ($title === '' || mb_strlen($title, 'UTF-8') < 2) {
            $errors[] = 'عنوان فارسی محصول الزامی است.';
        }

        $lead = trim((string) ($d['lead_fa'] ?? ''));

        // Reject raw HTML tags in plain-text fields
        $checkFields = [
            'عنوان' => $title,
            'تیتر اصلی' => (string) ($d['hero_title_fa'] ?? ''),
            'توضیح کوتاه' => $lead,
            'عنوان سئو' => (string) ($d['seo']['meta_title'] ?? ''),
            'توضیح متا' => (string) ($d['seo']['meta_description'] ?? ''),
        ];
        foreach ($checkFields as $label => $val) {
            if (preg_match('/<\s*\/?\s*[a-z!][^>]*>/i', $val)) {
                $errors[] = "استفاده از تگ HTML خام در فیلد «{$label}» مجاز نیست. برای تاکید روی کلمه از *کلمه* استفاده کنید.";
            }
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existing
     * @return array<string, mixed>
     */
    private function buildStructuredPayload(string $slug, array $input, ?array $existing): array
    {
        $prev = $existing['data'] ?? [];
        $d = is_array($input['data'] ?? null) ? $input['data'] : $input;

        $cleanText = static fn (mixed $v, string $fallback = ''): string => trim(strip_tags((string) ($v ?? $fallback)));
        $cleanNonEmpty = static function (mixed $v, string $fallback = ''): string {
            $t = trim(strip_tags((string) ($v ?? '')));
            return $t !== '' ? $t : $fallback;
        };
        $title = $cleanText($d['title_fa'] ?? '', (string) ($prev['title_fa'] ?? ''));
        $heroTitle = $cleanNonEmpty($d['hero_title_fa'] ?? null, $title);
        $lead = $cleanText($d['lead_fa'] ?? '', (string) ($prev['lead_fa'] ?? ''));

        // Categories
        $cats = array_values(array_unique(array_filter(array_map(
            static fn ($v) => preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string) $v))) ?? '',
            (array) ($d['catalog_categories'] ?? ($prev['catalog_categories'] ?? ['vehicle']))
        ))));
        if ($cats === []) {
            $cats = ['vehicle'];
        }

        // Pair helpers
        $cleanPairs = static function (array $rows, string $k1, string $k2) use ($cleanText): array {
            $out = [];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $a = $cleanText($row[$k1] ?? '');
                $b = $cleanText($row[$k2] ?? '');
                if ($a !== '' || $b !== '') {
                    $out[] = [$k1 => $a, $k2 => $b];
                }
            }
            return $out;
        };

        $cleanImages = static function (array $rows) use ($cleanText): array {
            $out = [];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $src = basename((string) preg_replace('/[?#].*$/', '', $cleanText($row['src'] ?? '')));
                if ($src === '') {
                    continue;
                }
                $out[] = [
                    'src' => $src,
                    'title' => $cleanText($row['title'] ?? ''),
                    'alt' => $cleanText($row['alt'] ?? ''),
                ];
            }
            return $out;
        };

        $features = array_values(array_filter(array_map(
            static fn ($x) => $cleanText($x),
            (array) ($d['catalog_features'] ?? ($prev['catalog_features'] ?? []))
        ), static fn ($v) => $v !== ''));

        $renderPrev = is_array($prev['rendering'] ?? null) ? $prev['rendering'] : [];
        $has3d = !empty($renderPrev['has_3d']);

        $imagesFa = isset($d['images_fa']) && is_array($d['images_fa'])
            ? $cleanImages($d['images_fa'])
            : ($prev['images_fa'] ?? []);

        $seoIn = is_array($d['seo'] ?? null) ? $d['seo'] : [];
        $seoPrev = is_array($prev['seo'] ?? null) ? $prev['seo'] : [];

        $coverImg = basename((string) preg_replace('/[?#].*$/', '', $cleanText($d['cover_image'] ?? '', (string) ($prev['cover_image'] ?? ''))));
        if ($coverImg === '' && !empty($imagesFa[0]['src'])) {
            $coverImg = (string) $imagesFa[0]['src'];
        }
        if ($coverImg === '') {
            $navFallback = basename((string) preg_replace('/[?#].*$/', '', $cleanText($d['chrome_nav_img'] ?? '')));
            $ogFallback = basename((string) preg_replace('/[?#].*$/', '', $cleanText($seoIn['og_image'] ?? '')));
            $coverImg = $navFallback !== '' ? $navFallback : $ogFallback;
        }
        $coverAlt = $cleanNonEmpty($d['cover_alt'] ?? null, (string) ($imagesFa[0]['alt'] ?? ($prev['cover_alt'] ?? $title)));
        if (!$has3d && $imagesFa === [] && $coverImg !== '') {
            $imagesFa = [[
                'src' => $coverImg,
                'title' => $title,
                'alt' => $coverAlt,
            ]];
        }
        [$cw, $ch] = $this->resolveImageDimensions($coverImg, (int) ($d['cover_width'] ?? ($prev['cover_width'] ?? 1200)), (int) ($d['cover_height'] ?? ($prev['cover_height'] ?? 896)));

        $ogImg = basename((string) preg_replace('/[?#].*$/', '', $cleanNonEmpty($seoIn['og_image'] ?? null, $coverImg)));
        if ($ogImg === '') {
            $ogImg = $coverImg;
        }
        [$ogW, $ogH] = $this->resolveImageDimensions($ogImg, (int) ($seoIn['og_image_width'] ?? ($seoPrev['og_image_width'] ?? $cw)), (int) ($seoIn['og_image_height'] ?? ($seoPrev['og_image_height'] ?? $ch)));

        $metaTitle = $cleanNonEmpty($seoIn['meta_title'] ?? null, $title . ' | نوین درب تهران');
        $metaDesc = $cleanNonEmpty($seoIn['meta_description'] ?? null, $lead !== '' ? $lead : $title);

        $enIn = is_array($d['en'] ?? null) ? $d['en'] : [];
        $enPrev = is_array($prev['en'] ?? null) ? $prev['en'] : [];
        $enTitle = $cleanText($enIn['title'] ?? '', (string) ($enPrev['title'] ?? ''));
        $enSummary = $cleanText($enIn['home_summary'] ?? '', (string) ($enPrev['home_summary'] ?? ''));

        $enSpecs = [];
        foreach ((array) ($enIn['specs'] ?? ($enPrev['specs'] ?? [])) as $pair) {
            if (is_array($pair)) {
                $k = $cleanText($pair[0] ?? ($pair['label'] ?? ''));
                $v = $cleanText($pair[1] ?? ($pair['value'] ?? ''));
                if ($k !== '' || $v !== '') {
                    $enSpecs[] = [$k, $v];
                }
            }
        }
        $enDetailSpecs = [];
        foreach ((array) ($enIn['detail_specs'] ?? ($enPrev['detail_specs'] ?? [])) as $pair) {
            if (is_array($pair)) {
                $k = $cleanText($pair[0] ?? ($pair['label'] ?? ''));
                $v = $cleanText($pair[1] ?? ($pair['value'] ?? ''));
                if ($k !== '' || $v !== '') {
                    $enDetailSpecs[] = [$k, $v];
                }
            }
        }

        $layoutVariant = $cleanNonEmpty($d['layout_variant'] ?? null, (string) ($prev['layout_variant'] ?? 'specs'));
        if (!in_array($layoutVariant, ['showcase', 'specs'], true)) {
            $layoutVariant = 'specs';
        }

        $relSlugs = array_values(array_filter(array_map(
            fn ($s) => $this->normalizeSlug((string) $s),
            (array) ($d['related_slugs'] ?? ($prev['related_slugs'] ?? []))
        ), static fn ($s) => $s !== '' && $s !== $slug));

        $relMode = $cleanNonEmpty($d['related_mode'] ?? null, (string) ($prev['related_mode'] ?? 'auto'));
        if (!in_array($relMode, ['auto', 'manual', 'all_others'], true)) {
            $relMode = 'auto';
        }

        $relNotes = [];
        foreach ((array) ($d['related_notes'] ?? ($prev['related_notes'] ?? [])) as $rSlug => $rNote) {
            $ns = $this->normalizeSlug((string) $rSlug);
            $nt = $cleanText($rNote);
            if ($ns !== '' && $nt !== '') {
                $relNotes[$ns] = $nt;
            }
        }

        $cardCustom = array_key_exists('card_summary_custom', $d)
            ? !empty($d['card_summary_custom'])
            : !empty($prev['card_summary_custom']);
        if (array_key_exists('card_summary_custom', $d) && !$cardCustom) {
            $homeSum = $lead;
            $catUse = $lead;
            $productsJsSum = $lead;
        } else {
            $homeSum = $cleanNonEmpty($d['home_summary_fa'] ?? null, $lead);
            $catUse = $cleanNonEmpty($d['catalog_use_fa'] ?? null, $homeSum);
            $productsJsSum = $cleanNonEmpty($d['products_js_summary'] ?? null, $homeSum);
        }

        $cleanCustomSections = [];
        $hasCustomKey = !empty($d['_has_custom_sections']) || array_key_exists('custom_sections', $d);
        $rawCustomSections = $hasCustomKey
            ? (array) ($d['custom_sections'] ?? [])
            : (array) ($prev['custom_sections'] ?? []);
        foreach ($rawCustomSections as $cSec) {
            if (!is_array($cSec)) {
                continue;
            }
            $cKind = trim((string) ($cSec['kind'] ?? 'specs'));
            if (!in_array($cKind, ['specs', 'cards', 'prose'], true)) {
                $cKind = 'specs';
            }
            $cHeading = $cleanText($cSec['heading'] ?? '');
            $cSurface = !empty($cSec['surface']);
            $cItems = $cKind === 'specs'
                ? $cleanPairs((array) ($cSec['items'] ?? []), 'label', 'value')
                : $cleanPairs((array) ($cSec['items'] ?? []), 'title', 'text');
            if ($cHeading !== '' || $cItems !== []) {
                $cleanCustomSections[] = [
                    'kind' => $cKind,
                    'surface' => $cSurface,
                    'heading' => $cHeading,
                    'items' => $cItems,
                ];
            }
        }

        return [
            'slug' => $slug,
            'title_fa' => $title,
            'hero_title_fa' => $heroTitle,
            'kicker_fa' => $cleanText($d['kicker_fa'] ?? '', (string) ($prev['kicker_fa'] ?? '')),
            'lead_fa' => $lead,
            'short_intro_title_fa' => $cleanText($d['short_intro_title_fa'] ?? '', (string) ($prev['short_intro_title_fa'] ?? '')),
            'short_intro_fa' => $cleanText($d['short_intro_fa'] ?? '', (string) ($prev['short_intro_fa'] ?? '')),
            'layout_variant' => $layoutVariant,
            'hero_primary_cta_label' => $cleanNonEmpty($d['hero_primary_cta_label'] ?? null, (string) ($prev['hero_primary_cta_label'] ?? 'درخواست مشاوره و قیمت')),
            'hero_secondary_cta_label' => $cleanNonEmpty($d['hero_secondary_cta_label'] ?? null, (string) ($prev['hero_secondary_cta_label'] ?? 'بازگشت به لیست محصولات')),
            'hero_secondary_cta_href' => $cleanNonEmpty($d['hero_secondary_cta_href'] ?? null, (string) ($prev['hero_secondary_cta_href'] ?? '../products')),
            'card_summary_custom' => $cardCustom,
            'home_summary_fa' => $homeSum,
            'catalog_use_fa' => $catUse,
            'catalog_meta_label_fa' => $cleanNonEmpty($d['catalog_meta_label_fa'] ?? null, (string) ($prev['catalog_meta_label_fa'] ?? 'تجهیزات تخصصی')),
            'catalog_categories' => $cats,
            'catalog_features' => $features,
            'products_js_summary' => $productsJsSum,
            'audience_kicker_fa' => $cleanText($d['audience_kicker_fa'] ?? '', (string) ($prev['audience_kicker_fa'] ?? '')),
            'audience_heading_fa' => $cleanText($d['audience_heading_fa'] ?? '', (string) ($prev['audience_heading_fa'] ?? 'مناسب چه *فضایی* است؟')),
            'suitable_spaces' => isset($d['suitable_spaces']) ? $cleanPairs((array) $d['suitable_spaces'], 'title', 'text') : ($prev['suitable_spaces'] ?? []),
            'prose_kicker_fa' => $cleanText($d['prose_kicker_fa'] ?? '', (string) ($prev['prose_kicker_fa'] ?? '')),
            'prose_heading_fa' => $cleanText($d['prose_heading_fa'] ?? '', (string) ($prev['prose_heading_fa'] ?? 'شرح کامل *' . $title . '*')),
            'prose_blocks' => isset($d['prose_blocks']) ? $cleanPairs((array) $d['prose_blocks'], 'title', 'text') : ($prev['prose_blocks'] ?? []),
            'specs_kicker_fa' => $cleanText($d['specs_kicker_fa'] ?? '', (string) ($prev['specs_kicker_fa'] ?? '')),
            'specs_heading_fa' => $cleanText($d['specs_heading_fa'] ?? '', (string) ($prev['specs_heading_fa'] ?? 'پارامترها و *مشخصات پایه*')),
            'specs' => isset($d['specs']) ? $cleanPairs((array) $d['specs'], 'label', 'value') : ($prev['specs'] ?? []),
            'scope_kicker_fa' => $cleanText($d['scope_kicker_fa'] ?? '', (string) ($prev['scope_kicker_fa'] ?? '')),
            'scope_heading_fa' => $cleanText($d['scope_heading_fa'] ?? '', (string) ($prev['scope_heading_fa'] ?? 'خدمات ما برای *این محصول*')),
            'scope_items' => isset($d['scope_items']) ? $cleanPairs((array) $d['scope_items'], 'title', 'text') : ($prev['scope_items'] ?? []),
            'faq_kicker_fa' => $cleanText($d['faq_kicker_fa'] ?? '', (string) ($prev['faq_kicker_fa'] ?? '')),
            'faq_heading_fa' => $cleanText($d['faq_heading_fa'] ?? '', (string) ($prev['faq_heading_fa'] ?? 'سوالات متداول *خریداران*')),
            'faqs' => isset($d['faqs']) ? $cleanPairs((array) $d['faqs'], 'question', 'answer') : ($prev['faqs'] ?? []),
            'custom_sections' => $cleanCustomSections,
            'final_cta_title' => $cleanText($d['final_cta_title'] ?? '', (string) ($prev['final_cta_title'] ?? '')),
            'final_cta_text' => $cleanText($d['final_cta_text'] ?? '', (string) ($prev['final_cta_text'] ?? '')),
            'final_cta_button' => $cleanNonEmpty($d['final_cta_button'] ?? null, (string) ($prev['final_cta_button'] ?? 'درخواست مشاوره')),
            'related_title' => $cleanNonEmpty($d['related_title'] ?? null, (string) ($prev['related_title'] ?? 'سایر محصولات نوین درب تهران')),
            'related_mode' => $relMode,
            'related_slugs' => $relSlugs,
            'related_notes' => $relNotes,
            'cover_image' => $coverImg,
            'cover_alt' => $coverAlt,
            'cover_width' => $cw,
            'cover_height' => $ch,
            'chrome_nav_img' => basename($cleanNonEmpty($d['chrome_nav_img'] ?? null, (string) ($prev['chrome_nav_img'] ?? $coverImg))),
            'images_fa' => $imagesFa,
            'seo' => [
                'meta_title' => $metaTitle,
                'meta_description' => $metaDesc,
                'og_title' => $cleanNonEmpty($seoIn['og_title'] ?? null, $metaTitle),
                'og_description' => $cleanNonEmpty($seoIn['og_description'] ?? null, $metaDesc),
                'twitter_title' => $cleanNonEmpty($seoIn['twitter_title'] ?? null, $metaTitle),
                'twitter_description' => $cleanNonEmpty($seoIn['twitter_description'] ?? null, $metaDesc),
                'og_image' => $ogImg,
                'og_image_width' => $ogW,
                'og_image_height' => $ogH,
                'og_image_alt' => $cleanNonEmpty($seoIn['og_image_alt'] ?? null, $coverAlt),
                'service_type' => $cleanNonEmpty($seoIn['service_type'] ?? null, 'فروش، نصب، تعمیر و سرویس ' . $title),
                'service_description' => $cleanNonEmpty($seoIn['service_description'] ?? null, $metaDesc),
                'jsonld_list_desc' => $cleanNonEmpty($seoIn['jsonld_list_desc'] ?? null, $catUse),
                'home_jsonld_desc' => $cleanNonEmpty($seoIn['home_jsonld_desc'] ?? null, $homeSum),
            ],
            'en' => [
                'enabled' => !empty($enIn['enabled']) || ($enTitle !== ''),
                'title' => $enTitle,
                'chrome_title' => $cleanText($enIn['chrome_title'] ?? '', $enTitle),
                'home_summary' => $enSummary,
                'specs' => $enSpecs,
                'overview' => $cleanText($enIn['overview'] ?? '', $enSummary),
                'detail_specs' => $enDetailSpecs !== [] ? $enDetailSpecs : $enSpecs,
                'applications' => array_values(array_filter(array_map(static fn ($x) => $cleanText($x), (array) ($enIn['applications'] ?? ($enPrev['applications'] ?? []))))),
                'scope' => array_values(array_filter(array_map(static fn ($x) => $cleanText($x), (array) ($enIn['scope'] ?? ($enPrev['scope'] ?? []))))),
                'jsonld_description' => $cleanText($enIn['jsonld_description'] ?? '', $enSummary),
                'images' => (static function () use ($enIn, $enPrev, $imagesFa, $has3d, $cleanImages): array {
                    $imgs = isset($enIn['images']) && is_array($enIn['images'])
                        ? $cleanImages($enIn['images'])
                        : (array) ($enPrev['images'] ?? $imagesFa);
                    if (!$has3d && $imgs === [] && $imagesFa !== []) {
                        $imgs = $imagesFa;
                    }
                    return $imgs;
                })(),
                'model_aria_label' => (string) ($enPrev['model_aria_label'] ?? ''),
                'toggle_aria_label' => (string) ($enPrev['toggle_aria_label'] ?? ''),
            ],
            'rendering' => [
                'has_3d' => $has3d,
                'svg_fallback_viewbox' => (string) ($renderPrev['svg_fallback_viewbox'] ?? '0 0 400 260'),
                'svg_fallback_inner' => (string) ($renderPrev['svg_fallback_inner'] ?? ''),
                'render_label_fa' => (string) ($renderPrev['render_label_fa'] ?? ''),
                'toggle_label_fa' => (string) ($renderPrev['toggle_label_fa'] ?? ''),
                'scrubber_label_fa' => (string) ($renderPrev['scrubber_label_fa'] ?? ''),
                'noscript_footer_text_fa' => (string) ($renderPrev['noscript_footer_text_fa'] ?? ('نوین درب تهران — فروش، نصب، تعمیر و سرویس ' . $title . ' در تهران (شبانه‌روزی، همه روزهای هفته).')),
                'noscript_footer_guide_label' => (string) ($renderPrev['noscript_footer_guide_label'] ?? 'مقالات'),
                'noscript_footer_guide_href' => (string) ($renderPrev['noscript_footer_guide_href'] ?? '../articles'),
            ],
        ];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function resolveImageDimensions(string $filename, int $fallbackW, int $fallbackH): array
    {
        if ($filename === '') {
            return [$fallbackW, $fallbackH];
        }
        $abs = $this->config->siteRoot . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'projects-images' . DIRECTORY_SEPARATOR . basename($filename);
        if (is_file($abs)) {
            $info = @getimagesize($abs);
            if (is_array($info) && !empty($info[0]) && !empty($info[1])) {
                return [(int) $info[0], (int) $info[1]];
            }
        }
        return [$fallbackW, $fallbackH];
    }

    // =========================================================================
    // Initial Site Parsers (Zero Fabricated Data)
    // =========================================================================

    /**
     * @return array<string, array{key: string, title: string, summary: string, href: string}>
     */
    private function parseProductsJs(string $raw): array
    {
        $items = [];
        if (preg_match('/export const PRODUCTS_CATALOG\s*=\s*\[(.*?)\];/s', $raw, $m)) {
            preg_match_all('/\{([^{}]+)\}/s', $m[1], $blocks);
            foreach ($blocks[1] as $block) {
                if (
                    preg_match('/key:\s*"([^"]+)"/', $block, $k) &&
                    preg_match('/title:\s*"([^"]+)"/', $block, $t) &&
                    preg_match('/summary:\s*"([^"]+)"/', $block, $s) &&
                    preg_match('/href:\s*"([^"]+)"/', $block, $h)
                ) {
                    $items[$k[1]] = [
                        'key' => $k[1],
                        'title' => $t[1],
                        'summary' => $s[1],
                        'href' => $h[1],
                    ];
                }
            }
        }
        return $items;
    }

    /**
     * @return array<string, array{id: string, title: string, href: string, img: string}>
     */
    private function parseChromeServices(string $raw, string $constName): array
    {
        $out = [];
        if (preg_match('/const\s+' . preg_quote($constName, '/') . '\s*=.*?services:\s*\[(.*?)\]/s', $raw, $m)) {
            preg_match_all('/\{\s*id:\s*"([^"]+)",\s*title:\s*"([^"]+)",\s*href:\s*"([^"]+)",\s*img:\s*"([^"]+)"\s*\}/', $m[1], $matches, PREG_SET_ORDER);
            foreach ($matches as $row) {
                $out[$row[1]] = [
                    'id' => $row[1],
                    'title' => $row[2],
                    'href' => $row[3],
                    'img' => $row[4],
                ];
            }
        }
        return $out;
    }

    /**
     * @return array<string, array<int, array{src: string, title: string, alt: string}>>
     */
    private function parseGalleryJs(string $raw, string $constName): array
    {
        $out = [];
        if (preg_match('/export const\s+' . preg_quote($constName, '/') . '\s*=\s*\{(.*?)\n\};/s', $raw, $m)) {
            preg_match_all('/(\w+):\s*\[(.*?)\]/s', $m[1], $groups, PREG_SET_ORDER);
            foreach ($groups as $g) {
                $items = [];
                preg_match_all('/\{\s*src:\s*"([^"]+)",\s*title:\s*"([^"]+)",\s*alt:\s*"([^"]+)"\s*\}/', $g[2], $rows, PREG_SET_ORDER);
                foreach ($rows as $r) {
                    $items[] = ['src' => $r[1], 'title' => $r[2], 'alt' => $r[3]];
                }
                $out[$g[1]] = $items;
            }
        }
        return $out;
    }

    /**
     * Parse PRODUCT_DETAILS_EN from src/ui.js cleanly.
     *
     * @return array<string, array<string, mixed>>
     */
    private function parseUiEnJs(string $raw): array
    {
        $out = [];
        if (!preg_match('/const PRODUCT_DETAILS_EN\s*=\s*\{(.*?)\n\};/s', $raw, $m)) {
            return $out;
        }
        $body = $m[1];
        preg_match_all('/^  ([a-z][a-z0-9-]*):\s*\{(.*?)^\s{2}\},/ms', $body, $entries, PREG_SET_ORDER);
        foreach ($entries as $entry) {
            $slug = $entry[1];
            $block = $entry[2];
            $overview = '';
            if (preg_match('/overview:\s*\n?\s*"((?:[^"\\\\]|\\\\.)*)"/s', $block, $om)) {
                $overview = stripcslashes($om[1]);
            }
            $specs = [];
            if (preg_match('/specs:\s*\[(.*?)\n\s{4}\]/s', $block, $sm)) {
                preg_match_all('/\[\s*"([^"]+)"\s*,\s*"([^"]+)"\s*\]/', $sm[1], $pairs, PREG_SET_ORDER);
                foreach ($pairs as $p) {
                    $specs[] = [$p[1], $p[2]];
                }
            }
            $apps = [];
            if (preg_match('/applications:\s*\[(.*?)\n\s{4}\]/s', $block, $am)) {
                preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $am[1], $lines);
                foreach ($lines[1] as $line) {
                    $apps[] = stripcslashes($line);
                }
            }
            $scope = [];
            if (preg_match('/scope:\s*\[(.*?)\n\s{4}\]/s', $block, $scm)) {
                preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $scm[1], $lines);
                foreach ($lines[1] as $line) {
                    $scope[] = stripcslashes($line);
                }
            }
            $out[$slug] = [
                'overview' => $overview,
                'specs' => $specs,
                'applications' => $apps,
                'scope' => $scope,
            ];
        }
        return $out;
    }

    /**
     * @param array<int, string> $warnings
     * @return array<string, array<string, mixed>>
     */
    private function parseCatalogCardsHtml(string $html, array &$warnings): array
    {
        $cards = [];
        if ($html === '' || !class_exists(DOMDocument::class)) {
            return $cards;
        }
        $xpath = $this->createXPath($html);
        if ($xpath === null) {
            return $cards;
        }

        // Parse ItemList descriptions from JSON-LD in products.html
        $jsonLdDescs = [];
        foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $sc) {
            $decoded = json_decode((string) $sc->textContent, true);
            if (!is_array($decoded) || empty($decoded['@graph'])) {
                continue;
            }
            foreach ($decoded['@graph'] as $node) {
                if (($node['@type'] ?? '') === 'ItemList' && !empty($node['itemListElement'])) {
                    foreach ($node['itemListElement'] as $li) {
                        $url = (string) ($li['item']['url'] ?? '');
                        if (preg_match('/\/products\/([a-z0-9-]+)(?:\.html)?$/', $url, $um)) {
                            $jsonLdDescs[$um[1]] = (string) ($li['item']['description'] ?? '');
                        }
                    }
                }
            }
        }

        foreach ($xpath->query('//article[contains(@class,"product-card")]') ?: [] as $article) {
            if (!$article instanceof DOMElement) {
                continue;
            }
            $href = '';
            $linkNode = $xpath->query('.//a[@href]', $article)->item(0);
            if ($linkNode instanceof DOMElement) {
                $href = $linkNode->getAttribute('href');
            }
            if (!preg_match('/([a-z0-9-]+)(?:\.html)?$/', $href, $sm)) {
                $warnings[] = 'کارت محصول در products.html بدون لینک معتبر یافت شد.';
                continue;
            }
            $slug = $sm[1];
            $imgNode = $xpath->query('.//img', $article)->item(0);
            $metaSpan = $xpath->query('.//*[contains(@class,"product-card-meta")]/span', $article)->item(0);
            $useNode = $xpath->query('.//*[contains(@class,"product-card-use")]', $article)->item(0);
            $features = [];
            foreach ($xpath->query('.//*[contains(@class,"product-card-features")]/li', $article) ?: [] as $li) {
                $features[] = trim((string) $li->textContent);
            }

            $srcAttr = $imgNode instanceof DOMElement ? $imgNode->getAttribute('src') : '';
            $cards[$slug] = [
                'categories' => preg_split('/\s+/', trim($article->getAttribute('data-category'))) ?: ['vehicle'],
                'cover_image' => $srcAttr !== '' ? basename($srcAttr) : '',
                'cover_alt' => $imgNode instanceof DOMElement ? $imgNode->getAttribute('alt') : '',
                'cover_width' => $imgNode instanceof DOMElement ? (int) ($imgNode->getAttribute('width') ?: 1200) : 1200,
                'cover_height' => $imgNode instanceof DOMElement ? (int) ($imgNode->getAttribute('height') ?: 896) : 896,
                'meta_label' => $metaSpan ? trim((string) $metaSpan->textContent) : '',
                'use' => $useNode ? trim((string) $useNode->textContent) : '',
                'features' => $features,
                'jsonld_desc' => $jsonLdDescs[$slug] ?? '',
            ];
        }
        return $cards;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function parseHomeServices(string $html, string $lang): array
    {
        $out = [];
        if ($html === '' || !class_exists(DOMDocument::class)) {
            return $out;
        }
        $xpath = $this->createXPath($html);
        if ($xpath === null) {
            return $out;
        }

        $jsonLdDescs = [];
        foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $sc) {
            $decoded = json_decode((string) $sc->textContent, true);
            if (!is_array($decoded) || empty($decoded['@graph'])) {
                continue;
            }
            foreach ($decoded['@graph'] as $node) {
                if (($node['@type'] ?? '') === 'ItemList' && !empty($node['itemListElement'])) {
                    foreach ($node['itemListElement'] as $li) {
                        $url = (string) ($li['item']['url'] ?? '');
                        if ($lang === 'en' && preg_match('/#svc-([a-z0-9-]+)$/', $url, $um)) {
                            $jsonLdDescs[$um[1]] = (string) ($li['item']['description'] ?? '');
                        } elseif (preg_match('/\/products\/([a-z0-9-]+)(?:\.html)?$/', $url, $um)) {
                            $jsonLdDescs[$um[1]] = (string) ($li['item']['description'] ?? '');
                        }
                    }
                }
            }
        }

        foreach ($xpath->query('//article[contains(@class,"svc-item")]') ?: [] as $article) {
            if (!$article instanceof DOMElement) {
                continue;
            }
            $slug = trim($article->getAttribute('data-service'));
            if ($slug === '') {
                continue;
            }
            $titleEl = $xpath->query('.//*[contains(@class,"svc-body")]//h3', $article)->item(0);
            $summaryEl = $xpath->query('.//*[contains(@class,"svc-body")]/p', $article)->item(0);
            $specs = [];
            foreach ($xpath->query('.//*[contains(@class,"svc-specs")]/li', $article) ?: [] as $li) {
                $strongEl = $xpath->query('.//strong', $li)->item(0);
                if ($strongEl) {
                    $label = rtrim(trim((string) $strongEl->textContent), ':');
                    $fullText = trim((string) $li->textContent);
                    $val = trim(mb_substr($fullText, mb_strlen(trim((string) $strongEl->textContent), 'UTF-8'), null, 'UTF-8'));
                    $specs[] = [$label, $val];
                }
            }
            $renderHost = $xpath->query('.//*[contains(@class,"render-host")]', $article)->item(0);
            $toggleBtn = $xpath->query('.//*[contains(@class,"model-toggle")]', $article)->item(0);

            $out[$slug] = [
                'title' => $titleEl ? trim((string) $titleEl->textContent) : '',
                'summary' => $summaryEl ? trim((string) $summaryEl->textContent) : '',
                'specs' => $specs,
                'jsonld_desc' => $jsonLdDescs[$slug] ?? '',
                'model_aria_label' => $renderHost instanceof DOMElement ? $renderHost->getAttribute('aria-label') : '',
                'toggle_aria_label' => $toggleBtn instanceof DOMElement ? $toggleBtn->getAttribute('aria-label') : '',
            ];
        }

        return $out;
    }

    /**
     * Parse every section and head tag of products/{slug}.html cleanly.
     *
     * @return array<string, mixed>
     */
    private function parseProductDetailHtml(string $slug, string $raw): array
    {
        $xpath = $this->createXPath($raw);
        if ($xpath === null) {
            return [];
        }

        $meta = static function (string $attrName, string $attrVal) use ($xpath): string {
            $node = $xpath->query("//head/meta[@{$attrName}=\"{$attrVal}\"]")->item(0);
            return $node instanceof DOMElement ? trim($node->getAttribute('content')) : '';
        };

        $titleNode = $xpath->query('//head/title')->item(0);
        $metaTitle = $titleNode ? trim((string) $titleNode->textContent) : '';

        // Service JSON-LD
        $serviceType = '';
        $serviceDesc = '';
        foreach ($xpath->query('//script[@type="application/ld+json"]') ?: [] as $sc) {
            $decoded = json_decode((string) $sc->textContent, true);
            if (is_array($decoded) && !empty($decoded['@graph'])) {
                foreach ($decoded['@graph'] as $node) {
                    if (($node['@type'] ?? '') === 'Service') {
                        $serviceType = (string) ($node['serviceType'] ?? '');
                        $serviceDesc = (string) ($node['description'] ?? '');
                    }
                }
            }
        }

        // Fallback SVG symbol
        $svgViewbox = '0 0 400 260';
        $svgInner = '';
        if (preg_match('/<symbol\s+id="fallback-' . preg_quote($slug, '/') . '"\s+viewBox="([^"]+)">(.*?)<\/symbol>/s', $raw, $sm)) {
            $svgViewbox = $sm[1];
            $svgInner = $sm[2];
        }

        // Breadcrumb title
        $bcSpan = $xpath->query('//nav[contains(@class,"breadcrumb")]/span[@aria-current="page"]')->item(0);
        $bcTitle = $bcSpan ? trim((string) $bcSpan->textContent) : '';

        // Hero fields
        $kicker = $xpath->query('//section[contains(@class,"product-hero")]//*[contains(@class,"page-kicker")]')->item(0);
        $h1 = $xpath->query('//h1[@id="product-title"]')->item(0);
        $lead = $xpath->query('//section[contains(@class,"product-hero")]//*[contains(@class,"page-lead")]')->item(0);
        $heroOpenSlot = $xpath->query('//div[contains(@class,"product-hero-copy")]//div[contains(@class,"open-slot")]')->item(0);
        $shortIntroTitle = '';
        $shortIntroText = '';
        if ($heroOpenSlot) {
            $st = $xpath->query('.//*[contains(@class,"open-slot-title")]', $heroOpenSlot)->item(0);
            $sp = $xpath->query('.//p', $heroOpenSlot)->item(0);
            $shortIntroTitle = $st ? trim((string) $st->textContent) : '';
            $shortIntroText = $sp ? trim((string) $sp->textContent) : '';
        }

        $ctaPrimary = $xpath->query('//div[contains(@class,"product-hero-actions")]/a[contains(@class,"btn--primary")]')->item(0);
        $ctaSecondary = $xpath->query('//div[contains(@class,"product-hero-actions")]/a[contains(@class,"btn--secondary")]')->item(0);

        $renderHost = $xpath->query('//div[contains(@class,"render-host")]')->item(0);
        $toggleBtn = $xpath->query('//button[contains(@class,"model-toggle")]')->item(0);
        $scrubberInput = $xpath->query('//input[contains(@class,"model-scrubber-input")]')->item(0);

        // Bands: audience, desc (prose), specs, scope, faq
        $audienceSec = $xpath->query('//section[@aria-labelledby="audience-title"]')->item(0);
        $layoutVariant = $audienceSec ? 'showcase' : 'specs';

        $suitableSpaces = [];
        $audienceKicker = '';
        $audienceHeading = '';
        if ($audienceSec) {
            $ak = $xpath->query('.//*[contains(@class,"page-kicker")]', $audienceSec)->item(0);
            $ah = $xpath->query('.//h2[@id="audience-title"]', $audienceSec)->item(0);
            $audienceKicker = $ak ? trim((string) $ak->textContent) : '';
            $audienceHeading = self::domInnerToMarked($ah);
            foreach ($xpath->query('.//article[contains(@class,"audience-item")]', $audienceSec) ?: [] as $item) {
                $it = $xpath->query('./h3', $item)->item(0);
                $ip = $xpath->query('./p', $item)->item(0);
                $suitableSpaces[] = [
                    'title' => $it ? trim((string) $it->textContent) : '',
                    'text' => $ip ? trim((string) $ip->textContent) : '',
                ];
            }
        }

        $descSec = $xpath->query('//section[@aria-labelledby="desc-title"]')->item(0);
        $proseKicker = '';
        $proseHeading = '';
        $proseBlocks = [];
        if ($descSec) {
            $pk = $xpath->query('.//*[contains(@class,"page-kicker")]', $descSec)->item(0);
            $ph = $xpath->query('.//h2[@id="desc-title"]', $descSec)->item(0);
            $proseKicker = $pk ? trim((string) $pk->textContent) : '';
            $proseHeading = self::domInnerToMarked($ph);
            foreach ($xpath->query('.//div[contains(@class,"prose-slot")]/div[contains(@class,"open-slot")]', $descSec) ?: [] as $slot) {
                $st = $xpath->query('.//*[contains(@class,"open-slot-title")]', $slot)->item(0);
                $sp = $xpath->query('.//p', $slot)->item(0);
                $proseBlocks[] = [
                    'title' => $st ? trim((string) $st->textContent) : '',
                    'text' => $sp ? trim((string) $sp->textContent) : '',
                ];
            }
        }

        $specsSec = $xpath->query('//section[@aria-labelledby="specs-title"]')->item(0);
        $specsKicker = '';
        $specsHeading = '';
        $specs = [];
        if ($specsSec) {
            $sk = $xpath->query('.//*[contains(@class,"page-kicker")]', $specsSec)->item(0);
            $sh = $xpath->query('.//h2[@id="specs-title"]', $specsSec)->item(0);
            $specsKicker = $sk ? trim((string) $sk->textContent) : '';
            $specsHeading = self::domInnerToMarked($sh);
            foreach ($xpath->query('.//div[contains(@class,"specs-row")]', $specsSec) ?: [] as $row) {
                $dt = $xpath->query('./dt', $row)->item(0);
                $dd = $xpath->query('./dd', $row)->item(0);
                $specs[] = [
                    'label' => $dt ? trim((string) $dt->textContent) : '',
                    'value' => $dd ? trim((string) $dd->textContent) : '',
                ];
            }
        }

        $scopeSec = $xpath->query('//section[@aria-labelledby="scope-title"]')->item(0);
        $scopeKicker = '';
        $scopeHeading = '';
        $scopeItems = [];
        if ($scopeSec) {
            $sck = $xpath->query('.//*[contains(@class,"page-kicker")]', $scopeSec)->item(0);
            $sch = $xpath->query('.//h2[@id="scope-title"]', $scopeSec)->item(0);
            $scopeKicker = $sck ? trim((string) $sck->textContent) : '';
            $scopeHeading = self::domInnerToMarked($sch);
            foreach ($xpath->query('.//article[contains(@class,"scope-card")]', $scopeSec) ?: [] as $card) {
                $ct = $xpath->query('./h3', $card)->item(0);
                $cp = $xpath->query('.//p', $card)->item(0);
                $scopeItems[] = [
                    'title' => $ct ? trim((string) $ct->textContent) : '',
                    'text' => $cp ? trim((string) $cp->textContent) : '',
                ];
            }
        }

        $faqSec = $xpath->query('//section[@aria-labelledby="faq-title"]')->item(0);
        $faqKicker = '';
        $faqHeading = '';
        $faqs = [];
        if ($faqSec) {
            $fk = $xpath->query('.//*[contains(@class,"page-kicker")]', $faqSec)->item(0);
            $fh = $xpath->query('.//h2[@id="faq-title"]', $faqSec)->item(0);
            $faqKicker = $fk ? trim((string) $fk->textContent) : '';
            $faqHeading = self::domInnerToMarked($fh);
            foreach ($xpath->query('.//details[contains(@class,"faq-item")]', $faqSec) ?: [] as $det) {
                $q = $xpath->query('./summary', $det)->item(0);
                $a = $xpath->query('./div[contains(@class,"faq-body")]', $det)->item(0);
                $faqs[] = [
                    'question' => $q ? trim((string) $q->textContent) : '',
                    'answer' => $a ? trim((string) $a->textContent) : '',
                ];
            }
        }

        $customSections = [];
        foreach ($xpath->query('//section[starts-with(@aria-labelledby,"custom-sec-")]') ?: [] as $cSec) {
            if (!$cSec instanceof DOMElement) {
                continue;
            }
            $secId = $cSec->getAttribute('aria-labelledby');
            $ch = $xpath->query('.//h2[@id="' . $secId . '"]', $cSec)->item(0);
            $cHeading = self::domInnerToMarked($ch);
            $cSurface = str_contains($cSec->getAttribute('class'), 'detail-band--surface');
            $cItems = [];
            $cKind = 'specs';
            if ($xpath->query('.//dl[contains(@class,"specs-list")]', $cSec)->length > 0) {
                $cKind = 'specs';
                foreach ($xpath->query('.//div[contains(@class,"specs-row")]', $cSec) ?: [] as $row) {
                    $dt = $xpath->query('./dt', $row)->item(0);
                    $dd = $xpath->query('./dd', $row)->item(0);
                    $cItems[] = [
                        'label' => $dt ? trim((string) $dt->textContent) : '',
                        'value' => $dd ? trim((string) $dd->textContent) : '',
                    ];
                }
            } elseif ($xpath->query('.//div[contains(@class,"service-scope-grid")]', $cSec)->length > 0) {
                $cKind = 'cards';
                foreach ($xpath->query('.//article[contains(@class,"scope-card")]', $cSec) ?: [] as $card) {
                    $ct = $xpath->query('./h3', $card)->item(0);
                    $cp = $xpath->query('.//p', $card)->item(0);
                    $cItems[] = [
                        'title' => $ct ? trim((string) $ct->textContent) : '',
                        'text' => $cp ? trim((string) $cp->textContent) : '',
                    ];
                }
            } else {
                $cKind = 'prose';
                foreach ($xpath->query('.//div[contains(@class,"prose-slot")]/div[contains(@class,"open-slot")]', $cSec) ?: [] as $slot) {
                    $st = $xpath->query('.//*[contains(@class,"open-slot-title")]', $slot)->item(0);
                    $sp = $xpath->query('.//p', $slot)->item(0);
                    $cItems[] = [
                        'title' => $st ? trim((string) $st->textContent) : '',
                        'text' => $sp ? trim((string) $sp->textContent) : '',
                    ];
                }
            }
            if ($cHeading !== '' || $cItems !== []) {
                $customSections[] = [
                    'kind' => $cKind,
                    'surface' => $cSurface,
                    'heading' => $cHeading,
                    'items' => $cItems,
                ];
            }
        }

        $finalSec = $xpath->query('//section[contains(@class,"final-cta-band")]')->item(0);
        $finalTitle = '';
        $finalText = '';
        $finalBtn = '';
        if ($finalSec) {
            $ft = $xpath->query('.//h2', $finalSec)->item(0);
            $fp = $xpath->query('.//p', $finalSec)->item(0);
            $fb = $xpath->query('.//a', $finalSec)->item(0);
            $finalTitle = $ft ? trim((string) $ft->textContent) : '';
            $finalText = $fp ? trim((string) $fp->textContent) : '';
            $finalBtn = $fb ? trim((string) $fb->textContent) : '';
        }

        $relatedSec = $xpath->query('//section[contains(@class,"related-band")]')->item(0);
        $relatedTitle = 'سایر محصولات نوین درب تهران';
        $relatedMode = 'all_others';
        $relatedSlugs = [];
        $relatedNotes = [];
        if ($relatedSec) {
            $rt = $xpath->query('.//h2[@id="related-title"]', $relatedSec)->item(0);
            $relatedTitle = $rt ? trim((string) $rt->textContent) : $relatedTitle;
            $rGrid = $xpath->query('.//div[contains(@class,"related-grid")]', $relatedSec)->item(0);
            if ($rGrid instanceof DOMElement && $rGrid->hasAttribute('data-related-list')) {
                $relatedMode = 'manual';
                $relatedSlugs = array_values(array_filter(array_map('trim', explode(',', $rGrid->getAttribute('data-related-list')))));
            }
            foreach ($xpath->query('.//a[contains(@class,"related-card")]', $relatedSec) ?: [] as $rc) {
                if (!$rc instanceof DOMElement) {
                    continue;
                }
                if (preg_match('/([a-z0-9-]+)(?:\.html)?$/', $rc->getAttribute('href'), $rm)) {
                    $rs = $rm[1];
                    if ($relatedMode !== 'manual') {
                        $relatedSlugs[] = $rs;
                    }
                    $rn = $xpath->query('.//*[contains(@class,"related-card-note")]', $rc)->item(0);
                    if ($rn) {
                        $relatedNotes[$rs] = trim((string) $rn->textContent);
                    }
                }
            }
        }

        // Noscript footer
        $noscriptText = '';
        $guideLabel = 'مقالات';
        $guideHref = '../articles';
        $nsP = $xpath->query('//noscript/footer/p')->item(0);
        if ($nsP) {
            $noscriptText = trim((string) $nsP->textContent);
        }
        $nsLinks = $xpath->query('//noscript/footer/nav/a');
        if ($nsLinks && $nsLinks->length >= 3) {
            $third = $nsLinks->item(2);
            if ($third instanceof DOMElement) {
                $guideLabel = trim((string) $third->textContent);
                $guideHref = $third->getAttribute('href');
            }
        }

        $ogImgUrl = $meta('property', 'og:image');
        $ogImgFile = $ogImgUrl !== '' ? basename((string) parse_url($ogImgUrl, PHP_URL_PATH)) : '';

        return [
            'meta_title' => $metaTitle,
            'meta_description' => $meta('name', 'description'),
            'og_title' => $meta('property', 'og:title'),
            'og_description' => $meta('property', 'og:description'),
            'twitter_title' => $meta('name', 'twitter:title'),
            'twitter_description' => $meta('name', 'twitter:description'),
            'og_image' => $ogImgFile,
            'og_image_width' => (int) ($meta('property', 'og:image:width') ?: 1200),
            'og_image_height' => (int) ($meta('property', 'og:image:height') ?: 896),
            'og_image_alt' => $meta('property', 'og:image:alt'),
            'service_type' => $serviceType,
            'service_description' => $serviceDesc,
            'breadcrumb_title' => $bcTitle,
            'kicker_fa' => $kicker ? trim((string) $kicker->textContent) : '',
            'hero_title_marked' => self::domInnerToMarked($h1),
            'lead_fa' => $lead ? trim((string) $lead->textContent) : '',
            'short_intro_title_fa' => $shortIntroTitle,
            'short_intro_fa' => $shortIntroText,
            'hero_primary_cta_label' => $ctaPrimary ? trim((string) $ctaPrimary->textContent) : 'درخواست مشاوره و قیمت',
            'hero_secondary_cta_label' => $ctaSecondary ? trim((string) $ctaSecondary->textContent) : 'بازگشت به لیست محصولات',
            'hero_secondary_cta_href' => $ctaSecondary instanceof DOMElement ? $ctaSecondary->getAttribute('href') : '../products',
            'layout_variant' => $layoutVariant,
            'svg_viewbox' => $svgViewbox,
            'svg_inner' => $svgInner,
            'render_label_fa' => $renderHost instanceof DOMElement ? $renderHost->getAttribute('aria-label') : '',
            'toggle_label_fa' => $toggleBtn instanceof DOMElement ? $toggleBtn->getAttribute('aria-label') : '',
            'scrubber_label_fa' => $scrubberInput instanceof DOMElement ? $scrubberInput->getAttribute('aria-label') : '',
            'audience_kicker_fa' => $audienceKicker,
            'audience_heading_fa' => $audienceHeading,
            'suitable_spaces' => $suitableSpaces,
            'prose_kicker_fa' => $proseKicker,
            'prose_heading_fa' => $proseHeading,
            'prose_blocks' => $proseBlocks,
            'specs_kicker_fa' => $specsKicker,
            'specs_heading_fa' => $specsHeading,
            'specs' => $specs,
            'scope_kicker_fa' => $scopeKicker,
            'scope_heading_fa' => $scopeHeading,
            'scope_items' => $scopeItems,
            'faq_kicker_fa' => $faqKicker,
            'faq_heading_fa' => $faqHeading,
            'faqs' => $faqs,
            'custom_sections' => $customSections,
            'final_cta_title' => $finalTitle,
            'final_cta_text' => $finalText,
            'final_cta_button' => $finalBtn,
            'related_title' => $relatedTitle,
            'related_mode' => $relatedMode,
            'related_slugs' => $relatedSlugs,
            'related_notes' => $relatedNotes,
            'noscript_footer_text_fa' => $noscriptText,
            'noscript_footer_guide_label' => $guideLabel,
            'noscript_footer_guide_href' => $guideHref,
        ];
    }

    private function createXPath(string $html): ?DOMXPath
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
}
