<?php
/**
 * Consultation & Site Visit Inquiries Management View.
 * Strict CSP compliance: zero inline scripts, zero inline styles, zero inline event handlers.
 *
 * @var NdtAdmin\Core\Config $config
 * @var string $timezone
 * @var array<string, string> $filters
 * @var array<int, array<string, mixed>> $items
 * @var int $totalMatching
 * @var array<string, int> $statusCounts
 * @var array<string, mixed>|null $selectedInquiry
 * @var array<string, string> $statuses
 * @var array<string, string> $requestKinds
 * @var array<string, string> $preferredTimes
 * @var array<string, string> $serviceOptions
 */

declare(strict_types=1);

use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\InquiryStore;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

$inquiriesUrl = Router::url($config, 'inquiries');

$statusBadgeMap = [
    InquiryStore::STATUS_NEW             => 'badge--info',
    InquiryStore::STATUS_IN_REVIEW       => 'badge--warn',
    InquiryStore::STATUS_VISIT_SCHEDULED => 'badge--accent',
    InquiryStore::STATUS_QUOTED          => 'badge--warn',
    InquiryStore::STATUS_DONE            => 'badge--ok',
    InquiryStore::STATUS_ARCHIVED        => 'badge--neutral',
];

$sourceLabelMap = [
    'contact'  => 'صفحهٔ تماس با ما',
    'index'    => 'صفحهٔ اصلی',
    'en-index' => 'صفحهٔ انگلیسی',
    'products' => 'صفحهٔ محصول',
];

$buildFilterUrl = static function (array $overrides = []) use ($config, $filters): string {
    $merged = array_merge($filters, $overrides);
    $params = [];
    if (($merged['status'] ?? 'active') !== 'active') {
        $params['status'] = $merged['status'];
    }
    foreach (['q', 'service', 'lang', 'kind', 'id', 'export'] as $k) {
        if (isset($merged[$k]) && (string) $merged[$k] !== '') {
            $params[$k] = (string) $merged[$k];
        }
    }
    return Router::url($config, 'inquiries', $params);
};

$buildWhatsAppUrl = static function (string $normalizedPhone, string $refCode, string $name, string $serviceLabel): ?string {
    if (!preg_match('/^09\d{9}$/', $normalizedPhone)) {
        return null;
    }
    $intl = '98' . substr($normalizedPhone, 1);
    $msg = "سلام {$name} عزیز، از نوین درب تهران بابت پیگیری درخواست ({$refCode} — {$serviceLabel}) تماس می‌گیریم.";
    return 'https://wa.me/' . $intl . '?text=' . rawurlencode($msg);
};

$renderHiddenFilters = static function () use ($filters): string {
    $html = '';
    foreach (['status', 'q', 'service', 'lang', 'kind'] as $k) {
        $val = (string) ($filters[$k] ?? '');
        if ($val !== '') {
            $html .= '<input type="hidden" name="' . View::e($k) . '" value="' . View::e($val) . '">' . "\n";
        }
    }
    return $html;
};

$hasActiveFilters = ($filters['q'] !== '' || $filters['service'] !== '' || $filters['lang'] !== '' || $filters['kind'] !== '' || $filters['status'] !== 'active');
$csvExportUrl = $buildFilterUrl(['export' => 'csv']);
$contactPublicUrl = Router::publicPageUrl($config, 'contact.html');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">درخواست‌های مشاوره و بازدید</h1>
    <p class="page-subtitle">دریافت، پیگیری وضعیت، ثبت یادداشت هماهنگی بازدید و خروجی اکسل درخواست‌های فارسی و انگلیسی</p>
  </div>
  <div class="page-actions">
    <a class="btn btn--secondary" href="<?= View::e($contactPublicUrl) ?>" target="_blank" rel="noopener">مشاهدهٔ صفحهٔ تماس ↗</a>
    <a class="btn btn--primary" href="<?= View::e($csvExportUrl) ?>">خروجی CSV (<?= View::faNum($totalMatching) ?>)</a>
  </div>
</div>

