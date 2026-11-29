<?php
declare(strict_types=1);

use NdtAdmin\Core\View;

return [
    'type' => 'product_card',
    'order' => 135,
    'label' => 'کارت محصول داخل متن',
    'category' => 'تعامل و تبدیل',
    'description' => 'معرفی یکی از محصولات سایت همراه با تصویر و دکمهٔ مشاهده',
    'keywords' => ['product', 'card', 'محصول', 'کارت'],
    'icon' => 'product',
    'defaults' => [
        'product_slug' => '',
        'custom_note' => '',
    ],
    'inspector' => [],
    'sanitize' => static function (array $block): ?array {
        $ps = preg_replace('/[^a-z0-9-]/', '', strtolower(trim((string) ($block['product_slug'] ?? '')))) ?: '';
        if ($ps === '') {
            return null;
        }
        return [
            'product_slug' => $ps,
            'custom_note' => trim(strip_tags((string) ($block['custom_note'] ?? ''))),
        ];
    },
    'extractText' => static function (array $block): array {
        return [(string) ($block['custom_note'] ?? '')];
    },
    'renderHtml' => static function (array $block, string $indent, array $context): string {
        $ps = trim((string) ($block['product_slug'] ?? ''));
        if ($ps === '') {
            return '';
        }
        $catalog = is_array($context['products_map'] ?? null) ? $context['products_map'] : [];
        $prod = $catalog[$ps] ?? null;
        $title = is_array($prod) ? (string) ($prod['title'] ?? $ps) : $ps;
        $lead = is_array($prod) ? (string) ($prod['lead'] ?? '') : '';
        $cover = is_array($prod) ? basename((string) ($prod['cover_image'] ?? '')) : '';
        $note = trim((string) ($block['custom_note'] ?? ''));
        $desc = $note !== '' ? $note : $lead;

        $out = [$indent . '<aside class="article-product-card">'];
        if ($cover !== '') {
            $out[] = $indent . '  <a class="article-product-card-media" href="../products/' . View::e($ps) . '.html"><img src="../assets/projects-images/' . View::e($cover) . '" alt="' . View::e($title) . '" width="320" height="240" loading="lazy" decoding="async"></a>';
        }
        $out[] = $indent . '  <div class="article-product-card-body">';
        $out[] = $indent . '    <span class="article-product-card-kicker">محصول پیشنهادی</span>';
        $out[] = $indent . '    <h3 class="article-product-card-title"><a href="../products/' . View::e($ps) . '.html">' . View::e($title) . '</a></h3>';
        if ($desc !== '') {
            $out[] = $indent . '    <p>' . View::e($desc) . '</p>';
        }
        $out[] = $indent . '    <div class="article-inline-cta-actions">';
        $out[] = $indent . '      <a class="btn btn--primary" href="../products/' . View::e($ps) . '.html">مشاهدهٔ مشخصات <svg class="arw" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 19 19 5M5 5h14v14"/></svg></a>';
        $out[] = $indent . '      <a class="btn btn--secondary" href="../contact.html?service=' . View::e($ps) . '">استعلام قیمت</a>';
        $out[] = $indent . '    </div>';
        $out[] = $indent . '  </div>';
        $out[] = $indent . '</aside>';
        return implode("\n", $out);
    },
];
