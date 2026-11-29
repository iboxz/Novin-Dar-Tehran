<?php
declare(strict_types=1);

use NdtAdmin\Core\View;

return [
    'type' => 'toc',
    'order' => 170,
    'label' => 'فهرست مطالب درون‌متنی',
    'category' => 'چیدمان و ابزار',
    'description' => 'نمایش خودکار فهرست بخش‌های مقاله (H2) در داخل متن',
    'keywords' => ['toc', 'contents', 'فهرست مطالب', 'سرفصل'],
    'icon' => 'toc',
    'defaults' => [
        'title' => 'در این راهنما می‌خوانید',
    ],
    'inspector' => [],
    'sanitize' => static function (array $block): array {
        return [
            'title' => trim(strip_tags((string) ($block['title'] ?? 'در این راهنما می‌خوانید'))) ?: 'در این راهنما می‌خوانید',
        ];
    },
    'extractText' => static fn (array $block): array => [(string) ($block['title'] ?? '')],
    'renderHtml' => static function (array $block, string $indent, array $context): string {
        $toc = (array) ($context['toc'] ?? []);
        if ($toc === []) {
            return '';
        }
        $title = trim((string) ($block['title'] ?? 'در این راهنما می‌خوانید')) ?: 'در این راهنما می‌خوانید';
        $out = [
            $indent . '<nav class="article-inline-toc" aria-label="' . View::e($title) . '">',
            $indent . '  <h3 class="article-inline-toc-title">' . View::e($title) . '</h3>',
            $indent . '  <ol>',
        ];
        foreach ($toc as $item) {
            if (!is_array($item)) {
                continue;
            }
            $out[] = $indent . '    <li><a href="#' . View::e((string) ($item['id'] ?? '')) . '"><span class="article-toc-num">' . View::e((string) ($item['num'] ?? '')) . '</span><span>' . View::e((string) ($item['title'] ?? '')) . '</span></a></li>';
        }
        $out[] = $indent . '  </ol>';
        $out[] = $indent . '</nav>';
        return implode("\n", $out);
    },
];
