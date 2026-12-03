<?php
/**
 * Static & Signed-Preview HTML Template for Product Detail Pages (/products/{slug}.html).
 * Strict plain-text escaping + *word* -> <em>word</em> emphasis + structured @graph JSON-LD.
 *
 * Expected variables:
 * @var array<string, mixed> $product
 * @var array<int, array<string, mixed>> $allPublishedProducts
 * @var string $baseUrl
 * @var bool $isPreview
 * @var string $editUrl
 */

declare(strict_types=1);

use NdtAdmin\Core\ProductStore;
use NdtAdmin\Core\View;

$slug = (string) ($product['slug'] ?? '');
$data = is_array($product['data'] ?? null) ? $product['data'] : [];
$seo = is_array($data['seo'] ?? null) ? $data['seo'] : [];
$render = is_array($data['rendering'] ?? null) ? $data['rendering'] : [];
$isPreview = !empty($isPreview);
$normalizedBase = rtrim($baseUrl !== '' ? $baseUrl : 'https://YOUR-DOMAIN.com', '/');
$pageUrl = $normalizedBase . '/products/' . $slug;

$titleFa = trim((string) ($data['title_fa'] ?? '')) !== '' ? (string) $data['title_fa'] : $slug;
$heroTitleMarked = trim((string) ($data['hero_title_fa'] ?? '')) !== '' ? (string) $data['hero_title_fa'] : $titleFa;
$layoutVariant = (string) ($data['layout_variant'] ?? 'specs');
$has3d = !empty($render['has_3d']);

$ogImgCandidate = trim((string) ($seo['og_image'] ?? ''));
if ($ogImgCandidate === '') {
    $ogImgCandidate = trim((string) ($data['cover_image'] ?? ''));
}
$ogImgFile = $ogImgCandidate !== '' ? basename((string) preg_replace('/[?#].*$/', '', $ogImgCandidate)) : '';
$ogImgUrl = $ogImgFile !== '' ? ($normalizedBase . '/assets/projects-images/' . rawurlencode($ogImgFile)) : ($normalizedBase . '/assets/logo/NDT-logo-white-bg.png');
$ogW = (int) ($seo['og_image_width'] ?? ($data['cover_width'] ?? 1200));
$ogH = (int) ($seo['og_image_height'] ?? ($data['cover_height'] ?? 896));
$ogAlt = trim((string) ($seo['og_image_alt'] ?? '')) !== '' ? (string) $seo['og_image_alt'] : ((string) ($data['cover_alt'] ?? '') !== '' ? (string) $data['cover_alt'] : $titleFa);

$metaTitle = trim((string) ($seo['meta_title'] ?? '')) !== '' ? (string) $seo['meta_title'] : ($titleFa . ' | نوین درب تهران');
$metaDesc = trim((string) ($seo['meta_description'] ?? '')) !== '' ? (string) $seo['meta_description'] : (string) ($data['lead_fa'] ?? '');
$ogTitle = trim((string) ($seo['og_title'] ?? '')) !== '' ? (string) $seo['og_title'] : $metaTitle;
$ogDesc = trim((string) ($seo['og_description'] ?? '')) !== '' ? (string) $seo['og_description'] : $metaDesc;
$twTitle = trim((string) ($seo['twitter_title'] ?? '')) !== '' ? (string) $seo['twitter_title'] : $metaTitle;
$twDesc = trim((string) ($seo['twitter_description'] ?? '')) !== '' ? (string) $seo['twitter_description'] : $metaDesc;

$serviceType = trim((string) ($seo['service_type'] ?? '')) !== '' ? (string) $seo['service_type'] : ('فروش، نصب، تعمیر و سرویس ' . $titleFa);
$serviceDesc = trim((string) ($seo['service_description'] ?? '')) !== '' ? (string) $seo['service_description'] : $metaDesc;

$faqs = is_array($data['faqs'] ?? null) ? $data['faqs'] : [];
$faqMainEntity = [];
foreach ($faqs as $faq) {
    if (!is_array($faq)) {
        continue;
    }
    $q = trim((string) ($faq['question'] ?? ''));
    $a = trim((string) ($faq['answer'] ?? ''));
    if ($q === '' || $a === '') {
        continue;
    }
    $faqMainEntity[] = [
        '@type' => 'Question',
        'name' => $q,
        'acceptedAnswer' => [
            '@type' => 'Answer',
            'text' => $a,
        ],
    ];
}

