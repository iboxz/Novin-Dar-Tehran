<?php
/**
 * Product Create / Edit View (Phase 2) with tabbed sections, repeatable rows,
 * Media Picker + instant upload modal, live SEO audit, char counters, and autosave.
 * Strict CSP compliance: zero inline styles or scripts.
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
$layoutVariant = (string) ($d['layout_variant'] ?? 'specs');
$selectedCats = is_array($d['catalog_categories'] ?? null) ? $d['catalog_categories'] : ['vehicle'];
$features = is_array($d['catalog_features'] ?? null) ? $d['catalog_features'] : ['', ''];
if ($features === []) {
    $features = [''];
}

$suitableSpaces = is_array($d['suitable_spaces'] ?? null) ? $d['suitable_spaces'] : [];
$proseBlocks = is_array($d['prose_blocks'] ?? null) ? $d['prose_blocks'] : [];
$specs = is_array($d['specs'] ?? null) ? $d['specs'] : [];
$scopeItems = is_array($d['scope_items'] ?? null) ? $d['scope_items'] : [];
$faqs = is_array($d['faqs'] ?? null) ? $d['faqs'] : [];
$imagesFa = is_array($d['images_fa'] ?? null) ? $d['images_fa'] : [];

$enSpecs = is_array($en['specs'] ?? null) ? $en['specs'] : [];
$enDetailSpecs = is_array($en['detail_specs'] ?? null) ? $en['detail_specs'] : [];
$enApps = is_array($en['applications'] ?? null) ? $en['applications'] : [];
$enScope = is_array($en['scope'] ?? null) ? $en['scope'] : [];
$enImages = is_array($en['images'] ?? null) ? $en['images'] : [];

$productsUrl = Router::url($config, 'products');
$previewUrl = $pid > 0 ? Router::url($config, 'products', ['action' => 'preview', 'id' => $pid, 'token' => $previewToken]) : '';
?>

<div class="page-header">
  <div>
    <h1 class="page-title"><?= $isNew ? 'افزودن محصول جدید' : ('ویرایش محصول: ' . View::e((string) (($d['title_fa'] ?? '') !== '' ? $d['title_fa'] : $slug))) ?></h1>
    <div class="editor-badges">
      <?php if ($has3d): ?>
        <span class="badge badge--ok">مدل سه‌بعدی فعال (۳D)</span>
      <?php else: ?>
        <span class="badge badge--info">حالت گالری عکس (بدون مدل ۳D)</span>
      <?php endif; ?>
      <?php if ($slugLocked): ?>
        <span class="badge badge--neutral">اسلاگ قفل‌شده: <span class="mono"><?= View::e($slug) ?></span></span>
      <?php endif; ?>
      <span class="badge badge--neutral" data-autosave-status>ذخیرهٔ خودکار فعال</span>
    </div>
  </div>
  <div class="page-actions">
    <a class="btn btn--secondary" href="<?= View::e($productsUrl) ?>">بازگشت به فهرست</a>
    <?php if ($previewUrl !== ''): ?>
      <a class="btn btn--secondary" href="<?= View::e($previewUrl) ?>" target="_blank" rel="noopener">پیش‌نمایش پیش‌نویس ↗</a>
    <?php endif; ?>
  </div>
</div>

<form
  method="post"
  action="<?= View::e($productsUrl) ?>"
  id="product-editor-form"
  class="editor-form"
  data-product-id="<?= $pid ?>"
  data-autosave-url="<?= View::e($productsUrl) ?>"
  data-csrf="<?= View::e($csrfToken) ?>"
>
  <?= Csrf::field() ?>
  <input type="hidden" name="id" value="<?= $pid ?>">
  <input type="hidden" name="version" value="<?= $version ?>" id="product-version-input">

  <nav class="tabs" role="tablist" aria-label="بخش‌های ویرایشگر محصول" data-editor-tabs>
    <button type="button" class="tab-btn" role="tab" aria-selected="true" aria-controls="panel-content" data-tab-btn="content">محتوا و مشخصات</button>
    <button type="button" class="tab-btn" role="tab" aria-selected="false" aria-controls="panel-gallery" data-tab-btn="gallery">تصاویر و گالری</button>
    <button type="button" class="tab-btn" role="tab" aria-selected="false" aria-controls="panel-faq" data-tab-btn="faq">خدمات و سوالات متداول</button>
    <button type="button" class="tab-btn" role="tab" aria-selected="false" aria-controls="panel-related" data-tab-btn="related">محصولات مرتبط</button>
    <button type="button" class="tab-btn" role="tab" aria-selected="false" aria-controls="panel-seo" data-tab-btn="seo">سئو و اسکیما</button>
    <button type="button" class="tab-btn" role="tab" aria-selected="false" aria-controls="panel-en" data-tab-btn="en">وضعیت و نسخهٔ انگلیسی (/en/)</button>
  </nav>

  <!-- TAB 1: Content & Specs -->
  <section id="panel-content" class="editor-panel stack-md" role="tabpanel" data-tab-panel="content">
    <div class="card">
      <div class="card-head">
        <h2 class="card-title">اطلاعات پایه و بخش هدر صفحهٔ محصول</h2>
      </div>
      <div class="card-body form-grid form-grid--2">
        <div class="field">
          <label for="f-title-fa">عنوان محصول (در منو، کارت و مسیر صفحه) *</label>
          <input class="input" id="f-title-fa" name="data[title_fa]" type="text" required value="<?= View::e((string) ($d['title_fa'] ?? '')) ?>" data-seo-watch="title">
        </div>

        <div class="field">
          <label for="f-slug">نشانی (Slug انگلیسی) *</label>
          <input
            class="input mono"
            id="f-slug"
            name="slug"
            type="text"
            required
            pattern="[a-z][a-z0-9-]{1,40}"
            value="<?= View::e($slug) ?>"
            <?= $slugLocked ? 'readonly' : '' ?>
          >
          <span class="field-hint">
            <?= $slugLocked ? 'پس از اولین انتشار یا برای محصولات ۳D، تغییر اسلاگ برای حفظ سئو مسدود است.' : 'فقط حروف کوچک انگلیسی، عدد و خط تیره (مثال: revolving-door). مسیر نهایی: /products/slug.html' ?>
          </span>
        </div>

        <div class="field">
          <label for="f-hero-title">تیتر H1 صفحهٔ محصول (پشتیبانی از *کلمه* برای هایلایت)</label>
          <input class="input" id="f-hero-title" name="data[hero_title_fa]" type="text" value="<?= View::e((string) ($d['hero_title_fa'] ?? '')) ?>" placeholder="مثال: درب‌های *گردان* اتوماتیک">
          <span class="field-hint">HTML خام مجاز نیست؛ کلمات داخل ستاره (*...*) به صورت خودکار هایلایت (&lt;em&gt;) می‌شوند.</span>
        </div>

        <div class="field">
          <label for="f-kicker">برچسب بالای تیتر (Kicker)</label>
          <input class="input" id="f-kicker" name="data[kicker_fa]" type="text" value="<?= View::e((string) ($d['kicker_fa'] ?? '')) ?>" placeholder="مثال: ورودی ساختمان و فروشگاه">
        </div>

        <div class="field field--full">
          <label for="f-lead">توضیح کوتاه بالای صفحه (Lead) *</label>
          <textarea class="textarea textarea--compact" id="f-lead" name="data[lead_fa]" required><?= View::e((string) ($d['lead_fa'] ?? '')) ?></textarea>
        </div>

        <div class="field">
          <label for="f-variant">قالب چیدمان صفحهٔ جزئیات</label>
          <select class="select" id="f-variant" name="data[layout_variant]" data-variant-select>
            <option value="specs" <?= $layoutVariant === 'specs' ? 'selected' : '' ?>>قالب فنی و مشخصات (شرح کامل + جدول مشخصات پایه)</option>
            <option value="showcase" <?= $layoutVariant === 'showcase' ? 'selected' : '' ?>>قالب ویترینی (مناسب چه فضایی است + CTA پایانی)</option>
          </select>
        </div>

        <div class="field">
          <label for="f-short-intro-title">عنوان کادر معرفی کوتاه (در قالب فنی)</label>
          <input class="input" id="f-short-intro-title" name="data[short_intro_title_fa]" type="text" value="<?= View::e((string) ($d['short_intro_title_fa'] ?? 'معرفی کوتاه محصول')) ?>">
        </div>

        <div class="field field--full">
          <label for="f-short-intro">متن معرفی کوتاه محصول (زیر تیتر صفحه)</label>
          <textarea class="textarea textarea--compact" id="f-short-intro" name="data[short_intro_fa]"><?= View::e((string) ($d['short_intro_fa'] ?? '')) ?></textarea>
        </div>

        <div class="field">
          <label for="f-cta-primary">متن دکمهٔ اصلی</label>
          <input class="input" id="f-cta-primary" name="data[hero_primary_cta_label]" type="text" value="<?= View::e((string) ($d['hero_primary_cta_label'] ?? 'درخواست مشاوره و قیمت')) ?>">
        </div>

        <div class="field">
          <label for="f-cta-sec-label">متن دکمهٔ دوم (بازگشت / راهنما)</label>
          <input class="input" id="f-cta-sec-label" name="data[hero_secondary_cta_label]" type="text" value="<?= View::e((string) ($d['hero_secondary_cta_label'] ?? 'بازگشت به لیست محصولات')) ?>">
          <input type="hidden" name="data[hero_secondary_cta_href]" value="<?= View::e((string) ($d['hero_secondary_cta_href'] ?? '../products.html')) ?>">
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-head">
        <h2 class="card-title">نمایش در کاتالوگ (products.html) و صفحهٔ اصلی</h2>
      </div>
      <div class="card-body form-grid form-grid--2">
        <div class="field field--full">
          <label>دسته‌بندی‌ها در فیلتر کاتالوگ</label>
          <div class="checkbox-group">
            <?php foreach ($categories as $cat): ?>
              <?php $ck = (string) $cat['key']; ?>
              <label class="checkbox-pill">
                <input type="checkbox" name="data[catalog_categories][]" value="<?= View::e($ck) ?>" <?= in_array($ck, $selectedCats, true) ? 'checked' : '' ?>>
                <span><?= View::e((string) $cat['title_fa']) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="field">
          <label for="f-meta-label">برچسب بالای کارت محصول</label>
          <input class="input" id="f-meta-label" name="data[catalog_meta_label_fa]" type="text" value="<?= View::e((string) ($d['catalog_meta_label_fa'] ?? '')) ?>" placeholder="مثال: پارکینگی و خودرو">
        </div>

        <div class="field">
          <label for="f-home-sum">خلاصهٔ صفحهٔ اصلی (بخش محصولات)</label>
          <input class="input" id="f-home-sum" name="data[home_summary_fa]" type="text" value="<?= View::e((string) ($d['home_summary_fa'] ?? '')) ?>">
        </div>

        <div class="field">
          <label for="f-cat-use">توضیح کارت کاتالوگ (products.html)</label>
          <input class="input" id="f-cat-use" name="data[catalog_use_fa]" type="text" value="<?= View::e((string) ($d['catalog_use_fa'] ?? '')) ?>">
        </div>

        <div class="field">
          <label for="f-js-sum">خلاصهٔ پنجرهٔ معرفی سریع (products.js)</label>
          <input class="input" id="f-js-sum" name="data[products_js_summary]" type="text" value="<?= View::e((string) ($d['products_js_summary'] ?? '')) ?>">
        </div>

        <div class="field field--full" data-repeatable="features">
          <div class="repeatable-head">
            <label>نکات کلیدی کارت کاتالوگ (بولت‌ها)</label>
            <button type="button" class="btn btn--sm btn--secondary" data-add-row="features">+ افزودن نکته</button>
          </div>
          <div class="repeatable-list" data-repeatable-list="features">
            <?php foreach ($features as $fIdx => $fVal): ?>
              <div class="repeatable-row" data-repeatable-item>
                <input class="input" type="text" name="data[catalog_features][<?= $fIdx ?>]" value="<?= View::e((string) $fVal) ?>" placeholder="ویژگی کوتاه کارت محصول">
                <button type="button" class="btn btn--sm btn--danger" data-remove-row>حذف</button>
              </div>
            <?php endforeach; ?>
          </div>
          <template data-row-template="features">
            <div class="repeatable-row" data-repeatable-item>
              <input class="input" type="text" data-name-pattern="data[catalog_features][__IDX__]" placeholder="ویژگی کوتاه کارت محصول">
              <button type="button" class="btn btn--sm btn--danger" data-remove-row>حذف</button>
            </div>
          </template>
        </div>
      </div>
    </div>

    <!-- Variant-dependent Sections -->
    <div class="card" data-variant-section="specs" <?= $layoutVariant === 'showcase' ? 'hidden' : '' ?>>
      <div class="card-head">
        <h2 class="card-title">بخش شرح کامل و مشخصات فنی پایه</h2>
      </div>
      <div class="card-body stack-md">
        <div class="form-grid form-grid--2">
          <div class="field">
            <label for="f-prose-kicker">برچسب بالای شرح</label>
            <input class="input" id="f-prose-kicker" name="data[prose_kicker_fa]" type="text" value="<?= View::e((string) ($d['prose_kicker_fa'] ?? 'معرفی و کاربردها')) ?>">
          </div>
          <div class="field">
            <label for="f-prose-head">تیتر بخش شرح (*کلمه*)</label>
            <input class="input" id="f-prose-head" name="data[prose_heading_fa]" type="text" value="<?= View::e((string) ($d['prose_heading_fa'] ?? '')) ?>">
          </div>
        </div>

        <div data-repeatable="prose">
          <div class="repeatable-head">
            <label>کادرهای توضیح کامل (Open Slots)</label>
            <button type="button" class="btn btn--sm btn--secondary" data-add-row="prose">+ افزودن باکس متن</button>
          </div>
          <div class="repeatable-list" data-repeatable-list="prose">
            <?php foreach ($proseBlocks as $idx => $pb): ?>
              <?php if (!is_array($pb)) { continue; } ?>
              <div class="repeatable-card" data-repeatable-item>
                <div class="repeatable-card-bar">
                  <strong>بخش متن</strong>
                  <div class="row-actions">
                    <button type="button" class="btn btn--sm btn--secondary" data-move-row="up">↑</button>
                    <button type="button" class="btn btn--sm btn--secondary" data-move-row="down">↓</button>
                    <button type="button" class="btn btn--sm btn--danger" data-remove-row>حذف</button>
                  </div>
                </div>
                <div class="form-grid">
                  <div class="field">
                    <label>عنوان باکس</label>
                    <input class="input" type="text" name="data[prose_blocks][<?= $idx ?>][title]" value="<?= View::e((string) ($pb['title'] ?? '')) ?>">
                  </div>
                  <div class="field">
                    <label>متن پاراگراف</label>
                    <textarea class="textarea textarea--compact" name="data[prose_blocks][<?= $idx ?>][text]"><?= View::e((string) ($pb['text'] ?? '')) ?></textarea>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <template data-row-template="prose">
            <div class="repeatable-card" data-repeatable-item>
              <div class="repeatable-card-bar">
                <strong>بخش متن جدید</strong>
                <div class="row-actions">
                  <button type="button" class="btn btn--sm btn--secondary" data-move-row="up">↑</button>
                  <button type="button" class="btn btn--sm btn--secondary" data-move-row="down">↓</button>
                  <button type="button" class="btn btn--sm btn--danger" data-remove-row>حذف</button>
                </div>
              </div>
              <div class="form-grid">
                <div class="field">
                  <label>عنوان باکس</label>
                  <input class="input" type="text" data-name-pattern="data[prose_blocks][__IDX__][title]">
                </div>
                <div class="field">
                  <label>متن پاراگراف</label>
                  <textarea class="textarea textarea--compact" data-name-pattern="data[prose_blocks][__IDX__][text]"></textarea>
                </div>
              </div>
            </div>
          </template>
        </div>

        <hr class="sep-line">

        <div class="form-grid form-grid--2">
          <div class="field">
            <label for="f-specs-kicker">برچسب بالای جدول مشخصات</label>
            <input class="input" id="f-specs-kicker" name="data[specs_kicker_fa]" type="text" value="<?= View::e((string) ($d['specs_kicker_fa'] ?? 'مشخصات فنی')) ?>">
          </div>
          <div class="field">
            <label for="f-specs-head">تیتر جدول مشخصات (*کلمه*)</label>
            <input class="input" id="f-specs-head" name="data[specs_heading_fa]" type="text" value="<?= View::e((string) ($d['specs_heading_fa'] ?? 'پارامترها و *مشخصات پایه*')) ?>">
          </div>
        </div>

        <div data-repeatable="specs">
          <div class="repeatable-head">
            <label>ردیف‌های مشخصات فنی (پارامتر / مقدار)</label>
            <button type="button" class="btn btn--sm btn--secondary" data-add-row="specs">+ افزودن ردیف مشخصه</button>
          </div>
          <div class="repeatable-list" data-repeatable-list="specs">
            <?php foreach ($specs as $idx => $sp): ?>
              <?php if (!is_array($sp)) { continue; } ?>
              <div class="repeatable-row repeatable-row--2" data-repeatable-item>
                <input class="input" type="text" name="data[specs][<?= $idx ?>][label]" value="<?= View::e((string) ($sp['label'] ?? '')) ?>" placeholder="عنوان مشخصه">
                <input class="input" type="text" name="data[specs][<?= $idx ?>][value]" value="<?= View::e((string) ($sp['value'] ?? '')) ?>" placeholder="توضیح یا مقدار">
                <div class="row-actions">
                  <button type="button" class="btn btn--sm btn--secondary" data-move-row="up">↑</button>
                  <button type="button" class="btn btn--sm btn--secondary" data-move-row="down">↓</button>
                  <button type="button" class="btn btn--sm btn--danger" data-remove-row>حذف</button>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <template data-row-template="specs">
            <div class="repeatable-row repeatable-row--2" data-repeatable-item>
              <input class="input" type="text" data-name-pattern="data[specs][__IDX__][label]" placeholder="عنوان مشخصه">
              <input class="input" type="text" data-name-pattern="data[specs][__IDX__][value]" placeholder="توضیح یا مقدار">
              <div class="row-actions">
                <button type="button" class="btn btn--sm btn--secondary" data-move-row="up">↑</button>
                <button type="button" class="btn btn--sm btn--secondary" data-move-row="down">↓</button>
                <button type="button" class="btn btn--sm btn--danger" data-remove-row>حذف</button>
              </div>
            </div>
          </template>
        </div>
      </div>
    </div>

    <div class="card" data-variant-section="showcase" <?= $layoutVariant !== 'showcase' ? 'hidden' : '' ?>>
      <div class="card-head">
        <h2 class="card-title">بخش «مناسب چه فضایی است؟» و بنر دعوت پایانی</h2>
      </div>
      <div class="card-body stack-md">
        <div class="form-grid form-grid--2">
          <div class="field">
            <label for="f-aud-kicker">برچسب بالای فضاها</label>
            <input class="input" id="f-aud-kicker" name="data[audience_kicker_fa]" type="text" value="<?= View::e((string) ($d['audience_kicker_fa'] ?? 'کاربری و فضا')) ?>">
          </div>
          <div class="field">
            <label for="f-aud-head">تیتر بخش (*کلمه*)</label>
            <input class="input" id="f-aud-head" name="data[audience_heading_fa]" type="text" value="<?= View::e((string) ($d['audience_heading_fa'] ?? 'مناسب چه *فضایی* است؟')) ?>">
          </div>
        </div>

        <div data-repeatable="spaces">
          <div class="repeatable-head">
            <label>موارد کاربری و فضا</label>
            <button type="button" class="btn btn--sm btn--secondary" data-add-row="spaces">+ افزودن مورد</button>
          </div>
          <div class="repeatable-list" data-repeatable-list="spaces">
            <?php foreach ($suitableSpaces as $idx => $ss): ?>
              <?php if (!is_array($ss)) { continue; } ?>
              <div class="repeatable-card" data-repeatable-item>
                <div class="repeatable-card-bar">
                  <strong>کاربری</strong>
                  <button type="button" class="btn btn--sm btn--danger" data-remove-row>حذف</button>
                </div>
                <div class="form-grid">
                  <div class="field"><label>عنوان</label><input class="input" type="text" name="data[suitable_spaces][<?= $idx ?>][title]" value="<?= View::e((string) ($ss['title'] ?? '')) ?>"></div>
                  <div class="field"><label>شرح کوتاه</label><textarea class="textarea textarea--compact" name="data[suitable_spaces][<?= $idx ?>][text]"><?= View::e((string) ($ss['text'] ?? '')) ?></textarea></div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <template data-row-template="spaces">
            <div class="repeatable-card" data-repeatable-item>
              <div class="repeatable-card-bar">
                <strong>کاربری جدید</strong>
                <button type="button" class="btn btn--sm btn--danger" data-remove-row>حذف</button>
              </div>
              <div class="form-grid">
                <div class="field"><label>عنوان</label><input class="input" type="text" data-name-pattern="data[suitable_spaces][__IDX__][title]"></div>
                <div class="field"><label>شرح کوتاه</label><textarea class="textarea textarea--compact" data-name-pattern="data[suitable_spaces][__IDX__][text]"></textarea></div>
              </div>
            </div>
          </template>
        </div>

        <div class="form-grid form-grid--2">
          <div class="field">
            <label for="f-fcta-title">تیتر باکس مشاورهٔ پایانی</label>
            <input class="input" id="f-fcta-title" name="data[final_cta_title]" type="text" value="<?= View::e((string) ($d['final_cta_title'] ?? '')) ?>">
          </div>
          <div class="field">
            <label for="f-fcta-btn">متن دکمهٔ پایانی</label>
            <input class="input" id="f-fcta-btn" name="data[final_cta_button]" type="text" value="<?= View::e((string) ($d['final_cta_button'] ?? 'درخواست مشاوره')) ?>">
          </div>
          <div class="field field--full">
            <label for="f-fcta-text">متن دعوت به اقدام پایانی</label>
            <input class="input" id="f-fcta-text" name="data[final_cta_text]" type="text" value="<?= View::e((string) ($d['final_cta_text'] ?? '')) ?>">
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- TAB 2: Media & Gallery -->
  <section id="panel-gallery" class="editor-panel stack-md" role="tabpanel" data-tab-panel="gallery" hidden>
    <div class="card">
      <div class="card-head">
        <h2 class="card-title">تصویر شاخص کارت و منوی کشویی</h2>
      </div>
      <div class="card-body form-grid form-grid--2">
        <div class="field">
          <label for="f-cover-image">تصویر شاخص کارت کاتالوگ *</label>
          <div class="media-input-row">
            <input class="input mono" id="f-cover-image" name="data[cover_image]" type="text" value="<?= View::e((string) ($d['cover_image'] ?? '')) ?>" data-media-target="cover" data-seo-watch="cover">
            <button type="button" class="btn btn--secondary" data-open-media-picker="f-cover-image" data-alt-target="f-cover-alt">انتخاب / آپلود</button>
          </div>
        </div>

        <div class="field">
          <label for="f-cover-alt">متن جایگزین (Alt) تصویر شاخص *</label>
          <input class="input" id="f-cover-alt" name="data[cover_alt]" type="text" value="<?= View::e((string) ($d['cover_alt'] ?? '')) ?>" data-seo-watch="alt">
        </div>

        <div class="field">
          <label for="f-chrome-img">تصویر منوی کشویی (پیشنهاد: تصویر شاخص)</label>
          <div class="media-input-row">
            <input class="input mono" id="f-chrome-img" name="data[chrome_nav_img]" type="text" value="<?= View::e((string) ($d['chrome_nav_img'] ?? '')) ?>">
            <button type="button" class="btn btn--secondary" data-open-media-picker="f-chrome-img">انتخاب</button>
          </div>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-head">
        <h2 class="card-title">تصاویر گالری فارسی (اسلایدهای گالری)</h2>
        <button type="button" class="btn btn--sm btn--primary" data-add-row="images_fa">+ افزودن تصویر گالری</button>
      </div>
      <div class="card-body" data-repeatable="images_fa">
        <div class="repeatable-list" data-repeatable-list="images_fa">
          <?php foreach ($imagesFa as $idx => $img): ?>
            <?php if (!is_array($img)) { continue; } ?>
            <?php $src = (string) ($img['src'] ?? ''); ?>
            <div class="repeatable-card" data-repeatable-item>
              <div class="repeatable-card-bar">
                <div class="row-actions">
                  <?php if ($src !== ''): ?>
                    <img class="admin-thumb" src="../assets/projects-images/<?= View::e(basename($src)) ?>" alt="" width="52" height="38" data-thumb-preview>
                  <?php else: ?>
                    <img class="admin-thumb" src="" alt="" width="52" height="38" data-thumb-preview hidden>
                  <?php endif; ?>
                  <strong>اسلاید تصویر</strong>
                </div>
                <div class="row-actions">
                  <button type="button" class="btn btn--sm btn--secondary" data-move-row="up">↑</button>
                  <button type="button" class="btn btn--sm btn--secondary" data-move-row="down">↓</button>
                  <button type="button" class="btn btn--sm btn--danger" data-remove-row>حذف</button>
                </div>
              </div>
              <div class="form-grid form-grid--2">
                <div class="field">
                  <label>نام فایل تصویر</label>
                  <div class="media-input-row">
                    <input class="input mono" type="text" id="img-fa-src-<?= $idx ?>" name="data[images_fa][<?= $idx ?>][src]" value="<?= View::e($src) ?>">
                    <button type="button" class="btn btn--sm btn--secondary" data-open-media-picker="img-fa-src-<?= $idx ?>" data-alt-target="img-fa-alt-<?= $idx ?>">انتخاب</button>
                  </div>
                </div>
                <div class="field">
                  <label>عنوان کوتاه اسلاید</label>
                  <input class="input" type="text" name="data[images_fa][<?= $idx ?>][title]" value="<?= View::e((string) ($img['title'] ?? '')) ?>">
                </div>
                <div class="field field--full">
                  <label>متن Alt اسلاید (الزامی برای سئو)</label>
                  <input class="input" type="text" id="img-fa-alt-<?= $idx ?>" name="data[images_fa][<?= $idx ?>][alt]" value="<?= View::e((string) ($img['alt'] ?? '')) ?>" data-seo-watch="alt">
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <template data-row-template="images_fa">
          <div class="repeatable-card" data-repeatable-item>
            <div class="repeatable-card-bar">
              <div class="row-actions">
                <img class="admin-thumb" src="" alt="" width="52" height="38" data-thumb-preview hidden>
                <strong>اسلاید جدید</strong>
              </div>
              <div class="row-actions">
                <button type="button" class="btn btn--sm btn--secondary" data-move-row="up">↑</button>
                <button type="button" class="btn btn--sm btn--secondary" data-move-row="down">↓</button>
                <button type="button" class="btn btn--sm btn--danger" data-remove-row>حذف</button>
              </div>
            </div>
            <div class="form-grid form-grid--2">
              <div class="field">
                <label>نام فایل تصویر</label>
                <div class="media-input-row">
                  <input class="input mono" type="text" data-id-pattern="img-fa-src-__IDX__" data-name-pattern="data[images_fa][__IDX__][src]">
                  <button type="button" class="btn btn--sm btn--secondary" data-pick-dynamic="img-fa-src-__IDX__|img-fa-alt-__IDX__">انتخاب</button>
                </div>
              </div>
              <div class="field">
                <label>عنوان کوتاه اسلاید</label>
                <input class="input" type="text" data-name-pattern="data[images_fa][__IDX__][title]">
              </div>
              <div class="field field--full">
                <label>متن Alt اسلاید</label>
                <input class="input" type="text" data-id-pattern="img-fa-alt-__IDX__" data-name-pattern="data[images_fa][__IDX__][alt]" data-seo-watch="alt">
              </div>
            </div>
          </div>
        </template>
      </div>
    </div>
  </section>

  <!-- TAB 3: Services Scope & FAQs -->
  <section id="panel-faq" class="editor-panel stack-md" role="tabpanel" data-tab-panel="faq" hidden>
    <div class="card">
      <div class="card-head">
        <h2 class="card-title">دامنهٔ خدمات (نصب، تعمیر، سرویس)</h2>
        <button type="button" class="btn btn--sm btn--secondary" data-add-row="scope">+ افزودن کارت خدمت</button>
      </div>
      <div class="card-body stack-md" data-repeatable="scope">
        <div class="form-grid form-grid--2">
          <div class="field">
            <label for="f-scope-kicker">برچسب بالای خدمات</label>
            <input class="input" id="f-scope-kicker" name="data[scope_kicker_fa]" type="text" value="<?= View::e((string) ($d['scope_kicker_fa'] ?? 'دامنهٔ خدمات')) ?>">
          </div>
          <div class="field">
            <label for="f-scope-head">تیتر بخش خدمات (*کلمه*)</label>
            <input class="input" id="f-scope-head" name="data[scope_heading_fa]" type="text" value="<?= View::e((string) ($d['scope_heading_fa'] ?? 'خدمات ما برای *این محصول*')) ?>">
          </div>
        </div>

        <div class="repeatable-list" data-repeatable-list="scope">
          <?php foreach ($scopeItems as $idx => $sc): ?>
            <?php if (!is_array($sc)) { continue; } ?>
            <div class="repeatable-card" data-repeatable-item>
              <div class="repeatable-card-bar">
                <strong>کارت خدمت</strong>
                <button type="button" class="btn btn--sm btn--danger" data-remove-row>حذف</button>
              </div>
              <div class="form-grid">
                <div class="field"><label>عنوان</label><input class="input" type="text" name="data[scope_items][<?= $idx ?>][title]" value="<?= View::e((string) ($sc['title'] ?? '')) ?>"></div>
                <div class="field"><label>توضیح</label><textarea class="textarea textarea--compact" name="data[scope_items][<?= $idx ?>][text]"><?= View::e((string) ($sc['text'] ?? '')) ?></textarea></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <template data-row-template="scope">
          <div class="repeatable-card" data-repeatable-item>
            <div class="repeatable-card-bar">
              <strong>کارت خدمت جدید</strong>
              <button type="button" class="btn btn--sm btn--danger" data-remove-row>حذف</button>
            </div>
            <div class="form-grid">
              <div class="field"><label>عنوان</label><input class="input" type="text" data-name-pattern="data[scope_items][__IDX__][title]"></div>
              <div class="field"><label>توضیح</label><textarea class="textarea textarea--compact" data-name-pattern="data[scope_items][__IDX__][text]"></textarea></div>
            </div>
          </div>
        </template>
      </div>
    </div>

    <div class="card">
      <div class="card-head">
        <h2 class="card-title">سوالات متداول (خروجی مستقیم در FAQ + اسکیما FAQPage JSON-LD)</h2>
        <button type="button" class="btn btn--sm btn--primary" data-add-row="faqs">+ افزودن سوال جدید</button>
      </div>
      <div class="card-body stack-md" data-repeatable="faqs">
        <div class="form-grid form-grid--2">
          <div class="field">
            <label for="f-faq-kicker">برچسب بالای سوالات</label>
            <input class="input" id="f-faq-kicker" name="data[faq_kicker_fa]" type="text" value="<?= View::e((string) ($d['faq_kicker_fa'] ?? 'پرسش‌های پرتکرار')) ?>">
          </div>
          <div class="field">
            <label for="f-faq-head">تیتر بخش سوالات (*کلمه*)</label>
            <input class="input" id="f-faq-head" name="data[faq_heading_fa]" type="text" value="<?= View::e((string) ($d['faq_heading_fa'] ?? 'سوالات متداول *خریداران*')) ?>">
          </div>
        </div>

        <div class="repeatable-list" data-repeatable-list="faqs">
          <?php foreach ($faqs as $idx => $fq): ?>
            <?php if (!is_array($fq)) { continue; } ?>
            <div class="repeatable-card" data-repeatable-item data-faq-row>
              <div class="repeatable-card-bar">
                <strong>پرسش و پاسخ</strong>
                <div class="row-actions">
                  <button type="button" class="btn btn--sm btn--secondary" data-move-row="up">↑</button>
                  <button type="button" class="btn btn--sm btn--secondary" data-move-row="down">↓</button>
                  <button type="button" class="btn btn--sm btn--danger" data-remove-row>حذف</button>
                </div>
              </div>
              <div class="form-grid">
                <div class="field"><label>پرسش</label><input class="input" type="text" name="data[faqs][<?= $idx ?>][question]" value="<?= View::e((string) ($fq['question'] ?? '')) ?>" data-seo-watch="faq"></div>
                <div class="field"><label>پاسخ</label><textarea class="textarea textarea--compact" name="data[faqs][<?= $idx ?>][answer]"><?= View::e((string) ($fq['answer'] ?? '')) ?></textarea></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <template data-row-template="faqs">
          <div class="repeatable-card" data-repeatable-item data-faq-row>
            <div class="repeatable-card-bar">
              <strong>پرسش جدید</strong>
              <div class="row-actions">
                <button type="button" class="btn btn--sm btn--secondary" data-move-row="up">↑</button>
                <button type="button" class="btn btn--sm btn--secondary" data-move-row="down">↓</button>
                <button type="button" class="btn btn--sm btn--danger" data-remove-row>حذف</button>
              </div>
            </div>
            <div class="form-grid">
              <div class="field"><label>پرسش</label><input class="input" type="text" data-name-pattern="data[faqs][__IDX__][question]" data-seo-watch="faq"></div>
              <div class="field"><label>پاسخ</label><textarea class="textarea textarea--compact" data-name-pattern="data[faqs][__IDX__][answer]"></textarea></div>
            </div>
          </div>
        </template>
      </div>
    </div>
  </section>

  <!-- TAB 4: Related Products -->
  <section id="panel-related" class="editor-panel stack-md" role="tabpanel" data-tab-panel="related" hidden>
    <div class="card">
      <div class="card-head">
        <h2 class="card-title">تنظیمات بخش «محصولات مرتبط»</h2>
      </div>
      <div class="card-body form-grid form-grid--2">
        <div class="field">
          <label for="f-rel-title">عنوان بخش محصولات مرتبط</label>
          <input class="input" id="f-rel-title" name="data[related_title]" type="text" value="<?= View::e((string) ($d['related_title'] ?? 'سایر محصولات نوین درب تهران')) ?>">
        </div>
        <div class="field">
          <label for="f-rel-mode">حالت انتخاب محصولات مرتبط</label>
          <select class="select" id="f-rel-mode" name="data[related_mode]" data-related-mode>
            <option value="all_others" <?= ($d['related_mode'] ?? 'all_others') === 'all_others' ? 'selected' : '' ?>>نمایش خودکار همهٔ سایر محصولات منتشرشده</option>
            <option value="manual" <?= ($d['related_mode'] ?? '') === 'manual' ? 'selected' : '' ?>>انتخاب دستی محصولات مرتبط</option>
          </select>
        </div>

        <div class="field field--full">
          <label>انتخاب و توضیح کارت‌های مرتبط (برای حالت دستی، یا توضیح سفارشی کارت‌ها)</label>
          <div class="stack-sm">
            <?php $manualSlugs = is_array($d['related_slugs'] ?? null) ? $d['related_slugs'] : []; $relNotes = is_array($d['related_notes'] ?? null) ? $d['related_notes'] : []; ?>
            <?php foreach ($allProducts as $other): ?>
              <?php
                $oslug = (string) $other['slug'];
                if ($oslug === $slug) {
                    continue;
                }
                $otitle = (string) ($other['data']['title_fa'] ?? $other['title']);
              ?>
              <div class="repeatable-row repeatable-row--2">
                <label class="checkbox-pill">
                  <input type="checkbox" name="data[related_slugs][]" value="<?= View::e($oslug) ?>" <?= in_array($oslug, $manualSlugs, true) ? 'checked' : '' ?>>
                  <span><?= View::e($otitle) ?> (<span class="mono"><?= View::e($oslug) ?></span>)</span>
                </label>
                <input class="input" type="text" name="data[related_notes][<?= View::e($oslug) ?>]" value="<?= View::e((string) ($relNotes[$oslug] ?? '')) ?>" placeholder="یادداشت کوتاه سفارشی برای کارت مرتبط (اختیاری)">
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- TAB 5: SEO & Schema -->
  <section id="panel-seo" class="editor-panel stack-md" role="tabpanel" data-tab-panel="seo" hidden>
    <div class="card card--tint">
      <div class="card-head">
        <h2 class="card-title">چک‌لیست زندهٔ کیفیت سئو (SEO Checklist)</h2>
      </div>
      <div class="card-body">
        <ul class="seo-checklist" id="seo-live-checklist">
          <li data-seo-item="title">طول عنوان سئو (حداکثر ۶۰ کاراکتر)</li>
          <li data-seo-item="desc">طول توضیحات متا (بین ۱۲۰ تا ۱۶۰ کاراکتر)</li>
          <li data-seo-item="cover">وجود تصویر شاخص و OG</li>
          <li data-seo-item="alt">تکمیل متن Alt تصویر</li>
          <li data-seo-item="faqs">حداقل ۳ سوال متداول برای اسکیما FAQPage</li>
        </ul>
      </div>
    </div>

    <div class="card">
      <div class="card-head">
        <h2 class="card-title">متا تگ‌ها، OpenGraph و داده‌های ساختاری JSON-LD</h2>
      </div>
      <div class="card-body form-grid form-grid--2">
        <div class="field field--full">
          <div class="label-with-counter">
            <label for="f-seo-title">Meta Title (عنوان مرورگر و گوگل)</label>
            <span class="char-counter" data-counter-for="f-seo-title" data-ideal-min="20" data-ideal-max="60"></span>
          </div>
          <input class="input" id="f-seo-title" name="data[seo][meta_title]" type="text" value="<?= View::e((string) ($seo['meta_title'] ?? '')) ?>" data-seo-watch="meta_title">
        </div>

        <div class="field field--full">
          <div class="label-with-counter">
            <label for="f-seo-desc">Meta Description</label>
            <span class="char-counter" data-counter-for="f-seo-desc" data-ideal-min="120" data-ideal-max="160"></span>
          </div>
          <textarea class="textarea textarea--compact" id="f-seo-desc" name="data[seo][meta_description]" data-seo-watch="meta_desc"><?= View::e((string) ($seo['meta_description'] ?? '')) ?></textarea>
        </div>

        <div class="field">
          <label for="f-og-title">OpenGraph Title</label>
          <input class="input" id="f-og-title" name="data[seo][og_title]" type="text" value="<?= View::e((string) ($seo['og_title'] ?? '')) ?>">
        </div>

        <div class="field">
          <label for="f-og-desc">OpenGraph Description</label>
          <input class="input" id="f-og-desc" name="data[seo][og_description]" type="text" value="<?= View::e((string) ($seo['og_description'] ?? '')) ?>">
        </div>

        <div class="field">
          <label for="f-tw-title">Twitter Title</label>
          <input class="input" id="f-tw-title" name="data[seo][twitter_title]" type="text" value="<?= View::e((string) ($seo['twitter_title'] ?? '')) ?>">
        </div>

        <div class="field">
          <label for="f-tw-desc">Twitter Description</label>
          <input class="input" id="f-tw-desc" name="data[seo][twitter_description]" type="text" value="<?= View::e((string) ($seo['twitter_description'] ?? '')) ?>">
        </div>

        <div class="field">
          <label for="f-og-img">تصویر OG / Twitter</label>
          <div class="media-input-row">
            <input class="input mono" id="f-og-img" name="data[seo][og_image]" type="text" value="<?= View::e((string) ($seo['og_image'] ?? '')) ?>">
            <button type="button" class="btn btn--secondary" data-open-media-picker="f-og-img" data-alt-target="f-og-alt">انتخاب</button>
          </div>
        </div>

        <div class="field">
          <label for="f-og-alt">متن Alt تصویر OG</label>
          <input class="input" id="f-og-alt" name="data[seo][og_image_alt]" type="text" value="<?= View::e((string) ($seo['og_image_alt'] ?? '')) ?>">
        </div>

        <div class="field">
          <label for="f-svc-type">Service Type (در JSON-LD)</label>
          <input class="input" id="f-svc-type" name="data[seo][service_type]" type="text" value="<?= View::e((string) ($seo['service_type'] ?? '')) ?>">
        </div>

        <div class="field">
          <label for="f-list-desc">توضیح در ItemList کاتالوگ (products.html)</label>
          <input class="input" id="f-list-desc" name="data[seo][jsonld_list_desc]" type="text" value="<?= View::e((string) ($seo['jsonld_list_desc'] ?? '')) ?>">
        </div>

        <div class="field field--full">
          <label for="f-svc-desc">Service Description (در JSON-LD)</label>
          <textarea class="textarea textarea--compact" id="f-svc-desc" name="data[seo][service_description]"><?= View::e((string) ($seo['service_description'] ?? '')) ?></textarea>
        </div>
      </div>
    </div>
  </section>

  <!-- TAB 6: Status & English Version -->
  <section id="panel-en" class="editor-panel stack-md" role="tabpanel" data-tab-panel="en" hidden>
    <div class="card">
      <div class="card-head">
        <h2 class="card-title">وضعیت انتشار محصول</h2>
      </div>
      <div class="card-body form-grid form-grid--2">
        <div class="field">
          <label for="f-status">وضعیت</label>
          <select class="select" id="f-status" name="status">
            <option value="draft" <?= $status === ProductStore::STATUS_DRAFT ? 'selected' : '' ?>>پیش‌نویس (فقط پیش‌نمایش امضاشده)</option>
            <option value="published" <?= $status === ProductStore::STATUS_PUBLISHED ? 'selected' : '' ?>>منتشرشده (در صف انتشار سایت)</option>
            <option value="archived" <?= $status === ProductStore::STATUS_ARCHIVED ? 'selected' : '' ?>>آرشیو (عدم نمایش در انتشار بعدی)</option>
          </select>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-head">
        <h2 class="card-title">اطلاعات نسخهٔ انگلیسی (/en/index.html)</h2>
        <label class="checkbox-pill">
          <input type="checkbox" name="data[en][enabled]" value="1" <?= !empty($en['enabled']) ? 'checked' : '' ?>>
          <span>نمایش این محصول در صفحهٔ انگلیسی (/en/)</span>
        </label>
      </div>
      <div class="card-body stack-md" dir="ltr">
        <div class="form-grid form-grid--2">
          <div class="field">
            <label for="f-en-title">English Title</label>
            <input class="input" id="f-en-title" name="data[en][title]" type="text" value="<?= View::e((string) ($en['title'] ?? '')) ?>">
          </div>
          <div class="field">
            <label for="f-en-chrome">Navbar / Footer Title</label>
            <input class="input" id="f-en-chrome" name="data[en][chrome_title]" type="text" value="<?= View::e((string) ($en['chrome_title'] ?? '')) ?>">
          </div>
          <div class="field field--full">
            <label for="f-en-sum">Home Section Summary</label>
            <textarea class="textarea textarea--compact" id="f-en-sum" name="data[en][home_summary]"><?= View::e((string) ($en['home_summary'] ?? '')) ?></textarea>
          </div>
          <div class="field field--full">
            <label for="f-en-ov">Product Dossier Overview (EN Modal)</label>
            <textarea class="textarea textarea--compact" id="f-en-ov" name="data[en][overview]"><?= View::e((string) ($en['overview'] ?? '')) ?></textarea>
          </div>
        </div>

        <div data-repeatable="en_specs">
          <div class="repeatable-head">
            <label>Key Home Bullet Specs (EN)</label>
            <button type="button" class="btn btn--sm btn--secondary" data-add-row="en_specs">+ Add Spec</button>
          </div>
          <div class="repeatable-list" data-repeatable-list="en_specs">
            <?php foreach ($enSpecs as $idx => $pair): ?>
              <?php if (!is_array($pair)) { continue; } ?>
              <div class="repeatable-row repeatable-row--2" data-repeatable-item>
                <input class="input" type="text" name="data[en][specs][<?= $idx ?>][label]" value="<?= View::e((string) ($pair[0] ?? ($pair['label'] ?? ''))) ?>" placeholder="Label">
                <input class="input" type="text" name="data[en][specs][<?= $idx ?>][value]" value="<?= View::e((string) ($pair[1] ?? ($pair['value'] ?? ''))) ?>" placeholder="Value">
                <button type="button" class="btn btn--sm btn--danger" data-remove-row>Remove</button>
              </div>
            <?php endforeach; ?>
          </div>
          <template data-row-template="en_specs">
            <div class="repeatable-row repeatable-row--2" data-repeatable-item>
              <input class="input" type="text" data-name-pattern="data[en][specs][__IDX__][label]" placeholder="Label">
              <input class="input" type="text" data-name-pattern="data[en][specs][__IDX__][value]" placeholder="Value">
              <button type="button" class="btn btn--sm btn--danger" data-remove-row>Remove</button>
            </div>
          </template>
        </div>

        <div data-repeatable="en_images">
          <div class="repeatable-head">
            <label>English Gallery Images</label>
            <button type="button" class="btn btn--sm btn--secondary" data-add-row="en_images">+ Add Image</button>
          </div>
          <div class="repeatable-list" data-repeatable-list="en_images">
            <?php foreach ($enImages as $idx => $img): ?>
              <?php if (!is_array($img)) { continue; } ?>
              <div class="repeatable-row repeatable-row--3" data-repeatable-item>
                <input class="input mono" type="text" name="data[en][images][<?= $idx ?>][src]" value="<?= View::e((string) ($img['src'] ?? '')) ?>" placeholder="filename.jpg">
                <input class="input" type="text" name="data[en][images][<?= $idx ?>][title]" value="<?= View::e((string) ($img['title'] ?? '')) ?>" placeholder="EN title">
                <input class="input" type="text" name="data[en][images][<?= $idx ?>][alt]" value="<?= View::e((string) ($img['alt'] ?? '')) ?>" placeholder="EN alt text">
                <button type="button" class="btn btn--sm btn--danger" data-remove-row>Remove</button>
              </div>
            <?php endforeach; ?>
          </div>
          <template data-row-template="en_images">
            <div class="repeatable-row repeatable-row--3" data-repeatable-item>
              <input class="input mono" type="text" data-name-pattern="data[en][images][__IDX__][src]" placeholder="filename.jpg">
              <input class="input" type="text" data-name-pattern="data[en][images][__IDX__][title]" placeholder="EN title">
              <input class="input" type="text" data-name-pattern="data[en][images][__IDX__][alt]" placeholder="EN alt text">
              <button type="button" class="btn btn--sm btn--danger" data-remove-row>Remove</button>
            </div>
          </template>
        </div>
      </div>
    </div>
  </section>

  <!-- Sticky Bottom Action Bar -->
  <div class="sticky-save-bar">
    <div class="sticky-save-info">
      <span data-dirty-indicator>بدون تغییر ذخیره‌نشده</span>
    </div>
    <div class="page-actions">
      <button type="submit" name="action" value="save" class="btn btn--secondary">ذخیرهٔ پیش‌نویس</button>
      <button type="submit" name="action" value="save-and-publish" class="btn btn--primary">ذخیره و انتشار در کل سایت</button>
    </div>
  </div>
</form>

<!-- Media Picker + Inline Upload Dialog -->
<dialog id="media-picker-modal" class="admin-modal admin-modal--wide" aria-labelledby="media-picker-title">
  <div class="modal-inner">
    <div class="card-head">
      <h2 id="media-picker-title" class="card-title">انتخاب تصویر از کتابخانهٔ رسانه</h2>
      <button type="button" class="btn btn--sm btn--secondary" data-close-media-picker>بستن</button>
    </div>

    <div class="media-picker-upload">
      <div class="form-grid form-grid--2">
        <div class="field">
          <label for="quick-upload-file">آپلود سریع تصویر جدید</label>
          <input class="input" id="quick-upload-file" type="file" accept="image/jpeg,image/png,image/webp">
        </div>
        <div class="field">
          <label for="quick-upload-alt">متن Alt تصویر (الزامی)</label>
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
          <img src="../assets/projects-images/<?= View::e($fn) ?>" alt="<?= View::e($alt ?: $fn) ?>" loading="lazy">
          <span class="mono text-sm break-all"><?= View::e($fn) ?></span>
        </button>
      <?php endforeach; ?>
    </div>
  </div>
</dialog>
