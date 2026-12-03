<?php
/**
 * Static & Signed-Preview HTML Template for Article Detail Pages (/articles/{slug}.html).
 * Strict plain-text escaping + whitelist inline formatting + @graph JSON-LD (BlogPosting).
 *
 * Expected variables:
 * @var array<string, mixed> $article
 * @var array<int, array<string, mixed>> $allCatalogArticles
 * @var array<string, string> $categoryTitles
 * @var array<string, string> $productTitles
 * @var string $baseUrl
 * @var bool $isPreview
 * @var string $editUrl
 */

declare(strict_types=1);

use NdtAdmin\Core\ArticleStore;
use NdtAdmin\Core\BlockRegistry;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\ProductStore;
use NdtAdmin\Core\View;

$slug = (string) ($article['slug'] ?? '');
$data = is_array($article['data'] ?? null) ? $article['data'] : [];
$seo = is_array($data['seo'] ?? null) ? $data['seo'] : [];
$isPreview = !empty($isPreview);
$normalizedBase = rtrim($baseUrl !== '' ? $baseUrl : 'https://YOUR-DOMAIN.com', '/');
$pageUrl = $normalizedBase . '/articles/' . $slug;

$titleFa = trim((string) ($data['title'] ?? '')) !== '' ? (string) $data['title'] : $slug;
$heroTitleMarked = trim((string) ($data['hero_title_fa'] ?? '')) !== '' ? (string) $data['hero_title_fa'] : $titleFa;
$shortTitle = trim((string) ($data['short_title'] ?? '')) !== '' ? (string) $data['short_title'] : $titleFa;
$leadFa = trim((string) ($data['lead'] ?? ''));

$catKey = trim((string) ($data['category'] ?? ''));
$catTitle = $catKey !== '' ? (string) ($categoryTitles[$catKey] ?? '') : '';
$authorShort = trim((string) ($data['author'] ?? '')) !== '' ? (string) $data['author'] : 'تیم فنی نوین درب';
$headAuthor = trim((string) ($data['head_author'] ?? '')) !== '' ? (string) $data['head_author'] : 'تیم فنی نوین درب تهران';

$pubDate = trim((string) ($data['published_at'] ?? '')) !== '' ? (string) $data['published_at'] : gmdate('Y-m-d');
$modDate = trim((string) ($data['modified_at'] ?? '')) !== '' ? (string) $data['modified_at'] : gmdate('Y-m-d');
$pubJalaliLong = JalaliDate::formatDate($pubDate, 'Asia/Tehran', true);

$metrics = ArticleStore::computeMetrics($data);
$readingMinutes = (int) ($metrics['reading_minutes'] ?: ($data['reading_minutes'] ?? 4));
$tocItems = $metrics['toc'];

$coverSrc = basename((string) preg_replace('/[?#].*$/', '', trim((string) ($data['cover_image'] ?? ''))));
$coverAlt = trim((string) ($data['cover_alt'] ?? '')) !== '' ? (string) $data['cover_alt'] : $titleFa;
$coverCaption = trim((string) ($data['cover_caption'] ?? ''));
$coverW = max(120, (int) ($data['cover_width'] ?? 1200));
$coverH = max(120, (int) ($data['cover_height'] ?? 896));

$ogImgFile = basename((string) preg_replace('/[?#].*$/', '', trim((string) ($seo['og_image'] ?? $coverSrc))));
if ($ogImgFile === '') {
    $ogImgFile = $coverSrc;
}
$ogImgUrl = $ogImgFile !== '' ? ($normalizedBase . '/assets/projects-images/' . rawurlencode($ogImgFile)) : ($normalizedBase . '/assets/logo/NDT-logo-white-bg.png');
$ogW = max(120, (int) ($seo['og_image_width'] ?? $coverW));
$ogH = max(120, (int) ($seo['og_image_height'] ?? $coverH));
$ogAlt = trim((string) ($seo['og_image_alt'] ?? '')) !== '' ? (string) $seo['og_image_alt'] : $coverAlt;

