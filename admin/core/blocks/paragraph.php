<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;

return [
    'type' => 'paragraph',
    'order' => 10,
    'label' => 'پاراگراف متن',
    'category' => 'متن و تیتر',
    'description' => 'متن عادی مقاله با پشتیبانی از قالب‌بندی و لینک',
    'keywords' => ['text', 'paragraph', 'پاراگراف', 'متن'],
    'icon' => 'text',
    'defaults' => [
        'text' => '',
        'runs' => [],
        'lead_intro' => false,
    ],
    'inspector' => [
        ['key' => 'lead_intro', 'label' => 'نمایش به‌صورت پاراگراف آغازین درشت', 'type' => 'checkbox'],
    ],
    'sanitize' => static function (array $block): ?array {
        $runs = BlockRegistry::sanitizeRuns($block['runs'] ?? [], (string) ($block['text'] ?? ''));
        $text = $runs !== [] ? BlockRegistry::runsToPlainText($runs) : trim((string) ($block['text'] ?? ''));
        if ($text === '') {
            return null;
        }
        return [
            'lead_intro' => !empty($block['lead_intro']),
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
        $cls = !empty($block['lead_intro']) ? ' class="article-prose-intro"' : '';
        return $indent . "<p{$cls}>" . BlockRegistry::renderRunsHtml($runs, $text, 'detail') . '</p>';
    },
];
