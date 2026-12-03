<?php
declare(strict_types=1);

use NdtAdmin\Core\Config;
use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

/** @var Config $config */
/** @var string $mode */
/** @var string $activeTab */
/** @var string $timezone */
/** @var string $csrfToken */

$contentUrl = Router::url($config, 'content');
$globalUrl = Router::url($config, 'global');
$publishUrl = Router::url($config, 'publish');
$productsUrl = Router::url($config, 'products');
$articlesUrl = Router::url($config, 'articles');
?>

<?php if ($mode === 'overview'): ?>
  <?php
  /** @var array<int, array<string, mixed>> $cards */
  /** @var array<int, array<string, mixed>> $brokenMarkers */
  /** @var array<int, string> $editableTargets */
  /** @var string $searchQuery */
  /** @var string $searchFile */
  /** @var bool $caseSensitive */
  /** @var array<int, array<string, mixed>> $searchResults */
  /** @var array<int, array<string, mixed>> $publishHistory */

  $overviewPages = array_values(array_filter($cards, static fn (array $c): bool => $c['kind'] === 'page'));
  $jsCards = array_values(array_filter($cards, static fn (array $c): bool => $c['kind'] === 'js_config'));
  $totalPending = array_sum(array_map(static fn (array $c): int => (int) $c['pending_edits'], $cards));
  ?>
  <div class="page-header">
    <div>
      <h1 class="page-title">ویرایش دیداری متن صفحات</h1>
      <p class="page-subtitle">روی هر صفحه کلیک کنید تا با ظاهر کامل خودش باز شود و هر متنی را مستقیم با یک کلیک تغییر دهید</p>
    </div>
    <div class="page-actions">
      <?php if ($totalPending > 0): ?>
        <span class="badge badge--warn"><?= View::faNum($totalPending) ?> تغییر ذخیره‌شده</span>
      <?php else: ?>
        <span class="badge badge--ok">هماهنگ با سایت</span>
      <?php endif; ?>
      <a class="btn btn--secondary" href="<?= View::e($globalUrl) ?>">تماس و منو</a>
      <a class="btn btn--primary" href="<?= View::e($publishUrl) ?>">انتشار روی سایت</a>
    </div>
  </div>

  <div class="tabs" role="tablist" aria-label="بخش‌های ویرایشگر صفحات">
    <a class="tab-btn" role="tab" href="<?= View::e($contentUrl) ?>" aria-selected="<?= $activeTab === 'overview' ? 'true' : 'false' ?>">
      صفحات سایت
    </a>
    <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'content', ['tab' => 'search'])) ?>" aria-selected="<?= $activeTab === 'search' ? 'true' : 'false' ?>">
      جستجو و جایگزینی
    </a>
    <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'content', ['tab' => 'history'])) ?>" aria-selected="<?= $activeTab === 'history' ? 'true' : 'false' ?>">
      تاریخچه و بازگشت
    </a>
  </div>

  <?php if ($activeTab === 'overview'): ?>
    <section class="stack-md">
      <div class="content-cards-grid">
        <?php foreach ($overviewPages as $card): ?>
          <article class="card content-overview-card">
            <div class="card-head">
              <div>
                <h2 class="card-title"><?= View::e($card['label']) ?></h2>
                <div class="text-sm mono text-muted"><?= View::e($card['path']) ?></div>
              </div>
              <div class="row-actions">
                <?php if ((int) $card['pending_edits'] > 0): ?>
                  <span class="badge badge--warn"><?= View::faNum($card['pending_edits']) ?> تغییر</span>
                <?php endif; ?>
                <span class="badge badge--neutral"><?= strtoupper(View::e($card['lang'])) ?></span>
              </div>
            </div>
            <div class="card-body stack-sm">
              <?php if (!empty($card['is_starter_stub'])): ?>
                <div class="alert alert--warning">
                  <span>فایل پایهٔ محیط توسعه است (در نسخهٔ واقعی هاست به‌صورت کامل باز می‌شود).</span>
                </div>
              <?php elseif ($card['title'] !== ''): ?>
                <p class="text-sm text-muted m-0"><?= View::e(mb_substr($card['title'], 0, 85, 'UTF-8')) ?></p>
              <?php endif; ?>
              <div class="row-actions mt-xs">
                <a class="btn btn--primary" href="<?= View::e(Router::url($config, 'content', ['page' => $card['path']])) ?>">ویرایش دیداری صفحه</a>
                <a class="btn btn--secondary btn--sm" href="<?= View::e(Router::url($config, 'content', ['page' => $card['path'], 'tab' => 'seo'])) ?>">سئو</a>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>

      <details class="adv-accordion">
        <summary>
          <span>متن‌های پیام‌های سیستم و تنظیمات پیشرفته (فایل‌های JS)</span>
          <span class="badge badge--neutral"><?= View::faNum(count($jsCards)) ?> فایل</span>
        </summary>
        <div class="adv-accordion-body">
          <div class="content-cards-grid">
            <?php foreach ($jsCards as $card): ?>
              <article class="card content-overview-card">
                <div class="card-head">
                  <div>
                    <h3 class="card-title"><?= View::e($card['label']) ?></h3>
                    <div class="text-sm mono text-muted"><?= View::e($card['path']) ?></div>
                  </div>
                  <?php if ((int) $card['pending_edits'] > 0): ?>
                    <span class="badge badge--warn"><?= View::faNum($card['pending_edits']) ?> تغییر</span>
                  <?php else: ?>
                    <span class="badge badge--info">JS</span>
                  <?php endif; ?>
                </div>
                <div class="card-body stack-sm">
                  <div class="row-actions">
                    <a class="btn btn--primary btn--sm" href="<?= View::e(Router::url($config, 'content', ['page' => $card['path']])) ?>">ویرایش متن‌ها</a>
                    <?php if ($card['path'] === 'src/chrome.js'): ?>
                      <a class="btn btn--secondary btn--sm" href="<?= View::e($globalUrl) ?>">تماس و منو</a>
                    <?php endif; ?>
                  </div>
                </div>
              </article>
            <?php endforeach; ?>
          </div>

          <?php if ($brokenMarkers !== []): ?>
            <div class="alert alert--warning" role="status">
              <div>
                <strong>بررسی مارکرهای فنی فایل‌ها:</strong>
                <?php foreach ($brokenMarkers as $bm): ?>
                  <span class="badge badge--warn mono"><?= View::e($bm['file'] . ':' . $bm['region']) ?></span>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endif; ?>
        </div>
      </details>
    </section>

  <?php elseif ($activeTab === 'search'): ?>
    <section class="card">
      <div class="card-head">
        <h2 class="card-title">جستجو و جایگزینی سراسری در همهٔ صفحات</h2>
      </div>
      <div class="card-body stack-md">
        <form method="get" action="<?= View::e($contentUrl) ?>" class="form-grid form-grid--2">
          <input type="hidden" name="p" value="content">
          <input type="hidden" name="tab" value="search">
          <div class="field">
            <label for="sr-query">متن مورد جستجو</label>
            <input class="input" id="sr-query" name="q" type="search" value="<?= View::e($searchQuery) ?>" placeholder="مثلاً: نوین درب تهران یا شبانه‌روزی" required>
          </div>
          <div class="field">
            <label for="sr-file">محدود به صفحه (اختیاری)</label>
            <select class="select" id="sr-file" name="file">
              <option value="">همهٔ صفحات و فایل‌ها</option>
              <?php foreach ($editableTargets as $tPath): ?>
                <option value="<?= View::e($tPath) ?>"<?= $searchFile === $tPath ? ' selected' : '' ?>><?= View::e($tPath) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field field--full row-actions">
            <label class="checkbox-row">
              <input type="checkbox" name="case" value="1"<?= $caseSensitive ? ' checked' : '' ?>>
              <span>تطابق دقیق حروف بزرگ و کوچک (انگلیسی)</span>
            </label>
            <button type="submit" class="btn btn--primary">جستجو</button>
          </div>
        </form>

        <?php if ($searchQuery !== ''): ?>
          <hr class="sep-line">
          <?php if ($searchResults === []): ?>
            <div class="empty-state">عبارت «<?= View::e($searchQuery) ?>» یافت نشد.</div>
          <?php else: ?>
            <form method="post" action="<?= View::e($contentUrl) ?>" class="stack-md" id="global-sr-form">
              <?= Csrf::field() ?>
              <input type="hidden" name="action" value="search_replace">
              <input type="hidden" name="find" value="<?= View::e($searchQuery) ?>">
              <input type="hidden" name="file_filter" value="<?= View::e($searchFile) ?>">
              <?php if ($caseSensitive): ?><input type="hidden" name="case" value="1"><?php endif; ?>

              <div class="form-grid form-grid--2">
                <div class="field">
                  <label for="sr-replace">متن جایگزین</label>
                  <input class="input" id="sr-replace" name="replace" type="text" required placeholder="متن جدید را وارد کنید...">
                </div>
                <div class="field">
                  <label>اعمال تغییرات</label>
                  <div class="row-actions">
                    <span class="badge badge--info"><?= View::faNum(count($searchResults)) ?> مورد یافت شد</span>
                    <button type="submit" class="btn btn--primary">ذخیرهٔ جایگزینی‌های انتخاب‌شده</button>
                  </div>
                </div>
              </div>

              <div class="table-wrap">
                <table class="data-table" id="sr-results-table">
                  <thead>
                    <tr>
                      <th><input type="checkbox" data-select-all="#sr-results-table" checked aria-label="انتخاب همه"></th>
                      <th>صفحه / بخش</th>
                      <th>عنوان متن</th>
                      <th>متن فعلی</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($searchResults as $mr): ?>
                      <?php $compound = $mr['page_path'] . '|' . $mr['slot_id']; ?>
                      <tr>
                        <td><input type="checkbox" name="selected[]" value="<?= View::e($compound) ?>" data-bulk-row checked></td>
                        <td>
                          <strong><?= View::e($mr['page_label']) ?></strong>
                          <div class="text-sm text-muted"><?= View::e($mr['section_label']) ?></div>
                        </td>
                        <td class="text-sm"><?= View::e($mr['label']) ?></td>
                        <td><div class="text-sm" dir="<?= View::e(str_contains($mr['page_path'], 'en/') ? 'ltr' : 'auto') ?>"><?= View::e($mr['value']) ?></div></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </section>

  <?php elseif ($activeTab === 'history'): ?>
    <section class="card">
      <div class="card-head">
        <h2 class="card-title">تاریخچهٔ انتشار و بازگشت</h2>
      </div>
      <?php if ($publishHistory === []): ?>
        <div class="empty-state">هنوز انتشاری ثبت نشده است.</div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>شناسه</th>
                <th>فایل‌ها</th>
                <th>کاربر</th>
                <th>زمان</th>
                <th>بازگردانی</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($publishHistory as $row): ?>
                <?php $snapId = !empty($row['snapshot_id']) ? (string) $row['snapshot_id'] : basename((string) ($row['snapshot_path'] ?? '')); ?>
                <tr>
                  <td class="mono text-sm"><?= View::e($snapId) ?></td>
                  <td class="mono text-sm"><?= View::e(implode('، ', (array) ($row['files'] ?? []))) ?></td>
                  <td><?= View::e($row['username']) ?></td>
                  <td><?= View::e(JalaliDate::formatDateTime($row['created_at'], $timezone, false)) ?></td>
                  <td>
                    <?php if ($snapId !== ''): ?>
                      <form method="post" action="<?= View::e($contentUrl) ?>" class="inline-form">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="rollback_snapshot">
                        <input type="hidden" name="snapshot_id" value="<?= View::e($snapId) ?>">
                        <button type="submit" class="btn btn--sm btn--secondary" data-confirm="آیا فایل‌های این نسخه بازگردانی شوند؟">بازگردانی</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>