<section class="grid-stats" aria-label="خلاصهٔ وضعیت درخواست‌ها">
  <article class="stat-card">
    <span class="stat-label">درخواست‌های جدید</span>
    <span class="stat-value"><?= View::faNum((int) ($statusCounts[InquiryStore::STATUS_NEW] ?? 0)) ?></span>
    <span class="stat-meta"><a href="<?= View::e($buildFilterUrl(['status' => InquiryStore::STATUS_NEW])) ?>">مشاهدهٔ موارد جدید ↗</a></span>
  </article>
  <article class="stat-card">
    <span class="stat-label">هماهنگی بازدید و قیمت‌گذاری</span>
    <span class="stat-value"><?= View::faNum((int) ($statusCounts[InquiryStore::STATUS_VISIT_SCHEDULED] ?? 0) + (int) ($statusCounts[InquiryStore::STATUS_QUOTED] ?? 0)) ?></span>
    <span class="stat-meta">
      <a href="<?= View::e($buildFilterUrl(['status' => InquiryStore::STATUS_VISIT_SCHEDULED])) ?>">بازدید: <?= View::faNum((int) ($statusCounts[InquiryStore::STATUS_VISIT_SCHEDULED] ?? 0)) ?></a>
      •
      <a href="<?= View::e($buildFilterUrl(['status' => InquiryStore::STATUS_QUOTED])) ?>">اعلام قیمت: <?= View::faNum((int) ($statusCounts[InquiryStore::STATUS_QUOTED] ?? 0)) ?></a>
    </span>
  </article>
  <article class="stat-card">
    <span class="stat-label">تکمیل‌شده</span>
    <span class="stat-value"><?= View::faNum((int) ($statusCounts[InquiryStore::STATUS_DONE] ?? 0)) ?></span>
    <span class="stat-meta"><a href="<?= View::e($buildFilterUrl(['status' => InquiryStore::STATUS_DONE])) ?>">مشاهدهٔ تکمیل‌شده‌ها ↗</a></span>
  </article>
  <article class="stat-card">
    <span class="stat-label">کل پرونده‌های فعال</span>
    <span class="stat-value"><?= View::faNum((int) ($statusCounts['all_active'] ?? 0)) ?></span>
    <span class="stat-meta">بایگانی: <?= View::faNum((int) ($statusCounts[InquiryStore::STATUS_ARCHIVED] ?? 0)) ?> مورد</span>
  </article>
</section>

