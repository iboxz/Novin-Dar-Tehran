<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;
use NdtAdmin\Core\View;

return [
    'type' => 'table',
    'order' => 90,
    'label' => 'جدول مقایسه',
    'category' => 'ساختار و مقایسه',
    'description' => 'جدول استاندارد مقایسهٔ مدل‌ها، ظرفیت‌ها یا تعرفه‌ها',
    'keywords' => ['table', 'compare', 'جدول', 'مقایسه'],
    'icon' => 'table',
    'defaults' => [
        'caption' => '',
        'striped' => true,
        'compact' => false,
        'headers' => ['ویژگی', 'مقدار / توضیح'],
        'rows' => [['', '']],
    ],
    'inspector' => [
        ['key' => 'striped', 'label' => 'راه‌راه بودن سطرها', 'type' => 'checkbox'],
        ['key' => 'compact', 'label' => 'فشرده‌سازی فاصلهٔ سلول‌ها', 'type' => 'checkbox'],
    ],
    'sanitize' => static function (array $block): ?array {
        $clean = static fn (mixed $v): string => trim(strip_tags((string) ($v ?? '')));
        $headers = array_values(array_map($clean, (array) ($block['headers'] ?? [])));
        $rows = [];
        foreach ((array) ($block['rows'] ?? []) as $r) {
            if (!is_array($r)) {
                continue;
            }
            $cells = array_values(array_map(static fn ($c): string => trim((string) $c), $r));
            if (implode('', $cells) !== '') {
                $rows[] = $cells;
            }
        }
        if ($headers === [] && $rows === []) {
            return null;
        }
        return [
            'caption' => $clean($block['caption'] ?? ''),
            'striped' => !array_key_exists('striped', $block) || !empty($block['striped']),
            'compact' => !empty($block['compact']),
            'headers' => $headers,
            'rows' => $rows,
        ];
    },
    'extractText' => static function (array $block): array {
        $parts = [(string) ($block['caption'] ?? '')];
        foreach ((array) ($block['headers'] ?? []) as $h) {
            $parts[] = (string) $h;
        }
        foreach ((array) ($block['rows'] ?? []) as $r) {
            if (is_array($r)) {
                foreach ($r as $c) {
                    $parts[] = (string) $c;
                }
            }
        }
        return $parts;
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $headers = array_values((array) ($block['headers'] ?? []));
        $rows = array_values((array) ($block['rows'] ?? []));
        if ($headers === [] && $rows === []) {
            return '';
        }
        $tblCls = 'article-table';
        if (!empty($block['striped'])) {
            $tblCls .= ' article-table--striped';
        }
        if (!empty($block['compact'])) {
            $tblCls .= ' article-table--compact';
        }
        $caption = trim((string) ($block['caption'] ?? ''));
        $out = [];
        $out[] = $indent . '<div class="article-table-wrap">';
        $out[] = $indent . '  <table class="' . $tblCls . '">';
        if ($caption !== '') {
            $out[] = $indent . '    <caption class="article-table-caption">' . View::e($caption) . '</caption>';
        }
        if ($headers !== []) {
            $out[] = $indent . '    <thead>';
            $out[] = $indent . '      <tr>';
            foreach ($headers as $h) {
                $out[] = $indent . '        <th scope="col">' . BlockRegistry::renderRunsHtml([], (string) $h, 'detail') . '</th>';
            }
            $out[] = $indent . '      </tr>';
            $out[] = $indent . '    </thead>';
        }
        if ($rows !== []) {
            $out[] = $indent . '    <tbody>';
            foreach ($rows as $r) {
                if (!is_array($r)) {
                    continue;
                }
                $out[] = $indent . '      <tr>';
                foreach (array_values($r) as $cIdx => $cell) {
                    if ($cIdx === 0) {
                        $out[] = $indent . '        <th scope="row">' . BlockRegistry::renderRunsHtml([], (string) $cell, 'detail') . '</th>';
                    } else {
                        $out[] = $indent . '        <td>' . BlockRegistry::renderRunsHtml([], (string) $cell, 'detail') . '</td>';
                    }
                }
                $out[] = $indent . '      </tr>';
            }
            $out[] = $indent . '    </tbody>';
        }
        $out[] = $indent . '  </table>';
        $out[] = $indent . '</div>';
        return implode("\n", $out);
    },
];