$graph = [
    [
        '@type' => 'LocalBusiness',
        '@id' => $normalizedBase . '/#organization',
        'name' => 'نوین درب تهران',
        'alternateName' => ['NDT', 'Novin Darb Tehran'],
        'url' => $normalizedBase . '/',
        'telephone' => ['+98-21-22223221', '+98-912-775-8006', '+98-912-522-6593'],
        'logo' => [
            '@type' => 'ImageObject',
            'url' => $normalizedBase . '/assets/logo/NDT-logo.png',
            'width' => 2400,
            'height' => 1628,
        ],
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => 'بلوار میرداماد، خیابان شاه نظری، کوچه دوم، نرسیده به حصاری، پلاک ۳۴، طبقه چهارم جنوبی',
            'addressLocality' => 'تهران',
            'addressRegion' => 'تهران',
            'addressCountry' => 'IR',
        ],
        'openingHoursSpecification' => [[
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
            'opens' => '00:00',
            'closes' => '23:59',
        ]],
        'areaServed' => ['@type' => 'City', 'name' => 'تهران'],
    ],
    [
        '@type' => 'WebSite',
        '@id' => $normalizedBase . '/#website',
        'url' => $normalizedBase . '/',
        'name' => 'نوین درب تهران',
        'inLanguage' => 'fa-IR',
        'publisher' => ['@id' => $normalizedBase . '/#organization'],
    ],
    [
        '@type' => 'WebPage',
        '@id' => $pageUrl . '#webpage',
        'url' => $pageUrl,
        'name' => $metaTitle,
        'description' => $metaDesc,
        'inLanguage' => 'fa-IR',
        'isPartOf' => ['@id' => $normalizedBase . '/#website'],
        'breadcrumb' => ['@id' => $pageUrl . '#breadcrumb'],
        'mainEntity' => ['@id' => $pageUrl . '#service'],
        'speakable' => [
            '@type' => 'SpeakableSpecification',
            'cssSelector' => ['#product-title', '.page-lead'],
        ],
    ],
    [
        '@type' => 'BreadcrumbList',
        '@id' => $pageUrl . '#breadcrumb',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'صفحه اصلی', 'item' => $normalizedBase . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'محصولات و خدمات', 'item' => $normalizedBase . '/products'],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $titleFa, 'item' => $pageUrl],
        ],
    ],
    [
        '@type' => 'Service',
        '@id' => $pageUrl . '#service',
        'name' => $titleFa,
        'serviceType' => $serviceType,
        'description' => $serviceDesc,
        'url' => $pageUrl,
        'image' => $ogImgUrl,
        'provider' => ['@id' => $normalizedBase . '/#organization'],
        'areaServed' => ['@type' => 'City', 'name' => 'تهران'],
        'hasOfferCatalog' => [
            '@type' => 'OfferCatalog',
            'name' => 'خدمات تخصصی ' . $titleFa,
            'itemListElement' => [
                [
                    '@type' => 'Offer',
                    'itemOffered' => [
                        '@type' => 'Service',
                        'name' => 'نصب و راه‌اندازی تخصصی ' . $titleFa,
                    ],
                ],
                [
                    '@type' => 'Offer',
                    'itemOffered' => [
                        '@type' => 'Service',
                        'name' => 'عیب‌یابی و تعمیر تخصصی ' . $titleFa,
                    ],
                ],
                [
                    '@type' => 'Offer',
                    'itemOffered' => [
                        '@type' => 'Service',
                        'name' => 'سرویس دوره‌ای و نگهداری پیشگیرانه ' . $titleFa,
                    ],
                ],
            ],
        ],
    ],
];

if ($faqMainEntity !== []) {
    $graph[] = [
        '@type' => 'FAQPage',
        '@id' => $pageUrl . '#faq',
        'mainEntity' => $faqMainEntity,
    ];
}

$jsonLd = json_encode(
    ['@context' => 'https://schema.org', '@graph' => $graph],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);

// Build map of published products for related cards
$bySlug = [];
foreach ($allPublishedProducts as $item) {
    $bySlug[(string) ($item['slug'] ?? '')] = $item;
}

$relatedMode = (string) ($data['related_mode'] ?? 'all_others');
$relatedSlugs = (array) ($data['related_slugs'] ?? []);
$relatedNotes = (array) ($data['related_notes'] ?? []);
$resolvedRelated = [];

if ($relatedMode === 'manual' && $relatedSlugs !== []) {
    foreach ($relatedSlugs as $relSlug) {
        $relSlug = trim((string) $relSlug);
        if ($relSlug !== '' && $relSlug !== $slug && isset($bySlug[$relSlug])) {
            $resolvedRelated[] = $bySlug[$relSlug];
        }
    }
}
if ($resolvedRelated === []) {
    foreach ($allPublishedProducts as $item) {
        if ((string) ($item['slug'] ?? '') !== $slug) {
            $resolvedRelated[] = $item;
        }
    }
}

