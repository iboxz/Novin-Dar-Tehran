<?php
declare(strict_types=1);

use NdtAdmin\Core\Config;
use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

/** @var Config $config */
/** @var array<string, mixed> $stats */
/** @var array<string, int> $articleStats */
/** @var array<string, string> $settings */
/** @var array<int, array<string, string>> $warnings */
/** @var array<int, array<string, mixed>> $recentLogs */
/** @var int $deviceCount */
/** @var bool $sitemapHasPlaceholder */
/** @var bool $sitemapExists */
/** @var string $timezone */
/** @var array<string, mixed> $pendingSummary */
/** @var array<string, mixed> $siteAudit */
/** @var int $backupsCount */
/** @var string $lastBackupAt */
/** @var string $lastBackupFile */
/** @var string $lastCronAt */
/** @var array<int, array<string, mixed>> $launchChecklist */
/** @var int $launchReadyCount */
/** @var int $launchTotalCount */
/** @var bool $totpEnabled */

$baseUrl = $settings['base_url'] ?? '';
$lastBuild = $settings['last_sitemap_build'] ?? '';
$totalPending = (int) ($pendingSummary['total_pending_items'] ?? 0);
$pendingModules = (array) ($pendingSummary['modules'] ?? []);
$seoScore = (int) ($siteAudit['score'] ?? 100);
$seoCritical = count((array) ($siteAudit['critical'] ?? []));
$seoWarnings = count((array) ($siteAudit['warnings'] ?? []));
?>

<div class="page-header">
  <div>
    <h1 class="page-title">داشبورد وضعیت سایت</h1>
    <p class="page-subtitle">نمای کلی انتشار یکپارچه، امتیاز سئو و کیفیت، بکاپ کامل و چک‌لیست آماده‌سازی برای استقرار</p>
  </div>
  <div class="page-actions">
    <form method="post" action="<?= View::e(Router::url($config, 'dashboard')) ?>">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="rescan">
      <button type="submit" class="btn btn--secondary">اسکن مجدد صفحات</button>
    </form>
    <form method="post" action="<?= View::e(Router::url($config, 'dashboard')) ?>">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="rebuild_sitemap">
      <button type="submit" class="btn btn--secondary" data-confirm="آیا فایل sitemap.xml از روی صفحات فعلی بازتولید و ذخیره شود؟">بازتولید Sitemap</button>
    </form>
    <a class="btn btn--primary" href="<?= View::e(Router::url($config, 'publish')) ?>">
      مرکز انتشار یکپارچه<?= $totalPending > 0 ? ' (' . View::faNum($totalPending) . ')' : '' ?>
    </a>
  </div>
</div>

<?php if ($totalPending > 0): ?>
  <div class="alert alert--warn" role="status">
    <div>
      <strong><?= View::faNum($totalPending) ?> تغییر منتشرنشده در سایت در انتظار انتشار یکپارچه است</strong>
      <p class="page-subtitle">
        <?php
          $pendingParts = [];
          foreach ($pendingModules as $mInfo) {
              $cnt = (int) ($mInfo['count'] ?? 0);
              if ($cnt > 0) {
                  $pendingParts[] = (string) ($mInfo['label'] ?? '') . ': ' . JalaliDate::toPersianDigits($cnt);
              }
          }
          echo View::e($pendingParts !== [] ? implode(' • ', $pendingParts) : 'تغییرات جدید برای اعمال در فایل‌های عمومی آماده است.');
        ?>
      </p>
    </div>
    <a class="btn btn--sm btn--primary" href="<?= View::e(Router::url($config, 'publish')) ?>">پیش‌نمایش و انتشار یکپارچه</a>
  </div>
<?php endif; ?>

<?php if ($warnings !== []): ?>
  <section class="form-grid" aria-label="هشدارهای سلامت سایت">
    <?php foreach ($warnings as $warn): ?>
      <div class="alert alert--<?= View::e($warn['level']) ?>" role="status">
        <div>
          <strong><?= View::e($warn['title']) ?></strong>
          <p class="page-subtitle"><?= View::e($warn['text']) ?></p>
        </div>
        <a class="btn btn--sm btn--secondary" href="<?= View::e($warn['action_url']) ?>"><?= View::e($warn['action_label']) ?></a>
      </div>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<section class="quickstart-grid" aria-label="شروع سریع مدیریت سایت">
  <article class="quickstart-card">
    <span class="quickstart-step">۱</span>
    <h2 class="card-title">محصولات و خدمات</h2>
    <p class="helper-note">عنوان، قیمت مشاوره، مشخصات فنی و تصاویر محصولات را ساده و مستقیم ویرایش کنید.</p>
    <div class="row-actions">
      <a class="btn btn--sm btn--secondary" href="<?= View::e(Router::url($config, 'products')) ?>">لیست محصولات</a>
      <a class="btn btn--sm btn--primary" href="<?= View::e(Router::url($config, 'products', ['action' => 'new'])) ?>">+ محصول جدید</a>
    </div>
  </article>

  <article class="quickstart-card">
    <span class="quickstart-step">۲</span>
    <h2 class="card-title">مقالات و راهنماها</h2>
    <p class="helper-note">مقالات آموزشی جدید بنویسید یا مطالب موجود را بدون نیاز به کدنویسی ویرایش کنید.</p>
    <div class="row-actions">
      <a class="btn btn--sm btn--secondary" href="<?= View::e(Router::url($config, 'articles')) ?>">لیست مقالات</a>
      <a class="btn btn--sm btn--primary" href="<?= View::e(Router::url($config, 'articles', ['action' => 'new'])) ?>">+ مقالهٔ جدید</a>
    </div>
  </article>

  <article class="quickstart-card">
    <span class="quickstart-step">۳</span>
    <h2 class="card-title">متن صفحات و انتشار</h2>
    <p class="helper-note">متون صفحهٔ اصلی و تماس را تغییر دهید و با یک کلیک روی سایت عمومی منتشر کنید.</p>
    <div class="row-actions">
      <a class="btn btn--sm btn--secondary" href="<?= View::e(Router::url($config, 'content')) ?>">متن صفحات</a>
      <a class="btn btn--sm btn--primary" href="<?= View::e(Router::url($config, 'publish')) ?>">انتشار روی سایت</a>
    </div>
  </article>
