<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use DOMDocument;
use RuntimeException;

/**
 * Sitemap generator & validator backed by Registry + SafeWriter.
 * Exposes public Sitemap::rebuild() so Phases 2-5 can trigger automatic updates.
 */
final class Sitemap
{
    public const MAX_URLS_PER_SITEMAP = 50000;
    public const MAX_BYTES_PER_SITEMAP = 50 * 1024 * 1024; // 50 MB

    private static ?self $defaultInstance = null;

    public function __construct(
        private readonly Config $config,
        private readonly Database $db,
        private readonly Registry $registry,
        private readonly SafeWriter $writer,
        private readonly AuditLog $audit,
        private readonly Logger $logger
    ) {
        self::$defaultInstance = $this;
    }

    /**
     * Global static entrypoint required for future phases (2-5) after any CRUD change.
     *
     * @return array{ok: bool, url_count: int, is_index: bool, files: array<string, string>, diff: array<int, array<string, mixed>>, errors: array<int, string>}
     */
    public static function rebuild(?string $baseUrl = null, bool $write = true, int $actorUserId = 0, string $actorUsername = 'system'): array
    {
        if (self::$defaultInstance === null) {
            throw new RuntimeException('سرویس Sitemap هنوز مقداردهی اولیه نشده است.');
        }
        return self::$defaultInstance->generate($baseUrl, $write, $actorUserId, $actorUsername);
    }

    /**
     * @return array{ok: bool, url_count: int, is_index: bool, files: array<string, string>, diff: array<int, array<string, mixed>>, errors: array<int, string>}
     */
    public function generate(
        ?string $baseUrl = null,
        bool $write = true,
        int $actorUserId = 0,
        string $actorUsername = 'system',
        int $maxUrlsPerFile = self::MAX_URLS_PER_SITEMAP
    ): array {
        $resolvedBaseUrl = Validator::normalizeBaseUrl($baseUrl ?? (string) $this->db->getSetting('base_url', ''));
        if ($resolvedBaseUrl === '') {
            $resolvedBaseUrl = Validator::detectRequestBaseUrl();
        }
        $urlError = Validator::validateBaseUrl($resolvedBaseUrl);
        if ($urlError !== null) {
            return [
                'ok' => false,
                'url_count' => 0,
                'is_index' => false,
                'files' => [],
                'diff' => [],
                'errors' => [$urlError],
            ];
        }

        // Refresh registry before generating
        $this->registry->scan();
        $entries = $this->registry->all(null, null, true);

        // Filter out any admin/404 paths defensively
        $indexable = [];
        foreach ($entries as $entry) {
            $urlPath = (string) $entry['url_path'];
            if (
                $urlPath === '/404.html' ||
                str_starts_with($urlPath, '/admin') ||
                !empty($entry['noindex'])
            ) {
                continue;
            }
            $indexable[] = $entry;
        }

        $imageMap = $this->collectPageImages($resolvedBaseUrl, $indexable);
        $filesToWrite = $this->buildXmlDocuments($resolvedBaseUrl, $indexable, max(1, $maxUrlsPerFile), $imageMap);
        $errors = [];

        foreach ($filesToWrite as $relPath => $xml) {
            $validation = self::validateXml($xml, $resolvedBaseUrl);
            if ($validation !== null) {
                $errors[] = $relPath . ': ' . $validation;
            }
        }

        if ($errors !== []) {
            return [
                'ok' => false,
                'url_count' => count($indexable),
                'is_index' => count($filesToWrite) > 1,
                'files' => $filesToWrite,
                'diff' => [],
                'errors' => $errors,
            ];
        }

        $currentMain = $this->writer->readSiteFile('sitemap.xml') ?? '';
        $newMain = $filesToWrite['sitemap.xml'] ?? '';
        $diff = SafeWriter::computeDiff($currentMain, $newMain);

        if ($write) {
            foreach ($filesToWrite as $relPath => $xml) {
                $this->writer->writeSiteFile($relPath, $xml);
            }
            $this->db->setSetting('last_sitemap_build', gmdate('Y-m-d\TH:i:s\Z'));
            $this->db->setSetting('last_sitemap_count', (string) count($indexable));
            $this->audit->record($actorUserId ?: null, $actorUsername, 'sitemap_rebuild', 'sitemap', 'sitemap.xml', [
                'url_count' => count($indexable),
                'is_index' => count($filesToWrite) > 1,
                'files' => array_keys($filesToWrite),
            ]);
            $this->logger->info('sitemap', 'Sitemap rebuilt', [
                'url_count' => count($indexable),
                'files' => array_keys($filesToWrite),
            ]);
        }

        return [
            'ok' => true,
            'url_count' => count($indexable),
            'is_index' => count($filesToWrite) > 1,
            'files' => $filesToWrite,
            'diff' => $diff,
            'errors' => [],
        ];
    }

