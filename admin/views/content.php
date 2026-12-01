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
  $detailCards = array_values(array_filter($cards, static fn (array $c): bool => in_array($c['kind'], ['product', 'article'], true)));
  $totalPending = array_sum(array_map(static fn (array $c): int => (int) $c['pending_edits'], $cards));
  ?>
  <div class="page-header">
    <div>
      <h1 class="page-title">ویرایشگر سراسری محتوای صفحات و تنظیمات</h1>
      <p class="page-subtitle">ویرایش مستقیم متن‌ها، تیترها، متادیتا و پیام‌های فارسی/انگلیسی بدون دست‌کاری کد و طراحی</p>
    </div>
    <div class="page-actions">
      <?php if ($totalPending > 0): ?>
        <span class="badge badge--warn"><?= View::faNum($totalPending) ?> تغییر منتشرنشده</span>
      <?php else: ?>
        <span class="badge badge--ok">همهٔ صفحات هماهنگ</span>
      <?php endif; ?>
      <a class="btn btn--secondary" href="<?= View::e($globalUrl) ?>">پروفایل کسب‌وکار و ناوبری</a>
    </div>
  </div>

  <?php if ($brokenMarkers !== []): ?>
    <div class="alert alert--warning" role="status">
      <div>
        <strong>هشدار ممیزی مارکرهای NDT:region</strong>
        <p class="page-subtitle">برخی از مارکرهای پیش‌فرض در فایل‌های زیر یافت نشدند:
          <?php foreach ($brokenMarkers as $bm): ?>
            <span class="badge badge--warn mono"><?= View::e($bm['file'] . ':' . $bm['region']) ?></span>
          <?php endforeach; ?>
        </p>
      </div>
    </div>
  <?php endif; ?>

  <div class="tabs" role="tablist" aria-label="بخش‌های ویرایشگر سراسری">
    <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'content')) ?>" aria-selected="<?= $activeTab === 'overview' ? 'true' : 'false' ?>">
      صفحات و فایل‌های قابل ویرایش
    </a>
    <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'content', ['tab' => 'search'])) ?>" aria-selected="<?= $activeTab === 'search' ? 'true' : 'false' ?>">
      جستجو و جایگزینی سراسری
    </a>
    <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'content', ['tab' => 'history'])) ?>" aria-selected="<?= $activeTab === 'history' ? 'true' : 'false' ?>">
      تاریخچه و بازگشت (Rollback)
    </a>
  </div>

  <?php if ($activeTab === 'overview'): ?>
    <div class="helper-banner" role="note">
      <span><strong>نحوهٔ ویرایش صفحات:</strong> روی دکمهٔ «ویرایش محتوا» کنار هر صفحه بزنید، متن‌ها را تغییر دهید و ذخیره کنید؛ سپس دکمهٔ «انتشار این صفحه» یا «انتشار همگانی» را بزنید تا تغییرات روی سایت زنده دیده شوند.</span>
    </div>
    <section class="stack-md">
      <h2 class="card-title">صفحات اصلی سایت (HTML)</h2>
      <div class="content-cards-grid">
        <?php foreach ($overviewPages as $card): ?>
          <article class="card content-overview-card">
            <div class="card-head">
              <div>
                <h3 class="card-title"><?= View::e($card['label']) ?></h3>
                <div class="text-sm mono text-muted"><?= View::e($card['path']) ?></div>
              </div>
              <span class="badge badge--neutral"><?= strtoupper(View::e($card['lang'])) ?></span>
            </div>
            <div class="card-body stack-sm">
              <?php if (!empty($card['is_starter_stub'])): ?>
                <div class="alert alert--warning">
                  <span>فایل استاب Vite در محیط توسعه (در cPanel صفحهٔ واقعی جایگزین می‌شود).</span>
                </div>
              <?php else: ?>
                <div class="live-metrics-row">
                  <span class="badge badge--ok"><?= View::faNum($card['editable_slots']) ?> اسلات قابل ویرایش</span>
                  <?php if ((int) $card['locked_slots'] > 0): ?>
                    <span class="badge badge--neutral"><?= View::faNum($card['locked_slots']) ?> قفل‌شده (ماژول‌ها)</span>
                  <?php endif; ?>
                  <?php if ((int) $card['pending_edits'] > 0): ?>
                    <span class="badge badge--warn"><?= View::faNum($card['pending_edits']) ?> پیش‌نویس</span>
                  <?php endif; ?>
                </div>
                <?php if ($card['title'] !== ''): ?>
                  <p class="text-sm text-muted m-0"><?= View::e(mb_substr($card['title'], 0, 85, 'UTF-8')) ?></p>
                <?php endif; ?>
              <?php endif; ?>
              <div class="row-actions mt-xs">
                <a class="btn btn--primary btn--sm" href="<?= View::e(Router::url($config, 'content', ['page' => $card['path']])) ?>">ویرایش محتوا</a>
                <a class="btn btn--secondary btn--sm" href="<?= View::e(Router::url($config, 'content', ['page' => $card['path'], 'tab' => 'seo'])) ?>">تنظیمات سئو</a>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>

      <h2 class="card-title mt-sm">پیکربندی و پیام‌های ماژول‌های JavaScript</h2>
      <div class="content-cards-grid">
        <?php foreach ($jsCards as $card): ?>
          <article class="card content-overview-card">
            <div class="card-head">
              <div>
                <h3 class="card-title"><?= View::e($card['label']) ?></h3>
                <div class="text-sm mono text-muted"><?= View::e($card['path']) ?></div>
              </div>
              <span class="badge badge--info">JS</span>
            </div>
            <div class="card-body stack-sm">
              <div class="live-metrics-row">
                <span class="badge badge--ok"><?= View::faNum($card['editable_slots']) ?> رشته قابل ویرایش</span>
                <?php if ((int) $card['locked_slots'] > 0): ?>
                  <span class="badge badge--neutral"><?= View::faNum($card['locked_slots']) ?> قفل‌شده</span>
                <?php endif; ?>
                <?php if ((int) $card['pending_edits'] > 0): ?>
                  <span class="badge badge--warn"><?= View::faNum($card['pending_edits']) ?> پیش‌نویس</span>
                <?php endif; ?>
              </div>
              <div class="row-actions mt-xs">
                <a class="btn btn--primary btn--sm" href="<?= View::e(Router::url($config, 'content', ['page' => $card['path']])) ?>">ویرایش رشته‌ها</a>
                <?php if ($card['path'] === 'src/chrome.js'): ?>
                  <a class="btn btn--secondary btn--sm" href="<?= View::e($globalUrl) ?>">مدیریت پروفایل و ناوبری</a>
                <?php endif; ?>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>

      <?php if ($detailCards !== []): ?>
        <section class="card">
          <div class="card-head">
            <h2 class="card-title">صفحات اختصاصی محصولات و مقالات (مدیریت در ماژول مربوطه)</h2>
            <div class="row-actions">
              <a class="btn btn--sm btn--secondary" href="<?= View::e($productsUrl) ?>">بخش محصولات</a>
              <a class="btn btn--sm btn--secondary" href="<?= View::e($articlesUrl) ?>">بخش مقالات</a>
            </div>
          </div>
          <div class="card-body">
            <p class="page-subtitle m-0">این صفحات به‌صورت یکپارچه توسط قالب محصولات و مقالات تولید می‌شوند و برای جلوگیری از تداخل داده، در این ویرایشگر فقط‌خواندنی هستند (<?= View::faNum(count($detailCards)) ?> صفحه).</p>
          </div>
        </section>
      <?php endif; ?>
    </section>

  <?php elseif ($activeTab === 'search'): ?>
    <section class="card">
      <div class="card-head">
        <h2 class="card-title">جستجو و جایگزینی سراسری در همهٔ صفحات و JS</h2>
      </div>
      <div class="card-body stack-md">
        <form method="get" action="<?= View::e($contentUrl) ?>" class="form-grid form-grid--2">
          <input type="hidden" name="p" value="content">
          <input type="hidden" name="tab" value="search">
          <div class="field">
            <label for="sr-query">متن مورد جستجو</label>
            <input class="input" id="sr-query" name="q" type="search" value="<?= View::e($searchQuery) ?>" placeholder="مثلاً: نوین درب تهران یا ۸ تا ۱۸" required>
          </div>
          <div class="field">
            <label for="sr-file">محدود به فایل (اختیاری)</label>
            <select class="select" id="sr-file" name="file">
              <option value="">همهٔ صفحات و فایل‌های JS</option>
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
            <button type="submit" class="btn btn--primary">جستجو در اسلات‌ها</button>
          </div>
        </form>

        <?php if ($searchQuery !== ''): ?>
          <hr class="sep-line">
          <?php if ($searchResults === []): ?>
            <div class="empty-state">عبارت «<?= View::e($searchQuery) ?>» در اسلات‌های قابل ویرایش یافت نشد.</div>
          <?php else: ?>
            <form method="post" action="<?= View::e($contentUrl) ?>" class="stack-md" id="global-sr-form">
              <?= Csrf::field() ?>
              <input type="hidden" name="action" value="search_replace">
              <input type="hidden" name="find" value="<?= View::e($searchQuery) ?>">
              <input type="hidden" name="file_filter" value="<?= View::e($searchFile) ?>">
              <?php if ($caseSensitive): ?><input type="hidden" name="case" value="1"><?php endif; ?>

              <div class="form-grid form-grid--2">
                <div class="field">
                  <label for="sr-replace">متن جایگزین (بدون کد HTML)</label>
                  <input class="input" id="sr-replace" name="replace" type="text" required placeholder="متن جدید را وارد کنید...">
                </div>
                <div class="field">
                  <label>عملیات دسته‌ای</label>
                  <div class="row-actions">
                    <span class="badge badge--info"><?= View::faNum(count($searchResults)) ?> اسلات یافت شد</span>
                    <button type="submit" class="btn btn--primary">ذخیرهٔ جایگزینی‌های انتخاب‌شده در پیش‌نویس</button>
                  </div>
                </div>
              </div>

              <div class="table-wrap">
                <table class="data-table" id="sr-results-table">
                  <thead>
                    <tr>
                      <th><input type="checkbox" data-select-all="#sr-results-table" checked aria-label="انتخاب همه"></th>
                      <th>فایل / بخش</th>
                      <th>برچسب اسلات</th>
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
        <h2 class="card-title">تاریخچهٔ انتشار و بازگشت اسنپ‌شات (Rollback)</h2>
      </div>
      <?php if ($publishHistory === []): ?>
        <div class="empty-state">هنوز انتشاری در ویرایشگر صفحات ثبت نشده است.</div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>شناسهٔ اسنپ‌شات</th>
                <th>عملیات</th>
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
                  <td><span class="badge badge--neutral"><?= View::e($row['action']) ?></span></td>
                  <td class="mono text-sm"><?= View::e(implode('، ', (array) ($row['files'] ?? []))) ?></td>
                  <td><?= View::e($row['username']) ?></td>
                  <td><?= View::e(JalaliDate::formatDateTime($row['created_at'], $timezone, false)) ?></td>
                  <td>
                    <?php if ($snapId !== ''): ?>
                      <form method="post" action="<?= View::e($contentUrl) ?>" class="inline-form">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="rollback_snapshot">
                        <input type="hidden" name="snapshot_id" value="<?= View::e($snapId) ?>">
                        <button type="submit" class="btn btn--sm btn--secondary" data-confirm="آیا فایل‌های این اسنپ‌شات به وضعیت قبلی بازگردانده شوند؟">بازگردانی</button>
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

  $slots = $scan['slots'] ?? [];
  $sections = $scan['sections'] ?? [];
  $editableSlots = array_values(array_filter($slots, static fn (array $s): bool => empty($s['readonly']) && ($s['section_key'] ?? '') !== 'head'));
  $headSlots = array_values(array_filter($slots, static fn (array $s): bool => empty($s['readonly']) && ($s['section_key'] ?? '') === 'head'));
  $lockedSlots = array_values(array_filter($slots, static fn (array $s): bool => !empty($s['readonly'])));
  $pendingCount = count(array_filter($slots, static fn (array $s): bool => !empty($s['has_draft'])));
  $headMeta = $scan['head_meta'] ?? [];
  $previewFrameUrl = Router::url($config, 'content', ['action' => 'preview_iframe', 'page' => $pagePath]);
  $rtRes = $roundTrip['results'][0] ?? null;
  $hasPendingDiff = !empty($buildPreview['has_changes']);
  ?>

  <div class="page-header">
    <div>
      <div class="row-actions">
        <a class="btn btn--sm btn--secondary" href="<?= View::e($contentUrl) ?>">→ بازگشت به لیست صفحات</a>
        <span class="mono badge badge--neutral"><?= View::e($pagePath) ?></span>
        <?php if ($pendingCount > 0 || $hasPendingDiff): ?>
          <span class="badge badge--warn">دارای تغییرات منتشرنشده</span>
        <?php else: ?>
          <span class="badge badge--ok">هماهنگ با دیسک</span>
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

      <?php if (!$isDetailLocked): ?>
        <form method="post" action="<?= View::e($contentUrl) ?>" class="inline-form" data-publish-open="1" data-flush-forms="#content-slots-form,#page-seo-form">
          <?= Csrf::field() ?>
          <input type="hidden" name="action" value="publish_page">
          <input type="hidden" name="page" value="<?= View::e($pagePath) ?>">
          <button type="submit" class="btn btn--primary" data-confirm="آیا تغییرات صفحهٔ «<?= View::e($pagePath) ?>» با ساخت اسنپ‌شات بازگشت منتشر شود؟">انتشار این صفحه</button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!empty($scan['is_starter_stub'])): ?>
    <div class="alert alert--warning" role="status">
      <div>
        <strong>فایل پایهٔ Vite در محیط توسعه</strong>
        <p class="page-subtitle">فایل <span class="mono">index.html</span> در این محیط استاب Vite است. در استقرار cPanel صفحهٔ واقعی سایت به‌صورت خودکار اسکن و ویرایش می‌شود.</p>
      </div>
    </div>
  <?php endif; ?>

  <div class="tabs" role="tablist" aria-label="حالت‌های ویرایش صفحه">
    <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'content', ['page' => $pagePath, 'tab' => 'slots'])) ?>" aria-selected="<?= $activeTab === 'slots' ? 'true' : 'false' ?>">
      اسلات‌های متنی و لینک‌ها (<?= View::faNum(count($editableSlots)) ?>)
    </a>
    <?php if ($isHtml): ?>
      <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'content', ['page' => $pagePath, 'tab' => 'seo'])) ?>" aria-selected="<?= $activeTab === 'seo' ? 'true' : 'false' ?>">
        سئو و متادیتا (Head)
      </a>
    <?php endif; ?>
    <?php if ($repeatableGroups !== []): ?>
      <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'content', ['page' => $pagePath, 'tab' => 'structure'])) ?>" aria-selected="<?= $activeTab === 'structure' ? 'true' : 'false' ?>">
        ساختارهای تکرارشونده (<?= View::faNum(count($repeatableGroups)) ?>)
      </a>
    <?php endif; ?>
    <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'content', ['page' => $pagePath, 'tab' => 'diff'])) ?>" aria-selected="<?= $activeTab === 'diff' ? 'true' : 'false' ?>">
      پیش‌نمایش تغییرات و Diff <?= $hasPendingDiff ? '•' : '' ?>
    </a>
  </div>

  <?php if ($activeTab === 'slots'): ?>
    <div class="content-workspace<?= $isHtml ? ' content-workspace--with-preview' : '' ?>">
      <!-- Right Column: Section Navigation & Filters -->
      <aside class="card content-nav-col">
        <div class="card-head">
          <h2 class="card-title">بخش‌ها و فیلتر</h2>
        </div>
        <div class="card-body stack-sm">
          <div class="field">
            <label for="slot-local-search">فیلتر سریع متن</label>
            <input type="search" class="input" id="slot-local-search" placeholder="جستجو در این صفحه...">
          </div>

          <div class="field">
            <label for="slot-type-filter">نوع اسلات</label>
            <select class="select" id="slot-type-filter">
              <option value="">همهٔ موارد</option>
              <option value="text">متن و تیتر</option>
              <option value="url">لینک (href)</option>
              <option value="image">تصویر</option>
              <option value="draft">فقط پیش‌نویس‌های تغییریافته</option>
            </select>
          </div>

          <div class="section-filter-list" id="section-filter-list">
            <button type="button" class="section-pill is-active" data-section-filter="">همهٔ بخش‌ها (<?= View::faNum(count($editableSlots)) ?>)</button>
            <?php foreach ($sections as $secKey => $secLabel): ?>
              <?php if ($secKey === 'head') { continue; } ?>
              <button type="button" class="section-pill" data-section-filter="<?= View::e($secKey) ?>"><?= View::e($secLabel) ?></button>
            <?php endforeach; ?>
          </div>

          <?php if ($lockedSlots !== []): ?>
            <hr class="sep-line">
            <p class="text-sm text-muted m-0">
              <?= View::faNum(count($lockedSlots)) ?> اسلات این فایل متعلق به ماژول محصولات/مقالات/سئو است و جهت جلوگیری از تداخل قفل شده‌اند.
            </p>
          <?php endif; ?>

          <?php if (!empty($supportedTokens) && is_array($supportedTokens)): ?>
            <hr class="sep-line">
            <details>
              <summary class="text-sm font-strong">راهنمای توکن‌های پویا ({{...}})</summary>
              <div class="stack-sm mt-xs">
                <?php foreach (array_slice($supportedTokens, 0, 10) as $tk): ?>
                  <div class="text-sm">
                    <span class="mono badge badge--neutral"><?= View::e($tk['token']) ?></span>
                    <span class="text-muted">← <?= View::e($tk['value'] !== '' ? $tk['value'] : 'خالی') ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
            </details>
          <?php endif; ?>
        </div>
      </aside>

      <!-- Center Column: Slot Form -->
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
            <div class="card">
              <div class="empty-state">اسلات قابل ویرایشی در بدنهٔ این فایل یافت نشد.</div>
            </div>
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
              $hasDigitHint = ($sLang === 'fa') && (bool) preg_match('/\b(هفت|7|۷|۱۴۰[۰-۹])\b/u', $val);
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
                    <span class="badge badge--neutral mono"><?= View::e(strtoupper($sLang) . ' ' . strtoupper($sDir)) ?></span>
                    <span class="badge badge--neutral"><?= View::e($slot['section_label']) ?></span>
                    <?php if ($isDirtySlot): ?>
                      <span class="badge badge--warn">پیش‌نویس</span>
                    <?php endif; ?>
                  </div>

                  <div class="slot-tools">
                    <?php if ($sLang === 'fa' && ($sType === 'text' || $sType === 'textarea')): ?>
                      <button type="button" class="btn btn--sm btn--secondary" data-insert-zwnj="#<?= View::e($inputId) ?>" title="درج نیم‌فاصله (ZWNJ)">نیم‌فاصله</button>
                      <button type="button" class="btn btn--sm btn--secondary" data-normalize-fa="#<?= View::e($inputId) ?>" title="تبدیل ي/ك عربی به ی/ک فارسی">اصلاح ی/ک</button>
                    <?php endif; ?>
                    <?php if ($isDirtySlot): ?>
                      <button type="button" class="btn btn--sm btn--secondary" data-revert-slot="<?= View::e($sid) ?>" data-target-input="#<?= View::e($inputId) ?>" data-original-val="<?= View::e($origVal) ?>">بازگشت به اصل</button>
                    <?php endif; ?>
                  </div>
                </div>

                <div class="card-body stack-sm">
                  <?php if ($sType === 'image'): ?>
                    <div class="media-input-row">
                      <input
                        class="input mono"
                        id="<?= View::e($inputId) ?>"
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
                      name="slots[<?= View::e($sid) ?>]"
                      dir="<?= View::e($sDir) ?>"
                      rows="3"
                    ><?= View::e($val) ?></textarea>
                  <?php else: ?>
                    <input
                      class="input"
                      id="<?= View::e($inputId) ?>"
                      name="slots[<?= View::e($sid) ?>]"
                      type="text"
                      dir="<?= View::e($sType === 'url' ? 'ltr' : $sDir) ?>"
                      value="<?= View::e($val) ?>"
                    >
                  <?php endif; ?>

                  <?php if ($hasDigitHint || $tokenVal !== ''): ?>
                    <div class="field-hint row-actions">
                      <span>توکن پویا (اختیاری):</span>
                      <input
                        class="input input--toolbar mono"
                        name="tokens[<?= View::e($sid) ?>]"
                        type="text"
                        dir="ltr"
                        value="<?= View::e($tokenVal) ?>"
                        placeholder="مثلاً {{products_count_fa_words}} یا {{jalali_year}}"
                      >
                    </div>
                  <?php endif; ?>

                  <?php if ($isDirtySlot): ?>
                    <div class="text-sm text-muted">متن روی دیسک: «<?= View::e(mb_substr($origVal, 0, 90, 'UTF-8')) ?>»</div>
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

        <?php if ($lockedSlots !== []): ?>
          <details class="card mt-sm">
            <summary class="card-head accordion-summary">
              <span class="card-title">مناطق قفل‌شدهٔ ماژول‌ها (فقط‌خواندنی • <?= View::faNum(count($lockedSlots)) ?> مورد)</span>
              <span class="badge badge--neutral">نمایش / پنهان</span>
            </summary>
            <div class="card-body stack-sm">
              <?php foreach (array_slice($lockedSlots, 0, 40) as $ls): ?>
                <div class="rt-item text-sm">
                  <span class="badge badge--neutral"><?= View::e($ls['readonly_reason'] ?? 'قفل‌شده') ?></span>
                  <span><?= View::e(mb_substr($ls['value'], 0, 90, 'UTF-8')) ?></span>
                  <?php if (!empty($ls['owner_route'])): ?>
                    <a class="badge badge--info" href="<?= View::e(Router::url($config, (string) $ls['owner_route'])) ?>">باز کردن ماژول ↗</a>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </details>
        <?php endif; ?>
      </div>

      <!-- Left Column: Live Iframe Preview -->
      <?php if ($isHtml): ?>
        <aside class="card content-preview-col">
          <div class="card-head">
            <h2 class="card-title">پیش‌نمایش زندهٔ صفحه</h2>
            <div class="row-actions">
              <button type="button" class="btn btn--sm btn--secondary is-active" data-preview-viewport="desktop">دسکتاپ</button>
              <button type="button" class="btn btn--sm btn--secondary" data-preview-viewport="mobile">موبایل</button>
              <button type="button" class="btn btn--sm btn--secondary" id="reload-preview-iframe">بروزرسانی</button>
            </div>
          </div>
          <div class="preview-frame-wrap" id="preview-frame-wrap">
            <iframe
              id="content-live-iframe"
              title="پیش‌نمایش زنده صفحه"
              src="<?= View::e($previewFrameUrl) ?>"
              loading="lazy"
            ></iframe>
          </div>
        </aside>
      <?php endif; ?>
    </div>

  <?php elseif ($activeTab === 'seo' && $isHtml): ?>
    <?php
    $mTitle = (string) ($pageMeta['title'] ?? ($headMeta['title'] ?? ''));
    $mDesc = (string) ($pageMeta['description'] ?? ($headMeta['description'] ?? ''));
    $mOgTitle = (string) ($pageMeta['og_title'] ?? ($headMeta['og:title'] ?? ''));
    $mOgDesc = (string) ($pageMeta['og_description'] ?? ($headMeta['og:description'] ?? ''));
    $mOgImg = (string) ($pageMeta['og_image'] ?? ($headMeta['og:image'] ?? ''));
    $mOgImgAlt = (string) ($pageMeta['og_image_alt'] ?? ($headMeta['og:image:alt'] ?? ''));
    $mTwTitle = (string) ($pageMeta['twitter_title'] ?? ($headMeta['twitter:title'] ?? ''));
    $mTwDesc = (string) ($pageMeta['twitter_description'] ?? ($headMeta['twitter:description'] ?? ''));
    $mRobots = (string) ($pageMeta['robots'] ?? ($headMeta['robots'] ?? ($pagePath === '404.html' ? 'noindex,follow' : 'index,follow')));
    ?>
    <div class="grid-2">
      <section class="card">
        <div class="card-head">
          <h2 class="card-title">تنظیمات سئو و متادیتای Head</h2>
        </div>
        <div class="card-body">
          <form method="post" action="<?= View::e($contentUrl) ?>" class="form-grid" id="page-seo-form">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save_page_meta">
            <input type="hidden" name="page" value="<?= View::e($pagePath) ?>">

            <div class="field">
              <div class="label-with-counter">
                <label for="pm-title">عنوان سئو (&lt;title&gt;)</label>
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

            <div class="field">
              <label for="pm-robots">دستور ربات‌ها (Robots)</label>
              <select class="select" id="pm-robots" name="meta[robots]">
                <option value="index,follow"<?= $mRobots === 'index,follow' ? ' selected' : '' ?>>index,follow (عادی)</option>
                <option value="noindex,follow"<?= str_contains($mRobots, 'noindex') ? ' selected' : '' ?>>noindex,follow (صفحهٔ خطا / غیرقابل ایندکس)</option>
              </select>
            </div>

            <hr class="sep-line">

            <div class="field">
              <label for="pm-og-title">عنوان OpenGraph (og:title)</label>
              <input class="input" id="pm-og-title" name="meta[og_title]" type="text" value="<?= View::e($mOgTitle) ?>">
            </div>

            <div class="field">
              <label for="pm-og-desc">توضیح OpenGraph (og:description)</label>
              <textarea class="textarea textarea--compact" id="pm-og-desc" name="meta[og_description]" rows="2"><?= View::e($mOgDesc) ?></textarea>
            </div>

            <div class="field">
              <label for="pm-og-img">تصویر اشتراک‌گذاری (og:image)</label>
              <div class="media-input-row">
                <input class="input mono" id="pm-og-img" name="meta[og_image]" type="text" dir="ltr" value="<?= View::e($mOgImg) ?>">
                <button
                  type="button"
                  class="btn btn--secondary"
                  data-content-media-open="pm-og-img"
                  data-media-prefix="<?= View::e(rtrim($baseUrl, '/') . '/assets/projects-images/') ?>"
                >انتخاب</button>
              </div>
            </div>

            <div class="field">
              <label for="pm-og-alt">متن جایگزین تصویر (og:image:alt)</label>
              <input class="input" id="pm-og-alt" name="meta[og_image_alt]" type="text" value="<?= View::e($mOgImgAlt) ?>">
            </div>

            <div class="field">
              <label for="pm-tw-title">عنوان توییتر (twitter:title)</label>
              <input class="input" id="pm-tw-title" name="meta[twitter_title]" type="text" value="<?= View::e($mTwTitle) ?>">
            </div>

            <div class="field">
              <label for="pm-tw-desc">توضیح توییتر (twitter:description)</label>
              <textarea class="textarea textarea--compact" id="pm-tw-desc" name="meta[twitter_description]" rows="2"><?= View::e($mTwDesc) ?></textarea>
            </div>

            <div class="row-actions">
              <button type="submit" class="btn btn--primary">ذخیرهٔ متادیتای سئو</button>
            </div>
          </form>
        </div>
      </section>

      <section class="card">
        <div class="card-head">
          <h2 class="card-title">پیش‌نمایش نتیجهٔ گوگل (SERP)</h2>
        </div>
        <div class="card-body">
          <div class="serp-preview-box" dir="<?= $pagePath === 'en/index.html' ? 'ltr' : 'rtl' ?>">
            <?php
            $serpSuffix = match (true) {
                $pagePath === 'index.html' => '',
                $pagePath === 'en/index.html' => 'en/',
                default => (string) preg_replace('/\.html$/', '', $pagePath),
            };
            ?>
            <div class="serp-url mono"><?= View::e(rtrim($baseUrl, '/') . '/' . $serpSuffix) ?></div>
            <div class="serp-title" id="serp-live-title"><?= View::e($mTitle) ?></div>
            <div class="serp-desc" id="serp-live-desc"><?= View::e($mDesc) ?></div>
          </div>
        </div>
      </section>
    </div>

  <?php elseif ($activeTab === 'structure'): ?>
    <section class="stack-md">
      <div class="alert alert--info" role="status">
        <div>
          <strong>ویرایش امن ساختارهای تکرارشوندهٔ همگن (A5)</strong>
          <p class="page-subtitle">کپی، حذف و جابه‌جایی آیتم‌های همگن بدون تغییر کلاس‌های CSS و با پیش‌نمایش دقیق Diff قبل از ذخیره انجام می‌شود.</p>
        </div>
      </div>

      <?php if ($repeatableGroups === []): ?>
        <div class="card"><div class="empty-state">ساختار تکرارشوندهٔ خارج از مناطق قفل‌شده در این فایل وجود ندارد.</div></div>
      <?php else: ?>
        <?php foreach ($repeatableGroups as $group): ?>
          <section class="card">
            <div class="card-head">
              <div>
                <h2 class="card-title"><?= View::e($group['title']) ?></h2>
                <span class="text-sm mono text-muted"><?= View::e($group['group_id']) ?> • تگ: &lt;<?= View::e($group['item_tag']) ?>&gt;</span>
              </div>
              <span class="badge badge--info"><?= View::faNum(count($group['items'])) ?> آیتم</span>
            </div>
            <div class="card-body stack-md">
              <div class="table-wrap">
                <table class="data-table">
                  <thead>
                    <tr>
                      <th>ردیف</th>
                      <th>خلاصهٔ آیتم</th>
                      <th>عملیات ساختاری</th>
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
                            <button
                              type="button"
                              class="btn btn--sm btn--secondary"
                              data-struct-op="move_up"
                              data-struct-page="<?= View::e($pagePath) ?>"
                              data-struct-group="<?= View::e($group['group_id']) ?>"
                              data-struct-index="<?= $gIdx ?>"
                              <?= $gIdx === 0 ? 'disabled' : '' ?>
                            >بالا ↑</button>
                            <button
                              type="button"
                              class="btn btn--sm btn--secondary"
                              data-struct-op="move_down"
                              data-struct-page="<?= View::e($pagePath) ?>"
                              data-struct-group="<?= View::e($group['group_id']) ?>"
                              data-struct-index="<?= $gIdx ?>"
                              <?= $gIdx >= count($group['items']) - 1 ? 'disabled' : '' ?>
                            >پایین ↓</button>
                            <button
                              type="button"
                              class="btn btn--sm btn--danger"
                              data-struct-op="delete"
                              data-struct-page="<?= View::e($pagePath) ?>"
                              data-struct-group="<?= View::e($group['group_id']) ?>"
                              data-struct-index="<?= $gIdx ?>"
                              <?= count($group['items']) <= (int) ($group['min_items'] ?? 1) ? 'disabled' : '' ?>
                            >حذف</button>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>

              <div class="repeatable-card">
                <h3 class="card-title text-sm">افزودن آیتم جدید (کپی ساختار استاندارد از آخرین آیتم)</h3>
                <div class="form-grid form-grid--2">
                  <div class="field">
                    <label for="new-pri-<?= View::e(md5($group['group_id'])) ?>">متن اصلی / پرسش / تیتر</label>
                    <input class="input" id="new-pri-<?= View::e(md5($group['group_id'])) ?>" type="text" placeholder="<?= $group['kind'] === 'js_image_array' ? 'مسیر تصویر (مثلاً assets/projects-images/...)' : 'عنوان یا متن آیتم جدید...' ?>">
                  </div>
                  <?php if ($group['kind'] !== 'js_image_array'): ?>
                    <div class="field">
                      <label for="new-sec-<?= View::e(md5($group['group_id'])) ?>">متن دوم / پاسخ / مقدار (اختیاری)</label>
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
                  >پیش‌نمایش Diff و افزودن آیتم</button>
                </div>
              </div>
            </div>
          </section>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>

  <?php elseif ($activeTab === 'diff'): ?>
    <section class="stack-md">
      <div class="card">
        <div class="card-head">
          <h2 class="card-title">بررسی ایمنی Round-Trip و پیش‌نمایش Diff</h2>
          <?php if (!$isDetailLocked): ?>
            <form method="post" action="<?= View::e($contentUrl) ?>" class="inline-form" data-publish-open="1">
              <?= Csrf::field() ?>
              <input type="hidden" name="action" value="publish_page">
              <input type="hidden" name="page" value="<?= View::e($pagePath) ?>">
              <?php if (!empty($buildPreview['conflicts'])): ?>
                <input type="hidden" name="conflict_mode" value="overwrite">
              <?php endif; ?>
              <button type="submit" class="btn btn--primary"<?= empty($rtRes['ok']) ? ' disabled' : '' ?>>
                <?= !empty($buildPreview['conflicts']) ? 'بازنویسی تضاد و انتشار صفحه' : 'تأیید و انتشار نهایی صفحه' ?>
              </button>
            </form>
          <?php endif; ?>
        </div>
        <div class="card-body stack-md">
          <?php if ($rtRes !== null): ?>
            <div class="rt-item">
              <span class="badge <?= !empty($rtRes['ok']) ? 'badge--ok' : 'badge--err' ?>">
                <?= !empty($rtRes['ok']) ? 'تست Round-Trip تأیید شد ✓' : 'خطای Round-Trip' ?>
              </span>
              <span class="text-sm text-muted"><?= View::e($rtRes['note'] ?? '') ?></span>
            </div>
          <?php endif; ?>

          <?php if (!empty($buildPreview['conflicts'])): ?>
            <div class="conflict-box">
              <strong>هشدار تغییر خارجی روی دیسک!</strong>
              <?php foreach ($buildPreview['conflicts'] as $cf): ?>
                <div class="text-sm"><?= View::e(($cf['label'] ?? $cf['slot_id']) . ': ' . ($cf['reason'] ?? '')) ?></div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <?php if ($diffLines === []): ?>
            <div class="empty-state">هیچ تغییر منتشرنشده‌ای نسبت به نسخهٔ فعلی روی دیسک وجود ندارد.</div>
          <?php else: ?>
            <div class="diff-viewer" aria-label="تفاوت خط‌به‌خط فایل">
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
      </div>
    </section>
  <?php endif; ?>

  <!-- Media Picker Dialog -->
  <dialog id="media-picker-modal" class="admin-modal admin-modal--wide" aria-labelledby="media-picker-title">
    <div class="modal-inner">
      <div class="card-head">
        <h2 id="media-picker-title" class="card-title">انتخاب تصویر از کتابخانهٔ رسانه</h2>
        <button type="button" class="btn btn--sm btn--secondary" data-close-content-media>بستن</button>
      </div>
      <input type="search" class="input" id="content-media-search" placeholder="جستجوی نام فایل یا توضیح...">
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

  <!-- A5 Structural Diff Confirmation Modal -->
  <dialog id="struct-diff-modal" class="admin-modal admin-modal--wide" aria-labelledby="struct-diff-title">
    <div class="modal-inner">
      <div class="card-head">
        <h2 id="struct-diff-title" class="card-title">پیش‌نمایش تغییر ساختار قبل از اعمال</h2>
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
          <button type="submit" class="btn btn--primary" id="struct-confirm-btn">تأیید و اعمال روی فایل</button>
        </div>
      </form>
    </div>
  </dialog>
<?php endif; ?>