$imagesFa = is_array($data['images_fa'] ?? null) ? $data['images_fa'] : [];
$heroStageLabel = trim((string) ($render['gallery_stage_label_fa'] ?? '')) !== '' ? (string) $render['gallery_stage_label_fa'] : ('گالری تصاویر ' . $titleFa);
$heroViewportLabel = trim((string) ($render['gallery_viewport_label_fa'] ?? '')) !== '' ? (string) $render['gallery_viewport_label_fa'] : ('گالری ' . $titleFa);
$svgViewbox = (string) ($render['svg_fallback_viewbox'] ?? '0 0 400 260');
$svgInner = (string) ($render['svg_fallback_inner'] ?? '');

$coverCandidates = [
    (string) ($data['cover_image'] ?? ''),
    is_array($imagesFa[0] ?? null) ? (string) ($imagesFa[0]['src'] ?? '') : '',
    (string) ($data['chrome_nav_img'] ?? ''),
    is_array($data['seo'] ?? null) ? (string) ($data['seo']['og_image'] ?? '') : '',
];
$coverSrc = '';
foreach ($coverCandidates as $cand) {
    $clean = basename((string) preg_replace('/[?#].*$/', '', trim($cand)));
    if ($clean !== '') {
        $coverSrc = $clean;
        break;
    }
}
$coverAlt = trim((string) ($data['cover_alt'] ?? '')) !== ''
    ? (string) $data['cover_alt']
    : (is_array($imagesFa[0] ?? null) && trim((string) ($imagesFa[0]['alt'] ?? '')) !== '' ? (string) $imagesFa[0]['alt'] : $titleFa);
$coverW = (int) ($data['cover_width'] ?? 1200);
$coverH = (int) ($data['cover_height'] ?? 896);

