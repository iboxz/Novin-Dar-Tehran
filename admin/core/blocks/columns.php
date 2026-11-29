<?php
declare(strict_types=1);

use NdtAdmin\Core\BlockRegistry;
use NdtAdmin\Core\View;

return [
    'type' => 'columns',
    'order' => 160,
    'label' => 'چیدمان دوستونه',
    'category' => 'چیدمان و ابزار',
    'description' => 'نمایش دو متن یا مقایسهٔ فنی در دو ستون کنار هم',
    'keywords' => ['columns', 'two', 'grid', 'دوستونه', 'ستون'],
    'icon' => 'columns',
    'defaults' => [
        'ratio' => '50-50',
        'left_title' => '',
        'left_text' => '',
        'left_runs' => [],
        'right_title' => '',
        'right_text' => '',
        'right_runs' => [],
    ],
    'inspector' => [
        [
            'key' => 'ratio',
            'label' => 'نسبت عرض ستون‌ها',
            'type' => 'select',
            'options' => [
                '50-50' => 'مساوی (۵۰ / ۵۰)',
                '60-40' => 'ستون اول پهن‌تر (۶۰ / ۴۰)',
                '40-60' => 'ستون دوم پهن‌تر (۴۰ / ۶۰)',
            ],
        ],
    ],
    'sanitize' => static function (array $block): ?array {
        $lTitle = trim(strip_tags((string) ($block['left_title'] ?? '')));
        $rTitle = trim(strip_tags((string) ($block['right_title'] ?? '')));
        $lRuns = BlockRegistry::sanitizeRuns($block['left_runs'] ?? [], (string) ($block['left_text'] ?? ''));
        $rRuns = BlockRegistry::sanitizeRuns($block['right_runs'] ?? [], (string) ($block['right_text'] ?? ''));
        $lText = $lRuns !== [] ? BlockRegistry::runsToPlainText($lRuns) : trim((string) ($block['left_text'] ?? ''));
        $rText = $rRuns !== [] ? BlockRegistry::runsToPlainText($rRuns) : trim((string) ($block['right_text'] ?? ''));
        if ($lTitle === '' && $lText === '' && $rTitle === '' && $rText === '') {
            return null;
        }
        $ratio = (string) ($block['ratio'] ?? '50-50');
        if (!in_array($ratio, ['50-50', '60-40', '40-60'], true)) {
            $ratio = '50-50';
        }
        return [
            'ratio' => $ratio,
            'left_title' => $lTitle,
            'left_text' => $lText,
            'left_runs' => $lRuns,
            'right_title' => $rTitle,
            'right_text' => $rText,
            'right_runs' => $rRuns,
        ];
    },
    'extractText' => static function (array $block): array {
        $lRuns = is_array($block['left_runs'] ?? null) ? $block['left_runs'] : [];
        $rRuns = is_array($block['right_runs'] ?? null) ? $block['right_runs'] : [];
        return [
            (string) ($block['left_title'] ?? ''),
            $lRuns !== [] ? BlockRegistry::runsToPlainText($lRuns) : (string) ($block['left_text'] ?? ''),
            (string) ($block['right_title'] ?? ''),
            $rRuns !== [] ? BlockRegistry::runsToPlainText($rRuns) : (string) ($block['right_text'] ?? ''),
        ];
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $ratio = (string) ($block['ratio'] ?? '50-50');
        if (!in_array($ratio, ['50-50', '60-40', '40-60'], true)) {
            $ratio = '50-50';
        }
        $lTitle = trim((string) ($block['left_title'] ?? ''));
        $rTitle = trim((string) ($block['right_title'] ?? ''));
        $lRuns = is_array($block['left_runs'] ?? null) ? $block['left_runs'] : [];
        $rRuns = is_array($block['right_runs'] ?? null) ? $block['right_runs'] : [];
        $lText = trim((string) ($block['left_text'] ?? ''));
        $rText = trim((string) ($block['right_text'] ?? ''));
        if ($lTitle === '' && $lText === '' && $lRuns === [] && $rTitle === '' && $rText === '' && $rRuns === []) {
            return '';
        }
        $out = [$indent . '<div class="article-columns article-columns--' . View::e($ratio) . '">'];
        $out[] = $indent . '  <div class="article-column-box">';
        if ($lTitle !== '') {
            $out[] = $indent . '    <h4 class="article-column-title">' . View::e($lTitle) . '</h4>';
        }
        if ($lText !== '' || $lRuns !== []) {
            $out[] = $indent . '    <p>' . BlockRegistry::renderRunsHtml($lRuns, $lText, 'detail') . '</p>';
        }
        $out[] = $indent . '  </div>';
        $out[] = $indent . '  <div class="article-column-box">';
        if ($rTitle !== '') {
            $out[] = $indent . '    <h4 class="article-column-title">' . View::e($rTitle) . '</h4>';
        }
        if ($rText !== '' || $rRuns !== []) {
            $out[] = $indent . '    <p>' . BlockRegistry::renderRunsHtml($rRuns, $rText, 'detail') . '</p>';
        }
        $out[] = $indent . '  </div>';
        $out[] = $indent . '</div>';
        return implode("\n", $out);
    },
];
