<?php
declare(strict_types=1);

use NdtAdmin\Core\ArticleStore;
use NdtAdmin\Core\BlockRegistry;
use NdtAdmin\Core\Config;
use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\ProductStore;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

/** @var Config $config */
/** @var bool $isNew */
/** @var array<string, mixed> $article */
/** @var array<int, array<string, mixed>> $revisions */
/** @var array<int, array<string, mixed>> $categories */
/** @var array<int, array<string, mixed>> $allProducts */
/** @var array<int, array<string, mixed>> $allArticles */
/** @var array<int, array<string, mixed>> $mediaItems */
/** @var array{gd: bool, webp: bool} $mediaCaps */
/** @var array<int, array<string, mixed>> $blockSchemas */
/** @var string $previewToken */
/** @var string $timezone */

$id = (int) ($article['id'] ?? 0);
$slug = (string) ($article['slug'] ?? '');
$status = (string) ($article['status'] ?? ArticleStore::STATUS_DRAFT);
$version = (int) ($article['version'] ?? 1);
$d = is_array($article['draft_data'] ?? null) && $article['draft_data'] !== []
    ? $article['draft_data']
    : (is_array($article['data'] ?? null) ? $article['data'] : []);
$seo = is_array($d['seo'] ?? null) ? $d['seo'] : [];
$blocks = is_array($d['blocks'] ?? null) ? $d['blocks'] : [];
$relatedSlugs = is_array($d['related_slugs'] ?? null) ? $d['related_slugs'] : [];

$articlesUrl = Router::url($config, 'articles');
$publishUrl = Router::url($config, 'publish');
$previewUrl = $id > 0 ? Router::url($config, 'articles', ['action' => 'preview', 'id' => $id, 'token' => $previewToken]) : '';
$slugSuggestUrl = Router::url($config, 'articles', ['action' => 'slug-suggest']);
$revDiffUrl = Router::url($config, 'articles', ['action' => 'revision-diff']);

$titleVal = (string) ($d['title'] ?? '');
$heroTitleVal = (string) ($d['hero_title_fa'] ?? ($d['hero_title'] ?? $titleVal));
$shortTitleVal = (string) ($d['short_title'] ?? '');
$leadVal = (string) ($d['lead'] ?? '');
$summaryCustom = !empty($d['summary_custom']);
$excerptVal = (string) ($d['excerpt'] ?? '');
$catKey = (string) ($d['category'] ?? '');
$relProdKey = (string) ($d['related_product_key'] ?? '');
$audienceVal = (string) ($d['audience_fa'] ?? ($d['audience'] ?? 'مسکونی و اداری'));
$authorVal = (string) ($d['author'] ?? 'تحریریه فنی نوین درب تهران');
$headAuthorVal = (string) ($d['head_author'] ?? 'تیم فنی نوین درب تهران');
$autoNumH2 = array_key_exists('auto_number_h2', $d)
    ? !empty($d['auto_number_h2'])
    : (!array_key_exists('auto_number_sections', $d) || !empty($d['auto_number_sections']));

$coverImg = basename((string) ($d['cover_image'] ?? ''));
$coverAlt = (string) ($d['cover_alt'] ?? '');
$coverCap = (string) ($d['cover_caption'] ?? '');

$asideHeading = (string) ($d['aside_note_heading'] ?? ($d['aside_cta_title'] ?? 'بررسی ورودی ساختمان'));
$asideText = (string) ($d['aside_note_text'] ?? ($d['aside_cta_text'] ?? ''));
$asideBtnLabel = (string) ($d['aside_note_cta_label'] ?? ($d['aside_cta_button'] ?? 'ثبت درخواست مشاوره'));
$asideBtnHref = (string) ($d['aside_note_cta_href'] ?? ($d['aside_cta_href'] ?? '/contact'));

$seoMetaTitle = (string) ($seo['meta_title'] ?? ($seo['title'] ?? ''));
$seoMetaDesc = (string) ($seo['meta_description'] ?? ($seo['description'] ?? ''));
$seoOgImg = (string) ($seo['og_image'] ?? '');
$seoOgAlt = (string) ($seo['og_image_alt'] ?? '');

$pubGreg = (string) ($d['published_at'] ?? ($article['published_at'] ?? gmdate('Y-m-d')));
$pubJalali = $pubGreg !== '' ? JalaliDate::formatDate($pubGreg, $timezone) : JalaliDate::formatDate(time(), $timezone);
$pubJalaliLong = $pubGreg !== '' ? JalaliDate::formatDate($pubGreg, $timezone, true) : JalaliDate::formatDate(time(), $timezone, true);
$metrics = ArticleStore::computeMetrics($d);

$catMap = [];
foreach ($categories as $c) {
    $catMap[(string) $c['key']] = (string) ($c['title_fa'] ?? $c['key']);
}
$catLabel = $catKey !== '' ? (string) ($catMap[$catKey] ?? '') : '';

