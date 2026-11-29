<?php
declare(strict_types=1);

use NdtAdmin\Core\Config;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

/** @var Config $config */
/** @var string $activeTab 'system'|'audit' */
/** @var string $timezone */
?>

<div class="page-header">
  <div>
    <?php if ($activeTab === 'audit'): ?>
      <h1 class="page-title">گزارش فعالیت‌ها (Audit Log)</h1>
      <p class="page-subtitle">ثبت دقیق عملیات مدیریتی: چه کسی، چه عملیاتی، روی چه هدفی، در چه زمانی و با چه IP</p>
    <?php else: ?>
      <h1 class="page-title">بررسی سلامت و سازگاری سیستم</h1>
      <p class="page-subtitle">بررسی نسخهٔ PHP، افزونه‌های مورد نیاز cPanel، دسترسی نوشتن مسیرها، HTTPS و زمان سرور</p>
    <?php endif; ?>
  </div>
</div>

<nav class="tabs" aria-label="وضعیت سیستم و گزارش‌ها">
  <a class="tab-btn" href="<?= View::e(Router::url($config, 'system')) ?>" aria-selected="<?= $activeTab === 'system' ? 'true' : 'false' ?>">
    سلامت سیستم
  </a>
  <a class="tab-btn" href="<?= View::e(Router::url($config, 'audit')) ?>" aria-selected="<?= $activeTab === 'audit' ? 'true' : 'false' ?>">
    گزارش فعالیت
  </a>
</nav>

