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
/** @var array<string, int> $inquiryStats */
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
$inquiryNew = (int) ($inquiryStats['new'] ?? 0);
$inquiryActive = (int) ($inquiryStats['all_active'] ?? 0);
$inquiryVisit = (int) ($inquiryStats['visit_scheduled'] ?? 0);
?>

<div class="page-header">
  <div>
    <h1 class="page-title">پیشخوان مدیریت سایت</h1>
    <p class="page-subtitle">محصولات، مقالات و متن صفحات را ویرایش کنید و در پایان از بخش «انتشار روی سایت» همه را با هم به‌روز کنید.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn--primary" href="<?= View::e(Router::url($config, 'publish')) ?>">
      انتشار روی سایت<?= $totalPending > 0 ? ' (' . View::faNum($totalPending) . ')' : '' ?>
    </a>
  </div>
</div>

<?php if ($inquiryNew > 0): ?>
  <div class="alert alert--info" role="status">
    <div>
      <strong><?= View::faNum($inquiryNew) ?> درخواست مشاوره یا بازدید جدید در انتظار بررسی است</strong>
      <p class="page-subtitle">درخواست‌های ارسالی کاربران از سایت در بخش «درخواست‌ها» آمادهٔ تماس و ثبت گزارش پیگیری هستند.</p>
    </div>
    <a class="btn btn--sm btn--primary" href="<?= View::e(Router::url($config, 'inquiries', ['status' => 'new'])) ?>">بررسی درخواست‌ها</a>
  </div>
<?php endif; ?>

<?php if ($totalPending > 0): ?>
  <div class="alert alert--warn" role="status">
    <div>
      <strong><?= View::faNum($totalPending) ?> تغییر آمادهٔ انتشار روی سایت است</strong>
      <p class="page-subtitle">
        <?php
          $pendingParts = [];
          foreach ($pendingModules as $mInfo) {
              $cnt = (int) ($mInfo['count'] ?? 0);
              if ($cnt > 0) {
                  $pendingParts[] = (string) ($mInfo['label'] ?? '') . ': ' . JalaliDate::toPersianDigits($cnt);
              }
          }
          echo View::e($pendingParts !== [] ? implode(' • ', $pendingParts) : 'تغییرات جدید برای نمایش در سایت آماده هستند.');
        ?>
      </p>
    </div>
    <a class="btn btn--sm btn--primary" href="<?= View::e(Router::url($config, 'publish')) ?>">انتشار روی سایت</a>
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
    <p class="helper-note">عنوان، مشخصات فنی و تصاویر محصولات را ساده و مستقیم ویرایش کنید.</p>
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
    <p class="helper-note">متن صفحات و اطلاعات تماس را ویرایش کرده و با یک کلیک روی کل سایت منتشر کنید.</p>
    <div class="row-actions">
      <a class="btn btn--sm btn--secondary" href="<?= View::e(Router::url($config, 'content')) ?>">متن صفحات</a>
      <a class="btn btn--sm btn--primary" href="<?= View::e(Router::url($config, 'publish')) ?>">انتشار روی سایت</a>
    </div>
  </article>
</section>

<section class="grid-stats" aria-label="نمای کلی">
  <article class="stat-card">
    <span class="stat-label">درخواست‌های مشاوره و بازدید</span>
    <span class="stat-value">
      <?php if ($inquiryNew > 0): ?>
        <span class="badge badge--info"><?= View::faNum($inquiryNew) ?> جدید</span>
      <?php else: ?>
        <?= View::faNum($inquiryActive) ?> فعال
      <?php endif; ?>
    </span>
    <span class="stat-meta">
      <a href="<?= View::e(Router::url($config, 'inquiries')) ?>">مدیریت درخواست‌ها (کل فعال: <?= View::faNum($inquiryActive) ?> • بازدید: <?= View::faNum($inquiryVisit) ?>) ↗</a>
    </span>
  </article>

  <article class="stat-card">
    <span class="stat-label">محصولات و مقالات</span>
    <span class="stat-value"><?= View::faNum($stats['products']) ?> / <?= View::faNum((int) ($articleStats['published'] ?? $stats['articles'])) ?></span>
    <span class="stat-meta">
      <a href="<?= View::e(Router::url($config, 'products')) ?>">محصولات ↗</a>
      •
      <a href="<?= View::e(Router::url($config, 'articles')) ?>">مقالات (<?= View::faNum((int) ($articleStats['draft'] ?? 0)) ?> پیش‌نویس) ↗</a>
    </span>
  </article>

  <article class="stat-card">
    <span class="stat-label">وضعیت انتشار سایت</span>
    <span class="stat-value">
      <?php if ($totalPending === 0): ?>
        <span class="badge badge--ok">همگام ✓</span>
      <?php else: ?>
        <span class="badge badge--warn"><?= View::faNum($totalPending) ?> تغییر در انتظار</span>
      <?php endif; ?>
    </span>
    <span class="stat-meta"><a href="<?= View::e(Router::url($config, 'publish')) ?>">رفتن به صفحهٔ انتشار ↗</a></span>
  </article>

  <article class="stat-card">
    <span class="stat-label">کیفیت و سئو</span>
    <span class="stat-value">
      <span class="badge <?= $seoCritical > 0 ? 'badge--err' : ($seoScore >= 90 ? 'badge--ok' : 'badge--warn') ?>">
        <?= View::faNum($seoScore) ?> / ۱۰۰
      </span>
    </span>
    <span class="stat-meta">
      <a href="<?= View::e(Router::url($config, 'quality')) ?>">
        <?= View::faNum($seoCritical) ?> خطا • <?= View::faNum($seoWarnings) ?> یادآوری ↗
      </a>
    </span>
  </article>

  <article class="stat-card">
    <span class="stat-label">نسخهٔ پشتیبان</span>
    <span class="stat-value">
      <?php if ($backupsCount > 0): ?>
        <span class="badge badge--ok"><?= View::faNum($backupsCount) ?> نسخه</span>
      <?php else: ?>
        <span class="badge badge--warn">بدون بکاپ</span>
      <?php endif; ?>
    </span>
    <span class="stat-meta">
      <a href="<?= View::e(Router::url($config, 'backup')) ?>">
        <?= $lastBackupAt !== '' ? 'آخرین: ' . View::e(JalaliDate::formatDateTime($lastBackupAt, $timezone, false)) : 'ساخت بکاپ ↗' ?>
      </a>
    </span>
  </article>
