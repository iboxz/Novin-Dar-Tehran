<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;

return [
    'type' => 'h4',
    'order' => 35,
    'label' => 'تیتر فرعی (H4)',
    'category' => 'متن و تیتر',
    'description' => 'عنوان جزئی‌تر برای دسته‌بندی نکات درون بخش',
    'keywords' => ['h4', 'heading', 'تیتر فرعی'],
    'icon' => 'h4',
    'defaults' => [
        'text' => '',
        'runs' => [],
    ],
    'inspector' => [],
    'sanitize' => static function (array $block): ?array {
        $runs = BlockRegistry::sanitizeRuns($block['runs'] ?? [], (string) ($block['text'] ?? ''));
        $text = $runs !== [] ? BlockRegistry::runsToPlainText($runs) : trim((string) ($block['text'] ?? ''));
        if ($text === '') {
            return null;
        }
        return [
            'text' => $text,
            'runs' => $runs,
        ];
    },
    'extractText' => static function (array $block): array {
        $runs = is_array($block['runs'] ?? null) ? $block['runs'] : [];
        return [$runs !== [] ? BlockRegistry::runsToPlainText($runs) : (string) ($block['text'] ?? '')];
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $runs = is_array($block['runs'] ?? null) ? $block['runs'] : [];
        $text = trim((string) ($block['text'] ?? ''));
        if ($runs === [] && $text === '') {
            return '';
        }
        return $indent . '<h4 class="article-h4">' . BlockRegistry::renderRunsHtml($runs, $text, 'detail') . '</h4>';
    },
];
