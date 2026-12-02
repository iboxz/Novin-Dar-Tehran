<?php
/**
 * Stage P: Live WYSIWYG Inline Product Editor Canvas + 5-Accordion Settings Drawer.
 * Matches live /src/products.css + product-page.template.php structure with zero raw HTML inputs.
 * Strict CSP compliance: zero inline styles, zero inline scripts, zero on*= attributes.
 *
 * @var NdtAdmin\Core\Config $config
 * @var bool $isNew
 * @var array<string, mixed> $product
 * @var array<int, array<string, mixed>> $allProducts
 * @var array<int, array<string, mixed>> $categories
 * @var array<int, array<string, mixed>> $mediaItems
 * @var array<string, bool> $mediaCaps
 * @var string $previewToken
 * @var string $csrfToken
 */

declare(strict_types=1);

use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\ProductStore;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

$pid = (int) ($product['id'] ?? 0);
$slug = (string) ($product['slug'] ?? '');
$status = (string) ($product['status'] ?? ProductStore::STATUS_DRAFT);
$version = (int) ($product['version'] ?? 1);
$has3d = !empty($product['has_3d']);
$slugLocked = !$isNew && (!empty($product['published_at']) || $has3d);

$d = is_array($product['data'] ?? null) ? $product['data'] : [];
$seo = is_array($d['seo'] ?? null) ? $d['seo'] : [];
$en = is_array($d['en'] ?? null) ? $d['en'] : [];
$render = is_array($d['rendering'] ?? null) ? $d['rendering'] : [];

$layoutVariant = (string) ($d['layout_variant'] ?? 'specs');
if (!in_array($layoutVariant, ['specs', 'showcase'], true)) {
    $layoutVariant = 'specs';
}

$titleFa = (string) ($d['title_fa'] ?? '');
$heroTitleMarked = (string) ($d['hero_title_fa'] ?? '') !== '' ? (string) $d['hero_title_fa'] : $titleFa;
$kickerFa = (string) ($d['kicker_fa'] ?? 'محصول تخصصی');
$leadFa = (string) ($d['lead_fa'] ?? '');
$shortIntroTitleFa = (string) ($d['short_intro_title_fa'] ?? 'معرفی کوتاه محصول');
$shortIntroFa = (string) ($d['short_intro_fa'] ?? '');

$ctaPrimaryLabel = (string) ($d['hero_primary_cta_label'] ?? '') !== '' ? (string) $d['hero_primary_cta_label'] : 'درخواست مشاوره و قیمت';
$ctaSecondaryLabel = (string) ($d['hero_secondary_cta_label'] ?? '') !== '' ? (string) $d['hero_secondary_cta_label'] : 'بازگشت به لیست محصولات';
$ctaSecondaryHref = (string) ($d['hero_secondary_cta_href'] ?? '') !== '' ? (string) $d['hero_secondary_cta_href'] : '../products';

$selectedCats = is_array($d['catalog_categories'] ?? null) ? $d['catalog_categories'] : ['vehicle'];
$features = is_array($d['catalog_features'] ?? null) ? $d['catalog_features'] : ['', ''];
if ($features === []) {
    $features = [''];
}

$cardSummaryCustom = array_key_exists('card_summary_custom', $d)
    ? !empty($d['card_summary_custom'])
    : (
        (trim((string) ($d['home_summary_fa'] ?? '')) !== '' && trim((string) ($d['home_summary_fa'] ?? '')) !== trim($leadFa))
        || (trim((string) ($d['catalog_use_fa'] ?? '')) !== '' && trim((string) ($d['catalog_use_fa'] ?? '')) !== trim($leadFa))
    );

$homeSummaryFa = (string) ($d['home_summary_fa'] ?? '');
$catalogUseFa = (string) ($d['catalog_use_fa'] ?? '');
$productsJsSummary = (string) ($d['products_js_summary'] ?? '');

$audienceKickerFa = (string) ($d['audience_kicker_fa'] ?? 'کاربری و فضا');
$audienceHeadingFa = (string) ($d['audience_heading_fa'] ?? 'مناسب چه *فضایی* است؟');
$suitableSpaces = is_array($d['suitable_spaces'] ?? null) ? $d['suitable_spaces'] : [];

$proseKickerFa = (string) ($d['prose_kicker_fa'] ?? 'معرفی و کاربردها');
$proseHeadingFa = (string) ($d['prose_heading_fa'] ?? '') !== ''
    ? (string) $d['prose_heading_fa']
    : ('شرح کامل *' . ($titleFa !== '' ? $titleFa : 'محصول') . '*');
$proseBlocks = is_array($d['prose_blocks'] ?? null) ? $d['prose_blocks'] : [];

$specsKickerFa = (string) ($d['specs_kicker_fa'] ?? 'مشخصات فنی');
$specsHeadingFa = (string) ($d['specs_heading_fa'] ?? 'پارامترها و *مشخصات پایه*');
$specs = is_array($d['specs'] ?? null) ? $d['specs'] : [];

$scopeKickerFa = (string) ($d['scope_kicker_fa'] ?? 'دامنهٔ خدمات');
$scopeHeadingFa = (string) ($d['scope_heading_fa'] ?? 'خدمات ما برای *این محصول*');
$scopeItems = is_array($d['scope_items'] ?? null) ? $d['scope_items'] : [];

$faqHeadingFa = (string) ($d['faq_heading_fa'] ?? '') !== ''
    ? (string) $d['faq_heading_fa']
    : 'سوالات متداول *خریداران*';
$faqs = is_array($d['faqs'] ?? null) ? $d['faqs'] : [];
$customSections = is_array($d['custom_sections'] ?? null) ? array_values(array_filter($d['custom_sections'], static fn ($cs): bool => is_array($cs))) : [];

$finalCtaTitle = (string) ($d['final_cta_title'] ?? '');
$finalCtaText = (string) ($d['final_cta_text'] ?? '');
$finalCtaButton = (string) ($d['final_cta_button'] ?? '') !== '' ? (string) $d['final_cta_button'] : 'درخواست مشاوره';

$relatedTitle = (string) ($d['related_title'] ?? '') !== '' ? (string) $d['related_title'] : 'سایر محصولات نوین درب تهران';
$relatedMode = (string) ($d['related_mode'] ?? 'all_others');
if ($relatedMode === 'auto') {
    $relatedMode = 'all_others';
}
$manualSlugs = is_array($d['related_slugs'] ?? null) ? $d['related_slugs'] : [];
$relNotes = is_array($d['related_notes'] ?? null) ? $d['related_notes'] : [];

$coverImage = basename((string) ($d['cover_image'] ?? ''));
$coverAlt = (string) ($d['cover_alt'] ?? '');
$chromeNavImg = basename((string) ($d['chrome_nav_img'] ?? ''));
$imagesFa = is_array($d['images_fa'] ?? null) ? array_values(array_filter($d['images_fa'], static fn ($im) => is_array($im))) : [];

$svgViewbox = (string) ($render['svg_fallback_viewbox'] ?? '0 0 400 260');
$svgInner = (string) ($render['svg_fallback_inner'] ?? '');

$enSpecs = is_array($en['specs'] ?? null) ? $en['specs'] : [];
$enAppsText = is_array($en['applications'] ?? null)
    ? implode("\n", array_filter(array_map(static fn ($x): string => is_scalar($x) ? (string) $x : '', $en['applications']), static fn (string $v): bool => $v !== ''))
    : '';
$enScopeText = is_array($en['scope'] ?? null)
    ? implode("\n", array_filter(array_map(static fn ($x): string => is_scalar($x) ? (string) $x : '', $en['scope']), static fn (string $v): bool => $v !== ''))
    : '';
$enImages = is_array($en['images'] ?? null) ? $en['images'] : [];

$productsUrl = Router::url($config, 'products');
$publishUrl = Router::url($config, 'publish');
$slugSuggestUrl = Router::url($config, 'products', ['action' => 'slug-suggest']);
$previewUrl = $pid > 0 ? Router::url($config, 'products', ['action' => 'preview', 'id' => $pid, 'token' => $previewToken]) : '';
$imgBase = isset($imgBase) && is_string($imgBase) && $imgBase !== ''
    ? $imgBase
    : (rtrim($config->siteBaseUrlPath, '/') . '/assets/projects-images/');

$statusBadge = match ($status) {
    ProductStore::STATUS_PUBLISHED => ['منتشرشده', 'badge--ok'],
    ProductStore::STATUS_ARCHIVED => ['آرشیو / زباله‌دان', 'badge--warn'],
    default => ['پیش‌نویس', 'badge--neutral'],
};

// Build internal targets for secondary CTA Link Modal
$internalTargets = [
    ['group' => 'صفحات اصلی', 'label' => 'فهرست همهٔ محصولات', 'href' => '../products'],
    ['group' => 'صفحات اصلی', 'label' => 'درخواست مشاوره و تماس', 'href' => $slug !== '' ? ('../contact?service=' . $slug) : '../contact'],
    ['group' => 'صفحات اصلی', 'label' => 'دانشنامه و مقالات فنی', 'href' => '../articles'],
    ['group' => 'صفحات اصلی', 'label' => 'صفحهٔ اصلی سایت', 'href' => '../'],
];
foreach ($allProducts as $pr) {
    $ps = (string) ($pr['slug'] ?? '');
    if ($ps === '' || $ps === $slug) {
        continue;
    }
    $pt = (string) (($pr['data']['title_fa'] ?? '') !== '' ? $pr['data']['title_fa'] : $pr['title']);
    $internalTargets[] = ['group' => 'محصولات', 'label' => $pt, 'href' => './' . $ps];
}

// Related preview cards snapshot
$otherProductsMeta = [];
foreach ($allProducts as $other) {
    $oslug = (string) ($other['slug'] ?? '');
    if ($oslug === '' || $oslug === $slug) {
        continue;
    }
    $odata = is_array($other['data'] ?? null) ? $other['data'] : [];
    $otitle = (string) ($odata['title_fa'] ?? ($other['title'] ?? $oslug));
    $onote = (string) ($relNotes[$oslug] ?? ($odata['products_js_summary'] ?? ($odata['home_summary_fa'] ?? ($odata['catalog_use_fa'] ?? ''))));
    $otherProductsMeta[] = [
        'slug' => $oslug,
        'title' => $otitle,
        'note' => $onote,
        'status' => (string) ($other['status'] ?? ''),
    ];
}
?>

<form
  method="post"
  action="<?= View::e($productsUrl) ?>"
  id="product-canvas-form"
  class="ndt-canvas-shell"
  data-product-id="<?= $pid ?>"
  data-is-new="<?= $isNew ? '1' : '0' ?>"
  data-has-old-post="<?= !empty($hasOldPost) ? '1' : '0' ?>"
  data-has-3d="<?= $has3d ? '1' : '0' ?>"
  data-slug-locked="<?= $slugLocked ? '1' : '0' ?>"
  data-save-confirmed="<?= !empty($saveConfirmed) ? '1' : '0' ?>"
  data-autosave-url="<?= View::e($productsUrl) ?>"
  data-slug-suggest-url="<?= View::e($slugSuggestUrl) ?>"
  data-upload-url="<?= View::e($productsUrl) ?>"
  data-img-base="<?= View::e($imgBase) ?>"
  data-csrf="<?= View::e($csrfToken) ?>"