$editHref = isset($editUrl) ? (string) $editUrl : '../admin/index.php?p=products';
$assetPrefix = $isPreview ? '../' : '../';
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php if ($isPreview): ?>
<base href="../products/">
<?php endif; ?>
<title><?= View::e($metaTitle) ?></title>
<meta name="description" content="<?= View::e($metaDesc) ?>">
<meta name="robots" content="<?= $isPreview ? 'noindex,nofollow' : 'index,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1' ?>">
<meta name="author" content="نوین درب تهران">
<meta name="publisher" content="نوین درب تهران">
<meta name="geo.region" content="IR-07">
<meta name="geo.placename" content="Tehran">
<link rel="canonical" href="<?= View::e($pageUrl) ?>">
<link rel="icon" type="image/svg+xml" href="<?= $assetPrefix ?>assets/logo/NDT-logo-mark.svg">
<link rel="icon" type="image/png" sizes="800x543" href="<?= $assetPrefix ?>assets/logo/NDT-logo-800.png">
<link rel="apple-touch-icon" href="<?= $assetPrefix ?>assets/logo/NDT-logo-white-bg.png">
<link rel="manifest" href="<?= $assetPrefix ?>site.webmanifest">
<meta property="og:type" content="website">
<meta property="og:locale" content="fa_IR">
<meta property="og:site_name" content="نوین درب تهران">
<meta property="og:title" content="<?= View::e($ogTitle) ?>">
<meta property="og:description" content="<?= View::e($ogDesc) ?>">
<meta property="og:url" content="<?= View::e($pageUrl) ?>">
<meta property="og:image" content="<?= View::e($ogImgUrl) ?>">
<meta property="og:image:width" content="<?= (string) $ogW ?>">
<meta property="og:image:height" content="<?= (string) $ogH ?>">
<meta property="og:image:alt" content="<?= View::e($ogAlt) ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= View::e($twTitle) ?>">
<meta name="twitter:description" content="<?= View::e($twDesc) ?>">
<meta name="twitter:image" content="<?= View::e($ogImgUrl) ?>">
<meta name="twitter:image:alt" content="<?= View::e($ogAlt) ?>">
<meta name="theme-color" content="#eeede6">
<meta name="color-scheme" content="only light">
<?php if (!$isPreview): ?>
<script>try{history.scrollRestoration="manual";document.documentElement.classList.add("sp-hold","is-loading");var m=document.querySelector('meta[name="theme-color"]');if(m)m.content="#17251d"}catch(e){}</script>
<style>html.sp-hold{background:#17251d;overflow:hidden}html.sp-hold::before{content:"";position:fixed;inset:0;background:#17251d;z-index:2147483647}</style>
<?php endif; ?>
<link rel="preload" as="font" type="font/woff2" href="<?= $assetPrefix ?>src/fonts/Ayandeh-Black.woff2" crossorigin>
<link rel="stylesheet" href="<?= $assetPrefix ?>src/chrome.css">
<link rel="stylesheet" href="<?= $assetPrefix ?>src/products.css">
<link rel="stylesheet" href="<?= $assetPrefix ?>src/mobile.css" media="(max-width: 63.99em)">
<?php if (!$isPreview): ?>
<link rel="stylesheet" href="<?= $assetPrefix ?>src/splash.css">
<script type="module" src="<?= $assetPrefix ?>src/splash.js"></script>
<?php endif; ?>
<script type="application/ld+json">
<?= $jsonLd . "\n" ?>
</script>
</head>
<body>
<a class="skip" href="#main">رفتن به محتوای اصلی</a>
<div class="progress" aria-hidden="true"></div>
<svg<?= $isPreview ? ' class="vh"' : ' style="position:absolute;inline-size:0;block-size:0;overflow:hidden"' ?> aria-hidden="true" xmlns="http://www.w3.org/2000/svg"><defs>
<?php if ($has3d && $svgInner !== ''): ?>
<symbol id="fallback-<?= View::e($slug) ?>" viewBox="<?= View::e($svgViewbox) ?>"><?= $svgInner ?></symbol>
<?php endif; ?>
<symbol id="gallery-prev" viewBox="0 0 24 24"><path d="M5 12h14m-6-7 7 7-7 7"/></symbol>
<symbol id="gallery-next" viewBox="0 0 24 24"><path d="M19 12H5m6 7-7-7 7-7"/></symbol>
</defs></svg>

<noscript>
  <header>
    <nav aria-label="ناوبری اصلی">
      <a href="../">صفحه اصلی</a> |
      <a href="../products" aria-current="page">محصولات و خدمات</a> |
      <a href="../articles">مقالات</a> |
      <a href="../contact">ارتباط با ما</a> |
      <a href="../en/" lang="en" hreflang="en">English</a>
    </nav>
  </header>
</noscript>

<main id="main" data-service="<?= View::e($slug) ?>">
<?php if ($isPreview): ?>
  <section class="detail-band detail-band--surface" aria-label="نوار پیش‌نمایش پیش‌نویس">
    <div class="wrap">
      <div class="open-slot open-slot--subtle">
        <span class="open-slot-title">حالت پیش‌نمایش امضاشده (منتشر نشده)</span>
        <p>این صفحه پیش‌نمایش نسخهٔ ذخیره شده در پیش‌نویس است و هنوز روی فایل‌های عمومی سایت منتشر نشده است. برای بازگشت به ویرایشگر یا انتشار، به پنل مدیریت برگردید: <a class="btn btn--secondary" href="<?= View::e($editHref) ?>">بازگشت به ویرایش محصول</a></p>
      </div>
    </div>
  </section>
<?php endif; ?>
  <!-- ۱. هدر محصول: مسیر، عنوان، کاربرد و گالری -->
  <section class="product-hero" aria-labelledby="product-title">
    <div class="wrap">
      <nav class="breadcrumb" aria-label="مسیر صفحه">
        <a href="../">صفحه اصلی</a>
        <span class="breadcrumb-sep" aria-hidden="true">/</span>
        <a href="../products">محصولات و خدمات</a>
        <span class="breadcrumb-sep" aria-hidden="true">/</span>
        <span aria-current="page"><?= View::e($titleFa) ?></span>
      </nav>

      <div class="product-hero-grid">
        <div class="product-hero-copy">
          <h1 id="product-title" class="page-title"><?= ProductStore::formatTitleEm($heroTitleMarked) ?></h1>
          <p class="page-lead"><?= View::e((string) ($data['lead_fa'] ?? '')) ?></p>
          <div class="product-hero-actions">
            <a class="btn btn--primary" href="../contact?service=<?= View::e($slug) ?>"><?= View::e((string) ($data['hero_primary_cta_label'] ?? 'درخواست مشاوره و قیمت')) ?></a>
            <a class="btn btn--secondary" href="<?= View::e(preg_replace('/^(.*?)(?:index)?\.html(?=[?#]|$)/', '$1', (string) ($data['hero_secondary_cta_href'] ?? '../products')) ?? '../products') ?>"><?= View::e((string) ($data['hero_secondary_cta_label'] ?? 'بازگشت به لیست محصولات')) ?></a>
          </div>
        </div>

<?php if ($has3d): ?>
        <div class="product-stage" data-gallery data-slide-kind="3d" aria-roledescription="گالری" aria-label="<?= View::e($heroStageLabel) ?>">
          <div class="gallery-viewport" id="gallery-<?= View::e($slug) ?>" data-gallery-viewport role="group" aria-roledescription="اسلایدر" tabindex="0" aria-label="<?= View::e($heroViewportLabel) ?>">
            <div class="gallery-track" data-gallery-track>
              <div class="gallery-slide gallery-slide--3d is-active" role="group" aria-roledescription="اسلاید" aria-label="نمای سه‌بعدی">
                <div id="render-<?= View::e($slug) ?>" class="render-host" role="group" aria-label="<?= View::e((string) ($render['render_label_fa'] ?? ('مدل سه‌بعدی ' . $titleFa))) ?>">
                  <svg class="model-fallback" viewBox="<?= View::e($svgViewbox) ?>" aria-hidden="true"><use href="#fallback-<?= View::e($slug) ?>"/></svg>
                  <button class="model-toggle model-toggle--overlay" type="button" aria-pressed="false" aria-label="<?= View::e((string) ($render['toggle_label_fa'] ?? ('باز و بسته کردن ' . $titleFa))) ?>" hidden>
                    <svg class="model-icon model-icon--open" viewBox="0 0 24 24" aria-hidden="true"><path d="M10 6 4 12l6 6M14 6l6 6-6 6"/></svg>
                    <svg class="model-icon model-icon--close" viewBox="0 0 24 24" aria-hidden="true"><path d="m4 6 6 6-6 6M20 6l-6 6 6 6"/></svg>
                  </button>
                </div>
                <button class="gallery-open" type="button" data-gallery-open>گالری تصاویر <svg viewBox="0 0 24 24" aria-hidden="true"><use href="#gallery-next"/></svg></button>
              </div>
            </div>
          </div>
          <div class="gallery-progress" aria-hidden="true"><span></span></div>
          <div class="gallery-deck">
            <div class="gallery-dots" role="group" aria-label="انتخاب اسلاید"></div>
            <div class="model-scrubber" hidden>
              <input class="model-scrubber-input" type="range" min="0" max="100" step="0.5" value="25" data-model-slider aria-label="<?= View::e((string) ($render['scrubber_label_fa'] ?? ('کنترل میزان باز و بسته شدن ' . $titleFa))) ?>" aria-valuetext="۲۵٪">
            </div>
            <div class="gallery-nav">
              <button class="gallery-arrow" type="button" data-gallery-prev aria-label="اسلاید قبلی" aria-controls="gallery-<?= View::e($slug) ?>" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#gallery-prev"/></svg></button>
              <button class="gallery-arrow" type="button" data-gallery-next aria-label="اسلاید بعدی" aria-controls="gallery-<?= View::e($slug) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#gallery-next"/></svg></button>
            </div>
          </div>
          <p class="vh" role="status" aria-live="polite" data-gallery-live></p>
<?php if ($coverSrc !== ''): ?>
          <noscript>
            <img src="../assets/projects-images/<?= View::e(rawurlencode($coverSrc)) ?>" alt="<?= View::e($coverAlt) ?>" width="<?= (string) $coverW ?>" height="<?= (string) $coverH ?>" loading="eager" fetchpriority="high">
          </noscript>
<?php endif; ?>
        </div>
<?php else: ?>
<?php
$photoSlides = array_values(array_filter($imagesFa, static fn ($im): bool => is_array($im) && trim((string) ($im['src'] ?? '')) !== ''));
if ($photoSlides === [] && $coverSrc !== '') {
    $photoSlides = [['src' => $coverSrc, 'title' => $titleFa, 'alt' => $coverAlt]];
}
$slideCount = count($photoSlides);
?>
        <div class="product-stage" data-gallery data-slide-kind="photo" aria-roledescription="گالری" aria-label="<?= View::e($heroStageLabel) ?>">
          <div class="gallery-viewport" id="gallery-<?= View::e($slug) ?>" data-gallery-viewport role="group" aria-roledescription="اسلایدر" tabindex="0" aria-label="<?= View::e($heroViewportLabel) ?>">
            <div class="gallery-track" data-gallery-track>
<?php if ($slideCount > 0): ?>
<?php foreach ($photoSlides as $idx => $img): ?>
<?php
    $slideSrc = basename((string) preg_replace('/[?#].*$/', '', trim((string) ($img['src'] ?? ''))));
    $slideTitle = trim((string) ($img['title'] ?? '')) !== '' ? (string) $img['title'] : $titleFa;
    $slideAlt = trim((string) ($img['alt'] ?? '')) !== '' ? (string) $img['alt'] : ($coverAlt !== '' ? $coverAlt : $titleFa);
?>
              <figure class="gallery-slide gallery-slide--photo<?= $idx === 0 ? ' is-active' : '' ?>" role="group" aria-roledescription="اسلاید" aria-label="<?= View::e(($idx + 1) . ' از ' . $slideCount . ': ' . $slideTitle) ?>">
                <img src="../assets/projects-images/<?= View::e(rawurlencode($slideSrc)) ?>" alt="<?= View::e($slideAlt) ?>" loading="<?= $idx === 0 ? 'eager' : 'lazy' ?>"<?= $idx === 0 ? ' fetchpriority="high"' : '' ?> decoding="async">
              </figure>
<?php endforeach; ?>
<?php else: ?>
              <figure class="gallery-slide gallery-slide--photo is-active" role="group" aria-roledescription="اسلاید" aria-label="1 از 1: <?= View::e($titleFa) ?>">
                <img src="../assets/logo/NDT-logo-white-bg.png" alt="<?= View::e($titleFa) ?>" loading="eager" fetchpriority="high" decoding="async">
              </figure>
<?php endif; ?>
            </div>
          </div>
<?php if ($slideCount > 1): ?>
          <div class="gallery-progress" aria-hidden="true"><span></span></div>
          <div class="gallery-deck">
            <div class="gallery-dots" role="group" aria-label="انتخاب اسلاید"></div>
            <div class="gallery-nav">
              <button class="gallery-arrow" type="button" data-gallery-prev aria-label="اسلاید قبلی" aria-controls="gallery-<?= View::e($slug) ?>" disabled><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#gallery-prev"/></svg></button>
              <button class="gallery-arrow" type="button" data-gallery-next aria-label="اسلاید بعدی" aria-controls="gallery-<?= View::e($slug) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><use href="#gallery-next"/></svg></button>
            </div>
          </div>
          <p class="vh" role="status" aria-live="polite" data-gallery-live></p>
<?php endif; ?>
<?php if ($coverSrc !== ''): ?>
          <noscript>
            <img src="../assets/projects-images/<?= View::e(rawurlencode($coverSrc)) ?>" alt="<?= View::e($coverAlt) ?>" width="<?= (string) $coverW ?>" height="<?= (string) $coverH ?>" loading="eager" fetchpriority="high">
          </noscript>
<?php endif; ?>
        </div>
<?php endif; ?>
      </div>
    </div>
  </section>

<?php if ($layoutVariant === 'showcase'): ?>
<?php if (!empty($data['suitable_spaces'])): ?>
  <!-- ۲. مناسب چه کسی / چه فضایی است -->
  <section class="detail-band detail-band--surface" aria-labelledby="audience-title">
    <div class="wrap detail-split">
      <div class="detail-sticky">
        <h2 id="audience-title" class="detail-heading"><?= ProductStore::formatTitleEm((string) ($data['audience_heading_fa'] ?? 'مناسب چه *فضایی* است؟')) ?></h2>
      </div>
      <div class="audience-grid">
<?php foreach ((array) $data['suitable_spaces'] as $space): ?>
<?php if (!is_array($space)) { continue; } ?>
        <article class="audience-item">
          <h3><?= View::e((string) ($space['title'] ?? '')) ?></h3>
          <p><?= View::e((string) ($space['text'] ?? '')) ?></p>
        </article>
<?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if (!empty($data['scope_items'])): ?>
  <!-- ۳. خدمات ما برای این محصول: نصب، تعمیر، سرویس -->
  <section class="detail-band" aria-labelledby="scope-title">
    <div class="wrap detail-split">
      <div class="detail-sticky">
        <h2 id="scope-title" class="detail-heading"><?= ProductStore::formatTitleEm((string) ($data['scope_heading_fa'] ?? ('خدمات ما برای *' . $titleFa . '*'))) ?></h2>
      </div>
      <div class="service-scope-grid">
<?php foreach ((array) $data['scope_items'] as $item): ?>
<?php if (!is_array($item)) { continue; } ?>
        <article class="scope-card">
          <h3><?= View::e((string) ($item['title'] ?? '')) ?></h3>
          <p><?= View::e((string) ($item['text'] ?? '')) ?></p>
        </article>
<?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if ($faqMainEntity !== []): ?>
  <!-- ۴. سوالات متداول -->
  <section class="detail-band detail-band--surface" aria-labelledby="faq-title">
    <div class="wrap detail-split">
      <div class="detail-sticky">
        <h2 id="faq-title" class="detail-heading"><?= ProductStore::formatTitleEm((string) ($data['faq_heading_fa'] ?? ('سوالات متداول *' . $titleFa . '*'))) ?></h2>
      </div>
      <div class="faq-list">
<?php foreach ($faqs as $faq): ?>
<?php if (!is_array($faq) || trim((string) ($faq['question'] ?? '')) === '') { continue; } ?>
        <details class="faq-item" name="faq">
          <summary><?= View::e((string) ($faq['question'] ?? '')) ?></summary>
          <div class="faq-body"><?= View::e((string) ($faq['answer'] ?? '')) ?></div>
        </details>
<?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if (!empty($data['final_cta_title'])): ?>
  <!-- ۵. CTA پایانی -->
  <section class="final-cta-band" aria-labelledby="final-cta-title">
    <div class="wrap final-cta-in">
      <div class="final-cta-copy">
        <h2 id="final-cta-title"><?= View::e((string) $data['final_cta_title']) ?></h2>
        <p><?= View::e((string) ($data['final_cta_text'] ?? '')) ?></p>
      </div>
      <a class="btn btn--primary" href="../contact?service=<?= View::e($slug) ?>"><?= View::e((string) ($data['final_cta_button'] ?? 'درخواست مشاوره')) ?></a>
    </div>
  </section>
<?php endif; ?>
<?php else: ?>
<?php if (!empty($data['prose_blocks'])): ?>
  <section class="detail-band detail-band--surface" aria-labelledby="desc-title">
    <div class="wrap detail-split">
      <div class="detail-sticky">
        <h2 id="desc-title" class="detail-heading"><?= ProductStore::formatTitleEm((string) ($data['prose_heading_fa'] ?? 'معرفی و *عملکرد سیستم*')) ?></h2>
      </div>
      <div class="prose-slot">
<?php foreach ((array) $data['prose_blocks'] as $block): ?>
<?php if (!is_array($block)) { continue; } ?>
        <div class="open-slot">
          <span class="open-slot-title"><?= View::e((string) ($block['title'] ?? '')) ?></span>
          <p><?= View::e((string) ($block['text'] ?? '')) ?></p>
        </div>
<?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if (!empty($data['specs'])): ?>
  <section class="detail-band" aria-labelledby="specs-title">
    <div class="wrap detail-split">
      <div class="detail-sticky">
        <h2 id="specs-title" class="detail-heading"><?= ProductStore::formatTitleEm((string) ($data['specs_heading_fa'] ?? 'پارامترها و *مشخصات پایه*')) ?></h2>
      </div>
      <dl class="specs-list">
<?php foreach ((array) $data['specs'] as $spec): ?>
<?php if (!is_array($spec)) { continue; } ?>
        <div class="specs-row"><dt><?= View::e((string) ($spec['label'] ?? '')) ?></dt><dd><?= View::e((string) ($spec['value'] ?? '')) ?></dd></div>
<?php endforeach; ?>
      </dl>
    </div>
  </section>
<?php endif; ?>

<?php if (!empty($data['scope_items'])): ?>
  <section class="detail-band detail-band--surface" aria-labelledby="scope-title">
    <div class="wrap">
      <div class="detail-band-head">
        <h2 id="scope-title" class="detail-heading"><?= ProductStore::formatTitleEm((string) ($data['scope_heading_fa'] ?? 'خدمات ما برای *این محصول*')) ?></h2>
      </div>
      <div class="service-scope-grid">
<?php foreach ((array) $data['scope_items'] as $item): ?>
<?php if (!is_array($item)) { continue; } ?>
        <article class="scope-card">
          <h3><?= View::e((string) ($item['title'] ?? '')) ?></h3>
          <p><?= View::e((string) ($item['text'] ?? '')) ?></p>
        </article>
<?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if ($faqMainEntity !== []): ?>
  <section class="detail-band" aria-labelledby="faq-title">
    <div class="wrap detail-split">
      <div class="detail-sticky">
        <h2 id="faq-title" class="detail-heading"><?= ProductStore::formatTitleEm((string) ($data['faq_heading_fa'] ?? 'سوالات متداول *خریداران*')) ?></h2>
      </div>
      <div class="faq-list">
<?php foreach ($faqs as $faq): ?>
<?php if (!is_array($faq) || trim((string) ($faq['question'] ?? '')) === '') { continue; } ?>
        <details class="faq-item" name="faq">
          <summary><?= View::e((string) ($faq['question'] ?? '')) ?></summary>
          <div class="faq-body"><?= View::e((string) ($faq['answer'] ?? '')) ?></div>
        </details>
<?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>
<?php endif; ?>

<?php foreach ((array) ($data['custom_sections'] ?? []) as $csIdx => $cSec): ?>
<?php
    if (!is_array($cSec)) { continue; }
    $cHeading = trim((string) ($cSec['heading'] ?? ''));
    $cKind = (string) ($cSec['kind'] ?? 'specs');
    if (!in_array($cKind, ['specs', 'cards', 'prose'], true)) { $cKind = 'specs'; }
    $cSurface = !empty($cSec['surface']);
    $cItems = array_values(array_filter((array) ($cSec['items'] ?? []), static fn ($it): bool => is_array($it)));
    if ($cHeading === '' && $cItems === []) { continue; }
    $cSectionId = 'custom-sec-' . ($csIdx + 1);
?>
  <section class="detail-band<?= $cSurface ? ' detail-band--surface' : '' ?>" aria-labelledby="<?= View::e($cSectionId) ?>">
    <div class="wrap detail-split">
      <div class="detail-sticky">
        <h2 id="<?= View::e($cSectionId) ?>" class="detail-heading"><?= ProductStore::formatTitleEm($cHeading !== '' ? $cHeading : 'بخش تکمیلی') ?></h2>
      </div>
<?php if ($cKind === 'specs'): ?>
      <dl class="specs-list">
<?php foreach ($cItems as $it): ?>
        <div class="specs-row"><dt><?= View::e((string) ($it['label'] ?? '')) ?></dt><dd><?= View::e((string) ($it['value'] ?? '')) ?></dd></div>
<?php endforeach; ?>
      </dl>
<?php elseif ($cKind === 'cards'): ?>
      <div class="service-scope-grid">
<?php foreach ($cItems as $it): ?>
        <article class="scope-card">
          <h3><?= View::e((string) ($it['title'] ?? '')) ?></h3>
          <p><?= View::e((string) ($it['text'] ?? '')) ?></p>
        </article>
<?php endforeach; ?>
      </div>
<?php else: ?>
      <div class="prose-slot">
<?php foreach ($cItems as $it): ?>
        <div class="open-slot">
          <span class="open-slot-title"><?= View::e((string) ($it['title'] ?? '')) ?></span>
          <p><?= View::e((string) ($it['text'] ?? '')) ?></p>
        </div>
<?php endforeach; ?>
      </div>
<?php endif; ?>
    </div>
  </section>
<?php endforeach; ?>

<?php if ($resolvedRelated !== []): ?>
  <section class="related-band" aria-labelledby="related-title">
    <div class="wrap">
      <div class="related-head">
        <h2 id="related-title"><?= View::e((string) ($data['related_title'] ?? 'سایر محصولات نوین درب تهران')) ?></h2>
        <a class="btn btn--secondary" href="../products">مشاهده همهٔ محصولات</a>
      </div>
      <div class="related-grid"<?= $relatedMode === 'manual' ? ' data-related-products="' . View::e($slug) . '" data-related-list="' . View::e(implode(',', array_map(static fn ($r) => (string) $r['slug'], $resolvedRelated))) . '"' : '' ?>>
<?php foreach ($resolvedRelated as $rel): ?>
<?php
    $rSlug = (string) ($rel['slug'] ?? '');
    $rData = is_array($rel['data'] ?? null) ? $rel['data'] : [];
    $rTitle = (string) ($rData['title_fa'] ?? ($rel['title'] ?? $rSlug));
    $rNote = (string) ($relatedNotes[$rSlug] ?? ($rData['products_js_summary'] ?? ($rData['home_summary_fa'] ?? ($rData['catalog_use_fa'] ?? ''))));
?>
        <a class="related-card" href="./<?= View::e($rSlug) ?>">
          <span class="related-card-title"><?= View::e($rTitle) ?></span>
          <span class="related-card-note"><?= View::e($rNote) ?></span>
        </a>
<?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>
</main>

<noscript>
  <footer>
    <p><?= View::e((string) ($render['noscript_footer_text_fa'] ?? ('نوین درب تهران — فروش، نصب، تعمیر و سرویس ' . $titleFa . ' در تهران (شبانه‌روزی، همه روزهای هفته) — نشانی: تهران، بلوار میرداماد، خیابان شاه نظری، کوچه دوم، نرسیده به حصاری، پلاک ۳۴، طبقه چهارم جنوبی — تلفن: 021 22223221، 09127758006، 09125226593.'))) ?></p>
    <nav aria-label="دسترسی سریع فوتر">
      <a href="../">صفحه اصلی</a> |
      <a href="../products">محصولات و خدمات</a> |
      <a href="<?= View::e(preg_replace('/^(.*?)(?:index)?\.html(?=[?#]|$)/', '$1', (string) ($render['noscript_footer_guide_href'] ?? '../articles')) ?? '../articles') ?>"><?= View::e((string) ($render['noscript_footer_guide_label'] ?? 'مقالات')) ?></a> |
      <a href="../contact?service=<?= View::e($slug) ?>">درخواست مشاوره</a>
    </nav>
  </footer>
</noscript>

<script type="module" src="<?= $assetPrefix ?>src/chrome.js"></script>
<script type="module" src="<?= $assetPrefix ?>src/products.js"></script>
</body>
</html>