$metaTitle = trim((string) ($seo['meta_title'] ?? '')) !== '' ? (string) $seo['meta_title'] : ($titleFa . ' | نوین درب تهران');
$metaDesc = trim((string) ($seo['meta_description'] ?? '')) !== '' ? (string) $seo['meta_description'] : $leadFa;
$ogTitle = trim((string) ($seo['og_title'] ?? '')) !== '' ? (string) $seo['og_title'] : ($titleFa . ' | نوین درب تهران');
$ogDesc = trim((string) ($seo['og_description'] ?? '')) !== '' ? (string) $seo['og_description'] : $metaDesc;
$twTitle = trim((string) ($seo['twitter_title'] ?? '')) !== '' ? (string) $seo['twitter_title'] : $ogTitle;
$twDesc = trim((string) ($seo['twitter_description'] ?? '')) !== '' ? (string) $seo['twitter_description'] : $ogDesc;
$isNoindex = $isPreview || !empty($seo['noindex']);

$relProdKey = trim((string) ($data['related_product_key'] ?? ''));
$relProdTitle = $relProdKey !== '' ? ($productTitles[$relProdKey] ?? $relProdKey) : '';
$audienceFa = trim((string) ($data['audience_fa'] ?? '')) !== '' ? (string) $data['audience_fa'] : 'مسکونی و اداری';

$asideHeading = trim((string) ($data['aside_note_heading'] ?? '')) !== '' ? (string) $data['aside_note_heading'] : 'بررسی ورودی ساختمان';
$asideText = trim((string) ($data['aside_note_text'] ?? ''));
$asideBtnLabel = trim((string) ($data['aside_note_cta_label'] ?? '')) !== '' ? (string) $data['aside_note_cta_label'] : 'ثبت درخواست مشاوره';
$asideBtnHrefInfo = ArticleStore::resolveInlineHref((string) ($data['aside_note_cta_href'] ?? '/contact'), 'detail')
    ?? ['href' => '../contact', 'external' => false];

$graph = [
    [
        '@type' => 'LocalBusiness',
        '@id' => $normalizedBase . '/#organization',
        'name' => 'نوین درب تهران',
        'alternateName' => ['NDT', 'Novin Darb Tehran'],
        'url' => $normalizedBase . '/',
        'logo' => [
            '@type' => 'ImageObject',
            'url' => $normalizedBase . '/assets/logo/NDT-logo.png',
            'width' => 2400,
            'height' => 1628,
        ],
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
        'name' => $titleFa . ' | نوین درب تهران',
        'description' => $metaDesc,
        'inLanguage' => 'fa-IR',
        'isPartOf' => ['@id' => $normalizedBase . '/#website'],
        'breadcrumb' => ['@id' => $pageUrl . '#breadcrumb'],
    ],
    [
        '@type' => 'BreadcrumbList',
        '@id' => $pageUrl . '#breadcrumb',
        'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'صفحه اصلی', 'item' => $normalizedBase . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'مقالات', 'item' => $normalizedBase . '/articles'],
            ['@type' => 'ListItem', 'position' => 3, 'name' => $shortTitle, 'item' => $pageUrl],
        ],
    ],
    [
        '@type' => 'BlogPosting',
        '@id' => $pageUrl . '#article',
        'headline' => $titleFa,
        'description' => $metaDesc,
        'image' => [
            '@type' => 'ImageObject',
            'url' => $ogImgUrl,
            'width' => $ogW,
            'height' => $ogH,
        ],
        'datePublished' => $pubDate,
        'dateModified' => $modDate,
        ...($catTitle !== '' ? ['articleSection' => $catTitle] : []),
        'inLanguage' => 'fa-IR',
        'author' => ['@id' => $normalizedBase . '/#organization'],
        'publisher' => ['@id' => $normalizedBase . '/#organization'],
        'mainEntityOfPage' => ['@id' => $pageUrl . '#webpage'],
    ],
];

