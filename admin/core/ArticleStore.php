<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use NdtAdmin\Core\Contracts\ContentStoreInterface;
use RuntimeException;

/**
 * Single Source of Truth (SSOT) store for Articles, Categories, and Revisions backed by SQLite.
 * Automatically seeds categories and imports existing live-site articles & cards on first access.
 */
final class ArticleStore implements ContentStoreInterface
{
    public const STATUS_PUBLISHED   = 'published';
    public const STATUS_DRAFT       = 'draft';
    public const STATUS_ARCHIVED    = 'archived';
    public const STATUS_LEGACY_CARD = 'legacy_card';

    public const MAX_REVISIONS_PER_ARTICLE = 20;

    /** @var array<int, string> */
    public const BLOCK_TYPES = [
        'paragraph',
        'lead_intro',
        'h2',
        'h3',
        'h4',
        'bullet_list',
        'ordered_list',
        'list',
        'checklist',
        'quote',
        'callout',
        'image',
        'gallery',
        'video',
        'table',
        'faq',
        'steps',
        'pros_cons',
        'stats',
        'cta',
        'product_card',
        'related_articles',
        'divider',
        'spacer',
        'columns',
        'download',
        'toc',
        'raw_locked',
    ];

    /** @var array<int, string> */
    private const RESERVED_SLUGS = [
        'all',
        'new',
        'edit',
        'delete',
        'admin',
        'index',
        'general',
        'category',
        'page',
    ];

    public function __construct(
        private readonly Config $config,
        private readonly Database $db,
        private readonly AuditLog $audit,
        private readonly Logger $logger
    ) {
    }

    /**
     * Ensure article categories and initial articles are seeded from live site files if DB is empty.
     *
     * @return array{seeded: bool, count: int, warnings: array<int, string>}
     */
    public function ensureSeeded(): array
    {
        $pdo = $this->db->pdo();
        $count = (int) $pdo->query('SELECT COUNT(*) FROM articles')->fetchColumn();
        if ($count > 0) {
            return ['seeded' => false, 'count' => $count, 'warnings' => []];
        }

        $report = $this->importFromSiteFiles();
        return ['seeded' => true, 'count' => $report['imported'], 'warnings' => $report['warnings']];
    }

