<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;
use NdtAdmin\Core\View;

return [
    'type' => 'quote',
    'order' => 60,
    'label' => 'نقل‌قول تخصصی',
    'category' => 'متن و تیتر',
    'description' => 'نقل‌قول برجسته همراه با نام منبع یا کارشناس',
    'keywords' => ['quote', 'blockquote', 'نقل‌قول', 'گفتار'],
    'icon' => 'quote',
    'defaults' => [
        'text' => '',
        'runs' => [],
        'cite' => '',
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
            'cite' => trim(strip_tags((string) ($block['cite'] ?? ''))),
        ];
    },
    'extractText' => static function (array $block): array {
        $runs = is_array($block['runs'] ?? null) ? $block['runs'] : [];
        return [
            $runs !== [] ? BlockRegistry::runsToPlainText($runs) : (string) ($block['text'] ?? ''),
            (string) ($block['cite'] ?? ''),
        ];
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $runs = is_array($block['runs'] ?? null) ? $block['runs'] : [];
        $text = trim((string) ($block['text'] ?? ''));
        if ($runs === [] && $text === '') {
            return '';
        }
        $cite = trim((string) ($block['cite'] ?? ''));
        $citeHtml = $cite !== '' ? ("\n" . $indent . '  <cite>' . View::e($cite) . '</cite>') : '';
        return $indent . "<blockquote class=\"article-quote\">\n"
            . $indent . '  <p>' . BlockRegistry::renderRunsHtml($runs, $text, 'detail') . "</p>{$citeHtml}\n"
            . $indent . '</blockquote>';
    },
];