$faqMainEntity = [];
foreach ((array) ($data['blocks'] ?? []) as $blk) {
    if (!is_array($blk) || ($blk['type'] ?? '') !== 'faq') {
        continue;
    }
    if (!empty($blk['props']['hidden']) || !empty($blk['hidden'])) {
        continue;
    }
    foreach ((array) ($blk['items'] ?? []) as $fq) {
        if (!is_array($fq)) {
            continue;
        }
        $qTxt = trim((string) ($fq['q'] ?? ''));
        $aRuns = is_array($fq['a_runs'] ?? null) ? $fq['a_runs'] : [];
        $aTxt = $aRuns !== []
            ? BlockRegistry::runsToPlainText($aRuns)
            : ArticleStore::stripMarkdown(trim((string) ($fq['a'] ?? '')));
        if ($qTxt !== '' && $aTxt !== '') {
            $faqMainEntity[] = [
                '@type' => 'Question',
                'name' => $qTxt,
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $aTxt,
                ],
            ];
        }
    }
}
if ($faqMainEntity !== []) {
    $graph[] = [
        '@type' => 'FAQPage',
        '@id' => $pageUrl . '#faq',
        'isPartOf' => ['@id' => $pageUrl . '#webpage'],
        'mainEntity' => $faqMainEntity,
    ];
}

$jsonLd = json_encode(
    ['@context' => 'https://schema.org', '@graph' => $graph],
    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
);

// Resolve up to 3 related articles
$bySlug = [];
foreach ($allCatalogArticles as $item) {
    $bySlug[(string) ($item['slug'] ?? '')] = $item;
}
$relatedArticles = [];
$manualSlugs = ($data['related_mode'] ?? 'auto') === 'manual' ? (array) ($data['related_slugs'] ?? []) : [];
foreach ($manualSlugs as $rs) {
    $rs = trim((string) $rs);
    if ($rs !== '' && $rs !== $slug && isset($bySlug[$rs])) {
        $relatedArticles[$rs] = $bySlug[$rs];
    }
}
if (count($relatedArticles) < 3) {
    // Prefer same category first, then others
    foreach ($allCatalogArticles as $cand) {
        $cs = (string) ($cand['slug'] ?? '');
        if ($cs === '' || $cs === $slug || isset($relatedArticles[$cs])) {
            continue;
        }
        $cCat = (string) ($cand['data']['category'] ?? ($cand['category'] ?? ''));
        if ($cCat === $catKey) {
            $relatedArticles[$cs] = $cand;
            if (count($relatedArticles) >= 3) {
                break;
            }
        }
    }
}
if (count($relatedArticles) < 3) {
    foreach ($allCatalogArticles as $cand) {
        $cs = (string) ($cand['slug'] ?? '');
        if ($cs === '' || $cs === $slug || isset($relatedArticles[$cs])) {
            continue;
        }
        $relatedArticles[$cs] = $cand;
        if (count($relatedArticles) >= 3) {
            break;
        }
    }
}
$relatedArticles = array_values(array_slice($relatedArticles, 0, 3));

$articlesMap = [];
foreach ($allCatalogArticles as $catArt) {
    $aSlug = (string) ($catArt['slug'] ?? '');
    if ($aSlug === '') {
        continue;
    }
    $ad = is_array($catArt['data'] ?? null) ? $catArt['data'] : [];
    $articlesMap[$aSlug] = [
        'title' => trim((string) ($ad['title'] ?? ($catArt['title'] ?? $aSlug))),
    ];
}

