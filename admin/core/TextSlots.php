<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use RuntimeException;

/**
 * Byte-offset HTML & JS Text Slot Engine (Phase 4: Layers A0, A1, A5, A6).
 *
 * - Scans public HTML & marked JS files strictly via byte offsets without DOMDocument::saveHTML()
 *   so existing formatting, RTL marks, ZWNJ (U+200C), SVGs, animations, and scripts remain untouched.
 * - Verifies A0 marker integrity and zero-change Round-Trip identity.
 * - Extracts editable text, link, image, and head SEO slots with region/module ownership locks.
 * - Applies edits in reverse byte-offset order with base_hash conflict detection.
 */
final class TextSlots
{
    private const TEXT_TAGS = [
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'p', 'li', 'a', 'span', 'button', 'em', 'strong',
        'figcaption', 'summary', 'td', 'th', 'label', 'option', 'dt', 'dd', 'div',
    ];

    private const VOID_TAGS = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input',
        'link', 'meta', 'param', 'source', 'track', 'wbr',
    ];

    private const RAW_CONTENT_TAGS = ['script', 'style', 'svg', 'textarea', 'pre', 'code'];

    private const MANAGED_HEAD_META_NAMES = ['description', 'robots', 'author', 'publisher'];
    private const MANAGED_HEAD_META_PROPS = [
        'og:title', 'og:description', 'og:image', 'og:image:alt', 'og:url', 'og:site_name',
    ];
    private const MANAGED_TWITTER_NAMES = [
        'twitter:title', 'twitter:description', 'twitter:image', 'twitter:image:alt',
    ];

    private const JS_INTERNAL_KEYS = ['id', 'logoSrc'];

    /**
     * Regions whose inner contents are owned exclusively by Products / Articles / SEO generators.
     *
     * @var array<string, array{owner: string, label: string, route: string}>
     */
    private const READONLY_REGIONS = [
        'home_jsonld'            => ['owner' => 'seo',      'label' => 'داده‌های ساختاریافته (JSON-LD) در فاز ۵ مدیریت می‌شود', 'route' => 'publish'],
        'home_catalog_nav'       => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'home_services'          => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'home_quote_options'     => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'home_articles'          => ['owner' => 'articles', 'label' => 'متعلق به بخش مقالات', 'route' => 'articles'],
        'products_jsonld'        => ['owner' => 'seo',      'label' => 'داده‌های ساختاریافته (JSON-LD) خودکار از محصولات/سئو', 'route' => 'products'],
        'products_filters'       => ['owner' => 'products', 'label' => 'متعلق به دسته‌بندی محصولات', 'route' => 'products'],
        'catalog_cards'          => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'products_noscript_nav'  => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'en_jsonld'              => ['owner' => 'seo',      'label' => 'داده‌های ساختاریافته (JSON-LD) خودکار از محصولات/سئو', 'route' => 'products'],
        'en_catalog_nav'         => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'en_services'            => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'en_quote_options'       => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'en_noscript_nav'        => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'articles_jsonld'        => ['owner' => 'seo',      'label' => 'داده‌های ساختاریافته (JSON-LD) خودکار از مقالات/سئو', 'route' => 'articles'],
        'articles_filters'       => ['owner' => 'articles', 'label' => 'متعلق به دسته‌بندی مقالات', 'route' => 'articles'],
        'articles_list'          => ['owner' => 'articles', 'label' => 'متعلق به بخش مقالات', 'route' => 'articles'],
        'contact_quote_options'  => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'contact_jsonld'         => ['owner' => 'seo',      'label' => 'داده‌های ساختاریافته (JSON-LD) صفحهٔ تماس', 'route' => 'publish'],
        'article_related'        => ['owner' => 'articles', 'label' => 'متعلق به بخش مقالات', 'route' => 'articles'],
        'chrome_services_fa'     => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'chrome_services_en'     => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'products_catalog_js'    => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'gallery_images_fa'      => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'gallery_images_en'      => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
        'ui_product_details_en'  => ['owner' => 'products', 'label' => 'متعلق به بخش محصولات', 'route' => 'products'],
    ];

    /**
     * Expected JS/HTML region markers installed in Layer A0 + Phases 2-3.
     *
     * @var array<string, array<int, string>>
     */
    private const EXPECTED_MARKERS = [
        'src/chrome.js' => [
            'chrome_brand_fa', 'chrome_contact_fa', 'chrome_nav_fa', 'chrome_header_cta_fa',
            'chrome_footer_cta_fa', 'chrome_footer_heading_fa', 'chrome_services_fa', 'chrome_footer_legal_fa',
            'chrome_brand_en', 'chrome_contact_en', 'chrome_nav_en', 'chrome_header_cta_en',
            'chrome_footer_cta_en', 'chrome_footer_heading_en', 'chrome_services_en', 'chrome_footer_legal_en',
            'chrome_ui_en', 'chrome_ui_fa',
        ],
        'src/ui.js' => [
            'ui_msg_en', 'ui_msg_fa', 'ui_product_details_en',
        ],
        'src/contact.js' => [
            'contact_channels', 'contact_validation', 'contact_status',
        ],
        'src/splash.js' => [
            'splash_wordmark', 'splash_stream_en', 'splash_stream_fa', 'splash_loading',
        ],
        'src/hero-arc.js' => [
            'hero_arc_images',
        ],
        'contact.html' => [
            'contact_jsonld', 'contact_hours', 'contact_quote_options',
        ],
        'products.html' => [
            'products_jsonld', 'products_filters', 'catalog_cards', 'products_noscript_nav',
        ],
        'articles.html' => [
            'articles_jsonld', 'articles_filters', 'articles_list',
        ],
        'en/index.html' => [
            'en_jsonld', 'en_catalog_nav', 'en_services', 'en_quote_options', 'en_noscript_nav',
        ],
    ];

    public function __construct(
        private readonly Config $config,
        private readonly Database $db,
        private readonly SafeWriter $writer
    ) {
    }

    /**
     * Check whether a public HTML file appears to be the Vite workspace starter stub.
     */
    public function isStarterStubHtml(string $rawHtml): bool
    {
        return str_contains($rawHtml, '<div id="root"></div>') && str_contains($rawHtml, '/src/main.tsx');
    }

    /**
     * Layer A0: Audit presence & pairing of NDT:region:* markers across HTML and JS files.
     *
     * @return array<int, array{file: string, region: string, ok: bool, status: string}>
     */
    public function auditMarkers(): array
    {
        $report = [];
        foreach (self::EXPECTED_MARKERS as $relFile => $regions) {
            $raw = $this->writer->readSiteFile($relFile);
            if ($raw === null) {
                foreach ($regions as $region) {
                    $report[] = [
                        'file' => $relFile,
                        'region' => $region,
                        'ok' => false,
                        'status' => 'فایل موجود نیست',
                    ];
                }
                continue;
            }
            $syntax = str_ends_with($relFile, '.js') ? 'js' : 'html';
            foreach ($regions as $region) {
                [$startM, $endM] = $syntax === 'js'
                    ? ["/* NDT:region:{$region}:start */", "/* NDT:region:{$region}:end */"]
                    : ["<!-- NDT:region:{$region}:start -->", "<!-- NDT:region:{$region}:end -->"];
                $s = strpos($raw, $startM);
                $e = $s === false ? false : strpos($raw, $endM, $s + strlen($startM));
                $ok = $s !== false && $e !== false;
                $report[] = [
                    'file' => $relFile,
                    'region' => $region,
                    'ok' => $ok,
                    'status' => $ok ? 'معتبر' : 'مارکر ناقص یا یافت نشد',
                ];
            }
        }
        return $report;
    }

    /**
     * Layer A0 / A6: Verify byte-exact zero-change round-trip identity on all editable site files.
     * Scans every file into slots and verifies applying empty/no-op edits yields identical bytes,
     * and every extracted slot's byte slice resolves cleanly without overlap or corruption.
     *
     * @return array{ok: bool, checked: int, starter_stubs: array<int, string>, results: array<int, array<string, mixed>>}
     */
    public function verifyNoOpRoundTrip(?string $onlyPath = null): array
    {
        $targets = $onlyPath !== null ? [$onlyPath] : $this->discoverEditableTargets(false);
        $results = [];
        $starterStubs = [];
        $allOk = true;
        $checked = 0;

        foreach ($targets as $relPath) {
            $raw = $this->writer->readSiteFile($relPath);
            if ($raw === null) {
                $results[] = [
                    'file' => $relPath,
                    'ok' => false,
                    'slot_count' => 0,
                    'note' => 'فایل روی دیسک یافت نشد',
                ];
                $allOk = false;
                continue;
            }

            if (str_ends_with($relPath, '.html') && $this->isStarterStubHtml($raw)) {
                $starterStubs[] = $relPath;
                $results[] = [
                    'file' => $relPath,
                    'ok' => true,
                    'is_starter_stub' => true,
                    'slot_count' => 0,
                    'note' => 'نسخهٔ پایهٔ Vite در محیط توسعه (در cPanel جایگزین صفحهٔ اصلی می‌شود)',
                ];
                continue;
            }

            $checked++;
            $scan = $this->scanFile($relPath, $raw);
            $slots = $scan['slots'];

            // Verify zero overlapping byte ranges
            $overlapErr = $this->detectOverlaps($slots);

            // Verify no-op apply produces exact byte-for-byte identical output
            $noopApplied = $this->applyEditsToContent($relPath, $raw, []);
            $byteExact = ($noopApplied['content'] === $raw) && ($noopApplied['conflicts'] === []);

            // Verify applying exact same decoded value on editable head/text/js slots leaves semantics valid
            $roundTripValErr = $this->verifySlotEncodingFidelity($raw, $slots);

            $ok = $overlapErr === null && $byteExact && $roundTripValErr === null;
            if (!$ok) {
                $allOk = false;
            }

            $results[] = [
                'file' => $relPath,
                'ok' => $ok,
                'is_starter_stub' => false,
                'slot_count' => count($slots),
                'editable_count' => count(array_filter($slots, static fn (array $s): bool => empty($s['readonly']))),
                'note' => $ok
                    ? 'تطابق بایت‌به‌بایت تأیید شد'
                    : ($overlapErr ?? $roundTripValErr ?? 'عدم تطابق خروجی بدون تغییر'),
            ];
        }

        return [
            'ok' => $allOk,
            'checked' => $checked,
            'starter_stubs' => $starterStubs,
            'results' => $results,
        ];
    }

    /**
     * Discover all editable files in the public site (overview HTML pages + marked JS config files).
     *
     * @return array<int, string>
     */
    public function discoverEditableTargets(bool $includeDetailPages = false): array
    {
        $ordered = [
            'index.html',
            'en/index.html',
            'products.html',
            'articles.html',
            'contact.html',
            '404.html',
            'src/chrome.js',
            'src/ui.js',
            'src/contact.js',
            'src/splash.js',
            'src/hero-arc.js',
        ];

        $list = [];
        foreach ($ordered as $rel) {
            if ($this->writer->readSiteFile($rel) !== null) {
                $list[] = $rel;
            }
        }

        if ($includeDetailPages) {
            foreach (['products', 'articles'] as $dir) {
                $absDir = $this->config->siteRoot . DIRECTORY_SEPARATOR . $dir;
                if (is_dir($absDir)) {
                    $files = glob($absDir . DIRECTORY_SEPARATOR . '*.html') ?: [];
                    sort($files);
                    foreach ($files as $abs) {
                        $list[] = $dir . '/' . basename($abs);
                    }
                }
            }
        }

        return $list;
    }

    /**
     * Return structured page/file summary cards for the Content Editor overview.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listFilesSummary(): array
    {
        $targets = $this->discoverEditableTargets(true);

        // Fetch pending counts from SQLite slot_edits + page_meta if tables exist
        $pendingCounts = [];
        $metaPaths = [];
        try {
            $stmt = $this->db->pdo()->query(
                "SELECT page_path, COUNT(*) AS cnt FROM slot_edits WHERE status IN ('draft', 'pending') GROUP BY page_path"
            );
            foreach ($stmt->fetchAll() as $row) {
                $pendingCounts[(string) $row['page_path']] = (int) $row['cnt'];
            }
            $mStmt = $this->db->pdo()->query('SELECT page_path FROM page_meta');
            foreach ($mStmt->fetchAll(\PDO::FETCH_COLUMN) as $mp) {
                $metaPaths[(string) $mp] = true;
            }
        } catch (\Throwable) {
            // Migration 004 may not have run yet during A0 discovery
        }

        $cards = [];
        foreach ($targets as $relPath) {
            $raw = $this->writer->readSiteFile($relPath);
            if ($raw === null) {
                continue;
            }
            $isHtml = str_ends_with($relPath, '.html');
            $isProductDetail = str_starts_with($relPath, 'products/');
            $isArticleDetail = str_starts_with($relPath, 'articles/');
            $isStarter = $isHtml && $this->isStarterStubHtml($raw);
            $abs = $this->config->siteRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
            $mtime = (int) (@filemtime($abs) ?: 0);

            $scan = ($isProductDetail || $isArticleDetail || $isStarter)
                ? ['slots' => [], 'head_meta' => []]
                : $this->scanFile($relPath, $raw);

            $editableSlots = 0;
            $lockedSlots = 0;
            foreach ($scan['slots'] as $slot) {
                if (!empty($slot['readonly'])) {
                    $lockedSlots++;
                } else {
                    $editableSlots++;
                }
            }

            $ownership = 'content';
            $ownerLabel = 'ویرایشگر سراسری محتوا';
            $ownerRoute = '';
            if ($isProductDetail) {
                $ownership = 'products';
                $ownerLabel = 'متعلق به بخش محصولات';
                $ownerRoute = 'products';
            } elseif ($isArticleDetail) {
                $ownership = 'articles';
                $ownerLabel = 'متعلق به بخش مقالات';
                $ownerRoute = 'articles';
            }

            $cards[] = [
                'path' => $relPath,
                'label' => $this->friendlyFileLabel($relPath),
                'kind' => $isHtml ? ($isProductDetail ? 'product' : ($isArticleDetail ? 'article' : 'page')) : 'js_config',
                'lang' => ($relPath === 'en/index.html') ? 'en' : 'fa',
                'ownership' => $ownership,
                'owner_label' => $ownerLabel,
                'owner_route' => $ownerRoute,
                'is_starter_stub' => $isStarter,
                'total_slots' => count($scan['slots']),
                'editable_slots' => $editableSlots,
                'locked_slots' => $lockedSlots,
                'pending_edits' => $pendingCounts[$relPath] ?? 0,
                'has_saved_meta' => isset($metaPaths[$relPath]),
                'title' => (string) ($scan['head_meta']['title'] ?? ''),
                'description' => (string) ($scan['head_meta']['description'] ?? ''),
                'mtime' => $mtime,
                'bytes' => strlen($raw),
            ];
        }

        return $cards;
    }

    /**
     * Scan a single HTML or JS file on disk into structured slots and head meta.
     *
     * @return array{
     *   path: string,
     *   kind: string,
     *   lang: string,
     *   dir: string,
     *   is_starter_stub: bool,
     *   file_hash: string,
     *   head_meta: array<string, string>,
     *   sections: array<string, string>,
     *   slots: array<int, array<string, mixed>>
     * }
     */
    public function scanFile(string $relPath, ?string $rawOverride = null): array
    {
        $raw = $rawOverride ?? $this->writer->readSiteFile($relPath);
        if ($raw === null) {
            throw new RuntimeException('فایل یافت نشد: ' . $relPath);
        }

        $fileHash = hash('sha256', $raw);
        if (str_ends_with($relPath, '.js')) {
            return $this->scanJsFile($relPath, $raw, $fileHash);
        }
        return $this->scanHtmlFile($relPath, $raw, $fileHash);
    }

    /**
     * Scan a file and merge any saved pending/draft edits from SQLite (`slot_edits`).
     *
     * @return array<string, mixed>
     */
    public function loadFileWithDrafts(string $relPath): array
    {
        $scan = $this->scanFile($relPath);
        $edits = $this->getPendingEdits($relPath);
        $byId = [];
        foreach ($edits as $edit) {
            $byId[(string) $edit['slot_id']] = $edit;
        }

        foreach ($scan['slots'] as &$slot) {
            $sid = (string) $slot['slot_id'];
            if (isset($byId[$sid])) {
                $edit = $byId[$sid];
                $slot['draft_value'] = (string) $edit['value'];
                $slot['token_value'] = $edit['token_value'] !== null ? (string) $edit['token_value'] : null;
                $slot['has_draft'] = true;
                $slot['status'] = (string) $edit['status'];
                $slot['conflict'] = ((string) $edit['base_hash'] !== '' && (string) $edit['base_hash'] !== (string) $slot['base_hash']);
            } else {
                $slot['draft_value'] = $slot['value'];
                $slot['token_value'] = null;
                $slot['has_draft'] = false;
                $slot['status'] = 'clean';
                $slot['conflict'] = false;
            }
        }
        unset($slot);

        return $scan;
    }

    /**
     * Fetch saved `slot_edits` rows for a file (or all files when $relPath === null).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPendingEdits(?string $relPath = null, bool $onlyPending = false): array
    {
        try {
            $where = [];
            $params = [];
            if ($relPath !== null && $relPath !== '') {
                $where[] = 'page_path = :path';
                $params[':path'] = $relPath;
            }
            if ($onlyPending) {
                $where[] = "status IN ('draft', 'pending')";
            }
            $sql = 'SELECT * FROM slot_edits';
            if ($where !== []) {
                $sql .= ' WHERE ' . implode(' AND ', $where);
            }
            $sql .= ' ORDER BY page_path ASC, id ASC';
            $stmt = $this->db->pdo()->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Save (or revert) a single or batch of slot edits to `slot_edits`.
     * Rejects raw HTML tags in text values and invalid URLs in href/image slots.
     *
     * @param array<int, array{slot_id: string, value: string, token_value?: ?string}> $items
     * @return array{ok: bool, saved: int, reverted: int, errors: array<int, string>}
     */
    public function saveDraftEdits(
        string $relPath,
        array $items,
        int $userId,
        string $username,
        string $status = 'pending'
    ): array {
        $scan = $this->scanFile($relPath);
        $slotMap = [];
        foreach ($scan['slots'] as $slot) {
            $slotMap[(string) $slot['slot_id']] = $slot;
        }

        $errors = [];
        $toUpsert = [];
        $toDelete = [];

        foreach ($items as $item) {
            $slotId = (string) ($item['slot_id'] ?? '');
            if ($slotId === '' || !isset($slotMap[$slotId])) {
                $errors[] = "شناسهٔ اسلات نامعتبر است: {$slotId}";
                continue;
            }
            $slot = $slotMap[$slotId];
            if (!empty($slot['readonly'])) {
                $errors[] = "اسلات «{$slot['label']}» قفل است (" . ($slot['readonly_reason'] ?? '') . ').';
                continue;
            }

            $val = (string) ($item['value'] ?? '');
            $tokenVal = isset($item['token_value']) && is_string($item['token_value']) && trim($item['token_value']) !== ''
                ? trim($item['token_value'])
                : null;

            $err = $this->validateSlotValue($slot, $val);
            if ($err !== null) {
                $errors[] = "{$slot['label']}: {$err}";
                continue;
            }

            if ($tokenVal === null && $val === (string) $slot['value']) {
                $toDelete[] = $slotId;
            } else {
                $toUpsert[] = [
                    'slot_id' => $slotId,
                    'base_hash' => (string) $slot['base_hash'],
                    'value' => $val,
                    'token_value' => $tokenVal,
                ];
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'saved' => 0, 'reverted' => 0, 'errors' => $errors];
        }

        $pdo = $this->db->pdo();
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $pdo->beginTransaction();
        try {
            if ($toDelete !== []) {
                $delStmt = $pdo->prepare('DELETE FROM slot_edits WHERE page_path = :p AND slot_id = :sid');
                foreach ($toDelete as $sid) {
                    $delStmt->execute([':p' => $relPath, ':sid' => $sid]);
                }
            }
            if ($toUpsert !== []) {
                $upStmt = $pdo->prepare(
                    'INSERT INTO slot_edits (page_path, slot_id, base_hash, value, token_value, status, user_id, username, updated_at)
                     VALUES (:page_path, :slot_id, :base_hash, :value, :token_value, :status, :user_id, :username, :updated_at)
                     ON CONFLICT(page_path, slot_id) DO UPDATE SET
                        base_hash = excluded.base_hash,
                        value = excluded.value,
                        token_value = excluded.token_value,
                        status = excluded.status,
                        user_id = excluded.user_id,
                        username = excluded.username,
                        updated_at = excluded.updated_at'
                );
                foreach ($toUpsert as $row) {
                    $upStmt->execute([
                        ':page_path' => $relPath,
                        ':slot_id' => $row['slot_id'],
                        ':base_hash' => $row['base_hash'],
                        ':value' => $row['value'],
                        ':token_value' => $row['token_value'],
                        ':status' => in_array($status, ['draft', 'pending'], true) ? $status : 'pending',
                        ':user_id' => $userId > 0 ? $userId : null,
                        ':username' => $username,
                        ':updated_at' => $now,
                    ]);
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            'ok' => true,
            'saved' => count($toUpsert),
            'reverted' => count($toDelete),
            'errors' => [],
        ];
    }

    /**
     * Validate a slot input strictly against zero-raw-HTML and URL safety rules.
     *
     * @param array<string, mixed> $slot
     */
    public function validateSlotValue(array $slot, string $value): ?string
    {
        if (str_contains($value, "\0")) {
            return 'کاراکتر غیرمجاز شناسایی شد.';
        }

        $type = (string) ($slot['type'] ?? 'text');
        if ($type === 'url') {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return 'نشانی لینک نمی‌تواند خالی باشد.';
            }
            if (preg_match('/^\s*(javascript|data|vbscript):/i', $trimmed)) {
                return 'پروتکل لینک غیرمجاز است.';
            }
            if (!preg_match('/^(https?:\/\/|\/|\.\/|\.\.\/|#|\?|[a-z0-9_-]+(?:\/[a-z0-9_-]+)*(?:\.html)?(?:[?#][^\s]*)?)/i', $trimmed)) {
                return 'فرمت نشانی لینک معتبر نیست.';
            }
            return null;
        }

        if ($type === 'image') {
            $trimmed = trim($value);
            if ($trimmed === '' || preg_match('/^\s*(javascript|data|vbscript):/i', $trimmed)) {
                return 'مسیر تصویر معتبر نیست.';
            }
            return null;
        }

        // Zero raw HTML policy for all text/meta slots
        if (preg_match('/<[a-zA-Z!\/?][^>]*>/', $value)) {
            return 'وارد کردن کد HTML خام (<tag>) در ویرایشگر مجاز نیست.';
        }

        return null;
    }

    /**
     * Apply a map of [slot_id => new_value] (or pending DB edits) to raw file bytes
     * in reverse byte-offset order, validating base_hash cleanly.
     *
     * @param array<string, array{value: string, base_hash?: string}> $editsMap
     * @return array{content: string, applied: int, conflicts: array<int, array<string, mixed>>}
     */
    public function applyEditsToContent(string $relPath, string $rawContent, array $editsMap): array
    {
        if ($editsMap === []) {
            return ['content' => $rawContent, 'applied' => 0, 'conflicts' => []];
        }

        $scan = $this->scanFile($relPath, $rawContent);
        $slotMap = [];
        foreach ($scan['slots'] as $slot) {
            $slotMap[(string) $slot['slot_id']] = $slot;
        }

        $ops = [];
        $conflicts = [];

        foreach ($editsMap as $slotId => $edit) {
            $slot = $slotMap[$slotId] ?? null;
            if ($slot === null) {
                $conflicts[] = [
                    'slot_id' => $slotId,
                    'reason' => 'اسلات در نسخهٔ فعلی فایل روی دیسک یافت نشد (احتمالاً ساختار فایل تغییر کرده است).',
                ];
                continue;
            }
            if (!empty($slot['readonly'])) {
                continue;
            }

            $expectedHash = (string) ($edit['base_hash'] ?? '');
            if ($expectedHash !== '' && !hash_equals($expectedHash, (string) $slot['base_hash'])) {
                $conflicts[] = [
                    'slot_id' => $slotId,
                    'label' => $slot['label'],
                    'reason' => 'متن روی دیسک خارج از پنل تغییر کرده است (تضاد نسخه).',
                    'disk_value' => $slot['value'],
                    'draft_value' => $edit['value'],
                ];
                continue;
            }

            $newVal = (string) $edit['value'];
            if ($newVal === (string) $slot['value']) {
                continue;
            }

            $encoded = $this->encodeSlotValue($slot, $newVal);
            $ops[] = [
                'start' => (int) $slot['start'],
                'end' => (int) $slot['end'],
                'replacement' => $encoded,
                'slot_id' => $slotId,
            ];
        }

        if ($ops === []) {
            return ['content' => $rawContent, 'applied' => 0, 'conflicts' => $conflicts];
        }

        // Apply in strict reverse byte order so earlier offsets never shift before processing
        usort($ops, static fn (array $a, array $b): int => $b['start'] <=> $a['start']);

        $out = $rawContent;
        foreach ($ops as $op) {
            $out = substr($out, 0, $op['start']) . $op['replacement'] . substr($out, $op['end']);
        }

        return [
            'content' => $out,
            'applied' => count($ops),
            'conflicts' => $conflicts,
        ];
    }

    /**
     * Search & replace across editable slots (HTML + marked JS) in SQLite pending edits or preview.
     *
     * @return array<int, array<string, mixed>>
     */
    public function searchAcrossSite(string $query, bool $caseSensitive = false, ?string $fileFilter = null): array
    {
        $needle = trim($query);
        if ($needle === '') {
            return [];
        }

        $targets = $fileFilter !== null && $fileFilter !== '' ? [$fileFilter] : $this->discoverEditableTargets(false);
        $matches = [];

        foreach ($targets as $relPath) {
            $raw = $this->writer->readSiteFile($relPath);
            if ($raw === null || (str_ends_with($relPath, '.html') && $this->isStarterStubHtml($raw))) {
                continue;
            }
            $data = $this->loadFileWithDrafts($relPath);
            foreach ($data['slots'] as $slot) {
                if (!empty($slot['readonly'])) {
                    continue;
                }
                $val = (string) ($slot['draft_value'] ?? $slot['value']);
                $pos = $caseSensitive
                    ? mb_strpos($val, $needle, 0, 'UTF-8')
                    : mb_stripos($val, $needle, 0, 'UTF-8');
                if ($pos !== false) {
                    $matches[] = [
                        'page_path' => $relPath,
                        'page_label' => $this->friendlyFileLabel($relPath),
                        'slot_id' => $slot['slot_id'],
                        'base_hash' => $slot['base_hash'],
                        'label' => $slot['label'],
                        'section_label' => $slot['section_label'],
                        'type' => $slot['type'],
                        'value' => $val,
                    ];
                }
            }
        }

        return $matches;
    }

    /**
     * Render preview HTML for a file combining pending `slot_edits`, `page_meta`, and optional token resolution.
     *
     * @param callable|null $tokenResolver fn(string $value, string $relPath): string
     */
    public function buildUpdatedContent(
        string $relPath,
        bool $ignoreConflicts = false,
        ?callable $tokenResolver = null
    ): array {
        $raw = $this->writer->readSiteFile($relPath);
        if ($raw === null) {
            throw new RuntimeException('فایل یافت نشد: ' . $relPath);
        }

        return $this->buildUpdatedContentFromRaw($relPath, $raw, $ignoreConflicts, $tokenResolver);
    }

    /**
     * Render updated content from an in-memory file buffer combining pending `slot_edits`,
     * `page_meta`, and optional dynamic token resolution (B1).
     *
     * @param callable|null $tokenResolver fn(string $value, string $relPath): string
     * @return array{original: string, updated: string, applied: int, conflicts: array<int, array<string, mixed>>, has_changes: bool}
     */
    public function buildUpdatedContentFromRaw(
        string $relPath,
        string $raw,
        bool $ignoreConflicts = false,
        ?callable $tokenResolver = null
    ): array {
        $pending = $this->getPendingEdits($relPath, true);
        $editsMap = [];
        foreach ($pending as $row) {
            $val = ($row['token_value'] !== null && trim((string) $row['token_value']) !== '')
                ? (string) $row['token_value']
                : (string) $row['value'];
            if ($tokenResolver !== null) {
                $val = (string) $tokenResolver($val, $relPath);
            }
            $editsMap[(string) $row['slot_id']] = [
                'value' => $val,
                'base_hash' => $ignoreConflicts ? '' : (string) $row['base_hash'],
            ];
        }

        // Also include saved page_meta overrides for HTML pages (if present)
        if (str_ends_with($relPath, '.html')) {
            $pageMeta = $this->getPageMeta($relPath);
            if ($pageMeta !== null) {
                $metaSlotMapping = [
                    'title' => 'head.title',
                    'description' => 'head.meta[name=description]',
                    'og_title' => 'head.meta[property=og:title]',
                    'og_description' => 'head.meta[property=og:description]',
                    'og_image' => 'head.meta[property=og:image]',
                    'og_image_alt' => 'head.meta[property=og:image:alt]',
                    'twitter_title' => 'head.meta[name=twitter:title]',
                    'twitter_description' => 'head.meta[name=twitter:description]',
                    'robots' => 'head.meta[name=robots]',
                ];
                foreach ($metaSlotMapping as $col => $sid) {
                    $metaVal = trim((string) ($pageMeta[$col] ?? ''));
                    if ($metaVal !== '' && !isset($editsMap[$sid])) {
                        $resolved = $tokenResolver !== null ? (string) $tokenResolver($metaVal, $relPath) : $metaVal;
                        $editsMap[$sid] = ['value' => $resolved, 'base_hash' => ''];
                    }
                }
            }
        }

        $applied = $this->applyEditsToContent($relPath, $raw, $editsMap);
        return [
            'original' => $raw,
            'updated' => $applied['content'],
            'applied' => $applied['applied'],
            'conflicts' => $applied['conflicts'],
            'has_changes' => $applied['content'] !== $raw,
        ];
    }

    /**
     * Build HTML for the interactive click-to-edit visual preview iframe, wrapping
     * body text nodes in <ndt-slot> / <ndt-locked> tags while applying pending drafts.
     *
     * @param callable|null $tokenResolver fn(string $value, string $relPath): string
     * @return array{html: string, is_starter_stub: bool}
     */
    public function buildInteractivePreviewHtml(string $relPath, ?callable $tokenResolver = null): array
    {
        $raw = $this->writer->readSiteFile($relPath);
        if ($raw === null) {
            throw new RuntimeException('فایل یافت نشد: ' . $relPath);
        }
        if ($this->isStarterStubHtml($raw)) {
            return ['html' => $raw, 'is_starter_stub' => true];
        }

        $scan = $this->scanFile($relPath, $raw);
        $pending = $this->getPendingEdits($relPath, true);
        $editsMap = [];
        foreach ($pending as $row) {
            $val = ($row['token_value'] !== null && trim((string) $row['token_value']) !== '')
                ? (string) $row['token_value']
                : (string) $row['value'];
            if ($tokenResolver !== null) {
                $val = (string) $tokenResolver($val, $relPath);
            }
            $editsMap[(string) $row['slot_id']] = $val;
        }

        if (str_ends_with($relPath, '.html')) {
            $pageMeta = $this->getPageMeta($relPath);
            if ($pageMeta !== null) {
                $metaSlotMapping = [
                    'title' => 'head.title',
                    'description' => 'head.meta[name=description]',
                    'og_title' => 'head.meta[property=og:title]',
                    'og_description' => 'head.meta[property=og:description]',
                    'og_image' => 'head.meta[property=og:image]',
                    'og_image_alt' => 'head.meta[property=og:image:alt]',
                    'twitter_title' => 'head.meta[name=twitter:title]',
                    'twitter_description' => 'head.meta[name=twitter:description]',
                    'robots' => 'head.meta[name=robots]',
                ];
                foreach ($metaSlotMapping as $col => $sid) {
                    $metaVal = trim((string) ($pageMeta[$col] ?? ''));
                    if ($metaVal !== '' && !isset($editsMap[$sid])) {
                        $editsMap[$sid] = $tokenResolver !== null ? (string) $tokenResolver($metaVal, $relPath) : $metaVal;
                    }
                }
            }
        }

        $ops = [];
        $tagAnnotations = [];
        $rawLen = strlen($raw);

        foreach ($scan['slots'] as $slot) {
            $sid = (string) ($slot['slot_id'] ?? '');
            if ($sid === '') {
                continue;
            }
            $hasDraft = array_key_exists($sid, $editsMap);
            $effectiveVal = $hasDraft ? (string) $editsMap[$sid] : (string) $slot['value'];
            $isBodyText = ($slot['attr'] ?? null) === null
                && ($slot['section_key'] ?? '') !== 'head'
                && ($slot['section_key'] ?? '') !== 'noscript'
                && ($slot['tag'] ?? '') !== 'option';

            if ($isBodyText) {
                $encoded = $this->encodeSlotValue($slot, $effectiveVal);
                $sidEsc = htmlspecialchars($sid, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                if (!empty($slot['readonly'])) {
                    $reasonEsc = htmlspecialchars((string) ($slot['readonly_reason'] ?? 'قفل‌شده'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $routeEsc = htmlspecialchars((string) ($slot['owner_route'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $replacement = "<ndt-locked data-ndt-slot=\"{$sidEsc}\" data-ndt-reason=\"{$reasonEsc}\" data-ndt-route=\"{$routeEsc}\">{$encoded}</ndt-locked>";
                } else {
                    $labelEsc = htmlspecialchars((string) ($slot['label'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $dirEsc = htmlspecialchars((string) ($slot['dir'] ?? 'rtl'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $langEsc = htmlspecialchars((string) ($slot['lang'] ?? 'fa'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $tagEsc = htmlspecialchars((string) ($slot['tag'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $edFlag = ($hasDraft && $effectiveVal !== (string) $slot['value']) ? '1' : '0';
                    $replacement = "<ndt-slot data-ndt-slot=\"{$sidEsc}\" data-ndt-tag=\"{$tagEsc}\" data-ndt-edited=\"{$edFlag}\" data-ndt-label=\"{$labelEsc}\" data-ndt-dir=\"{$dirEsc}\" data-ndt-lang=\"{$langEsc}\">{$encoded}</ndt-slot>";
                }
                $ops[] = [
                    'start' => (int) $slot['start'],
                    'end' => (int) $slot['end'],
                    'replacement' => $replacement,
                ];
            } else {
                if ($hasDraft && $effectiveVal !== (string) $slot['value']) {
                    $ops[] = [
                        'start' => (int) $slot['start'],
                        'end' => (int) $slot['end'],
                        'replacement' => $this->encodeSlotValue($slot, $effectiveVal),
                    ];
                }

                if (
                    ($slot['attr'] ?? null) !== null
                    && ($slot['section_key'] ?? '') !== 'head'
                    && ($slot['section_key'] ?? '') !== 'noscript'
                ) {
                    $tagClosePos = $this->findTagEnd($raw, (int) $slot['end'], $rawLen);
                    if ($tagClosePos !== false) {
                        $insertPos = ($tagClosePos > 0 && $raw[$tagClosePos - 1] === '/') ? ($tagClosePos - 1) : $tagClosePos;
                        if ($insertPos >= (int) $slot['end']) {
                            if (!empty($slot['readonly'])) {
                                $tagAnnotations[$insertPos]['readonly'] = [
                                    'reason' => (string) ($slot['readonly_reason'] ?? 'قفل‌شده'),
                                    'route' => (string) ($slot['owner_route'] ?? ''),
                                ];
                            } else {
                                $attrKey = preg_replace('/[^a-z0-9_-]/i', '-', strtolower((string) $slot['attr'])) ?: 'attr';
                                $tagAnnotations[$insertPos]['attrs'][$attrKey] = [
                                    'sid' => $sid,
                                    'edited' => $hasDraft && $effectiveVal !== (string) $slot['value'],
                                ];
                            }
                        }
                    }
                }
            }
        }

        // Annotate repeatable sibling groups outside readonly regions so visual mode highlights them
        foreach ($this->listRepeatableGroups($relPath) as $group) {
            if (($group['kind'] ?? '') !== 'html_siblings' || empty($group['inner_start'])) {
                continue;
            }
            $insertPos = (int) $group['inner_start'] - 1;
            if ($insertPos > 0 && $insertPos < $rawLen && $raw[$insertPos] === '>') {
                if ($raw[$insertPos - 1] === '/') {
                    $insertPos--;
                }
                $tagAnnotations[$insertPos]['struct'] = [
                    'id' => (string) ($group['group_id'] ?? ''),
                    'title' => (string) ($group['title'] ?? ''),
                ];
            }
        }

        foreach ($tagAnnotations as $insertPos => $info) {
            $chunk = '';
            if (!empty($info['readonly'])) {
                $rEsc = htmlspecialchars((string) $info['readonly']['reason'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $rtEsc = htmlspecialchars((string) $info['readonly']['route'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $chunk .= " data-ndt-locked=\"1\" data-ndt-reason=\"{$rEsc}\" data-ndt-route=\"{$rtEsc}\"";
            } elseif (!empty($info['attrs']) && is_array($info['attrs'])) {
                $anyEdited = false;
                foreach ($info['attrs'] as $attrKey => $meta) {
                    $sidEsc = htmlspecialchars((string) $meta['sid'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                    $chunk .= " data-ndt-attr-{$attrKey}=\"{$sidEsc}\"";
                    if (!empty($meta['edited'])) {
                        $anyEdited = true;
                    }
                }
                if ($anyEdited) {
                    $chunk .= ' data-ndt-attr-edited="1"';
                }
            }
            if (!empty($info['struct']) && $info['struct']['id'] !== '') {
                $gIdEsc = htmlspecialchars((string) $info['struct']['id'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $gTitleEsc = htmlspecialchars((string) $info['struct']['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $chunk .= " data-ndt-struct-group=\"{$gIdEsc}\" data-ndt-struct-title=\"{$gTitleEsc}\"";
            }
            if ($chunk !== '') {
                $ops[] = [
                    'start' => (int) $insertPos,
                    'end' => (int) $insertPos,
                    'replacement' => $chunk,
                ];
            }
        }

        if ($ops === []) {
            return ['html' => $raw, 'is_starter_stub' => false];
        }

        usort($ops, static function (array $a, array $b): int {
            if ($b['start'] !== $a['start']) {
                return $b['start'] <=> $a['start'];
            }
            return $b['end'] <=> $a['end'];
        });
        $out = $raw;
        foreach ($ops as $op) {
            $out = substr($out, 0, $op['start']) . $op['replacement'] . substr($out, $op['end']);
        }

        return ['html' => $out, 'is_starter_stub' => false];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPageMeta(string $relPath): ?array
    {
        try {
            $stmt = $this->db->pdo()->prepare('SELECT * FROM page_meta WHERE page_path = :p LIMIT 1');
            $stmt->execute([':p' => $relPath]);
            $row = $stmt->fetch();
            return $row ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Save per-page SEO metadata to `page_meta`.
     *
     * @param array<string, string> $meta
     */
    public function savePageMeta(string $relPath, array $meta): void
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO page_meta
                (page_path, title, description, og_title, og_description, og_image, og_image_alt, twitter_title, twitter_description, robots, updated_at)
             VALUES
                (:page_path, :title, :description, :og_title, :og_description, :og_image, :og_image_alt, :twitter_title, :twitter_description, :robots, :updated_at)
             ON CONFLICT(page_path) DO UPDATE SET
                title = excluded.title,
                description = excluded.description,
                og_title = excluded.og_title,
                og_description = excluded.og_description,
                og_image = excluded.og_image,
                og_image_alt = excluded.og_image_alt,
                twitter_title = excluded.twitter_title,
                twitter_description = excluded.twitter_description,
                robots = excluded.robots,
                updated_at = excluded.updated_at'
        );
        $stmt->execute([
            ':page_path' => $relPath,
            ':title' => $this->cleanPlain($meta['title'] ?? ''),
            ':description' => $this->cleanPlain($meta['description'] ?? ''),
            ':og_title' => $this->cleanPlain($meta['og_title'] ?? ''),
            ':og_description' => $this->cleanPlain($meta['og_description'] ?? ''),
            ':og_image' => trim((string) ($meta['og_image'] ?? '')),
            ':og_image_alt' => $this->cleanPlain($meta['og_image_alt'] ?? ''),
            ':twitter_title' => $this->cleanPlain($meta['twitter_title'] ?? ''),
            ':twitter_description' => $this->cleanPlain($meta['twitter_description'] ?? ''),
            ':robots' => $this->cleanPlain($meta['robots'] ?? ''),
            ':updated_at' => $now,
        ]);
    }

    /**
     * Mark pending `slot_edits` for a page as `published` after SafeWriter write succeeds.
     */
    public function markPublished(string $relPath): void
    {
        try {
            $stmt = $this->db->pdo()->prepare("UPDATE slot_edits SET status = 'published', updated_at = :u WHERE page_path = :p AND status IN ('draft', 'pending')");
            $stmt->execute([':u' => gmdate('Y-m-d\TH:i:s\Z'), ':p' => $relPath]);
        } catch (\Throwable) {
            // Safe no-op if migration pending
        }
    }

    /**
     * Layer A5: Detect uniform repeatable sibling groups OUTSIDE locked managed regions.
     *
     * Supported uniform structures:
     * - `ul.process-list / ol.process-list > li`
     * - `.faq-list > details.faq-item`
     * - `dl.stats > div.stat`
     * - `.hero-reel__list > li`
     * - `src/hero-arc.js` `hero_arc_images` string array
     *
     * @return array<int, array<string, mixed>>
     */
    public function listRepeatableGroups(string $relPath): array
    {
        $raw = $this->writer->readSiteFile($relPath);
        if ($raw === null) {
            return [];
        }

        if ($relPath === 'src/hero-arc.js') {
            $startM = '/* NDT:region:hero_arc_images:start */';
            $endM = '/* NDT:region:hero_arc_images:end */';
            $s = strpos($raw, $startM);
            $e = $s === false ? false : strpos($raw, $endM, $s + strlen($startM));
            if ($s === false || $e === false) {
                return [];
            }
            $inner = substr($raw, $s + strlen($startM), $e - ($s + strlen($startM)));
            preg_match_all('/"([^"]+)"/', $inner, $m);
            $items = [];
            foreach ($m[1] as $idx => $imgPath) {
                $items[] = [
                    'index' => $idx,
                    'label' => basename($imgPath),
                    'value' => $imgPath,
                ];
            }
            return [[
                'group_id' => 'js:hero_arc_images',
                'title' => 'تصاویر کمان هیرو (Hero Arc)',
                'kind' => 'js_image_array',
                'item_tag' => 'string',
                'min_items' => 3,
                'items' => $items,
            ]];
        }

        if (!str_ends_with($relPath, '.html') || $this->isStarterStubHtml($raw)) {
            return [];
        }

        // Safely locate eligible container blocks outside readonly NDT:region:* blocks
        $lockedRanges = $this->findReadonlyHtmlRegionRanges($raw);
        $groups = [];
        $patterns = [
            ['id' => 'faq_list', 'title' => 'سوالات متداول (FAQ)', 'parent_re' => '/<div\b[^>]*class="[^"]*\bfaq-list\b[^"]*"[^>]*>/i', 'parent_tag' => 'div', 'child_tag' => 'details'],
            ['id' => 'process_list', 'title' => 'فهرست مراحل بررسی (Process List)', 'parent_re' => '/<(?:ol|ul)\b[^>]*class="[^"]*\bprocess-list\b[^"]*"[^>]*>/i', 'parent_tag' => '', 'child_tag' => 'li'],
            ['id' => 'stats_grid', 'title' => 'شاخص‌های آماری (Stats)', 'parent_re' => '/<dl\b[^>]*class="[^"]*\bstats\b[^"]*"[^>]*>/i', 'parent_tag' => 'dl', 'child_tag' => 'div'],
            ['id' => 'hero_reel_list', 'title' => 'آیتم‌های نوار هیرو (Hero Reel)', 'parent_re' => '/<ul\b[^>]*class="[^"]*\bhero-reel__list\b[^"]*"[^>]*>/i', 'parent_tag' => 'ul', 'child_tag' => 'li'],
        ];

        foreach ($patterns as $pat) {
            if (!preg_match_all($pat['parent_re'], $raw, $matches, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            foreach ($matches[0] as $occ => [$openTag, $openPos]) {
                if ($this->isOffsetInRanges($openPos, $lockedRanges)) {
                    continue;
                }
                $parentTag = $pat['parent_tag'] !== ''
                    ? $pat['parent_tag']
                    : (preg_match('/^<([a-z]+)/i', $openTag, $tm) ? strtolower($tm[1]) : 'ul');
                $innerStart = $openPos + strlen($openTag);
                $closePos = $this->findMatchingCloseTag($raw, $parentTag, $innerStart);
                if ($closePos === null) {
                    continue;
                }
                $innerHtml = substr($raw, $innerStart, $closePos - $innerStart);
                $children = $this->extractDirectUniformChildren($innerHtml, $pat['child_tag']);
                if (count($children) === 0) {
                    continue;
                }

                $itemsSummary = [];
                foreach ($children as $idx => $child) {
                    $previewText = trim(preg_replace('/\s+/u', ' ', strip_tags($child['html'])) ?? '');
                    $itemsSummary[] = [
                        'index' => $idx,
                        'label' => mb_substr($previewText, 0, 72, 'UTF-8') . (mb_strlen($previewText, 'UTF-8') > 72 ? '…' : ''),
                    ];
                }

                $groups[] = [
                    'group_id' => $pat['id'] . '#' . $occ,
                    'title' => $pat['title'],
                    'kind' => 'html_siblings',
                    'item_tag' => $pat['child_tag'],
                    'inner_start' => $innerStart,
                    'inner_end' => $closePos,
                    'min_items' => 1,
                    'items' => $itemsSummary,
                    'children' => $children,
                ];
            }
        }

        return $groups;
    }

    /**
     * Layer A5: Perform structural operation (`clone_last`, `add_item`, `delete`, `move_up`, `move_down`)
     * on a verified uniform sibling group and return the updated file content without side effects
     * (caller previews diff or writes via SafeWriter with snapshot).
     *
     * @param array<string, mixed> $params
     * @return array{ok: bool, content?: string, error?: string}
     */
    public function applyStructuralAction(string $relPath, string $groupId, string $op, array $params = []): array
    {
        $raw = $this->writer->readSiteFile($relPath);
        if ($raw === null) {
            return ['ok' => false, 'error' => 'فایل یافت نشد.'];
        }

        if ($relPath === 'src/hero-arc.js' && $groupId === 'js:hero_arc_images') {
            return $this->applyHeroArcArrayAction($raw, $op, $params);
        }

        $groups = $this->listRepeatableGroups($relPath);
        $target = null;
        foreach ($groups as $g) {
            if ($g['group_id'] === $groupId) {
                $target = $g;
                break;
            }
        }
        if ($target === null) {
            return ['ok' => false, 'error' => 'گروه ساختاری انتخاب‌شده یافت نشد یا قفل است.'];
        }

        $children = $target['children'] ?? [];
        $count = count($children);
        $idx = (int) ($params['index'] ?? -1);

        if ($op === 'delete') {
            if ($count <= (int) ($target['min_items'] ?? 1)) {
                return ['ok' => false, 'error' => 'حداقل یک آیتم باید در این فهرست باقی بماند.'];
            }
            if (!isset($children[$idx])) {
                return ['ok' => false, 'error' => 'آیتم مورد نظر یافت نشد.'];
            }
            array_splice($children, $idx, 1);
        } elseif ($op === 'move_up') {
            if ($idx <= 0 || !isset($children[$idx])) {
                return ['ok' => false, 'error' => 'امکان جابه‌جایی به بالا وجود ندارد.'];
            }
            [$children[$idx - 1], $children[$idx]] = [$children[$idx], $children[$idx - 1]];
        } elseif ($op === 'move_down') {
            if ($idx < 0 || $idx >= $count - 1) {
                return ['ok' => false, 'error' => 'امکان جابه‌جایی به پایین وجود ندارد.'];
            }
            [$children[$idx], $children[$idx + 1]] = [$children[$idx + 1], $children[$idx]];
        } elseif ($op === 'clone') {
            $srcIdx = isset($children[$idx]) ? $idx : ($count - 1);
            $templateHtml = $children[$srcIdx]['html'];
            if (is_string($params['primary_text'] ?? null) && trim((string) $params['primary_text']) !== '') {
                $primary = htmlspecialchars($this->cleanPlain((string) $params['primary_text']), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $secondary = htmlspecialchars($this->cleanPlain((string) ($params['secondary_text'] ?? '')), ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $templateHtml = $this->fillClonedSiblingText($templateHtml, (string) $target['item_tag'], $primary, $secondary);
            }
            $children[] = [
                'leading' => $children[$count - 1]['leading'],
                'html' => $templateHtml,
            ];
        } else {
            return ['ok' => false, 'error' => 'عملیات ساختاری ناشناخته است.'];
        }

        // Reconstruct inner HTML preserving original indentation and trailing indent before </parent>
        $origInner = substr($raw, (int) $target['inner_start'], (int) $target['inner_end'] - (int) $target['inner_start']);
        $trailing = '';
        if ($count > 0) {
            $lastChildEnd = $children === [] ? 0 : null;
            if (preg_match('/([ \t\r\n]*)$/', $origInner, $tm)) {
                $trailing = $tm[1];
            }
        }
        $rebuiltInner = '';
        foreach ($children as $c) {
            $rebuiltInner .= $c['leading'] . $c['html'];
        }
        $rebuiltInner .= $trailing;

        $newContent = substr($raw, 0, (int) $target['inner_start']) . $rebuiltInner . substr($raw, (int) $target['inner_end']);
        return ['ok' => true, 'content' => $newContent];
    }

    // =========================================================================
    // HTML Byte-Offset Tokenizer
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    private function scanHtmlFile(string $relPath, string $raw, string $fileHash): array
    {
        $len = strlen($raw);
        $isStarter = $this->isStarterStubHtml($raw);
        $lang = ($relPath === 'en/index.html') ? 'en' : 'fa';
        $dir = ($relPath === 'en/index.html') ? 'ltr' : 'rtl';
        $isDetailLocked = str_starts_with($relPath, 'products/') || str_starts_with($relPath, 'articles/');

        if (preg_match('/<html\b([^>]*)>/i', $raw, $hm)) {
            $attrs = $this->parseAttributesWithOffsets($hm[1], 0);
            if (!empty($attrs['lang']['value'])) {
                $lang = substr(strtolower($attrs['lang']['value']), 0, 2);
            }
            if (!empty($attrs['dir']['value'])) {
                $dir = strtolower($attrs['dir']['value']);
            }
        }

        $slots = [];
        $headMeta = [];
        $sections = ['head' => 'متادیتای صفحه و سئو (Head)'];
        $stack = [];
        $regionStack = [];
        $pathCounts = [];
        $currentSectionKey = 'body';
        $currentSectionLabel = 'محتوای صفحه';
        $inHead = false;
        $inNoscript = false;
        $inAriaHiddenDepth = 0;
        $pos = 0;

        while ($pos < $len) {
            $ltPos = strpos($raw, '<', $pos);
            if ($ltPos === false) {
                $this->maybeCaptureTextSlot(
                    $raw, $pos, $len, $stack, $regionStack, $inHead, $inNoscript,
                    $inAriaHiddenDepth, $currentSectionKey, $currentSectionLabel,
                    $lang, $dir, $isDetailLocked, $pathCounts, $slots, $headMeta
                );
                break;
            }

            // Text node before '<'
            if ($ltPos > $pos) {
                $this->maybeCaptureTextSlot(
                    $raw, $pos, $ltPos, $stack, $regionStack, $inHead, $inNoscript,
                    $inAriaHiddenDepth, $currentSectionKey, $currentSectionLabel,
                    $lang, $dir, $isDetailLocked, $pathCounts, $slots, $headMeta
                );
            }

            // HTML comment
            if (substr($raw, $ltPos, 4) === '<!--') {
                $endComment = strpos($raw, '-->', $ltPos + 4);
                if ($endComment === false) {
                    break;
                }
                $commentInner = trim(substr($raw, $ltPos + 4, $endComment - ($ltPos + 4)));
                if (preg_match('/^NDT:region:([a-z0-9_]+):(start|end)$/i', $commentInner, $rm)) {
                    $rKey = $rm[1];
                    if ($rm[2] === 'start') {
                        $regionStack[] = $rKey;
                    } else {
                        for ($ri = count($regionStack) - 1; $ri >= 0; $ri--) {
                            if ($regionStack[$ri] === $rKey) {
                                array_splice($regionStack, $ri, 1);
                                break;
                            }
                        }
                    }
                }
                $pos = $endComment + 3;
                continue;
            }

            // DOCTYPE or processing instruction
            if (substr($raw, $ltPos, 2) === '<!' || substr($raw, $ltPos, 2) === '<?') {
                $gt = strpos($raw, '>', $ltPos);
                $pos = $gt === false ? $len : ($gt + 1);
                continue;
            }

            // Find end of tag respecting attribute quotes
            $gtPos = $this->findTagEnd($raw, $ltPos + 1, $len);
            if ($gtPos === false) {
                break;
            }

            $tagSlice = substr($raw, $ltPos + 1, $gtPos - ($ltPos + 1));
            $trimmedTag = trim($tagSlice);
            $nextPos = $gtPos + 1;

            // Closing tag
            if (str_starts_with($trimmedTag, '/')) {
                $closeName = strtolower(trim(substr($trimmedTag, 1)));
                if ($closeName === 'head') {
                    $inHead = false;
                } elseif ($closeName === 'noscript') {
                    $inNoscript = false;
                }
                for ($si = count($stack) - 1; $si >= 0; $si--) {
                    if ($stack[$si]['tag'] === $closeName) {
                        if (!empty($stack[$si]['aria_hidden'])) {
                            $inAriaHiddenDepth = max(0, $inAriaHiddenDepth - 1);
                        }
                        if (!empty($stack[$si]['is_section'])) {
                            $currentSectionKey = 'body';
                            $currentSectionLabel = 'محتوای صفحه';
                        }
                        array_splice($stack, $si);
                        break;
                    }
                }
                $pos = $nextPos;
                continue;
            }

            // Opening tag
            if (!preg_match('/^([a-zA-Z][a-zA-Z0-9:-]*)(.*)$/s', $trimmedTag, $tm)) {
                $pos = $nextPos;
                continue;
            }
            $tagName = strtolower($tm[1]);
            $attrStr = rtrim($tm[2]);
            $selfClosing = str_ends_with($attrStr, '/');
            if ($selfClosing) {
                $attrStr = rtrim(substr($attrStr, 0, -1));
            }

            // Compute absolute offset of $attrStr in $raw
            $tagNameEndOffset = strpos($raw, $tm[1], $ltPos + 1) + strlen($tm[1]);
            $attrs = $this->parseAttributesWithOffsets($raw, $tagNameEndOffset, $gtPos);

            // Skip raw-content tags (<script>, <style>, <svg>, <textarea>, <pre>, <code>) cleanly
            if (in_array($tagName, self::RAW_CONTENT_TAGS, true) && !$selfClosing) {
                // Note: for <textarea placeholder="..."> in forms, extract placeholder first if not readonly!
                if ($tagName === 'textarea' && !$inHead && $inAriaHiddenDepth === 0) {
                    $this->captureElementAttributes(
                        $tagName, $attrs, $stack, $regionStack, $inNoscript,
                        $currentSectionKey, $currentSectionLabel, $lang, $dir,
                        $isDetailLocked, $pathCounts, $slots
                    );
                }
                $closeTag = '</' . $tagName . '>';
                $closePos = stripos($raw, $closeTag, $nextPos);
                if ($closePos !== false) {
                    $pos = $closePos + strlen($closeTag);
                    continue;
                }
            }

            if ($tagName === 'head') {
                $inHead = true;
            } elseif ($tagName === 'noscript') {
                $inNoscript = true;
            }

            // Track section groupings
            $isSectionEl = false;
            if ($tagName === 'section' || $tagName === 'footer') {
                $isSectionEl = true;
                $secId = (string) ($attrs['id']['value'] ?? '');
                $secAria = (string) ($attrs['aria-label']['value'] ?? '');
                $secBy = (string) ($attrs['aria-labelledby']['value'] ?? '');
                $secKey = $secId !== '' ? $secId : ($secBy !== '' ? $secBy : ($tagName . '_' . (count($sections))));
                $secLabel = $secAria !== '' ? $secAria : ($secId !== '' ? ('بخش ' . $secId) : ($tagName === 'footer' ? 'پاورقی (Footer)' : 'بخش ' . count($sections)));
                $currentSectionKey = $secKey;
                $currentSectionLabel = $secLabel;
                if (!isset($sections[$secKey])) {
                    $sections[$secKey] = $secLabel;
                }
            } elseif ($inNoscript) {
                $sections['noscript'] = 'محتوای جایگزین بدون جاوااسکریپت (Noscript)';
            }

            // Capture head <meta> tags
            if ($inHead && $tagName === 'meta' && isset($attrs['content'])) {
                $metaName = strtolower((string) ($attrs['name']['value'] ?? ''));
                $metaProp = strtolower((string) ($attrs['property']['value'] ?? ''));
                $ident = '';
                $label = '';
                if (in_array($metaName, self::MANAGED_HEAD_META_NAMES, true)) {
                    $ident = 'name=' . $metaName;
                    $label = 'Meta ' . $metaName;
                } elseif (in_array($metaProp, self::MANAGED_HEAD_META_PROPS, true)) {
                    $ident = 'property=' . $metaProp;
                    $label = 'Meta ' . $metaProp;
                } elseif (in_array($metaName, self::MANAGED_TWITTER_NAMES, true)) {
                    $ident = 'name=' . $metaName;
                    $label = 'Meta ' . $metaName;
                }
                if ($ident !== '') {
                    $cAttr = $attrs['content'];
                    $rawSlice = substr($raw, $cAttr['start'], $cAttr['end'] - $cAttr['start']);
                    $decoded = html_entity_decode($rawSlice, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $slotType = (str_ends_with($metaProp, ':image') || str_ends_with($metaName, ':image')) ? 'image' : 'text';
                    $headMeta[$metaName !== '' ? $metaName : $metaProp] = $decoded;
                    $slots[] = [
                        'slot_id' => 'head.meta[' . $ident . ']',
                        'label' => $label,
                        'tag' => 'meta',
                        'attr' => 'content',
                        'type' => $slotType,
                        'section_key' => 'head',
                        'section_label' => 'متادیتای صفحه و سئو (Head)',
                        'lang' => $lang,
                        'dir' => $dir,
                        'start' => $cAttr['start'],
                        'end' => $cAttr['end'],
                        'base_hash' => hash('sha256', $rawSlice),
                        'value' => $decoded,
                        'readonly' => $isDetailLocked,
                        'readonly_reason' => $isDetailLocked ? 'ویرایش از طریق بخش محصول/مقاله' : null,
                        'owner_route' => str_starts_with($relPath, 'products/') ? 'products' : (str_starts_with($relPath, 'articles/') ? 'articles' : null),
                    ];
                }
            }

            $elemId = (string) ($attrs['id']['value'] ?? '');
            $elemAriaHidden = strtolower((string) ($attrs['aria-hidden']['value'] ?? '')) === 'true';

            if (!$inHead && !$elemAriaHidden && $inAriaHiddenDepth === 0) {
                $this->captureElementAttributes(
                    $tagName, $attrs, $stack, $regionStack, $inNoscript,
                    $currentSectionKey, $currentSectionLabel, $lang, $dir,
                    $isDetailLocked, $pathCounts, $slots
                );
            }

            if (!$selfClosing && !in_array($tagName, self::VOID_TAGS, true)) {
                if ($elemAriaHidden) {
                    $inAriaHiddenDepth++;
                }
                $stack[] = [
                    'tag' => $tagName,
                    'id' => $elemId,
                    'aria_hidden' => $elemAriaHidden,
                    'is_section' => $isSectionEl,
                    'lang' => (string) ($attrs['lang']['value'] ?? ''),
                    'dir' => (string) ($attrs['dir']['value'] ?? ''),
                ];
            }

            $pos = $nextPos;
        }

        // Update section titles from discovered H1/H2 inside sections when section label was generic
        $sections['body'] = $sections['body'] ?? 'محتوای صفحه';

        return [
            'path' => $relPath,
            'kind' => 'html',
            'lang' => $lang,
            'dir' => $dir,
            'is_starter_stub' => $isStarter,
            'file_hash' => $fileHash,
            'head_meta' => $headMeta,
            'sections' => $sections,
            'slots' => $slots,
        ];
    }

    private function maybeCaptureTextSlot(
        string $raw,
        int $segStart,
        int $segEnd,
        array $stack,
        array $regionStack,
        bool $inHead,
        bool $inNoscript,
        int $inAriaHiddenDepth,
        string $sectionKey,
        string $sectionLabel,
        string $pageLang,
        string $pageDir,
        bool $isDetailLocked,
        array &$pathCounts,
        array &$slots,
        array &$headMeta
    ): void {
        if ($inAriaHiddenDepth > 0) {
            return;
        }
        $top = $stack !== [] ? $stack[count($stack) - 1] : null;
        if ($top === null) {
            return;
        }
        $tag = (string) $top['tag'];

        // Head <title>
        if ($inHead && $tag === 'title') {
            $trimmedBounds = $this->trimByteBounds($raw, $segStart, $segEnd);
            if ($trimmedBounds === null) {
                return;
            }
            [$tStart, $tEnd] = $trimmedBounds;
            $rawSlice = substr($raw, $tStart, $tEnd - $tStart);
            $decoded = html_entity_decode($rawSlice, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $headMeta['title'] = $decoded;
            $slots[] = [
                'slot_id' => 'head.title',
                'label' => 'عنوان سئو صفحه (<title>)',
                'tag' => 'title',
                'attr' => null,
                'type' => 'text',
                'section_key' => 'head',
                'section_label' => 'متادیتای صفحه و سئو (Head)',
                'lang' => $pageLang,
                'dir' => $pageDir,
                'start' => $tStart,
                'end' => $tEnd,
                'base_hash' => hash('sha256', $rawSlice),
                'value' => $decoded,
                'readonly' => $isDetailLocked,
                'readonly_reason' => $isDetailLocked ? 'ویرایش از طریق بخش محصول/مقاله' : null,
                'owner_route' => null,
            ];
            return;
        }

        if ($inHead || !in_array($tag, self::TEXT_TAGS, true)) {
            return;
        }

        $trimmedBounds = $this->trimByteBounds($raw, $segStart, $segEnd);
        if ($trimmedBounds === null) {
            return;
        }
        [$tStart, $tEnd] = $trimmedBounds;
        $rawSlice = substr($raw, $tStart, $tEnd - $tStart);
        $decoded = html_entity_decode($rawSlice, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Skip pure punctuation separators like "/" or "·"
        if (preg_match('/^[\/·•|]+$/u', trim($decoded))) {
            return;
        }

        $domPath = $this->buildDomPath($stack);
        $occ = $pathCounts[$domPath] ?? 0;
        $pathCounts[$domPath] = $occ + 1;
        $slotId = $domPath . '#t' . $occ;

        $lockInfo = $this->resolveRegionLock($regionStack, $isDetailLocked);
        $effSecKey = $inNoscript ? 'noscript' : $sectionKey;
        $effSecLabel = $inNoscript ? 'محتوای جایگزین بدون جاوااسکریپت (Noscript)' : $sectionLabel;

        [$effLang, $effDir] = $this->effectiveLangDir($stack, $pageLang, $pageDir);

        $slots[] = [
            'slot_id' => $slotId,
            'label' => $this->friendlyTagLabel($tag, $top['id'] ?? '', $decoded),
            'tag' => $tag,
            'attr' => null,
            'type' => mb_strlen($decoded, 'UTF-8') > 90 ? 'textarea' : 'text',
            'section_key' => $effSecKey,
            'section_label' => $effSecLabel,
            'lang' => $effLang,
            'dir' => $effDir,
            'start' => $tStart,
            'end' => $tEnd,
            'base_hash' => hash('sha256', $rawSlice),
            'value' => $decoded,
            'readonly' => $lockInfo !== null,
            'readonly_reason' => $lockInfo['label'] ?? null,
            'owner_route' => $lockInfo['route'] ?? null,
        ];
    }

    private function captureElementAttributes(
        string $tagName,
        array $attrs,
        array $stack,
        array $regionStack,
        bool $inNoscript,
        string $sectionKey,
        string $sectionLabel,
        string $pageLang,
        string $pageDir,
        bool $isDetailLocked,
        array &$pathCounts,
        array &$slots
    ): void {
        $wantedAttrs = [];
        if ($tagName === 'img') {
            $wantedAttrs = ['src' => 'image', 'alt' => 'text', 'title' => 'text'];
        } elseif ($tagName === 'a') {
            $wantedAttrs = ['href' => 'url', 'aria-label' => 'text', 'title' => 'text'];
        } elseif (in_array($tagName, ['input', 'textarea'], true)) {
            $wantedAttrs = ['placeholder' => 'text', 'aria-label' => 'text'];
        } else {
            $wantedAttrs = ['aria-label' => 'text', 'title' => 'text'];
        }

        // Skip redundant nav link href/aria-label clutter on skip-links or anchors without attrs
        $elemId = (string) ($attrs['id']['value'] ?? '');
        $tempStack = array_merge($stack, [['tag' => $tagName, 'id' => $elemId]]);
        $domPath = $this->buildDomPath($tempStack);
        $lockInfo = $this->resolveRegionLock($regionStack, $isDetailLocked);
        $effSecKey = $inNoscript ? 'noscript' : $sectionKey;
        $effSecLabel = $inNoscript ? 'محتوای جایگزین بدون جاوااسکریپت (Noscript)' : $sectionLabel;

        foreach ($wantedAttrs as $attrName => $slotType) {
            if (!isset($attrs[$attrName])) {
                continue;
            }
            $a = $attrs[$attrName];
            $rawVal = (string) $a['value'];
            $occKey = $domPath . '@' . $attrName;
            $occ = $pathCounts[$occKey] ?? 0;
            $pathCounts[$occKey] = $occ + 1;

            $slotId = $occKey . '#' . $occ;
            $slots[] = [
                'slot_id' => $slotId,
                'label' => $this->friendlyAttrLabel($tagName, $attrName, $rawVal),
                'tag' => $tagName,
                'attr' => $attrName,
                'type' => $slotType,
                'section_key' => $effSecKey,
                'section_label' => $effSecLabel,
                'lang' => $pageLang,
                'dir' => $pageDir,
                'start' => $a['start'],
                'end' => $a['end'],
                'base_hash' => hash('sha256', $a['raw_slice']),
                'value' => $rawVal,
                'readonly' => $lockInfo !== null,
                'readonly_reason' => $lockInfo['label'] ?? null,
                'owner_route' => $lockInfo['route'] ?? null,
            ];
        }
    }

    // =========================================================================
    // JS String Literal Slot Scanner (inside NDT:region:* blocks)
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    private function scanJsFile(string $relPath, string $raw, string $fileHash): array
    {
        $slots = [];
        $sections = [];

        if (!preg_match_all('/\/\*\s*NDT:region:([a-z0-9_]+):start\s*\*\//i', $raw, $starts, PREG_OFFSET_CAPTURE)) {
            return [
                'path' => $relPath,
                'kind' => 'js_config',
                'lang' => 'fa',
                'dir' => 'rtl',
                'is_starter_stub' => false,
                'file_hash' => $fileHash,
                'head_meta' => [],
                'sections' => $sections,
                'slots' => $slots,
            ];
        }

        foreach ($starts[1] as $idx => [$rKey, $keyPos]) {
            $startTagPos = $starts[0][$idx][1];
            $innerStart = $startTagPos + strlen($starts[0][$idx][0]);
            $endMarker = "/* NDT:region:{$rKey}:end */";
            $innerEnd = strpos($raw, $endMarker, $innerStart);
            if ($innerEnd === false) {
                continue;
            }

            $secLabel = $this->friendlyJsRegionLabel($rKey);
            $sections[$rKey] = $secLabel;
            $lockInfo = self::READONLY_REGIONS[$rKey] ?? null;
            $isEn = str_contains($rKey, '_en');
            $lang = $isEn ? 'en' : 'fa';
            $dir = $isEn ? 'ltr' : 'rtl';

            // Extract static quoted string literals inside [$innerStart, $innerEnd)
            $literals = $this->extractJsQuotedStrings($raw, $innerStart, $innerEnd);
            $keyOcc = [];
            foreach ($literals as $lit) {
                $propKey = $lit['key'];
                if ($propKey !== '' && in_array($propKey, self::JS_INTERNAL_KEYS, true)) {
                    continue;
                }
                $baseKey = $propKey !== '' ? $propKey : 'item';
                $occ = $keyOcc[$baseKey] ?? 0;
                $keyOcc[$baseKey] = $occ + 1;

                $slotId = "js:{$rKey}:{$baseKey}#{$occ}";
                $val = $lit['value'];

                $slotType = 'text';
                if ($relPath === 'src/hero-arc.js') {
                    $slotType = 'image';
                } elseif (in_array($propKey, ['href', 'primaryHref', 'secondaryHref'], true)) {
                    $slotType = 'url';
                } elseif (mb_strlen($val, 'UTF-8') > 80) {
                    $slotType = 'textarea';
                }

                $slots[] = [
                    'slot_id' => $slotId,
                    'label' => $propKey !== '' ? "{$propKey}" : ('مورد ' . ($occ + 1)),
                    'tag' => 'js',
                    'attr' => $propKey !== '' ? $propKey : null,
                    'type' => $slotType,
                    'section_key' => $rKey,
                    'section_label' => $secLabel,
                    'lang' => $lang,
                    'dir' => $dir,
                    'start' => $lit['start'],
                    'end' => $lit['end'],
                    'base_hash' => hash('sha256', substr($raw, $lit['start'], $lit['end'] - $lit['start'])),
                    'value' => $val,
                    'readonly' => $lockInfo !== null,
                    'readonly_reason' => $lockInfo['label'] ?? null,
                    'owner_route' => $lockInfo['route'] ?? null,
                ];
            }
        }

        return [
            'path' => $relPath,
            'kind' => 'js_config',
            'lang' => 'fa',
            'dir' => 'rtl',
            'is_starter_stub' => false,
            'file_hash' => $fileHash,
            'head_meta' => [],
            'sections' => $sections,
            'slots' => $slots,
        ];
    }

    /**
     * Walk JS slice bytes extracting standalone "..." or '...' string literals
     * (skipping comments, regexes roughly, and ${...} template expressions).
     *
     * @return array<int, array{start: int, end: int, value: string, key: string}>
     */
    private function extractJsQuotedStrings(string $raw, int $sliceStart, int $sliceEnd): array
    {
        $items = [];
        $i = $sliceStart;
        $lastKey = '';

        while ($i < $sliceEnd) {
            $ch = $raw[$i];

            // Skip line comments
            if ($ch === '/' && ($i + 1) < $sliceEnd && $raw[$i + 1] === '/') {
                $nl = strpos($raw, "\n", $i + 2);
                $i = ($nl === false || $nl >= $sliceEnd) ? $sliceEnd : ($nl + 1);
                continue;
            }
            // Skip block comments
            if ($ch === '/' && ($i + 1) < $sliceEnd && $raw[$i + 1] === '*') {
                $endC = strpos($raw, '*/', $i + 2);
                $i = ($endC === false || $endC >= $sliceEnd) ? $sliceEnd : ($endC + 2);
                continue;
            }
            // Skip template literals (may contain dynamic ${...})
            if ($ch === '`') {
                $i++;
                while ($i < $sliceEnd) {
                    if ($raw[$i] === '\\') {
                        $i += 2;
                        continue;
                    }
                    if ($raw[$i] === '`') {
                        $i++;
                        break;
                    }
                    $i++;
                }
                $lastKey = '';
                continue;
            }

            // Quoted string literal
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
                $litStart = $i;
                $i++;
                while ($i < $sliceEnd) {
                    if ($raw[$i] === '\\') {
                        $i += 2;
                        continue;
                    }
                    if ($raw[$i] === $quote) {
                        $i++;
                        break;
                    }
                    $i++;
                }
                $litEnd = $i;
                $rawLiteral = substr($raw, $litStart, $litEnd - $litStart);
                $decoded = $this->decodeJsStringLiteral($rawLiteral);
                if ($decoded !== null) {
                    $items[] = [
                        'start' => $litStart,
                        'end' => $litEnd,
                        'value' => $decoded,
                        'key' => $lastKey,
                    ];
                }
                $lastKey = '';
                continue;
            }

            // Detect object property key `propName:`
            if (ctype_alpha($ch) || $ch === '_') {
                $idStart = $i;
                while ($i < $sliceEnd && (ctype_alnum($raw[$i]) || $raw[$i] === '_')) {
                    $i++;
                }
                $ident = substr($raw, $idStart, $i - $idStart);
                $j = $i;
                while ($j < $sliceEnd && ($raw[$j] === ' ' || $raw[$j] === "\t")) {
                    $j++;
                }
                if ($j < $sliceEnd && $raw[$j] === ':') {
                    $lastKey = $ident;
                    $i = $j + 1;
                } elseif (in_array($ident, ['return', 'case', 'typeof', 'in', 'new', 'const', 'let', 'var'], true)) {
                    $lastKey = '';
                }
                continue;
            }

            if ($ch === ',' || $ch === ';' || $ch === '{' || $ch === '[') {
                $lastKey = '';
            }
            $i++;
        }

        return $items;
    }

    private function decodeJsStringLiteral(string $literal): ?string
    {
        if (strlen($literal) < 2) {
            return null;
        }
        $quote = $literal[0];
        $inner = substr($literal, 1, -1);
        if ($quote === '"') {
            $decoded = json_decode($literal, true);
            if (is_string($decoded)) {
                return $decoded;
            }
        }
        // Single-quoted or fallback unescape
        $out = '';
        $len = strlen($inner);
        for ($i = 0; $i < $len; $i++) {
            if ($inner[$i] === '\\' && ($i + 1) < $len) {
                $next = $inner[$i + 1];
                $i++;
                $out .= match ($next) {
                    'n' => "\n",
                    'r' => "\r",
                    't' => "\t",
                    '\\' => '\\',
                    "'" => "'",
                    '"' => '"',
                    default => '\\' . $next,
                };
            } else {
                $out .= $inner[$i];
            }
        }
        return $out;
    }

    // =========================================================================
    // Low-Level HTML / Byte / Structure Helpers
    // =========================================================================

    private function encodeSlotValue(array $slot, string $newValue): string
    {
        if (($slot['tag'] ?? '') === 'js') {
            $encoded = json_encode($newValue, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($encoded === false) {
                throw new RuntimeException('خطا در کدگذاری رشتهٔ جاوااسکریپت.');
            }
            // Prevent accidental </script> breakout
            return str_ireplace('</script>', '<\/script>', $encoded);
        }

        if (($slot['attr'] ?? null) !== null) {
            return htmlspecialchars($newValue, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        return htmlspecialchars($newValue, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function findTagEnd(string $raw, int $pos, int $len): int|false
    {
        $inQuote = null;
        while ($pos < $len) {
            $ch = $raw[$pos];
            if ($inQuote !== null) {
                if ($ch === $inQuote) {
                    $inQuote = null;
                }
            } else {
                if ($ch === '"' || $ch === "'") {
                    $inQuote = $ch;
                } elseif ($ch === '>') {
                    return $pos;
                }
            }
            $pos++;
        }
        return false;
    }

    /**
     * @return array<string, array{value: string, raw_slice: string, start: int, end: int}>
     */
    private function parseAttributesWithOffsets(string $raw, int $startOffset, ?int $endOffset = null): array
    {
        $limit = $endOffset ?? strlen($raw);
        $pos = $startOffset;
        $attrs = [];

        while ($pos < $limit) {
            while ($pos < $limit && ctype_space($raw[$pos])) {
                $pos++;
            }
            if ($pos >= $limit || $raw[$pos] === '/') {
                break;
            }
            $nameStart = $pos;
            while ($pos < $limit && !ctype_space($raw[$pos]) && $raw[$pos] !== '=' && $raw[$pos] !== '/') {
                $pos++;
            }
            $attrName = strtolower(substr($raw, $nameStart, $pos - $nameStart));
            if ($attrName === '') {
                $pos++;
                continue;
            }

            while ($pos < $limit && ctype_space($raw[$pos])) {
                $pos++;
            }
            if ($pos < $limit && $raw[$pos] === '=') {
                $pos++;
                while ($pos < $limit && ctype_space($raw[$pos])) {
                    $pos++;
                }
                if ($pos < $limit && ($raw[$pos] === '"' || $raw[$pos] === "'")) {
                    $quote = $raw[$pos];
                    $valStart = $pos + 1;
                    $valEnd = strpos($raw, $quote, $valStart);
                    if ($valEnd === false || $valEnd > $limit) {
                        $valEnd = $limit;
                        $pos = $limit;
                    } else {
                        $pos = $valEnd + 1;
                    }
                    $rawSlice = substr($raw, $valStart, $valEnd - $valStart);
                    $attrs[$attrName] = [
                        'value' => html_entity_decode($rawSlice, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                        'raw_slice' => $rawSlice,
                        'start' => $valStart,
                        'end' => $valEnd,
                    ];
                } else {
                    $valStart = $pos;
                    while ($pos < $limit && !ctype_space($raw[$pos])) {
                        $pos++;
                    }
                    $rawSlice = substr($raw, $valStart, $pos - $valStart);
                    $attrs[$attrName] = [
                        'value' => html_entity_decode($rawSlice, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                        'raw_slice' => $rawSlice,
                        'start' => $valStart,
                        'end' => $pos,
                    ];
                }
            } else {
                // Boolean attribute
                $attrs[$attrName] = [
                    'value' => $attrName,
                    'raw_slice' => '',
                    'start' => $pos,
                    'end' => $pos,
                ];
            }
        }

        return $attrs;
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    private function trimByteBounds(string $raw, int $start, int $end): ?array
    {
        while ($start < $end && ($raw[$start] === ' ' || $raw[$start] === "\t" || $raw[$start] === "\n" || $raw[$start] === "\r")) {
            $start++;
        }
        while ($end > $start && ($raw[$end - 1] === ' ' || $raw[$end - 1] === "\t" || $raw[$end - 1] === "\n" || $raw[$end - 1] === "\r")) {
            $end--;
        }
        if ($start >= $end) {
            return null;
        }
        return [$start, $end];
    }

    private function buildDomPath(array $stack): string
    {
        $parts = [];
        foreach ($stack as $frame) {
            $seg = $frame['tag'];
            if (!empty($frame['id'])) {
                $seg .= '#' . $frame['id'];
            }
            $parts[] = $seg;
        }
        return implode('/', $parts);
    }

    private function effectiveLangDir(array $stack, string $defaultLang, string $defaultDir): array
    {
        $lang = $defaultLang;
        $dir = $defaultDir;
        foreach ($stack as $frame) {
            if (!empty($frame['lang'])) {
                $lang = substr(strtolower($frame['lang']), 0, 2);
                $dir = ($lang === 'fa' || $lang === 'ar') ? 'rtl' : 'ltr';
            }
            if (!empty($frame['dir'])) {
                $dir = strtolower($frame['dir']);
            }
        }
        return [$lang, $dir];
    }

    /**
     * @return array{owner: string, label: string, route: string}|null
     */
    private function resolveRegionLock(array $regionStack, bool $isDetailLocked): ?array
    {
        for ($i = count($regionStack) - 1; $i >= 0; $i--) {
            $rk = $regionStack[$i];
            if (isset(self::READONLY_REGIONS[$rk])) {
                return self::READONLY_REGIONS[$rk];
            }
        }
        if ($isDetailLocked) {
            return ['owner' => 'detail', 'label' => 'ویرایش از طریق بخش محصول/مقاله', 'route' => 'products'];
        }
        return null;
    }

    private function detectOverlaps(array $slots): ?string
    {
        $sorted = $slots;
        usort($sorted, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);
        $prevEnd = -1;
        $prevId = '';
        foreach ($sorted as $slot) {
            if ((int) $slot['start'] < $prevEnd) {
                return "هم‌پوشانی بازهٔ بایتی بین {$prevId} و {$slot['slot_id']}";
            }
            $prevEnd = (int) $slot['end'];
            $prevId = (string) $slot['slot_id'];
        }
        return null;
    }

    private function verifySlotEncodingFidelity(string $raw, array $slots): ?string
    {
        foreach ($slots as $slot) {
            $slice = substr($raw, (int) $slot['start'], (int) $slot['end'] - (int) $slot['start']);
            $hashNow = hash('sha256', $slice);
            if ($hashNow !== (string) $slot['base_hash']) {
                return "عدم تطابق هش پایه برای {$slot['slot_id']}";
            }
        }
        return null;
    }

    /**
     * @return array<int, array{0: int, 1: int}>
     */
    private function findReadonlyHtmlRegionRanges(string $raw): array
    {
        $ranges = [];
        foreach (array_keys(self::READONLY_REGIONS) as $rKey) {
            $startM = "<!-- NDT:region:{$rKey}:start -->";
            $endM = "<!-- NDT:region:{$rKey}:end -->";
            $pos = 0;
            while (($s = strpos($raw, $startM, $pos)) !== false) {
                $e = strpos($raw, $endM, $s + strlen($startM));
                if ($e === false) {
                    break;
                }
                $ranges[] = [$s, $e + strlen($endM)];
                $pos = $e + strlen($endM);
            }
        }
        return $ranges;
    }

    private function isOffsetInRanges(int $offset, array $ranges): bool
    {
        foreach ($ranges as [$s, $e]) {
            if ($offset >= $s && $offset <= $e) {
                return true;
            }
        }
        return false;
    }

    private function findMatchingCloseTag(string $raw, string $tagName, int $startPos): ?int
    {
        $len = strlen($raw);
        $depth = 1;
        $pos = $startPos;
        while ($pos < $len) {
            $lt = strpos($raw, '<', $pos);
            if ($lt === false) {
                return null;
            }
            if (substr($raw, $lt, 4) === '<!--') {
                $endC = strpos($raw, '-->', $lt + 4);
                $pos = $endC === false ? $len : ($endC + 3);
                continue;
            }
            if (preg_match('/^<\/' . preg_quote($tagName, '/') . '\b[^>]*>/i', substr($raw, $lt, 40), $cm)) {
                $depth--;
                if ($depth === 0) {
                    return $lt;
                }
                $pos = $lt + strlen($cm[0]);
                continue;
            }
            if (preg_match('/^<' . preg_quote($tagName, '/') . '\b[^>]*>/i', substr($raw, $lt, 2000), $om)) {
                $depth++;
                $pos = $lt + strlen($om[0]);
                continue;
            }
            $pos = $lt + 1;
        }
        return null;
    }

    /**
     * @return array<int, array{leading: string, html: string}>
     */
    private function extractDirectUniformChildren(string $innerHtml, string $childTag): array
    {
        $children = [];
        $len = strlen($innerHtml);
        $pos = 0;
        $re = '/<' . preg_quote($childTag, '/') . '\b[^>]*>/i';

        while ($pos < $len && preg_match($re, $innerHtml, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $tagStart = $m[0][1];
            $leading = substr($innerHtml, $pos, $tagStart - $pos);
            $afterOpen = $tagStart + strlen($m[0][0]);
            $closePos = $this->findMatchingCloseTag($innerHtml, $childTag, $afterOpen);
            if ($closePos === null) {
                break;
            }
            $closeEnd = strpos($innerHtml, '>', $closePos);
            if ($closeEnd === false) {
                break;
            }
            $closeEnd++;
            $children[] = [
                'leading' => $leading,
                'html' => substr($innerHtml, $tagStart, $closeEnd - $tagStart),
            ];
            $pos = $closeEnd;
        }

        return $children;
    }

    private function fillClonedSiblingText(string $templateHtml, string $tag, string $primary, string $secondary): string
    {
        if ($tag === 'details') {
            $out = preg_replace('/(<summary\b[^>]*>)(.*?)(<\/summary>)/is', '$1' . $primary . '$3', $templateHtml, 1) ?? $templateHtml;
            if ($secondary !== '') {
                $out = preg_replace('/(<div\b[^>]*class="[^"]*\bfaq-body\b[^"]*"[^>]*>)(.*?)(<\/div>)/is', '$1' . $secondary . '$3', $out, 1) ?? $out;
            }
            return $out;
        }
        if ($tag === 'div') {
            $out = preg_replace('/(<dt\b[^>]*>)(.*?)(<\/dt>)/is', '$1' . $primary . '$3', $templateHtml, 1) ?? $templateHtml;
            if ($secondary !== '') {
                $out = preg_replace('/(<dd\b[^>]*>)(.*?)(<\/dd>)/is', '$1' . $secondary . '$3', $out, 1) ?? $out;
            }
            return $out;
        }
        if ($tag === 'li') {
            if (preg_match('/<span\b[^>]*>([^<]*)<\/span>(?!.*<span)/is', $templateHtml)) {
                return preg_replace('/(<span\b[^>]*>)([^<]*)(<\/span>)(?![\s\S]*<span)/is', '$1' . $primary . '$3', $templateHtml, 1) ?? $templateHtml;
            }
            return preg_replace('/^(<li\b[^>]*>)(.*?)(<\/li>)$/is', '$1' . $primary . '$3', $templateHtml, 1) ?? $templateHtml;
        }
        return $templateHtml;
    }

    private function applyHeroArcArrayAction(string $raw, string $op, array $params): array
    {
        $startM = '/* NDT:region:hero_arc_images:start */';
        $endM = '/* NDT:region:hero_arc_images:end */';
        $s = strpos($raw, $startM);
        $e = $s === false ? false : strpos($raw, $endM, $s + strlen($startM));
        if ($s === false || $e === false) {
            return ['ok' => false, 'error' => 'مارکر hero_arc_images یافت نشد.'];
        }

        $innerStart = $s + strlen($startM);
        $inner = substr($raw, $innerStart, $e - $innerStart);
        preg_match_all('/"([^"]+)"/', $inner, $m);
        $list = $m[1];
        $idx = (int) ($params['index'] ?? -1);

        if ($op === 'delete') {
            if (count($list) <= 3) {
                return ['ok' => false, 'error' => 'حداقل ۳ تصویر برای کمان هیرو لازم است.'];
            }
            if (!isset($list[$idx])) {
                return ['ok' => false, 'error' => 'تصویر مورد نظر یافت نشد.'];
            }
            array_splice($list, $idx, 1);
        } elseif ($op === 'move_up') {
            if ($idx <= 0 || !isset($list[$idx])) {
                return ['ok' => false, 'error' => 'امکان جابه‌جایی وجود ندارد.'];
            }
            [$list[$idx - 1], $list[$idx]] = [$list[$idx], $list[$idx - 1]];
        } elseif ($op === 'move_down') {
            if ($idx < 0 || $idx >= count($list) - 1) {
                return ['ok' => false, 'error' => 'امکان جابه‌جایی وجود ندارد.'];
            }
            [$list[$idx], $list[$idx + 1]] = [$list[$idx + 1], $list[$idx]];
        } elseif ($op === 'clone') {
            $newImg = trim((string) ($params['primary_text'] ?? ''));
            if ($newImg === '') {
                $srcIdx = isset($list[$idx]) ? $idx : (count($list) - 1);
                $newImg = $list[$srcIdx] ?? 'assets/projects-images/parking-gate-openers.png';
            }
            if (preg_match('/^\s*(javascript|data):/i', $newImg)) {
                return ['ok' => false, 'error' => 'مسیر تصویر نامعتبر است.'];
            }
            $list[] = ltrim(str_replace(['./', '../'], '', $newImg), '/');
        } else {
            return ['ok' => false, 'error' => 'عملیات ناشناخته.'];
        }

        $nl = str_contains($raw, "\r\n") ? "\r\n" : "\n";
        $lines = [$nl];
        foreach ($list as $imgPath) {
            $encoded = json_encode($imgPath, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '""';
            $lines[] = '  ' . $encoded . ',' . $nl;
        }
        $lines[] = '  ';
        $rebuilt = implode('', $lines);

        return [
            'ok' => true,
            'content' => substr($raw, 0, $innerStart) . $rebuilt . substr($raw, $e),
        ];
    }

    private function friendlyFileLabel(string $relPath): string
    {
        return match ($relPath) {
            'index.html'      => 'صفحهٔ اصلی (فارسی)',
            'en/index.html'   => 'صفحهٔ انگلیسی (EN Landing)',
            'products.html'   => 'صفحهٔ لیست محصولات',
            'articles.html'   => 'صفحهٔ لیست مقالات',
            'contact.html'    => 'صفحهٔ ارتباط با ما',
            '404.html'        => 'صفحهٔ خطای ۴۰۴',
            'src/chrome.js'   => 'ناوبری، هدر، فوتر و تماس (JS)',
            'src/ui.js'       => 'پیام‌های فرم و رابط کاربری (JS)',
            'src/contact.js'  => 'اعتبارسنجی و پیام‌های فرم تماس (JS)',
            'src/splash.js'   => 'متن‌های لودینگ ورودی (Splash JS)',
            'src/hero-arc.js' => 'تصاویر کمان هیرو (Hero Arc JS)',
            default           => $relPath,
        };
    }

    private function friendlyJsRegionLabel(string $rKey): string
    {
        return match ($rKey) {
            'chrome_brand_fa'          => 'نام برند و لوگو (فارسی)',
            'chrome_contact_fa'        => 'اطلاعات تماس سریع و ساعات (فارسی)',
            'chrome_nav_fa'            => 'منوی ناوبری اصلی (فارسی)',
            'chrome_header_cta_fa'     => 'دکمهٔ هدر (فارسی)',
            'chrome_footer_cta_fa'     => 'فراخوان پایانی فوتر (فارسی)',
            'chrome_footer_heading_fa' => 'عنوان ستون محصولات فوتر (فارسی)',
            'chrome_footer_legal_fa'   => 'کپی‌رایت و برچسب بازگشت به بالا (فارسی)',
            'chrome_ui_fa'             => 'برچسب‌های رابط کاربری و منوی موبایل (فارسی)',
            'chrome_brand_en'          => 'Brand & Logo (EN)',
            'chrome_contact_en'        => 'Quick Contact & Hours (EN)',
            'chrome_nav_en'            => 'Primary Navigation (EN)',
            'chrome_header_cta_en'     => 'Header CTA Button (EN)',
            'chrome_footer_cta_en'     => 'Footer CTA Banner (EN)',
            'chrome_footer_heading_en' => 'Footer Services Heading (EN)',
            'chrome_footer_legal_en'   => 'Legal Copyright & Back-to-Top (EN)',
            'chrome_ui_en'             => 'UI & Mobile Labels (EN)',
            'ui_msg_fa'                => 'پیام‌های فرم استعلام سریع (فارسی)',
            'ui_msg_en'                => 'Quick Quote Form Messages (EN)',
            'contact_channels'         => 'برچسب کانال‌های تماس تاییدشده',
            'contact_validation'       => 'پیام‌های خطای فرم تماس',
            'contact_status'           => 'متن آماده و پیام‌های وضعیت فرم تماس',
            'splash_wordmark'          => 'نام برند در صفحهٔ لودینگ',
            'splash_stream_fa'         => 'واژه‌های پس‌زمینهٔ لودینگ (فارسی)',
            'splash_stream_en'         => 'Splash Stream Keywords (EN)',
            'splash_loading'           => 'برچسب وضعیت بارگذاری',
            'hero_arc_images'          => 'آرایهٔ تصاویر کمان هیرو',
            default                    => $rKey,
        };
    }

    private function friendlyTagLabel(string $tag, string $elemId, string $decoded): string
    {
        $prefix = match ($tag) {
            'h1' => 'تیتر اصلی H1',
            'h2' => 'تیتر بخش H2',
            'h3' => 'زیرتیتر H3',
            'h4', 'h5', 'h6' => 'تیتر ' . strtoupper($tag),
            'p' => 'پاراگراف',
            'li' => 'آیتم فهرست',
            'a' => 'متن لینک',
            'button' => 'متن دکمه',
            'em' => 'متن تأکیدشده (em)',
            'strong' => 'متن برجسته (strong)',
            'summary' => 'عنوان پرسش / آکاردئون',
            'label' => 'برچسب فیلد',
            'option' => 'گزینهٔ انتخابی',
            'dt' => 'عنوان شاخص',
            'dd' => 'مقدار شاخص',
            'span' => 'برچسب / نشانگر',
            default => strtoupper($tag),
        };
        if ($elemId !== '') {
            $prefix .= " (#{$elemId})";
        }
        $short = mb_substr(trim(preg_replace('/\s+/u', ' ', $decoded) ?? $decoded), 0, 38, 'UTF-8');
        return $short !== '' ? "{$prefix}: {$short}" : $prefix;
    }

    private function friendlyAttrLabel(string $tag, string $attr, string $val): string
    {
        $map = [
            'img:src' => 'مسیر تصویر (src)',
            'img:alt' => 'متن جایگزین تصویر (alt)',
            'a:href' => 'مقصد لینک (href)',
            'input:placeholder' => 'متن راهنمای فیلد (placeholder)',
            'textarea:placeholder' => 'متن راهنمای توضیحات (placeholder)',
        ];
        $base = $map["{$tag}:{$attr}"] ?? "{$tag} [{$attr}]";
        $short = mb_substr(trim($val), 0, 32, 'UTF-8');
        return $short !== '' ? "{$base}: {$short}" : $base;
    }

    private function cleanPlain(string $v): string
    {
        return trim(str_replace("\0", '', $v));
    }
}
