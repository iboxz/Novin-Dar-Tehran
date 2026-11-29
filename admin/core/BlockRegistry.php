<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

/**
 * Extensible Block Registry for Article & Rich Content Blocks.
 * Auto-discovers single-file block descriptors under core/blocks/*.php.
 * Strict XSS & CSP safety: zero inline style attributes, zero raw unwhitelisted HTML.
 */
final class BlockRegistry
{
    /** @var array<string, array<string, mixed>>|null */
    private static ?array $cache = null;

    /** @var array<int, string> */
    public const ALLOWED_INKS = ['', 'accent', 'muted', 'ok', 'warn', 'err'];

    /** @var array<int, string> */
    public const ALLOWED_ALIGNS = ['', 'start', 'center', 'end'];

    /** @var array<int, string> */
    public const ALLOWED_WIDTHS = ['', 'normal', 'wide', 'full'];

    /** @var array<int, string> */
    public const ALLOWED_BGS = ['', 'surface', 'tint', 'accent'];

    /** @var array<int, string> */
    public const ALLOWED_PY = ['', 'sm', 'md', 'lg'];

    /**
     * Load and cache all block descriptors from core/blocks/*.php.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $dir = __DIR__ . DIRECTORY_SEPARATOR . 'blocks';
        $items = [];
        if (is_dir($dir)) {
            $files = glob($dir . DIRECTORY_SEPARATOR . '*.php') ?: [];
            sort($files, SORT_STRING);
            foreach ($files as $file) {
                $def = require $file;
                if (is_array($def) && !empty($def['type'])) {
                    $items[(string) $def['type']] = $def;
                }
            }
        }

        uasort($items, static function (array $a, array $b): int {
            return ((int) ($a['order'] ?? 999)) <=> ((int) ($b['order'] ?? 999));
        });

        self::$cache = $items;
        return self::$cache;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(string $type): ?array
    {
        $all = self::all();
        if ($type === 'list') {
            return $all['bullet_list'] ?? null;
        }
        return $all[$type] ?? null;
    }

    /**
     * All supported registered block type keys (plus legacy list & raw_locked).
     *
     * @return array<int, string>
     */
    public static function allowedTypes(): array
    {
        $keys = array_keys(self::all());
        $keys[] = 'list';
        $keys[] = 'raw_locked';
        return array_values(array_unique($keys));
    }

    /**
     * Export client-safe block palette & inspector schemas (no PHP callables).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function clientSchemas(): array
    {
        $out = [];
        foreach (self::all() as $type => $def) {
            if (!empty($def['hidden_from_palette'])) {
                continue;
            }
            $out[] = [
                'type' => (string) $type,
                'label' => (string) ($def['label'] ?? $type),
                'category' => (string) ($def['category'] ?? 'محتوا'),
                'description' => (string) ($def['description'] ?? ''),
                'keywords' => array_values((array) ($def['keywords'] ?? [])),
                'icon' => (string) ($def['icon'] ?? 'text'),
                'defaults' => is_array($def['defaults'] ?? null) ? $def['defaults'] : [],
                'inspector' => is_array($def['inspector'] ?? null) ? $def['inspector'] : [],
            ];
        }
        return $out;
    }

    /**
     * Sanitize common block wrapper props (`align`, `width`, `bg`, `py`, `anchor`, `hidden`).
     *
     * @param array<string, mixed> $block
     * @return array<string, mixed>
     */
    public static function sanitizeProps(array $block): array
    {
        $raw = is_array($block['props'] ?? null) ? $block['props'] : [];
        $align = (string) ($raw['align'] ?? ($block['align'] ?? ''));
        $width = (string) ($raw['width'] ?? ($block['width_mode'] ?? ''));
        $bg = (string) ($raw['bg'] ?? ($block['bg'] ?? ''));
        $py = (string) ($raw['py'] ?? ($block['py'] ?? ''));
        $anchorRaw = trim((string) ($raw['anchor'] ?? ($block['anchor'] ?? '')));
        $anchor = preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,48}$/', $anchorRaw) ? $anchorRaw : '';
        $hidden = !empty($raw['hidden']) || !empty($block['hidden']);