$proseHtml = ArticleStore::renderProseSectionsHtml($data, [
    'toc' => $tocItems,
    'products_map' => isset($productsMap) && is_array($productsMap) ? $productsMap : [],
    'articles_map' => $articlesMap,
]);
$noscriptFooter = trim((string) ($data['noscript_footer_text_fa'] ?? ''));
if ($noscriptFooter === '') {
    $noscriptFooter = 'نوین درب تهران — خدمات نصب، تعمیر و سرویس درب‌های اتوماتیک در تهران.';
}
$editHref = isset($editUrl) ? (string) $editUrl : 'index.php?p=articles';
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php if ($isPreview): ?>
<base href="../articles/">
<?php endif; ?>
<title><?= View::e($metaTitle) ?></title>
<meta name="description" content="<?= View::e($metaDesc) ?>">
<meta name="robots" content="<?= $isNoindex ? 'noindex,nofollow' : 'index,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1' ?>">
<meta name="author" content="<?= View::e($headAuthor) ?>">
<meta name="publisher" content="نوین درب تهران">
<meta name="geo.region" content="IR-07">
<meta name="geo.placename" content="Tehran">
<link rel="canonical" href="<?= View::e($pageUrl) ?>">
<link rel="icon" type="image/svg+xml" href="../assets/logo/NDT-logo-mark.svg">
<link rel="icon" type="image/png" sizes="800x543" href="../assets/logo/NDT-logo-800.png">
<link rel="apple-touch-icon" href="../assets/logo/NDT-logo-white-bg.png">
<link rel="manifest" href="../site.webmanifest">
<meta property="og:type" content="article">
<meta property="article:published_time" content="<?= View::e($pubDate) ?>">
<meta property="article:modified_time" content="<?= View::e($modDate) ?>">
<?php if ($catTitle !== ''): ?>
<meta property="article:section" content="<?= View::e($catTitle) ?>">
<?php endif; ?>
<meta property="og:locale" content="fa_IR">
<meta property="og:site_name" content="نوین درب تهران">
<meta property="og:title" content="<?= View::e($ogTitle) ?>">
<meta property="og:description" content="<?= View::e($ogDesc) ?>">
<meta property="og:url" content="<?= View::e($pageUrl) ?>">
<meta property="og:image" content="<?= View::e($ogImgUrl) ?>">
<meta property="og:image:alt" content="<?= View::e($ogAlt) ?>">
<meta property="og:image:width" content="<?= (string) $ogW ?>">
<meta property="og:image:height" content="<?= (string) $ogH ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= View::e($twTitle) ?>">
<meta name="twitter:description" content="<?= View::e($twDesc) ?>">
<meta name="twitter:image" content="<?= View::e($ogImgUrl) ?>">
<meta name="twitter:image:alt" content="<?= View::e($ogAlt) ?>">
<meta name="theme-color" content="#eeede6">
<meta name="color-scheme" content="only light">
<?php if ($coverSrc !== ''): ?>
<link rel="preload" as="image" href="../assets/projects-images/<?= View::e(rawurlencode($coverSrc)) ?>" fetchpriority="high">
<?php endif; ?>
<?php if (!$isPreview): ?>
<script>try{history.scrollRestoration="manual";document.documentElement.classList.add("sp-hold","is-loading");var m=document.querySelector('meta[name="theme-color"]');if(m)m.content="#17251d"}catch(e){}</script>
<style>html.sp-hold{background:#17251d;overflow:hidden}html.sp-hold::before{content:"";position:fixed;inset:0;background:#17251d;z-index:2147483647}</style>
<?php endif; ?>
<link rel="preload" as="font" type="font/woff2" href="../src/fonts/Ayandeh-Black.woff2" crossorigin>
<link rel="stylesheet" href="../src/chrome.css">
<link rel="stylesheet" href="../src/articles.css">
<link rel="stylesheet" href="../src/mobile.css" media="(max-width: 63.99em)">
<?php if (!$isPreview): ?>
<link rel="stylesheet" href="../src/splash.css">
<script type="module" src="../src/splash.js"></script>
<?php endif; ?>
<script type="application/ld+json">
<?= $jsonLd . "\n" ?>
</script>
</head>
<body>
<a class="skip" href="#main">رفتن به محتوای اصلی</a>
<div class="progress" aria-hidden="true"></div>

<noscript>
  <header>
    <nav aria-label="ناوبری اصلی">
      <a href="../">صفحه اصلی</a> |
      <a href="../products">محصولات و خدمات</a> |
      <a href="../articles" aria-current="page">مقالات</a> |
      <a href="../contact">ارتباط با ما</a> |
      <a href="../en/" lang="en" hreflang="en">English</a>
    </nav>
  </header>
</noscript>

<main id="main" data-article-detail data-font-scale="sm" data-reading-minutes="<?= (string) $readingMinutes ?>">
<?php if ($isPreview): ?>
  <section class="article-body-band" aria-label="نوار پیش‌نمایش پیش‌نویس">
    <div class="wrap">
      <div class="article-inline-cta">
        <h3>حالت پیش‌نمایش امضاشده (پیش‌نویس مقاله)</h3>
        <p>این صفحه نسخهٔ پیش‌نمایش مقاله در پنل مدیریت است و تا زمان انتشار یکپارچه در سایت عمومی اعمال نمی‌شود.</p>
        <div class="article-inline-cta-actions">
          <a class="btn btn--secondary" href="<?= View::e($editHref) ?>">بازگشت به ویرایش مقاله</a>
        </div>
      </div>
    </div>
  </section>
<?php endif; ?>
  <article aria-labelledby="article-title">
    <header class="article-detail-head">
      <div class="wrap">
        <nav class="breadcrumb" aria-label="مسیر صفحه">
          <a href="../">صفحه اصلی</a>
          <span class="breadcrumb-sep" aria-hidden="true">/</span>
          <a href="../articles">مقالات</a>
          <span class="breadcrumb-sep" aria-hidden="true">/</span>
          <span aria-current="page"><?= View::e($shortTitle) ?></span>
        </nav>

        <div class="article-detail-meta">
<?php if ($catTitle !== ''): ?>
          <span><?= View::e($catTitle) ?></span>
          <span aria-hidden="true">·</span>
<?php endif; ?>
          <time datetime="<?= View::e($pubDate) ?>"><?= View::e($pubJalaliLong) ?></time>
          <span aria-hidden="true">·</span>
          <span><?= View::faNum($readingMinutes) ?> دقیقه مطالعه</span>
          <span aria-hidden="true">·</span>
          <span><?= View::e($authorShort) ?></span>
        </div>

        <h1 id="article-title" class="article-detail-title"><?= ProductStore::formatTitleEm($heroTitleMarked) ?></h1>
<?php if ($leadFa !== ''): ?>
        <p class="article-detail-lead"><?= View::e($leadFa) ?></p>
<?php endif; ?>

        <div class="article-spec-card">
          <h2 class="article-aside-heading">مشخصات راهنما</h2>
          <dl class="article-spec-list">
<?php if ($catTitle !== ''): ?>
            <div class="article-spec-row">
              <dt>دسته‌بندی</dt>
              <dd><?= View::e($catTitle) ?></dd>
            </div>
<?php endif; ?>
<?php if ($relProdKey !== '' && $relProdTitle !== ''): ?>
            <div class="article-spec-row">
              <dt>محصول مرتبط</dt>
              <dd><a href="../products/<?= View::e($relProdKey) ?>"><?= View::e($relProdTitle) ?></a></dd>
            </div>
<?php endif; ?>
            <div class="article-spec-row">
              <dt>کاربری</dt>
              <dd><?= View::e($audienceFa) ?></dd>
            </div>
            <div class="article-spec-row">
              <dt>زمان مطالعه</dt>
              <dd><?= View::faNum($readingMinutes) ?> دقیقه</dd>
            </div>
          </dl>
        </div>

<?php if ($coverSrc !== ''): ?>
        <figure class="article-cover">
          <div class="article-cover-frame">
            <img src="../assets/projects-images/<?= View::e(rawurlencode($coverSrc)) ?>" alt="<?= View::e($coverAlt) ?>" width="<?= (string) $coverW ?>" height="<?= (string) $coverH ?>" sizes="(max-width: 63.99em) 100vw, 1120px" loading="eager" fetchpriority="high" decoding="async">
          </div>
<?php if ($coverCaption !== ''): ?>
          <figcaption class="article-figcaption"><?= View::e($coverCaption) ?></figcaption>
<?php endif; ?>
        </figure>
<?php endif; ?>
      </div>
    </header>

    <section class="article-body-band" aria-label="متن اصلی مقاله">
      <div class="wrap article-layout">
        <aside class="article-aside" aria-label="خلاصه و دسترسی سریع مقاله">
          <div class="article-aside-sticky">
            <div class="article-reader-bar" data-reader-bar>
              <div class="article-reading-head">
                <span class="article-reading-meta">
                  <span>مطالعه</span>
                  <span class="article-reading-pct" data-reading-pct>۰٪</span>
                </span>
                <span data-reading-remaining>حدود <?= View::faNum($readingMinutes) ?> دقیقه باقیمانده</span>
              </div>
              <div class="article-reading-track" aria-hidden="true">
                <span class="article-reading-fill" data-reading-progress-fill></span>
              </div>
              <div class="article-reader-controls">
                <div class="article-size-group" role="group" aria-label="اندازه متن مقاله">
                  <button type="button" class="article-size-btn" data-reader-size="sm" aria-pressed="true" aria-label="اندازه متن کوچک" title="متن کوچک">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9h9M8.5 9v9M15 13h5"/></svg>
                  </button>
                  <button type="button" class="article-size-btn" data-reader-size="md" aria-pressed="false" aria-label="اندازه متن عادی" title="متن عادی">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 6h14M12 6v12M9.5 18h5"/></svg>
                  </button>
                  <button type="button" class="article-size-btn" data-reader-size="lg" aria-pressed="false" aria-label="اندازه متن بزرگ" title="متن بزرگ">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h11M9.5 5v14M16 12h4M18 10v4"/></svg>
                  </button>
                </div>
                <div class="article-tool-actions">
                  <button type="button" class="article-tool-btn article-theme-btn" data-reader-theme aria-pressed="false" aria-label="تغییر به تم مشکی مطالعه" title="تم مشکی / روشن">
                    <svg class="icon-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3a7 7 0 0 0 9.79 9.79z"/></svg>
                    <svg class="icon-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                  </button>
                  <button type="button" class="article-tool-btn" data-print-article aria-label="چاپ یا ذخیره PDF مقاله" title="چاپ / PDF">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V2h12v7M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v8H6z"/></svg>
                  </button>
                </div>
              </div>
            </div>

<?php if ($tocItems !== []): ?>
            <nav class="article-toc" aria-label="فهرست مطالب مقاله">
              <h2 class="article-aside-heading">فهرست مطالب</h2>
              <ol class="article-toc-list">
<?php foreach ($tocItems as $tIdx => $toc): ?>
                <li><a href="#<?= View::e($toc['id']) ?>"<?= $tIdx === 0 ? ' aria-current="true"' : '' ?>><span class="article-toc-num"><?= View::e($toc['num']) ?></span><span><?= View::e($toc['title']) ?></span></a></li>
<?php endforeach; ?>
              </ol>
            </nav>
<?php endif; ?>

<?php if ($asideText !== ''): ?>
            <div class="article-aside-note">
              <h2 class="article-aside-heading"><?= View::e($asideHeading) ?></h2>
              <p><?= View::e($asideText) ?></p>
              <a class="btn btn--secondary" href="<?= View::e($asideBtnHrefInfo['href']) ?>"><?= View::e($asideBtnLabel) ?></a>
            </div>
<?php endif; ?>
          </div>
        </aside>

        <div class="article-prose">
<?= $proseHtml . "\n" ?>

          <footer class="article-end">
            <div class="article-end-author">نگارش و بازبینی: <?= View::e($headAuthor) ?> · <time datetime="<?= View::e($pubDate) ?>"><?= View::e($pubJalaliLong) ?></time></div>
            <div class="article-end-actions">
              <button type="button" class="btn btn--secondary" data-copy-article-link>کپی پیوند مقاله</button>
              <button type="button" class="btn btn--secondary" data-print-article>چاپ / PDF</button>
              <button type="button" class="btn btn--secondary" data-article-top>بازگشت به بالا</button>
              <a class="btn btn--secondary" href="../articles">همه مقالات</a>
              <span class="article-copy-status" role="status" aria-live="polite" data-copy-status></span>
            </div>
          </footer>
        </div>
      </div>
    </section>
  </article>

  <!-- NDT:region:article_related:start -->
<?php if ($relatedArticles !== []): ?>
  <section class="article-related" aria-labelledby="related-articles-title">
    <div class="wrap">
      <div class="article-related-head">
        <h2 id="related-articles-title">مقالات <em>مرتبط</em></h2>
        <a class="btn btn--secondary" href="../articles">مشاهده همه مقالات</a>
      </div>

      <div class="article-grid">
<?php foreach ($relatedArticles as $rel): ?>
<?php
    $rSlug = (string) ($rel['slug'] ?? '');
    $rd = is_array($rel['data'] ?? null) ? $rel['data'] : [];
    $rTitle = trim((string) ($rd['title'] ?? ($rel['title'] ?? $rSlug)));
    $rCatKey = trim((string) ($rd['category'] ?? ($rel['category'] ?? '')));
    $rCatTitle = $rCatKey !== '' ? (string) ($categoryTitles[$rCatKey] ?? '') : '';
    $rPub = trim((string) ($rd['published_at'] ?? ($rel['published_at'] ?? '2026-04-01')));
    $rPubJalali = JalaliDate::formatDate($rPub, 'Asia/Tehran', true);
    $rMin = (int) ($rd['reading_minutes'] ?? 4);
    $rExcerpt = trim((string) ($rd['excerpt'] ?? ($rd['lead'] ?? '')));
    $rAuthor = trim((string) ($rd['author'] ?? ($rel['author'] ?? 'تیم فنی نوین درب')));
    $rImg = basename((string) preg_replace('/[?#].*$/', '', trim((string) ($rd['cover_image'] ?? ''))));
    $rImgAlt = trim((string) ($rd['cover_alt'] ?? $rTitle));
    $rImgW = max(120, (int) ($rd['cover_width'] ?? 1200));
    $rImgH = max(120, (int) ($rd['cover_height'] ?? 896));
?>
        <article class="article-card">
          <a class="article-card-media" href="./<?= View::e($rSlug) ?>">
            <img src="../assets/projects-images/<?= View::e(rawurlencode($rImg)) ?>" alt="<?= View::e($rImgAlt) ?>" width="<?= (string) $rImgW ?>" height="<?= (string) $rImgH ?>" sizes="(max-width: 39.99em) 100vw, (max-width: 63.99em) 50vw, 33vw" loading="lazy" decoding="async">
          </a>
          <div class="article-card-body">
            <div class="article-card-meta">
<?php if ($rCatTitle !== ''): ?>
              <span class="article-card-cat"><?= View::e($rCatTitle) ?></span>
              <span aria-hidden="true">·</span>
<?php endif; ?>
              <time datetime="<?= View::e($rPub) ?>"><?= View::e($rPubJalali) ?></time>
              <span aria-hidden="true">·</span>
              <span><?= View::faNum($rMin) ?> دقیقه</span>
            </div>
            <h3 class="article-card-title"><a href="./<?= View::e($rSlug) ?>"><?= View::e($rTitle) ?></a></h3>
            <p class="article-card-excerpt"><?= View::e($rExcerpt) ?></p>
            <div class="article-card-foot">
              <span><?= View::e($rAuthor) ?></span>
              <a class="article-card-more" href="./<?= View::e($rSlug) ?>">مطالعه مقاله<span class="vh"> درباره <?= View::e($rTitle) ?></span> <svg class="arw" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 19 19 5M5 5h14v14"/></svg></a>
            </div>
          </div>
        </article>
<?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>
  <!-- NDT:region:article_related:end -->
</main>

<noscript>
  <footer>
    <p><?= View::e($noscriptFooter) ?></p>
    <nav aria-label="دسترسی سریع فوتر">
      <a href="../">صفحه اصلی</a> |
      <a href="../products">محصولات و خدمات</a> |
<?php if ($relProdKey !== '' && $relProdTitle !== ''): ?>
      <a href="../products/<?= View::e($relProdKey) ?>"><?= View::e($relProdTitle) ?></a> |
<?php endif; ?>
      <a href="../articles">مقالات</a> |
      <a href="../contact">ارتباط با ما</a>
    </nav>
  </footer>
</noscript>

<script type="module" src="../src/chrome.js"></script>
<script type="module" src="../src/articles.js"></script>
</body>
</html>
