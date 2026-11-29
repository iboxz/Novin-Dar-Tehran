<?php
declare(strict_types=1);

use NdtAdmin\Core\Config;
use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

/** @var Config $config */
/** @var array<int, array<string, mixed>> $mediaItems */
/** @var array{gd: bool, webp: bool} $mediaCaps */
/** @var int $usedCount */
/** @var int $unusedCount */
/** @var int $totalBytes */
/** @var string $timezone */

$mediaUrl = Router::url($config, 'media');
$totalMb = number_format($totalBytes / (1024 * 1024), 1);
?>

<div class="page-header">
  <div>
    <h1 class="page-title">رسانه‌ها و تصاویر سایت</h1>
    <p class="page-subtitle">آپلود سریع با کشیدن و رها کردن، مشاهدهٔ محل استفادهٔ هر تصویر در محصولات و مقالات و پاک‌سازی ایمن فایل‌های بی‌استفاده</p>
  </div>
  <div class="page-actions">
    <span class="badge badge--neutral"><?= View::faNum(count($mediaItems)) ?> فایل • <?= View::faNum($totalMb) ?> مگابایت</span>
  </div>
</div>

<!-- Drag & Drop Multi-file Upload Zone -->
<section class="card">
  <div class="card-head">
    <h2 class="card-title">افزودن تصویر جدید</h2>
    <span class="badge <?= !empty($mediaCaps['gd']) ? 'badge--ok' : 'badge--neutral' ?>">
      <?= !empty($mediaCaps['gd']) ? 'بهینه‌سازی خودکار اندازه و WebP فعال' : 'ذخیرهٔ مستقیم تصویر' ?>
    </span>
  </div>
  <div class="card-body">
    <form
      method="post"
      action="<?= View::e($mediaUrl) ?>"
      enctype="multipart/form-data"
      class="stack-md"
      id="media-library-upload-form"
    >
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="upload">

      <div class="media-dropzone" data-media-dropzone>
        <input
          id="media-lib-files"
          name="images[]"
          type="file"
          accept="image/jpeg,image/png,image/webp"
          multiple
          class="media-dropzone-input"
          data-dropzone-input
        >
        <div class="media-dropzone-body">
          <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
            <polyline points="17 8 12 3 7 8"/>
            <line x1="12" y1="3" x2="12" y2="15"/>
          </svg>
          <strong>تصاویر را اینجا بکشید و رها کنید یا کلیک کنید</strong>
          <span class="text-sm text-muted">فرمت‌های مجاز: JPG، PNG، WebP — امکان انتخاب هم‌زمان چند فایل</span>
          <span class="badge badge--info" data-dropzone-count hidden></span>
        </div>
      </div>

      <div class="form-grid form-grid--2">
        <div class="field">
          <label for="media-lib-alt">متن توضیح تصویر برای گوگل و دسترس‌پذیری (اختیاری در آپلود گروهی)</label>
          <input class="input" id="media-lib-alt" name="alt" type="text" maxlength="180" placeholder="مثلاً: نمای نصب درب اتوماتیک شیشه‌ای">
        </div>
        <div class="field">
          <label for="media-lib-hint">برچسب انگلیسی نام فایل (اختیاری)</label>
          <input class="input mono" id="media-lib-hint" name="slug_hint" type="text" pattern="[a-z0-9_-]*" placeholder="glass-door-tehran">
        </div>
      </div>

      <div class="row-actions row-actions--between">
        <?php if (!empty($mediaCaps['gd'])): ?>
          <label class="checkbox-row">
            <input type="checkbox" name="make_webp" value="1" checked>
            <span>ساخت خودکار نسخهٔ سبک WebP در کنار فایل اصلی</span>
          </label>
        <?php else: ?>
          <span></span>
        <?php endif; ?>
        <button type="submit" class="btn btn--primary">آپلود در کتابخانه</button>
      </div>
    </form>
  </div>
</section>

