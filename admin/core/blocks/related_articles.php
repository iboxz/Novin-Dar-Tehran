<?php
declare(strict_types=1);

use NdtAdmin\Core\View;

return [
    'type' => 'related_articles',
    'order' => 140,
    'label' => 'پیشنهاد مقالات مرتبط',
    'category' => 'تعامل و تبدیل',
    'description' => 'کادر پیوند به ۱ تا ۳ مقالهٔ مرتبط در میانهٔ متن',
    'keywords' => ['related', 'articles', 'links', 'مرتبط', 'مقاله'],
    'icon' => 'links',
    'defaults' => [
        'heading' => 'همچنین بخوانید',
        'slugs' => [],
    ],
    'inspector' => [],
    'sanitize' => static function (array $block): ?array {
        $slugs = array_values(array_unique(array_filter(array_map(
            static fn ($s): string => preg_replace('/[^a-z0-9-]/', '', strtolower(trim((string) $s))) ?: '',
            (array) ($block['slugs'] ?? [])
        ))));
        if ($slugs === []) {
            return null;
        }
        return [
            'heading' => trim(strip_tags((string) ($block['heading'] ?? 'همچنین بخوانید'))) ?: 'همچنین بخوانید',
            'slugs' => array_slice($slugs, 0, 3),
        ];
    },
    'extractText' => static function (array $block): array {
        return [(string) ($block['heading'] ?? '')];
    },
    'renderHtml' => static function (array $block, string $indent, array $context): string {
        $slugs = (array) ($block['slugs'] ?? []);
        if ($slugs === []) {
            return '';
        }
        $artMap = is_array($context['articles_map'] ?? null) ? $context['articles_map'] : [];
        $heading = trim((string) ($block['heading'] ?? 'همچنین بخوانید')) ?: 'همچنین بخوانید';
        $links = [];
        foreach ($slugs as $s) {
            $s = trim((string) $s);
            if ($s === '') {
                continue;
            }
            $title = isset($artMap[$s]['title']) ? (string) $artMap[$s]['title'] : $s;
            $links[] = $indent . '    <li><a href="./' . View::e($s) . '.html">' . View::e($title) . '</a></li>';
        }
        if ($links === []) {
            return '';
        }
        return $indent . "<aside class=\"article-inline-related\">\n"
            . $indent . '  <h4 class="article-inline-related-heading">' . View::e($heading) . "</h4>\n"
            . $indent . "  <ul>\n"
            . implode("\n", $links) . "\n"
            . $indent . "  </ul>\n"
            . $indent . '</aside>';
    },
];