<?php if ($activeTab === 'audit'): ?>
  <?php
  $logs = $logs ?? [];
  $actions = $actions ?? [];
  $actionFilter = (string) ($actionFilter ?? '');
  $search = (string) ($search ?? '');
  ?>
  <section class="card">
    <form method="get" action="<?= View::e($config->adminBaseUrl) ?>/index.php" class="table-toolbar">
      <input type="hidden" name="p" value="audit">
      <input type="search" name="q" class="input" value="<?= View::e($search) ?>" placeholder="جستجو در نام کاربری، هدف، IP یا جزئیات..." aria-label="جستجو در گزارش فعالیت‌ها">
      <select name="action" class="select" aria-label="فیلتر نوع عملیات">
        <option value="">همهٔ عملیات‌ها</option>
        <?php foreach ($actions as $act): ?>
          <option value="<?= View::e($act) ?>"<?= $actionFilter === $act ? ' selected' : '' ?>><?= View::e($act) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn--primary">اعمال فیلتر</button>
      <a class="btn btn--secondary" href="<?= View::e(Router::url($config, 'audit', ['action' => $actionFilter, 'q' => $search, 'export' => 'csv'])) ?>">خروجی CSV</a>
      <?php if ($actionFilter !== '' || $search !== ''): ?>
        <a class="btn btn--secondary" href="<?= View::e(Router::url($config, 'audit')) ?>">پاک‌کردن</a>
      <?php endif; ?>
    </form>

    <?php if ($logs === []): ?>
      <div class="empty-state">گزارشی مطابق فیلتر انتخاب‌شده یافت نشد.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>شناسه</th>
              <th>کاربر</th>
              <th>عملیات</th>
              <th>هدف</th>
              <th>IP</th>
              <th>زمان (شمسی)</th>
              <th>جزئیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($logs as $row): ?>
              <tr>
                <td><?= View::faNum((int) $row['id']) ?></td>
                <td><strong><?= View::e($row['username']) ?></strong></td>
                <td><span class="badge badge--neutral mono"><?= View::e($row['action']) ?></span></td>
                <td class="mono"><?= View::e($row['target_type']) ?><?= !empty($row['target_id']) ? ': ' . View::e($row['target_id']) : '' ?></td>
                <td class="mono"><?= View::e($row['ip_address']) ?></td>
                <td><?= View::e(JalaliDate::formatDateTime($row['created_at'], $timezone, false)) ?></td>
                <td class="mono"><?= View::e($row['details_json']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

<?php else: ?>
  <div class="grid-stats">
    <div class="stat-card">
      <span class="stat-label">نسخهٔ PHP</span>
      <span class="stat-value mono"><?= View::e($phpVersion ?? '') ?></span>
      <span class="stat-meta">
        <span class="badge <?= !empty($phpOk) ? 'badge--ok' : 'badge--err' ?>"><?= !empty($phpOk) ? 'سازگار (۸.۱+)' : 'نیاز به ارتقا' ?></span>
      </span>
    </div>

    <div class="stat-card">
      <span class="stat-label">وضعیت HTTPS</span>
      <span class="stat-value">
        <span class="badge <?= !empty($isHttps) ? 'badge--ok' : 'badge--warn' ?>"><?= !empty($isHttps) ? 'امن (HTTPS فعال)' : 'غیرHTTPS' ?></span>
      </span>
      <span class="stat-meta">الگوریتم رمز: <?= View::e($passwordAlgo ?? '') ?></span>
    </div>

    <div class="stat-card">
      <span class="stat-label">وضعیت قفل نصب</span>
      <span class="stat-value">
        <span class="badge <?= !empty($setupLocked) ? 'badge--ok' : 'badge--err' ?>"><?= !empty($setupLocked) ? 'setup.lock فعال' : 'قفل‌نشده' ?></span>
      </span>
      <span class="stat-meta">SQLite v<?= View::e($sqliteVersion ?? '') ?></span>
    </div>

    <div class="stat-card">
      <span class="stat-label">زمان رسمی تهران (Asia/Tehran)</span>
      <span class="stat-value stat-value--compact"><?= View::e($tehranJalali ?? '') ?></span>
      <span class="stat-meta mono"><?= View::e($tehranGregorian ?? '') ?> • TZ: <?= View::e($configuredTz ?? '') ?></span>
    </div>
  </div>

  <div class="grid-2">
    <section class="card">
      <div class="card-head">
        <h2 class="card-title">افزونه‌های PHP</h2>
      </div>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>افزونه</th>
              <th>کاربرد</th>
              <th>وضعیت</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach (($extensionsStatus ?? []) as $ext): ?>
              <tr>
                <td class="mono"><strong><?= View::e($ext['name']) ?></strong></td>
                <td><?= View::e($ext['desc']) ?></td>
                <td>
                  <?php if (!empty($ext['loaded'])): ?>
                    <span class="badge badge--ok">فعال</span>
                  <?php elseif (empty($ext['required'])): ?>
                    <span class="badge badge--warn">غیرفعال (اختیاری)</span>
                  <?php else: ?>
                    <span class="badge badge--err">غیرفعال</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <section class="card">
      <div class="card-head">
        <h2 class="card-title">مسیرها و دسترسی نوشتن</h2>
      </div>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>مسیر</th>
              <th>وضعیت</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach (($pathsStatus ?? []) as $p): ?>
              <tr>
                <td>
                  <strong><?= View::e($p['label']) ?></strong>
                  <div class="field-hint mono break-all"><?= View::e($p['path']) ?></div>
                  <div class="field-hint"><?= View::e($p['note']) ?></div>
                </td>
                <td>
                  <?php if ($p['writable']): ?>
                    <span class="badge badge--ok">قابل نوشتن</span>
                  <?php else: ?>
                    <span class="badge badge--err">غیرقابل نوشتن</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <?php if (!empty($debugMode)): ?>
    <div class="alert alert--warning" role="status">
      <div>
        <strong>حالت عیب‌یابی (Debug Mode) هم‌اکنون روشن است.</strong>
        <span class="field-hint">پس از بررسی و رفع خطاها، از بخش <a href="<?= View::e(Router::url($config, 'settings')) ?>">تنظیمات عمومی</a> آن را خاموش کنید.</span>
      </div>
    </div>
  <?php endif; ?>

  <?php
  $selfTests = is_array($selfTests ?? null) ? $selfTests : [];
  $selfTestPassed = 0;
  foreach ($selfTests as $stItem) {
      if (!empty($stItem['ok'])) {
          $selfTestPassed++;
      }
  }
  $selfTestTotal = count($selfTests);
  $selfTestAllOk = $selfTestTotal > 0 && $selfTestPassed === $selfTestTotal;
  ?>
  <section class="card">
    <div class="card-head">
      <h2 class="card-title">خودآزمون مسیرها و زیرساخت (فقط خواندنی)</h2>
      <span class="badge <?= $selfTestAllOk ? 'badge--ok' : 'badge--err' ?>">
        <?= View::faNum($selfTestPassed) ?> از <?= View::faNum($selfTestTotal) ?> مورد موفق
      </span>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>بخش</th>
            <th>مورد بررسی</th>
            <th>جزئیات</th>
            <th>نتیجه</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($selfTests as $stItem): ?>
            <tr>
              <td><?= View::e((string) ($stItem['group'] ?? '')) ?></td>
              <td class="mono"><strong><?= View::e((string) ($stItem['name'] ?? '')) ?></strong></td>
              <td><?= View::e((string) ($stItem['detail'] ?? '')) ?></td>
              <td>
                <span class="badge <?= !empty($stItem['ok']) ? 'badge--ok' : 'badge--err' ?>">
                  <?= !empty($stItem['ok']) ? 'سالم' : 'خطا' ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <?php
  $logInfo = is_array($logInfo ?? null) ? $logInfo : ['path' => '', 'exists' => false, 'readable' => false, 'lines' => []];
  $logLines = is_array($logInfo['lines'] ?? null) ? $logInfo['lines'] : [];
  $logPath = (string) ($logInfo['path'] ?? '');
  ?>
  <section class="card">
    <div class="card-head">
      <h2 class="card-title">فایل لاگ پنل (۵۰ خط آخر)</h2>
      <?php if ($logPath !== ''): ?>
        <button type="button" class="btn btn--sm btn--secondary" data-copy-text="<?= View::e($logPath) ?>">کپی مسیر لاگ</button>
      <?php endif; ?>
    </div>
    <div class="card-body form-grid">
      <div>
        <span class="field-hint">مسیر دقیق فایل لاگ امروز:</span>
        <div class="mono mt-xs break-all"><?= View::e($logPath) ?></div>
      </div>

      <?php if (empty($logInfo['exists'])): ?>
        <div class="empty-state">هنوز فایل لاگی برای امروز ثبت نشده است (هیچ خطایی رخ نداده است).</div>
      <?php elseif (empty($logInfo['readable'])): ?>
        <div class="alert alert--error" role="alert">فایل لاگ وجود دارد اما مجوز خواندن ندارد.</div>
      <?php elseif ($logLines === []): ?>
        <div class="empty-state">فایل لاگ خالی است.</div>
      <?php else: ?>
        <pre class="code-box" dir="ltr"><?= View::e(implode("\n", $logLines)) ?></pre>
      <?php endif; ?>
    </div>
  </section>

  <section class="card">
    <div class="card-head">
      <h2 class="card-title">اطلاعات محیط اجرا</h2>
    </div>
    <div class="card-body">
      <table class="data-table">
        <tbody>
          <tr>
            <th>نرم‌افزار وب‌سرور</th>
            <td class="mono"><?= View::e($serverSoftware ?? '') ?></td>
          </tr>
          <tr>
            <th>منطقهٔ زمانی فعال PHP</th>
            <td class="mono"><?= View::e($serverTz ?? '') ?></td>
          </tr>
          <tr>
            <th>ریشهٔ سایت (Site Root)</th>
            <td class="mono"><?= View::e($config->siteRoot) ?></td>
          </tr>
          <tr>
            <th>نسخهٔ پنل</th>
            <td class="mono"><?= View::e(Config::APP_VERSION) ?></td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>
