<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;

return [
    'type' => 'lead_intro',
    'order' => 15,
    'label' => 'مقدمهٔ درشت (Lead)',
    'category' => 'متن و تیتر',
    'description' => 'پاراگراف آغازین درشت‌تر برای شروع یا خلاصهٔ بخش',
    'keywords' => ['lead', 'intro', 'مقدمه', 'درشت'],
    'icon' => 'lead',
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
        return $indent . '<p class="article-prose-intro">' . BlockRegistry::renderRunsHtml($runs, $text, 'detail') . '</p>';
    },
];
