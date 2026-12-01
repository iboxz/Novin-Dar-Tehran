<?php
declare(strict_types=1);

use NdtAdmin\Core\View;

return [
    'type' => 'gallery',
    'order' => 75,
    'label' => 'گالری تصاویر',
    'category' => 'رسانه و نمایش',
    'description' => 'چند تصویر کنار هم (۲ یا ۳ ستونه) برای نمایش نمونه‌کارها',
    'keywords' => ['gallery', 'grid', 'photos', 'گالری', 'آلبوم'],
    'icon' => 'gallery',
    'defaults' => [
        'columns' => 2,
        'items' => [],
    ],
    'inspector' => [
        [
            'key' => 'columns',
            'label' => 'تعداد ستون‌ها در دسکتاپ',
            'type' => 'select',
            'options' => [
                '2' => '۲ ستون',
                '3' => '۳ ستون',
            ],
        ],
    ],
    'sanitize' => static function (array $block, array $context): ?array {
        $cols = (int) ($block['columns'] ?? 2);
        if (!in_array($cols, [2, 3], true)) {
            $cols = 2;
        }
        $items = [];
        foreach ((array) ($block['items'] ?? []) as $it) {
            if (!is_array($it)) {
                continue;
            }
            $rawSrc = (string) preg_replace('/[?#].*$/', '', trim((string) ($it['src'] ?? '')));
            $src = basename($rawSrc);
            if ($src === '') {
                continue;
            }
            $w = (int) ($it['width'] ?? 1200);
            $h = (int) ($it['height'] ?? 896);
            if (isset($context['resolveDimensions']) && is_callable($context['resolveDimensions'])) {
                [$w, $h] = ($context['resolveDimensions'])($src, $w, $h);
            }
            $items[] = [
                'src' => $src,
                'alt' => trim(strip_tags((string) ($it['alt'] ?? ''))),
                'caption' => trim(strip_tags((string) ($it['caption'] ?? ''))),
                'width' => max(120, $w),
                'height' => max(120, $h),
            ];
        }
        if ($items === []) {
            return null;
        }
        return [
            'columns' => $cols,
            'items' => array_slice($items, 0, 12),
        ];
    },
    'extractText' => static function (array $block): array {
        $parts = [];
        foreach ((array) ($block['items'] ?? []) as $it) {
            if (is_array($it) && !empty($it['caption'])) {
                $parts[] = (string) $it['caption'];
            }
        }
        return $parts;
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $items = (array) ($block['items'] ?? []);
        if ($items === []) {
            return '';
        }
        $cols = ((int) ($block['columns'] ?? 2)) === 3 ? 3 : 2;
        $cards = [];
        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $rawSrc = (string) preg_replace('/[?#].*$/', '', trim((string) ($it['src'] ?? '')));
            $src = basename($rawSrc);
            if ($src === '') {
                continue;
            }
            $alt = trim((string) ($it['alt'] ?? ''));
            $cap = trim((string) ($it['caption'] ?? ''));
            $w = max(120, (int) ($it['width'] ?? 1200));
            $h = max(120, (int) ($it['height'] ?? 896));
            $capHtml = $cap !== '' ? ('<figcaption class="article-figcaption">' . View::e($cap) . '</figcaption>') : '';
            $cards[] = $indent . '  <figure class="article-gallery-item"><div class="article-inline-figure-frame"><img src="../assets/projects-images/' . View::e(rawurlencode($src)) . '" alt="' . View::e($alt) . '" width="' . $w . '" height="' . $h . '" loading="lazy" decoding="async"></div>' . $capHtml . '</figure>';
        }
        if ($cards === []) {
            return '';
        }
        return $indent . "<div class=\"article-gallery article-gallery--{$cols}\">\n" . implode("\n", $cards) . "\n" . $indent . '</div>';
    },
];
