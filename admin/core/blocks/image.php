<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;
use NdtAdmin\Core\View;

return [
    'type' => 'image',
    'order' => 70,
    'label' => 'تصویر داخل متن',
    'category' => 'رسانه و نمایش',
    'description' => 'تصویر با متن جایگزین سئو و زیرنویس اختیاری',
    'keywords' => ['image', 'photo', 'img', 'تصویر', 'عکس'],
    'icon' => 'image',
    'defaults' => [
        'src' => '',
        'alt' => '',
        'caption' => '',
        'caption_runs' => [],
        'width' => 1200,
        'height' => 896,
        'rounded' => true,
        'shadow' => false,
    ],
    'inspector' => [
        ['key' => 'rounded', 'label' => 'گوشه‌های گرد کادر تصویر', 'type' => 'checkbox'],
        ['key' => 'shadow', 'label' => 'افزودن سایهٔ ظریف به قاب', 'type' => 'checkbox'],
    ],
    'sanitize' => static function (array $block, array $context): ?array {
        $rawSrc = (string) preg_replace('/[?#].*$/', '', trim((string) ($block['src'] ?? '')));
        $src = basename($rawSrc);
        if ($src === '') {
            return null;
        }
        $w = (int) ($block['width'] ?? 1200);
        $h = (int) ($block['height'] ?? 896);
        if (isset($context['resolveDimensions']) && is_callable($context['resolveDimensions'])) {
            [$w, $h] = ($context['resolveDimensions'])($src, $w, $h);
        }
        $capRuns = BlockRegistry::sanitizeRuns($block['caption_runs'] ?? [], (string) ($block['caption'] ?? ''));
        $caption = $capRuns !== [] ? BlockRegistry::runsToPlainText($capRuns) : trim((string) ($block['caption'] ?? ''));
        return [
            'src' => $src,
            'alt' => trim(strip_tags((string) ($block['alt'] ?? ''))),
            'caption' => $caption,
            'caption_runs' => $capRuns,
            'width' => max(120, $w),
            'height' => max(120, $h),
            'rounded' => !array_key_exists('rounded', $block) || !empty($block['rounded']),
            'shadow' => !empty($block['shadow']),
        ];
    },
    'extractText' => static function (array $block): array {
        $capRuns = is_array($block['caption_runs'] ?? null) ? $block['caption_runs'] : [];
        return [$capRuns !== [] ? BlockRegistry::runsToPlainText($capRuns) : (string) ($block['caption'] ?? '')];
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $rawSrc = (string) preg_replace('/[?#].*$/', '', trim((string) ($block['src'] ?? '')));
        $src = basename($rawSrc);
        if ($src === '') {
            return '';
        }
        $alt = trim((string) ($block['alt'] ?? ''));
        $capRuns = is_array($block['caption_runs'] ?? null) ? $block['caption_runs'] : [];
        $caption = trim((string) ($block['caption'] ?? ''));
        $w = max(120, (int) ($block['width'] ?? 1200));
        $h = max(120, (int) ($block['height'] ?? 896));
        $frameCls = 'article-inline-figure-frame';
        if (array_key_exists('rounded', $block) && empty($block['rounded'])) {
            $frameCls .= ' article-inline-figure-frame--square';
        }
        if (!empty($block['shadow'])) {
            $frameCls .= ' article-inline-figure-frame--shadow';
        }
        $capHtml = ($capRuns !== [] || $caption !== '')
            ? ("\n" . $indent . '  <figcaption class="article-figcaption">' . BlockRegistry::renderRunsHtml($capRuns, $caption, 'detail') . '</figcaption>')
            : '';
        return $indent . "<figure class=\"article-inline-figure\">\n"
            . $indent . "  <div class=\"{$frameCls}\">\n"
            . $indent . '    <img src="../assets/projects-images/' . View::e(rawurlencode($src)) . '" alt="' . View::e($alt) . '" width="' . $w . '" height="' . $h . "\" sizes=\"(max-width: 63.99em) 100vw, 704px\" loading=\"lazy\" decoding=\"async\">\n"
            . $indent . "  </div>{$capHtml}\n"
            . $indent . '</figure>';
    },
];
