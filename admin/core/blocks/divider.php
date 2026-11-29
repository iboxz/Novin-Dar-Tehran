<?php
declare(strict_types=1);

use NdtAdmin\Core\View;

return [
    'type' => 'divider',
    'order' => 150,
    'label' => 'خط جداکننده',
    'category' => 'چیدمان و ابزار',
    'description' => 'خط افقی برای جداسازی بصری بخش‌های متن',
    'keywords' => ['divider', 'hr', 'line', 'خط', 'جداکننده'],
    'icon' => 'divider',
    'defaults' => [
        'style' => 'solid',
    ],
    'inspector' => [
        [
            'key' => 'style',
            'label' => 'سبک خط جداکننده',
            'type' => 'select',
            'options' => [
                'solid' => 'خط ممتد ساده',
                'dashed' => 'خط‌چین',
                'accent' => 'خط شاخص سبز تاکیدی',
            ],
        ],
    ],
    'sanitize' => static function (array $block): array {
        $st = (string) ($block['style'] ?? 'solid');
        if (!in_array($st, ['solid', 'dashed', 'accent'], true)) {
            $st = 'solid';
        }
        return ['style' => $st];
    },
    'extractText' => static fn (): array => [],
    'renderHtml' => static function (array $block, string $indent): string {
        $st = (string) ($block['style'] ?? 'solid');
        if (!in_array($st, ['solid', 'dashed', 'accent'], true)) {
            $st = 'solid';
        }
        return $indent . '<hr class="article-divider article-divider--' . View::e($st) . '">';
    },
];
