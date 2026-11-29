<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;
use NdtAdmin\Core\View;

return [
    'type' => 'pros_cons',
    'order' => 115,
    'label' => 'مزایا و معایب',
    'category' => 'ساختار و مقایسه',
    'description' => 'کادر مقایسهٔ دو ستونهٔ نقاط قوت و محدودیت‌ها',
    'keywords' => ['pros', 'cons', 'مزایا', 'معایب', 'مقایسه'],
    'icon' => 'pros_cons',
    'defaults' => [
        'pros_title' => 'نقاط قوت و مزایا',
        'cons_title' => 'محدودیت‌ها و نکات احتیاطی',
        'pros' => [''],
        'cons' => [''],
    ],
    'inspector' => [],
    'sanitize' => static function (array $block): ?array {
        $cleanList = static function (mixed $raw): array {
            $out = [];
            foreach ((array) $raw as $x) {
                $s = trim(strip_tags((string) $x));
                if ($s !== '') {
                    $out[] = $s;
                }
            }
            return $out;
        };
        $pros = $cleanList($block['pros'] ?? []);
        $cons = $cleanList($block['cons'] ?? []);
        if ($pros === [] && $cons === []) {
            return null;
        }
        return [
            'pros_title' => trim(strip_tags((string) ($block['pros_title'] ?? 'نقاط قوت و مزایا'))) ?: 'نقاط قوت و مزایا',
            'cons_title' => trim(strip_tags((string) ($block['cons_title'] ?? 'محدودیت‌ها و نکات احتیاطی'))) ?: 'محدودیت‌ها و نکات احتیاطی',
            'pros' => $pros,
            'cons' => $cons,
        ];
    },
    'extractText' => static function (array $block): array {
        return array_merge(
            [(string) ($block['pros_title'] ?? ''), (string) ($block['cons_title'] ?? '')],
            array_map('strval', (array) ($block['pros'] ?? [])),
            array_map('strval', (array) ($block['cons'] ?? []))
        );
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $pros = array_values(array_filter(array_map('strval', (array) ($block['pros'] ?? [])), static fn ($s) => trim($s) !== ''));
        $cons = array_values(array_filter(array_map('strval', (array) ($block['cons'] ?? [])), static fn ($s) => trim($s) !== ''));
        if ($pros === [] && $cons === []) {
            return '';
        }
        $pTitle = trim((string) ($block['pros_title'] ?? 'نقاط قوت و مزایا'));
        $cTitle = trim((string) ($block['cons_title'] ?? 'محدودیت‌ها و نکات احتیاطی'));
        $out = [$indent . '<div class="article-pros-cons">'];
        if ($pros !== []) {
            $out[] = $indent . '  <div class="article-pc-col article-pc-col--pros">';
            $out[] = $indent . '    <h4 class="article-pc-title">' . View::e($pTitle) . '</h4>';
            $out[] = $indent . '    <ul>';
            foreach ($pros as $p) {
                $out[] = $indent . '      <li>' . BlockRegistry::renderRunsHtml([], $p, 'detail') . '</li>';
            }
            $out[] = $indent . '    </ul>';
            $out[] = $indent . '  </div>';
        }
        if ($cons !== []) {
            $out[] = $indent . '  <div class="article-pc-col article-pc-col--cons">';
            $out[] = $indent . '    <h4 class="article-pc-title">' . View::e($cTitle) . '</h4>';
            $out[] = $indent . '    <ul>';
            foreach ($cons as $c) {
                $out[] = $indent . '      <li>' . BlockRegistry::renderRunsHtml([], $c, 'detail') . '</li>';
            }
            $out[] = $indent . '    </ul>';
            $out[] = $indent . '  </div>';
        }
        $out[] = $indent . '</div>';
        return implode("\n", $out);
    },
];
