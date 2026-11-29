<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;

return [
    'type' => 'checklist',
    'order' => 50,
    'label' => 'چک‌لیست کاربردی',
    'category' => 'فهرست‌ها',
    'description' => 'لیست نکات کنترلی با تیک تأیید برای مشتری',
    'keywords' => ['checklist', 'todo', 'چک‌لیست', 'تیک'],
    'icon' => 'check',
    'defaults' => [
        'items' => [['text' => '', 'runs' => [], 'checked' => true]],
    ],
    'inspector' => [],
    'sanitize' => static function (array $block): ?array {
        $out = [];
        foreach ((array) ($block['items'] ?? []) as $it) {
            if (!is_array($it)) {
                continue;
            }
            $runs = BlockRegistry::sanitizeRuns($it['runs'] ?? [], (string) ($it['text'] ?? ''));
            $txt = $runs !== [] ? BlockRegistry::runsToPlainText($runs) : trim((string) ($it['text'] ?? ''));
            if ($txt !== '') {
                $out[] = ['text' => $txt, 'runs' => $runs, 'checked' => !empty($it['checked'])];
            }
        }
        if ($out === []) {
            return null;
        }
        return ['items' => $out];
    },
    'extractText' => static function (array $block): array {
        $parts = [];
        foreach ((array) ($block['items'] ?? []) as $it) {
            if (is_array($it)) {
                $runs = is_array($it['runs'] ?? null) ? $it['runs'] : [];
                $parts[] = $runs !== [] ? BlockRegistry::runsToPlainText($runs) : (string) ($it['text'] ?? '');
            }
        }
        return $parts;
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $li = [];
        foreach ((array) ($block['items'] ?? []) as $it) {
            if (!is_array($it)) {
                continue;
            }
            $runs = is_array($it['runs'] ?? null) ? $it['runs'] : [];
            $txt = trim((string) ($it['text'] ?? ''));
            if ($runs === [] && $txt === '') {
                continue;
            }
            $stateCls = !empty($it['checked']) ? ' is-checked' : '';
            $mark = !empty($it['checked']) ? '✓' : '○';
            $li[] = $indent . '  <li class="article-checklist-item' . $stateCls . '"><span class="article-checklist-mark" aria-hidden="true">' . $mark . '</span><span>' . BlockRegistry::renderRunsHtml($runs, $txt, 'detail') . '</span></li>';
        }
        if ($li === []) {
            return '';
        }
        return $indent . "<ul class=\"article-checklist\">\n" . implode("\n", $li) . "\n" . $indent . '</ul>';
    },
];
