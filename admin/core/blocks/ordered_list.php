<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;

return [
    'type' => 'ordered_list',
    'order' => 45,
    'label' => 'فهرست شماره‌دار',
    'category' => 'فهرست‌ها',
    'description' => 'لیست ترتیبی با شماره (۱، ۲، ۳...)',
    'keywords' => ['ol', 'ordered', 'number', 'لیست', 'شماره'],
    'icon' => 'ol',
    'defaults' => [
        'items' => [['text' => '', 'runs' => []]],
    ],
    'inspector' => [],
    'sanitize' => static function (array $block): ?array {
        $out = [];
        foreach ((array) ($block['items'] ?? []) as $it) {
            if (is_array($it)) {
                $runs = BlockRegistry::sanitizeRuns($it['runs'] ?? [], (string) ($it['text'] ?? ''));
                $txt = $runs !== [] ? BlockRegistry::runsToPlainText($runs) : trim((string) ($it['text'] ?? ''));
                if ($txt !== '') {
                    $out[] = ['text' => $txt, 'runs' => $runs];
                }
            } else {
                $raw = trim((string) $it);
                if ($raw !== '') {
                    $runs = BlockRegistry::markdownToRuns($raw);
                    $out[] = ['text' => BlockRegistry::runsToPlainText($runs) ?: $raw, 'runs' => $runs];
                }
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
            } else {
                $parts[] = (string) $it;
            }
        }
        return $parts;
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $li = [];
        foreach ((array) ($block['items'] ?? []) as $it) {
            if (is_array($it)) {
                $runs = is_array($it['runs'] ?? null) ? $it['runs'] : [];
                $txt = trim((string) ($it['text'] ?? ''));
                if ($runs === [] && $txt === '') {
                    continue;
                }
                $li[] = $indent . '  <li>' . BlockRegistry::renderRunsHtml($runs, $txt, 'detail') . '</li>';
            } else {
                $txt = trim((string) $it);
                if ($txt !== '') {
                    $li[] = $indent . '  <li>' . BlockRegistry::renderRunsHtml([], $txt, 'detail') . '</li>';
                }
            }
        }
        if ($li === []) {
            return '';
        }
        return $indent . "<ol class=\"article-list article-list--ordered\">\n" . implode("\n", $li) . "\n" . $indent . '</ol>';
    },
];