<!-- Library Filter & Visual Grid -->
<section class="card" data-media-library>
  <div class="list-toolbar">
    <div class="status-pills" role="tablist" aria-label="فیلتر وضعیت استفادهٔ تصاویر">
      <button type="button" class="status-pill is-active" data-media-usage-filter="all">همه (<?= View::faNum(count($mediaItems)) ?>)</button>
      <button type="button" class="status-pill" data-media-usage-filter="used">در حال استفاده (<?= View::faNum($usedCount) ?>)</button>
      <button type="button" class="status-pill" data-media-usage-filter="unused">بدون استفاده (<?= View::faNum($unusedCount) ?>)</button>
    </div>

    <div class="list-toolbar-search">
      <input type="search" class="input" data-media-search placeholder="جستجوی نام فایل یا توضیح تصویر..." aria-label="جستجو در کتابخانه رسانه">
    </div>
  </div>

  <?php if ($mediaItems === []): ?>
    <div class="empty-state">هنوز هیچ تصویری در کتابخانه وجود ندارد.</div>
  <?php else: ?>
    <div class="media-grid media-grid--clean">
      <?php foreach ($mediaItems as $m): ?>
        <?php
          $fn = (string) $m['filename'];
          $usedBy = (array) ($m['used_by'] ?? []);
          $isUsed = $usedBy !== [];
          $kb = round(((int) $m['size_bytes']) / 1024);
          $altText = (string) ($m['default_alt'] ?? '');
          $usageSummary = implode(' ', array_map(static fn ($u) => (string) ($u['title'] ?? ''), $usedBy));
        ?>
        <article
          class="media-card media-card--clean"
          data-media-card
          data-used="<?= $isUsed ? 'used' : 'unused' ?>"
          data-search="<?= View::e(mb_strtolower($fn . ' ' . $altText . ' ' . $usageSummary, 'UTF-8')) ?>"
        >
          <button
            type="button"
            class="media-thumb-btn"
            data-open-media-detail
            data-filename="<?= View::e($fn) ?>"
            data-src="../assets/projects-images/<?= View::e($fn) ?>"
            data-alt="<?= View::e($altText) ?>"
            data-dims="<?= View::faNum((int) $m['width']) ?>×<?= View::faNum((int) $m['height']) ?> پیکسل • <?= View::faNum($kb) ?> کیلوبایت"
            data-usage="<?= View::e(json_encode($usedBy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]') ?>"
            aria-label="مشاهدهٔ جزئیات <?= View::e($fn) ?>"
          >
            <img src="../assets/projects-images/<?= View::e($fn) ?>" alt="<?= View::e($altText ?: $fn) ?>" loading="lazy">
          </button>

          <div class="media-meta">
            <div class="media-card-title" title="<?= View::e($altText ?: $fn) ?>">
              <?= View::e($altText !== '' ? $altText : $fn) ?>
            </div>
            <div class="text-xs text-muted">
              <?= View::faNum((int) $m['width']) ?>×<?= View::faNum((int) $m['height']) ?> • <?= View::faNum($kb) ?> KB
              <?php if (!empty($m['webp_filename'])): ?>
                • <span class="badge badge--info">WebP</span>
              <?php endif; ?>
            </div>

            <div class="media-card-foot">
              <?php if ($isUsed): ?>
                <span class="badge badge--ok">استفاده در <?= View::faNum(count($usedBy)) ?> مورد</span>
              <?php else: ?>
                <span class="badge badge--warn">بدون استفاده</span>
                <form method="post" action="<?= View::e($mediaUrl) ?>" data-confirm="آیا از حذف تصویر «<?= View::e($fn) ?>» مطمئن هستید؟ (بکاپ ذخیره می‌شود)">
                  <?= Csrf::field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="filename" value="<?= View::e($fn) ?>">
                  <button type="submit" class="btn btn--sm btn--danger">حذف</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <p class="empty-state" data-media-empty hidden>تصویری با این مشخصات یافت نشد.</p>
  <?php endif; ?>
</section>

<!-- Image Details & Copy Path Modal -->
<dialog id="media-detail-modal" class="admin-modal admin-modal--wide" aria-labelledby="media-detail-title">
  <div class="modal-inner">
    <div class="row-actions row-actions--between">
      <h2 id="media-detail-title" class="card-title">جزئیات تصویر</h2>
      <button type="button" class="btn btn--sm btn--secondary" data-close-media-detail>بستن</button>
    </div>

    <div class="media-detail-preview">
      <img id="media-detail-img" src="" alt="">
    </div>

    <div class="stack-sm">
      <div class="text-sm text-muted" id="media-detail-dims"></div>
      <div class="field">
        <label for="media-detail-path">نشانی استفاده در صفحات سایت</label>
        <div class="media-input-row">
          <input id="media-detail-path" type="text" class="input mono" readonly dir="ltr" value="">
          <button type="button" class="btn btn--secondary" id="media-detail-copy">کپی آدرس</button>
        </div>
      </div>
      <div class="field">
        <label>موارد استفاده‌کننده در سایت</label>
        <div id="media-detail-usage" class="row-actions"></div>
      </div>
    </div>
  </div>
</dialog>