    /**
     * Validate generated XML structure and ensure no placeholder domain leaked in.
     */
    public static function validateXml(string $xml, string $expectedBaseUrl = ''): ?string
    {
        if (trim($xml) === '') {
            return 'خروجی XML خالی است.';
        }
        if (str_contains(strtoupper($xml), 'YOUR-DOMAIN.COM') || str_contains(strtoupper($xml), 'PLACEHOLDER')) {
            return 'در خروجی XML همچنان نشانی نمونه (YOUR-DOMAIN.com یا PLACEHOLDER) وجود دارد.';
        }
        if (!class_exists(DOMDocument::class) || !function_exists('libxml_use_internal_errors')) {
            if (!preg_match('/<(urlset|sitemapindex)\b/i', $xml)) {
                return 'ریشهٔ XML باید urlset یا sitemapindex باشد.';
            }
            if ($expectedBaseUrl !== '' && preg_match_all('/<loc>([^<]+)<\/loc>/i', $xml, $locMatches)) {
                foreach ($locMatches[1] as $rawLoc) {
                    $val = trim(html_entity_decode($rawLoc, ENT_XML1 | ENT_QUOTES, 'UTF-8'));
                    if (!str_starts_with($val, $expectedBaseUrl)) {
                        return 'نشانی نامعتبر در تگ loc: ' . $val;
                    }
                }
            }
            return null;
        }

        $prev = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $loaded = $dom->loadXML($xml);
        $xmlErrors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$loaded || $xmlErrors !== []) {
            return 'ساختار XML معتبر نیست.';
        }

        $rootName = $dom->documentElement?->localName ?? '';
        if (!in_array($rootName, ['urlset', 'sitemapindex'], true)) {
            return 'ریشهٔ XML باید urlset یا sitemapindex باشد.';
        }

        if ($expectedBaseUrl !== '') {
            $locs = $dom->getElementsByTagName('loc');
            foreach ($locs as $loc) {
                $val = trim((string) $loc->textContent);
                if (!str_starts_with($val, $expectedBaseUrl)) {
                    return 'نشانی نامعتبر در تگ loc: ' . $val;
                }
            }
        }

        return null;
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     * @param array<string, string> $imageMap
     * @return array<string, string>
     */
    private function buildXmlDocuments(string $baseUrl, array $entries, int $maxUrlsPerFile, array $imageMap = []): array
    {
        // Build individual <url> blocks first so we can check both URL count and 50MB byte size
        $urlBlocks = [];
        foreach ($entries as $entry) {
            $urlBlocks[] = $this->renderUrlBlock($baseUrl, $entry, $imageMap[(string) $entry['url_path']] ?? '');
        }

        $singleXml = $this->wrapUrlset(implode('', $urlBlocks));
        if (count($urlBlocks) <= $maxUrlsPerFile && strlen($singleXml) <= self::MAX_BYTES_PER_SITEMAP) {
            return ['sitemap.xml' => $singleXml];
        }

        // Split into multiple sitemap-N.xml files and create a <sitemapindex> in sitemap.xml
        $chunks = [];
        $currentChunk = '';
        $currentCount = 0;
        $headerBytes = strlen($this->wrapUrlset(''));

        foreach ($urlBlocks as $block) {
            $blockBytes = strlen($block);
            if (
                $currentCount > 0 &&
                ($currentCount >= $maxUrlsPerFile || ($headerBytes + strlen($currentChunk) + $blockBytes) > self::MAX_BYTES_PER_SITEMAP)
            ) {
                $chunks[] = $this->wrapUrlset($currentChunk);
                $currentChunk = '';
                $currentCount = 0;
            }
            $currentChunk .= $block;
            $currentCount++;
        }
        if ($currentChunk !== '' || $chunks === []) {
            $chunks[] = $this->wrapUrlset($currentChunk);
        }

        $files = [];
        $indexEntries = '';
        $today = gmdate('Y-m-d');
        foreach ($chunks as $idx => $chunkXml) {
            $fileName = 'sitemap-' . ($idx + 1) . '.xml';
            $files[$fileName] = $chunkXml;
            $loc = $this->xmlEscape($baseUrl . '/' . $fileName);
            $indexEntries .= "  <sitemap>\n    <loc>{$loc}</loc>\n    <lastmod>{$today}</lastmod>\n  </sitemap>\n";
        }

        $files['sitemap.xml'] = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<sitemapindex xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n"
            . $indexEntries
            . "</sitemapindex>\n";

        return $files;
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function renderUrlBlock(string $baseUrl, array $entry, string $imageUrl = ''): string
    {
        $urlPath = (string) $entry['url_path'];
        $loc = $this->xmlEscape($baseUrl . $urlPath);
        $lastmod = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($entry['last_modified'] ?? ''))
            ? (string) $entry['last_modified']
            : gmdate('Y-m-d');

        $block = "  <url>\n";
        $block .= "    <loc>{$loc}</loc>\n";
        $block .= "    <lastmod>{$lastmod}</lastmod>\n";

        $alternates = $entry['hreflang'] ?? [];
        if (is_array($alternates)) {
            foreach ($alternates as $alt) {
                $hl = trim((string) ($alt['hreflang'] ?? ''));
                $altPath = (string) ($alt['url_path'] ?? '');
                if ($hl !== '' && $altPath !== '') {
                    $altHref = $this->xmlEscape($baseUrl . $altPath);
                    $hlEsc = $this->xmlEscape($hl);
                    $block .= "    <xhtml:link rel=\"alternate\" hreflang=\"{$hlEsc}\" href=\"{$altHref}\"/>\n";
                }
            }
        }

        if ($imageUrl !== '') {
            $imgEsc = $this->xmlEscape($imageUrl);
            $titleEsc = $this->xmlEscape((string) ($entry['title'] ?? ''));
            $block .= "    <image:image>\n";
            $block .= "      <image:loc>{$imgEsc}</image:loc>\n";
            if ($titleEsc !== '') {
                $block .= "      <image:title>{$titleEsc}</image:title>\n";
            }
            $block .= "    </image:image>\n";
        }

        $block .= "  </url>\n";
        return $block;
    }