<?php if ($selectedInquiry !== null): ?>
  <?php
    $selId = (int) $selectedInquiry['id'];
    $selRef = (string) ($selectedInquiry['ref_code'] ?? '');
    $selName = (string) ($selectedInquiry['name'] ?? '');
    $selPhoneNorm = (string) ($selectedInquiry['phone_normalized'] ?? '');
    $selPhoneRaw = (string) ($selectedInquiry['phone_raw'] ?? '');
    $selService = (string) ($selectedInquiry['service_label'] ?? $selectedInquiry['service_key'] ?? '');
    $selKindKey = (string) ($selectedInquiry['request_kind'] ?? '');
    $selKind = $requestKinds[$selKindKey] ?? ($selKindKey !== '' ? $selKindKey : 'مشخص‌نشده');
    $selTimeKey = (string) ($selectedInquiry['preferred_time'] ?? '');
    $selTime = $preferredTimes[$selTimeKey] ?? ($selTimeKey !== '' ? $selTimeKey : 'هر زمان در ساعات کاری');
    $selDistrict = (string) ($selectedInquiry['district'] ?? '');
    $selDims = (string) ($selectedInquiry['dimensions'] ?? '');
    $selDesc = (string) ($selectedInquiry['description'] ?? '');
    $selStatus = (string) ($selectedInquiry['status'] ?? InquiryStore::STATUS_NEW);
    $selPriority = (string) ($selectedInquiry['priority'] ?? InquiryStore::PRIORITY_NORMAL);
    $selLang = (string) ($selectedInquiry['lang'] ?? 'fa');
    $selSource = $sourceLabelMap[(string) ($selectedInquiry['source_page'] ?? '')] ?? (string) ($selectedInquiry['source_page'] ?? '');
    $selCreated = JalaliDate::formatDateTime((string) ($selectedInquiry['created_at'] ?? ''), $timezone, true);
    $selWaUrl = $buildWhatsAppUrl($selPhoneNorm, $selRef, $selName, $selService);
    $selEvents = is_array($selectedInquiry['events'] ?? null) ? $selectedInquiry['events'] : [];
  ?>
  <section class="inquiry-dossier" id="inquiry-dossier" aria-label="پروندهٔ درخواست <?= View::e($selRef) ?>">
    <div class="inquiry-dossier-head">
      <div class="row-actions">
        <span class="badge badge--neutral mono"><?= View::e($selRef) ?></span>
        <button type="button" class="btn btn--sm btn--secondary" data-copy-text="<?= View::e($selRef) ?>">کپی کد پیگیری</button>
        <span class="badge <?= View::e($statusBadgeMap[$selStatus] ?? 'badge--neutral') ?>"><?= View::e($statuses[$selStatus] ?? $selStatus) ?></span>
        <?php if ($selPriority === InquiryStore::PRIORITY_URGENT): ?>
          <span class="badge badge--err">اولویت فوری</span>
        <?php endif; ?>
        <span class="badge badge--neutral"><?= $selLang === 'en' ? 'EN' : 'FA' ?> • <?= View::e($selSource) ?></span>
      </div>
      <div class="row-actions">
        <span class="text-sm text-muted">ثبت‌شده: <?= View::e($selCreated) ?></span>
        <a class="btn btn--sm btn--secondary" href="<?= View::e($buildFilterUrl(['id' => ''])) ?>">بستن پرونده ×</a>
      </div>
    </div>

    <div class="inquiry-dossier-grid">
      <article class="card">
        <div class="card-head">
          <h2 class="card-title">مشخصات مشتری و پروژه</h2>
          <div class="row-actions">
            <a class="btn btn--sm btn--primary" href="tel:<?= View::e($selPhoneNorm) ?>">تماس مستقیم</a>
            <button type="button" class="btn btn--sm btn--secondary" data-copy-text="<?= View::e($selPhoneNorm) ?>">کپی شماره</button>
            <?php if ($selWaUrl !== null): ?>
              <a class="btn btn--sm btn--secondary" href="<?= View::e($selWaUrl) ?>" target="_blank" rel="noopener noreferrer">پیام واتساپ ↗</a>
            <?php endif; ?>
          </div>
        </div>
        <div class="card-body stack-md">
          <div class="inquiry-meta-grid">
            <div class="inquiry-meta-item">
              <span class="inquiry-meta-label">نام درخواست‌کننده</span>
              <strong class="inquiry-meta-value"><?= View::e($selName) ?></strong>
            </div>
            <div class="inquiry-meta-item">
              <span class="inquiry-meta-label">شمارهٔ تماس</span>
              <strong class="inquiry-meta-value mono"><?= View::e($selPhoneNorm) ?></strong>
              <?php if ($selPhoneRaw !== '' && $selPhoneRaw !== $selPhoneNorm): ?>
                <span class="text-sm text-muted mono">(ورودی کاربر: <?= View::e($selPhoneRaw) ?>)</span>
              <?php endif; ?>
            </div>
            <div class="inquiry-meta-item">
              <span class="inquiry-meta-label">محصول / سیستم</span>
              <strong class="inquiry-meta-value"><?= View::e($selService) ?></strong>
            </div>
            <div class="inquiry-meta-item">
              <span class="inquiry-meta-label">نوع درخواست</span>
              <strong class="inquiry-meta-value"><?= View::e($selKind) ?></strong>
            </div>
            <div class="inquiry-meta-item">
              <span class="inquiry-meta-label">بازهٔ مناسب تماس</span>
              <strong class="inquiry-meta-value"><?= View::e($selTime) ?></strong>
            </div>
            <div class="inquiry-meta-item">
              <span class="inquiry-meta-label">محدوده / محله</span>
              <strong class="inquiry-meta-value"><?= View::e($selDistrict !== '' ? $selDistrict : 'ثبت نشده') ?></strong>
            </div>
            <div class="inquiry-meta-item">
              <span class="inquiry-meta-label">ابعاد تقریبی دهانه</span>
              <strong class="inquiry-meta-value"><?= View::e($selDims !== '' ? $selDims : 'ثبت نشده') ?></strong>
            </div>
            <div class="inquiry-meta-item">
              <span class="inquiry-meta-label">نشانی IP ثبت</span>
              <span class="inquiry-meta-value mono text-sm"><?= View::e((string) ($selectedInquiry['ip_address'] ?? '—')) ?></span>
            </div>
          </div>

          <div class="stack-sm">
            <span class="inquiry-meta-label">توضیحات پروژه از زبان مشتری</span>
            <div class="inquiry-desc-box">
              <?= $selDesc !== '' ? nl2br(View::e($selDesc)) : '<span class="text-muted">توضیح اضافه‌ای ثبت نشده است.</span>' ?>
            </div>
          </div>
        </div>
      </article>

      <article class="card">
        <div class="card-head">
          <h2 class="card-title">مدیریت وضعیت، یادداشت و تاریخچه</h2>
        </div>
        <div class="card-body stack-md">
          <form method="post" action="<?= View::e($inquiriesUrl) ?>" class="form-grid">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="update_inquiry">
            <input type="hidden" name="id" value="<?= $selId ?>">
            <?= $renderHiddenFilters() ?>

            <div class="form-grid form-grid--2">
              <div class="field">
                <label for="inq-status-select">وضعیت پیگیری</label>
                <select id="inq-status-select" name="new_status" class="select">
                  <?php foreach ($statuses as $stKey => $stLabel): ?>
                    <option value="<?= View::e($stKey) ?>"<?= $selStatus === $stKey ? ' selected' : '' ?>><?= View::e($stLabel) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="field">
                <label for="inq-priority-select">اولویت پرونده</label>
                <select id="inq-priority-select" name="priority" class="select">
                  <option value="<?= View::e(InquiryStore::PRIORITY_NORMAL) ?>"<?= $selPriority === InquiryStore::PRIORITY_NORMAL ? ' selected' : '' ?>>عادی</option>
                  <option value="<?= View::e(InquiryStore::PRIORITY_URGENT) ?>"<?= $selPriority === InquiryStore::PRIORITY_URGENT ? ' selected' : '' ?>>فوری</option>
                </select>
              </div>
            </div>

            <div class="field">
              <label for="inq-admin-notes">یادداشت دائمی مدیر (خلاصهٔ هماهنگی / برآورد)</label>
              <textarea id="inq-admin-notes" name="admin_notes" class="textarea textarea--compact" rows="3" placeholder="مثلاً: قرار بازدید چهارشنبه ساعت ۱۰ صبح در نیاوران هماهنگ شد؛ کارشناس: مهندس رضایی"><?= View::e((string) ($selectedInquiry['admin_notes'] ?? '')) ?></textarea>
            </div>

            <div class="field">
              <label for="inq-event-note">ثبت اقدام جدید در تاریخچه (اختیاری)</label>
              <input id="inq-event-note" name="event_note" type="text" class="input" maxlength="500" placeholder="مثلاً: با مشتری تماس گرفته شد، پیش‌فاکتور ارسال شد">
            </div>

            <div class="row-actions row-actions--between">
              <button type="submit" class="btn btn--primary">ذخیرهٔ وضعیت و گزارش</button>
              <?php if ($selStatus !== InquiryStore::STATUS_ARCHIVED): ?>
                <button
                  type="submit"
                  class="btn btn--secondary"
                  form="quick-archive-form"
                  data-confirm="این درخواست به بایگانی منتقل شود؟"
                >انتقال به بایگانی</button>
              <?php endif; ?>
            </div>
          </form>

          <?php if ($selStatus !== InquiryStore::STATUS_ARCHIVED): ?>
            <form method="post" action="<?= View::e($inquiriesUrl) ?>" id="quick-archive-form">
              <?= Csrf::field() ?>
              <input type="hidden" name="action" value="quick_status">
              <input type="hidden" name="id" value="<?= $selId ?>">
              <input type="hidden" name="new_status" value="<?= View::e(InquiryStore::STATUS_ARCHIVED) ?>">
              <?= $renderHiddenFilters() ?>
            </form>
          <?php else: ?>
            <form method="post" action="<?= View::e($inquiriesUrl) ?>" class="row-actions">
              <?= Csrf::field() ?>
              <input type="hidden" name="action" value="delete_inquiry">
              <input type="hidden" name="id" value="<?= $selId ?>">
              <?= $renderHiddenFilters() ?>
              <button type="submit" class="btn btn--sm btn--danger" data-confirm="آیا از حذف همیشگی این درخواست مطمئن هستید؟ این عملیات قابل بازگشت نیست.">حذف دائمی از بایگانی</button>
            </form>
          <?php endif; ?>

          <hr class="divider">

          <div class="stack-sm">
            <h3 class="card-title">تایم‌لاین پیگیری (<?= View::faNum(count($selEvents)) ?>)</h3>
            <?php if ($selEvents === []): ?>
              <p class="helper-note">هنوز رویدادی ثبت نشده است.</p>
            <?php else: ?>
              <ul class="inquiry-timeline">
                <?php foreach ($selEvents as $ev): ?>
                  <?php
                    $evTime = JalaliDate::formatDateTime((string) ($ev['created_at'] ?? ''), $timezone, true);
                    $evActor = (string) ($ev['actor_username'] ?? 'سیستم');
                    $evOld = (string) ($ev['old_status'] ?? '');
                    $evNew = (string) ($ev['new_status'] ?? '');
                  ?>
                  <li class="inquiry-timeline-item">
                    <div class="inquiry-timeline-head">
                      <strong><?= View::e($evActor === 'website' ? 'فرم سایت' : $evActor) ?></strong>
                      <?php if ($evOld !== '' && $evNew !== ''): ?>
                        <span class="text-sm text-muted">
                          <?= View::e($statuses[$evOld] ?? $evOld) ?> ← <?= View::e($statuses[$evNew] ?? $evNew) ?>
                        </span>
                      <?php elseif ($evNew !== ''): ?>
                        <span class="badge <?= View::e($statusBadgeMap[$evNew] ?? 'badge--neutral') ?>"><?= View::e($statuses[$evNew] ?? $evNew) ?></span>
                      <?php endif; ?>
                      <span class="text-sm text-muted inquiry-timeline-time"><?= View::e($evTime) ?></span>
                    </div>
                    <p class="m-0 text-sm"><?= View::e((string) ($ev['note'] ?? '')) ?></p>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div>
        </div>
      </article>
    </div>
  </section>
