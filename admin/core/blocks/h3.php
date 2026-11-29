<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;

return [
    'type' => 'h3',
    'order' => 30,
    'label' => 'زیرتیتر (H3)',
    'category' => 'متن و تیتر',
    'description' => 'زیرتیتر سطح دوم داخل هر بخش مقاله',
    'keywords' => ['h3', 'subheading', 'زیرتیتر'],
    'icon' => 'h3',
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
        return $indent . '<h3>' . BlockRegistry::renderRunsHtml($runs, $text, 'detail') . '</h3>';
    },
];
