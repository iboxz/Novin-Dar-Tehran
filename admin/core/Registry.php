<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use DOMDocument;
use DOMXPath;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Read-only HTML scanner that indexes all public site pages into SQLite page_registry.
 * Serves as the structural foundation for Sitemap, Read-Only Catalogs (Phase 1),
 * and future Phases 2-5.
 */
final class Registry
{
    private const EXCLUDED_DIRS = [
        'admin',
        'node_modules',
        'dist',
        'src',
        'assets',
        'public',
        'licenses',
        'ndt-data',
        '.git',
        '.aistudio',
    ];

    public function __construct(
        private readonly Config $config,
        private readonly Database $db,
        private readonly Logger $logger
    ) {
    }

    /**
     * Scan public HTML files in siteRoot and sync page_registry table.
     *
     * @return array{scanned: int, indexed: int, noindex: int}
     */
    public function scan(): array
    {
        $siteRoot = realpath($this->config->siteRoot);
        if ($siteRoot === false) {
            return ['scanned' => 0, 'indexed' => 0, 'noindex' => 0];
        }

        $htmlFiles = $this->discoverHtmlFiles($siteRoot);
        $nowIso = gmdate('Y-m-d\TH:i:s\Z');
        $seenPaths = [];
        $indexedCount = 0;
        $noindexCount = 0;

        $pdo = $this->db->pdo();
        $pdo->beginTransaction();

        try {
            $upsert = $pdo->prepare(
                'INSERT INTO page_registry
                    (path, url_path, type, lang, title, meta_description, noindex, canonical, hreflang_group, hreflang_json, last_modified, file_mtime, file_hash, scanned_at)
                 VALUES
                    (:path, :url_path, :type, :lang, :title, :meta_description, :noindex, :canonical, :hreflang_group, :hreflang_json, :last_modified, :file_mtime, :file_hash, :scanned_at)
                 ON CONFLICT(path) DO UPDATE SET
                    url_path = excluded.url_path,
                    type = excluded.type,
                    lang = excluded.lang,
                    title = excluded.title,
                    meta_description = excluded.meta_description,
                    noindex = excluded.noindex,
                    canonical = excluded.canonical,
                    hreflang_group = excluded.hreflang_group,
                    hreflang_json = excluded.hreflang_json,
                    last_modified = excluded.last_modified,
                    file_mtime = excluded.file_mtime,
                    file_hash = excluded.file_hash,
                    scanned_at = excluded.scanned_at'
            );

            foreach ($htmlFiles as $relPath => $absPath) {
                $seenPaths[] = $relPath;
                $meta = $this->parseHtmlFile($relPath, $absPath);
                if ($meta['noindex']) {
                    $noindexCount++;
                } else {
                    $indexedCount++;
                }

                $upsert->execute([
                    ':path' => $relPath,
                    ':url_path' => $meta['url_path'],
                    ':type' => $meta['type'],
                    ':lang' => $meta['lang'],
                    ':title' => $meta['title'],
                    ':meta_description' => $meta['meta_description'],
                    ':noindex' => $meta['noindex'] ? 1 : 0,
                    ':canonical' => $meta['canonical'],
                    ':hreflang_group' => $meta['hreflang_group'],
                    ':hreflang_json' => json_encode($meta['hreflang'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]',
                    ':last_modified' => $meta['last_modified'],
                    ':file_mtime' => $meta['file_mtime'],
                    ':file_hash' => $meta['file_hash'],
                    ':scanned_at' => $nowIso,
                ]);
            }

            // Remove deleted files from registry
            if ($seenPaths === []) {
                $pdo->exec('DELETE FROM page_registry');
            } else {
                $placeholders = implode(',', array_fill(0, count($seenPaths), '?'));
                $del = $pdo->prepare("DELETE FROM page_registry WHERE path NOT IN ($placeholders)");
                $del->execute($seenPaths);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $this->logger->info('registry', 'Site HTML registry scanned', [
            'scanned' => count($seenPaths),
            'indexed' => $indexedCount,
            'noindex' => $noindexCount,
        ]);

        return [
            'scanned' => count($seenPaths),
            'indexed' => $indexedCount,
            'noindex' => $noindexCount,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(?string $type = null, ?string $lang = null, bool $onlyIndexable = false): array
    {
        $where = [];
        $params = [];
        if ($type !== null && $type !== '') {
            $where[] = 'type = :type';
            $params[':type'] = $type;
        }
        if ($lang !== null && $lang !== '') {
            $where[] = 'lang = :lang';
            $params[':lang'] = $lang;
        }
        if ($onlyIndexable) {
            $where[] = 'noindex = 0';
        }

        $sql = 'SELECT * FROM page_registry';
        if ($where !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY CASE type WHEN \'page\' THEN 1 WHEN \'product\' THEN 2 WHEN \'article\' THEN 3 ELSE 4 END, url_path ASC';

        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $decoded = json_decode((string) ($row['hreflang_json'] ?? '[]'), true);
            $row['hreflang'] = is_array($decoded) ? $decoded : [];
            $row['noindex'] = (bool) $row['noindex'];
        }
        unset($row);

        return $rows;
    }

    /**
     * @return array{total: int, pages: int, products: int, articles: int, indexable: int, noindex: int, fa: int, en: int, last_scanned: ?string}
     */
    public function stats(): array
    {
        $row = $this->db->pdo()->query(
            'SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN type = \'page\' THEN 1 ELSE 0 END) AS pages,
                SUM(CASE WHEN type = \'product\' THEN 1 ELSE 0 END) AS products,
                SUM(CASE WHEN type = \'article\' THEN 1 ELSE 0 END) AS articles,
                SUM(CASE WHEN noindex = 0 THEN 1 ELSE 0 END) AS indexable,
                SUM(CASE WHEN noindex = 1 THEN 1 ELSE 0 END) AS noindex,
                SUM(CASE WHEN lang = \'fa\' THEN 1 ELSE 0 END) AS fa,
                SUM(CASE WHEN lang = \'en\' THEN 1 ELSE 0 END) AS en,
                MAX(scanned_at) AS last_scanned
             FROM page_registry'
        )->fetch();

        return [
            'total' => (int) ($row['total'] ?? 0),
            'pages' => (int) ($row['pages'] ?? 0),
            'products' => (int) ($row['products'] ?? 0),
            'articles' => (int) ($row['articles'] ?? 0),
            'indexable' => (int) ($row['indexable'] ?? 0),
            'noindex' => (int) ($row['noindex'] ?? 0),
            'fa' => (int) ($row['fa'] ?? 0),
            'en' => (int) ($row['en'] ?? 0),
            'last_scanned' => $row['last_scanned'] ?: null,
        ];
    }

    /**
     * @return array<string, string> relPath => absPath
     */
    private function discoverHtmlFiles(string $siteRoot): array
    {
        $files = [];
        $dirIter = new RecursiveDirectoryIterator($siteRoot, RecursiveDirectoryIterator::SKIP_DOTS);
        $filterIter = new \RecursiveCallbackFilterIterator(
            $dirIter,
            static function (\SplFileInfo $current) use ($siteRoot): bool {
                $name = $current->getFilename();
                if ($current->isDir()) {
                    if (str_starts_with($name, '.')) {
                        return false;
                    }
                    if (in_array($name, self::EXCLUDED_DIRS, true)) {
                        return false;
                    }
                    return true;
                }
                return $current->isFile() && strtolower($current->getExtension()) === 'html';
            }
        );

        $iterator = new RecursiveIteratorIterator($filterIter);
        foreach ($iterator as $fileInfo) {
            /** @var \SplFileInfo $fileInfo */
            $abs = $fileInfo->getRealPath();
            if ($abs === false) {
                continue;
            }
            $rel = ltrim(str_replace('\\', '/', substr($abs, strlen($siteRoot))), '/');
            $files[$rel] = $abs;
        }
        ksort($files);
        return $files;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseHtmlFile(string $relPath, string $absPath): array
    {
        $raw = (string) @file_get_contents($absPath);
        $mtime = (int) (@filemtime($absPath) ?: time());
        $hash = hash('sha256', $raw);

        $urlPath = self::pathToUrlPath($relPath);
        $type = $this->inferType($relPath);
        $lang = str_starts_with($relPath, 'en/') ? 'en' : 'fa';
        $title = '';
        $metaDescription = '';
        $noindex = basename($relPath) === '404.html';
        $canonical = '';
        $hreflang = [];
        $lastModified = gmdate('Y-m-d', $mtime);

        if ($raw !== '' && class_exists(DOMDocument::class)) {
            $prevUseErrors = libxml_use_internal_errors(true);
            $dom = new DOMDocument('1.0', 'UTF-8');
            $dom->loadHTML('<?xml encoding="utf-8" ?>' . $raw, LIBXML_NOWARNING | LIBXML_NOERROR);
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);

            $xpath = new DOMXPath($dom);

            $htmlNode = $xpath->query('//html')->item(0);
            if ($htmlNode instanceof \DOMElement && $htmlNode->hasAttribute('lang')) {
                $langAttr = strtolower(trim($htmlNode->getAttribute('lang')));
                if ($langAttr !== '') {
                    $lang = substr($langAttr, 0, 2);
                }
            }

            $titleNode = $xpath->query('//head/title')->item(0);
            if ($titleNode) {
                $title = trim((string) $titleNode->textContent);
            }

            foreach ($xpath->query('//head/meta') ?: [] as $metaNode) {
                if (!$metaNode instanceof \DOMElement) {
                    continue;
                }
                $name = strtolower(trim($metaNode->getAttribute('name')));
                $prop = strtolower(trim($metaNode->getAttribute('property')));
                $content = trim($metaNode->getAttribute('content'));

                if ($name === 'description') {
                    $metaDescription = $content;
                } elseif ($name === 'robots' && str_contains(strtolower($content), 'noindex')) {
                    $noindex = true;
                } elseif ($prop === 'article:modified_time' && preg_match('/^\d{4}-\d{2}-\d{2}/', $content, $m)) {
                    $lastModified = $m[0];
                }
            }

            foreach ($xpath->query('//head/link') ?: [] as $linkNode) {
                if (!$linkNode instanceof \DOMElement) {
                    continue;
                }
                $rel = strtolower(trim($linkNode->getAttribute('rel')));
                $href = trim($linkNode->getAttribute('href'));
                if ($rel === 'canonical') {
                    $canonical = $href;
                } elseif ($rel === 'alternate' && $linkNode->hasAttribute('hreflang') && $href !== '') {
                    $hl = trim($linkNode->getAttribute('hreflang'));
                    $hlPath = self::extractUrlPath($href);
                    $hreflang[] = [
                        'hreflang' => $hl,
                        'url_path' => $hlPath,
                    ];
                }
            }
        }

        // Compute hreflang pairing group key
        $hreflangGroup = '';
        if ($hreflang !== []) {
            $paths = array_values(array_unique(array_filter(array_column($hreflang, 'url_path'))));
            sort($paths);
            $hreflangGroup = $paths[0] ?? $urlPath;
        }

        return [
            'url_path' => $urlPath,
            'type' => $type,
            'lang' => $lang,
            'title' => $title !== '' ? $title : $relPath,
            'meta_description' => $metaDescription,
            'noindex' => $noindex,
            'canonical' => $canonical,
            'hreflang_group' => $hreflangGroup,
            'hreflang' => $hreflang,
            'last_modified' => $lastModified,
            'file_mtime' => $mtime,
            'file_hash' => $hash,
        ];
    }

    private function inferType(string $relPath): string
    {
        if (str_starts_with($relPath, 'products/')) {
            return 'product';
        }
        if (str_starts_with($relPath, 'articles/')) {
            return 'article';
        }
        return 'page';
    }

    public static function pathToUrlPath(string $relPath): string
    {
        $clean = ltrim(str_replace('\\', '/', $relPath), '/');
        if ($clean === '' || $clean === 'index.html') {
            return '/';
        }
        if (str_ends_with($clean, '/index.html')) {
            return '/' . substr($clean, 0, -strlen('index.html'));
        }
        if (str_ends_with($clean, '.html') && $clean !== '404.html') {
            return '/' . substr($clean, 0, -5);
        }
        return '/' . $clean;
    }

    private static function extractUrlPath(string $href): string
    {
        if (str_starts_with($href, '/')) {
            return $href;
        }
        $parsed = parse_url($href);
        $path = (string) ($parsed['path'] ?? '/');
        return str_starts_with($path, '/') ? $path : '/' . $path;
    }
}