<?php endif; ?>

<section class="card" aria-label="فهرست درخواست‌های دریافتی">
  <div class="list-toolbar">
    <div class="status-pills" role="tablist" aria-label="فیلتر وضعیت درخواست‌ها">
      <a class="status-pill<?= $filters['status'] === 'active' ? ' is-active' : '' ?>" href="<?= View::e($buildFilterUrl(['status' => 'active'])) ?>">
        همهٔ فعال (<?= View::faNum((int) ($statusCounts['all_active'] ?? 0)) ?>)
      </a>
      <?php foreach ($statuses as $stKey => $stLabel): ?>
        <a class="status-pill<?= $filters['status'] === $stKey ? ' is-active' : '' ?>" href="<?= View::e($buildFilterUrl(['status' => $stKey])) ?>">
          <?= View::e($stLabel) ?> (<?= View::faNum((int) ($statusCounts[$stKey] ?? 0)) ?>)
        </a>
      <?php endforeach; ?>
    </div>

    <form method="get" action="<?= View::e($config->adminBaseUrl) ?>/index.php" class="list-toolbar-filters">
      <input type="hidden" name="p" value="inquiries">
      <?php if ($filters['status'] !== 'active'): ?>
        <input type="hidden" name="status" value="<?= View::e($filters['status']) ?>">
      <?php endif; ?>
      <input type="search" name="q" value="<?= View::e($filters['q']) ?>" class="input input--toolbar" placeholder="نام، شماره، کد پیگیری یا محله..." aria-label="جستجوی درخواست">
      <select name="service" class="select select--toolbar" aria-label="فیلتر محصول">
        <option value="">همهٔ محصولات</option>
        <?php foreach ($serviceOptions as $sKey => $sLabel): ?>
          <option value="<?= View::e($sKey) ?>"<?= $filters['service'] === $sKey ? ' selected' : '' ?>><?= View::e($sLabel) ?></option>
        <?php endforeach; ?>
      </select>
      <select name="kind" class="select select--toolbar" aria-label="فیلتر نوع درخواست">
        <option value="">همهٔ خدمات</option>
        <?php foreach ($requestKinds as $kKey => $kLabel): ?>
          <?php if ($kKey !== ''): ?>
            <option value="<?= View::e($kKey) ?>"<?= $filters['kind'] === $kKey ? ' selected' : '' ?>><?= View::e($kLabel) ?></option>
          <?php endif; ?>
        <?php endforeach; ?>
      </select>
      <select name="lang" class="select select--toolbar" aria-label="فیلتر زبان فرم">
        <option value="">FA / EN</option>
        <option value="fa"<?= $filters['lang'] === 'fa' ? ' selected' : '' ?>>فارسی</option>
        <option value="en"<?= $filters['lang'] === 'en' ? ' selected' : '' ?>>انگلیسی</option>
      </select>
      <button type="submit" class="btn btn--sm btn--secondary">اعمال فیلتر</button>
      <?php if ($hasActiveFilters): ?>
        <a class="btn btn--sm btn--secondary" href="<?= View::e($inquiriesUrl) ?>">پاک کردن</a>
      <?php endif; ?>
    </form>
  </div>

  <form method="post" action="<?= View::e($inquiriesUrl) ?>" id="inquiries-bulk-form" class="bulk-context-bar" data-bulk-bar="#inquiries-table" hidden>
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="bulk_status">
    <?= $renderHiddenFilters() ?>
    <span class="bulk-count-badge" data-bulk-count>۰ مورد انتخاب شده</span>
    <select class="select select--toolbar" name="bulk_op" aria-label="تغییر وضعیت گروهی" required>
      <option value="">تغییر وضعیت گروهی به...</option>
      <?php foreach ($statuses as $stKey => $stLabel): ?>
        <option value="<?= View::e($stKey) ?>"><?= View::e($stLabel) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn--sm btn--primary">اجرا</button>
  </form>

  <?php if ($items === []): ?>
    <div class="empty-state">
      <strong>درخواستی با این فیلتر یافت نشد.</strong>
      <p class="helper-note">درخواست‌های ارسالی از فرم‌های صفحهٔ اصلی، تماس با ما و نسخهٔ انگلیسی بلافاصله در این بخش نمایش داده می‌شوند.</p>
      <?php if ($hasActiveFilters): ?>
        <a class="btn btn--sm btn--secondary" href="<?= View::e($inquiriesUrl) ?>">نمایش همهٔ درخواست‌های فعال</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table data-table--clean" id="inquiries-table">
        <thead>
          <tr>
            <th class="col-check"><input type="checkbox" data-select-all="#inquiries-table" aria-label="انتخاب همهٔ درخواست‌ها"></th>
            <th>کد و زمان</th>
            <th>مشتری و تماس</th>
            <th>محصول / نوع درخواست</th>
            <th>وضعیت</th>
            <th class="col-actions" aria-label="عملیات">عملیات</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $row): ?>
            <?php
              $rid = (int) $row['id'];
              $rRef = (string) ($row['ref_code'] ?? '');
              $rName = (string) ($row['name'] ?? '');
              $rPhone = (string) ($row['phone_normalized'] ?? $row['phone_raw'] ?? '');
              $rService = (string) ($row['service_label'] ?? $row['service_key'] ?? '');
              $rKindKey = (string) ($row['request_kind'] ?? '');
              $rKind = $rKindKey !== '' ? ($requestKinds[$rKindKey] ?? $rKindKey) : '';
              $rDistrict = (string) ($row['district'] ?? '');
              $rStatus = (string) ($row['status'] ?? InquiryStore::STATUS_NEW);
              $rPriority = (string) ($row['priority'] ?? InquiryStore::PRIORITY_NORMAL);
              $rLang = (string) ($row['lang'] ?? 'fa');
              $rRel = JalaliDate::relativeTime((string) ($row['created_at'] ?? ''), $timezone);
              $detailUrl = $buildFilterUrl(['id' => (string) $rid]) . '#inquiry-dossier';
              $isSelectedRow = $selectedInquiry !== null && (int) $selectedInquiry['id'] === $rid;
            ?>
            <tr
              data-status="<?= View::e($rStatus) ?>"
              data-row-href="<?= View::e($detailUrl) ?>"
              class="is-clickable-row<?= $isSelectedRow ? ' is-selected-inquiry-row' : '' ?>"
            >
              <td class="col-check">
                <input type="checkbox" name="selected_ids[]" value="<?= $rid ?>" form="inquiries-bulk-form" data-bulk-row aria-label="انتخاب <?= View::e($rRef) ?>">
              </td>
              <td>
                <div class="list-item-copy">
                  <div class="row-actions">
                    <a class="product-row-title mono" href="<?= View::e($detailUrl) ?>"><?= View::e($rRef) ?></a>
                    <span class="badge badge--neutral"><?= $rLang === 'en' ? 'EN' : 'FA' ?></span>
                  </div>
                  <div class="list-item-sub">
                    <span><?= View::e($rRel) ?></span>
                    <?php if (!empty($row['admin_notes'])): ?>
                      <span>•</span>
                      <span>دارای یادداشت</span>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
              <td>
                <div class="list-item-copy">
                  <strong class="product-row-title"><?= View::e($rName) ?></strong>
                  <div class="row-actions">
                    <a class="mono text-sm" href="tel:<?= View::e($rPhone) ?>"><?= View::e($rPhone) ?></a>
                    <button type="button" class="btn btn--sm btn--secondary btn--xs" data-copy-text="<?= View::e($rPhone) ?>">کپی</button>
                  </div>
                </div>
              </td>
              <td>
                <div class="list-item-copy">
                  <strong><?= View::e($rService) ?></strong>
                  <div class="list-item-sub">
                    <?php if ($rKind !== ''): ?>
                      <span><?= View::e($rKind) ?></span>
                    <?php endif; ?>
                    <?php if ($rKind !== '' && $rDistrict !== ''): ?>
                      <span>•</span>
                    <?php endif; ?>
                    <?php if ($rDistrict !== ''): ?>
                      <span><?= View::e($rDistrict) ?></span>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
              <td>
                <div class="row-actions">
                  <span class="badge <?= View::e($statusBadgeMap[$rStatus] ?? 'badge--neutral') ?>"><?= View::e($statuses[$rStatus] ?? $rStatus) ?></span>
                  <?php if ($rPriority === InquiryStore::PRIORITY_URGENT): ?>
                    <span class="badge badge--err">فوری</span>
                  <?php endif; ?>
                </div>
              </td>
              <td class="col-actions">
                <div class="kebab-wrap" data-kebab-menu>
                  <button type="button" class="kebab-btn" data-kebab-toggle aria-expanded="false" aria-haspopup="menu" aria-label="عملیات <?= View::e($rRef) ?>">⋯</button>
                  <div class="kebab-dropdown" data-kebab-panel role="menu" hidden>
                    <a class="kebab-item" href="<?= View::e($detailUrl) ?>" role="menuitem">باز کردن پرونده و یادداشت</a>
                    <div class="kebab-sep" aria-hidden="true"></div>
                    <?php foreach ($statuses as $stKey => $stLabel): ?>
                      <?php if ($stKey !== $rStatus): ?>
                        <form method="post" action="<?= View::e($inquiriesUrl) ?>">
                          <?= Csrf::field() ?>
                          <input type="hidden" name="action" value="quick_status">
                          <input type="hidden" name="id" value="<?= $rid ?>">
                          <input type="hidden" name="new_status" value="<?= View::e($stKey) ?>">
                          <?= $renderHiddenFilters() ?>
                          <button type="submit" class="kebab-item<?= $stKey === InquiryStore::STATUS_ARCHIVED ? ' kebab-item--danger' : '' ?>" role="menuitem">
                            تغییر وضعیت: <?= View::e($stLabel) ?>
                          </button>
                        </form>
                      <?php endif; ?>
                    <?php endforeach; ?>
                  </div>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