>
  <?= Csrf::field() ?>
  <input type="hidden" name="id" value="<?= $pid ?>">
  <input type="hidden" name="version" id="product-version-input" value="<?= $version ?>">
  <input type="hidden" id="p-layout-variant" name="data[layout_variant]" value="<?= View::e($layoutVariant) ?>">
  <input type="hidden" name="data[_has_custom_sections]" value="1">

  <!-- Sticky Minimal Top Bar -->
  <header class="editor-top-bar">
    <div class="editor-top-start">
      <a class="btn btn--sm btn--secondary" href="<?= View::e($productsUrl) ?>" title="بازگشت به فهرست محصولات">← محصولات</a>
      <select class="select select--sm" id="p-status" name="status" aria-label="وضعیت نمایش محصول در سایت">
        <option value="published"<?= $status === ProductStore::STATUS_PUBLISHED ? ' selected' : '' ?>>منتشر در سایت</option>
        <option value="draft"<?= $status === ProductStore::STATUS_DRAFT ? ' selected' : '' ?>>پیش‌نویس (مخفی در سایت)</option>
        <option value="archived"<?= $status === ProductStore::STATUS_ARCHIVED ? ' selected' : '' ?>>آرشیو / زباله‌دان</option>
      </select>
      <?php if ($has3d): ?>
        <span class="badge badge--ok">نمای سه‌بعدی (۳D)</span>
      <?php else: ?>
        <span class="badge badge--info">گالری عکس</span>
      <?php endif; ?>
      <span class="badge badge--neutral" data-autosave-status>ذخیرهٔ خودکار آماده</span>
      <span class="text-sm text-muted" data-dirty-indicator>بدون تغییر</span>
    </div>

    <div class="editor-top-end">
      <div class="editor-undo-group" role="group" aria-label="تاریخچهٔ ویرایش">
        <button type="button" class="btn btn--sm btn--secondary" id="prod-undo-btn" title="واگرد (Ctrl+Z)" disabled>↶</button>
        <button type="button" class="btn btn--sm btn--secondary" id="prod-redo-btn" title="بازگشت (Ctrl+Shift+Z)" disabled>↷</button>
      </div>
      <button type="submit" name="action" value="preview-live" formtarget="_blank" formnovalidate data-no-loading class="btn btn--sm btn--secondary" title="پیش‌نمایش زنده با تغییرات فعلی">پیش‌نمایش ↗</button>
      <button type="button" class="btn btn--sm btn--secondary" id="toggle-prod-settings-btn" aria-expanded="false">تنظیمات محصول</button>
      <a class="btn btn--sm btn--secondary" href="<?= View::e($publishUrl) ?>">انتشار روی سایت</a>
      <button type="submit" name="action" value="save" class="btn btn--sm btn--primary" title="ذخیره (Ctrl+S)">ذخیره</button>
    </div>
  </header>

  <div class="ndt-editor-workspace">
    <!-- Central Live WYSIWYG Product Canvas matching /src/products.css -->
    <div class="ndt-canvas-scroller">
      <main id="main" class="ndt-product-canvas ndt-preview-surface" aria-label="بوم ویرایش درجای صفحهٔ محصول">
        <div class="wrap">
          <div class="helper-banner" role="note">
            <span><strong>راهنمای سریع:</strong> روی هر عنوان، متن، ویژگی یا تصویر کلیک کنید و مستقیماً تغییر دهید. پس از کلیک روی <strong>«ذخیره»</strong>، از بخش <strong>«انتشار روی سایت»</strong> تغییرات را هم‌زمان روی کل سایت ثبت کنید.</span>
          </div>
        </div>

        <!-- 1. Hero Band (Exact /products/{slug} Hero Grid) -->
        <section class="product-hero" aria-label="بخش بالایی صفحهٔ محصول">
          <div class="wrap">
            <div class="ndt-product-top-strip">
              <div class="ndt-doc-name-wrap">
                <label class="sr-only" for="p-title-fa">نام کوتاه محصول در منو، کارت و مسیر صفحه</label>
                <input
                  class="ndt-doc-name-input"
                  id="p-title-fa"
                  name="data[title_fa]"
                  type="text"
                  required
                  value="<?= View::e($titleFa) ?>"
                  placeholder="نام محصول در منو و کارت کاتالوگ (مثال: جک پارکینگی)..."
                >
              </div>
            </div>

            <nav class="breadcrumb" aria-label="مسیر صفحه">
              <span>صفحه اصلی</span>
              <span class="breadcrumb-sep" aria-hidden="true">/</span>
              <span>محصولات و خدمات</span>
              <span class="breadcrumb-sep" aria-hidden="true">/</span>
              <span aria-current="page" id="canvas-breadcrumb-title"><?= View::e($titleFa !== '' ? $titleFa : 'محصول جدید') ?></span>
            </nav>

            <div class="product-hero-grid">
              <div class="product-hero-copy">
                <input type="hidden" id="p-hero-title-hidden" name="data[hero_title_fa]" value="<?= View::e($heroTitleMarked) ?>">
                <h1
                  id="canvas-p-hero-h1"
                  class="page-title ndt-inline-editable"
                  contenteditable="true"
                  data-ndt-em-only="1"
                  data-em-target="p-hero-title-hidden"
                  data-placeholder="تیتر بزرگ صفحه (کلمه‌ای را انتخاب کنید و روی I بزنید تا سبز شود)..."
                  aria-label="تیتر اصلی صفحهٔ محصول"
                ><?= ProductStore::formatTitleEm($heroTitleMarked) ?></h1>

                <label class="sr-only" for="p-lead-fa">توضیح کوتاه بالای صفحه</label>
                <textarea
                  class="page-lead ndt-inline-textarea ndt-autosize"
                  id="p-lead-fa"
                  name="data[lead_fa]"
                  rows="2"
                  placeholder="توضیح کوتاه یک تا دو خطی زیر تیتر محصول..."
                ><?= View::e($leadFa) ?></textarea>

                <!-- Short Intro Slot (Shown in specs layout) -->
                <div class="open-slot ndt-inline-slot" data-variant-section="specs"<?= $layoutVariant === 'showcase' ? ' hidden' : '' ?>>
                  <label class="sr-only" for="p-short-intro-title">عنوان کادر معرفی کوتاه</label>
                  <input
                    class="open-slot-title ndt-inline-plain-input"
                    id="p-short-intro-title"
                    name="data[short_intro_title_fa]"
                    type="text"
                    value="<?= View::e($shortIntroTitleFa) ?>"
                    placeholder="معرفی کوتاه محصول"
                  >
                  <label class="sr-only" for="p-short-intro-fa">متن معرفی کوتاه</label>
                  <textarea
                    class="ndt-inline-textarea ndt-autosize"
                    id="p-short-intro-fa"
                    name="data[short_intro_fa]"
                    rows="2"
                    placeholder="توضیح مختصر دربارهٔ عملکرد و مزیت محصول (اختیاری)..."
                  ><?= View::e($shortIntroFa) ?></textarea>
                </div>

                <!-- Hero CTA Preview + Click-to-Edit Popover -->
                <div class="ndt-cta-stage-wrap">
                  <div class="product-hero-actions">
                    <button type="button" class="btn btn--primary" id="canvas-cta-primary-btn" data-toggle-cta-popover title="کلیک برای ویرایش متن دکمه‌ها">
                      <span id="preview-cta-primary-label"><?= View::e($ctaPrimaryLabel) ?></span>
                    </button>
                    <button type="button" class="btn btn--secondary" id="canvas-cta-secondary-btn" data-toggle-cta-popover title="کلیک برای ویرایش متن و مقصد دکمهٔ دوم">
                      <span id="preview-cta-secondary-label"><?= View::e($ctaSecondaryLabel) ?></span>
                    </button>
                    <button type="button" class="btn btn--sm btn--secondary" data-toggle-cta-popover>ویرایش دکمه‌ها</button>
                  </div>

                  <div class="ndt-inline-popover" id="cta-meta-popover" hidden>
                    <div class="form-grid form-grid--2">
                      <div class="field">
                        <label for="p-cta-primary">متن دکمهٔ اصلی (مشاوره)</label>
                        <input class="input" id="p-cta-primary" name="data[hero_primary_cta_label]" type="text" value="<?= View::e($ctaPrimaryLabel) ?>">
                      </div>
                      <div class="field">
                        <label for="p-cta-secondary-label">متن دکمهٔ دوم</label>
                        <input class="input" id="p-cta-secondary-label" name="data[hero_secondary_cta_label]" type="text" value="<?= View::e($ctaSecondaryLabel) ?>">
                      </div>
                      <div class="field field--full">
                        <label for="p-cta-secondary-href">مقصد دکمهٔ دوم</label>
                        <div class="media-input-row">
                          <input class="input mono" id="p-cta-secondary-href" name="data[hero_secondary_cta_href]" type="text" dir="ltr" value="<?= View::e($ctaSecondaryHref) ?>">
                          <button type="button" class="btn btn--sm btn--secondary" id="pick-cta-href-btn">انتخاب صفحه</button>
                        </div>
                      </div>
                    </div>
                    <div class="row-actions">
                      <button type="button" class="btn btn--sm btn--primary" id="close-cta-popover-btn">بستن</button>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Right Stage: Protective 3D Stage OR Live Interactive Photo Gallery -->
              <div class="ndt-stage-column">
                <?php if ($has3d): ?>
                  <div class="product-stage ndt-stage-3d-locked" aria-label="پیش‌نمایش صحنهٔ سه‌بعدی">
                    <div class="render-host">
                      <svg class="model-fallback" viewBox="<?= View::e($svgViewbox) ?>" aria-hidden="true">
                        <?php if ($svgInner !== ''): ?>
                          <?= $svgInner ?>
                        <?php else: ?>
                          <path d="M55 225V55h290v170M75 95h250M75 135h250M35 225h330"/>
                        <?php endif; ?>
                      </svg>
                    </div>
                    <div class="ndt-3d-overlay-card">
                      <strong>مدل سه‌بعدی تعاملی (۳D)</strong>
                      <p class="text-sm text-muted m-0">نمای سه‌بعدی این محصول به‌صورت خودکار توسط موتور گرافیکی سایت نمایش داده می‌شود و نیازی به آپلود عکس اسلایدر ندارد.</p>
                      <div class="ndt-3d-cover-row">
                        <?php if ($coverImage !== ''): ?>
                          <img class="admin-thumb" id="canvas-3d-cover-thumb" src="<?= View::e($imgBase . rawurlencode($coverImage)) ?>" alt="<?= View::e($coverAlt ?: $titleFa) ?>" width="56" height="42">
                        <?php else: ?>
                          <img class="admin-thumb" id="canvas-3d-cover-thumb" src="" alt="" width="56" height="42" hidden>
                        <?php endif; ?>
                        <button type="button" class="btn btn--sm btn--secondary" data-open-media-picker="p-cover-image" data-alt-target="p-cover-alt">تصویر کارت کاتالوگ</button>
                      </div>
                    </div>
                  </div>
                <?php else: ?>
                  <div class="product-stage ndt-stage-gallery-editor" id="canvas-gallery-stage" aria-label="گالری تصاویر محصول">
                    <div class="ndt-gallery-main-preview" id="gallery-drop-target">
                      <?php $firstImg = is_array($imagesFa[0] ?? null) ? basename((string) ($imagesFa[0]['src'] ?? '')) : $coverImage; ?>
                      <?php if ($firstImg === '' && $coverImage !== '') { $firstImg = $coverImage; } ?>
                      <img
                        id="canvas-gallery-active-img"
                        src="<?= $firstImg !== '' ? View::e($imgBase . rawurlencode($firstImg)) : '' ?>"
                        alt="<?= View::e($coverAlt ?: $titleFa) ?>"
                        <?= $firstImg === '' ? 'hidden' : '' ?>
                      >
                      <div class="ndt-cover-empty" id="canvas-gallery-empty"<?= $firstImg !== '' ? ' hidden' : '' ?>>
                        <strong>گالری تصاویر محصول</strong>
                        <span class="text-sm text-muted">عکس را بکشید و اینجا رها کنید یا مستقیماً از دکمهٔ پایین آپلود کنید</span>
                      </div>
                      <div class="ndt-cover-overlay-actions">
                        <label class="btn btn--sm btn--primary" for="gallery-direct-upload-input">
                          آپلود مستقیم عکس
                          <input type="file" id="gallery-direct-upload-input" accept="image/jpeg,image/png,image/webp" multiple hidden>
                        </label>
                        <button type="button" class="btn btn--sm btn--secondary" id="gallery-add-slide-btn">+ انتخاب از رسانه</button>
                      </div>
                    </div>

                    <div class="ndt-gallery-strip" data-p-repeatable="images_fa">
                      <div class="ndt-gallery-thumbs-row" data-p-repeatable-list="images_fa" id="gallery-slides-list">
                        <?php foreach ($imagesFa as $idx => $img): ?>
                          <?php
                            $sSrc = basename((string) ($img['src'] ?? ''));
                            $sTitle = (string) ($img['title'] ?? '');
                            $sAlt = (string) ($img['alt'] ?? '');
                          ?>
                          <div class="ndt-slide-item<?= $idx === 0 ? ' is-selected-slide' : '' ?>" data-p-repeatable-item data-slide-item>
                            <div class="ndt-slide-thumb-box">
                              <img class="ndt-slide-thumb-img" data-thumb-preview src="<?= $sSrc !== '' ? View::e($imgBase . rawurlencode($sSrc)) : '' ?>" alt=""<?= $sSrc === '' ? ' hidden' : '' ?>>
                              <div class="ndt-slide-mini-actions">
                                <button type="button" class="ndt-blk-btn" data-select-slide title="پیش‌نمایش این اسلاید">👁</button>
                                <button type="button" class="ndt-blk-btn" data-p-move-row="up" title="جابه جایی به راست/بالا">→</button>
                                <button type="button" class="ndt-blk-btn" data-p-move-row="down" title="جابه جایی به چپ/پایین">←</button>
                                <button type="button" class="ndt-blk-btn" data-p-remove-row title="حذف اسلاید">×</button>
                              </div>
                            </div>
                            <div class="ndt-slide-fields">
                              <div class="media-input-row">
                                <input class="input input--xs mono" type="text" id="img-fa-src-<?= $idx ?>" name="data[images_fa][<?= $idx ?>][src]" value="<?= View::e($sSrc) ?>" placeholder="filename.jpg">
                                <button type="button" class="btn btn--sm btn--secondary" data-open-media-picker="img-fa-src-<?= $idx ?>" data-alt-target="img-fa-alt-<?= $idx ?>">تغییر</button>
                              </div>
                              <input class="input input--xs" type="text" name="data[images_fa][<?= $idx ?>][title]" value="<?= View::e($sTitle) ?>" placeholder="عنوان کوتاه اسلاید">
                              <input class="input input--xs" type="text" id="img-fa-alt-<?= $idx ?>" name="data[images_fa][<?= $idx ?>][alt]" value="<?= View::e($sAlt) ?>" placeholder="توضیح Alt اسلاید">
                            </div>
                          </div>
                        <?php endforeach; ?>
                      </div>

                      <template data-p-row-template="images_fa">
                        <div class="ndt-slide-item" data-p-repeatable-item data-slide-item>
                          <div class="ndt-slide-thumb-box">
                            <img class="ndt-slide-thumb-img" data-thumb-preview src="" alt="" hidden>
                            <div class="ndt-slide-mini-actions">
                              <button type="button" class="ndt-blk-btn" data-select-slide title="پیش‌نمایش این اسلاید">👁</button>
                              <button type="button" class="ndt-blk-btn" data-p-move-row="up" title="جابه جایی به راست/بالا">→</button>
                              <button type="button" class="ndt-blk-btn" data-p-move-row="down" title="جابه جایی به چپ/پایین">←</button>
                              <button type="button" class="ndt-blk-btn" data-p-remove-row title="حذف اسلاید">×</button>
                            </div>
                          </div>
                          <div class="ndt-slide-fields">
                            <div class="media-input-row">
                              <input class="input input--xs mono" type="text" data-id-pattern="img-fa-src-__IDX__" data-name-pattern="data[images_fa][__IDX__][src]" placeholder="filename.jpg">
                              <button type="button" class="btn btn--sm btn--secondary" data-pick-dynamic="img-fa-src-__IDX__|img-fa-alt-__IDX__">انتخاب</button>
                            </div>
                            <input class="input input--xs" type="text" data-name-pattern="data[images_fa][__IDX__][title]" placeholder="عنوان کوتاه اسلاید">
                            <input class="input input--xs" type="text" data-id-pattern="img-fa-alt-__IDX__" data-name-pattern="data[images_fa][__IDX__][alt]" placeholder="توضیح Alt اسلاید">
                          </div>
                        </div>
                      </template>
                    </div>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </section>

        <!-- 2A. Showcase Variant: Suitable Spaces -->
        <section class="detail-band detail-band--surface" data-variant-section="showcase"<?= $layoutVariant !== 'showcase' ? ' hidden' : '' ?> aria-label="کاربری و فضاهای مناسب">
          <div class="wrap detail-split" data-p-repeatable="spaces">
            <div class="detail-sticky">
              <input type="hidden" id="p-aud-heading-hidden" name="data[audience_heading_fa]" value="<?= View::e($audienceHeadingFa) ?>">
              <h2
                id="canvas-aud-heading"
                class="detail-heading ndt-inline-editable"
                contenteditable="true"
                data-ndt-em-only="1"
                data-em-target="p-aud-heading-hidden"
                data-placeholder="مناسب چه *فضایی* است؟"
              ><?= ProductStore::formatTitleEm($audienceHeadingFa) ?></h2>

              <div class="ndt-band-tools">
                <button type="button" class="btn btn--sm btn--secondary" data-p-add-row="spaces">+ افزودن فضای مناسب</button>
              </div>
            </div>

            <div>
              <div class="audience-grid" data-p-repeatable-list="spaces">
                <?php foreach ($suitableSpaces as $idx => $ss): ?>
                  <?php if (!is_array($ss)) { continue; } ?>
                  <article class="audience-item ndt-canvas-card-item" data-p-repeatable-item>
                    <div class="ndt-item-mini-bar">
                      <button type="button" class="ndt-blk-btn" data-p-move-row="up" title="جابه‌جایی">→</button>
                      <button type="button" class="ndt-blk-btn" data-p-move-row="down" title="جابه‌جایی">←</button>
                      <button type="button" class="ndt-blk-btn" data-p-remove-row title="حذف">×</button>
                    </div>
                    <input class="ndt-inline-card-h3" type="text" name="data[suitable_spaces][<?= $idx ?>][title]" value="<?= View::e((string) ($ss['title'] ?? '')) ?>" placeholder="عنوان فضا (مثلاً: مجتمع‌های مسکونی)">
                    <textarea class="ndt-inline-textarea ndt-autosize" name="data[suitable_spaces][<?= $idx ?>][text]" rows="3" placeholder="توضیح کوتاه کاربری..."><?= View::e((string) ($ss['text'] ?? '')) ?></textarea>
                  </article>
                <?php endforeach; ?>
              </div>

              <template data-p-row-template="spaces">
                <article class="audience-item ndt-canvas-card-item" data-p-repeatable-item>
                  <div class="ndt-item-mini-bar">
                    <button type="button" class="ndt-blk-btn" data-p-move-row="up" title="جابه‌جایی">→</button>
                    <button type="button" class="ndt-blk-btn" data-p-move-row="down" title="جابه‌جایی">←</button>
                    <button type="button" class="ndt-blk-btn" data-p-remove-row title="حذف">×</button>
                  </div>
                  <input class="ndt-inline-card-h3" type="text" data-name-pattern="data[suitable_spaces][__IDX__][title]" placeholder="عنوان فضای جدید">
                  <textarea class="ndt-inline-textarea ndt-autosize" data-name-pattern="data[suitable_spaces][__IDX__][text]" rows="3" placeholder="توضیح کوتاه کاربری..."></textarea>
                </article>
              </template>
            </div>
          </div>
        </section>

        <!-- 2B. Specs Variant: Prose Blocks -->
        <section class="detail-band detail-band--surface" data-variant-section="specs"<?= $layoutVariant === 'showcase' ? ' hidden' : '' ?> aria-label="شرح کامل محصول">
          <div class="wrap detail-split" data-p-repeatable="prose">
            <div class="detail-sticky">
              <input type="hidden" id="p-prose-heading-hidden" name="data[prose_heading_fa]" value="<?= View::e($proseHeadingFa) ?>">
              <h2
                id="canvas-prose-heading"
                class="detail-heading ndt-inline-editable"
                contenteditable="true"
                data-ndt-em-only="1"
                data-em-target="p-prose-heading-hidden"
                data-placeholder="شرح کامل *محصول*"
              ><?= ProductStore::formatTitleEm($proseHeadingFa) ?></h2>

              <div class="ndt-band-tools">
                <button type="button" class="btn btn--sm btn--secondary" data-p-add-row="prose">+ افزودن باکس توضیح</button>
              </div>
            </div>

            <div>
              <div class="prose-slot stack-sm" data-p-repeatable-list="prose">
                <?php foreach ($proseBlocks as $idx => $pb): ?>
                  <?php if (!is_array($pb)) { continue; } ?>
                  <div class="open-slot ndt-canvas-card-item" data-p-repeatable-item>
                    <div class="ndt-item-mini-bar">
                      <button type="button" class="ndt-blk-btn" data-p-move-row="up" title="بالا">↑</button>
                      <button type="button" class="ndt-blk-btn" data-p-move-row="down" title="پایین">↓</button>
                      <button type="button" class="ndt-blk-btn" data-p-remove-row title="حذف">×</button>
                    </div>
                    <input class="open-slot-title ndt-inline-plain-input" type="text" name="data[prose_blocks][<?= $idx ?>][title]" value="<?= View::e((string) ($pb['title'] ?? '')) ?>" placeholder="عنوان باکس توضیح">
                    <textarea class="ndt-inline-textarea ndt-autosize" name="data[prose_blocks][<?= $idx ?>][text]" rows="3" placeholder="متن کامل این بخش..."><?= View::e((string) ($pb['text'] ?? '')) ?></textarea>
                  </div>
                <?php endforeach; ?>
              </div>

              <template data-p-row-template="prose">
                <div class="open-slot ndt-canvas-card-item" data-p-repeatable-item>
                  <div class="ndt-item-mini-bar">
                    <button type="button" class="ndt-blk-btn" data-p-move-row="up" title="بالا">↑</button>
                    <button type="button" class="ndt-blk-btn" data-p-move-row="down" title="پایین">↓</button>
                    <button type="button" class="ndt-blk-btn" data-p-remove-row title="حذف">×</button>
                  </div>
                  <input class="open-slot-title ndt-inline-plain-input" type="text" data-name-pattern="data[prose_blocks][__IDX__][title]" placeholder="عنوان باکس جدید">
                  <textarea class="ndt-inline-textarea ndt-autosize" data-name-pattern="data[prose_blocks][__IDX__][text]" rows="3" placeholder="متن کامل این بخش..."></textarea>
                </div>
              </template>
            </div>
          </div>
        </section>

        <!-- 3B. Specs Variant: Technical Specifications Table -->
        <section class="detail-band" data-variant-section="specs"<?= $layoutVariant === 'showcase' ? ' hidden' : '' ?> aria-label="مشخصات فنی پایه">
          <div class="wrap detail-split" data-p-repeatable="specs">
            <div class="detail-sticky">
              <input type="hidden" id="p-specs-heading-hidden" name="data[specs_heading_fa]" value="<?= View::e($specsHeadingFa) ?>">
              <h2
                id="canvas-specs-heading"
                class="detail-heading ndt-inline-editable"
                contenteditable="true"
                data-ndt-em-only="1"
                data-em-target="p-specs-heading-hidden"
                data-placeholder="پارامترها و *مشخصات پایه*"
              ><?= ProductStore::formatTitleEm($specsHeadingFa) ?></h2>

              <div class="ndt-band-tools">
                <button type="button" class="btn btn--sm btn--secondary" data-p-add-row="specs">+ افزودن مشخصه</button>
              </div>
            </div>

            <div>
              <dl class="specs-list ndt-specs-editable" data-p-repeatable-list="specs">
                <?php foreach ($specs as $idx => $sp): ?>
                  <?php if (!is_array($sp)) { continue; } ?>
                  <div class="specs-row ndt-specs-edit-row" data-p-repeatable-item>
                    <dt><input class="ndt-inline-plain-input" type="text" name="data[specs][<?= $idx ?>][label]" value="<?= View::e((string) ($sp['label'] ?? '')) ?>" placeholder="نام پارامتر"></dt>
                    <dd><input class="ndt-inline-plain-input" type="text" name="data[specs][<?= $idx ?>][value]" value="<?= View::e((string) ($sp['value'] ?? '')) ?>" placeholder="مقدار یا بازه"></dd>
                    <div class="ndt-row-mini-actions">
                      <button type="button" class="ndt-blk-btn" data-p-move-row="up" title="بالا">↑</button>
                      <button type="button" class="ndt-blk-btn" data-p-move-row="down" title="پایین">↓</button>
                      <button type="button" class="ndt-blk-btn" data-p-remove-row title="حذف">×</button>
                    </div>
                  </div>
                <?php endforeach; ?>
              </dl>

              <template data-p-row-template="specs">
                <div class="specs-row ndt-specs-edit-row" data-p-repeatable-item>
                  <dt><input class="ndt-inline-plain-input" type="text" data-name-pattern="data[specs][__IDX__][label]" placeholder="نام پارامتر"></dt>
                  <dd><input class="ndt-inline-plain-input" type="text" data-name-pattern="data[specs][__IDX__][value]" placeholder="مقدار یا بازه"></dd>
                  <div class="ndt-row-mini-actions">
                    <button type="button" class="ndt-blk-btn" data-p-move-row="up" title="بالا">↑</button>
                    <button type="button" class="ndt-blk-btn" data-p-move-row="down" title="پایین">↓</button>
                    <button type="button" class="ndt-blk-btn" data-p-remove-row title="حذف">×</button>
                  </div>
                </div>
              </template>
            </div>
          </div>
        </section>

        <!-- 4. Shared Band: Services Scope -->
        <section id="canvas-scope-band" class="detail-band<?= $layoutVariant === 'specs' ? ' detail-band--surface' : '' ?>" aria-label="دامنهٔ خدمات">
          <div class="wrap detail-split" data-p-repeatable="scope">
            <div class="detail-sticky">
              <input type="hidden" id="p-scope-heading-hidden" name="data[scope_heading_fa]" value="<?= View::e($scopeHeadingFa) ?>">
              <h2
                id="canvas-scope-heading"
                class="detail-heading ndt-inline-editable"
                contenteditable="true"
                data-ndt-em-only="1"
                data-em-target="p-scope-heading-hidden"
                data-placeholder="خدمات ما برای *این محصول*"
              ><?= ProductStore::formatTitleEm($scopeHeadingFa) ?></h2>

              <div class="ndt-band-tools">
                <button type="button" class="btn btn--sm btn--secondary" data-p-add-row="scope">+ افزودن کارت خدمت</button>
              </div>
            </div>

            <div>
              <div class="service-scope-grid" data-p-repeatable-list="scope">
                <?php foreach ($scopeItems as $idx => $sc): ?>
                  <?php if (!is_array($sc)) { continue; } ?>
                  <article class="scope-card ndt-canvas-card-item" data-p-repeatable-item>
                    <div class="ndt-item-mini-bar">
                      <button type="button" class="ndt-blk-btn" data-p-move-row="up" title="جابه‌جایی">→</button>
                      <button type="button" class="ndt-blk-btn" data-p-move-row="down" title="جابه‌جایی">←</button>
                      <button type="button" class="ndt-blk-btn" data-p-remove-row title="حذف">×</button>
                    </div>
                    <input class="ndt-inline-card-h3" type="text" name="data[scope_items][<?= $idx ?>][title]" value="<?= View::e((string) ($sc['title'] ?? '')) ?>" placeholder="عنوان خدمت (مثلاً: نصب و راه‌اندازی)">
                    <textarea class="ndt-inline-textarea ndt-autosize" name="data[scope_items][<?= $idx ?>][text]" rows="3" placeholder="شرح این خدمت..."><?= View::e((string) ($sc['text'] ?? '')) ?></textarea>
                  </article>
                <?php endforeach; ?>
              </div>

              <template data-p-row-template="scope">
                <article class="scope-card ndt-canvas-card-item" data-p-repeatable-item>
                  <div class="ndt-item-mini-bar">
                    <button type="button" class="ndt-blk-btn" data-p-move-row="up" title="جابه‌جایی">→</button>
                    <button type="button" class="ndt-blk-btn" data-p-move-row="down" title="جابه‌جایی">←</button>
                    <button type="button" class="ndt-blk-btn" data-p-remove-row title="حذف">×</button>
                  </div>
                  <input class="ndt-inline-card-h3" type="text" data-name-pattern="data[scope_items][__IDX__][title]" placeholder="عنوان خدمت جدید">
                  <textarea class="ndt-inline-textarea ndt-autosize" data-name-pattern="data[scope_items][__IDX__][text]" rows="3" placeholder="شرح این خدمت..."></textarea>
                </article>
              </template>
            </div>
          </div>
        </section>

        <!-- 5. Shared Band: FAQs (Outputs visible FAQ + FAQPage JSON-LD) -->
        <section id="canvas-faq-band" class="detail-band<?= $layoutVariant === 'showcase' ? ' detail-band--surface' : '' ?>" aria-label="سوالات متداول">
          <div class="wrap detail-split" data-p-repeatable="faqs">
            <div class="detail-sticky">
              <input type="hidden" id="p-faq-heading-hidden" name="data[faq_heading_fa]" value="<?= View::e($faqHeadingFa) ?>">
              <h2
                id="canvas-faq-heading"
                class="detail-heading ndt-inline-editable"
                contenteditable="true"
                data-ndt-em-only="1"
                data-em-target="p-faq-heading-hidden"
                data-placeholder="سوالات متداول *خریداران*"
              ><?= ProductStore::formatTitleEm($faqHeadingFa) ?></h2>

              <p class="text-sm text-muted">پرسش‌ها مستقیماً در اسکیمای FAQPage گوگل نیز ثبت می‌شوند (توصیه: حداقل ۳ سوال).</p>
              <div class="ndt-band-tools">
                <button type="button" class="btn btn--sm btn--primary" data-p-add-row="faqs">+ افزودن پرسش جدید</button>
              </div>
            </div>

            <div>
              <div class="faq-list ndt-faq-edit-list" data-p-repeatable-list="faqs">
                <?php foreach ($faqs as $idx => $fq): ?>
                  <?php if (!is_array($fq)) { continue; } ?>
                  <div class="faq-item ndt-faq-edit-item" data-p-repeatable-item data-faq-row>
                    <div class="ndt-faq-q-row">
                      <input class="ndt-inline-faq-q" type="text" name="data[faqs][<?= $idx ?>][question]" value="<?= View::e((string) ($fq['question'] ?? '')) ?>" placeholder="متن پرسش خریدار...">
                      <div class="ndt-row-mini-actions">
                        <button type="button" class="ndt-blk-btn" data-p-move-row="up" title="بالا">↑</button>
                        <button type="button" class="ndt-blk-btn" data-p-move-row="down" title="پایین">↓</button>
                        <button type="button" class="ndt-blk-btn" data-p-remove-row title="حذف">×</button>
                      </div>
                    </div>
                    <textarea class="faq-body ndt-inline-textarea ndt-autosize" name="data[faqs][<?= $idx ?>][answer]" rows="2" placeholder="پاسخ دقیق و کاربردی..."><?= View::e((string) ($fq['answer'] ?? '')) ?></textarea>
                  </div>
                <?php endforeach; ?>
              </div>

              <template data-p-row-template="faqs">
                <div class="faq-item ndt-faq-edit-item" data-p-repeatable-item data-faq-row>
                  <div class="ndt-faq-q-row">
                    <input class="ndt-inline-faq-q" type="text" data-name-pattern="data[faqs][__IDX__][question]" placeholder="متن پرسش خریدار...">
                    <div class="ndt-row-mini-actions">
                      <button type="button" class="ndt-blk-btn" data-p-move-row="up" title="بالا">↑</button>
                      <button type="button" class="ndt-blk-btn" data-p-move-row="down" title="پایین">↓</button>
                      <button type="button" class="ndt-blk-btn" data-p-remove-row title="حذف">×</button>
                    </div>
                  </div>
                  <textarea class="faq-body ndt-inline-textarea ndt-autosize" data-name-pattern="data[faqs][__IDX__][answer]" rows="2" placeholder="پاسخ دقیق و کاربردی..."></textarea>
                </div>
              </template>
            </div>
          </div>
        </section>

        <!-- 6. Showcase Final CTA Band -->
        <section class="final-cta-band" data-variant-section="showcase"<?= $layoutVariant !== 'showcase' ? ' hidden' : '' ?> aria-label="بنر دعوت پایانی">
          <div class="wrap final-cta-in">
            <div class="final-cta-copy ndt-final-cta-inputs">
              <label class="sr-only" for="p-final-cta-title">تیتر بنر پایانی</label>
              <input class="ndt-inline-ink-h2" id="p-final-cta-title" name="data[final_cta_title]" type="text" value="<?= View::e($finalCtaTitle) ?>" placeholder="تیتر باکس مشاورهٔ پایانی (مثلاً: آمادهٔ بازدید فنی ورودی شما هستیم)">
              <label class="sr-only" for="p-final-cta-text">متن دعوت به اقدام</label>
              <textarea class="ndt-inline-ink-p ndt-autosize" id="p-final-cta-text" name="data[final_cta_text]" rows="2" placeholder="توضیح کوتاه دعوت به اقدام..."><?= View::e($finalCtaText) ?></textarea>
            </div>
            <div class="ndt-final-cta-btn-edit">
              <label class="sr-only" for="p-final-cta-btn">متن دکمهٔ پایانی</label>
              <input class="btn btn--primary ndt-inline-btn-input" id="p-final-cta-btn" name="data[final_cta_button]" type="text" value="<?= View::e($finalCtaButton) ?>">
            </div>
          </div>
        </section>

        <!-- 6B. Unlimited Custom Sections Builder -->
        <div id="canvas-custom-sections-wrap">
          <div id="canvas-custom-sections-list">
            <?php foreach ($customSections as $sIdx => $cSec): ?>
              <?php
                $cKind = in_array((string) ($cSec['kind'] ?? ''), ['specs', 'cards', 'prose'], true) ? (string) $cSec['kind'] : 'specs';
                $cSurface = !empty($cSec['surface']);
                $cHeading = (string) ($cSec['heading'] ?? '');
                $cItems = is_array($cSec['items'] ?? null) ? array_values(array_filter($cSec['items'], static fn ($it): bool => is_array($it))) : [];
                $cKindLabel = match ($cKind) {
                    'cards' => 'کارت‌های ویژگی / فضا',
                    'prose' => 'باکس متن و توضیحات',
                    default => 'جدول مشخصات',
                };
              ?>
              <section class="detail-band<?= $cSurface ? ' detail-band--surface' : '' ?> ndt-custom-sec-band" data-custom-section data-custom-kind="<?= View::e($cKind) ?>" aria-label="سکشن دلخواه">
                <input type="hidden" data-cs-field="kind" name="data[custom_sections][<?= $sIdx ?>][kind]" value="<?= View::e($cKind) ?>">
                <input type="hidden" data-cs-field="surface" name="data[custom_sections][<?= $sIdx ?>][surface]" value="<?= $cSurface ? '1' : '0' ?>">
                <div class="wrap detail-split">
                  <div class="detail-sticky">
                    <div class="ndt-custom-sec-toolbar">
                      <span class="badge badge--info"><?= View::e($cKindLabel) ?></span>
                      <div class="ndt-row-mini-actions">
                        <button type="button" class="btn btn--sm btn--secondary" data-cs-toggle-surface title="تغییر رنگ پس‌زمینه">پس‌زمینه</button>
                        <button type="button" class="ndt-blk-btn" data-cs-move="up" title="انتقال به بالا">↑</button>
                        <button type="button" class="ndt-blk-btn" data-cs-move="down" title="انتقال به پایین">↓</button>
                        <button type="button" class="btn btn--sm btn--danger" data-cs-remove title="حذف کامل سکشن">حذف سکشن</button>
                      </div>
                    </div>

                    <input type="hidden" data-cs-heading-hidden name="data[custom_sections][<?= $sIdx ?>][heading]" value="<?= View::e($cHeading) ?>">
                    <h2
                      class="detail-heading ndt-inline-editable"
                      contenteditable="true"
                      data-ndt-em-only="1"
                      data-placeholder="عنوان سکشن دلخواه (با انتخاب کلمه و I سبز می‌شود)..."
                    ><?= ProductStore::formatTitleEm($cHeading) ?></h2>

                    <div class="ndt-band-tools">
                      <button type="button" class="btn btn--sm btn--secondary" data-cs-add-item>
                        <?= $cKind === 'specs' ? '+ افزودن ردیف مشخصه' : ($cKind === 'cards' ? '+ افزودن کارت' : '+ افزودن باکس متن') ?>
                      </button>
                    </div>
                  </div>

                  <div>
                    <?php if ($cKind === 'specs'): ?>
                      <dl class="specs-list ndt-specs-editable" data-cs-items-list>
                        <?php foreach ($cItems as $iIdx => $it): ?>
                          <div class="specs-row ndt-specs-edit-row" data-cs-item>
                            <dt><input class="ndt-inline-plain-input" type="text" data-cs-item-field="label" name="data[custom_sections][<?= $sIdx ?>][items][<?= $iIdx ?>][label]" value="<?= View::e((string) ($it['label'] ?? '')) ?>" placeholder="عنوان ویژگی یا پارامتر"></dt>
                            <dd><input class="ndt-inline-plain-input" type="text" data-cs-item-field="value" name="data[custom_sections][<?= $sIdx ?>][items][<?= $iIdx ?>][value]" value="<?= View::e((string) ($it['value'] ?? '')) ?>" placeholder="مقدار یا توضیح"></dd>
                            <div class="ndt-row-mini-actions">
                              <button type="button" class="ndt-blk-btn" data-cs-item-move="up" title="بالا">↑</button>
                              <button type="button" class="ndt-blk-btn" data-cs-item-move="down" title="پایین">↓</button>
                              <button type="button" class="ndt-blk-btn" data-cs-item-remove title="حذف">×</button>
                            </div>
                          </div>
                        <?php endforeach; ?>
                      </dl>
                      <template data-cs-item-tpl>
                        <div class="specs-row ndt-specs-edit-row" data-cs-item>
                          <dt><input class="ndt-inline-plain-input" type="text" data-cs-item-field="label" placeholder="عنوان ویژگی یا پارامتر"></dt>
                          <dd><input class="ndt-inline-plain-input" type="text" data-cs-item-field="value" placeholder="مقدار یا توضیح"></dd>
                          <div class="ndt-row-mini-actions">
                            <button type="button" class="ndt-blk-btn" data-cs-item-move="up" title="بالا">↑</button>
                            <button type="button" class="ndt-blk-btn" data-cs-item-move="down" title="پایین">↓</button>
                            <button type="button" class="ndt-blk-btn" data-cs-item-remove title="حذف">×</button>
                          </div>
                        </div>
                      </template>
                    <?php elseif ($cKind === 'cards'): ?>
                      <div class="service-scope-grid" data-cs-items-list>
                        <?php foreach ($cItems as $iIdx => $it): ?>
                          <article class="scope-card ndt-canvas-card-item" data-cs-item>
                            <div class="ndt-item-mini-bar">
                              <button type="button" class="ndt-blk-btn" data-cs-item-move="up" title="جابه‌جایی">→</button>
                              <button type="button" class="ndt-blk-btn" data-cs-item-move="down" title="جابه‌جایی">←</button>
                              <button type="button" class="ndt-blk-btn" data-cs-item-remove title="حذف">×</button>
                            </div>
                            <input class="ndt-inline-card-h3" type="text" data-cs-item-field="title" name="data[custom_sections][<?= $sIdx ?>][items][<?= $iIdx ?>][title]" value="<?= View::e((string) ($it['title'] ?? '')) ?>" placeholder="عنوان کارت">
                            <textarea class="ndt-inline-textarea ndt-autosize" data-cs-item-field="text" name="data[custom_sections][<?= $sIdx ?>][items][<?= $iIdx ?>][text]" rows="3" placeholder="توضیح کارت..."><?= View::e((string) ($it['text'] ?? '')) ?></textarea>
                          </article>
                        <?php endforeach; ?>
                      </div>
                      <template data-cs-item-tpl>
                        <article class="scope-card ndt-canvas-card-item" data-cs-item>
                          <div class="ndt-item-mini-bar">
                            <button type="button" class="ndt-blk-btn" data-cs-item-move="up" title="جابه‌جایی">→</button>
                            <button type="button" class="ndt-blk-btn" data-cs-item-move="down" title="جابه‌جایی">←</button>
                            <button type="button" class="ndt-blk-btn" data-cs-item-remove title="حذف">×</button>
                          </div>
                          <input class="ndt-inline-card-h3" type="text" data-cs-item-field="title" placeholder="عنوان کارت جدید">
                          <textarea class="ndt-inline-textarea ndt-autosize" data-cs-item-field="text" rows="3" placeholder="توضیح کارت..."></textarea>
                        </article>
                      </template>
                    <?php else: ?>
                      <div class="prose-slot stack-sm" data-cs-items-list>
                        <?php foreach ($cItems as $iIdx => $it): ?>
                          <div class="open-slot ndt-canvas-card-item" data-cs-item>
                            <div class="ndt-item-mini-bar">
                              <button type="button" class="ndt-blk-btn" data-cs-item-move="up" title="بالا">↑</button>
                              <button type="button" class="ndt-blk-btn" data-cs-item-move="down" title="پایین">↓</button>
                              <button type="button" class="ndt-blk-btn" data-cs-item-remove title="حذف">×</button>
                            </div>
                            <input class="open-slot-title ndt-inline-plain-input" type="text" data-cs-item-field="title" name="data[custom_sections][<?= $sIdx ?>][items][<?= $iIdx ?>][title]" value="<?= View::e((string) ($it['title'] ?? '')) ?>" placeholder="عنوان باکس">
                            <textarea class="ndt-inline-textarea ndt-autosize" data-cs-item-field="text" name="data[custom_sections][<?= $sIdx ?>][items][<?= $iIdx ?>][text]" rows="3" placeholder="متن توضیح..."><?= View::e((string) ($it['text'] ?? '')) ?></textarea>
                          </div>
                        <?php endforeach; ?>
                      </div>
                      <template data-cs-item-tpl>
                        <div class="open-slot ndt-canvas-card-item" data-cs-item>
                          <div class="ndt-item-mini-bar">
                            <button type="button" class="ndt-blk-btn" data-cs-item-move="up" title="بالا">↑</button>
                            <button type="button" class="ndt-blk-btn" data-cs-item-move="down" title="پایین">↓</button>
                            <button type="button" class="ndt-blk-btn" data-cs-item-remove title="حذف">×</button>
                          </div>
                          <input class="open-slot-title ndt-inline-plain-input" type="text" data-cs-item-field="title" placeholder="عنوان باکس جدید">
                          <textarea class="ndt-inline-textarea ndt-autosize" data-cs-item-field="text" rows="3" placeholder="متن توضیح..."></textarea>
                        </div>
                      </template>
                    <?php endif; ?>
                  </div>
                </div>
              </section>
            <?php endforeach; ?>
          </div>

          <div class="wrap">
            <div class="ndt-add-section-bar" id="canvas-add-custom-section-bar">
              <div>
                <strong>افزودن سکشن دلخواه به صفحهٔ محصول</strong>
                <div class="text-sm text-muted">هر تعداد بخش جدید با عنوان و مشخصات دلخواه می‌توانید به صفحه اضافه کنید.</div>
              </div>
              <div class="row-actions">
                <button type="button" class="btn btn--sm btn--secondary" data-add-custom-section="specs">+ سکشن جدول مشخصات</button>
                <button type="button" class="btn btn--sm btn--secondary" data-add-custom-section="cards">+ سکشن کارت‌های ویژگی / فضا</button>
                <button type="button" class="btn btn--sm btn--secondary" data-add-custom-section="prose">+ سکشن باکس متن و توضیحات</button>
              </div>
            </div>
          </div>

          <!-- Templates for new Custom Sections -->
          <template data-custom-section-template="specs">
            <section class="detail-band detail-band--surface ndt-custom-sec-band" data-custom-section data-custom-kind="specs" aria-label="سکشن دلخواه">
              <input type="hidden" data-cs-field="kind" value="specs">
              <input type="hidden" data-cs-field="surface" value="1">
              <div class="wrap detail-split">
                <div class="detail-sticky">
                  <div class="ndt-custom-sec-toolbar">
                    <span class="badge badge--info">جدول مشخصات</span>
                    <div class="ndt-row-mini-actions">
                      <button type="button" class="btn btn--sm btn--secondary" data-cs-toggle-surface title="تغییر رنگ پس‌زمینه">پس‌زمینه</button>
                      <button type="button" class="ndt-blk-btn" data-cs-move="up" title="انتقال به بالا">↑</button>
                      <button type="button" class="ndt-blk-btn" data-cs-move="down" title="انتقال به پایین">↓</button>
                      <button type="button" class="btn btn--sm btn--danger" data-cs-remove title="حذف کامل سکشن">حذف سکشن</button>
                    </div>
                  </div>
                  <input type="hidden" data-cs-heading-hidden value="">
                  <h2 class="detail-heading ndt-inline-editable" contenteditable="true" data-ndt-em-only="1" data-placeholder="عنوان سکشن دلخواه..."></h2>
                  <div class="ndt-band-tools">
                    <button type="button" class="btn btn--sm btn--secondary" data-cs-add-item>+ افزودن ردیف مشخصه</button>
                  </div>
                </div>
                <div>
                  <dl class="specs-list ndt-specs-editable" data-cs-items-list>
                    <div class="specs-row ndt-specs-edit-row" data-cs-item>
                      <dt><input class="ndt-inline-plain-input" type="text" data-cs-item-field="label" placeholder="عنوان ویژگی یا پارامتر"></dt>
                      <dd><input class="ndt-inline-plain-input" type="text" data-cs-item-field="value" placeholder="مقدار یا توضیح"></dd>
                      <div class="ndt-row-mini-actions">
                        <button type="button" class="ndt-blk-btn" data-cs-item-move="up" title="بالا">↑</button>
                        <button type="button" class="ndt-blk-btn" data-cs-item-move="down" title="پایین">↓</button>
                        <button type="button" class="ndt-blk-btn" data-cs-item-remove title="حذف">×</button>
                      </div>
                    </div>
                  </dl>
                  <template data-cs-item-tpl>
                    <div class="specs-row ndt-specs-edit-row" data-cs-item>
                      <dt><input class="ndt-inline-plain-input" type="text" data-cs-item-field="label" placeholder="عنوان ویژگی یا پارامتر"></dt>
                      <dd><input class="ndt-inline-plain-input" type="text" data-cs-item-field="value" placeholder="مقدار یا توضیح"></dd>
                      <div class="ndt-row-mini-actions">
                        <button type="button" class="ndt-blk-btn" data-cs-item-move="up" title="بالا">↑</button>
                        <button type="button" class="ndt-blk-btn" data-cs-item-move="down" title="پایین">↓</button>
                        <button type="button" class="ndt-blk-btn" data-cs-item-remove title="حذف">×</button>
                      </div>
                    </div>
                  </template>
                </div>
              </div>
            </section>
          </template>

          <template data-custom-section-template="cards">
            <section class="detail-band detail-band--surface ndt-custom-sec-band" data-custom-section data-custom-kind="cards" aria-label="سکشن دلخواه">
              <input type="hidden" data-cs-field="kind" value="cards">
              <input type="hidden" data-cs-field="surface" value="1">
              <div class="wrap detail-split">
                <div class="detail-sticky">
                  <div class="ndt-custom-sec-toolbar">
                    <span class="badge badge--info">کارت‌های ویژگی / فضا</span>
                    <div class="ndt-row-mini-actions">
                      <button type="button" class="btn btn--sm btn--secondary" data-cs-toggle-surface title="تغییر رنگ پس‌زمینه">پس‌زمینه</button>
                      <button type="button" class="ndt-blk-btn" data-cs-move="up" title="انتقال به بالا">↑</button>
                      <button type="button" class="ndt-blk-btn" data-cs-move="down" title="انتقال به پایین">↓</button>
                      <button type="button" class="btn btn--sm btn--danger" data-cs-remove title="حذف کامل سکشن">حذف سکشن</button>
                    </div>
                  </div>
                  <input type="hidden" data-cs-heading-hidden value="">
                  <h2 class="detail-heading ndt-inline-editable" contenteditable="true" data-ndt-em-only="1" data-placeholder="عنوان سکشن دلخواه..."></h2>
                  <div class="ndt-band-tools">
                    <button type="button" class="btn btn--sm btn--secondary" data-cs-add-item>+ افزودن کارت</button>
                  </div>
                </div>
                <div>
                  <div class="service-scope-grid" data-cs-items-list>
                    <article class="scope-card ndt-canvas-card-item" data-cs-item>
                      <div class="ndt-item-mini-bar">
                        <button type="button" class="ndt-blk-btn" data-cs-item-move="up" title="جابه‌جایی">→</button>
                        <button type="button" class="ndt-blk-btn" data-cs-item-move="down" title="جابه‌جایی">←</button>
                        <button type="button" class="ndt-blk-btn" data-cs-item-remove title="حذف">×</button>
                      </div>
                      <input class="ndt-inline-card-h3" type="text" data-cs-item-field="title" placeholder="عنوان کارت جدید">
                      <textarea class="ndt-inline-textarea ndt-autosize" data-cs-item-field="text" rows="3" placeholder="توضیح کارت..."></textarea>
                    </article>
                  </div>
                  <template data-cs-item-tpl>
                    <article class="scope-card ndt-canvas-card-item" data-cs-item>
                      <div class="ndt-item-mini-bar">
                        <button type="button" class="ndt-blk-btn" data-cs-item-move="up" title="جابه‌جایی">→</button>
                        <button type="button" class="ndt-blk-btn" data-cs-item-move="down" title="جابه‌جایی">←</button>
                        <button type="button" class="ndt-blk-btn" data-cs-item-remove title="حذف">×</button>
                      </div>
                      <input class="ndt-inline-card-h3" type="text" data-cs-item-field="title" placeholder="عنوان کارت جدید">
                      <textarea class="ndt-inline-textarea ndt-autosize" data-cs-item-field="text" rows="3" placeholder="توضیح کارت..."></textarea>
                    </article>
                  </template>
                </div>
              </div>
            </section>
          </template>

          <template data-custom-section-template="prose">
            <section class="detail-band detail-band--surface ndt-custom-sec-band" data-custom-section data-custom-kind="prose" aria-label="سکشن دلخواه">
              <input type="hidden" data-cs-field="kind" value="prose">
              <input type="hidden" data-cs-field="surface" value="1">
              <div class="wrap detail-split">
                <div class="detail-sticky">
                  <div class="ndt-custom-sec-toolbar">
                    <span class="badge badge--info">باکس متن و توضیحات</span>
                    <div class="ndt-row-mini-actions">
                      <button type="button" class="btn btn--sm btn--secondary" data-cs-toggle-surface title="تغییر رنگ پس‌زمینه">پس‌زمینه</button>
                      <button type="button" class="ndt-blk-btn" data-cs-move="up" title="انتقال به بالا">↑</button>
                      <button type="button" class="ndt-blk-btn" data-cs-move="down" title="انتقال به پایین">↓</button>
                      <button type="button" class="btn btn--sm btn--danger" data-cs-remove title="حذف کامل سکشن">حذف سکشن</button>
                    </div>
                  </div>
                  <input type="hidden" data-cs-heading-hidden value="">
                  <h2 class="detail-heading ndt-inline-editable" contenteditable="true" data-ndt-em-only="1" data-placeholder="عنوان سکشن دلخواه..."></h2>
                  <div class="ndt-band-tools">
                    <button type="button" class="btn btn--sm btn--secondary" data-cs-add-item>+ افزودن باکس متن</button>
                  </div>
                </div>
                <div>
                  <div class="prose-slot stack-sm" data-cs-items-list>
                    <div class="open-slot ndt-canvas-card-item" data-cs-item>
                      <div class="ndt-item-mini-bar">
                        <button type="button" class="ndt-blk-btn" data-cs-item-move="up" title="بالا">↑</button>
                        <button type="button" class="ndt-blk-btn" data-cs-item-move="down" title="پایین">↓</button>
                        <button type="button" class="ndt-blk-btn" data-cs-item-remove title="حذف">×</button>
                      </div>
                      <input class="open-slot-title ndt-inline-plain-input" type="text" data-cs-item-field="title" placeholder="عنوان باکس جدید">
                      <textarea class="ndt-inline-textarea ndt-autosize" data-cs-item-field="text" rows="3" placeholder="متن توضیح..."></textarea>
                    </div>
                  </div>
                  <template data-cs-item-tpl>
                    <div class="open-slot ndt-canvas-card-item" data-cs-item>
                      <div class="ndt-item-mini-bar">
                        <button type="button" class="ndt-blk-btn" data-cs-item-move="up" title="بالا">↑</button>
                        <button type="button" class="ndt-blk-btn" data-cs-item-move="down" title="پایین">↓</button>
                        <button type="button" class="ndt-blk-btn" data-cs-item-remove title="حذف">×</button>
                      </div>
                      <input class="open-slot-title ndt-inline-plain-input" type="text" data-cs-item-field="title" placeholder="عنوان باکس جدید">
                      <textarea class="ndt-inline-textarea ndt-autosize" data-cs-item-field="text" rows="3" placeholder="متن توضیح..."></textarea>
                    </div>
                  </template>
                </div>
              </div>
            </section>
          </template>
        </div>

        <!-- 7. Related Products Band -->
        <section class="related-band" aria-label="محصولات مرتبط">
          <div class="wrap">
            <div class="related-head">
              <label class="sr-only" for="p-related-title">عنوان بخش محصولات مرتبط</label>
              <input class="ndt-inline-related-h2" id="p-related-title" name="data[related_title]" type="text" value="<?= View::e($relatedTitle) ?>">
              <button type="button" class="btn btn--secondary" data-open-prod-settings="related">تغییر محصولات مرتبط</button>
            </div>

            <div class="related-grid" id="canvas-related-preview">
              <?php
                $shownRel = 0;
                foreach ($otherProductsMeta as $om) {
                    if ($relatedMode === 'manual' && $manualSlugs !== [] && !in_array($om['slug'], $manualSlugs, true)) {
                        continue;
                    }
                    $shownRel++;
                    ?>
                    <div class="related-card" data-rel-preview-slug="<?= View::e($om['slug']) ?>">
                      <span class="related-card-title"><?= View::e($om['title']) ?></span>
                      <span class="related-card-note"><?= View::e($om['note']) ?></span>
                    </div>
                    <?php
                }
                if ($shownRel === 0):
              ?>
                <div class="related-card">
                  <span class="related-card-title">سایر محصولات پس از انتشار در اینجا نمایش داده می‌شوند</span>
                  <span class="related-card-note">برای انتخاب دستی، از دکمهٔ «تغییر محصولات مرتبط» استفاده کنید.</span>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </section>
      </main>
    </div>

    <!-- Slide-Over 5-Accordion Product Settings Drawer (Inside <form>!) -->
    <aside id="product-settings-drawer" class="ndt-settings-drawer" aria-label="تنظیمات محصول" hidden>
      <div class="ndt-drawer-head">
        <strong>تنظیمات محصول</strong>
        <button type="button" class="btn btn--sm btn--secondary" id="close-prod-settings-btn">بستن</button>
      </div>

      <div class="ndt-drawer-body stack-sm">
        <!-- Accordion 1: عمومی و وضعیت -->
        <details class="card accordion-card" open data-prod-sec="general">
          <summary class="card-head accordion-summary">
            <h2 class="card-title">۱. عمومی و وضعیت</h2>
          </summary>
          <div class="card-body stack-sm">
            <div class="field">
              <label>دسته‌بندی‌ها در صفحهٔ کاتالوگ</label>
              <div class="checkbox-group">
                <?php foreach ($categories as $cat): ?>
                  <?php $ck = (string) $cat['key']; ?>
                  <label class="checkbox-pill">
                    <input type="checkbox" name="data[catalog_categories][]" value="<?= View::e($ck) ?>"<?= in_array($ck, $selectedCats, true) ? ' checked' : '' ?>>
                    <span><?= View::e((string) $cat['title_fa']) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </div>

            <div class="field">
              <label for="p-cover-image">تصویر شاخص کارت کاتالوگ</label>
              <div class="media-input-row">
                <input class="input mono" id="p-cover-image" name="data[cover_image]" type="text" dir="ltr" value="<?= View::e($coverImage) ?>" placeholder="jack-cover.jpg">
                <button type="button" class="btn btn--sm btn--secondary" data-open-media-picker="p-cover-image" data-alt-target="p-cover-alt">انتخاب</button>
              </div>
            </div>

            <div class="field">
              <label for="p-cover-alt">متن جایگزین (Alt) تصویر شاخص</label>
              <input class="input" id="p-cover-alt" name="data[cover_alt]" type="text" value="<?= View::e($coverAlt) ?>" placeholder="توضیح دقیق تصویر محصول...">
            </div>

            <div class="field">
              <label for="p-chrome-nav-img">تصویر منوی کشویی بالا (اختیاری)</label>
              <div class="media-input-row">
                <input class="input mono" id="p-chrome-nav-img" name="data[chrome_nav_img]" type="text" dir="ltr" value="<?= View::e($chromeNavImg) ?>" placeholder="خالی = تصویر شاخص">
                <button type="button" class="btn btn--sm btn--secondary" data-open-media-picker="p-chrome-nav-img">انتخاب</button>
              </div>
            </div>
          </div>
        </details>

        <!-- Accordion 2: کارت در فهرست محصولات و صفحهٔ اصلی -->
        <details class="card accordion-card" data-prod-sec="catalog">
          <summary class="card-head accordion-summary">
            <h2 class="card-title">۲. کارت در فهرست محصولات و صفحهٔ اصلی</h2>
          </summary>
          <div class="card-body stack-sm">
            <div class="field">
              <label for="p-meta-label">برچسب بالای کارت محصول</label>
              <input class="input" id="p-meta-label" name="data[catalog_meta_label_fa]" type="text" value="<?= View::e((string) ($d['catalog_meta_label_fa'] ?? '')) ?>" placeholder="مثال: پارکینگی و خودرو">
            </div>

            <div class="field" data-p-repeatable="features">
              <div class="repeatable-head">
                <label>نکات کلیدی کارت کاتالوگ (بولت‌ها)</label>
                <button type="button" class="btn btn--sm btn--secondary" data-p-add-row="features">+ افزودن نکته</button>
              </div>
              <div class="repeatable-list" data-p-repeatable-list="features">
                <?php foreach ($features as $fIdx => $fVal): ?>
                  <div class="repeatable-row" data-p-repeatable-item>
                    <input class="input" type="text" name="data[catalog_features][<?= $fIdx ?>]" value="<?= View::e((string) $fVal) ?>" placeholder="ویژگی کوتاه کارت محصول">
                    <button type="button" class="btn btn--sm btn--danger" data-p-remove-row>حذف</button>
                  </div>
                <?php endforeach; ?>
              </div>
              <template data-p-row-template="features">
                <div class="repeatable-row" data-p-repeatable-item>
                  <input class="input" type="text" data-name-pattern="data[catalog_features][__IDX__]" placeholder="ویژگی کوتاه کارت محصول">
                  <button type="button" class="btn btn--sm btn--danger" data-p-remove-row>حذف</button>
                </div>
              </template>
            </div>

            <label class="checkbox-row">
              <input type="checkbox" id="p-card-summary-custom" name="data[card_summary_custom]" value="1"<?= $cardSummaryCustom ? ' checked' : '' ?>>
              <span>نوشتن خلاصه‌های مجزا برای کارت‌ها (در غیر این صورت خودکار از توضیح بالای صفحه ساخته می‌شوند)</span>
            </label>

            <div id="p-custom-summaries-box" class="stack-sm"<?= !$cardSummaryCustom ? ' hidden' : '' ?>>
              <div class="field">
                <label for="p-home-sum">خلاصهٔ صفحهٔ اصلی (بخش محصولات)</label>
                <textarea class="textarea" id="p-home-sum" name="data[home_summary_fa]" rows="2"><?= View::e($homeSummaryFa) ?></textarea>
              </div>
              <div class="field">
                <label for="p-cat-use">توضیح کارت کاتالوگ (صفحهٔ محصولات)</label>
                <textarea class="textarea" id="p-cat-use" name="data[catalog_use_fa]" rows="2"><?= View::e($catalogUseFa) ?></textarea>
              </div>
              <div class="field">
                <label for="p-js-sum">خلاصهٔ معرفی سریع (فهرست کاتالوگ)</label>
                <textarea class="textarea" id="p-js-sum" name="data[products_js_summary]" rows="2"><?= View::e($productsJsSummary) ?></textarea>
              </div>
            </div>
          </div>
        </details>

        <!-- Accordion 3: سئو و پیش‌نمایش گوگل -->
        <details class="card accordion-card" data-prod-sec="seo">
          <summary class="card-head accordion-summary">
            <h2 class="card-title">۳. سئو و پیش‌نمایش گوگل (SERP)</h2>
          </summary>
          <div class="card-body stack-sm">
            <div class="serp-preview">
              <div class="serp-url" dir="ltr">novindarb.ir/products/<span id="p-serp-slug"><?= View::e($slug ?: 'new-product') ?></span></div>
              <div class="serp-title" id="p-serp-title"><?= View::e((string) ($seo['meta_title'] ?? '') !== '' ? (string) $seo['meta_title'] : (($titleFa ?: 'محصول جدید') . ' | نوین درب تهران')) ?></div>
              <div class="serp-desc" id="p-serp-desc"><?= View::e((string) ($seo['meta_description'] ?? '') !== '' ? (string) $seo['meta_description'] : $leadFa) ?></div>
            </div>

            <button type="button" class="btn btn--sm btn--secondary" id="prod-seo-autofill-btn">تکمیل خودکار سئو از عنوان و توضیح صفحه</button>

            <ul class="seo-checklist" id="p-seo-checklist">
              <li data-p-seo="title">طول عنوان سئو (حداکثر ۶۰ کاراکتر)</li>
              <li data-p-seo="desc">طول توضیحات متا (بین ۱۲۰ تا ۱۶۰ کاراکتر)</li>
              <li data-p-seo="cover">وجود تصویر شاخص / OG</li>
              <li data-p-seo="alt">تکمیل متن جایگزین (Alt) تصویر</li>
              <li data-p-seo="faqs">حداقل ۳ سوال متداول برای اسکیما FAQPage</li>
            </ul>

            <div class="field">
              <div class="field-head-row">
                <label for="p-seo-title">عنوان سئو (Meta Title)</label>
                <span class="char-counter" data-p-counter-for="p-seo-title" data-ideal-min="20" data-ideal-max="60"></span>
              </div>
              <input class="input" id="p-seo-title" name="data[seo][meta_title]" type="text" value="<?= View::e((string) ($seo['meta_title'] ?? '')) ?>" placeholder="خالی = عنوان محصول | نوین درب تهران">
            </div>

            <div class="field">
              <div class="field-head-row">
                <label for="p-seo-desc">توضیحات متا (Meta Description)</label>
                <span class="char-counter" data-p-counter-for="p-seo-desc" data-ideal-min="120" data-ideal-max="160"></span>
              </div>
              <textarea class="textarea" id="p-seo-desc" name="data[seo][meta_description]" rows="3"><?= View::e((string) ($seo['meta_description'] ?? '')) ?></textarea>
            </div>

            <details class="adv-accordion">
              <summary>تنظیمات تکمیلی OpenGraph و Schema (پیشرفته)</summary>
              <div class="adv-accordion-body stack-sm">
                <div class="field">
                  <label for="p-og-img">تصویر اشتراک‌گذاری (OG Image)</label>
                  <div class="media-input-row">
                    <input class="input mono" id="p-og-img" name="data[seo][og_image]" type="text" dir="ltr" value="<?= View::e((string) ($seo['og_image'] ?? '')) ?>" placeholder="خالی = تصویر شاخص">
                    <button type="button" class="btn btn--sm btn--secondary" data-open-media-picker="p-og-img" data-alt-target="p-og-alt">انتخاب</button>
                  </div>
                </div>
                <div class="field">
                  <label for="p-og-alt">متن Alt تصویر OG</label>
                  <input class="input" id="p-og-alt" name="data[seo][og_image_alt]" type="text" value="<?= View::e((string) ($seo['og_image_alt'] ?? '')) ?>">
                </div>
                <div class="field">
                  <label for="p-og-title">OpenGraph Title</label>
                  <input class="input" id="p-og-title" name="data[seo][og_title]" type="text" value="<?= View::e((string) ($seo['og_title'] ?? '')) ?>">
                </div>
                <div class="field">
                  <label for="p-og-desc">OpenGraph Description</label>
                  <textarea class="textarea" id="p-og-desc" name="data[seo][og_description]" rows="2"><?= View::e((string) ($seo['og_description'] ?? '')) ?></textarea>
                </div>
                <div class="field">
                  <label for="p-tw-title">Twitter Title</label>
                  <input class="input" id="p-tw-title" name="data[seo][twitter_title]" type="text" value="<?= View::e((string) ($seo['twitter_title'] ?? '')) ?>">
                </div>
                <div class="field">
                  <label for="p-tw-desc">Twitter Description</label>
                  <textarea class="textarea" id="p-tw-desc" name="data[seo][twitter_description]" rows="2"><?= View::e((string) ($seo['twitter_description'] ?? '')) ?></textarea>
                </div>
                <div class="field">
                  <label for="p-svc-type">Service Type (JSON-LD)</label>
                  <input class="input" id="p-svc-type" name="data[seo][service_type]" type="text" value="<?= View::e((string) ($seo['service_type'] ?? '')) ?>">
                </div>
                <div class="field">
                  <label for="p-list-desc">توضیح در فهرست اسکیما (ItemList)</label>
                  <input class="input" id="p-list-desc" name="data[seo][jsonld_list_desc]" type="text" value="<?= View::e((string) ($seo['jsonld_list_desc'] ?? '')) ?>">
                </div>
                <div class="field">
                  <label for="p-svc-desc">Service Description (JSON-LD)</label>
                  <textarea class="textarea" id="p-svc-desc" name="data[seo][service_description]" rows="2"><?= View::e((string) ($seo['service_description'] ?? '')) ?></textarea>
                </div>
              </div>
            </details>
          </div>
        </details>

        <!-- Accordion 4: نسخهٔ انگلیسی (/en/) -->
        <details class="card accordion-card" data-prod-sec="en">
          <summary class="card-head accordion-summary">
            <h2 class="card-title">۴. نسخهٔ انگلیسی (/en/)</h2>
          </summary>
          <div class="card-body stack-sm">
            <label class="checkbox-row">
              <input type="checkbox" name="data[en][enabled]" value="1"<?= !empty($en['enabled']) ? ' checked' : '' ?>>
              <span>نمایش این محصول در صفحهٔ انگلیسی (<span class="mono">/en/</span>)</span>
            </label>

            <div class="stack-sm" dir="ltr">
              <div class="field">
                <label for="p-en-title">English Title</label>
                <input class="input" id="p-en-title" name="data[en][title]" type="text" value="<?= View::e((string) ($en['title'] ?? '')) ?>">
              </div>
              <div class="field">
                <label for="p-en-chrome">Navbar / Footer Title</label>
                <input class="input" id="p-en-chrome" name="data[en][chrome_title]" type="text" value="<?= View::e((string) ($en['chrome_title'] ?? '')) ?>">
              </div>
              <div class="field">
                <label for="p-en-sum">Home Summary</label>
                <textarea class="textarea" id="p-en-sum" name="data[en][home_summary]" rows="2"><?= View::e((string) ($en['home_summary'] ?? '')) ?></textarea>
              </div>
              <div class="field">
                <label for="p-en-ov">Product Dossier Overview</label>
                <textarea class="textarea" id="p-en-ov" name="data[en][overview]" rows="2"><?= View::e((string) ($en['overview'] ?? '')) ?></textarea>
              </div>
              <div class="field">
                <label for="p-en-apps">Applications (one per line)</label>
                <textarea class="textarea" id="p-en-apps" name="data[en][applications_text]" rows="2"><?= View::e($enAppsText) ?></textarea>
              </div>
              <div class="field">
                <label for="p-en-scope">Scope Items (one per line)</label>
                <textarea class="textarea" id="p-en-scope" name="data[en][scope_text]" rows="2"><?= View::e($enScopeText) ?></textarea>
              </div>

              <div data-p-repeatable="en_specs">
                <div class="repeatable-head">
                  <label>Key Specs (EN)</label>
                  <button type="button" class="btn btn--sm btn--secondary" data-p-add-row="en_specs">+ Add</button>
                </div>
                <div class="repeatable-list" data-p-repeatable-list="en_specs">
                  <?php foreach ($enSpecs as $idx => $pair): ?>
                    <?php if (!is_array($pair)) { continue; } ?>
                    <div class="repeatable-row repeatable-row--2" data-p-repeatable-item>
                      <input class="input" type="text" name="data[en][specs][<?= $idx ?>][label]" value="<?= View::e((string) ($pair[0] ?? ($pair['label'] ?? ''))) ?>" placeholder="Label">
                      <input class="input" type="text" name="data[en][specs][<?= $idx ?>][value]" value="<?= View::e((string) ($pair[1] ?? ($pair['value'] ?? ''))) ?>" placeholder="Value">
                      <button type="button" class="btn btn--sm btn--danger" data-p-remove-row>×</button>
                    </div>
                  <?php endforeach; ?>
                </div>
                <template data-p-row-template="en_specs">
                  <div class="repeatable-row repeatable-row--2" data-p-repeatable-item>
                    <input class="input" type="text" data-name-pattern="data[en][specs][__IDX__][label]" placeholder="Label">
                    <input class="input" type="text" data-name-pattern="data[en][specs][__IDX__][value]" placeholder="Value">
                    <button type="button" class="btn btn--sm btn--danger" data-p-remove-row>×</button>
                  </div>
                </template>
              </div>

              <div data-p-repeatable="en_images">
                <div class="repeatable-head">
                  <label>English Gallery Images</label>
                  <button type="button" class="btn btn--sm btn--secondary" data-p-add-row="en_images">+ Add Image</button>
                </div>
                <div class="repeatable-list" data-p-repeatable-list="en_images">
                  <?php foreach ($enImages as $idx => $img): ?>
                    <?php if (!is_array($img)) { continue; } ?>
                    <div class="repeatable-row repeatable-row--3" data-p-repeatable-item>
                      <input class="input mono" type="text" name="data[en][images][<?= $idx ?>][src]" value="<?= View::e((string) ($img['src'] ?? '')) ?>" placeholder="filename.jpg">
                      <input class="input" type="text" name="data[en][images][<?= $idx ?>][title]" value="<?= View::e((string) ($img['title'] ?? '')) ?>" placeholder="Title">
                      <input class="input" type="text" name="data[en][images][<?= $idx ?>][alt]" value="<?= View::e((string) ($img['alt'] ?? '')) ?>" placeholder="Alt text">
                      <button type="button" class="btn btn--sm btn--danger" data-p-remove-row>×</button>
                    </div>
                  <?php endforeach; ?>
                </div>
                <template data-p-row-template="en_images">
                  <div class="repeatable-row repeatable-row--3" data-p-repeatable-item>
                    <input class="input mono" type="text" data-name-pattern="data[en][images][__IDX__][src]" placeholder="filename.jpg">
                    <input class="input" type="text" data-name-pattern="data[en][images][__IDX__][title]" placeholder="Title">
                    <input class="input" type="text" data-name-pattern="data[en][images][__IDX__][alt]" placeholder="Alt text">
                    <button type="button" class="btn btn--sm btn--danger" data-p-remove-row>×</button>
                  </div>
                </template>
              </div>
            </div>
          </div>
        </details>

        <!-- Accordion 5: پیشرفته: نامک و محصولات مرتبط -->
        <details class="card accordion-card" data-prod-sec="related">
          <summary class="card-head accordion-summary">
            <h2 class="card-title">۵. پیشرفته: نشانی (اسلاگ) و محصولات مرتبط</h2>
          </summary>
          <div class="card-body stack-sm">
            <div class="field">
              <label for="p-slug">نشانی انگلیسی صفحه (Slug)</label>
              <div class="media-input-row">
                <input
                  class="input mono"
                  id="p-slug"
                  name="slug"
                  type="text"
                  dir="ltr"
                  pattern="[a-z][a-z0-9-]{1,40}"
                  value="<?= View::e($slug) ?>"
                  placeholder="خالی = ساخت خودکار از نام محصول"
                  <?= $slugLocked ? 'readonly' : '' ?>
                >
                <?php if (!$slugLocked): ?>
                  <button type="button" class="btn btn--sm btn--secondary" id="prod-suggest-slug-btn">پیشنهاد خودکار</button>
                <?php endif; ?>
              </div>
              <span class="field-hint">
                <?= $slugLocked
                    ? 'برای حفظ سئو و مدل سه‌بعدی، تغییر اسلاگ پس از انتشار یا برای محصولات ۳D قفل است.'
                    : 'حروف کوچک انگلیسی، عدد و خط تیره. مسیر نهایی: /products/slug' ?>
              </span>
            </div>

            <div class="field">
              <label for="p-rel-mode">حالت انتخاب محصولات مرتبط پایین صفحه</label>
              <select class="select" id="p-rel-mode" name="data[related_mode]">
                <option value="all_others"<?= $relatedMode !== 'manual' ? ' selected' : '' ?>>نمایش خودکار همهٔ سایر محصولات منتشرشده</option>
                <option value="manual"<?= $relatedMode === 'manual' ? ' selected' : '' ?>>انتخاب دستی محصولات مرتبط</option>
              </select>
            </div>

            <div class="stack-xs" id="p-related-list-box">
              <div class="text-sm text-muted">تیک انتخاب در حالت «دستی» کاربرد دارد؛ یادداشت اختیاری در هر دو حالت روی کارت نمایش داده می‌شود:</div>
              <?php foreach ($otherProductsMeta as $om): ?>
                <div class="ndt-rel-edit-row">
                  <label class="checkbox-row">
                    <input
                      type="checkbox"
                      name="data[related_slugs][]"
                      value="<?= View::e($om['slug']) ?>"
                      data-rel-check="<?= View::e($om['slug']) ?>"
                      <?= in_array($om['slug'], $manualSlugs, true) ? ' checked' : '' ?>
                    >
                    <span><?= View::e($om['title']) ?></span>
                  </label>
                  <input
                    class="input input--xs"
                    type="text"
                    name="data[related_notes][<?= View::e($om['slug']) ?>]"
                    value="<?= View::e((string) ($relNotes[$om['slug']] ?? '')) ?>"
                    data-rel-note="<?= View::e($om['slug']) ?>"
                    placeholder="یادداشت سفارشی کارت مرتبط (اختیاری)"
                  >
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </details>
      </div>
    </aside>
  </div>
