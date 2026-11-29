<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;
use NdtAdmin\Core\View;

return [
    'type' => 'faq',
    'order' => 100,
    'label' => 'سوالات متداول (FAQ)',
    'category' => 'ساختار و مقایسه',
    'description' => 'پرسش و پاسخ آکاردئونی قابل باز و بسته شدن در مقاله',
    'keywords' => ['faq', 'question', 'answer', 'سوال', 'پرسش'],
    'icon' => 'faq',
    'defaults' => [
        'items' => [['q' => '', 'a' => '', 'a_runs' => []]],
    ],
    'inspector' => [],
    'sanitize' => static function (array $block): ?array {
        $items = [];
        foreach ((array) ($block['items'] ?? []) as $it) {
            if (!is_array($it)) {
                continue;
            }
            $q = trim(strip_tags((string) ($it['q'] ?? '')));
            $aRuns = BlockRegistry::sanitizeRuns($it['a_runs'] ?? [], (string) ($it['a'] ?? ''));
            $a = $aRuns !== [] ? BlockRegistry::runsToPlainText($aRuns) : trim((string) ($it['a'] ?? ''));
            if ($q !== '' && $a !== '') {
                $items[] = ['q' => $q, 'a' => $a, 'a_runs' => $aRuns];
            }
        }
        if ($items === []) {
            return null;
        }
        return ['items' => $items];
    },
    'extractText' => static function (array $block): array {
        $parts = [];
        foreach ((array) ($block['items'] ?? []) as $it) {
            if (!is_array($it)) {
                continue;
            }
            $parts[] = (string) ($it['q'] ?? '');
            $aRuns = is_array($it['a_runs'] ?? null) ? $it['a_runs'] : [];
            $parts[] = $aRuns !== [] ? BlockRegistry::runsToPlainText($aRuns) : (string) ($it['a'] ?? '');
        }
        return $parts;
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $items = (array) ($block['items'] ?? []);
        if ($items === []) {
            return '';
        }
        $out = [$indent . '<div class="article-faq">'];
        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $q = trim((string) ($it['q'] ?? ''));
            $aRuns = is_array($it['a_runs'] ?? null) ? $it['a_runs'] : [];
            $a = trim((string) ($it['a'] ?? ''));
            if ($q === '' || ($a === '' && $aRuns === [])) {
                continue;
            }
            $out[] = $indent . '  <details class="article-faq-item">';
            $out[] = $indent . '    <summary class="article-faq-q">' . View::e($q) . '</summary>';
            $out[] = $indent . '    <div class="article-faq-a"><p>' . BlockRegistry::renderRunsHtml($aRuns, $a, 'detail') . '</p></div>';
            $out[] = $indent . '  </details>';
        }
        $out[] = $indent . '</div>';
        return count($out) > 2 ? implode("\n", $out) : '';
    },
];
