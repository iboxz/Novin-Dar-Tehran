<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;
use NdtAdmin\Core\View;

return [
    'type' => 'callout',
    'order' => 65,
    'label' => 'کادر نکته و هشدار',
    'category' => 'متن و تیتر',
    'description' => 'باکس رنگی برای نکات فنی، توصیه‌ها یا هشدارهای ایمنی',
    'keywords' => ['callout', 'note', 'warning', 'tip', 'نکته', 'هشدار'],
    'icon' => 'callout',
    'defaults' => [
        'tone' => 'info',
        'title' => 'نکتهٔ فنی',
        'text' => '',
        'runs' => [],
    ],
    'inspector' => [
        [
            'key' => 'tone',
            'label' => 'نوع پیام کادر',
            'type' => 'select',
            'options' => [
                'info' => 'اطلاع‌رسانی و نکتهٔ فنی',
                'tip' => 'توصیهٔ کاربردی (سبز)',
                'warn' => 'توجه / احتیاط (زرد)',
                'danger' => 'هشدار ایمنی (قرمز)',
            ],
        ],
    ],
    'sanitize' => static function (array $block): ?array {
        $title = trim(strip_tags((string) ($block['title'] ?? '')));
        $runs = BlockRegistry::sanitizeRuns($block['runs'] ?? [], (string) ($block['text'] ?? ''));
        $text = $runs !== [] ? BlockRegistry::runsToPlainText($runs) : trim((string) ($block['text'] ?? ''));
        if ($title === '' && $text === '') {
            return null;
        }
        $tone = (string) ($block['tone'] ?? 'info');
        if (!in_array($tone, ['info', 'tip', 'warn', 'danger'], true)) {
            $tone = 'info';
        }
        return [
            'tone' => $tone,
            'title' => $title,
            'text' => $text,
            'runs' => $runs,
        ];
    },
    'extractText' => static function (array $block): array {
        $runs = is_array($block['runs'] ?? null) ? $block['runs'] : [];
        return [
            (string) ($block['title'] ?? ''),
            $runs !== [] ? BlockRegistry::runsToPlainText($runs) : (string) ($block['text'] ?? ''),
        ];
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $title = trim((string) ($block['title'] ?? ''));
        $runs = is_array($block['runs'] ?? null) ? $block['runs'] : [];
        $text = trim((string) ($block['text'] ?? ''));
        if ($title === '' && $runs === [] && $text === '') {
            return '';
        }
        $tone = (string) ($block['tone'] ?? 'info');
        if (!in_array($tone, ['info', 'tip', 'warn', 'danger'], true)) {
            $tone = 'info';
        }
        $out = [$indent . '<aside class="article-aside-note article-callout--' . View::e($tone) . '">'];
        if ($title !== '') {
            $out[] = $indent . '  <h3 class="article-aside-heading">' . View::e($title) . '</h3>';
        }
        if ($runs !== [] || $text !== '') {
            $out[] = $indent . '  <p>' . BlockRegistry::renderRunsHtml($runs, $text, 'detail') . '</p>';
        }
        $out[] = $indent . '</aside>';
        return implode("\n", $out);
    },
];