</section>

<section class="grid-stats" aria-label="آمار کلی">
  <article class="stat-card">
    <span class="stat-label">کل صفحات ثبت‌شده</span>
    <span class="stat-value"><?= View::faNum($stats['total']) ?></span>
    <span class="stat-meta"><?= View::faNum($stats['indexable']) ?> قابل ایندکس • <?= View::faNum($stats['noindex']) ?> noindex</span>
  </article>

  <article class="stat-card">
    <span class="stat-label">محصولات و مقالات فنی</span>
    <span class="stat-value"><?= View::faNum($stats['products']) ?> / <?= View::faNum((int) ($articleStats['published'] ?? $stats['articles'])) ?></span>
    <span class="stat-meta">
      <a href="<?= View::e(Router::url($config, 'products')) ?>">محصولات ↗</a>
      •
      <a href="<?= View::e(Router::url($config, 'articles')) ?>">مقالات (<?= View::faNum((int) ($articleStats['draft'] ?? 0)) ?> پیش‌نویس) ↗</a>
    </span>
  </article>

  <article class="stat-card">
    <span class="stat-label">امتیاز کیفیت و سئو</span>
    <span class="stat-value">
      <span class="badge <?= $seoCritical > 0 ? 'badge--err' : ($seoScore >= 90 ? 'badge--ok' : 'badge--warn') ?>">
        <?= View::faNum($seoScore) ?> / ۱۰۰
      </span>
    </span>
    <span class="stat-meta">
      <a href="<?= View::e(Router::url($config, 'quality')) ?>">
        <?= View::faNum($seoCritical) ?> بحرانی • <?= View::faNum($seoWarnings) ?> هشدار ↗
      </a>
    </span>
  </article>

  <article class="stat-card">
    <span class="stat-label">انتشار یکپارچه</span>
    <span class="stat-value">
      <?php if ($totalPending === 0): ?>
        <span class="badge badge--ok">همگام</span>
      <?php else: ?>
        <span class="badge badge--warn"><?= View::faNum($totalPending) ?> در انتظار</span>
      <?php endif; ?>
    </span>
    <span class="stat-meta"><a href="<?= View::e(Router::url($config, 'publish')) ?>">باز کردن مرکز انتشار ↗</a></span>
  </article>

  <article class="stat-card">
    <span class="stat-label">وضعیت Sitemap</span>
    <span class="stat-value">
      <?php if (!$sitemapExists): ?>
        <span class="badge badge--err">مفقود</span>
      <?php elseif ($sitemapHasPlaceholder): ?>
        <span class="badge badge--warn">دارای دامنه نمونه</span>
      <?php else: ?>
        <span class="badge badge--ok">آماده و معتبر</span>
      <?php endif; ?>
    </span>
    <span class="stat-meta">
      <a href="<?= View::e(Router::url($config, 'sitemap')) ?>">
        <?= $lastBuild !== '' ? 'آخرین تولید: ' . View::e(JalaliDate::formatDateTime($lastBuild, $timezone, false)) : 'مدیریت Sitemap و Robots ↗' ?>
      </a>
    </span>
  </article>

  <article class="stat-card">
    <span class="stat-label">بکاپ کامل و Cron</span>
    <span class="stat-value">
      <?php if ($backupsCount > 0): ?>
        <span class="badge badge--ok"><?= View::faNum($backupsCount) ?> آرشیو</span>
      <?php else: ?>
        <span class="badge badge--warn">بدون بکاپ</span>
      <?php endif; ?>
    </span>
    <span class="stat-meta">
      <a href="<?= View::e(Router::url($config, 'backup')) ?>">
        <?= $lastBackupAt !== '' ? 'آخرین بکاپ: ' . View::e(JalaliDate::formatDateTime($lastBackupAt, $timezone, false)) : 'ایجاد بکاپ Zip ↗' ?>
      </a>
    </span>
  </article>
