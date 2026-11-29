<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;

return [
    'type' => 'h2',
    'order' => 20,
    'label' => 'تیتر بخش (H2)',
    'category' => 'متن و تیتر',
    'description' => 'سرفصل اصلی مقاله — به‌صورت خودکار وارد فهرست مطالب می‌شود',
    'keywords' => ['h2', 'heading', 'section', 'تیتر', 'سرفصل'],
    'icon' => 'h2',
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
    // Note: H2 section boundaries (<section id="sec-NN">) are rendered cleanly by ArticleStore::renderProseSectionsHtml()
    'renderHtml' => static function (array $block, string $indent): string {
        $runs = is_array($block['runs'] ?? null) ? $block['runs'] : [];
        $text = trim((string) ($block['text'] ?? ''));
        if ($runs === [] && $text === '') {
            return '';
        }
        return $indent . '<h2>' . BlockRegistry::renderRunsHtml($runs, $text, 'detail') . '</h2>';
    },
];
