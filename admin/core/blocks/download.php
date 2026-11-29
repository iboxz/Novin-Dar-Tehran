<?php
declare(strict_types=1);

use NdtAdmin\Core\ArticleStore;
use NdtAdmin\Core\BlockRegistry;
use NdtAdmin\Core\View;

return [
    'type' => 'download',
    'order' => 165,
    'label' => 'کادر دانلود فایل / کاتالوگ',
    'category' => 'تعامل و تبدیل',
    'description' => 'کادر دانلود کاتالوگ، دفترچه راهنما یا فایل فنی PDF',
    'keywords' => ['download', 'pdf', 'catalog', 'دانلود', 'کاتالوگ', 'فایل'],
    'icon' => 'download',
    'defaults' => [
        'title' => 'دانلود کاتالوگ فنی',
        'description' => '',
        'file_url' => '',
        'button_label' => 'دریافت فایل',
        'file_meta' => 'PDF',
    ],
    'inspector' => [],
    'sanitize' => static function (array $block): ?array {
        $title = trim(strip_tags((string) ($block['title'] ?? '')));
        $url = trim((string) ($block['file_url'] ?? ''));
        $resolved = ArticleStore::resolveInlineHref($url, 'detail');
        if ($title === '' || $resolved === null) {
            return null;
        }
        return [
            'title' => $title,
            'description' => trim(strip_tags((string) ($block['description'] ?? ''))),
            'file_url' => $url,
            'button_label' => trim(strip_tags((string) ($block['button_label'] ?? 'دریافت فایل'))) ?: 'دریافت فایل',
            'file_meta' => trim(strip_tags((string) ($block['file_meta'] ?? 'PDF'))),
        ];
    },
    'extractText' => static function (array $block): array {
        return [(string) ($block['title'] ?? ''), (string) ($block['description'] ?? '')];
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $title = trim((string) ($block['title'] ?? ''));
        $url = trim((string) ($block['file_url'] ?? ''));
        $resolved = ArticleStore::resolveInlineHref($url, 'detail');
        if ($title === '' || $resolved === null) {
            return '';
        }
        $desc = trim((string) ($block['description'] ?? ''));
        $btnLbl = trim((string) ($block['button_label'] ?? 'دریافت فایل')) ?: 'دریافت فایل';
        $meta = trim((string) ($block['file_meta'] ?? ''));
        $extAttr = !empty($resolved['external']) ? ' target="_blank" rel="noopener noreferrer nofollow"' : ' download';

        $out = [$indent . '<aside class="article-download">'];
        $out[] = $indent . '  <div class="article-download-copy">';
        $out[] = $indent . '    <h4 class="article-download-title">' . View::e($title) . '</h4>';
        if ($desc !== '') {
            $out[] = $indent . '    <p>' . BlockRegistry::renderRunsHtml([], $desc, 'detail') . '</p>';
        }
        if ($meta !== '') {
            $out[] = $indent . '    <span class="article-download-meta">' . View::e($meta) . '</span>';
        }
        $out[] = $indent . '  </div>';
        $out[] = $indent . '  <a class="btn btn--secondary" href="' . View::e($resolved['href']) . '"' . $extAttr . '>' . View::e($btnLbl) . '</a>';
        $out[] = $indent . '</aside>';
        return implode("\n", $out);
    },
];
