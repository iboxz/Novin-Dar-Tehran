<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\View;

return [
    'type' => 'steps',
    'order' => 110,
    'label' => 'مراحل گام‌به‌گام',
    'category' => 'ساختار و مقایسه',
    'description' => 'روند اجرا یا راهنمای مرحله‌به‌مرحله با شماره‌گذاری گرافیکی',
    'keywords' => ['steps', 'process', 'timeline', 'مراحل', 'گام'],
    'icon' => 'steps',
    'defaults' => [
        'items' => [['title' => '', 'text' => '', 'runs' => []]],
    ],
    'inspector' => [],
    'sanitize' => static function (array $block): ?array {
        $items = [];
        foreach ((array) ($block['items'] ?? []) as $it) {
            if (!is_array($it)) {
                continue;
            }
            $t = trim(strip_tags((string) ($it['title'] ?? '')));
            $runs = BlockRegistry::sanitizeRuns($it['runs'] ?? [], (string) ($it['text'] ?? ''));
            $txt = $runs !== [] ? BlockRegistry::runsToPlainText($runs) : trim((string) ($it['text'] ?? ''));
            if ($t !== '' || $txt !== '') {
                $items[] = ['title' => $t, 'text' => $txt, 'runs' => $runs];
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
            $parts[] = (string) ($it['title'] ?? '');
            $runs = is_array($it['runs'] ?? null) ? $it['runs'] : [];
            $parts[] = $runs !== [] ? BlockRegistry::runsToPlainText($runs) : (string) ($it['text'] ?? '');
        }
        return $parts;
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $items = (array) ($block['items'] ?? []);
        if ($items === []) {
            return '';
        }
        $out = [$indent . '<ol class="article-steps">'];
        $n = 1;
        foreach ($items as $it) {
            if (!is_array($it)) {
                continue;
            }
            $t = trim((string) ($it['title'] ?? ''));
            $runs = is_array($it['runs'] ?? null) ? $it['runs'] : [];
            $txt = trim((string) ($it['text'] ?? ''));
            if ($t === '' && $txt === '' && $runs === []) {
                continue;
            }
            $numStr = JalaliDate::toPersianDigits(sprintf('%02d', $n++));
            $out[] = $indent . '  <li class="article-step-item">';
            $out[] = $indent . '    <span class="article-step-num" aria-hidden="true">' . View::e($numStr) . '</span>';
            $out[] = $indent . '    <div class="article-step-body">';
            if ($t !== '') {
                $out[] = $indent . '      <h4 class="article-step-title">' . View::e($t) . '</h4>';
            }
            if ($txt !== '' || $runs !== []) {
                $out[] = $indent . '      <p>' . BlockRegistry::renderRunsHtml($runs, $txt, 'detail') . '</p>';
            }
            $out[] = $indent . '    </div>';
            $out[] = $indent . '  </li>';
        }
        $out[] = $indent . '</ol>';
        return count($out) > 2 ? implode("\n", $out) : '';
    },
];