    /**
     * @param array<int, array<string, mixed>> $entries
     * @return array<string, string> url_path => absolute image URL
     */
    private function collectPageImages(string $baseUrl, array $entries): array
    {
        $map = [];
        try {
            $rows = $this->db->pdo()->query("SELECT slug, data_json FROM products WHERE status = 'published'")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $data = json_decode((string) ($r['data_json'] ?? '{}'), true);
                if (is_array($data)) {
                    $cover = trim((string) ($data['cover_image'] ?? ($data['seo']['og_image'] ?? '')));
                    if ($cover !== '' && !str_contains(strtoupper($cover), 'PLACEHOLDER')) {
                        $urlPath = '/products/' . $r['slug'];
                        $map[$urlPath] = $baseUrl . '/assets/projects-images/' . ltrim(basename($cover), '/');
                    }
                }
            }
            $artRows = $this->db->pdo()->query("SELECT slug, data_json FROM articles WHERE status = 'published'")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($artRows as $ar) {
                $data = json_decode((string) ($ar['data_json'] ?? '{}'), true);
                if (is_array($data)) {
                    $cover = trim((string) ($data['cover_image'] ?? ($data['seo']['og_image'] ?? '')));
                    if ($cover !== '' && !str_contains(strtoupper($cover), 'PLACEHOLDER')) {
                        $urlPath = '/articles/' . $ar['slug'];
                        $map[$urlPath] = $baseUrl . '/assets/projects-images/' . ltrim(basename($cover), '/');
                    }
                }
            }
        } catch (\Throwable) {
        }

        foreach ($entries as $entry) {
            $urlPath = (string) ($entry['url_path'] ?? '');
            $relPath = (string) ($entry['path'] ?? '');
            if ($urlPath === '' || $relPath === '' || isset($map[$urlPath])) {
                continue;
            }
            $html = $this->writer->readSiteFile($relPath) ?? '';
            if (preg_match('/<meta\b[^>]*property=["\']og:image["\'][^>]*content=["\']([^"\']+)["\']/i', $html, $m)) {
                $rawImg = trim($m[1]);
                if ($rawImg !== '' && !str_contains(strtoupper($rawImg), 'PLACEHOLDER')) {
                    $parsedPath = (string) parse_url($rawImg, PHP_URL_PATH);
                    if ($parsedPath !== '') {
                        $map[$urlPath] = $baseUrl . '/' . ltrim($parsedPath, '/');
                    }
                }
            }
        }

        return $map;
    }

    private function wrapUrlset(string $innerBlocks): string
    {
        return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\"\n"
            . "        xmlns:xhtml=\"http://www.w3.org/1999/xhtml\"\n"
            . "        xmlns:image=\"http://www.google.com/schemas/sitemap-image/1.1\">\n"
            . $innerBlocks
            . "</urlset>\n";
    }

    private function xmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