<?php else: ?>
  <?php
  /** @var string $pagePath */
  /** @var bool $isHtml */
  /** @var bool $isDetailLocked */
  /** @var array<string, mixed> $scan */
  /** @var array<string, mixed>|null $pageMeta */
  /** @var array<int, array<string, mixed>> $repeatableGroups */
  /** @var array<string, mixed> $buildPreview */
  /** @var array<int, array<string, mixed>> $diffLines */
  /** @var array<string, mixed> $roundTrip */
  /** @var array<int, string> $editableTargets */
  /** @var array<int, array<string, mixed>> $mediaItems */
  /** @var string $baseUrl */

  $linkPresets = $linkPresets ?? [];
  $slots = $scan['slots'] ?? [];
  $sections = $scan['sections'] ?? [];
  $editableSlots = array_values(array_filter($slots, static fn (array $s): bool => empty($s['readonly']) && ($s['section_key'] ?? '') !== 'head'));
  $lockedSlots = array_values(array_filter($slots, static fn (array $s): bool => !empty($s['readonly'])));
  $pendingCount = count(array_filter($slots, static fn (array $s): bool => !empty($s['has_draft'])));
  $headMeta = $scan['head_meta'] ?? [];
  $previewFrameUrl = Router::url($config, 'content', ['action' => 'preview_iframe', 'page' => $pagePath]);
  $hasPendingDiff = !empty($buildPreview['has_changes']);
  $isVisualMode = $isHtml && $activeTab === 'slots';

  $mTitle = (string) ($pageMeta['title'] ?? ($headMeta['title'] ?? ''));
  $mDesc = (string) ($pageMeta['description'] ?? ($headMeta['description'] ?? ''));
  $mOgTitle = (string) ($pageMeta['og_title'] ?? ($headMeta['og:title'] ?? ''));
  $mOgDesc = (string) ($pageMeta['og_description'] ?? ($headMeta['og:description'] ?? ''));
  $mOgImg = (string) ($pageMeta['og_image'] ?? ($headMeta['og:image'] ?? ''));
  $mOgImgAlt = (string) ($pageMeta['og_image_alt'] ?? ($headMeta['og:image:alt'] ?? ''));
  $mTwTitle = (string) ($pageMeta['twitter_title'] ?? ($headMeta['twitter:title'] ?? ''));
  $mTwDesc = (string) ($pageMeta['twitter_description'] ?? ($headMeta['twitter:description'] ?? ''));
  $mRobots = (string) ($pageMeta['robots'] ?? ($headMeta['robots'] ?? ($pagePath === '404.html' ? 'noindex,follow' : 'index,follow')));
  $serpSuffix = match (true) {
      $pagePath === 'index.html' => '',
      $pagePath === 'en/index.html' => 'en/',
      default => (string) preg_replace('/\.html$/', '', $pagePath),
  };
  ?>

  <?php if ($isVisualMode): ?>
    <div class="ndt-canvas-shell ndt-visual-shell">
      <header class="editor-top-bar">
        <div class="editor-top-start">
          <a class="btn btn--sm btn--secondary" href="<?= View::e($contentUrl) ?>">← صفحات</a>
          <select class="select select--toolbar" id="page-quick-switch" aria-label="انتخاب صفحه برای ویرایش" data-base-content-url="<?= View::e($contentUrl) ?>">
            <?php foreach ($editableTargets as $tPath): ?>
              <option value="<?= View::e($tPath) ?>"<?= $tPath === $pagePath ? ' selected' : '' ?>><?= View::e($tPath) ?></option>
            <?php endforeach; ?>
          </select>
          <span class="badge <?= ($pendingCount > 0 || $hasPendingDiff) ? 'badge--warn' : 'badge--ok' ?>" data-content-dirty>
            <?= ($pendingCount > 0 || $hasPendingDiff) ? 'تغییرات ذخیره‌شده آمادهٔ انتشار' : 'بدون تغییر' ?>
          </span>
          <span class="text-sm text-muted" data-content-autosave-status></span>
        </div>

        <div class="editor-top-end">
          <button type="button" class="btn btn--sm btn--secondary is-active" data-preview-viewport="desktop">دسکتاپ</button>
          <button type="button" class="btn btn--sm btn--secondary" data-preview-viewport="mobile">موبایل</button>
          <button type="button" class="btn btn--sm btn--secondary" id="open-page-seo-btn">تنظیمات سئو</button>
          <?php if ($repeatableGroups !== []): ?>
            <a class="btn btn--sm btn--secondary" href="<?= View::e(Router::url($config, 'content', ['page' => $pagePath, 'tab' => 'structure'])) ?>" data-flush-before-nav>آیتم‌های تکراری</a>
          <?php endif; ?>
          <button type="button" class="btn btn--sm btn--secondary" id="toggle-slot-list-btn" aria-pressed="false">فهرست متون</button>
          <button type="submit" form="content-slots-form" class="btn btn--sm btn--secondary" title="ذخیره (Ctrl+S)">ذخیره</button>
          <a class="btn btn--sm btn--primary" href="<?= View::e($publishUrl) ?>" data-flush-before-nav>انتشار روی سایت</a>
        </div>
      </header>

      <div class="ndt-visual-hint-bar" role="note">
        <span>روی هر متن، متن سبز، لینک یا تصویر داخل صفحه کلیک کنید تا همان‌جا ویرایش شود؛ تغییر به صورت خودکار ذخیره می‌شود.</span>
      </div>

      <?php if (!empty($scan['is_starter_stub'])): ?>
        <div class="alert alert--warning m-sm" role="status">
          <span>فایل <span class="mono">index.html</span> در این محیط استاب Vite است. روی سرور اصلی سایت، صفحهٔ کامل نمایش داده می‌شود.</span>
        </div>
      <?php endif; ?>

      <!-- Live Full-UI Interactive Page Frame -->
      <div class="ndt-visual-stage" id="ndt-visual-stage">
        <div class="preview-frame-wrap ndt-visual-frame-wrap" id="preview-frame-wrap">
          <iframe
            id="content-live-iframe"
            title="ویرایشگر دیداری صفحه"
            src="<?= View::e($previewFrameUrl) ?>"
          ></iframe>
        </div>
      </div>

      <!-- List Fallback View (Hidden by default; synced live with visual clicks) -->
      <div class="ndt-visual-list-wrap" id="content-list-fallback" hidden>
        <div class="ndt-visual-list-inner">
          <div class="card card--tint mb-md">
            <div class="card-body row-actions">
              <input type="search" class="input" id="slot-local-search" placeholder="جستجو در متون، لینک‌ها و تصاویر صفحه...">
              <select class="select select--toolbar" id="slot-type-filter">
                <option value="">همهٔ موارد</option>
                <option value="text">متن و تیتر</option>
                <option value="url">لینک (href)</option>
                <option value="image">تصویر</option>
                <option value="draft">تغییریافته‌ها</option>
              </select>
            </div>
          </div>

          <form
            method="post"
            action="<?= View::e($contentUrl) ?>"
            id="content-slots-form"
            class="stack-md"
            data-page-path="<?= View::e($pagePath) ?>"
            data-autosave-url="<?= View::e($contentUrl) ?>"
            data-csrf="<?= View::e($csrfToken) ?>"
          >
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save_slots">
            <input type="hidden" name="page" value="<?= View::e($pagePath) ?>">

            <?php foreach ($editableSlots as $idx => $slot): ?>
              <?php
              $sid = (string) $slot['slot_id'];
              $val = (string) ($slot['draft_value'] ?? $slot['value']);
              $origVal = (string) $slot['value'];
              $isDirtySlot = !empty($slot['has_draft']);
              $sType = (string) ($slot['type'] ?? 'text');
              $sDir = (string) ($slot['dir'] ?? 'rtl');
              $sLang = (string) ($slot['lang'] ?? 'fa');
              $inputId = 'slot-input-' . $idx;
              $tokenVal = (string) ($slot['token_value'] ?? '');
              ?>
              <article
                class="card slot-card<?= $isDirtySlot ? ' is-dirty-slot' : '' ?>"
                data-slot-card
                data-section="<?= View::e($slot['section_key']) ?>"
                data-slot-type="<?= View::e($sType === 'textarea' ? 'text' : $sType) ?>"
                data-is-draft="<?= $isDirtySlot ? '1' : '0' ?>"
              >
                <div class="slot-card-head">
                  <div class="row-actions">
                    <strong class="text-sm"><?= View::e($slot['label']) ?></strong>
                    <span class="badge badge--neutral"><?= View::e($slot['section_label']) ?></span>
                  </div>
                  <div class="slot-tools">
                    <?php if ($sLang === 'fa' && ($sType === 'text' || $sType === 'textarea')): ?>
                      <button type="button" class="btn btn--sm btn--secondary" data-insert-zwnj="#<?= View::e($inputId) ?>">نیم‌فاصله</button>
                      <button type="button" class="btn btn--sm btn--secondary" data-normalize-fa="#<?= View::e($inputId) ?>">اصلاح ی/ک</button>
                    <?php endif; ?>
                    <button type="button" class="btn btn--sm btn--secondary" data-revert-slot="<?= View::e($sid) ?>" data-target-input="#<?= View::e($inputId) ?>" data-original-val="<?= View::e($origVal) ?>">بازگشت به اصل</button>
                  </div>
                </div>
                <div class="card-body stack-sm">
                  <?php if ($sType === 'image'): ?>
                    <div class="media-input-row">
                      <input
                        class="input mono"
                        id="<?= View::e($inputId) ?>"
                        data-slot-input="<?= View::e($sid) ?>"
                        data-orig-val="<?= View::e($origVal) ?>"
                        data-slot-label="<?= View::e((string) $slot['label']) ?>"
                        data-slot-tag="<?= View::e((string) ($slot['tag'] ?? '')) ?>"
                        data-slot-attr="<?= View::e((string) ($slot['attr'] ?? '')) ?>"
                        data-slot-dir="<?= View::e($sDir) ?>"
                        data-slot-lang="<?= View::e($sLang) ?>"
                        name="slots[<?= View::e($sid) ?>]"
                        type="text"
                        dir="ltr"
                        value="<?= View::e($val) ?>"
                      >
                      <button
                        type="button"
                        class="btn btn--secondary"
                        data-content-media-open="<?= View::e($inputId) ?>"
                        data-media-prefix="<?= View::e(str_starts_with($pagePath, 'en/') ? '../assets/projects-images/' : 'assets/projects-images/') ?>"
                      >انتخاب تصویر</button>
                    </div>
                  <?php elseif ($sType === 'textarea' || mb_strlen($val, 'UTF-8') > 85): ?>
                    <textarea
                      class="textarea textarea--compact"
                      id="<?= View::e($inputId) ?>"
                      data-slot-input="<?= View::e($sid) ?>"
                      data-orig-val="<?= View::e($origVal) ?>"
                      data-slot-label="<?= View::e((string) $slot['label']) ?>"
                      data-slot-tag="<?= View::e((string) ($slot['tag'] ?? '')) ?>"
                      data-slot-attr="<?= View::e((string) ($slot['attr'] ?? '')) ?>"
                      data-slot-dir="<?= View::e($sDir) ?>"
                      data-slot-lang="<?= View::e($sLang) ?>"
                      name="slots[<?= View::e($sid) ?>]"
                      dir="<?= View::e($sDir) ?>"
                      rows="3"
                    ><?= View::e($val) ?></textarea>
                  <?php else: ?>
                    <input
                      class="input"
                      id="<?= View::e($inputId) ?>"
                      data-slot-input="<?= View::e($sid) ?>"
                      data-orig-val="<?= View::e($origVal) ?>"
                      data-slot-label="<?= View::e((string) $slot['label']) ?>"
                      data-slot-tag="<?= View::e((string) ($slot['tag'] ?? '')) ?>"
                      data-slot-attr="<?= View::e((string) ($slot['attr'] ?? '')) ?>"
                      data-slot-dir="<?= View::e($sDir) ?>"
                      data-slot-lang="<?= View::e($sLang) ?>"
                      name="slots[<?= View::e($sid) ?>]"
                      type="text"
                      dir="<?= View::e($sType === 'url' ? 'ltr' : $sDir) ?>"
                      value="<?= View::e($val) ?>"
                    >
                  <?php endif; ?>
                  <?php if ($tokenVal !== ''): ?>
                    <input type="hidden" name="tokens[<?= View::e($sid) ?>]" value="<?= View::e($tokenVal) ?>">
                  <?php endif; ?>
                </div>
              </article>
            <?php endforeach; ?>
          </form>
        </div>
      </div>

      <!-- Page SEO Quick Modal -->
      <dialog id="page-seo-modal" class="admin-modal admin-modal--wide" aria-labelledby="page-seo-modal-title">
        <div class="modal-inner">
          <div class="card-head">
            <h2 id="page-seo-modal-title" class="card-title">تنظیمات سئو و عنوان گوگل (<?= View::e($pagePath) ?>)</h2>
            <button type="button" class="btn btn--sm btn--secondary" data-close-page-seo>بستن</button>
          </div>
          <form method="post" action="<?= View::e($contentUrl) ?>" class="form-grid" id="page-seo-form">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save_page_meta">
            <input type="hidden" name="page" value="<?= View::e($pagePath) ?>">

            <div class="serp-preview-box" dir="<?= $pagePath === 'en/index.html' ? 'ltr' : 'rtl' ?>">
              <div class="serp-url mono"><?= View::e(rtrim($baseUrl, '/') . '/' . $serpSuffix) ?></div>
              <div class="serp-title" id="serp-live-title"><?= View::e($mTitle) ?></div>
              <div class="serp-desc" id="serp-live-desc"><?= View::e($mDesc) ?></div>
            </div>

            <div class="field">
              <div class="label-with-counter">
                <label for="pm-title">عنوان صفحه در گوگل (&lt;title&gt;)</label>
                <span class="char-counter" data-counter-for="pm-title" data-ideal-min="25" data-ideal-max="60"></span>
              </div>
              <input class="input" id="pm-title" name="meta[title]" type="text" value="<?= View::e($mTitle) ?>" required>
            </div>

            <div class="field">
              <div class="label-with-counter">
                <label for="pm-desc">توضیحات سئو (Meta Description)</label>
                <span class="char-counter" data-counter-for="pm-desc" data-ideal-min="110" data-ideal-max="160"></span>
              </div>
              <textarea class="textarea textarea--compact" id="pm-desc" name="meta[description]" rows="3"><?= View::e($mDesc) ?></textarea>
            </div>

            <details class="adv-accordion">
              <summary>تنظیمات تکمیلی اشتراک‌گذاری (OpenGraph / Robots)</summary>
              <div class="adv-accordion-body">
                <div class="field">
                  <label for="pm-robots">دستور ربات‌ها (Robots)</label>
                  <select class="select" id="pm-robots" name="meta[robots]">
                    <option value="index,follow"<?= $mRobots === 'index,follow' ? ' selected' : '' ?>>index,follow (عادی)</option>
                    <option value="noindex,follow"<?= str_contains($mRobots, 'noindex') ? ' selected' : '' ?>>noindex,follow</option>
                  </select>
                </div>
                <div class="field">
                  <label for="pm-og-title">عنوان OpenGraph</label>
                  <input class="input" id="pm-og-title" name="meta[og_title]" type="text" value="<?= View::e($mOgTitle) ?>">
                </div>
                <div class="field">
                  <label for="pm-og-desc">توضیح OpenGraph</label>
                  <textarea class="textarea textarea--compact" id="pm-og-desc" name="meta[og_description]" rows="2"><?= View::e($mOgDesc) ?></textarea>
                </div>
                <div class="field">
                  <label for="pm-og-img">تصویر اشتراک‌گذاری (og:image)</label>
                  <div class="media-input-row">
                    <input class="input mono" id="pm-og-img" name="meta[og_image]" type="text" dir="ltr" value="<?= View::e($mOgImg) ?>">
                    <button type="button" class="btn btn--secondary" data-content-media-open="pm-og-img" data-media-prefix="<?= View::e(rtrim($baseUrl, '/') . '/assets/projects-images/') ?>">انتخاب</button>
                  </div>
                </div>
                <div class="field">
                  <label for="pm-og-alt">متن جایگزین تصویر OG</label>
                  <input class="input" id="pm-og-alt" name="meta[og_image_alt]" type="text" value="<?= View::e($mOgImgAlt) ?>">
                </div>
                <div class="field">
                  <label for="pm-tw-title">عنوان توییتر</label>
                  <input class="input" id="pm-tw-title" name="meta[twitter_title]" type="text" value="<?= View::e($mTwTitle) ?>">
                </div>
                <div class="field">
                  <label for="pm-tw-desc">توضیح توییتر</label>
                  <textarea class="textarea textarea--compact" id="pm-tw-desc" name="meta[twitter_description]" rows="2"><?= View::e($mTwDesc) ?></textarea>
                </div>
              </div>
            </details>

            <div class="modal-actions">
              <button type="button" class="btn btn--secondary" data-close-page-seo>بستن</button>
              <button type="submit" class="btn btn--primary" id="save-page-seo-modal-btn">ذخیرهٔ تنظیمات سئو</button>
            </div>
          </form>
        </div>
      </dialog>
    </div>

    <!-- Floating Click-to-Edit Popover (kept outside overflow-hidden shell so fixed positioning stays sharp) -->
    <div class="ndt-visual-popover" id="visual-slot-popover" hidden role="dialog" aria-labelledby="vsp-label">
      <div class="ndt-vsp-head">
        <div class="ndt-vsp-title-wrap">
          <span class="ndt-vsp-kind" id="vsp-kind">ویرایشگر</span>
          <strong class="text-sm" id="vsp-label">ویرایش متن</strong>
        </div>
        <button type="button" class="ndt-blk-btn" id="vsp-close-btn" title="بستن (Esc)">×</button>
      </div>

      <div id="vsp-edit-box" class="ndt-vsp-body">
        <div id="vsp-text-group" class="ndt-vsp-group">
          <label class="ndt-vsp-field-label" id="vsp-text-label" for="vsp-input">متن نمایش‌داده‌شده</label>
          <input class="input" id="vsp-input" type="text" dir="auto">
          <textarea class="textarea textarea--compact" id="vsp-textarea" rows="4" dir="auto" hidden></textarea>
          <p class="ndt-vsp-color-note" id="vsp-em-note" hidden>این عبارت به‌صورت رنگی (سبز تأکیدی سایت) نمایش داده می‌شود.</p>
          <div class="ndt-vsp-inline-tools" id="vsp-fa-tools">
            <button type="button" class="btn btn--sm btn--secondary" id="vsp-zwnj-btn" title="درج نیم‌فاصله">نیم‌فاصله</button>
            <button type="button" class="btn btn--sm btn--secondary" id="vsp-norm-btn" title="اصلاح ی/ک فارسی">ی/ک</button>
          </div>
        </div>

        <div id="vsp-href-group" class="ndt-vsp-group" hidden>
          <label class="ndt-vsp-field-label" for="vsp-href-presets">مقصد لینک (صفحه یا نشانی)</label>
          <select class="select" id="vsp-href-presets" aria-label="انتخاب سریع صفحه مقصد">
            <option value="">انتخاب سریع صفحه...</option>
            <?php foreach ($linkPresets as $lp): ?>
              <option value="<?= View::e((string) $lp['href']) ?>"><?= View::e((string) $lp['label']) ?></option>
            <?php endforeach; ?>
            <option value="__custom__">نشانی دلخواه...</option>
          </select>
          <input class="input mono" id="vsp-href-input" type="text" dir="ltr" placeholder="./products یا #contact">
        </div>

        <div id="vsp-image-group" class="ndt-vsp-group" hidden>
          <div class="ndt-vsp-img-preview-row">
            <img id="vsp-img-thumb" class="ndt-vsp-img-thumb" src="" alt="" hidden>
            <button
              type="button"
              class="btn btn--sm btn--secondary"
              id="vsp-pick-img-btn"
              data-content-media-open="vsp-img-src"
              data-media-prefix="<?= View::e(str_starts_with($pagePath, 'en/') ? '../assets/projects-images/' : 'assets/projects-images/') ?>"
            >انتخاب تصویر از کتابخانه</button>
          </div>
          <label class="ndt-vsp-field-label" for="vsp-img-src">مسیر تصویر (src)</label>
          <input class="input mono" id="vsp-img-src" type="text" dir="ltr">
          <div id="vsp-img-alt-wrap" class="ndt-vsp-group">
            <label class="ndt-vsp-field-label" for="vsp-img-alt">متن جایگزین تصویر (alt)</label>
            <input class="input" id="vsp-img-alt" type="text" dir="auto">
          </div>
        </div>

        <div id="vsp-struct-hint" class="ndt-vsp-struct-hint" hidden>
          <span id="vsp-struct-title" class="text-sm"></span>
          <a
            id="vsp-struct-link"
            class="btn btn--sm btn--secondary"
            href="<?= View::e(Router::url($config, 'content', ['page' => $pagePath, 'tab' => 'structure'])) ?>"
            data-flush-before-nav
          >افزودن / حذف آیتم ↗</a>
        </div>

        <div class="ndt-vsp-actions">
          <button type="button" class="btn btn--sm btn--secondary" id="vsp-revert-btn" title="بازگردانی به مقدار اصلی سایت">بازگردانی</button>
          <button type="button" class="btn btn--sm btn--primary" id="vsp-done-btn">تأیید</button>
        </div>
      </div>

      <div id="vsp-locked-box" class="ndt-vsp-body" hidden>
        <p class="text-sm text-muted m-0" id="vsp-locked-reason">این بخش از ماژول اختصاصی مدیریت می‌شود.</p>
        <div class="ndt-vsp-actions">
          <a class="btn btn--sm btn--primary" id="vsp-owner-link" href="<?= View::e($productsUrl) ?>">ویرایش در بخش مربوطه ↗</a>
        </div>
      </div>
    </div>

  <?php else: ?>
    <!-- Standard Shell for JS Config Files, Dedicated SEO Tab, Structure Tab, or Diff Tab -->
    <div class="page-header">
      <div>
        <div class="row-actions">
          <a class="btn btn--sm btn--secondary" href="<?= View::e($contentUrl) ?>">→ بازگشت به صفحات</a>
          <span class="mono badge badge--neutral"><?= View::e($pagePath) ?></span>
          <?php if ($pendingCount > 0 || $hasPendingDiff): ?>
            <span class="badge badge--warn">دارای تغییرات منتشرنشده</span>
          <?php else: ?>
            <span class="badge badge--ok">هماهنگ با سایت</span>
          <?php endif; ?>
        </div>
        <h1 class="page-title mt-xs">ویرایش: <?= View::e($pagePath) ?></h1>
      </div>

      <div class="page-actions">
        <select class="select select--toolbar" id="page-quick-switch" aria-label="تغییر صفحهٔ در حال ویرایش" data-base-content-url="<?= View::e($contentUrl) ?>">
          <?php foreach ($editableTargets as $tPath): ?>
            <option value="<?= View::e($tPath) ?>"<?= $tPath === $pagePath ? ' selected' : '' ?>><?= View::e($tPath) ?></option>
          <?php endforeach; ?>
        </select>
        <a class="btn btn--primary" href="<?= View::e($publishUrl) ?>" data-flush-before-nav>انتشار روی سایت</a>
      </div>
    </div>

    <div class="tabs" role="tablist" aria-label="حالت‌های ویرایش صفحه">
      <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'content', ['page' => $pagePath, 'tab' => 'slots'])) ?>" aria-selected="<?= $activeTab === 'slots' ? 'true' : 'false' ?>">
        <?= $isHtml ? 'ویرایش دیداری صفحه' : 'متن‌ها و پیام‌ها' ?>
      </a>
      <?php if ($isHtml): ?>
        <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'content', ['page' => $pagePath, 'tab' => 'seo'])) ?>" aria-selected="<?= $activeTab === 'seo' ? 'true' : 'false' ?>">
          سئو و عنوان گوگل
        </a>
      <?php endif; ?>
      <?php if ($repeatableGroups !== []): ?>
        <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'content', ['page' => $pagePath, 'tab' => 'structure'])) ?>" aria-selected="<?= $activeTab === 'structure' ? 'true' : 'false' ?>">
          آیتم‌های تکراری
        </a>
      <?php endif; ?>
      <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'content', ['page' => $pagePath, 'tab' => 'diff'])) ?>" aria-selected="<?= $activeTab === 'diff' ? 'true' : 'false' ?>">
        بررسی تغییرات <?= $hasPendingDiff ? '•' : '' ?>
      </a>
    </div>

    <?php if ($activeTab === 'slots'): ?>
      <!-- JS Config File List Editor -->
      <div class="content-workspace">
        <aside class="card content-nav-col">
          <div class="card-head">
            <h2 class="card-title">بخش‌ها و فیلتر</h2>
          </div>
          <div class="card-body stack-sm">
            <div class="field">
              <label for="slot-local-search">جستجو در رشته‌ها</label>
              <input type="search" class="input" id="slot-local-search" placeholder="جستجو...">
            </div>
            <div class="section-filter-list" id="section-filter-list">
              <button type="button" class="section-pill is-active" data-section-filter="">همهٔ بخش‌ها</button>
              <?php foreach ($sections as $secKey => $secLabel): ?>
                <button type="button" class="section-pill" data-section-filter="<?= View::e($secKey) ?>"><?= View::e($secLabel) ?></button>
              <?php endforeach; ?>
            </div>
          </div>
        </aside>

        <div class="content-editor-col">
          <form
            method="post"
            action="<?= View::e($contentUrl) ?>"
            id="content-slots-form"
            class="stack-md"
            data-page-path="<?= View::e($pagePath) ?>"
            data-autosave-url="<?= View::e($contentUrl) ?>"
            data-csrf="<?= View::e($csrfToken) ?>"
          >
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save_slots">
            <input type="hidden" name="page" value="<?= View::e($pagePath) ?>">

            <?php if ($editableSlots === []): ?>
              <div class="card"><div class="empty-state">مورد قابل ویرایشی در این فایل یافت نشد.</div></div>
            <?php else: ?>
              <?php foreach ($editableSlots as $idx => $slot): ?>
                <?php
                $sid = (string) $slot['slot_id'];
                $val = (string) ($slot['draft_value'] ?? $slot['value']);
                $origVal = (string) $slot['value'];
                $isDirtySlot = !empty($slot['has_draft']);
                $sType = (string) ($slot['type'] ?? 'text');
                $sDir = (string) ($slot['dir'] ?? 'rtl');
                $sLang = (string) ($slot['lang'] ?? 'fa');
                $inputId = 'slot-input-' . $idx;
                $tokenVal = (string) ($slot['token_value'] ?? '');
                ?>
                <article
                  class="card slot-card<?= $isDirtySlot ? ' is-dirty-slot' : '' ?>"
                  data-slot-card
                  data-section="<?= View::e($slot['section_key']) ?>"
                  data-slot-type="<?= View::e($sType === 'textarea' ? 'text' : $sType) ?>"
                  data-is-draft="<?= $isDirtySlot ? '1' : '0' ?>"
                >
                  <div class="slot-card-head">
                    <div class="row-actions">
                      <strong class="text-sm"><?= View::e($slot['label']) ?></strong>
                      <span class="badge badge--neutral"><?= View::e($slot['section_label']) ?></span>
                    </div>
                    <div class="slot-tools">
                      <?php if ($sLang === 'fa' && ($sType === 'text' || $sType === 'textarea')): ?>
                        <button type="button" class="btn btn--sm btn--secondary" data-insert-zwnj="#<?= View::e($inputId) ?>">نیم‌فاصله</button>
                        <button type="button" class="btn btn--sm btn--secondary" data-normalize-fa="#<?= View::e($inputId) ?>">اصلاح ی/ک</button>
                      <?php endif; ?>
                      <?php if ($isDirtySlot): ?>
                        <button type="button" class="btn btn--sm btn--secondary" data-revert-slot="<?= View::e($sid) ?>" data-target-input="#<?= View::e($inputId) ?>" data-original-val="<?= View::e($origVal) ?>">بازگشت به اصل</button>
                      <?php endif; ?>
                    </div>
                  </div>
                  <div class="card-body stack-sm">
                    <?php if ($sType === 'image'): ?>
                      <div class="media-input-row">
                        <input class="input mono" id="<?= View::e($inputId) ?>" data-slot-input="<?= View::e($sid) ?>" name="slots[<?= View::e($sid) ?>]" type="text" dir="ltr" value="<?= View::e($val) ?>">
                        <button type="button" class="btn btn--secondary" data-content-media-open="<?= View::e($inputId) ?>" data-media-prefix="assets/projects-images/">انتخاب تصویر</button>
                      </div>
                    <?php elseif ($sType === 'textarea' || mb_strlen($val, 'UTF-8') > 85): ?>
                      <textarea class="textarea textarea--compact" id="<?= View::e($inputId) ?>" data-slot-input="<?= View::e($sid) ?>" name="slots[<?= View::e($sid) ?>]" dir="<?= View::e($sDir) ?>" rows="3"><?= View::e($val) ?></textarea>
                    <?php else: ?>
                      <input class="input" id="<?= View::e($inputId) ?>" data-slot-input="<?= View::e($sid) ?>" name="slots[<?= View::e($sid) ?>]" type="text" dir="<?= View::e($sType === 'url' ? 'ltr' : $sDir) ?>" value="<?= View::e($val) ?>">
                    <?php endif; ?>
                    <?php if ($tokenVal !== ''): ?>
                      <input type="hidden" name="tokens[<?= View::e($sid) ?>]" value="<?= View::e($tokenVal) ?>">
                    <?php endif; ?>
                  </div>
                </article>
              <?php endforeach; ?>

              <div class="sticky-save-bar">
                <div class="sticky-save-info">
                  <span data-content-dirty>آمادهٔ ویرایش (Ctrl+S برای ذخیره)</span>
                  <span class="text-muted" data-content-autosave-status></span>
                </div>
                <div class="row-actions">
                  <button type="submit" class="btn btn--primary">ذخیرهٔ پیش‌نویس</button>
                </div>
              </div>
            <?php endif; ?>
          </form>
        </div>
      </div>

    <?php elseif ($activeTab === 'seo' && $isHtml): ?>
      <div class="grid-2">
        <section class="card">
          <div class="card-head">
            <h2 class="card-title">تنظیمات سئو و عنوان گوگل</h2>
          </div>
          <div class="card-body">
            <form method="post" action="<?= View::e($contentUrl) ?>" class="form-grid" id="page-seo-form">
              <?= Csrf::field() ?>
              <input type="hidden" name="action" value="save_page_meta">
              <input type="hidden" name="page" value="<?= View::e($pagePath) ?>">

              <div class="field">
                <div class="label-with-counter">
                  <label for="pm-title">عنوان صفحه در گوگل (&lt;title&gt;)</label>
                  <span class="char-counter" data-counter-for="pm-title" data-ideal-min="25" data-ideal-max="60"></span>
                </div>
                <input class="input" id="pm-title" name="meta[title]" type="text" value="<?= View::e($mTitle) ?>" required>
              </div>

              <div class="field">
                <div class="label-with-counter">
                  <label for="pm-desc">توضیحات متا (Meta Description)</label>
                  <span class="char-counter" data-counter-for="pm-desc" data-ideal-min="110" data-ideal-max="160"></span>
                </div>
                <textarea class="textarea textarea--compact" id="pm-desc" name="meta[description]" rows="3"><?= View::e($mDesc) ?></textarea>
              </div>

              <details class="adv-accordion">
                <summary>تنظیمات تکمیلی OpenGraph و Robots</summary>
                <div class="adv-accordion-body">
                  <div class="field">
                    <label for="pm-robots">دستور ربات‌ها (Robots)</label>
                    <select class="select" id="pm-robots" name="meta[robots]">
                      <option value="index,follow"<?= $mRobots === 'index,follow' ? ' selected' : '' ?>>index,follow (عادی)</option>
                      <option value="noindex,follow"<?= str_contains($mRobots, 'noindex') ? ' selected' : '' ?>>noindex,follow</option>
                    </select>
                  </div>
                  <div class="field">
                    <label for="pm-og-title">عنوان OpenGraph</label>
                    <input class="input" id="pm-og-title" name="meta[og_title]" type="text" value="<?= View::e($mOgTitle) ?>">
                  </div>
                  <div class="field">
                    <label for="pm-og-desc">توضیح OpenGraph</label>
                    <textarea class="textarea textarea--compact" id="pm-og-desc" name="meta[og_description]" rows="2"><?= View::e($mOgDesc) ?></textarea>
                  </div>
                  <div class="field">
                    <label for="pm-og-img">تصویر اشتراک‌گذاری (og:image)</label>
                    <div class="media-input-row">
                      <input class="input mono" id="pm-og-img" name="meta[og_image]" type="text" dir="ltr" value="<?= View::e($mOgImg) ?>">
                      <button type="button" class="btn btn--secondary" data-content-media-open="pm-og-img" data-media-prefix="<?= View::e(rtrim($baseUrl, '/') . '/assets/projects-images/') ?>">انتخاب</button>
                    </div>
                  </div>
                  <div class="field">
                    <label for="pm-og-alt">متن جایگزین تصویر (og:image:alt)</label>
                    <input class="input" id="pm-og-alt" name="meta[og_image_alt]" type="text" value="<?= View::e($mOgImgAlt) ?>">
                  </div>
                  <div class="field">
                    <label for="pm-tw-title">عنوان توییتر</label>
                    <input class="input" id="pm-tw-title" name="meta[twitter_title]" type="text" value="<?= View::e($mTwTitle) ?>">
                  </div>
                  <div class="field">
                    <label for="pm-tw-desc">توضیح توییتر</label>
                    <textarea class="textarea textarea--compact" id="pm-tw-desc" name="meta[twitter_description]" rows="2"><?= View::e($mTwDesc) ?></textarea>
                  </div>
                </div>
              </details>

              <div class="row-actions">
                <button type="submit" class="btn btn--primary">ذخیرهٔ متادیتای سئو</button>
              </div>
            </form>
          </div>
        </section>

        <section class="card">
          <div class="card-head">
            <h2 class="card-title">پیش‌نمایش نتیجهٔ گوگل</h2>
          </div>
          <div class="card-body">
            <div class="serp-preview-box" dir="<?= $pagePath === 'en/index.html' ? 'ltr' : 'rtl' ?>">
              <div class="serp-url mono"><?= View::e(rtrim($baseUrl, '/') . '/' . $serpSuffix) ?></div>
              <div class="serp-title" id="serp-live-title"><?= View::e($mTitle) ?></div>
              <div class="serp-desc" id="serp-live-desc"><?= View::e($mDesc) ?></div>
            </div>
          </div>
        </section>
      </div>

    <?php elseif ($activeTab === 'structure'): ?>
      <section class="stack-md">
        <?php if ($repeatableGroups === []): ?>
          <div class="card"><div class="empty-state">ساختار تکرارشونده‌ای در این فایل وجود ندارد.</div></div>
        <?php else: ?>
          <?php foreach ($repeatableGroups as $group): ?>
            <section class="card">
              <div class="card-head">
                <h2 class="card-title"><?= View::e($group['title']) ?></h2>
                <span class="badge badge--info"><?= View::faNum(count($group['items'])) ?> آیتم</span>
              </div>
              <div class="card-body stack-md">
                <div class="table-wrap">
                  <table class="data-table">
                    <thead>
                      <tr>
                        <th>ردیف</th>
                        <th>متن آیتم</th>
                        <th>عملیات</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($group['items'] as $gItem): ?>
                        <?php $gIdx = (int) $gItem['index']; ?>
                        <tr>
                          <td><?= View::faNum($gIdx + 1) ?></td>
                          <td><?= View::e($gItem['label']) ?></td>
                          <td>
                            <div class="row-actions">
                              <button type="button" class="btn btn--sm btn--secondary" data-struct-op="move_up" data-struct-page="<?= View::e($pagePath) ?>" data-struct-group="<?= View::e($group['group_id']) ?>" data-struct-index="<?= $gIdx ?>"<?= $gIdx === 0 ? ' disabled' : '' ?>>بالا ↑</button>
                              <button type="button" class="btn btn--sm btn--secondary" data-struct-op="move_down" data-struct-page="<?= View::e($pagePath) ?>" data-struct-group="<?= View::e($group['group_id']) ?>" data-struct-index="<?= $gIdx ?>"<?= $gIdx >= count($group['items']) - 1 ? ' disabled' : '' ?>>پایین ↓</button>
                              <button type="button" class="btn btn--sm btn--danger" data-struct-op="delete" data-struct-page="<?= View::e($pagePath) ?>" data-struct-group="<?= View::e($group['group_id']) ?>" data-struct-index="<?= $gIdx ?>"<?= count($group['items']) <= (int) ($group['min_items'] ?? 1) ? ' disabled' : '' ?>>حذف</button>
                            </div>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>

                <div class="repeatable-card">
                  <h3 class="card-title text-sm">افزودن آیتم جدید</h3>
                  <div class="form-grid form-grid--2">
                    <div class="field">
                      <label for="new-pri-<?= View::e(md5($group['group_id'])) ?>">متن اصلی / پرسش / تیتر</label>
                      <input class="input" id="new-pri-<?= View::e(md5($group['group_id'])) ?>" type="text" placeholder="<?= $group['kind'] === 'js_image_array' ? 'مسیر تصویر (مثلاً assets/projects-images/...)' : 'عنوان یا متن آیتم جدید...' ?>">
                    </div>
                    <?php if ($group['kind'] !== 'js_image_array'): ?>
                      <div class="field">
                        <label for="new-sec-<?= View::e(md5($group['group_id'])) ?>">متن دوم / پاسخ / مقدار</label>
                        <input class="input" id="new-sec-<?= View::e(md5($group['group_id'])) ?>" type="text" placeholder="توضیح تکمیلی...">
                      </div>
                    <?php endif; ?>
                  </div>
                  <div class="row-actions">
                    <button
                      type="button"
                      class="btn btn--primary btn--sm"
                      data-struct-op="clone"
                      data-struct-page="<?= View::e($pagePath) ?>"
                      data-struct-group="<?= View::e($group['group_id']) ?>"
                      data-struct-index="<?= count($group['items']) - 1 ?>"
                      data-pri-input="#new-pri-<?= View::e(md5($group['group_id'])) ?>"
                      data-sec-input="#new-sec-<?= View::e(md5($group['group_id'])) ?>"
                    >افزودن آیتم</button>
                  </div>
                </div>
              </div>
            </section>
          <?php endforeach; ?>
        <?php endif; ?>
      </section>

    <?php elseif ($activeTab === 'diff'): ?>
      <section class="card">
        <div class="card-head">
          <h2 class="card-title">تغییرات ذخیره‌شده برای این صفحه</h2>
          <a class="btn btn--primary" href="<?= View::e($publishUrl) ?>">انتشار روی سایت</a>
        </div>
        <div class="card-body">
          <?php if ($diffLines === []): ?>
            <div class="empty-state">تغییر منتشرنشده‌ای برای این صفحه وجود ندارد.</div>
          <?php else: ?>
            <div class="diff-viewer" aria-label="تفاوت خط‌به‌خط">
              <?php foreach ($diffLines as $dl): ?>
                <div class="diff-line diff-line--<?= View::e($dl['type']) ?>">
                  <span class="diff-ln"><?= $dl['old'] !== null ? (int) $dl['old'] : '' ?></span>
                  <span class="diff-ln"><?= $dl['new'] !== null ? (int) $dl['new'] : '' ?></span>
                  <span><?= $dl['type'] === 'add' ? '+' : ($dl['type'] === 'del' ? '-' : ' ') ?></span>
                  <span><?= View::e($dl['text']) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </section>
    <?php endif; ?>
  <?php endif; ?>

  <!-- Media Picker Dialog -->
  <dialog id="media-picker-modal" class="admin-modal admin-modal--wide" aria-labelledby="media-picker-title">
    <div class="modal-inner">
      <div class="card-head">
        <h2 id="media-picker-title" class="card-title">انتخاب تصویر</h2>
        <button type="button" class="btn btn--sm btn--secondary" data-close-content-media>بستن</button>
      </div>
      <input type="search" class="input" id="content-media-search" placeholder="جستجوی نام فایل...">
      <div class="media-picker-grid" id="content-media-grid">
        <?php foreach ($mediaItems as $m): ?>
          <?php $fn = (string) $m['filename']; $alt = (string) ($m['default_alt'] ?? ''); ?>
          <button type="button" class="media-pick-item" data-content-pick-file="<?= View::e($fn) ?>" data-content-pick-alt="<?= View::e($alt) ?>">
            <img src="../assets/projects-images/<?= View::e($fn) ?>" alt="<?= View::e($alt ?: $fn) ?>" loading="lazy">
            <span class="mono text-sm break-all"><?= View::e($fn) ?></span>
          </button>
        <?php endforeach; ?>
      </div>
    </div>
  </dialog>

  <!-- Structural Diff Confirmation Modal -->
  <dialog id="struct-diff-modal" class="admin-modal admin-modal--wide" aria-labelledby="struct-diff-title">
    <div class="modal-inner">
      <div class="card-head">
        <h2 id="struct-diff-title" class="card-title">تأیید تغییر</h2>
        <button type="button" class="btn btn--sm btn--secondary" data-close-struct-modal>بستن</button>
      </div>
      <div id="struct-diff-container" class="diff-viewer"></div>
      <form method="post" action="<?= View::e($contentUrl) ?>" id="struct-confirm-form">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="structural_action">
        <input type="hidden" name="confirm_apply" value="1">
        <input type="hidden" name="page" id="sc-page">
        <input type="hidden" name="group_id" id="sc-group">
        <input type="hidden" name="op" id="sc-op">
        <input type="hidden" name="index" id="sc-index">
        <input type="hidden" name="primary_text" id="sc-primary">
        <input type="hidden" name="secondary_text" id="sc-secondary">
        <div class="modal-actions">
          <button type="button" class="btn btn--secondary" data-close-struct-modal>انصراف</button>
          <button type="submit" class="btn btn--primary" id="struct-confirm-btn">تأیید و اعمال</button>
        </div>
      </form>
    </div>
  </dialog>
<?php endif; ?>