</form>

<!-- Floating Emphasis Toolbar ([data-ndt-em-only="1"] restricts to *word* highlight + Clear) -->
<div id="ndt-floating-toolbar" class="ndt-floating-toolbar" role="toolbar" aria-label="تاکید رنگی تیتر" hidden>
  <button type="button" class="ndt-tb-btn" data-fmt="bold" title="پررنگ"><strong>B</strong></button>
  <button type="button" class="ndt-tb-btn" data-fmt="em" title="هایلایت رنگی تیتر (*کلمه*)"><em>I</em></button>
  <button type="button" class="ndt-tb-btn" data-fmt="u" title="زیرخط"><u>U</u></button>
  <button type="button" class="ndt-tb-btn" data-fmt="s" title="خط‌خورده"><s>S</s></button>
  <button type="button" class="ndt-tb-btn" data-fmt="mark" title="هایلایت">هایلایت</button>
  <span class="ndt-tb-inks" data-ink-menu>
    <button type="button" class="ndt-ink-dot ndt-ink-dot--default" data-ink-pick="" title="رنگ عادی"></button>
    <button type="button" class="ndt-ink-dot ndt-ink-dot--accent" data-ink-pick="accent" title="سبز برند"></button>
    <button type="button" class="ndt-ink-dot ndt-ink-dot--ok" data-ink-pick="ok" title="تأیید"></button>
    <button type="button" class="ndt-ink-dot ndt-ink-dot--warn" data-ink-pick="warn" title="هشدار"></button>
    <button type="button" class="ndt-ink-dot ndt-ink-dot--err" data-ink-pick="err" title="اخطار"></button>
  </span>
  <button type="button" class="ndt-tb-btn mono" data-fmt="code" title="کد">&lt;/&gt;</button>
  <button type="button" class="ndt-tb-btn" data-fmt="sup" title="توان">x²</button>
  <button type="button" class="ndt-tb-btn" data-fmt="sub" title="زیرنویس">x₂</button>
  <button type="button" class="ndt-tb-btn mono" data-fmt="ltr" title="چپ‌به‌راست">LTR</button>
  <button type="button" class="ndt-tb-btn" data-fmt="link" title="پیوند">لینک</button>
  <button type="button" class="ndt-tb-btn" data-fmt="clear" title="حذف تاکید">پاک</button>
