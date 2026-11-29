<?php
declare(strict_types=1);

use NdtAdmin\Core\ArticleStore;
use NdtAdmin\Core\BlockRegistry;
use NdtAdmin\Core\View;

return [
    'type' => 'cta',
    'order' => 130,
    'label' => 'باکس دعوت به اقدام (CTA)',
    'category' => 'تعامل و تبدیل',
    'description' => 'کادر مشاوره، تماس یا لینک به صفحهٔ محصولات در میانه یا انتهای متن',
    'keywords' => ['cta', 'button', 'contact', 'دکمه', 'مشاوره', 'فراخوان'],
    'icon' => 'cta',
    'defaults' => [
        'title' => 'نیاز به مشاورهٔ فنی دارید؟',
        'text' => '',
        'runs' => [],
        'buttons' => [
            ['label' => 'درخواست مشاوره و قیمت', 'href' => '/contact.html', 'variant' => 'primary'],
        ],
    ],
    'inspector' => [],
    'sanitize' => static function (array $block): ?array {
        $title = trim(strip_tags((string) ($block['title'] ?? '')));
        $runs = BlockRegistry::sanitizeRuns($block['runs'] ?? [], (string) ($block['text'] ?? ''));
        $text = $runs !== [] ? BlockRegistry::runsToPlainText($runs) : trim((string) ($block['text'] ?? ''));
        $btns = [];
        foreach ((array) ($block['buttons'] ?? []) as $idx => $btn) {
            if (!is_array($btn)) {
                continue;
            }
            $lbl = trim(strip_tags((string) ($btn['label'] ?? '')));
            $href = trim((string) ($btn['href'] ?? ''));
            $resolved = ArticleStore::resolveInlineHref($href, 'detail');
            if ($lbl !== '' && $resolved !== null) {
                $btns[] = [
                    'label' => $lbl,
                    'href' => $href,
                    'variant' => ($btn['variant'] ?? ($idx === 0 ? 'primary' : 'secondary')) === 'primary' ? 'primary' : 'secondary',
                    'target' => (($btn['target'] ?? '') === '_blank') ? '_blank' : '',
                    'nofollow' => !empty($btn['nofollow']),
                ];
            }
        }
        if ($title === '' && $text === '' && $btns === []) {
            return null;
        }
        return [
            'title' => $title,
            'text' => $text,
            'runs' => $runs,
            'buttons' => $btns,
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
        $buttons = is_array($block['buttons'] ?? null) ? $block['buttons'] : [];
        $btnLines = [];
        foreach ($buttons as $idx => $b) {
            if (!is_array($b)) {
                continue;
            }
            $lbl = trim((string) ($b['label'] ?? ''));
            $rawHref = trim((string) ($b['href'] ?? ''));
            $resolved = ArticleStore::resolveInlineHref($rawHref, 'detail');
            if ($lbl === '' || $resolved === null) {
                continue;
            }
            $variant = ($b['variant'] ?? ($idx === 0 ? 'primary' : 'secondary')) === 'primary' ? 'primary' : 'secondary';
            $arrow = $variant === 'primary' ? ' <svg class="arw" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 19 19 5M5 5h14v14"/></svg>' : '';
            $openNew = (($b['target'] ?? '') === '_blank' || (!isset($b['target']) && !empty($resolved['external']))) && empty($resolved['is_tel']);
            $extAttr = $openNew
                ? (' target="_blank" rel="noopener noreferrer' . (!empty($b['nofollow']) || !isset($b['nofollow']) ? ' nofollow' : '') . '"')
                : (!empty($b['nofollow']) && !empty($resolved['external']) ? ' rel="nofollow"' : '');
            $btnLines[] = $indent . '    <a class="btn btn--' . $variant . '" href="' . View::e($resolved['href']) . '"' . $extAttr . '>' . View::e($lbl) . $arrow . '</a>';
        }
        if ($title === '' && $text === '' && $runs === [] && $btnLines === []) {
            return '';
        }
        $out = [$indent . '<div class="article-inline-cta">'];
        if ($title !== '') {
            $out[] = $indent . '  <h3>' . View::e($title) . '</h3>';
        }
        if ($runs !== [] || $text !== '') {
            $out[] = $indent . '  <p>' . BlockRegistry::renderRunsHtml($runs, $text, 'detail') . '</p>';
        }
        if ($btnLines !== []) {
            $out[] = $indent . '  <div class="article-inline-cta-actions">';
            $out[] = implode("\n", $btnLines);
            $out[] = $indent . '  </div>';
        }
        $out[] = $indent . '</div>';
        return implode("\n", $out);
    },
];