</section>

<details class="adv-accordion" aria-label="چک‌لیست آماده‌سازی برای انتشار">
  <summary>
    <span>چک‌لیست فنی آماده‌سازی سایت (<?= View::faNum($launchReadyCount) ?> از <?= View::faNum($launchTotalCount) ?> مورد آماده)</span>
    <span class="badge <?= $launchReadyCount === $launchTotalCount ? 'badge--ok' : 'badge--warn' ?>">
      <?= View::faNum($launchReadyCount) ?> / <?= View::faNum($launchTotalCount) ?>
    </span>
  </summary>
  <div class="adv-accordion-body">
  <p class="page-subtitle m-0">بررسی خودکار پیش‌نیازهای دامنه، محتوا، سئو، بکاپ و امنیت پیش از معرفی سایت</p>
  <div class="table-wrap">
    <table class="data-table">
      <thead>
        <tr>
          <th>معیار بررسی</th>
          <th>وضعیت</th>
          <th>جزئیات</th>
          <th>اقدام سریع</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($launchChecklist as $chk): ?>
          <tr>
            <td><strong><?= View::e((string) $chk['label']) ?></strong></td>
            <td>
              <?php if (!empty($chk['ok'])): ?>
                <span class="badge badge--ok">آماده</span>
              <?php elseif (($chk['level'] ?? '') === 'err'): ?>
                <span class="badge badge--err">اقدام لازم</span>
              <?php else: ?>
                <span class="badge badge--warn">نیاز به بررسی</span>
              <?php endif; ?>
            </td>
            <td class="text-sm text-muted"><?= View::e((string) $chk['detail']) ?></td>
            <td>
              <a class="btn btn--sm btn--secondary" href="<?= View::e((string) $chk['action_url']) ?>">
                <?= View::e((string) $chk['action_label']) ?>
              </a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  </div>
</details>

<div class="grid-2">
  <section class="card">
    <div class="card-head">
      <h2 class="card-title">اطلاعات پایه و امنیت</h2>
      <a class="btn btn--sm btn--secondary" href="<?= View::e(Router::url($config, 'security')) ?>">مدیریت امنیت</a>
    </div>
    <div class="card-body">
      <table class="data-table">
        <tbody>
          <tr>
            <th>دامنهٔ پایهٔ سایت</th>
            <td class="mono"><?= View::e($baseUrl ?: 'ثبت‌نشده') ?></td>
          </tr>
          <tr>
            <th>توزیع زبان صفحات</th>
            <td><?= View::faNum($stats['fa']) ?> فارسی / <?= View::faNum($stats['en']) ?> انگلیسی</td>
          </tr>
          <tr>
            <th>دستگاه‌های فعال متصل</th>
            <td><?= View::faNum($deviceCount) ?> دستگاه دائمی • ۲FA: <span class="badge <?= $totpEnabled ? 'badge--ok' : 'badge--neutral' ?>"><?= $totpEnabled ? 'فعال' : 'اختیاری' ?></span></td>
          </tr>
          <tr>
            <th>آخرین اجرای Cron</th>
            <td><?= $lastCronAt !== '' ? View::e(JalaliDate::formatDateTime($lastCronAt, $timezone, false)) : 'هنوز اجرا نشده' ?></td>
          </tr>
          <tr>
            <th>مسیر ذخیره‌سازی</th>
            <td>
              <span class="badge <?= $config->storageIsExternal ? 'badge--ok' : 'badge--warn' ?>">
                <?= $config->storageIsExternal ? 'خارج از وب‌روت (../ndt-data)' : 'admin/storage (محافظت‌شده)' ?>
              </span>
            </td>
          </tr>
          <tr>
            <th>آخرین اسکن Registry</th>
            <td><?= View::e(JalaliDate::formatDateTime($stats['last_scanned'], $timezone)) ?></td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>

  <section class="card">
    <div class="card-head">
      <h2 class="card-title">آخرین فعالیت‌های ثبت‌شده</h2>
      <a class="btn btn--sm btn--secondary" href="<?= View::e(Router::url($config, 'audit')) ?>">مشاهدهٔ همه</a>
    </div>
    <?php if ($recentLogs === []): ?>
      <div class="empty-state">هنوز فعالیتی ثبت نشده است.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>عملیات</th>
              <th>کاربر</th>
              <th>زمان (شمسی)</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($recentLogs as $log): ?>
              <tr>
                <td>
                  <span class="badge badge--neutral mono"><?= View::e($log['action']) ?></span>
                  <?php if (!empty($log['target_id'])): ?>
                    <span class="stat-meta mono"><?= View::e($log['target_id']) ?></span>
                  <?php endif; ?>
                </td>
                <td><?= View::e($log['username']) ?></td>
                <td><?= View::e(JalaliDate::formatDateTime($log['created_at'], $timezone, false)) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>