</div>

<!-- Link Picker Modal (For Secondary CTA Href) -->
<dialog id="ndt-link-modal" class="admin-modal admin-modal--wide" aria-labelledby="ndt-link-modal-title">
  <div class="modal-inner stack-sm">
    <div class="card-head">
      <h2 id="ndt-link-modal-title" class="card-title">انتخاب مقصد پیوند</h2>
      <button type="button" class="btn btn--sm btn--secondary" data-close-ndt-link>بستن</button>
    </div>

    <div class="field">
      <label for="ndt-link-label">متن دکمه / پیوند</label>
      <input class="input" id="ndt-link-label" type="text" placeholder="مثلاً: بازگشت به لیست محصولات">
    </div>

    <div class="ndt-link-tabs" role="tablist">
      <button type="button" role="tab" class="status-pill is-active" data-link-tab="internal">صفحات سایت</button>
      <button type="button" role="tab" class="status-pill" data-link-tab="external">لینک بیرونی</button>
      <button type="button" role="tab" class="status-pill" data-link-tab="phone">تلفن و واتساپ</button>
    </div>

    <div data-link-panel="internal" class="stack-sm">
      <input type="search" class="input" id="ndt-link-internal-search" placeholder="جستجو در صفحات و محصولات...">
      <div class="internal-link-list" id="ndt-link-internal-list">
        <?php foreach ($internalTargets as $it): ?>
          <button
            type="button"
            class="internal-link-opt"
            data-pick-href="<?= View::e((string) $it['href']) ?>"
            data-pick-label="<?= View::e((string) $it['label']) ?>"
          >
            <span class="badge badge--neutral"><?= View::e((string) $it['group']) ?></span>
            <strong><?= View::e((string) $it['label']) ?></strong>
            <span class="mono text-sm text-muted"><?= View::e((string) $it['href']) ?></span>
          </button>
        <?php endforeach; ?>
      </div>
    </div>

    <div data-link-panel="external" class="stack-sm" hidden>
      <div class="field">
        <label for="ndt-link-ext-url">نشانی کامل وب‌سایت (https://...)</label>
        <input class="input mono" id="ndt-link-ext-url" type="url" dir="ltr" placeholder="https://example.com">
      </div>
      <label class="checkbox-row">
        <input type="checkbox" id="ndt-link-ext-blank" checked>
        <span>باز شدن در تب جدید</span>
      </label>
      <label class="checkbox-row">
        <input type="checkbox" id="ndt-link-ext-nofollow" checked>
        <span>افزودن <span class="mono">rel="nofollow"</span></span>
      </label>
    </div>

    <div data-link-panel="phone" class="stack-sm" hidden>
      <div class="form-grid form-grid--2">
        <div class="field">
          <label for="ndt-link-phone-mode">نوع ارتباط</label>
          <select class="select" id="ndt-link-phone-mode">
            <option value="tel">تماس تلفنی مستقیم (tel:)</option>
            <option value="wa">ارسال پیام واتساپ (wa.me)</option>
          </select>
        </div>
        <div class="field">
          <label for="ndt-link-phone-number">شماره تماس یا موبایل</label>
          <input class="input mono" id="ndt-link-phone-number" type="text" dir="ltr" placeholder="02144000000 یا 09120000000">
        </div>
      </div>
    </div>

    <div id="ndt-link-err" class="text-sm text-err" hidden></div>

    <div class="modal-actions">
      <button type="button" class="btn btn--danger" id="ndt-link-remove-btn" hidden>حذف پیوند</button>
      <button type="button" class="btn btn--primary" id="ndt-link-apply-btn">اعمال پیوند</button>
    </div>
  </div>
</dialog>

<!-- Custom Media Picker + Instant Upload Modal -->
<dialog id="media-picker-modal" class="admin-modal admin-modal--wide" data-custom-media-picker="1" aria-labelledby="media-picker-title">
  <div class="modal-inner stack-sm">
    <div class="card-head">
      <h2 id="media-picker-title" class="card-title">انتخاب یا آپلود تصویر</h2>
      <button type="button" class="btn btn--sm btn--secondary" data-close-media-picker>بستن</button>
    </div>

    <div class="media-picker-upload">
      <div class="form-grid form-grid--2">
        <div class="field">
          <label for="quick-upload-file">آپلود سریع تصویر جدید</label>
          <input class="input" id="quick-upload-file" type="file" accept="image/jpeg,image/png,image/webp">
        </div>
        <div class="field">
          <label for="quick-upload-alt">متن Alt تصویر (اختیاری — از نام محصول پر می‌شود)</label>
          <div class="media-input-row">
            <input class="input" id="quick-upload-alt" type="text" placeholder="توضیح تصویر">
            <button type="button" class="btn btn--primary" id="quick-upload-btn" data-upload-url="<?= View::e($productsUrl) ?>" data-csrf="<?= View::e($csrfToken) ?>">آپلود</button>
          </div>
        </div>
      </div>
      <div class="text-sm text-err" id="quick-upload-err" hidden></div>
    </div>

    <input type="search" class="input" id="media-picker-search" placeholder="جستجوی نام فایل یا توضیح...">

    <div class="media-picker-grid" id="media-picker-grid">
      <?php foreach ($mediaItems as $m): ?>
        <?php $fn = (string) $m['filename']; $alt = (string) ($m['default_alt'] ?? ''); ?>
        <button
          type="button"
          class="media-pick-item"
          data-pick-filename="<?= View::e($fn) ?>"
          data-pick-alt="<?= View::e($alt) ?>"
        >
          <img src="<?= View::e($imgBase . rawurlencode($fn)) ?>" alt="<?= View::e($alt ?: $fn) ?>" loading="lazy">
          <span class="mono text-sm break-all"><?= View::e($fn) ?></span>
        </button>
      <?php endforeach; ?>
    </div>
  </div>
</dialog>