    /**
     * Fetch all articles (or article categories if $entityType === 'category').
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(string $entityType = 'article', ?string $lang = null): array
    {
        unset($lang);
        if ($entityType === 'category') {
            return $this->categories();
        }
        $this->ensureSeeded();
        $stmt = $this->db->pdo()->query(
            'SELECT * FROM articles
             ORDER BY CASE status WHEN \'published\' THEN 1 WHEN \'draft\' THEN 2 WHEN \'legacy_card\' THEN 3 ELSE 4 END,
                      featured DESC,
                      COALESCE(published_at, updated_at) DESC,
                      id DESC'
        );
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row = $this->hydrateArticleRow($row);
        }
        unset($row);
        return $rows;
    }

    /**
     * Fetch published articles ordered with featured first, then published_at DESC.
     *
     * @return array<int, array<string, mixed>>
     */
    public function published(bool $usePublishedSnapshot = true): array
    {
        $this->ensureSeeded();
        $stmt = $this->db->pdo()->query(
            "SELECT * FROM articles
             WHERE status = 'published'
             ORDER BY featured DESC, COALESCE(published_at, created_at) DESC, id DESC"
        );
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row = $this->hydrateArticleRow($row, $usePublishedSnapshot);
        }
        unset($row);
        return $rows;
    }

    /**
     * Fetch all items shown on public articles.html (published + legacy_card).
     *
     * @return array<int, array<string, mixed>>
     */
    public function catalogItems(bool $usePublishedSnapshot = true): array
    {
        $this->ensureSeeded();
        $stmt = $this->db->pdo()->query(
            "SELECT * FROM articles
             WHERE status IN ('published', 'legacy_card')
             ORDER BY featured DESC, COALESCE(published_at, created_at) ASC, id ASC"
        );
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row = $this->hydrateArticleRow($row, $usePublishedSnapshot);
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
            $stmt = $this->db->pdo()->prepare("SELECT * FROM categories WHERE key = :k AND type = 'article' LIMIT 1");
            $stmt->execute([':k' => $key]);
            $row = $stmt->fetch();
            return $row ?: null;
        }
        $this->ensureSeeded();
        $stmt = $this->db->pdo()->prepare('SELECT * FROM articles WHERE slug = :slug LIMIT 1');
        $stmt->execute([':slug' => $key]);
        $row = $stmt->fetch();
        return $row ? $this->hydrateArticleRow($row) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $this->ensureSeeded();
        $stmt = $this->db->pdo()->prepare('SELECT * FROM articles WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ? $this->hydrateArticleRow($row) : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function categories(): array
    {
        $pdo = $this->db->pdo();
        $rows = $pdo->query(
            "SELECT c.*, (SELECT COUNT(*) FROM articles a WHERE a.category = c.key) AS article_count
             FROM categories c
             WHERE c.type = 'article'
             ORDER BY c.sort_order ASC, c.id ASC"
        )->fetchAll();
        return $rows;
    }

    /**
     * Save or update an article category.
     *
     * @param array<string, mixed> $payload
     * @return array{ok: bool, key?: string, title_fa?: string, error?: string}
     */
    public function saveCategory(string $key, array $payload, int $actorUserId, string $actorUsername): array
    {
        $titleFa = trim(strip_tags((string) ($payload['title_fa'] ?? '')));
        $rawKey = trim($key) !== '' ? $key : self::transliterateSlug($titleFa);
        $cleanKey = str_replace('-', '_', $this->normalizeSlug($rawKey));
        $titleEn = trim(strip_tags((string) ($payload['title_en'] ?? '')));
        $metaFa = trim(strip_tags((string) ($payload['meta_label_fa'] ?? $titleFa)));
        $sortOrder = (int) ($payload['sort_order'] ?? 0);

        if ($titleFa === '' || mb_strlen($titleFa, 'UTF-8') < 2) {
            return ['ok' => false, 'error' => 'عنوان فارسی دسته‌بندی الزامی است.'];
        }
        if ($cleanKey === '' || !preg_match('/^[a-z][a-z0-9_-]{1,40}$/', $cleanKey)) {
            $cleanKey = 'cat_' . substr(hash('crc32b', $titleFa . microtime(true)), 0, 6);
        }

        // Prevent collision with product category key of different type
        $existStmt = $this->db->pdo()->prepare('SELECT type FROM categories WHERE key = :k LIMIT 1');
        $existStmt->execute([':k' => $cleanKey]);
        $existType = $existStmt->fetchColumn();
        if ($existType !== false && $existType !== 'article') {
            return ['ok' => false, 'error' => 'این کلید قبلاً برای دسته‌بندی محصولات استفاده شده است.'];
        }

        if ($sortOrder <= 0) {
            $maxSort = (int) $this->db->pdo()->query("SELECT COALESCE(MAX(sort_order), 0) FROM categories WHERE type = 'article'")->fetchColumn();
            $sortOrder = $maxSort + 1;
        }

        $stmt = $this->db->pdo()->prepare(
            "INSERT INTO categories (key, title_fa, title_en, meta_label_fa, sort_order, type)
             VALUES (:key, :title_fa, :title_en, :meta_label_fa, :sort_order, 'article')
             ON CONFLICT(key) DO UPDATE SET
               title_fa = excluded.title_fa,
               title_en = excluded.title_en,
               meta_label_fa = excluded.meta_label_fa,
               sort_order = excluded.sort_order"
        );
        $stmt->execute([
            ':key' => $cleanKey,
            ':title_fa' => $titleFa,
            ':title_en' => $titleEn,
            ':meta_label_fa' => $metaFa !== '' ? $metaFa : $titleFa,
            ':sort_order' => $sortOrder,
        ]);

        $this->audit->record($actorUserId ?: null, $actorUsername, 'article_category_saved', 'article_category', $cleanKey, [
            'title_fa' => $titleFa,
        ]);

        return ['ok' => true, 'key' => $cleanKey, 'title_fa' => $titleFa];
    }

    /**
     * Reorder article categories atomically.
     *
     * @param array<int, string> $orderedKeys
     */
    public function reorderCategories(array $orderedKeys, int $actorUserId, string $actorUsername): void
    {
        $pdo = $this->db->pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("UPDATE categories SET sort_order = :ord WHERE key = :k AND type = 'article'");
            $pos = 1;
            foreach ($orderedKeys as $rawKey) {
                $k = trim((string) $rawKey);
                if ($k !== '') {
                    $stmt->execute([':ord' => $pos++, ':k' => $k]);
                }
            }
            $pdo->commit();
            $this->audit->record($actorUserId ?: null, $actorUsername, 'article_categories_reordered', 'article_category', 'order', [
                'order' => array_values($orderedKeys),
            ]);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Delete an article category only if zero articles reference it.
     *
     * @return array{ok: bool, error?: string}
     */
    public function deleteCategory(string $key, int $actorUserId, string $actorUsername): array
    {
        $cleanKey = trim($key);
        $pdo = $this->db->pdo();
        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM articles WHERE category = :k');
        $cntStmt->execute([':k' => $cleanKey]);
        $cnt = (int) $cntStmt->fetchColumn();
        if ($cnt > 0) {
            return ['ok' => false, 'error' => 'این دسته‌بندی دارای ' . JalaliDate::toPersianDigits($cnt) . ' مقاله است و قابل حذف نیست.'];
        }

        $del = $pdo->prepare("DELETE FROM categories WHERE key = :k AND type = 'article'");
        $del->execute([':k' => $cleanKey]);
        $this->audit->record($actorUserId ?: null, $actorUsername, 'article_category_deleted', 'article_category', $cleanKey, []);
        return ['ok' => true];
    }

    public function save(string $entityType, string $key, array $payload, int $actorUserId): bool
    {
        if ($entityType === 'category') {
            $res = $this->saveCategory($key, $payload, $actorUserId, 'system');
            return $res['ok'];
        }
        $res = $this->saveArticle($payload, $actorUserId, 'system', isset($payload['id']) ? (int) $payload['id'] : null, false);
        return $res['ok'];
    }

    /**
     * Validate & persist an article draft or published entry inside a transaction.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, id?: int, slug?: string, version?: int, errors?: array<int, string>, warnings?: array<int, string>}
     */
    public function saveArticle(
        array $input,
        int $actorUserId,
        string $actorUsername,
        ?int $articleId = null,
        bool $enforceVersionLock = true,
        bool $isAutosave = false,
        string $revisionNote = ''
    ): array {
        $this->ensureSeeded();
        $existing = $articleId !== null ? $this->findById($articleId) : null;

        if ($articleId !== null && $existing === null) {
            return ['ok' => false, 'errors' => ['مقالهٔ موردنظر یافت نشد.']];
        }

        if ($existing !== null && $enforceVersionLock && isset($input['version'])) {
            $submittedVersion = (int) $input['version'];
            if ($submittedVersion > 0 && $submittedVersion !== (int) $existing['version']) {
                return [
                    'ok' => false,
                    'errors' => ['این مقاله در تب یا نشست دیگری تغییر کرده است (تداخل نسخه). لطفاً صفحه را تازه کرده و دوباره ذخیره کنید.'],
                ];
            }
        }

        $rawSlug = trim((string) ($input['slug'] ?? ($existing['slug'] ?? '')));
        $slug = $this->normalizeSlug($rawSlug);
        $status = (string) ($input['status'] ?? ($existing['status'] ?? self::STATUS_DRAFT));
        if (!in_array($status, [self::STATUS_DRAFT, self::STATUS_PUBLISHED, self::STATUS_ARCHIVED, self::STATUS_LEGACY_CARD], true)) {
            $status = self::STATUS_DRAFT;
        }
        // Editing a legacy_card promotes it to at least draft unless explicitly kept
        if ($existing !== null && $existing['status'] === self::STATUS_LEGACY_CARD && $status === self::STATUS_LEGACY_CARD && !$isAutosave) {
            $status = self::STATUS_DRAFT;
        }

        $errors = $this->validateArticleInput($slug, $status, $input, $existing, $isAutosave);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $payload = $this->buildStructuredPayload($slug, $input, $existing);
        $metrics = self::computeMetrics($payload);
        $payload['word_count'] = $metrics['word_count'];
        $payload['reading_minutes'] = $metrics['reading_minutes'];
        if (trim((string) ($payload['excerpt'] ?? '')) === '') {
            $payload['excerpt'] = $metrics['excerpt'];
        }

        $warnings = [];
        $placeholders = self::detectPlaceholders(array_merge($payload, ['slug' => $slug]));
        if ($status === self::STATUS_PUBLISHED) {
            $pubErrors = $this->validateForPublish($payload, $placeholders);
            if ($pubErrors !== []) {
                return ['ok' => false, 'errors' => $pubErrors];
            }
        } elseif ($placeholders !== []) {
            $warnings[] = 'این پیش‌نویس هنوز دارای عبارت نمونه/جایگزین است و تا زمان تکمیل امکان انتشار ندارد.';
        }

        $title = (string) $payload['title'];
        $lead = (string) $payload['lead'];
        $category = (string) $payload['category'];
        $author = (string) $payload['author'];
        $relatedProduct = (string) $payload['related_product_key'];
        $featured = !empty($payload['featured']) ? 1 : 0;
        $publishedAt = (string) $payload['published_at'];
        $coverMediaId = $this->resolveMediaIdByFilename((string) ($payload['cover_image'] ?? ''));

        // Clear is_sample if placeholders are gone and body blocks contain real content
        $isSample = $existing !== null ? (int) ($existing['is_sample'] ?? 0) : 0;
        if ($placeholders === [] && !$isAutosave && $existing !== null && !empty($input['clear_sample'])) {
            $isSample = 0;
        }

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return ['ok' => false, 'errors' => ['خطا در رمزگذاری JSON ساختار مقاله.']];
        }

        $now = gmdate('Y-m-d\TH:i:s\Z');
        $pdo = $this->db->pdo();

        $pdo->beginTransaction();
        try {
            if ($existing === null) {
                $stmt = $pdo->prepare(
                    'INSERT INTO articles
                        (slug, status, title, lead, category, cover_media_id, author, published_at, created_at, updated_at, related_product_key, featured, is_sample, version, data_json, published_data_json, published_hash)
                     VALUES
                        (:slug, :status, :title, :lead, :category, :cover_media_id, :author, :published_at, :created_at, :updated_at, :related_product_key, :featured, :is_sample, 1, :data_json, NULL, :published_hash)'
                );
                $stmt->execute([
                    ':slug' => $slug,
                    ':status' => $status,
                    ':title' => $title,
                    ':lead' => $lead,
                    ':category' => $category,
                    ':cover_media_id' => $coverMediaId,
                    ':author' => $author,
                    ':published_at' => $publishedAt !== '' ? $publishedAt : gmdate('Y-m-d'),
                    ':created_at' => $now,
                    ':updated_at' => $now,
                    ':related_product_key' => $relatedProduct,
                    ':featured' => $featured,
                    ':is_sample' => $isSample,
                    ':data_json' => $json,
                    ':published_hash' => '',
                ]);
                $newId = (int) $pdo->lastInsertId();

                $this->insertRevision($newId, 1, $title, $slug, $status, $json, $actorUserId, $actorUsername, $revisionNote !== '' ? $revisionNote : 'ایجاد مقاله');
                $pdo->commit();

                $this->audit->record($actorUserId ?: null, $actorUsername, 'article_created', 'article', $slug, ['id' => $newId]);
                return ['ok' => true, 'id' => $newId, 'slug' => $slug, 'version' => 1, 'warnings' => $warnings];
            }

            $oldSlug = (string) $existing['slug'];
            $newVersion = (int) $existing['version'] + 1;

            // If slug changed on a previously published article, record automatic 301 redirect
            if ($oldSlug !== $slug && ($existing['status'] === self::STATUS_PUBLISHED || (string) $existing['published_hash'] !== '')) {
                $redir = $pdo->prepare(
                    'INSERT INTO redirects (source_path, target_path, status_code, reason, created_at)
                     VALUES (:src, :tgt, 301, :reason, :ts)
                     ON CONFLICT(source_path) DO UPDATE SET
                       target_path = excluded.target_path,
                       reason = excluded.reason,
                       created_at = excluded.created_at'
                );
                $cleanTarget = '/articles/' . $slug;
                foreach (['/articles/' . $oldSlug, '/articles/' . $oldSlug . '.html'] as $srcPath) {
                    $redir->execute([
                        ':src' => $srcPath,
                        ':tgt' => $cleanTarget,
                        ':reason' => 'تغییر اسلاگ مقاله «' . $title . '»',
                        ':ts' => $now,
                    ]);
                }
                $warnings[] = 'به دلیل تغییر اسلاگ مقالهٔ منتشرشده، ریدایرکت ۳۰۱ از /articles/' . $oldSlug . ' به /articles/' . $slug . ' ثبت شد.';
            }

            $stmt = $pdo->prepare(
                'UPDATE articles
                 SET slug = :slug,
                     status = :status,
                     title = :title,
                     lead = :lead,
                     category = :category,
                     cover_media_id = :cover_media_id,
                     author = :author,
                     published_at = :published_at,
                     updated_at = :updated_at,
                     related_product_key = :related_product_key,
                     featured = :featured,
                     is_sample = :is_sample,
                     version = :version,
                     data_json = :data_json
                 WHERE id = :id'
            );
            $stmt->execute([
                ':slug' => $slug,
                ':status' => $status,
                ':title' => $title,
                ':lead' => $lead,
                ':category' => $category,
                ':cover_media_id' => $coverMediaId,
                ':author' => $author,
                ':published_at' => $publishedAt !== '' ? $publishedAt : ($existing['published_at'] ?: gmdate('Y-m-d')),
                ':updated_at' => $now,
                ':related_product_key' => $relatedProduct,
                ':featured' => $featured,
                ':is_sample' => $isSample,
                ':version' => $newVersion,
                ':data_json' => $json,
                ':id' => (int) $existing['id'],
            ]);

            if (!$isAutosave) {
                $note = $revisionNote !== '' ? $revisionNote : 'ذخیرهٔ دستی در ویرایشگر';
                $this->insertRevision((int) $existing['id'], $newVersion, $title, $slug, $status, $json, $actorUserId, $actorUsername, $note);
            }

            $pdo->commit();

            if (!$isAutosave) {
                $this->audit->record($actorUserId ?: null, $actorUsername, 'article_updated', 'article', $slug, [
                    'id' => (int) $existing['id'],
                    'version' => $newVersion,
                    'status' => $status,
                ]);
            }

            return ['ok' => true, 'id' => (int) $existing['id'], 'slug' => $slug, 'version' => $newVersion, 'warnings' => $warnings];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Promote draft data_json into published_data_json after disk publish succeeds.
     */
    public function markPublishedInDb(int $id): void
    {
        $row = $this->findById($id);
        if (!$row) {
            return;
        }
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $rawJson = (string) $row['data_json'];
        $pubDate = trim((string) ($row['published_at'] ?? ''));
        if ($pubDate === '') {
            $pubDate = gmdate('Y-m-d');
        }
        $stmt = $this->db->pdo()->prepare(
            "UPDATE articles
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
            ':pub_at' => $pubDate,
            ':updated_at' => $now,
            ':id' => $id,
        ]);
    }

    /**
     * Change status (draft / published / archived).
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
        if ($status === self::STATUS_PUBLISHED) {
            $d = $row['draft_data'];
            $errs = $this->validateForPublish($d, self::detectPlaceholders(array_merge($d, ['slug' => $row['slug']])));
            if ($errs !== []) {
                return false;
            }
        }
        $stmt = $this->db->pdo()->prepare(
            'UPDATE articles SET status = :status, version = version + 1, updated_at = :updated_at WHERE id = :id'
        );
        $stmt->execute([
            ':status' => $status,
            ':updated_at' => gmdate('Y-m-d\TH:i:s\Z'),
            ':id' => $id,
        ]);
        $this->audit->record($actorUserId ?: null, $actorUsername, 'article_status_changed', 'article', (string) $row['slug'], ['status' => $status]);
        return true;
    }

    /**
     * Convert legacy_card articles into structured editable drafts with starter blocks.
     *
     * @param array<int, int> $ids
     * @return array{converted: int, skipped: int}
     */
    public function convertLegacyToDraft(array $ids, int $actorUserId, string $actorUsername): array
    {
        $converted = 0;
        $skipped = 0;
        foreach ($ids as $rawId) {
            $id = (int) $rawId;
            $row = $this->findById($id);
            if (!$row || $row['status'] !== self::STATUS_LEGACY_CARD) {
                $skipped++;
                continue;
            }
            $data = $row['draft_data'];
            $title = (string) ($data['title'] ?? $row['title']);
            $lead = (string) ($data['lead'] ?? ($data['excerpt'] ?? ''));
            $prodKey = (string) ($data['related_product_key'] ?? '');
            $ctaHref = $prodKey !== '' ? '/contact?service=' . $prodKey : '/contact';
            $prodHref = $prodKey !== '' ? '/products/' . $prodKey : '/products';

            if (empty($data['blocks'])) {
                $data['blocks'] = [
                    ['id' => 'b-1', 'type' => 'paragraph', 'lead_intro' => true, 'text' => $lead !== '' ? $lead : '[متن جایگزین: مقدمهٔ فنی مقاله را اینجا بنویسید]'],
                    ['id' => 'b-2', 'type' => 'h2', 'text' => 'معیارهای کلیدی و بررسی فنی'],
                    ['id' => 'b-3', 'type' => 'paragraph', 'lead_intro' => false, 'text' => '[متن جایگزین: شرح نکات فنی، ابعاد و شرایط نصب را اینجا بنویسید]'],
                    ['id' => 'b-4', 'type' => 'h2', 'text' => 'الزامات ایمنی و نگهداری دوره‌ای'],
                    ['id' => 'b-5', 'type' => 'list', 'style' => 'bullet', 'items' => ['[متن جایگزین: نکتهٔ اول بررسی ایمنی]', '[متن جایگزین: نکتهٔ دوم سرویس دوره‌ای]']],
                    ['id' => 'b-6', 'type' => 'h2', 'text' => 'چک‌لیست پیش از سفارش یا سرویس'],
                    ['id' => 'b-7', 'type' => 'list', 'style' => 'ordered', 'items' => ['[متن جایگزین: گام اول]', '[متن جایگزین: گام دوم]']],
                    [
                        'id' => 'b-8',
                        'type' => 'cta',
                        'title' => 'مشاوره و بازدید فنی در تهران',
                        'text' => 'برای بررسی شرایط دقیق ورودی ساختمان می‌توانید مشخصات پروژه را ثبت کنید.',
                        'buttons' => [
                            ['label' => 'درخواست مشاوره', 'href' => $ctaHref, 'variant' => 'primary'],
                            ['label' => 'مشاهدهٔ مشخصات محصول', 'href' => $prodHref, 'variant' => 'secondary'],
                        ],
                    ],
                ];
            }

            $res = $this->saveArticle([
                'slug' => $row['slug'],
                'status' => self::STATUS_DRAFT,
                'version' => (int) $row['version'],
                'data' => $data,
            ], $actorUserId, $actorUsername, $id, false, false, 'تبدیل از کارت قدیمی به پیش‌نویس ساختاریافته');

            if ($res['ok']) {
                $converted++;
            } else {
                $skipped++;
            }
        }
        return ['converted' => $converted, 'skipped' => $skipped];
    }

    /**
     * Execute bulk action over selected article IDs.
     *
     * @param array<int, int> $ids
     * @return array{ok: bool, affected: int, skipped: int, message: string}
     */
    public function bulkAction(string $op, array $ids, string $categoryKey, int $actorUserId, string $actorUsername): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $v): bool => $v > 0)));
        if ($cleanIds === []) {
            return ['ok' => false, 'affected' => 0, 'skipped' => 0, 'message' => 'هیچ مقاله‌ای انتخاب نشده است.'];
        }

        if ($op === 'convert-legacy') {
            $res = $this->convertLegacyToDraft($cleanIds, $actorUserId, $actorUsername);
            return [
                'ok' => $res['converted'] > 0,
                'affected' => $res['converted'],
                'skipped' => $res['skipped'],
                'message' => JalaliDate::toPersianDigits($res['converted']) . ' مقاله به پیش‌نویس ساختاریافته تبدیل شد.',
            ];
        }

        if ($op === 'set-category') {
            $cat = $this->find('category', $categoryKey);
            if (!$cat) {
                return ['ok' => false, 'affected' => 0, 'skipped' => count($cleanIds), 'message' => 'دسته‌بندی انتخاب‌شده معتبر نیست.'];
            }
            $affected = 0;
            foreach ($cleanIds as $id) {
                $row = $this->findById($id);
                if (!$row) {
                    continue;
                }
                $d = $row['draft_data'];
                $d['category'] = $categoryKey;
                $res = $this->saveArticle([
                    'slug' => $row['slug'],
                    'status' => $row['status'],
                    'version' => (int) $row['version'],
                    'data' => $d,
                ], $actorUserId, $actorUsername, $id, false, false, 'تغییر گروهی دسته‌بندی');
                if ($res['ok']) {
                    $affected++;
                }
            }
            return [
                'ok' => $affected > 0,
                'affected' => $affected,
                'skipped' => count($cleanIds) - $affected,
                'message' => 'دسته‌بندی ' . JalaliDate::toPersianDigits($affected) . ' مقاله تغییر یافت.',
            ];
        }

        if (in_array($op, ['publish', 'draft', 'archive'], true)) {
            $targetStatus = match ($op) {
                'publish' => self::STATUS_PUBLISHED,
                'archive' => self::STATUS_ARCHIVED,
                default => self::STATUS_DRAFT,
            };
            $affected = 0;
            $skipped = 0;
            foreach ($cleanIds as $id) {
                if ($this->setStatus($id, $targetStatus, $actorUserId, $actorUsername)) {
                    $affected++;
                } else {
                    $skipped++;
                }
            }
            $msg = JalaliDate::toPersianDigits($affected) . ' مقاله به‌روزرسانی شد.';
            if ($skipped > 0) {
                $msg .= ' (' . JalaliDate::toPersianDigits($skipped) . ' مورد به دلیل نقص شرایط انتشار رد شد.)';
            }
            return ['ok' => $affected > 0, 'affected' => $affected, 'skipped' => $skipped, 'message' => $msg];
        }

        return ['ok' => false, 'affected' => 0, 'skipped' => count($cleanIds), 'message' => 'عملیات گروهی نامعتبر است.'];
    }

    /**
     * Duplicate an article into a new draft with unique slug.
     *
     * @return array{ok: bool, id?: int, error?: string}
     */
    public function duplicate(int $id, int $actorUserId, string $actorUsername): array
    {
        $source = $this->findById($id);
        if (!$source) {
            return ['ok' => false, 'error' => 'مقالهٔ مبدا یافت نشد.'];
        }
        $baseSlug = $source['slug'] . '-copy';
        $slug = $baseSlug;
        for ($i = 2; $i <= 50; $i++) {
            if ($this->find('article', $slug) === null) {
                break;
            }
            $slug = $baseSlug . '-' . $i;
        }

        $data = $source['draft_data'];
        $data['title'] = 'کپی — ' . ($data['title'] ?? $source['title']);
        $data['featured'] = false;

        $res = $this->saveArticle([
            'slug' => $slug,
            'status' => self::STATUS_DRAFT,
            'data' => $data,
        ], $actorUserId, $actorUsername, null, false, false, 'کپی از مقالهٔ «' . $source['title'] . '»');

        if (!$res['ok']) {
            return ['ok' => false, 'error' => implode(' ', $res['errors'] ?? ['خطا در تکثیر مقاله.'])];
        }
        return ['ok' => true, 'id' => (int) $res['id']];
    }

    public function delete(string $entityType, string $key, int $actorUserId): bool
    {
        if ($entityType === 'category') {
            $res = $this->deleteCategory($key, $actorUserId, 'system');
            return $res['ok'];
        }
        $row = $this->find('article', $key);
        if (!$row) {
            return false;
        }
        return $this->permanentlyDelete((int) $row['id'], '/articles', $actorUserId, 'system');
    }

    /**
     * Permanently delete article row and optionally record a 301 redirect.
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
                foreach (['/articles/' . $slug, '/articles/' . $slug . '.html'] as $sourcePath) {
                    $redir->execute([
                        ':src' => $sourcePath,
                        ':tgt' => $redirectTarget,
                        ':reason' => 'حذف مقاله «' . $row['title'] . '»',
                        ':ts' => $nowTs,
                    ]);
                }
            }

            $del = $pdo->prepare('DELETE FROM articles WHERE id = :id');
            $del->execute([':id' => $id]);
            $pdo->commit();

            $this->audit->record($actorUserId ?: null, $actorUsername, 'article_deleted', 'article', $slug, [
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
     * List up to latest 20 revisions for an article.
     *
     * @return array<int, array<string, mixed>>
     */
    public function revisions(int $articleId): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT * FROM article_revisions WHERE article_id = :aid ORDER BY id DESC LIMIT ' . self::MAX_REVISIONS_PER_ARTICLE
        );
        $stmt->execute([':aid' => $articleId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $decoded = json_decode((string) ($r['data_json'] ?? '{}'), true);
            $r['data'] = is_array($decoded) ? $decoded : [];
        }
        unset($r);
        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function revisionById(int $articleId, int $revisionId): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT * FROM article_revisions WHERE id = :rid AND article_id = :aid LIMIT 1'
        );
        $stmt->execute([':rid' => $revisionId, ':aid' => $articleId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        $decoded = json_decode((string) ($row['data_json'] ?? '{}'), true);
        $row['data'] = is_array($decoded) ? $decoded : [];
        return $row;
    }

    /**
     * Restore a saved revision as the active draft version.
     *
     * @return array{ok: bool, version?: int, error?: string}
     */
    public function restoreRevision(int $articleId, int $revisionId, int $actorUserId, string $actorUsername): array
    {
        $article = $this->findById($articleId);
        $rev = $this->revisionById($articleId, $revisionId);
        if (!$article || !$rev) {
            return ['ok' => false, 'error' => 'نسخهٔ انتخاب‌شده یافت نشد.'];
        }
        $data = is_array($rev['data'] ?? null) ? $rev['data'] : [];
        $res = $this->saveArticle([
            'slug' => $article['slug'],
            'status' => $article['status'],
            'version' => (int) $article['version'],
            'data' => $data,
        ], $actorUserId, $actorUsername, $articleId, false, false, 'بازیابی از نسخهٔ #' . (int) $rev['version']);

        if (!$res['ok']) {
            return ['ok' => false, 'error' => implode(' ', $res['errors'] ?? ['بازیابی نسخه ناموفق بود.'])];
        }
        return ['ok' => true, 'version' => (int) ($res['version'] ?? $article['version'])];
    }

    /**
     * Find active articles referencing a product by related_product_key or internal product link.
     *
     * @return array<int, array{id: int, slug: string, title: string, status: string, reason: string}>
     */
    public function findReferencingArticles(string $productSlug): array
    {
        $cleanSlug = trim($productSlug);
        if ($cleanSlug === '') {
            return [];
        }
        $all = $this->all('article');
        $refs = [];
        $linkNeedleClean = '/products/' . $cleanSlug;
        foreach ($all as $art) {
            if (($art['status'] ?? '') === self::STATUS_ARCHIVED) {
                continue;
            }
            $reasons = [];
            if (($art['related_product_key'] ?? '') === $cleanSlug) {
                $reasons[] = 'محصول مرتبط مقاله';
            }
            $json = (string) ($art['data_json'] ?? '');
            if (str_contains($json, $linkNeedleClean) || str_contains($json, 'service=' . $cleanSlug)) {
                $reasons[] = 'لینک داخلی در متن/دکمه';
            }
            if ($reasons !== []) {
                $refs[] = [
                    'id' => (int) $art['id'],
                    'slug' => (string) $art['slug'],
                    'title' => (string) $art['title'],
                    'status' => (string) $art['status'],
                    'reason' => implode(' و ', $reasons),
                ];
            }
        }
        return $refs;
    }

    public function countPendingChanges(): int
    {
        $all = $this->all('article');
        $pending = 0;
        foreach ($all as $a) {
            if (!empty($a['has_unpublished_changes'])) {
                $pending++;
            }
        }
        return $pending;
    }

    // =========================================================================
    // Transliteration, Metrics, Placeholders & Safe Inline/Block Renderers
    // =========================================================================

    /**
     * Transliterate Persian title into clean lowercase Latin slug.
     */
    public static function transliterateSlug(string $persian): string
    {
        $map = [
            'آ' => 'a', 'ا' => 'a', 'أ' => 'a', 'إ' => 'e', 'ب' => 'b', 'پ' => 'p',
            'ت' => 't', 'ث' => 's', 'ج' => 'j', 'چ' => 'ch', 'ح' => 'h', 'خ' => 'kh',
            'د' => 'd', 'ذ' => 'z', 'ر' => 'r', 'ز' => 'z', 'ژ' => 'zh', 'س' => 's',
            'ش' => 'sh', 'ص' => 's', 'ض' => 'z', 'ط' => 't', 'ظ' => 'z', 'ع' => 'a',
            'غ' => 'gh', 'ف' => 'f', 'ق' => 'gh', 'ک' => 'k', 'ك' => 'k', 'گ' => 'g',
            'ل' => 'l', 'م' => 'm', 'ن' => 'n', 'و' => 'v', 'ه' => 'h', 'ة' => 'h',
            'ی' => 'y', 'ي' => 'y', 'ئ' => 'y', 'ء' => '', 'ؤ' => 'o', 'ى' => 'a',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            "\xE2\x80\x8C" => '-', // ZWNJ
            '،' => '-', '؛' => '-', '؟' => '', 'ـ' => '',
        ];
        $lower = mb_strtolower(trim($persian), 'UTF-8');
        $out = strtr($lower, $map);
        $out = preg_replace('/[^a-z0-9-]+/', '-', $out) ?? '';
        $out = preg_replace('/-+/', '-', $out) ?? '';
        $out = trim($out, '-');
        return substr($out, 0, 80);
    }

    /**
     * Compute word count, reading minutes (200 wpm), H2 count, TOC items, and excerpt fallback.
     *
     * @param array<string, mixed> $data
     * @return array{word_count: int, reading_minutes: int, h2_count: int, toc: array<int, array{id: string, num: string, title: string}>, excerpt: string}
     */
    public static function computeMetrics(array $data): array
    {
        $parts = [(string) ($data['title'] ?? ''), (string) ($data['lead'] ?? '')];
        $toc = [];
        $secNum = 1;
        $firstPara = '';

        foreach ((array) ($data['blocks'] ?? []) as $block) {
            if (!is_array($block)) {
                continue;
            }
            if (!empty($block['props']['hidden']) || !empty($block['hidden'])) {
                continue;
            }
            $type = (string) ($block['type'] ?? 'paragraph');
            if ($type === 'h2') {
                $runs = is_array($block['runs'] ?? null) ? $block['runs'] : [];
                $rawH2 = $runs !== [] ? BlockRegistry::runsToPlainText($runs) : (string) ($block['text'] ?? '');
                $t = trim(str_replace('*', '', $rawH2));
                $t = preg_replace('/^[۰-۹0-9]+\s*[\.:\-–—]\s*/u', '', $t) ?? $t;
                if ($t !== '') {
                    $numStr = sprintf('%02d', $secNum);
                    $toc[] = [
                        'id' => 'sec-' . $numStr,
                        'num' => JalaliDate::toPersianDigits($numStr),
                        'title' => $t,
                    ];
                    $secNum++;
                    $parts[] = $t;
                }
            } else {
                $extracted = BlockRegistry::extractText($block);
                if ($extracted !== []) {
                    $blockPlain = implode(' ', $extracted);
                    $parts[] = $blockPlain;
                    if ($firstPara === '' && ($type === 'paragraph' || $type === 'lead_intro')) {
                        $cand = trim((string) ($extracted[0] ?? ''));
                        if ($cand !== '') {
                            $firstPara = $cand;
                        }
                    }
                }
            }
        }

        $joined = trim(preg_replace('/\s+/u', ' ', implode(' ', $parts)) ?? '');
        $wordCount = $joined === '' ? 0 : count(preg_split('/\s+/u', $joined, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $minutes = max(1, (int) ceil($wordCount / 200));

        // Respect explicit manual reading_minutes only if blocks are empty (legacy_card)
        if (empty($data['blocks']) && !empty($data['reading_minutes'])) {
            $minutes = max(1, (int) $data['reading_minutes']);
        }

        $excerptSource = trim((string) ($data['lead'] ?? '')) !== '' ? trim((string) $data['lead']) : $firstPara;
        $excerpt = mb_substr(self::stripMarkdown($excerptSource), 0, 180, 'UTF-8');

        return [
            'word_count' => $wordCount,
            'reading_minutes' => $minutes,
            'h2_count' => count($toc),
            'toc' => $toc,
            'excerpt' => $excerpt,
        ];
    }

    /**
     * Detect any remaining placeholder or TODO markers inside article fields/blocks.
     *
     * @param array<string, mixed> $articleData
     * @return array<int, string>
     */
    public static function detectPlaceholders(array $articleData): array
    {
        $patterns = [
            '/\[متن جایگزین/u',
            '/\[?PLACEHOLDER_/iu',
            '/\bTODO:/u',
            '/نمونه:/u',
        ];
        $strings = [];
        $collect = static function (mixed $v) use (&$strings, &$collect): void {
            if (is_string($v)) {
                if ($v !== '') {
                    $strings[] = $v;
                }
            } elseif (is_array($v)) {
                foreach ($v as $k => $val) {
                    if ($k === 'raw_locked' || $k === 'html') {
                        continue;
                    }
                    $collect($val);
                }
            }
        };
        $collect($articleData);

        $found = [];
        foreach ($strings as $s) {
            foreach ($patterns as $pat) {
                if (preg_match($pat, $s, $m)) {
                    $found[] = $m[0];
                }
            }
        }
        return array_values(array_unique($found));
    }

    /**
     * Render whitelisted inline markdown (`**bold**`, `*italic*`, `[label](url)`) safely with zero raw HTML.
     * Context 'detail' resolves internal `/products/...` -> `../products/...`, `/articles/...` -> `./...`.
     */
    public static function renderInlineMarkdown(string $text, string $context = 'detail'): string
    {
        $escaped = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        // Links: [label](url)
        $escaped = preg_replace_callback(
            '/\[([^\[\]\r\n]+)\]\(([^()\s\r\n]+)\)/u',
            static function (array $m) use ($context): string {
                $label = $m[1];
                $rawUrl = html_entity_decode($m[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $resolved = self::resolveInlineHref($rawUrl, $context);
                if ($resolved === null) {
                    return $label;
                }
                $hrefEsc = htmlspecialchars($resolved['href'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                if ($resolved['external']) {
                    return '<a href="' . $hrefEsc . '" target="_blank" rel="noopener noreferrer nofollow">' . $label . '</a>';
                }
                return '<a href="' . $hrefEsc . '">' . $label . '</a>';
            },
            $escaped
        ) ?? $escaped;

        // Bold **...** first, then italic *...*
        $escaped = preg_replace('/\*\*([^*\r\n]+)\*\*/u', '<strong>$1</strong>', $escaped) ?? $escaped;
        $escaped = preg_replace('/\*([^*\r\n]+)\*/u', '<em>$1</em>', $escaped) ?? $escaped;

        return $escaped;
    }

    /**
     * Resolve and sanitize inline URL for static output.
     *
     * @return array{href: string, external: bool, is_tel: bool}|null
     */
    public static function resolveInlineHref(string $url, string $context = 'detail'): ?array
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return null;
        }
        if (preg_match('/^(javascript|data|vbscript|file):/i', $trimmed)) {
            return null;
        }

        if (preg_match('/^tel:[0-9+()\-\s]{3,24}$/i', $trimmed)) {
            $cleanTel = 'tel:' . preg_replace('/\s+/', '', substr($trimmed, 4));
            return ['href' => $cleanTel, 'external' => false, 'is_tel' => true];
        }

        // Canonical internal site paths (/products/..., /articles/..., /contact..., /)
        if (str_starts_with($trimmed, '/')) {
            $rel = ltrim($trimmed, '/');
            $rel = preg_replace('/^(.*?)(?:index)?\.html(?=[?#]|$)/', '$1', $rel) ?? $rel;
            if ($rel === '' || $rel === '/') {
                $cleanRel = $context === 'detail' ? '../' : './';
                return ['href' => $cleanRel, 'external' => false, 'is_tel' => false];
            }
            if ($context === 'detail') {
                if (str_starts_with($rel, 'articles/')) {
                    return ['href' => './' . substr($rel, strlen('articles/')), 'external' => false, 'is_tel' => false];
                }
                return ['href' => '../' . $rel, 'external' => false, 'is_tel' => false];
            }
            return ['href' => './' . $rel, 'external' => false, 'is_tel' => false];
        }

        if (str_starts_with($trimmed, './') || str_starts_with($trimmed, '../') || str_starts_with($trimmed, '#') || str_starts_with($trimmed, '?')) {
            $cleanTrim = preg_replace('/^(\.\.?\/.*?)(?:index)?\.html(?=[?#]|$)/', '$1', $trimmed) ?? $trimmed;
            return ['href' => $cleanTrim, 'external' => false, 'is_tel' => false];
        }

        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        if (in_array($scheme, ['http', 'https'], true)) {
            return ['href' => $trimmed, 'external' => true, 'is_tel' => false];
        }

        return null;
    }

    public static function stripMarkdown(string $text): string
    {
        $s = preg_replace('/\[([^\[\]\r\n]+)\]\([^()\r\n]+\)/u', '$1', $text) ?? $text;
        $s = str_replace(['**', '*'], '', $s);
        return trim($s);
    }

    /**
     * Render structured blocks grouped cleanly into `.article-prose-block` and `section#sec-NN`.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $context
     */
    public static function renderProseSectionsHtml(array $data, array $context = []): string
    {
        $blocks = is_array($data['blocks'] ?? null) ? $data['blocks'] : [];
        $autoNumH2 = array_key_exists('auto_number_h2', $data)
            ? !empty($data['auto_number_h2'])
            : (!array_key_exists('auto_number_sections', $data) || !empty($data['auto_number_sections']));

        if (!isset($context['toc'])) {
            $metrics = self::computeMetrics($data);
            $context['toc'] = $metrics['toc'];
        }

        $groups = [];
        $current = ['sec_id' => '', 'h2_title' => '', 'h2_runs' => [], 'items' => []];

        foreach ($blocks as $block) {
            if (!is_array($block)) {
                continue;
            }
            if (!empty($block['props']['hidden']) || !empty($block['hidden'])) {
                continue;
            }
            $type = (string) ($block['type'] ?? 'paragraph');
            if ($type === 'h2') {
                $runs = is_array($block['runs'] ?? null) ? $block['runs'] : [];
                $rawText = $runs !== [] ? BlockRegistry::runsToPlainText($runs) : trim((string) ($block['text'] ?? ''));
                if ($rawText === '') {
                    continue;
                }
                if ($current['sec_id'] !== '' || $current['items'] !== []) {
                    $groups[] = $current;
                }
                $secIndex = count(array_filter($groups, static fn (array $g): bool => $g['sec_id'] !== '')) + 1;
                $numPadded = sprintf('%02d', $secIndex);
                $secId = 'sec-' . $numPadded;
                $cleanText = preg_replace('/^[۰-۹0-9]+\s*[\.:\-–—]\s*/u', '', $rawText) ?? $rawText;
                $displayRuns = $runs;
                if ($autoNumH2 && $displayRuns !== []) {
                    if (isset($displayRuns[0]['v'])) {
                        $displayRuns[0]['v'] = ltrim((string) (preg_replace('/^[۰-۹0-9]+\s*[\.:\-–—]\s*/u', '', (string) $displayRuns[0]['v']) ?? $displayRuns[0]['v']));
                    }
                    array_unshift($displayRuns, ['v' => JalaliDate::toPersianDigits($numPadded) . '. ']);
                }
                $displayText = $autoNumH2 ? (JalaliDate::toPersianDigits($numPadded) . '. ' . $cleanText) : $rawText;
                $current = [
                    'sec_id' => $secId,
                    'h2_title' => $displayText,
                    'h2_runs' => $displayRuns,
                    'items' => [],
                ];
            } else {
                $current['items'][] = $block;
            }
        }
        if ($current['sec_id'] !== '' || $current['items'] !== []) {
            $groups[] = $current;
        }

        $htmlGroups = [];
        foreach ($groups as $g) {
            $lines = [];
            if ($g['sec_id'] !== '') {
                $secId = View::e($g['sec_id']);
                $lines[] = "          <section id=\"{$secId}\" class=\"article-prose-block\" aria-labelledby=\"{$secId}-title\">";
                $lines[] = "            <h2 id=\"{$secId}-title\">" . BlockRegistry::renderRunsHtml($g['h2_runs'], $g['h2_title'], 'detail') . '</h2>';
                foreach ($g['items'] as $item) {
                    $rendered = BlockRegistry::renderBlockHtml($item, '            ', $context);
                    if ($rendered !== '') {
                        $lines[] = $rendered;
                    }
                }
                $lines[] = '          </section>';
            } else {
                $innerLines = [];
                foreach ($g['items'] as $item) {
                    $rendered = BlockRegistry::renderBlockHtml($item, '            ', $context);
                    if ($rendered !== '') {
                        $innerLines[] = $rendered;
                    }
                }
                if ($innerLines !== []) {
                    $lines[] = '          <div class="article-prose-block">';
                    foreach ($innerLines as $il) {
                        $lines[] = $il;
                    }
                    $lines[] = '          </div>';
                }
            }
            if ($lines !== []) {
                $htmlGroups[] = implode("\n", $lines);
            }
        }

        return implode("\n\n", $htmlGroups);
    }

    // =========================================================================
    // Initial Importer from Live Public Site Files
    // =========================================================================

    /**
     * Parse articles.html cards and articles/*.html files into SQLite accurately.
     *
     * @return array{imported: int, updated: int, unchanged: int, conflicts: int, warnings: array<int, string>}
     */
    public function importFromSiteFiles(): array
    {
        return $this->syncSiteFiles(false, 0, 'system');
    }

    /**
     * Synchronize public article files without overwriting pending admin drafts.
     *
     * @return array{imported: int, updated: int, unchanged: int, conflicts: int, warnings: array<int, string>}
     */
    public function syncFromSiteFiles(int $actorUserId, string $actorUsername): array
    {
        return $this->syncSiteFiles(true, $actorUserId, $actorUsername);
    }

    /**
     * @return array{imported: int, updated: int, unchanged: int, conflicts: int, warnings: array<int, string>}
     */
    private function syncSiteFiles(bool $syncExisting, int $actorUserId, string $actorUsername): array
    {
        $siteRoot = $this->config->siteRoot;
        $warnings = [];
        $cardsPath = $siteRoot . DIRECTORY_SEPARATOR . 'articles.html';
        $cardsHtml = is_readable($cardsPath) ? file_get_contents($cardsPath) : false;
        if ($cardsHtml === false || trim($cardsHtml) === '') {
            $warnings[] = 'فایل articles.html یافت نشد یا خالی است.';
            $cardsHtml = '';
        }
        if (!class_exists(DOMDocument::class)) {
            $warnings[] = 'همگام‌سازی مقاله‌ها به افزونهٔ PHP DOM نیاز دارد؛ در cPanel افزونهٔ DOM/XML را برای نسخهٔ PHP سایت فعال کنید.';
            return ['imported' => 0, 'updated' => 0, 'unchanged' => 0, 'conflicts' => 0, 'warnings' => $warnings];
        }

        $cards = $this->parseArticlesIndexCards($cardsHtml);
        $articlesDir = $siteRoot . DIRECTORY_SEPARATOR . 'articles';
        $detailFiles = [];
        if (is_dir($articlesDir)) {
            foreach (glob($articlesDir . DIRECTORY_SEPARATOR . '*.html') ?: [] as $absFile) {
                $slug = basename($absFile, '.html');
                if ($slug !== '' && !str_contains($slug, '.tmp.')) {
                    $detailFiles[$slug] = $absFile;
                }
            }
        }

        // Merge card order + any standalone file in articles/
        $orderedSlugs = array_keys($cards);
        foreach (array_keys($detailFiles) as $fSlug) {
            if (!isset($cards[$fSlug])) {
                $orderedSlugs[] = $fSlug;
            }
        }

        $pdo = $this->db->pdo();
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $imported = 0;
        $updated = 0;
        $unchanged = 0;
        $conflicts = 0;

        $insert = $pdo->prepare(
            'INSERT OR IGNORE INTO articles
                (slug, status, title, lead, category, cover_media_id, author, published_at, created_at, updated_at, related_product_key, featured, is_sample, version, data_json, published_data_json, published_hash)
             VALUES
                (:slug, :status, :title, :lead, :category, :cover_media_id, :author, :published_at, :created_at, :updated_at, :related_product_key, :featured, :is_sample, 1, :data_json, :pub_json, :pub_hash)'
        );

        foreach ($orderedSlugs as $slug) {
            $card = $cards[$slug] ?? null;
            $absDetail = $detailFiles[$slug] ?? null;
            $hasDetailPage = $absDetail !== null && is_file($absDetail);

            if ($hasDetailPage) {
                $detailHtml = is_readable($absDetail) ? file_get_contents($absDetail) : false;
                if ($detailHtml === false) {
                    $warnings[] = 'خواندن فایل مقالهٔ ' . $slug . ' ممکن نشد.';
                    continue;
                }
                $payload = $this->parseDetailHtml($slug, $detailHtml, $card);
                $status = self::STATUS_PUBLISHED;
            } elseif ($card !== null) {
                $payload = $this->buildLegacyCardPayload($slug, $card);
                $status = self::STATUS_LEGACY_CARD;
            } else {
                continue;
            }

            if (trim((string) ($payload['title'] ?? '')) === '') {
                $warnings[] = 'عنوان مقالهٔ ' . $slug . ' از فایل سایت خوانده نشد؛ این مورد وارد نشد.';
                continue;
            }
            $isSample = 0;
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json === false) {
                $warnings[] = 'خطا در رمزگذاری دادهٔ مقاله ' . $slug;
                continue;
            }
            $coverMediaId = $this->resolveMediaIdByFilename((string) ($payload['cover_image'] ?? ''));

            $find = $pdo->prepare('SELECT * FROM articles WHERE slug = :slug LIMIT 1');
            $find->execute([':slug' => $slug]);
            $existing = $find->fetch();
            if (is_array($existing)) {
                if (!$syncExisting) {
                    continue;
                }

                $existingStatus = (string) ($existing['status'] ?? '');
                $existingJson = (string) ($existing['data_json'] ?? '');
                $publishedHash = (string) ($existing['published_hash'] ?? '');
                $hasPendingDraft = $existingStatus === self::STATUS_PUBLISHED
                    && ($publishedHash === '' || !hash_equals($publishedHash, hash('sha256', $existingJson)));

                if ($hasPendingDraft || !in_array($existingStatus, [self::STATUS_PUBLISHED, self::STATUS_LEGACY_CARD], true)) {
                    $conflicts++;
                    continue;
                }

                $incomingHash = hash('sha256', $json);
                if (
                    $existingStatus === $status
                    && $publishedHash !== ''
                    && hash_equals($publishedHash, $incomingHash)
                ) {
                    $unchanged++;
                    continue;
                }

                $version = (int) ($existing['version'] ?? 1) + 1;
                $update = $pdo->prepare(
                    'UPDATE articles
                     SET status = :status,
                         title = :title,
                         lead = :lead,
                         category = :category,
                         cover_media_id = :cover_media_id,
                         author = :author,
                         published_at = :published_at,
                         updated_at = :updated_at,
                         related_product_key = :related_product_key,
                         featured = :featured,
                         is_sample = 0,
                         version = :version,
                         data_json = :data_json,
                         published_data_json = :pub_json,
                         published_hash = :pub_hash
                     WHERE id = :id'
                );
                $pdo->beginTransaction();
                try {
                    $update->execute([
                        ':status' => $status,
                        ':title' => (string) $payload['title'],
                        ':lead' => (string) ($payload['lead'] ?? ''),
                        ':category' => (string) ($payload['category'] ?? ''),
                        ':cover_media_id' => $coverMediaId,
                        ':author' => (string) ($payload['author'] ?? ''),
                        ':published_at' => (string) ($payload['published_at'] ?? gmdate('Y-m-d')),
                        ':updated_at' => $now,
                        ':related_product_key' => (string) ($payload['related_product_key'] ?? ''),
                        ':featured' => !empty($payload['featured']) ? 1 : 0,
                        ':version' => $version,
                        ':data_json' => $json,
                        ':pub_json' => $json,
                        ':pub_hash' => $incomingHash,
                        ':id' => (int) $existing['id'],
                    ]);
                    $this->insertRevision(
                        (int) $existing['id'],
                        $version,
                        (string) $payload['title'],
                        $slug,
                        $status,
                        $json,
                        $actorUserId,
                        $actorUsername,
                        'همگام‌سازی از فایل‌های سایت'
                    );
                    $pdo->commit();
                } catch (\Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $e;
                }
                $this->audit->record($actorUserId ?: null, $actorUsername, 'article_synced_from_site', 'article', $slug, [
                    'id' => (int) $existing['id'],
                    'version' => $version,
                    'status' => $status,
                ]);
                $updated++;
                continue;
            }

            if ($syncExisting) {
                $pdo->beginTransaction();
            }
            try {
                $insert->execute([
                    ':slug' => $slug,
                    ':status' => $status,
                    ':title' => (string) $payload['title'],
                    ':lead' => (string) $payload['lead'],
                    ':category' => (string) $payload['category'],
                    ':cover_media_id' => $coverMediaId,
                    ':author' => (string) $payload['author'],
                    ':published_at' => (string) $payload['published_at'],
                    ':created_at' => $now,
                    ':updated_at' => $now,
                    ':related_product_key' => (string) $payload['related_product_key'],
                    ':featured' => !empty($payload['featured']) ? 1 : 0,
                    ':is_sample' => $isSample,
                    ':data_json' => $json,
                    ':pub_json' => $json,
                    ':pub_hash' => hash('sha256', $json),
                ]);
                if ($syncExisting && $insert->rowCount() > 0) {
                    $newId = (int) $pdo->lastInsertId();
                    $this->insertRevision($newId, 1, (string) $payload['title'], $slug, $status, $json, $actorUserId, $actorUsername, 'واردسازی از فایل‌های سایت');
                }
                if ($syncExisting) {
                    $pdo->commit();
                }
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
            if ($insert->rowCount() > 0) {
                $imported++;
                if ($syncExisting) {
                    $this->audit->record($actorUserId ?: null, $actorUsername, 'article_imported_from_site', 'article', $slug, [
                        'id' => (int) $pdo->lastInsertId(),
                        'status' => $status,
                    ]);
                }
            }
        }

        $this->logger->info('articles', 'Article files synchronized from public site', [
            'imported' => $imported,
            'updated' => $updated,
            'unchanged' => $unchanged,
            'conflicts' => $conflicts,
        ]);
        return [
            'imported' => $imported,
            'updated' => $updated,
            'unchanged' => $unchanged,
            'conflicts' => $conflicts,
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function parseArticlesIndexCards(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }
        $xp = $this->buildXPath($html);
        if ($xp === null) {
            return [];
        }
        $cards = [];
        foreach ($xp->query('//main//article[contains(@class,"article-card")]') ?: [] as $cardNode) {
            if (!$cardNode instanceof DOMElement) {
                continue;
            }
            $href = trim((string) ($xp->query('.//h3//a/@href | .//a[contains(@class,"article-card-media")]/@href', $cardNode)->item(0)?->nodeValue ?? ''));
            $slug = $this->articleSlugFromHref($href, true);
            if ($slug === '') {
                continue;
            }
            $cls = (string) $cardNode->getAttribute('class');
            $featured = str_contains($cls, 'article-card--featured');
            $cat = trim((string) $cardNode->getAttribute('data-category'));
            $imgNode = $xp->query('.//img', $cardNode)->item(0);
            $imgSrc = $imgNode instanceof DOMElement ? basename((string) $imgNode->getAttribute('src')) : '';
            $imgAlt = $imgNode instanceof DOMElement ? trim((string) $imgNode->getAttribute('alt')) : '';
            $imgW = $imgNode instanceof DOMElement ? (int) ($imgNode->getAttribute('width') ?: 1200) : 1200;
            $imgH = $imgNode instanceof DOMElement ? (int) ($imgNode->getAttribute('height') ?: 896) : 896;

            $timeNode = $xp->query('.//time', $cardNode)->item(0);
            $pubDate = $timeNode instanceof DOMElement ? trim((string) $timeNode->getAttribute('datetime')) : '2026-04-01';
            $metaSpans = $xp->query('.//div[contains(@class,"article-card-meta")]/span', $cardNode);
            $readMin = 4;
            if ($metaSpans && $metaSpans->length > 0) {
                $lastText = trim((string) $metaSpans->item($metaSpans->length - 1)?->textContent);
                $ascii = strtr($lastText, ['۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
                if (preg_match('/(\d+)/', $ascii, $rm)) {
                    $readMin = max(1, (int) $rm[1]);
                }
            }
            $title = trim((string) ($xp->query('.//h3', $cardNode)->item(0)?->textContent ?? ''));
            $excerpt = trim((string) ($xp->query('.//p[contains(@class,"article-card-excerpt")]', $cardNode)->item(0)?->textContent ?? ''));
            $author = trim((string) ($xp->query('.//div[contains(@class,"article-card-foot")]/span[1]', $cardNode)->item(0)?->textContent ?? 'تیم فنی نوین درب'));

            $cards[$slug] = [
                'slug' => $slug,
                'featured' => $featured,
                'category' => $cat,
                'cover_image' => $imgSrc,
                'cover_alt' => $imgAlt,
                'cover_width' => $imgW,
                'cover_height' => $imgH,
                'published_at' => $pubDate,
                'reading_minutes' => $readMin,
                'title' => $title,
                'excerpt' => $excerpt,
                'author' => $author,
            ];
        }
        return $cards;
    }

    private function articleSlugFromHref(string $href, bool $requireArticlesPath = false): string
    {
        $path = parse_url(trim($href), PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return '';
        }
        $path = rtrim(rawurldecode($path), '/');
        if ($requireArticlesPath) {
            if (!preg_match('~(?:^|/)articles/([a-z][a-z0-9-]{1,80})(?:\.html)?$~i', $path, $match)) {
                return '';
            }
            return strtolower($match[1]);
        }

        $slug = basename($path);
        if (preg_match('/^([a-z][a-z0-9-]{1,80})(?:\.html)?$/i', $slug, $match)) {
            return strtolower($match[1]);
        }
        return '';
    }

    /**
     * @param array<string, mixed>|null $card
     * @return array<string, mixed>
     */
    private function parseDetailHtml(string $slug, string $html, ?array $card): array
    {
        $xp = $this->buildXPath($html);
        if ($xp === null) {
            return [];
        }

        $metaTitle = trim((string) ($xp->query('//head/title')->item(0)?->textContent ?? ''));
        $metaDesc = trim((string) ($xp->query('//meta[@name="description"]/@content')->item(0)?->nodeValue ?? ''));
        $ogTitle = trim((string) ($xp->query('//meta[@property="og:title"]/@content')->item(0)?->nodeValue ?? $metaTitle));
        $ogDesc = trim((string) ($xp->query('//meta[@property="og:description"]/@content')->item(0)?->nodeValue ?? $metaDesc));
        $twTitle = trim((string) ($xp->query('//meta[@name="twitter:title"]/@content')->item(0)?->nodeValue ?? $ogTitle));
        $twDesc = trim((string) ($xp->query('//meta[@name="twitter:description"]/@content')->item(0)?->nodeValue ?? $ogDesc));
        $ogImgRaw = trim((string) ($xp->query('//meta[@property="og:image"]/@content')->item(0)?->nodeValue ?? ''));
        $ogImg = $ogImgRaw !== '' ? basename((string) parse_url($ogImgRaw, PHP_URL_PATH)) : '';
        $ogW = (int) ($xp->query('//meta[@property="og:image:width"]/@content')->item(0)?->nodeValue ?? 1200);
        $ogH = (int) ($xp->query('//meta[@property="og:image:height"]/@content')->item(0)?->nodeValue ?? 896);
        $ogAlt = trim((string) ($xp->query('//meta[@property="og:image:alt"]/@content')->item(0)?->nodeValue ?? ''));

        $pubAt = trim((string) ($xp->query('//meta[@property="article:published_time"]/@content')->item(0)?->nodeValue ?? ($card['published_at'] ?? gmdate('Y-m-d'))));
        $modAt = trim((string) ($xp->query('//meta[@property="article:modified_time"]/@content')->item(0)?->nodeValue ?? gmdate('Y-m-d')));
        $headAuthor = trim((string) ($xp->query('//meta[@name="author"]/@content')->item(0)?->nodeValue ?? 'تیم فنی نوین درب تهران'));
        $robots = trim((string) ($xp->query('//meta[@name="robots"]/@content')->item(0)?->nodeValue ?? 'index,follow'));

        $h1Node = $xp->query('//h1[@id="article-title"]')->item(0);
        $heroTitleMarked = $this->domInnerToEmMarked($h1Node);
        $plainTitle = str_replace('*', '', $heroTitleMarked);
        if ($plainTitle === '' && $card !== null) {
            $plainTitle = (string) $card['title'];
            $heroTitleMarked = $plainTitle;
        }
        $shortTitle = trim((string) ($xp->query('//header[contains(@class,"article-detail-head")]//nav[contains(@class,"breadcrumb")]/span[@aria-current="page"]')->item(0)?->textContent ?? $plainTitle));
        $lead = trim((string) ($xp->query('//p[contains(@class,"article-detail-lead")]')->item(0)?->textContent ?? ($card['excerpt'] ?? '')));

        $coverImgNode = $xp->query('//figure[contains(@class,"article-cover")]//img')->item(0);
        $coverSrc = $coverImgNode instanceof DOMElement ? basename((string) $coverImgNode->getAttribute('src')) : (string) ($card['cover_image'] ?? '');
        $coverAlt = $coverImgNode instanceof DOMElement ? trim((string) $coverImgNode->getAttribute('alt')) : (string) ($card['cover_alt'] ?? $plainTitle);
        $coverW = $coverImgNode instanceof DOMElement ? (int) ($coverImgNode->getAttribute('width') ?: 1200) : (int) ($card['cover_width'] ?? 1200);
        $coverH = $coverImgNode instanceof DOMElement ? (int) ($coverImgNode->getAttribute('height') ?: 896) : (int) ($card['cover_height'] ?? 896);
        $coverCap = trim((string) ($xp->query('//figure[contains(@class,"article-cover")]/figcaption')->item(0)?->textContent ?? ''));

        $authorShort = trim((string) ($xp->query('//div[contains(@class,"article-detail-meta")]/span[last()]')->item(0)?->textContent ?? ($card['author'] ?? 'تیم فنی نوین درب')));
        $catKey = (string) ($card['category'] ?? '');

        // Aside spec card & note
        $relatedProdHref = trim((string) ($xp->query('//div[contains(@class,"article-spec-card")]//a/@href')->item(0)?->nodeValue ?? ''));
        $relatedProdKey = '';
        if (preg_match('/products\/([a-z0-9-]+)(?:\.html)?/', $relatedProdHref, $pm)) {
            $relatedProdKey = $pm[1];
        }
        $audienceFa = 'مسکونی و اداری';
        foreach ($xp->query('//div[contains(@class,"article-spec-row")]') ?: [] as $rowNode) {
            $dt = trim((string) ($xp->query('./dt', $rowNode)->item(0)?->textContent ?? ''));
            $dd = trim((string) ($xp->query('./dd', $rowNode)->item(0)?->textContent ?? ''));
            if ($dt === 'کاربری' && $dd !== '') {
                $audienceFa = $dd;
            }
        }
        $asideHeading = trim((string) ($xp->query('//div[contains(@class,"article-aside-note")]/h2')->item(0)?->textContent ?? 'بررسی ورودی ساختمان'));
        $asideText = trim((string) ($xp->query('//div[contains(@class,"article-aside-note")]/p')->item(0)?->textContent ?? ''));
        $asideCtaNode = $xp->query('//div[contains(@class,"article-aside-note")]/a')->item(0);
        $asideCtaLabel = $asideCtaNode ? trim((string) $asideCtaNode->textContent) : 'ثبت درخواست مشاوره';
        $asideCtaHref = $asideCtaNode instanceof DOMElement ? $this->publicHrefToCanonical((string) $asideCtaNode->getAttribute('href')) : '/contact';

        // Related article slugs
        $relatedSlugs = [];
        foreach ($xp->query('//section[contains(@class,"article-related")]//article[contains(@class,"article-card")]//h3//a/@href') ?: [] as $relAttr) {
            $relatedSlug = $this->articleSlugFromHref((string) $relAttr->nodeValue);
            if ($relatedSlug !== '') {
                $relatedSlugs[] = $relatedSlug;
            }
        }

        // Prose blocks
        $blocks = $this->parseProseDom($xp);

        // Noscript footer note
        $noscriptFooter = trim((string) ($xp->query('//noscript/footer/p')->item(0)?->textContent ?? ''));

        $payload = [
            'title' => $plainTitle,
            'hero_title_fa' => $heroTitleMarked !== '' ? $heroTitleMarked : $plainTitle,
            'short_title' => $shortTitle !== '' ? $shortTitle : $plainTitle,
            'lead' => $lead,
            'excerpt' => (string) ($card['excerpt'] ?? $lead),
            'category' => $catKey,
            'author' => $authorShort,
            'head_author' => $headAuthor,
            'published_at' => $pubAt,
            'modified_at' => $modAt,
            'related_product_key' => $relatedProdKey,
            'audience_fa' => $audienceFa,
            'featured' => !empty($card['featured']),
            'auto_number_h2' => true,
            'cover_image' => $coverSrc,
            'cover_alt' => $coverAlt,
            'cover_caption' => $coverCap,
            'cover_width' => $coverW,
            'cover_height' => $coverH,
            'aside_note_heading' => $asideHeading,
            'aside_note_text' => $asideText,
            'aside_note_cta_label' => $asideCtaLabel,
            'aside_note_cta_href' => $asideCtaHref,
            'related_mode' => $relatedSlugs !== [] ? 'manual' : 'auto',
            'related_slugs' => $relatedSlugs,
            'noscript_footer_text_fa' => $noscriptFooter,
            'blocks' => $blocks,
            'seo' => [
                'meta_title' => $metaTitle !== '' ? $metaTitle : ($plainTitle . ' | نوین درب تهران'),
                'meta_description' => $metaDesc !== '' ? $metaDesc : $lead,
                'og_title' => $ogTitle !== '' ? $ogTitle : $plainTitle,
                'og_description' => $ogDesc !== '' ? $ogDesc : $lead,
                'twitter_title' => $twTitle,
                'twitter_description' => $twDesc,
                'og_image' => $ogImg !== '' ? $ogImg : $coverSrc,
                'og_image_width' => $ogW,
                'og_image_height' => $ogH,
                'og_image_alt' => $ogAlt !== '' ? $ogAlt : $coverAlt,
                'noindex' => str_contains(strtolower($robots), 'noindex'),
            ],
        ];

        $metrics = self::computeMetrics($payload);
        $payload['word_count'] = $metrics['word_count'];
        $payload['reading_minutes'] = $card['reading_minutes'] ?? $metrics['reading_minutes'];

        return $payload;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseProseDom(DOMXPath $xp): array
    {
        $blocks = [];
        $idx = 1;
        $nextId = static function () use (&$idx): string {
            return 'b-' . ($idx++);
        };

        $containerNodes = $xp->query('//div[contains(@class,"article-prose")]/*[self::div or self::section]');
        if (!$containerNodes) {
            return [];
        }

        foreach ($containerNodes as $container) {
            if (!$container instanceof DOMElement) {
                continue;
            }
            $cls = (string) $container->getAttribute('class');
            if (!str_contains($cls, 'article-prose-block')) {
                continue;
            }
            foreach ($container->childNodes as $child) {
                if (!$child instanceof DOMElement) {
                    continue;
                }

                // Unwrap optional inspector wrapper (<div class="ndt-blk-...">)
                $props = [];
                $targetNode = $child;
                $rawTag = strtolower($targetNode->nodeName);
                $rawCls = (string) $targetNode->getAttribute('class');
                if ($rawTag === 'div' && preg_match('/\bndt-blk-/', $rawCls)) {
                    if (preg_match('/\bndt-blk-align-(start|center|end)\b/', $rawCls, $m)) {
                        $props['align'] = $m[1];
                    }
                    if (preg_match('/\bndt-blk-w-(normal|wide|full)\b/', $rawCls, $m)) {
                        $props['width'] = $m[1];
                    }
                    if (preg_match('/\bndt-blk-bg-(surface|tint|accent)\b/', $rawCls, $m)) {
                        $props['bg'] = $m[1];
                    }
                    if (preg_match('/\bndt-blk-py-(sm|md|lg)\b/', $rawCls, $m)) {
                        $props['py'] = $m[1];
                    }
                    $anchorAttr = trim((string) $targetNode->getAttribute('id'));
                    if ($anchorAttr !== '') {
                        $props['anchor'] = $anchorAttr;
                    }
                    foreach ($targetNode->childNodes as $inner) {
                        if ($inner instanceof DOMElement) {
                            $targetNode = $inner;
                            break;
                        }
                    }
                }

                $tag = strtolower($targetNode->nodeName);
                $childCls = (string) $targetNode->getAttribute('class');
                $parsed = null;

                if ($tag === 'h2') {
                    $raw = trim(preg_replace('/\s+/u', ' ', (string) $targetNode->textContent) ?? '');
                    $clean = preg_replace('/^[۰-۹0-9]+\s*[\.:\-–—]\s*/u', '', $raw) ?? $raw;
                    $parsed = ['id' => $nextId(), 'type' => 'h2', 'text' => $clean, 'runs' => BlockRegistry::markdownToRuns($clean)];
                } elseif ($tag === 'h3') {
                    $txt = $this->domNodesToInlineMarkdown($targetNode);
                    $parsed = ['id' => $nextId(), 'type' => 'h3', 'text' => $txt, 'runs' => BlockRegistry::markdownToRuns($txt)];
                } elseif ($tag === 'h4') {
                    $txt = $this->domNodesToInlineMarkdown($targetNode);
                    $parsed = ['id' => $nextId(), 'type' => 'h4', 'text' => $txt, 'runs' => BlockRegistry::markdownToRuns($txt)];
                } elseif ($tag === 'hr') {
                    $style = 'solid';
                    if (str_contains($childCls, 'article-divider--dashed')) {
                        $style = 'dashed';
                    } elseif (str_contains($childCls, 'article-divider--accent')) {
                        $style = 'accent';
                    }
                    $parsed = ['id' => $nextId(), 'type' => 'divider', 'style' => $style];
                } elseif ($tag === 'div' && str_contains($childCls, 'article-spacer')) {
                    $h = 'md';
                    if (str_contains($childCls, 'article-spacer--sm')) {
                        $h = 'sm';
                    } elseif (str_contains($childCls, 'article-spacer--lg')) {
                        $h = 'lg';
                    }
                    $parsed = ['id' => $nextId(), 'type' => 'spacer', 'height' => $h];
                } elseif ($tag === 'p') {
                    $txt = $this->domNodesToInlineMarkdown($targetNode);
                    $parsed = [
                        'id' => $nextId(),
                        'type' => 'paragraph',
                        'lead_intro' => str_contains($childCls, 'article-prose-intro'),
                        'text' => $txt,
                        'runs' => BlockRegistry::markdownToRuns($txt),
                    ];
                } elseif ($tag === 'ul' && str_contains($childCls, 'article-checklist')) {
                    $items = [];
                    foreach ($xp->query('./li', $targetNode) ?: [] as $li) {
                        if (!$li instanceof DOMElement) {
                            continue;
                        }
                        $liCls = (string) $li->getAttribute('class');
                        $textSpan = $xp->query('./span[not(contains(@class,"article-checklist-mark"))]', $li)->item(0) ?? $li;
                        $txt = $this->domNodesToInlineMarkdown($textSpan);
                        if ($txt !== '') {
                            $items[] = [
                                'text' => $txt,
                                'runs' => BlockRegistry::markdownToRuns($txt),
                                'checked' => str_contains($liCls, 'is-checked'),
                            ];
                        }
                    }
                    $parsed = ['id' => $nextId(), 'type' => 'checklist', 'items' => $items];
                } elseif ($tag === 'ol' && str_contains($childCls, 'article-steps')) {
                    $items = [];
                    foreach ($xp->query('./li', $targetNode) ?: [] as $li) {
                        $stTitle = trim((string) ($xp->query('.//h4[contains(@class,"article-step-title")]', $li)->item(0)?->textContent ?? ''));
                        $stP = $xp->query('.//div[contains(@class,"article-step-body")]/p | ./div/p | ./p', $li)->item(0);
                        $stTxt = $stP ? $this->domNodesToInlineMarkdown($stP) : '';
                        if ($stTitle !== '' || $stTxt !== '') {
                            $items[] = [
                                'title' => $stTitle,
                                'text' => $stTxt,
                                'runs' => BlockRegistry::markdownToRuns($stTxt),
                            ];
                        }
                    }
                    $parsed = ['id' => $nextId(), 'type' => 'steps', 'items' => $items];
                } elseif ($tag === 'ul' || $tag === 'ol') {
                    $items = [];
                    foreach ($xp->query('./li', $targetNode) ?: [] as $li) {
                        $txt = $this->domNodesToInlineMarkdown($li);
                        if ($txt !== '') {
                            $items[] = [
                                'text' => $txt,
                                'runs' => BlockRegistry::markdownToRuns($txt),
                            ];
                        }
                    }
                    $parsed = [
                        'id' => $nextId(),
                        'type' => $tag === 'ol' ? 'ordered_list' : 'bullet_list',
                        'items' => $items,
                    ];
                } elseif ($tag === 'blockquote') {
                    $qText = $this->domNodesToInlineMarkdown($xp->query('./p', $targetNode)->item(0) ?? $targetNode);
                    $cite = trim((string) ($xp->query('./cite', $targetNode)->item(0)?->textContent ?? ''));
                    $parsed = [
                        'id' => $nextId(),
                        'type' => 'quote',
                        'text' => $qText,
                        'runs' => BlockRegistry::markdownToRuns($qText),
                        'cite' => $cite,
                    ];
                } elseif ($tag === 'aside' && str_contains($childCls, 'article-aside-note')) {
                    $tone = 'info';
                    if (preg_match('/\barticle-callout--(info|tip|warn|danger)\b/', $childCls, $tm)) {
                        $tone = $tm[1];
                    }
                    $cTitle = trim((string) ($xp->query('./h3|./h2|./h4', $targetNode)->item(0)?->textContent ?? ''));
                    $cTxt = $this->domNodesToInlineMarkdown($xp->query('./p', $targetNode)->item(0));
                    $parsed = [
                        'id' => $nextId(),
                        'type' => 'callout',
                        'tone' => $tone,
                        'title' => $cTitle,
                        'text' => $cTxt,
                        'runs' => BlockRegistry::markdownToRuns($cTxt),
                    ];
                } elseif ($tag === 'aside' && str_contains($childCls, 'article-product-card')) {
                    $pHref = trim((string) ($xp->query('.//h3//a/@href | .//a/@href', $targetNode)->item(0)?->nodeValue ?? ''));
                    $pSlug = '';
                    if (preg_match('/products\/([a-z0-9-]+)/', $pHref, $pm)) {
                        $pSlug = $pm[1];
                    }
                    $pNote = trim((string) ($xp->query('.//div[contains(@class,"article-product-card-body")]/p', $targetNode)->item(0)?->textContent ?? ''));
                    $parsed = [
                        'id' => $nextId(),
                        'type' => 'product_card',
                        'product_slug' => $pSlug,
                        'custom_note' => $pNote,
                    ];
                } elseif ($tag === 'aside' && str_contains($childCls, 'article-inline-related')) {
                    $rHead = trim((string) ($xp->query('./h3', $targetNode)->item(0)?->textContent ?? 'همچنین بخوانید'));
                    $rSlugs = [];
                    foreach ($xp->query('.//a/@href', $targetNode) ?: [] as $ra) {
                        $relatedSlug = $this->articleSlugFromHref((string) $ra->nodeValue);
                        if ($relatedSlug !== '') {
                            $rSlugs[] = $relatedSlug;
                        }
                    }
                    $parsed = [
                        'id' => $nextId(),
                        'type' => 'related_articles',
                        'heading' => $rHead,
                        'slugs' => array_slice(array_values(array_unique($rSlugs)), 0, 3),
                    ];
                } elseif ($tag === 'nav' && str_contains($childCls, 'article-inline-toc')) {
                    $tHead = trim((string) ($xp->query('./h3', $targetNode)->item(0)?->textContent ?? 'در این راهنما می‌خوانید'));
                    $parsed = [
                        'id' => $nextId(),
                        'type' => 'toc',
                        'title' => $tHead,
                    ];
                } elseif ($tag === 'div' && str_contains($childCls, 'article-table-wrap')) {
                    $tblNode = $xp->query('.//table', $targetNode)->item(0);
                    $tblCls = $tblNode instanceof DOMElement ? (string) $tblNode->getAttribute('class') : '';
                    $tCap = trim((string) ($xp->query('.//caption', $targetNode)->item(0)?->textContent ?? ''));
                    $headers = [];
                    foreach ($xp->query('.//thead//th', $targetNode) ?: [] as $th) {
                        $headers[] = $this->domNodesToInlineMarkdown($th);
                    }
                    $rows = [];
                    foreach ($xp->query('.//tbody/tr', $targetNode) ?: [] as $tr) {
                        $rowCells = [];
                        foreach ($xp->query('./th|./td', $tr) ?: [] as $cell) {
                            $rowCells[] = $this->domNodesToInlineMarkdown($cell);
                        }
                        if ($rowCells !== []) {
                            $rows[] = $rowCells;
                        }
                    }
                    $parsed = [
                        'id' => $nextId(),
                        'type' => 'table',
                        'caption' => $tCap,
                        'striped' => str_contains($tblCls, 'article-table--striped'),
                        'compact' => str_contains($tblCls, 'article-table--compact'),
                        'headers' => $headers,
                        'rows' => $rows,
                    ];
                } elseif ($tag === 'div' && str_contains($childCls, 'article-faq')) {
                    $items = [];
                    foreach ($xp->query('./details[contains(@class,"article-faq-item")]', $targetNode) ?: [] as $det) {
                        $q = trim((string) ($xp->query('./summary', $det)->item(0)?->textContent ?? ''));
                        $aNode = $xp->query('./div[contains(@class,"article-faq-a")]/p | ./div[contains(@class,"article-faq-a")]', $det)->item(0);
                        $a = $aNode ? $this->domNodesToInlineMarkdown($aNode) : '';
                        if ($q !== '' && $a !== '') {
                            $items[] = [
                                'q' => $q,
                                'a' => $a,
                                'a_runs' => BlockRegistry::markdownToRuns($a),
                            ];
                        }
                    }
                    $parsed = ['id' => $nextId(), 'type' => 'faq', 'items' => $items];
                } elseif ($tag === 'div' && str_contains($childCls, 'article-stats')) {
                    $items = [];
                    foreach ($xp->query('./div[contains(@class,"article-stat-card")]', $targetNode) ?: [] as $sc) {
                        $val = trim((string) ($xp->query('.//*[contains(@class,"article-stat-val")]', $sc)->item(0)?->textContent ?? ''));
                        $lbl = trim((string) ($xp->query('.//*[contains(@class,"article-stat-label")]', $sc)->item(0)?->textContent ?? ''));
                        $note = trim((string) ($xp->query('.//*[contains(@class,"article-stat-note")]', $sc)->item(0)?->textContent ?? ''));
                        if ($val !== '' || $lbl !== '') {
                            $items[] = ['value' => $val, 'label' => $lbl, 'note' => $note];
                        }
                    }
                    $parsed = ['id' => $nextId(), 'type' => 'stats', 'items' => $items];
                } elseif ($tag === 'div' && str_contains($childCls, 'article-pros-cons')) {
                    $prosCol = $xp->query('./div[contains(@class,"article-pc-col--pros")]', $targetNode)->item(0);
                    $consCol = $xp->query('./div[contains(@class,"article-pc-col--cons")]', $targetNode)->item(0);
                    $pTitle = $prosCol ? trim((string) ($xp->query('.//h4', $prosCol)->item(0)?->textContent ?? 'نقاط قوت و مزایا')) : 'نقاط قوت و مزایا';
                    $cTitle = $consCol ? trim((string) ($xp->query('.//h4', $consCol)->item(0)?->textContent ?? 'محدودیت‌ها و نکات احتیاطی')) : 'محدودیت‌ها و نکات احتیاطی';
                    $pros = [];
                    if ($prosCol) {
                        foreach ($xp->query('.//li', $prosCol) ?: [] as $li) {
                            $t = $this->domNodesToInlineMarkdown($li);
                            if ($t !== '') {
                                $pros[] = $t;
                            }
                        }
                    }
                    $cons = [];
                    if ($consCol) {
                        foreach ($xp->query('.//li', $consCol) ?: [] as $li) {
                            $t = $this->domNodesToInlineMarkdown($li);
                            if ($t !== '') {
                                $cons[] = $t;
                            }
                        }
                    }
                    $parsed = [
                        'id' => $nextId(),
                        'type' => 'pros_cons',
                        'pros_title' => $pTitle,
                        'cons_title' => $cTitle,
                        'pros' => $pros,
                        'cons' => $cons,
                    ];
                } elseif ($tag === 'div' && str_contains($childCls, 'article-gallery')) {
                    $cols = str_contains($childCls, 'article-gallery--3') ? 3 : 2;
                    $items = [];
                    foreach ($xp->query('./figure', $targetNode) ?: [] as $fig) {
                        $img = $xp->query('.//img', $fig)->item(0);
                        $src = $img instanceof DOMElement ? basename((string) $img->getAttribute('src')) : '';
                        if ($src === '') {
                            continue;
                        }
                        $alt = $img instanceof DOMElement ? trim((string) $img->getAttribute('alt')) : '';
                        $w = $img instanceof DOMElement ? (int) ($img->getAttribute('width') ?: 1200) : 1200;
                        $h = $img instanceof DOMElement ? (int) ($img->getAttribute('height') ?: 896) : 896;
                        $cap = trim((string) ($xp->query('./figcaption', $fig)->item(0)?->textContent ?? ''));
                        $items[] = ['src' => $src, 'alt' => $alt, 'caption' => $cap, 'width' => $w, 'height' => $h];
                    }
                    $parsed = ['id' => $nextId(), 'type' => 'gallery', 'columns' => $cols, 'items' => $items];
                } elseif ($tag === 'div' && str_contains($childCls, 'article-columns')) {
                    $ratio = '50-50';
                    if (preg_match('/\barticle-columns--(50-50|60-40|40-60)\b/', $childCls, $rm)) {
                        $ratio = $rm[1];
                    }
                    $boxes = $xp->query('./div[contains(@class,"article-column-box")]', $targetNode);
                    $box0 = $boxes && $boxes->length > 0 ? $boxes->item(0) : null;
                    $box1 = $boxes && $boxes->length > 1 ? $boxes->item(1) : null;
                    $lTitle = $box0 ? trim((string) ($xp->query('./h4', $box0)->item(0)?->textContent ?? '')) : '';
                    $lTxt = $box0 ? $this->domNodesToInlineMarkdown($xp->query('./p', $box0)->item(0)) : '';
                    $rTitle = $box1 ? trim((string) ($xp->query('./h4', $box1)->item(0)?->textContent ?? '')) : '';
                    $rTxt = $box1 ? $this->domNodesToInlineMarkdown($xp->query('./p', $box1)->item(0)) : '';
                    $parsed = [
                        'id' => $nextId(),
                        'type' => 'columns',
                        'ratio' => $ratio,
                        'left_title' => $lTitle,
                        'left_text' => $lTxt,
                        'left_runs' => BlockRegistry::markdownToRuns($lTxt),
                        'right_title' => $rTitle,
                        'right_text' => $rTxt,
                        'right_runs' => BlockRegistry::markdownToRuns($rTxt),
                    ];
                } elseif ($tag === 'figure') {
                    $frameNode = $xp->query('./div[contains(@class,"article-inline-figure-frame")]', $targetNode)->item(0);
                    $frameCls = $frameNode instanceof DOMElement ? (string) $frameNode->getAttribute('class') : '';
                    $img = $xp->query('.//img', $targetNode)->item(0);
                    $src = $img instanceof DOMElement ? basename((string) $img->getAttribute('src')) : '';
                    $alt = $img instanceof DOMElement ? trim((string) $img->getAttribute('alt')) : '';
                    $w = $img instanceof DOMElement ? (int) ($img->getAttribute('width') ?: 1200) : 1200;
                    $h = $img instanceof DOMElement ? (int) ($img->getAttribute('height') ?: 896) : 896;
                    $cap = $this->domNodesToInlineMarkdown($xp->query('./figcaption', $targetNode)->item(0));
                    $parsed = [
                        'id' => $nextId(),
                        'type' => 'image',
                        'src' => $src,
                        'alt' => $alt,
                        'caption' => $cap,
                        'caption_runs' => BlockRegistry::markdownToRuns($cap),
                        'width' => $w,
                        'height' => $h,
                        'rounded' => !str_contains($frameCls, 'article-inline-figure-frame--square'),
                        'shadow' => str_contains($frameCls, 'article-inline-figure-frame--shadow'),
                    ];
                } elseif ($tag === 'div' && str_contains($childCls, 'article-inline-cta')) {
                    $cTitle = trim((string) ($xp->query('./h3', $targetNode)->item(0)?->textContent ?? ''));
                    $cText = $this->domNodesToInlineMarkdown($xp->query('./p', $targetNode)->item(0));
                    $btns = [];
                    foreach ($xp->query('.//a', $targetNode) ?: [] as $a) {
                        if (!$a instanceof DOMElement) {
                            continue;
                        }
                        $bCls = (string) $a->getAttribute('class');
                        $bTarget = trim((string) $a->getAttribute('target'));
                        $bRel = strtolower(trim((string) $a->getAttribute('rel')));
                        $btns[] = [
                            'label' => trim((string) $a->textContent),
                            'href' => $this->publicHrefToCanonical((string) $a->getAttribute('href')),
                            'variant' => str_contains($bCls, 'btn--primary') ? 'primary' : 'secondary',
                            'target' => $bTarget === '_blank' ? '_blank' : '',
                            'nofollow' => str_contains($bRel, 'nofollow'),
                        ];
                    }
                    $parsed = [
                        'id' => $nextId(),
                        'type' => 'cta',
                        'title' => $cTitle,
                        'text' => $cText,
                        'runs' => BlockRegistry::markdownToRuns($cText),
                        'buttons' => $btns,
                    ];
                } elseif ($tag === 'aside' && str_contains($childCls, 'article-download')) {
                    $title = trim((string) ($xp->query('.//*[contains(@class,"article-download-title")]', $targetNode)->item(0)?->textContent ?? ''));
                    $description = trim((string) ($xp->query('.//div[contains(@class,"article-download-copy")]/p', $targetNode)->item(0)?->textContent ?? ''));
                    $downloadLink = $xp->query('.//a[@href]', $targetNode)->item(0);
                    $downloadUrl = $downloadLink instanceof DOMElement
                        ? $this->publicHrefToCanonical((string) $downloadLink->getAttribute('href'))
                        : '';
                    $buttonLabel = $downloadLink ? trim((string) $downloadLink->textContent) : 'دریافت فایل';
                    $fileMeta = trim((string) ($xp->query('.//*[contains(@class,"article-download-meta")]', $targetNode)->item(0)?->textContent ?? 'PDF'));
                    $parsed = [
                        'id' => $nextId(),
                        'type' => 'download',
                        'title' => $title,
                        'description' => $description,
                        'file_url' => $downloadUrl,
                        'button_label' => $buttonLabel,
                        'file_meta' => $fileMeta,
                    ];
                } elseif ($tag === 'figure' && str_contains($childCls, 'article-video')) {
                    $iframe = $xp->query('.//iframe[@src]', $targetNode)->item(0);
                    $video = $xp->query('.//video[@src]', $targetNode)->item(0);
                    $sourceNode = $iframe instanceof DOMElement ? $iframe : ($video instanceof DOMElement ? $video : null);
                    $videoUrl = $sourceNode instanceof DOMElement ? trim((string) $sourceNode->getAttribute('src')) : '';
                    if ($videoUrl !== '' && preg_match('~videohash/([a-zA-Z0-9_-]+)~', $videoUrl, $videoMatch)) {
                        $videoUrl = 'https://www.aparat.com/v/' . $videoMatch[1];
                    } else {
                        $videoUrl = $this->publicHrefToCanonical($videoUrl);
                    }
                    $videoTitle = $sourceNode instanceof DOMElement
                        ? trim((string) $sourceNode->getAttribute('title'))
                        : '';
                    $videoCaption = trim((string) ($xp->query('./figcaption', $targetNode)->item(0)?->textContent ?? ''));
                    $parsed = [
                        'id' => $nextId(),
                        'type' => 'video',
                        'url' => $videoUrl,
                        'title' => $videoTitle,
                        'caption' => $videoCaption,
                    ];
                } else {
                    // Fallback locked raw HTML node
                    $rawHtml = $targetNode->ownerDocument ? (string) $targetNode->ownerDocument->saveHTML($targetNode) : '';
                    if (trim($rawHtml) !== '') {
                        $parsed = ['id' => $nextId(), 'type' => 'raw_locked', 'html' => $rawHtml];
                    }
                }

                if ($parsed !== null) {
                    if ($props !== []) {
                        $parsed['props'] = $props;
                    }
                    $blocks[] = $parsed;
                }
            }
        }

        return $blocks;
    }

    /**
     * @param array<string, mixed> $card
     * @return array<string, mixed>
     */
    private function buildLegacyCardPayload(string $slug, array $card): array
    {
        $title = (string) ($card['title'] ?? $slug);
        $excerpt = (string) ($card['excerpt'] ?? '');
        $relatedProd = $this->guessProductKeyFromSlug($slug);
        return [
            'title' => $title,
            'hero_title_fa' => $title,
            'short_title' => $title,
            'lead' => $excerpt,
            'excerpt' => $excerpt,
            'category' => (string) ($card['category'] ?? 'guide'),
            'author' => (string) ($card['author'] ?? 'تیم فنی نوین درب'),
            'head_author' => 'تیم فنی نوین درب تهران',
            'published_at' => (string) ($card['published_at'] ?? '2026-04-15'),
            'modified_at' => gmdate('Y-m-d'),
            'related_product_key' => $relatedProd,
            'audience_fa' => 'مسکونی و تجاری',
            'featured' => !empty($card['featured']),
            'auto_number_h2' => true,
            'cover_image' => (string) ($card['cover_image'] ?? ''),
            'cover_alt' => (string) ($card['cover_alt'] ?? $title),
            'cover_caption' => '',
            'cover_width' => (int) ($card['cover_width'] ?? 1200),
            'cover_height' => (int) ($card['cover_height'] ?? 896),
            'aside_note_heading' => 'بررسی ورودی ساختمان',
            'aside_note_text' => 'برای تطبیق ابعاد دهانه و شرایط ستون با مدل مناسب، می‌توانید جزئیات ورودی را در صفحهٔ تماس ثبت کنید.',
            'aside_note_cta_label' => 'ثبت درخواست مشاوره',
            'aside_note_cta_href' => $relatedProd !== '' ? '/contact?service=' . $relatedProd : '/contact',
            'related_mode' => 'auto',
            'related_slugs' => [],
            'noscript_footer_text_fa' => 'نوین درب تهران — راهنمای فنی انتخاب، نصب و سرویس درب‌های اتوماتیک در تهران.',
            'blocks' => [],
            'reading_minutes' => (int) ($card['reading_minutes'] ?? 4),
            'word_count' => 0,
            'seo' => [
                'meta_title' => $title . ' | نوین درب تهران',
                'meta_description' => $excerpt,
                'og_title' => $title . ' | نوین درب تهران',
                'og_description' => $excerpt,
                'twitter_title' => $title . ' | نوین درب تهران',
                'twitter_description' => $excerpt,
                'og_image' => (string) ($card['cover_image'] ?? ''),
                'og_image_width' => (int) ($card['cover_width'] ?? 1200),
                'og_image_height' => (int) ($card['cover_height'] ?? 896),
                'og_image_alt' => (string) ($card['cover_alt'] ?? $title),
                'noindex' => false,
            ],
        ];
    }

    // =========================================================================
    // Validation, Payload Builder & Helpers
    // =========================================================================

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed>|null $existing
     * @return array<int, string>
     */
    private function validateArticleInput(string $slug, string $status, array $input, ?array $existing, bool $isAutosave): array
    {
        $errors = [];
        if ($slug === '' || !preg_match('/^[a-z][a-z0-9-]{1,80}$/', $slug)) {
            $errors[] = 'اسلاگ مقاله باید با حرف کوچک انگلیسی شروع شود و فقط شامل حروف کوچک، اعداد و خط تیره (۲ تا ۸۱ کاراکتر) باشد.';
        }
        if (in_array($slug, self::RESERVED_SLUGS, true)) {
            $errors[] = 'این اسلاگ رزرو شده است و قابل استفاده نیست.';
        }

        $stmt = $this->db->pdo()->prepare('SELECT id FROM articles WHERE slug = :s LIMIT 1');
        $stmt->execute([':s' => $slug]);
        $foundId = $stmt->fetchColumn();
        if ($foundId !== false && ($existing === null || (int) $foundId !== (int) $existing['id'])) {
            $errors[] = 'اسلاگ انتخاب‌شده قبلاً برای مقالهٔ دیگری ثبت شده است.';
        }

        $d = is_array($input['data'] ?? null) ? $input['data'] : $input;
        $title = trim((string) ($d['title'] ?? ''));
        if ($title === '' || mb_strlen($title, 'UTF-8') < 2) {
            $errors[] = 'عنوان مقاله الزامی است.';
        }

        $lead = trim((string) ($d['lead'] ?? ''));
        if (!$isAutosave && $status !== self::STATUS_LEGACY_CARD && $lead === '') {
            $errors[] = 'چکیدهٔ بالای صفحه (Lead) الزامی است.';
        }

        // Reject raw HTML tags in fields & structured blocks
        $seoInCheck = is_array($d['seo'] ?? null) ? $d['seo'] : [];
        $plainChecks = [
            'عنوان' => $title,
            'تیتر اصلی' => (string) ($d['hero_title_fa'] ?? ($d['hero_title'] ?? '')),
            'چکیده بالای صفحه' => $lead,
            'خلاصه کارت' => (string) ($d['excerpt'] ?? ''),
            'نویسنده' => (string) ($d['author'] ?? ''),
            'عنوان سئو' => (string) ($seoInCheck['meta_title'] ?? ($seoInCheck['title'] ?? '')),
            'توضیح متا' => (string) ($seoInCheck['meta_description'] ?? ($seoInCheck['description'] ?? '')),
        ];
        foreach ($plainChecks as $label => $val) {
            if (preg_match('/<\s*\/?\s*[a-z!][^>]*>/i', $val)) {
                $errors[] = "استفاده از تگ HTML خام در فیلد «{$label}» مجاز نیست.";
            }
        }

        foreach ((array) ($d['blocks'] ?? []) as $idx => $block) {
            if (!is_array($block) || ($block['type'] ?? '') === 'raw_locked') {
                continue;
            }
            $jsonChunk = json_encode($block, JSON_UNESCAPED_UNICODE) ?: '';
            if (preg_match('/<\s*\/?\s*(script|style|iframe|object|embed|svg|div|span|p|a|img|h[1-6]|table)[^>]*>/i', $jsonChunk)) {
                $errors[] = 'بلوک شمارهٔ ' . JalaliDate::toPersianDigits($idx + 1) . ' شامل تگ HTML خام غیرمجاز است.';
            }
        }

        return $errors;
    }

    /**
     * Strict pre-publish quality & placeholder checks.
     *
     * @param array<string, mixed> $payload
     * @param array<int, string> $placeholders
     * @return array<int, string>
     */
    private function validateForPublish(array $payload, array $placeholders): array
    {
        $errors = [];
        if ($placeholders !== []) {
            $errors[] = 'مقاله هنوز دارای عبارت نمونه/جایگزین است (' . implode('، ', $placeholders) . ') و قابل انتشار نیست.';
        }
        $metrics = self::computeMetrics($payload);
        if ($metrics['h2_count'] < 3) {
            $errors[] = 'برای ساختار استاندارد و فهرست مطالب (TOC)، مقالهٔ آمادهٔ انتشار باید حداقل ۳ زیرتیتر H2 داشته باشد (اکنون ' . JalaliDate::toPersianDigits($metrics['h2_count']) . ').';
        }
        $cover = trim((string) ($payload['cover_image'] ?? ''));
        $coverAlt = trim((string) ($payload['cover_alt'] ?? ''));
        if ($cover === '' || mb_strlen($coverAlt, 'UTF-8') < 3) {
            $errors[] = 'تصویر کاور و متن جایگزین (Alt) آن برای انتشار الزامی است.';
        }
        foreach ((array) ($payload['blocks'] ?? []) as $idx => $block) {
            if (!is_array($block) || !empty($block['props']['hidden']) || !empty($block['hidden'])) {
                continue;
            }
            $bType = (string) ($block['type'] ?? '');
            if ($bType === 'image') {
                $bAlt = trim((string) ($block['alt'] ?? ''));
                $bSrc = trim((string) ($block['src'] ?? ''));
                if ($bSrc !== '' && mb_strlen($bAlt, 'UTF-8') < 3) {
                    $errors[] = 'تصویر داخل متن در بلوک شمارهٔ ' . JalaliDate::toPersianDigits($idx + 1) . ' نیازمند متن Alt معتبر است.';
                }
            } elseif ($bType === 'gallery') {
                foreach ((array) ($block['items'] ?? []) as $gIdx => $gItem) {
                    if (!is_array($gItem)) {
                        continue;
                    }
                    $gSrc = trim((string) ($gItem['src'] ?? ''));
                    $gAlt = trim((string) ($gItem['alt'] ?? ''));
                    if ($gSrc !== '' && mb_strlen($gAlt, 'UTF-8') < 3) {
                        $errors[] = 'تصویر شمارهٔ ' . JalaliDate::toPersianDigits($gIdx + 1) . ' در گالری (بلوک ' . JalaliDate::toPersianDigits($idx + 1) . ') نیازمند متن Alt معتبر است.';
                    }
                }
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
        $prev = $existing['draft_data'] ?? ($existing['data'] ?? []);
        $d = is_array($input['data'] ?? null) ? $input['data'] : $input;
        $cleanText = static fn (mixed $v, string $fallback = ''): string => trim(strip_tags((string) ($v ?? $fallback)));

        $title = $cleanText($d['title'] ?? null, (string) ($prev['title'] ?? ''));
        $heroIn = $d['hero_title_fa'] ?? ($d['hero_title'] ?? null);
        $heroTitle = $cleanText($heroIn, (string) ($prev['hero_title_fa'] ?? ($prev['hero_title'] ?? $title)));
        if ($heroTitle === '') {
            $heroTitle = $title;
        }
        $shortTitle = $cleanText($d['short_title'] ?? null, (string) ($prev['short_title'] ?? $title));
        $lead = $cleanText($d['lead'] ?? null, (string) ($prev['lead'] ?? ''));
        $summaryCustom = array_key_exists('summary_custom', $d)
            ? !empty($d['summary_custom'])
            : !empty($prev['summary_custom']);
        $excerpt = $cleanText($d['excerpt'] ?? null, (string) ($prev['excerpt'] ?? ''));

        $rawCat = (string) ($d['category'] ?? ($prev['category'] ?? ''));
        $category = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($rawCat))) ?? '';
        $author = $cleanText($d['author'] ?? null, (string) ($prev['author'] ?? 'تیم فنی نوین درب'));
        if ($author === '') {
            $author = 'تیم فنی نوین درب';
        }
        $headAuthor = $cleanText($d['head_author'] ?? null, (string) ($prev['head_author'] ?? 'تیم فنی نوین درب تهران'));
        if ($headAuthor === '') {
            $headAuthor = 'تیم فنی نوین درب تهران';
        }

        // Date parsing: accepts Jalali YYYY/MM/DD or Gregorian YYYY-MM-DD
        $rawDate = trim((string) ($d['published_at'] ?? ($prev['published_at'] ?? gmdate('Y-m-d'))));
        $pubDate = JalaliDate::parseDateInputToGregorian($rawDate) ?? ($prev['published_at'] ?? gmdate('Y-m-d'));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $pubDate)) {
            $pubDate = gmdate('Y-m-d');
        }

        $relProd = preg_replace('/[^a-z0-9-]/', '', strtolower(trim((string) ($d['related_product_key'] ?? ($prev['related_product_key'] ?? ''))))) ?: '';
        $audIn = $d['audience_fa'] ?? ($d['audience'] ?? null);
        $audience = $cleanText($audIn, (string) ($prev['audience_fa'] ?? ($prev['audience'] ?? 'مسکونی و اداری')));
        $featured = array_key_exists('featured', $d) ? !empty($d['featured']) : !empty($prev['featured']);
        if (array_key_exists('auto_number_h2', $d)) {
            $autoNum = !empty($d['auto_number_h2']);
        } elseif (array_key_exists('auto_number_sections', $d)) {
            $autoNum = !empty($d['auto_number_sections']);
        } elseif (array_key_exists('auto_number_h2', $prev)) {
            $autoNum = !empty($prev['auto_number_h2']);
        } else {
            $autoNum = !array_key_exists('auto_number_sections', $prev) || !empty($prev['auto_number_sections']);
        }

        $coverImg = basename((string) preg_replace('/[?#].*$/', '', $cleanText($d['cover_image'] ?? null, (string) ($prev['cover_image'] ?? ''))));
        $coverAlt = $cleanText($d['cover_alt'] ?? null, (string) ($prev['cover_alt'] ?? $title));
        $coverCap = $cleanText($d['cover_caption'] ?? null, (string) ($prev['cover_caption'] ?? ''));
        [$cw, $ch] = $this->resolveImageDimensions($coverImg, (int) ($prev['cover_width'] ?? 1200), (int) ($prev['cover_height'] ?? 896));

        $seoIn = is_array($d['seo'] ?? null) ? $d['seo'] : [];
        $seoPrev = is_array($prev['seo'] ?? null) ? $prev['seo'] : [];
        $ogImg = basename((string) preg_replace('/[?#].*$/', '', $cleanText($seoIn['og_image'] ?? null, (string) ($seoPrev['og_image'] ?? $coverImg))));
        if ($ogImg === '') {
            $ogImg = $coverImg;
        }
        [$ogW, $ogH] = $this->resolveImageDimensions($ogImg, (int) ($seoPrev['og_image_width'] ?? $cw), (int) ($seoPrev['og_image_height'] ?? $ch));
        $metaTitle = $cleanText(
            $seoIn['meta_title'] ?? ($seoIn['title'] ?? null),
            (string) ($seoPrev['meta_title'] ?? ($seoPrev['title'] ?? ($title . ' | نوین درب تهران')))
        );
        $metaDesc = $cleanText(
            $seoIn['meta_description'] ?? ($seoIn['description'] ?? null),
            (string) ($seoPrev['meta_description'] ?? ($seoPrev['description'] ?? $lead))
        );

        // Blocks normalization; preserve existing raw_locked HTML strictly from DB so users can't inject raw HTML via POST
        $existingRawById = [];
        foreach ((array) ($prev['blocks'] ?? []) as $pb) {
            if (is_array($pb) && ($pb['type'] ?? '') === 'raw_locked' && !empty($pb['id'])) {
                $existingRawById[(string) $pb['id']] = (string) ($pb['html'] ?? '');
            }
        }
        $blocks = isset($d['blocks']) && is_array($d['blocks'])
            ? $this->normalizeBlocks($d['blocks'], $existingRawById)
            : (is_array($prev['blocks'] ?? null) ? $prev['blocks'] : []);

        $relMode = ($d['related_mode'] ?? ($prev['related_mode'] ?? 'auto')) === 'manual' ? 'manual' : 'auto';
        $relSlugs = array_values(array_unique(array_filter(array_map(
            static fn ($v) => preg_replace('/[^a-z0-9-]/', '', strtolower(trim((string) $v))) ?? '',
            (array) ($d['related_slugs'] ?? ($prev['related_slugs'] ?? []))
        ), static fn ($s) => $s !== '' && $s !== $slug)));

        $asideHead = $cleanText($d['aside_note_heading'] ?? ($d['aside_cta_title'] ?? null), (string) ($prev['aside_note_heading'] ?? ($prev['aside_cta_title'] ?? 'بررسی ورودی ساختمان')));
        $asideTxt = $cleanText($d['aside_note_text'] ?? ($d['aside_cta_text'] ?? null), (string) ($prev['aside_note_text'] ?? ($prev['aside_cta_text'] ?? 'برای تطبیق ابعاد دهانه و شرایط ستون با مدل مناسب، می‌توانید جزئیات ورودی را در صفحهٔ تماس ثبت کنید.')));
        $asideLbl = $cleanText($d['aside_note_cta_label'] ?? ($d['aside_cta_button'] ?? null), (string) ($prev['aside_note_cta_label'] ?? ($prev['aside_cta_button'] ?? 'ثبت درخواست مشاوره')));
        $asideCtaHref = trim((string) ($d['aside_note_cta_href'] ?? ($d['aside_cta_href'] ?? ($prev['aside_note_cta_href'] ?? ($prev['aside_cta_href'] ?? '')))));
        if ($asideCtaHref === '') {
            $asideCtaHref = $relProd !== '' ? '/contact?service=' . $relProd : '/contact';
        }

        $payload = [
            'title' => $title,
            'hero_title_fa' => $heroTitle,
            'short_title' => $shortTitle !== '' ? $shortTitle : $title,
            'lead' => $lead,
            'summary_custom' => $summaryCustom,
            'excerpt' => $excerpt,
            'category' => $category,
            'author' => $author,
            'head_author' => $headAuthor,
            'published_at' => $pubDate,
            'modified_at' => gmdate('Y-m-d'),
            'related_product_key' => $relProd,
            'audience_fa' => $audience !== '' ? $audience : 'مسکونی و اداری',
            'featured' => $featured,
            'auto_number_h2' => $autoNum,
            'cover_image' => $coverImg,
            'cover_alt' => $coverAlt,
            'cover_caption' => $coverCap,
            'cover_width' => $cw,
            'cover_height' => $ch,
            'aside_note_heading' => $asideHead,
            'aside_note_text' => $asideTxt,
            'aside_note_cta_label' => $asideLbl,
            'aside_note_cta_href' => $asideCtaHref,
            'related_mode' => $relMode,
            'related_slugs' => array_slice($relSlugs, 0, 3),
            'noscript_footer_text_fa' => $cleanText($d['noscript_footer_text_fa'] ?? null, (string) ($prev['noscript_footer_text_fa'] ?? 'نوین درب تهران — خدمات نصب، تعمیر و سرویس در تهران.')),
            'blocks' => $blocks,
            'seo' => [
                'meta_title' => $metaTitle !== '' ? $metaTitle : ($title . ' | نوین درب تهران'),
                'meta_description' => $metaDesc !== '' ? $metaDesc : $lead,
                'og_title' => $cleanText($seoIn['og_title'] ?? null, $metaTitle !== '' ? $metaTitle : ($title . ' | نوین درب تهران')),
                'og_description' => $cleanText($seoIn['og_description'] ?? null, $metaDesc !== '' ? $metaDesc : $lead),
                'twitter_title' => $cleanText($seoIn['twitter_title'] ?? null, $metaTitle !== '' ? $metaTitle : ($title . ' | نوین درب تهران')),
                'twitter_description' => $cleanText($seoIn['twitter_description'] ?? null, $metaDesc !== '' ? $metaDesc : $lead),
                'og_image' => $ogImg,
                'og_image_width' => $ogW,
                'og_image_height' => $ogH,
                'og_image_alt' => $cleanText($seoIn['og_image_alt'] ?? null, $coverAlt),
                'noindex' => !empty($seoIn['noindex']),
            ],
        ];

        if (!$summaryCustom || trim($payload['excerpt']) === '') {
            $computed = self::computeMetrics($payload);
            $payload['excerpt'] = $computed['excerpt'] !== '' ? $computed['excerpt'] : $lead;
        }

        return $payload;
    }

    /**
     * @param array<int, mixed> $rawBlocks
     * @param array<string, string> $existingRawById
     * @return array<int, array<string, mixed>>
     */
    public function normalizeBlocks(array $rawBlocks, array $existingRawById): array
    {
        $out = [];
        $n = 1;
        $ctx = [
            'existing_raw' => $existingRawById,
            'resolveDimensions' => fn (string $src, int $w, int $h): array => $this->resolveImageDimensions($src, $w, $h),
        ];
        foreach ($rawBlocks as $b) {
            if (!is_array($b)) {
                continue;
            }
            $sanitized = BlockRegistry::sanitizeBlock($b, 'b-' . ($n++), $ctx);
            if ($sanitized !== null) {
                $out[] = $sanitized;
            }
        }
        return $out;
    }

    /**
     * Idempotently upgrade legacy article payloads (markdown-only blocks & alias keys)
     * into structured `runs` and canonical keys (for Migration 006).
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function migrateArticleToRuns(array $data): array
    {
        if (empty($data['hero_title_fa']) && !empty($data['hero_title'])) {
            $data['hero_title_fa'] = (string) $data['hero_title'];
        }
        if (empty($data['audience_fa']) && !empty($data['audience'])) {
            $data['audience_fa'] = (string) $data['audience'];
        }
        if (!array_key_exists('auto_number_h2', $data) && array_key_exists('auto_number_sections', $data)) {
            $data['auto_number_h2'] = !empty($data['auto_number_sections']);
        }
        if (empty($data['aside_note_heading']) && !empty($data['aside_cta_title'])) {
            $data['aside_note_heading'] = (string) $data['aside_cta_title'];
        }
        if (empty($data['aside_note_text']) && !empty($data['aside_cta_text'])) {
            $data['aside_note_text'] = (string) $data['aside_cta_text'];
        }
        if (empty($data['aside_note_cta_label']) && !empty($data['aside_cta_button'])) {
            $data['aside_note_cta_label'] = (string) $data['aside_cta_button'];
        }
        if (empty($data['aside_note_cta_href']) && !empty($data['aside_cta_href'])) {
            $data['aside_note_cta_href'] = (string) $data['aside_cta_href'];
        }
        $seo = is_array($data['seo'] ?? null) ? $data['seo'] : [];
        if (empty($seo['meta_title']) && !empty($seo['title'])) {
            $seo['meta_title'] = (string) $seo['title'];
        }
        if (empty($seo['meta_description']) && !empty($seo['description'])) {
            $seo['meta_description'] = (string) $seo['description'];
        }
        $data['seo'] = $seo;

        $blocks = is_array($data['blocks'] ?? null) ? $data['blocks'] : [];
        $migrated = [];
        $n = 1;
        $existingRaw = [];
        foreach ($blocks as $b) {
            if (is_array($b) && ($b['type'] ?? '') === 'raw_locked' && !empty($b['id'])) {
                $existingRaw[(string) $b['id']] = (string) ($b['html'] ?? '');
            }
        }
        foreach ($blocks as $b) {
            if (!is_array($b)) {
                continue;
            }
            $type = (string) ($b['type'] ?? 'paragraph');
            if ($type === 'list') {
                $b['type'] = (($b['style'] ?? 'bullet') === 'ordered') ? 'ordered_list' : 'bullet_list';
                unset($b['style']);
            }
            $sanitized = BlockRegistry::sanitizeBlock($b, 'b-' . ($n++), ['existing_raw' => $existingRaw]);
            if ($sanitized !== null) {
                $migrated[] = $sanitized;
            }
        }
        $data['blocks'] = $migrated;
        return $data;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrateArticleRow(array $row, bool $preferPublished = false): array
    {
        $draft = json_decode((string) ($row['data_json'] ?? '{}'), true);
        if (!is_array($draft)) {
            $draft = [];
        }
        $pub = null;
        if (!empty($row['published_data_json'])) {
            $decoded = json_decode((string) $row['published_data_json'], true);
            if (is_array($decoded)) {
                $pub = $decoded;
            }
        }
        $active = ($preferPublished && $pub !== null) ? $pub : $draft;

        $draftHash = hash('sha256', (string) ($row['data_json'] ?? ''));
        $pubHash = (string) ($row['published_hash'] ?? '');
        $status = (string) ($row['status'] ?? self::STATUS_DRAFT);

        $row['data'] = $active;
        $row['draft_data'] = $draft;
        $row['published_data'] = $pub;
        $row['featured'] = !empty($row['featured']);
        $row['is_sample'] = !empty($row['is_sample']);
        $row['has_unpublished_changes'] = $status === self::STATUS_PUBLISHED && ($pubHash === '' || $draftHash !== $pubHash);
        $row['placeholders'] = self::detectPlaceholders(array_merge($draft, ['slug' => $row['slug']]));
        return $row;
    }

    private function insertRevision(
        int $articleId,
        int $version,
        string $title,
        string $slug,
        string $status,
        string $dataJson,
        int $actorUserId,
        string $actorUsername,
        string $note
    ): void {
        $pdo = $this->db->pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO article_revisions (article_id, version, title, slug, status, data_json, user_id, username, note, created_at)
             VALUES (:aid, :ver, :title, :slug, :status, :dj, :uid, :uname, :note, :ts)'
        );
        $stmt->execute([
            ':aid' => $articleId,
            ':ver' => $version,
            ':title' => $title,
            ':slug' => $slug,
            ':status' => $status,
            ':dj' => $dataJson,
            ':uid' => $actorUserId ?: null,
            ':uname' => $actorUsername !== '' ? $actorUsername : 'system',
            ':note' => mb_substr($note, 0, 200, 'UTF-8'),
            ':ts' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);

        // Keep latest 20 revisions per article
        $prune = $pdo->prepare(
            'DELETE FROM article_revisions
             WHERE article_id = :aid
               AND id NOT IN (
                   SELECT id FROM article_revisions WHERE article_id = :aid2 ORDER BY id DESC LIMIT ' . self::MAX_REVISIONS_PER_ARTICLE . '
               )'
        );
        $prune->execute([':aid' => $articleId, ':aid2' => $articleId]);
    }

    private function seedDefaultCategories(): void
    {
        $pdo = $this->db->pdo();
        $defaults = [
            ['guide',   'راهنمای انتخاب',   'Selection Guides',       'راهنمای انتخاب',   1],
            ['service', 'نگهداری و سرویس',  'Maintenance & Service',  'نگهداری و سرویس',  2],
            ['safety',  'ایمنی',            'Safety',                 'ایمنی',            3],
        ];
        $stmt = $pdo->prepare(
            "INSERT OR IGNORE INTO categories (key, title_fa, title_en, meta_label_fa, sort_order, type) VALUES (?, ?, ?, ?, ?, 'article')"
        );
        foreach ($defaults as $d) {
            $stmt->execute($d);
        }
    }

    private function resolveMediaIdByFilename(string $filename): ?int
    {
        $clean = basename(trim($filename));
        if ($clean === '') {
            return null;
        }
        $stmt = $this->db->pdo()->prepare('SELECT id FROM media WHERE filename = :fn LIMIT 1');
        $stmt->execute([':fn' => $clean]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int) $id : null;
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
        return [$fallbackW > 0 ? $fallbackW : 1200, $fallbackH > 0 ? $fallbackH : 896];
    }

    private function normalizeSlug(string $raw): string
    {
        $s = strtolower(trim($raw));
        $s = preg_replace('/[^a-z0-9-]+/', '-', $s) ?? '';
        $s = preg_replace('/-+/', '-', $s) ?? '';
        return trim($s, '-');
    }

    private function guessProductKeyFromSlug(string $slug): string
    {
        foreach (['jack', 'glass', 'shutter', 'barrier', 'balcony', 'sectional', 'folding'] as $key) {
            if (str_contains($slug, $key)) {
                return $key;
            }
        }
        return '';
    }

    private function publicHrefToCanonical(string $href): string
    {
        $t = trim($href);
        $t = preg_replace('/^(.*?)(?:index)?\.html(?=[?#]|$)/', '$1', $t) ?? $t;
        if (str_starts_with($t, '../')) {
            return '/' . ltrim(substr($t, 3), '/');
        }
        if (str_starts_with($t, './')) {
            $rest = ltrim(substr($t, 2), '/');
            return $rest === '' ? '/' : '/articles/' . $rest;
        }
        return $t;
    }

    private function domInnerToEmMarked(?DOMNode $node): string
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

    private function domNodesToInlineMarkdown(?DOMNode $node): string
    {
        if (!$node) {
            return '';
        }
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                $out .= $child->nodeValue;
            } elseif ($child->nodeName === 'a' && $child instanceof DOMElement) {
                $href = $this->publicHrefToCanonical((string) $child->getAttribute('href'));
                $txt = trim(preg_replace('/\s+/u', ' ', (string) $child->textContent) ?? '');
                $out .= '[' . $txt . '](' . $href . ')';
            } elseif ($child->nodeName === 'strong' || $child->nodeName === 'b') {
                $out .= '**' . trim((string) $child->textContent) . '**';
            } elseif ($child->nodeName === 'em' || $child->nodeName === 'i') {
                $out .= '*' . trim((string) $child->textContent) . '*';
            } else {
                $out .= $this->domNodesToInlineMarkdown($child);
            }
        }
        return trim(preg_replace('/\s+/u', ' ', $out) ?? $out);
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
}
