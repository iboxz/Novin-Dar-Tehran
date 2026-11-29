<?php
declare(strict_types=1);

use NdtAdmin\Core\View;

return [
    'type' => 'stats',
    'order' => 120,
    'label' => 'کارت‌های عدد و شاخص',
    'category' => 'ساختار و مقایسه',
    'description' => 'نمایش ۲ تا ۴ شاخص عددی مهم کنار هم (مثلاً وزن، ولتاژ، سرعت)',
    'keywords' => ['stats', 'numbers', 'kpi', 'عدد', 'شاخص', 'آمار'],
    'icon' => 'stats',
    'defaults' => [
        'items' => [
            ['value' => '', 'label' => '', 'note' => ''],
            ['value' => '', 'label' => '', 'note' => ''],
        ],
    ],
    'inspector' => [],
    'sanitize' => static function (array $block): ?array {
        $items = [];
        foreach ((array) ($block['items'] ?? []) as $it) {
            if (!is_array($it)) {
                continue;
            }
            $val = trim(strip_tags((string) ($it['value'] ?? '')));
            $lbl = trim(strip_tags((string) ($it['label'] ?? '')));
            if ($val !== '' || $lbl !== '') {
                $items[] = [
                    'value' => $val,
                    'label' => $lbl,
                    'note' => trim(strip_tags((string) ($it['note'] ?? ''))),
                ];
            }
        }
        if ($items === []) {
            return null;
        }
        return ['items' => array_slice($items, 0, 6)];
    },
    'extractText' => static function (array $block): array {
        $parts = [];
        foreach ((array) ($block['items'] ?? []) as $it) {
            if (!is_array($it)) {
                continue;
            }
            $parts[] = (string) ($it['value'] ?? '');
            $parts[] = (string) ($it['label'] ?? '');
            $parts[] = (string) ($it['note'] ?? '');
        }
        return $parts;
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $items = (array) ($block['items'] ?? []);
        if ($items === []) {
            return '';
        }
        $out = [$indent . '<div class="article-stats">'];
        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $val = trim((string) ($it['value'] ?? ''));
            $lbl = trim((string) ($it['label'] ?? ''));
            $note = trim((string) ($it['note'] ?? ''));
            if ($val === '' && $lbl === '') {
                continue;
            }
            $out[] = $indent . '  <div class="article-stat-card">';
            $out[] = $indent . '    <strong class="article-stat-val">' . View::e($val) . '</strong>';
            if ($lbl !== '') {
                $out[] = $indent . '    <span class="article-stat-label">' . View::e($lbl) . '</span>';
            }
            if ($note !== '') {
                $out[] = $indent . '    <span class="article-stat-note">' . View::e($note) . '</span>';
            }
            $out[] = $indent . '  </div>';
        }
        $out[] = $indent . '</div>';
        return count($out) > 2 ? implode("\n", $out) : '';
    },
];