$productsMeta = [];
$internalTargets = [
    ['group' => 'صفحات اصلی', 'label' => 'صفحهٔ همهٔ مقالات', 'href' => '/articles'],
    ['group' => 'صفحات اصلی', 'label' => 'صفحهٔ همهٔ محصولات', 'href' => '/products'],
    ['group' => 'صفحات اصلی', 'label' => 'تماس و درخواست مشاوره', 'href' => '/contact'],
    ['group' => 'صفحات اصلی', 'label' => 'صفحهٔ اصلی سایت', 'href' => '/'],
];
foreach ($allProducts as $pr) {
    $ps = (string) ($pr['slug'] ?? '');
    if ($ps === '') {
        continue;
    }
    $pt = (string) (($pr['data']['title_fa'] ?? '') !== '' ? $pr['data']['title_fa'] : $pr['title']);
    $productsMeta[] = [
        'slug' => $ps,
        'title' => $pt,
        'lead' => (string) ($pr['data']['lead_fa'] ?? ''),
        'cover_image' => basename((string) ($pr['data']['cover_image'] ?? '')),
    ];
    $internalTargets[] = ['group' => 'محصولات', 'label' => $pt, 'href' => '/products/' . $ps];
    $internalTargets[] = ['group' => 'فرم مشاوره', 'label' => 'مشاوره: ' . $pt, 'href' => '/contact?service=' . $ps];
}

$articlesMeta = [];
foreach ($allArticles as $aa) {
    $as = (string) ($aa['slug'] ?? '');
    if ($as === '' || $as === $slug) {
        continue;
    }
    $at = (string) (($aa['draft_data']['title'] ?? '') !== '' ? $aa['draft_data']['title'] : $aa['title']);
    $articlesMeta[] = [
        'slug' => $as,
        'title' => $at,
        'status' => (string) ($aa['status'] ?? ''),
    ];
    $suffix = ($aa['status'] ?? '') === ArticleStore::STATUS_LEGACY_CARD ? ' (کارت قدیمی)' : '';
    $internalTargets[] = ['group' => 'مقالات', 'label' => $at . $suffix, 'href' => '/articles/' . $as];
}

$statusBadge = match ($status) {
    ArticleStore::STATUS_PUBLISHED => ['منتشرشده', 'badge--ok'],
    ArticleStore::STATUS_LEGACY_CARD => ['کارت قدیمی', 'badge--warn'],
    ArticleStore::STATUS_ARCHIVED => ['زباله‌دان', 'badge--neutral'],
    default => ['پیش‌نویس', 'badge--neutral'],
};
?>

<?php if ($status === ArticleStore::STATUS_LEGACY_CARD): ?>
  <div class="alert alert--warning" role="status">
    <div>
      <strong>کارت قدیمی بدون صفحهٔ اختصاصی:</strong>
      این عنوان هنوز صفحهٔ کامل مقاله ندارد. با تبدیل به پیش‌نویس ساختاریافته می‌توانید متن کامل آن را روی بوم بنویسید.
    </div>
    <form method="post" action="<?= View::e($articlesUrl) ?>" class="inline-form">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="convert-legacy">
      <input type="hidden" name="id" value="<?= $id ?>">
      <button type="submit" class="btn btn--sm btn--primary">تبدیل به مقالهٔ کامل</button>
    </form>
  </div>
<?php endif; ?>

<form
  method="post"
  action="<?= View::e($articlesUrl) ?>"
  id="article-editor-form"
  class="ndt-canvas-shell"
  data-article-id="<?= $id ?>"
  data-save-confirmed="<?= !empty($saveConfirmed) ? '1' : '0' ?>"
  data-autosave-url="<?= View::e($articlesUrl) ?>"
  data-slug-suggest-url="<?= View::e($slugSuggestUrl) ?>"
  data-upload-url="<?= View::e($articlesUrl) ?>"
  data-csrf="<?= View::e(Csrf::token()) ?>"
