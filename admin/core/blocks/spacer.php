<?php
declare(strict_types=1);

use NdtAdmin\Core\View;

return [
    'type' => 'spacer',
    'order' => 155,
    'label' => 'فاصلهٔ عمودی',
    'category' => 'چیدمان و ابزار',
    'description' => 'ایجاد فضای تنفس عمودی بین بلوک‌های مقاله',
    'keywords' => ['spacer', 'gap', 'space', 'فاصله', 'فضای خالی'],
    'icon' => 'spacer',
    'defaults' => [
        'size' => 'md',
    ],
    'inspector' => [
        [
            'key' => 'size',
            'label' => 'اندازهٔ فاصله',
            'type' => 'select',
            'options' => [
                'sm' => 'کوچک',
                'md' => 'متوسط',
                'lg' => 'بزرگ',
            ],
        ],
    ],
    'sanitize' => static function (array $block): array {
        $sz = (string) ($block['size'] ?? 'md');
        if (!in_array($sz, ['sm', 'md', 'lg'], true)) {
            $sz = 'md';
        }
        return ['size' => $sz];
    },
    'extractText' => static fn (): array => [],
    'renderHtml' => static function (array $block, string $indent): string {
        $sz = (string) ($block['size'] ?? 'md');
        if (!in_array($sz, ['sm', 'md', 'lg'], true)) {
            $sz = 'md';
        }
        return $indent . '<div class="article-spacer article-spacer--' . View::e($sz) . '" aria-hidden="true"></div>';
    },
];