        $props = [];
        if (in_array($align, self::ALLOWED_ALIGNS, true) && $align !== '') {
            $props['align'] = $align;
        }
        if (in_array($width, self::ALLOWED_WIDTHS, true) && $width !== '') {
            $props['width'] = $width;
        }
        if (in_array($bg, self::ALLOWED_BGS, true) && $bg !== '') {
            $props['bg'] = $bg;
        }
        if (in_array($py, self::ALLOWED_PY, true) && $py !== '') {
            $props['py'] = $py;
        }
        if ($anchor !== '') {
            $props['anchor'] = $anchor;
        }
        if ($hidden) {
            $props['hidden'] = true;
        }
        return $props;
    }

    /**
     * Sanitize structured inline runs cleanly (zero raw HTML, safe hrefs).
     *
     * @param mixed $rawRuns
     * @return array<int, array<string, mixed>>
     */
    public static function sanitizeRuns(mixed $rawRuns, string $fallbackText = ''): array
    {
        if (!is_array($rawRuns) || $rawRuns === []) {
            return $fallbackText !== '' ? self::markdownToRuns($fallbackText) : [];
        }

        $out = [];
        foreach ($rawRuns as $item) {
            if (!is_array($item)) {
                continue;
            }
            $val = str_replace("\0", '', (string) ($item['v'] ?? ($item['text'] ?? '')));
            if ($val === '') {
                continue;
            }
            $run = ['v' => $val];
            foreach (['bold', 'em', 'u', 's', 'mark', 'code', 'sup', 'sub', 'ltr', 'nofollow'] as $flag) {
                if (!empty($item[$flag])) {
                    $run[$flag] = true;
                }
            }
            $ink = (string) ($item['ink'] ?? '');
            if ($ink !== '' && in_array($ink, self::ALLOWED_INKS, true)) {
                $run['ink'] = $ink;
            }
            $href = trim((string) ($item['href'] ?? ''));
            if ($href !== '') {
                $resolved = ArticleStore::resolveInlineHref($href, 'detail');
                if ($resolved !== null) {
                    $run['href'] = $href;
                    if (($item['target'] ?? '') === '_blank') {
                        $run['target'] = '_blank';
                    }
                }
            }
            $out[] = $run;
        }

        return $out;
    }

    /**
     * Lossless conversion of legacy inline markdown (`**bold**`, `*em*`, `[label](url)`) to structured runs.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function markdownToRuns(string $text): array
    {
        $src = str_replace("\0", '', $text);
        if ($src === '') {
            return [];
        }

        $runs = [];
        $pattern = '/(\[([^\[\]\r\n]+)\]\(([^()\s\r\n]+)\)|\*\*([^*\r\n]+)\*\*|\*([^*\r\n]+)\*)/u';
        $offset = 0;

        if (preg_match_all($pattern, $src, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $i => $fullMatch) {
                $matchStart = (int) $fullMatch[1];
                $matchStr = (string) $fullMatch[0];
                if ($matchStart > $offset) {
                    $runs[] = ['v' => substr($src, $offset, $matchStart - $offset)];
                }

                $linkLabel = (string) ($matches[2][$i][0] ?? '');
                $linkUrl = (string) ($matches[3][$i][0] ?? '');
                $boldText = (string) ($matches[4][$i][0] ?? '');
                $emText = (string) ($matches[5][$i][0] ?? '');

                if ($linkLabel !== '' && $linkUrl !== '') {
                    $resolved = ArticleStore::resolveInlineHref($linkUrl, 'detail');
                    if ($resolved !== null) {
                        $run = ['v' => $linkLabel, 'href' => $linkUrl];
                        if (!empty($resolved['external'])) {
                            $run['target'] = '_blank';
                            $run['nofollow'] = true;
                        }
                        $runs[] = $run;
                    } else {
                        $runs[] = ['v' => $linkLabel];
                    }
                } elseif ($boldText !== '') {
                    $runs[] = ['v' => $boldText, 'bold' => true];
                } elseif ($emText !== '') {
                    $runs[] = ['v' => $emText, 'em' => true];
                } else {
                    $runs[] = ['v' => $matchStr];
                }

                $offset = $matchStart + strlen($matchStr);
            }
        }

        if ($offset < strlen($src)) {
            $runs[] = ['v' => substr($src, $offset)];
        }

        return $runs;
    }

    /**
     * Extract clean plain text from structured runs.
     *
     * @param array<int, array<string, mixed>> $runs
     */
    public static function runsToPlainText(array $runs): string
    {
        $parts = [];
        foreach ($runs as $r) {
            if (is_array($r) && isset($r['v'])) {
                $parts[] = (string) $r['v'];
            }
        }
        return trim(implode('', $parts));
    }

    /**
     * Render structured inline runs (or legacy markdown fallback) safely as whitelisted HTML.
     * Strict CSP & XSS protection: every string is HTML-escaped via View::e().
     *
     * @param mixed $runs
     */
    public static function renderRunsHtml(mixed $runs, string $fallbackText = '', string $context = 'detail'): string
    {
        if (!is_array($runs) || $runs === []) {
            return ArticleStore::renderInlineMarkdown($fallbackText, $context);
        }

        $html = '';
        foreach ($runs as $run) {
            if (!is_array($run)) {
                continue;
            }
            $rawVal = (string) ($run['v'] ?? '');
            if ($rawVal === '') {
                continue;
            }
            $inner = View::e($rawVal);

            if (!empty($run['code'])) {
                $inner = '<code>' . $inner . '</code>';
            }
            if (!empty($run['sup'])) {
                $inner = '<sup>' . $inner . '</sup>';
            } elseif (!empty($run['sub'])) {
                $inner = '<sub>' . $inner . '</sub>';
            }
            if (!empty($run['bold'])) {
                $inner = '<strong>' . $inner . '</strong>';
            }
            if (!empty($run['em'])) {
                $inner = '<em>' . $inner . '</em>';
            }
            if (!empty($run['u'])) {
                $inner = '<u>' . $inner . '</u>';
            }
            if (!empty($run['s'])) {
                $inner = '<s>' . $inner . '</s>';
            }
            if (!empty($run['mark'])) {
                $inner = '<mark class="ndt-mark-soft">' . $inner . '</mark>';
            }
            $ink = (string) ($run['ink'] ?? '');
            if ($ink !== '' && in_array($ink, self::ALLOWED_INKS, true)) {
                $inner = '<span class="ndt-ink-' . View::e($ink) . '">' . $inner . '</span>';
            }
            if (!empty($run['ltr'])) {
                $inner = '<bdi dir="ltr">' . $inner . '</bdi>';
            }

            $hrefRaw = trim((string) ($run['href'] ?? ''));
            if ($hrefRaw !== '') {
                $resolved = ArticleStore::resolveInlineHref($hrefRaw, $context);
                if ($resolved !== null) {
                    $attrs = 'href="' . View::e($resolved['href']) . '"';
                    $openNew = ($run['target'] ?? '') === '_blank' || (!isset($run['target']) && !empty($resolved['external']));
                    if ($openNew && !$resolved['is_tel']) {
                        $attrs .= ' target="_blank"';
                        $relParts = ['noopener', 'noreferrer'];
                        if (!empty($run['nofollow']) || !isset($run['nofollow'])) {
                            $relParts[] = 'nofollow';
                        }
                        $attrs .= ' rel="' . implode(' ', $relParts) . '"';
                    } elseif (!empty($run['nofollow']) && !empty($resolved['external'])) {
                        $attrs .= ' rel="nofollow"';
                    }
                    $inner = '<a ' . $attrs . '>' . $inner . '</a>';
                }
            }

            $html .= $inner;
        }

        return $html;
    }

    /**
     * Sanitize any block through its descriptor + shared wrapper props.
     *
     * @param array<string, mixed> $block
     * @param array<string, mixed> $context
     * @return array<string, mixed>|null
     */
    public static function sanitizeBlock(array $block, string $fallbackId, array $context = []): ?array
    {
        $type = (string) ($block['type'] ?? 'paragraph');
        if ($type === 'list') {
            $type = (($block['style'] ?? 'bullet') === 'ordered') ? 'ordered_list' : 'bullet_list';
        }
        if ($type === 'raw_locked') {
            $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($block['id'] ?? '')) ?: $fallbackId;
            $existingRawById = is_array($context['existing_raw'] ?? null) ? $context['existing_raw'] : [];
            if (isset($existingRawById[$id])) {
                return ['id' => $id, 'type' => 'raw_locked', 'html' => $existingRawById[$id]];
            }
            return null;
        }

        $def = self::get($type);
        if ($def === null || !is_callable($def['sanitize'] ?? null)) {
            return null;
        }

        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($block['id'] ?? '')) ?: $fallbackId;
        $sanitized = ($def['sanitize'])($block, $context);
        if (!is_array($sanitized)) {
            return null;
        }

        $sanitized['id'] = $id;
        $sanitized['type'] = (string) ($def['type'] ?? $type);
        $props = self::sanitizeProps($block);
        if ($props !== []) {
            $sanitized['props'] = $props;
        }
        return $sanitized;
    }

    /**
     * Extract plain searchable/word-count strings from any block.
     *
     * @param array<string, mixed> $block
     * @return array<int, string>
     */
    public static function extractText(array $block): array
    {
        $type = (string) ($block['type'] ?? 'paragraph');
        if ($type === 'raw_locked') {
            $plain = trim(strip_tags((string) ($block['html'] ?? '')));
            return $plain !== '' ? [$plain] : [];
        }
        $def = self::get($type);
        if ($def !== null && is_callable($def['extractText'] ?? null)) {
            return array_values(array_filter(array_map(
                static fn ($v): string => ArticleStore::stripMarkdown((string) $v),
                (array) ($def['extractText'])($block)
            ), static fn (string $v): bool => $v !== ''));
        }
        return [];
    }

    /**
     * Render a single block to safe HTML wrapped cleanly with Inspector CSS classes when set.
     *
     * @param array<string, mixed> $block
     * @param array<string, mixed> $context
     */
    public static function renderBlockHtml(array $block, string $indent = '            ', array $context = []): string
    {
        $props = is_array($block['props'] ?? null) ? $block['props'] : [];
        if (!empty($props['hidden']) || !empty($block['hidden'])) {
            return '';
        }

        $type = (string) ($block['type'] ?? 'paragraph');
        if ($type === 'raw_locked') {
            return (string) ($block['html'] ?? '');
        }

        $def = self::get($type);
        if ($def === null || !is_callable($def['renderHtml'] ?? null)) {
            return '';
        }

        $innerHtml = (string) ($def['renderHtml'])($block, $indent, $context);
        if ($innerHtml === '') {
            return '';
        }

        $classes = [];
        foreach (['align' => 'ndt-blk-align-', 'width' => 'ndt-blk-w-', 'bg' => 'ndt-blk-bg-', 'py' => 'ndt-blk-py-'] as $pKey => $prefix) {
            if (!empty($props[$pKey])) {
                $classes[] = $prefix . View::e((string) $props[$pKey]);
            }
        }
        $anchor = (string) ($props['anchor'] ?? '');
        if ($classes === [] && $anchor === '') {
            return $innerHtml;
        }

        $clsAttr = $classes !== [] ? (' class="' . implode(' ', $classes) . '"') : '';
        $idAttr = $anchor !== '' ? (' id="' . View::e($anchor) . '"') : '';
        return $indent . "<div{$idAttr}{$clsAttr}>\n" . $innerHtml . "\n" . $indent . '</div>';
    }
}