</section>

<!-- Collapsed Technical Details -->
<details class="adv-accordion" aria-label="جزئیات و ابزارهای فنی">
  <summary>
    <span>چک‌لیست فنی، وضعیت سرور و گزارش فعالیت‌ها</span>
    <span class="badge <?= $launchReadyCount === $launchTotalCount ? 'badge--ok' : 'badge--warn' ?>">
      <?= View::faNum($launchReadyCount) ?> / <?= View::faNum($launchTotalCount) ?> آماده
    </span>
  </summary>
  <div class="adv-accordion-body">
    <div class="row-actions">
      <form method="post" action="<?= View::e(Router::url($config, 'dashboard')) ?>" class="inline-form">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="rescan">
        <button type="submit" class="btn btn--sm btn--secondary">اسکن مجدد صفحات</button>
      </form>
      <form method="post" action="<?= View::e(Router::url($config, 'dashboard')) ?>" class="inline-form">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="rebuild_sitemap">
        <button type="submit" class="btn btn--sm btn--secondary" data-confirm="آیا فایل sitemap.xml بازتولید شود؟">بازتولید Sitemap</button>
      </form>
      <a class="btn btn--sm btn--secondary" href="<?= View::e(Router::url($config, 'sitemap')) ?>">وضعیت Sitemap</a>
    </div>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>معیار بررسی</th>
            <th>وضعیت</th>
            <th>جزئیات</th>
            <th>اقدام</th>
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
                  <span class="badge badge--warn">بررسی</span>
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

    <div class="grid-2">
      <section class="card">
        <div class="card-head">
          <h2 class="card-title">اطلاعات پایه و امنیت</h2>
          <a class="btn btn--sm btn--secondary" href="<?= View::e(Router::url($config, 'security')) ?>">امنیت</a>
        </div>
        <div class="card-body">
          <table class="data-table">
            <tbody>
              <tr>
                <th>دامنهٔ سایت</th>
                <td class="mono"><?= View::e($baseUrl ?: 'ثبت‌نشده') ?></td>
              </tr>
              <tr>
                <th>تعداد صفحات ثبت‌شده</th>
                <td><?= View::faNum($stats['total']) ?> (<?= View::faNum($stats['fa']) ?> فارسی / <?= View::faNum($stats['en']) ?> انگلیسی)</td>
              </tr>
              <tr>
                <th>دستگاه‌های متصل</th>
                <td><?= View::faNum($deviceCount) ?> دستگاه • ۲FA: <span class="badge <?= $totpEnabled ? 'badge--ok' : 'badge--neutral' ?>"><?= $totpEnabled ? 'فعال' : 'اختیاری' ?></span></td>
              </tr>
              <tr>
                <th>وضعیت Sitemap</th>
                <td><?= $sitemapExists && !$sitemapHasPlaceholder ? 'آماده و معتبر' : 'نیاز به بازتولید' ?></td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="card">
        <div class="card-head">
          <h2 class="card-title">آخرین فعالیت‌ها</h2>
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
                  <th>زمان</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($recentLogs as $log): ?>
                  <tr>
                    <td>
                      <span class="badge badge--neutral mono"><?= View::e($log['action']) ?></span>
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
  </div>
</details>