>
  <?= Csrf::field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <input type="hidden" name="version" id="article-version-input" value="<?= $version ?>">
  <input type="hidden" name="blocks_json" id="article-blocks-json" value="<?= View::e(json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]') ?>">

  <!-- Slim Sticky Top Bar -->
  <header class="editor-top-bar">
    <div class="editor-top-start">
      <a class="btn btn--sm btn--secondary" href="<?= View::e($articlesUrl) ?>" title="بازگشت به فهرست مقالات">← مقالات</a>
      <span class="badge <?= View::e($statusBadge[1]) ?>"><?= View::e($statusBadge[0]) ?></span>
      <span class="badge badge--neutral" data-autosave-status>ذخیرهٔ خودکار آماده</span>
      <span class="text-sm text-muted" data-dirty-indicator>بدون تغییر</span>
    </div>

    <div class="editor-top-end">
      <div class="editor-undo-group" role="group" aria-label="تاریخچهٔ ویرایش">
        <button type="button" class="btn btn--sm btn--secondary" id="editor-undo-btn" title="واگرد (Ctrl+Z)" disabled>↶</button>
        <button type="button" class="btn btn--sm btn--secondary" id="editor-redo-btn" title="بازگشت (Ctrl+Shift+Z)" disabled>↷</button>
      </div>
      <span class="badge badge--neutral" id="editor-word-badge"><?= View::faNum((int) $metrics['word_count']) ?> کلمه · <?= View::faNum((int) $metrics['reading_minutes']) ?> دقیقه</span>
      <button type="submit" name="action" value="preview-live" formtarget="_blank" formnovalidate data-no-loading class="btn btn--sm btn--secondary" title="پیش‌نمایش زنده با تغییرات فعلی">پیش‌نمایش ↗</button>
      <button type="button" class="btn btn--sm btn--secondary" id="toggle-inspector-btn" aria-expanded="false">تنظیمات بلوک</button>
      <button type="button" class="btn btn--sm btn--secondary" id="toggle-settings-drawer-btn" aria-expanded="false">تنظیمات مقاله</button>
      <a class="btn btn--sm btn--secondary" href="<?= View::e($publishUrl) ?>">انتشار روی سایت</a>
      <button type="submit" name="action" value="save" class="btn btn--sm btn--primary" title="ذخیره (Ctrl+S)">ذخیره</button>
    </div>
  </header>

  <div class="ndt-editor-workspace">
    <!-- Central Live WYSIWYG Document Surface -->
    <div class="ndt-canvas-scroller">
      <article class="ndt-article-canvas ndt-preview-surface" aria-label="بوم نگارش مقاله">
        <header class="article-detail-head">
          <div class="wrap">
            <div class="helper-banner" role="note">
              <span><strong>راهنمای نگارش:</strong> روی هر متن یا تیتر کلیک کنید تا ویرایش شود؛ برای افزودن بخش جدید کلید <span class="mono">/</span> را بزنید. پس از <strong>«ذخیره»</strong>، از بخش <strong>«انتشار روی سایت»</strong> تغییرات را هم‌زمان روی کل سایت ثبت کنید.</span>
            </div>
            <div class="ndt-canvas-title-row">
              <label class="sr-only" for="art-title">عنوان کوتاه مقاله در فهرست و سئو</label>
              <input
                class="ndt-doc-name-input"
                id="art-title"
                name="data[title]"
                type="text"
                required
                value="<?= View::e($titleVal) ?>"
                placeholder="عنوان اصلی مقاله در فهرست و گوگل (مثلاً: راهنمای انتخاب جک پارکینگی)..."
              >
            </div>

            <div class="article-detail-meta ndt-clickable-meta" data-open-settings-sec="meta" title="برای تغییر دسته‌بندی، تاریخ یا نویسنده کلیک کنید">
              <span id="canvas-meta-cat"><?= View::e($catLabel !== '' ? $catLabel : 'بدون دسته‌بندی') ?></span>
              <span aria-hidden="true">·</span>
              <span id="canvas-meta-date"><?= View::e($pubJalaliLong) ?></span>
              <span aria-hidden="true">·</span>
              <span id="canvas-meta-read"><?= View::faNum((int) $metrics['reading_minutes']) ?> دقیقه مطالعه</span>
              <span aria-hidden="true">·</span>
              <span id="canvas-meta-author"><?= View::e($authorVal) ?></span>
            </div>

            <input type="hidden" id="art-hero-title-hidden" name="data[hero_title_fa]" value="<?= View::e($heroTitleVal) ?>">
            <h1
              id="canvas-hero-h1"
              class="article-detail-title ndt-inline-editable"
              contenteditable="true"
              data-ndt-em-only="1"
              data-placeholder="تیتر بزرگ صفحهٔ مقاله (بخشی را انتخاب کرده و تاکید رنگی بزنید)..."
              aria-label="تیتر اصلی صفحه"
            ><?= ProductStore::formatTitleEm($heroTitleVal) ?></h1>

            <textarea class="sr-only" id="art-lead" name="data[lead]"><?= View::e($leadVal) ?></textarea>
            <p
              id="canvas-lead-p"
              class="article-detail-lead ndt-inline-editable"
              contenteditable="true"
              data-ndt-rich="1"
              data-placeholder="خلاصهٔ یک‌تا‌دو‌جمله‌ای در ابتدای مقاله..."
              aria-label="مقدمهٔ مقاله"
            ><?= View::e($leadVal) ?></p>

            <div class="article-spec-card ndt-clickable-meta" data-open-settings-sec="meta" title="ویرایش مشخصات راهنما در تنظیمات">
              <h2 class="article-aside-heading">مشخصات راهنما</h2>
              <dl class="article-spec-list">
                <div class="article-spec-row">
                  <dt>دسته‌بندی</dt>
                  <dd id="aside-spec-cat"><?= View::e($catLabel !== '' ? $catLabel : 'بدون دسته‌بندی') ?></dd>
                </div>
                <div class="article-spec-row">
                  <dt>کاربری</dt>
                  <dd id="aside-spec-aud"><?= View::e($audienceVal) ?></dd>
                </div>
                <div class="article-spec-row">
                  <dt>زمان مطالعه</dt>
                  <dd id="aside-spec-read"><?= View::faNum((int) $metrics['reading_minutes']) ?> دقیقه</dd>
                </div>
              </dl>
            </div>

            <!-- Cover Figure + Inline Popover -->
            <figure class="article-cover ndt-cover-stage" id="canvas-cover-stage">
              <div class="article-cover-frame ndt-cover-frame-wrap">
                <img
                  id="canvas-cover-img"
                  src="<?= $coverImg !== '' ? '../assets/projects-images/' . View::e($coverImg) : '' ?>"
                  alt="<?= View::e($coverAlt ?: $titleVal) ?>"
                  <?= $coverImg === '' ? 'hidden' : '' ?>
                >
                <div class="ndt-cover-empty" id="canvas-cover-empty"<?= $coverImg !== '' ? ' hidden' : '' ?>>
                  <strong>تصویر شاخص (کاور) مقاله</strong>
                  <span class="text-sm text-muted">برای انتخاب یا آپلود تصویر کاور کلیک کنید</span>
                </div>
                <div class="ndt-cover-overlay-actions">
                  <button type="button" class="btn btn--sm btn--secondary" data-open-media-picker="art-cover-img" data-alt-target="art-cover-alt">تغییر / آپلود تصویر</button>
                  <button type="button" class="btn btn--sm btn--secondary" id="toggle-cover-popover-btn">توضیح و Alt</button>
                </div>
              </div>

              <figcaption class="article-figcaption" id="canvas-cover-caption-preview"<?= $coverCap === '' ? ' hidden' : '' ?>><?= View::e($coverCap) ?></figcaption>

              <div class="ndt-inline-popover" id="cover-meta-popover" hidden>
                <div class="form-grid">
                  <div class="field">
                    <label for="art-cover-img">نام فایل تصویر</label>
                    <div class="media-input-row">
                      <input class="input mono" id="art-cover-img" name="data[cover_image]" type="text" value="<?= View::e($coverImg) ?>" placeholder="article-cover.png">
                      <button type="button" class="btn btn--sm btn--secondary" data-open-media-picker="art-cover-img" data-alt-target="art-cover-alt">انتخاب</button>
                    </div>
                  </div>
                  <div class="field">
                    <label for="art-cover-alt">متن جایگزین (Alt) برای سئو</label>
                    <input class="input" id="art-cover-alt" name="data[cover_alt]" type="text" value="<?= View::e($coverAlt) ?>" placeholder="توضیح دقیق تصویر...">
                  </div>
                  <div class="field">
                    <label for="art-cover-caption">زیرنویس تصویر (اختیاری)</label>
                    <input class="input" id="art-cover-caption" name="data[cover_caption]" type="text" value="<?= View::e($coverCap) ?>" placeholder="متن زیر تصویر...">
                  </div>
                  <div class="row-actions">
                    <button type="button" class="btn btn--sm btn--primary" id="close-cover-popover-btn">بستن</button>
                  </div>
                </div>
              </div>
            </figure>
          </div>
        </header>

        <section class="article-body-band" aria-label="بوم بدنهٔ مقاله">
          <div class="wrap article-layout">
            <aside class="article-aside" aria-label="ستون کناری زنده">
              <div class="article-aside-sticky">
                <nav class="article-toc" aria-label="فهرست مطالب">
                  <h2 class="article-aside-heading">فهرست مطالب</h2>
                  <ol class="article-toc-list" id="canvas-live-toc">
                    <?php if ($metrics['toc'] === []): ?>
                      <li class="text-sm text-muted">با افزودن تیتر بخش (H2)، فهرست خودکار ساخته می‌شود.</li>
                    <?php else: ?>
                      <?php foreach ($metrics['toc'] as $toc): ?>
                        <li><a href="#<?= View::e($toc['id']) ?>"><span class="article-toc-num"><?= View::e($toc['num']) ?></span><span><?= View::e($toc['title']) ?></span></a></li>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </ol>
                </nav>

                <div class="article-aside-note ndt-clickable-meta" data-open-settings-sec="aside" title="ویرایش باکس راهنمای کناری در تنظیمات">
                  <h2 class="article-aside-heading" id="aside-note-heading-preview"><?= View::e($asideHeading) ?></h2>
                  <p id="aside-note-text-preview"><?= View::e($asideText !== '' ? $asideText : 'توضیح باکس مشاوره کناری...') ?></p>
                  <span class="btn btn--secondary" id="aside-note-btn-preview"><?= View::e($asideBtnLabel) ?></span>
                </div>
              </div>
            </aside>

            <div
              class="article-prose"
              id="block-editor-root"
              data-block-schemas="<?= View::e(json_encode($blockSchemas, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]') ?>"
              data-internal-targets="<?= View::e(json_encode($internalTargets, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]') ?>"
              data-products-meta="<?= View::e(json_encode($productsMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]') ?>"
              data-articles-meta="<?= View::e(json_encode($articlesMeta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]') ?>"
            >
              <div id="blocks-canvas" class="ndt-blocks-canvas" role="list"></div>

              <div class="ndt-canvas-add-footer">
                <button type="button" class="btn btn--secondary" id="canvas-open-slash-btn">+ افزودن بلوک جدید (یا تایپ <span class="mono">/</span> در متن)</button>
                <span class="text-sm text-muted">تصویر را می‌توانید مستقیم روی صفحه رها (Drag &amp; Drop) یا Paste کنید.</span>
              </div>
            </div>
          </div>
        </section>
      </article>
    </div>

    <!-- Contextual Right-Hand Block Inspector Drawer -->
    <aside id="block-inspector-drawer" class="ndt-inspector-drawer" aria-label="تنظیمات بلوک انتخاب‌شده" hidden>
      <div class="ndt-drawer-head">
        <strong id="inspector-block-title">تنظیمات بلوک</strong>
        <button type="button" class="btn btn--sm btn--secondary" id="close-inspector-btn">×</button>
      </div>
      <div class="ndt-drawer-body" id="inspector-drawer-body">
        <p class="text-sm text-muted">یک بلوک را روی بوم انتخاب کنید تا تنظیمات اختصاصی و ظاهری آن نمایش داده شود.</p>
      </div>
    </aside>

    <!-- Slide-Over Article Settings Drawer (Inside Form!) -->
    <aside id="article-settings-drawer" class="ndt-settings-drawer" aria-label="تنظیمات مقاله" hidden>
      <div class="ndt-drawer-head">
        <strong>تنظیمات مقاله و سئو</strong>
        <button type="button" class="btn btn--sm btn--secondary" id="close-settings-drawer-btn">بستن</button>
      </div>

      <div class="ndt-drawer-body stack-sm">
        <!-- 1. انتشار و مشخصات -->
        <details class="card accordion-card" open data-settings-sec="meta">
          <summary class="card-head accordion-summary">
            <h2 class="card-title">دسته‌بندی، نویسنده و تاریخ</h2>
          </summary>
          <div class="card-body stack-sm">
            <div class="field">
              <label for="art-status">وضعیت نمایش در سایت</label>
              <select class="select" id="art-status" name="status">
                <option value="draft"<?= $status === ArticleStore::STATUS_DRAFT ? ' selected' : '' ?>>پیش‌نویس (مخفی در سایت)</option>
                <option value="published"<?= $status === ArticleStore::STATUS_PUBLISHED ? ' selected' : '' ?>>آمادهٔ نمایش در سایت</option>
                <option value="legacy_card"<?= $status === ArticleStore::STATUS_LEGACY_CARD ? ' selected' : '' ?>>کارت قدیمی</option>
                <option value="archived"<?= $status === ArticleStore::STATUS_ARCHIVED ? ' selected' : '' ?>>زباله‌دان (آرشیو)</option>
              </select>
            </div>

            <div class="field">
              <div class="field-head-row">
                <label for="art-category">دسته‌بندی مقاله</label>
                <button type="button" class="btn btn--sm btn--secondary" id="quick-cat-toggle-btn">+ دستهٔ جدید</button>
              </div>
              <select class="select" id="art-category" name="data[category]">
                <option value=""<?= $catKey === '' ? ' selected' : '' ?>>— بدون دسته‌بندی —</option>
                <?php foreach ($categories as $cat): ?>
                  <option value="<?= View::e((string) $cat['key']) ?>"<?= $catKey === (string) $cat['key'] ? ' selected' : '' ?>>
                    <?= View::e((string) $cat['title_fa']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div id="quick-cat-panel" class="card card--tint card-body stack-xs" hidden>
                <div class="media-input-row">
                  <input class="input" id="quick-cat-title" type="text" placeholder="نام دسته‌بندی (مثلاً: نگهداری و سرویس)">
                  <button type="button" class="btn btn--sm btn--primary" id="quick-cat-save-btn">ساخت</button>
                  <button type="button" class="btn btn--sm btn--secondary" id="quick-cat-cancel-btn">لغو</button>
                </div>
                <span class="text-sm text-muted" id="quick-cat-status" hidden></span>
              </div>
            </div>

            <div class="field">
              <label for="art-rel-prod">محصول مرتبط (لینک در کارت راهنما)</label>
              <select class="select" id="art-rel-prod" name="data[related_product_key]">
                <option value="">— انتخاب نشده —</option>
                <?php foreach ($allProducts as $pr): ?>
                  <?php $ps = (string) ($pr['slug'] ?? ''); ?>
                  <option value="<?= View::e($ps) ?>"<?= $relProdKey === $ps ? ' selected' : '' ?>>
                    <?= View::e((string) (($pr['data']['title_fa'] ?? '') !== '' ? $pr['data']['title_fa'] : $pr['title'])) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="field">
              <label for="art-audience">کاربری پیشنهادی</label>
              <input class="input" id="art-audience" name="data[audience_fa]" type="text" value="<?= View::e($audienceVal) ?>">
            </div>

            <div class="form-grid form-grid--2">
              <div class="field">
                <label for="art-author">نام نویسنده (بالای صفحه)</label>
                <input class="input" id="art-author" name="data[author]" type="text" value="<?= View::e($authorVal) ?>">
              </div>
              <div class="field">
                <label for="art-head-author">بازبینی علمی (انتهای صفحه)</label>
                <input class="input" id="art-head-author" name="data[head_author]" type="text" value="<?= View::e($headAuthorVal) ?>">
              </div>
            </div>

            <div class="field ndt-jalali-field">
              <label for="art-pub-date">تاریخ انتشار (شمسی)</label>
              <div class="media-input-row">
                <input class="input mono" id="art-pub-date" name="data[published_at]" type="text" dir="ltr" value="<?= View::e($pubJalali) ?>" placeholder="1405/02/15">
                <button type="button" class="btn btn--sm btn--secondary" id="toggle-jalali-cal-btn">تقویم</button>
              </div>
              <div id="jalali-calendar-pop" class="ndt-jalali-pop" hidden></div>
            </div>

            <label class="checkbox-row">
              <input type="checkbox" name="data[featured]" value="1"<?= !empty($d['featured']) ? ' checked' : '' ?>>
              <span>نمایش به‌عنوان مقالهٔ ویژه در فهرست</span>
            </label>

            <label class="checkbox-row">
              <input type="checkbox" id="art-auto-num-h2" name="data[auto_number_h2]" value="1"<?= $autoNumH2 ? ' checked' : '' ?>>
              <span>شماره‌گذاری خودکار بخش‌های H2 (۰۱، ۰۲...)</span>
            </label>
          </div>
        </details>

        <!-- 2. خلاصه کارت -->
        <details class="card accordion-card" data-settings-sec="card">
          <summary class="card-head accordion-summary">
            <h2 class="card-title">خلاصهٔ کارت در فهرست مقالات</h2>
          </summary>
          <div class="card-body stack-sm">
            <label class="checkbox-row">
              <input type="checkbox" id="art-summary-custom" name="data[summary_custom]" value="1"<?= $summaryCustom ? ' checked' : '' ?>>
              <span>نوشتن خلاصهٔ اختصاصی برای کارت (در غیر این صورت خودکار از مقدمه ساخته می‌شود)</span>
            </label>

            <div class="field">
              <label for="art-excerpt">متن خلاصهٔ کارت</label>
              <textarea class="textarea" id="art-excerpt" name="data[excerpt]" rows="3"<?= !$summaryCustom ? ' readonly' : '' ?>><?= View::e($excerptVal) ?></textarea>
            </div>

            <div class="field">
              <label for="art-short-title">عنوان کوتاه مسیر صفحه (Breadcrumb)</label>
              <input class="input" id="art-short-title" name="data[short_title]" type="text" value="<?= View::e($shortTitleVal) ?>" placeholder="خالی = عنوان اصلی مقاله">
            </div>
          </div>
        </details>

        <!-- 3. آمار و کیفیت -->
        <details class="card accordion-card" data-settings-sec="quality">
          <summary class="card-head accordion-summary">
            <h2 class="card-title">آمار خوانایی و چک‌لیست انتشار</h2>
          </summary>
          <div class="card-body stack-sm">
            <div class="stats-inline-row">
              <div class="stat-mini">
                <span class="text-sm text-muted">کلمات</span>
                <strong id="stat-word-count"><?= View::faNum((int) $metrics['word_count']) ?></strong>
              </div>
              <div class="stat-mini">
                <span class="text-sm text-muted">زمان مطالعه</span>
                <strong id="stat-read-min"><?= View::faNum((int) $metrics['reading_minutes']) ?> دقیقه</strong>
              </div>
              <div class="stat-mini">
                <span class="text-sm text-muted">تعداد بخش H2</span>
                <strong id="stat-h2-count"><?= View::faNum((int) $metrics['h2_count']) ?></strong>
              </div>
            </div>

            <ul class="seo-checklist" id="article-seo-checklist">
              <li data-art-seo="h2">حداقل ۳ تیتر بخش (H2) برای ساختار استاندارد</li>
              <li data-art-seo="title">عنوان مقاله و توضیحات سئو (Meta) تکمیل شده باشد</li>
              <li data-art-seo="cover">تصویر کاور با متن جایگزین (Alt) معتبر انتخاب شده باشد</li>
              <li data-art-seo="placeholders">بدون متن جایگزین یا TODO باقی‌مانده</li>
            </ul>
          </div>
        </details>

        <!-- 4. سئو و پیش‌نمایش گوگل -->
        <details class="card accordion-card" data-settings-sec="seo">
          <summary class="card-head accordion-summary">
            <h2 class="card-title">سئو و پیش‌نمایش گوگل (SERP)</h2>
          </summary>
          <div class="card-body stack-sm">
            <div class="serp-preview">
              <div class="serp-url" dir="ltr">novindarb.ir/articles/<span id="serp-live-slug"><?= View::e($slug ?: 'new-article') ?></span></div>
              <div class="serp-title" id="serp-live-title"><?= View::e($seoMetaTitle ?: ($titleVal . ' | نوین درب تهران')) ?></div>
              <div class="serp-desc" id="serp-live-desc"><?= View::e($seoMetaDesc ?: $leadVal) ?></div>
            </div>

            <button type="button" class="btn btn--sm btn--secondary" id="seo-autofill-btn">تکمیل خودکار فیلدهای سئو از متن مقاله</button>

            <div class="field">
              <div class="field-head-row">
                <label for="art-seo-title">عنوان سئو (Meta Title)</label>
                <span class="char-counter" data-counter-for="art-seo-title" data-ideal-min="20" data-ideal-max="60"></span>
              </div>
              <input class="input" id="art-seo-title" name="data[seo][meta_title]" type="text" value="<?= View::e($seoMetaTitle) ?>" placeholder="خالی = عنوان مقاله | نوین درب تهران">
            </div>

            <div class="field">
              <div class="field-head-row">
                <label for="art-seo-desc">توضیحات متا (Meta Description)</label>
                <span class="char-counter" data-counter-for="art-seo-desc" data-ideal-min="120" data-ideal-max="160"></span>
              </div>
              <textarea class="textarea" id="art-seo-desc" name="data[seo][meta_description]" rows="3"><?= View::e($seoMetaDesc) ?></textarea>
            </div>

            <div class="field">
              <label for="art-og-img">تصویر اشتراک‌گذاری (OG Image)</label>
              <div class="media-input-row">
                <input class="input mono" id="art-og-img" name="data[seo][og_image]" type="text" value="<?= View::e($seoOgImg) ?>" placeholder="خالی = تصویر شاخص">
                <button type="button" class="btn btn--sm btn--secondary" data-open-media-picker="art-og-img" data-alt-target="art-og-alt">انتخاب</button>
              </div>
            </div>

            <div class="field">
              <label for="art-og-alt">توضیح تصویر OG</label>
              <input class="input" id="art-og-alt" name="data[seo][og_image_alt]" type="text" value="<?= View::e($seoOgAlt) ?>">
            </div>

            <label class="checkbox-row">
              <input type="checkbox" name="data[seo][noindex]" value="1"<?= !empty($seo['noindex']) ? ' checked' : '' ?>>
              <span>عدم ایندکس در گوگل (<span class="mono">noindex, nofollow</span>)</span>
            </label>
          </div>
        </details>

        <!-- 5. باکس کناری و مقالات مرتبط -->
        <details class="card accordion-card" data-settings-sec="aside">
          <summary class="card-head accordion-summary">
            <h2 class="card-title">باکس راهنمای کناری و مقالات مرتبط</h2>
          </summary>
          <div class="card-body stack-sm">
            <div class="field">
              <label for="art-aside-heading">تیتر باکس کناری</label>
              <input class="input" id="art-aside-heading" name="data[aside_note_heading]" type="text" value="<?= View::e($asideHeading) ?>">
            </div>
            <div class="field">
              <label for="art-aside-text">متن راهنما</label>
              <textarea class="textarea" id="art-aside-text" name="data[aside_note_text]" rows="2"><?= View::e($asideText) ?></textarea>
            </div>
            <div class="form-grid form-grid--2">
              <div class="field">
                <label for="art-aside-btn">متن دکمه</label>
                <input class="input" id="art-aside-btn" name="data[aside_note_cta_label]" type="text" value="<?= View::e($asideBtnLabel) ?>">
              </div>
              <div class="field">
                <label for="art-aside-href">نشانی دکمه</label>
                <input class="input mono" id="art-aside-href" name="data[aside_note_cta_href]" type="text" dir="ltr" value="<?= View::e($asideBtnHref) ?>">
              </div>
            </div>

            <div class="field">
              <label for="art-rel-mode">انتخاب ۳ مقالهٔ مرتبط پایین صفحه</label>
              <select class="select" id="art-rel-mode" name="data[related_mode]">
                <option value="auto"<?= ($d['related_mode'] ?? 'auto') !== 'manual' ? ' selected' : '' ?>>خودکار (هم‌دسته)</option>
                <option value="manual"<?= ($d['related_mode'] ?? 'auto') === 'manual' ? ' selected' : '' ?>>انتخاب دستی (حداکثر ۳ مورد)</option>
              </select>
            </div>

            <div class="stack-xs" id="manual-related-box"<?= ($d['related_mode'] ?? 'auto') !== 'manual' ? ' hidden' : '' ?>>
              <?php foreach ($articlesMeta as $am): ?>
                <label class="checkbox-row">
                  <input type="checkbox" name="data[related_slugs][]" value="<?= View::e($am['slug']) ?>"<?= in_array($am['slug'], $relatedSlugs, true) ? ' checked' : '' ?>>
                  <span><?= View::e($am['title']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        </details>

        <!-- 6. اسلاگ و تاریخچه -->
        <details class="card accordion-card" data-settings-sec="advanced">
          <summary class="card-head accordion-summary">
            <h2 class="card-title">نشانی صفحه (اسلاگ) و تاریخچهٔ نسخه‌ها</h2>
          </summary>
          <div class="card-body stack-sm">
            <div class="field">
              <label for="art-slug">نامک انگلیسی نشانی صفحه (Slug) *</label>
              <div class="media-input-row">
                <input class="input mono" id="art-slug" name="slug" type="text" dir="ltr" required value="<?= View::e($slug) ?>" placeholder="parking-jack-selection-guide">
                <button type="button" class="btn btn--sm btn--secondary" id="suggest-slug-btn">پیشنهاد خودکار</button>
              </div>
            </div>

            <?php if (!$isNew): ?>
              <button type="button" class="btn btn--secondary" data-open-revisions-modal>
                مشاهده و بازگردانی نسخه‌های پیشین (<?= View::faNum(count($revisions)) ?> نسخه)
              </button>
            <?php endif; ?>
          </div>
        </details>
      </div>
    </aside>
  </div>
</form>

<!-- Floating Rich Selection Toolbar -->
<div id="ndt-floating-toolbar" class="ndt-floating-toolbar" role="toolbar" aria-label="قالب‌بندی متن انتخاب‌شده" hidden>
  <button type="button" class="ndt-tb-btn" data-fmt="bold" title="پررنگ (Ctrl+B)"><strong>B</strong></button>
  <button type="button" class="ndt-tb-btn" data-fmt="em" title="تاکید / کج (Ctrl+I)"><em>I</em></button>
  <button type="button" class="ndt-tb-btn" data-fmt="u" title="زیرخط (Ctrl+U)"><u>U</u></button>
  <button type="button" class="ndt-tb-btn" data-fmt="s" title="خط‌خورده"><s>S</s></button>
  <button type="button" class="ndt-tb-btn" data-fmt="mark" title="هایلایت">هایلایت</button>
  <span class="ndt-tb-inks" data-ink-menu>
    <button type="button" class="ndt-ink-dot ndt-ink-dot--default" data-ink-pick="" title="رنگ عادی"></button>
    <button type="button" class="ndt-ink-dot ndt-ink-dot--accent" data-ink-pick="accent" title="سبز برند"></button>
    <button type="button" class="ndt-ink-dot ndt-ink-dot--ok" data-ink-pick="ok" title="تأیید"></button>
    <button type="button" class="ndt-ink-dot ndt-ink-dot--warn" data-ink-pick="warn" title="هشدار"></button>
    <button type="button" class="ndt-ink-dot ndt-ink-dot--err" data-ink-pick="err" title="اخطار"></button>
  </span>
  <button type="button" class="ndt-tb-btn mono" data-fmt="code" title="کد / مشخصه">&lt;/&gt;</button>
  <button type="button" class="ndt-tb-btn" data-fmt="sup" title="توان بالا">x²</button>
  <button type="button" class="ndt-tb-btn" data-fmt="sub" title="زیرنویس">x₂</button>
  <button type="button" class="ndt-tb-btn mono" data-fmt="ltr" title="متن چپ‌به‌راست (انگلیسی/مدل)">LTR</button>
  <button type="button" class="ndt-tb-btn" data-fmt="link" title="درج یا ویرایش لینک">لینک</button>
  <button type="button" class="ndt-tb-btn" data-fmt="clear" title="حذف قالب‌بندی">پاک</button>
</div>

<!-- Dynamic Searchable Slash Command Menu -->
<div id="slash-command-menu" class="slash-menu ndt-slash-palette" role="menu" hidden>
  <input type="search" class="input" id="slash-search-input" placeholder="جستجوی بلوک (مثلاً: جدول، گالری، سوال)...">
  <div id="slash-items-list" class="ndt-slash-list"></div>
</div>

<!-- Unified 3-Tab Link Modal -->
<dialog id="ndt-link-modal" class="admin-modal admin-modal--wide" aria-labelledby="ndt-link-modal-title">
  <div class="modal-inner stack-sm">
    <div class="card-head">
      <h2 id="ndt-link-modal-title" class="card-title">درج یا ویرایش پیوند (لینک)</h2>
      <button type="button" class="btn btn--sm btn--secondary" data-close-ndt-link>بستن</button>
    </div>

    <div class="field">
      <label for="ndt-link-label">متن پیوند</label>
      <input class="input" id="ndt-link-label" type="text" placeholder="مثلاً: مشخصات جک پارکینگی">
    </div>

    <div class="ndt-link-tabs" role="tablist">
      <button type="button" role="tab" class="status-pill is-active" data-link-tab="internal">لینک داخلی و بخش‌ها</button>
      <button type="button" role="tab" class="status-pill" data-link-tab="external">لینک بیرونی</button>
      <button type="button" role="tab" class="status-pill" data-link-tab="phone">تلفن و واتساپ</button>
    </div>

    <div data-link-panel="internal" class="stack-sm">
      <div class="text-sm text-muted">پرش سریع به بخش‌های همین مقاله:</div>
      <div id="ndt-link-anchors-list" class="internal-link-list"></div>
      <input type="search" class="input" id="ndt-link-internal-search" placeholder="جستجو در محصولات، مقالات و صفحات...">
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
        <span>باز شدن در تب جدید (<span class="mono">target="_blank"</span>)</span>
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

<!-- Media Picker + Instant Upload Dialog -->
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
          <label for="quick-upload-alt">متن Alt تصویر (الزامی)</label>
          <div class="media-input-row">
            <input class="input" id="quick-upload-alt" type="text" placeholder="توضیح تصویر">
            <button type="button" class="btn btn--primary" id="quick-upload-btn" data-upload-url="<?= View::e($articlesUrl) ?>" data-csrf="<?= View::e(Csrf::token()) ?>">آپلود</button>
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

<!-- Revisions History Modal -->
<?php if (!$isNew): ?>
  <dialog id="revisions-modal" class="admin-modal admin-modal--wide" aria-labelledby="revisions-modal-title">
    <div class="modal-inner stack-sm">
      <div class="card-head">
        <h2 id="revisions-modal-title" class="card-title">تاریخچهٔ نسخه‌های ذخیره‌شده</h2>
        <button type="button" class="btn btn--sm btn--secondary" data-close-revisions-modal>بستن</button>
      </div>

      <?php if ($revisions === []): ?>
        <p class="m-0 text-muted">هنوز نسخه‌ای در تاریخچهٔ این مقاله ثبت نشده است.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>نسخه</th>
                <th>نویسنده</th>
                <th>توضیح</th>
                <th>زمان (شمسی)</th>
                <th>عملیات</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($revisions as $rev): ?>
                <?php $rid = (int) $rev['id']; ?>
                <tr>
                  <td><span class="badge badge--neutral">v<?= View::faNum((int) $rev['version']) ?></span></td>
                  <td><?= View::e((string) ($rev['author_username'] ?? 'admin')) ?></td>
                  <td class="text-sm"><?= View::e((string) ($rev['note'] ?? 'ذخیره')) ?></td>
                  <td class="text-sm"><?= View::e(JalaliDate::formatDateTime((string) ($rev['created_at'] ?? ''), $timezone, true)) ?></td>
                  <td>
                    <div class="row-actions">
                      <button
                        type="button"
                        class="btn btn--sm btn--secondary"
                        data-view-rev-diff
                        data-diff-url="<?= View::e($revDiffUrl . '&id=' . $id . '&rev_id=' . $rid) ?>"
                      >مقایسه</button>
                      <form method="post" action="<?= View::e($articlesUrl) ?>" class="inline-form" data-confirm="آیا پیش‌نویس فعلی با نسخهٔ v<?= (int) $rev['version'] ?> جایگزین شود؟">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="restore-revision">
                        <input type="hidden" name="article_id" value="<?= $id ?>">
                        <input type="hidden" name="revision_id" value="<?= $rid ?>">
                        <button type="submit" class="btn btn--sm btn--primary">بازگردانی</button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div id="revision-diff-panel" class="stack-sm" hidden>
          <div class="card-head">
            <strong id="revision-diff-title">تفاوت نسخه با پیش‌نویس فعلی</strong>
          </div>
          <div id="revision-diff-viewer" class="diff-viewer"></div>
        </div>
      <?php endif; ?>
    </div>
  </dialog>
<?php endif; ?>
