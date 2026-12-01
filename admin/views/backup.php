<?php
/**
 * Full Backup, Verified Restore & cPanel Cron Automation (Phase 5: Layer B4).
 * Strict CSP compliance: zero inline scripts/styles.
 *
 * @var NdtAdmin\Core\Config $config
 * @var string $timezone
 * @var bool $zipAvailable
 * @var array<int, array<string, mixed>> $backups
 * @var string $cronToken
 * @var string $lastBackupAt
 * @var string $lastCronAt
 * @var string $lastCronStatus
 * @var string $baseUrl
 */

declare(strict_types=1);

use NdtAdmin\Core\Backup;
use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

$backupUrl = Router::url($config, 'backup');
$cliPath = $config->adminRoot . DIRECTORY_SEPARATOR . 'cron.php';
$cronHttpBase = (!str_contains($baseUrl, 'YOUR-DOMAIN.com') && $baseUrl !== '')
    ? rtrim($baseUrl, '/') . $config->adminBaseUrl . '/cron.php?token=' . $cronToken
    : 'https://YOUR-DOMAIN.com' . $config->adminBaseUrl . '/cron.php?token=' . $cronToken;
?>

<div class="page-header">
  <div>
    <h1 class="page-title">بکاپ کامل سایت، بازیابی و Cron خودکار</h1>
    <p class="page-subtitle">ایجاد آرشیو Zip شامل کل فایل‌های سایت و نسخهٔ سالم پایگاه داده SQLite همراه با امضای SHA-256، نگهداری ۱۴ نسخهٔ اخیر و بازیابی ایمن.</p>
  </div>
  <div class="page-actions">
    <form method="post" action="<?= View::e($backupUrl) ?>" class="inline-form">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="create_backup">
      <button type="submit" class="btn btn--primary" <?= $zipAvailable ? '' : 'disabled' ?>>
        ایجاد بکاپ کامل جدید
      </button>
    </form>
  </div>
</div>

<?php if (!$zipAvailable): ?>
  <div class="alert alert--error" role="alert">
    افزونهٔ <code>ZipArchive</code> در PHP فعال نیست؛ برای ساخت و بازیابی بکاپ‌های Zip فعال‌سازی <code>ext-zip</code> در هاست cPanel ضروری است.
  </div>
<?php endif; ?>

<!-- Backup KPIs -->
<section class="stats-grid" aria-label="وضعیت بکاپ‌ها">
  <article class="stat-card">
    <div class="stat-card-top">
      <span class="stat-label">آرشیوهای موجود</span>
      <span class="badge badge--info">سقف نگهداری: <?= View::faNum(Backup::MAX_ARCHIVES) ?></span>
    </div>
    <div class="stat-value"><?= View::faNum(count($backups)) ?></div>
    <div class="text-sm text-muted">فایل بکاپ Zip تأییدشده</div>
  </article>

  <article class="stat-card">
    <div class="stat-card-top">
      <span class="stat-label">آخرین بکاپ کامل</span>
      <span class="badge <?= $lastBackupAt !== '' ? 'badge--ok' : 'badge--warn' ?>">
        <?= $lastBackupAt !== '' ? 'ثبت‌شده' : 'انجام نشده' ?>
      </span>
    </div>
    <div class="stat-value stat-value--compact">
      <?= $lastBackupAt !== '' ? View::e(JalaliDate::formatDateTime($lastBackupAt, $timezone, true)) : '—' ?>
    </div>
  </article>

  <article class="stat-card">
    <div class="stat-card-top">
      <span class="stat-label">آخرین اجرای Cron</span>
      <span class="badge <?= $lastCronAt !== '' ? 'badge--ok' : 'badge--neutral' ?>">
        <?= $lastCronAt !== '' ? 'فعال' : 'تنظیم‌نشده' ?>
      </span>
    </div>
    <div class="stat-value stat-value--compact">
      <?= $lastCronAt !== '' ? View::e(JalaliDate::formatDateTime($lastCronAt, $timezone, true)) : '—' ?>
    </div>
    <?php if ($lastCronStatus !== ''): ?>
      <div class="text-sm text-muted"><?= View::e($lastCronStatus) ?></div>
    <?php endif; ?>
  </article>
</section>

<!-- Backup Archives Table -->
<section class="card">
  <div class="card-head">
    <h2 class="card-title">فهرست بکاپ‌های کامل (نگهداری خودکار <?= View::faNum(Backup::MAX_ARCHIVES) ?> نسخهٔ اخیر)</h2>
  </div>
  <?php if ($backups === []): ?>
    <div class="card-body text-muted">هنوز هیچ بکاپ کاملی ایجاد نشده است. از دکمهٔ «ایجاد بکاپ کامل جدید» در بالا استفاده کنید.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>نام فایل بکاپ</th>
            <th>منشأ</th>
            <th>تعداد فایل</th>
            <th>حجم</th>
            <th>زمان ایجاد</th>
            <th>عملیات</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($backups as $bk): ?>
            <?php
              $fn = (string) $bk['filename'];
              $mb = number_format(((int) $bk['size_bytes']) / (1024 * 1024), 2);
            ?>
            <tr>
              <td class="mono text-sm"><?= View::e($fn) ?></td>
              <td><span class="badge badge--neutral"><?= View::e((string) ($bk['trigger'] ?? 'manual')) ?></span></td>
              <td class="text-sm"><?= View::faNum((int) ($bk['files_count'] ?? 0)) ?></td>
              <td class="text-sm mono"><?= View::e($mb) ?> MB</td>
              <td class="text-sm"><?= View::e(JalaliDate::formatDateTime((string) $bk['created_at'], $timezone, true)) ?></td>
              <td>
                <div class="row-actions">
                  <form method="post" action="<?= View::e($backupUrl) ?>" class="inline-form">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="download_backup">
                    <input type="hidden" name="filename" value="<?= View::e($fn) ?>">
                    <button type="submit" class="btn btn--sm btn--secondary">دانلود امن (یک‌بارمصرف)</button>
                  </form>

                  <form method="post" action="<?= View::e($backupUrl) ?>" class="inline-form" data-confirm="هشدار مهم: همهٔ فایل‌های عمومی سایت و پایگاه داده به وضعیت بکاپ «<?= View::e($fn) ?>» بازگردانده می‌شوند (پیش از آن یک بکاپ ایمنی خودکار گرفته خواهد شد). ادامه می‌دهید؟">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="restore_backup">
                    <input type="hidden" name="filename" value="<?= View::e($fn) ?>">
                    <button type="submit" class="btn btn--sm btn--primary" <?= $zipAvailable ? '' : 'disabled' ?>>بازیابی کامل</button>
                  </form>

                  <form method="post" action="<?= View::e($backupUrl) ?>" class="inline-form" data-confirm="آیا فایل بکاپ «<?= View::e($fn) ?>» حذف شود؟">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="delete_backup">
                    <input type="hidden" name="filename" value="<?= View::e($fn) ?>">
                    <button type="submit" class="btn btn--sm btn--danger">حذف</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- cPanel Cron Setup Card inside Progressive Disclosure -->
<details class="adv-accordion">
  <summary>تنظیمات پیشرفتهٔ زمان‌بندی خودکار در cPanel (Cron Job)</summary>
  <div class="adv-accordion-body stack-md">
    <div class="row-actions row-actions--between">
      <h2 class="card-title">تنظیم زمان‌بندی خودکار در cPanel (Cron Job)</h2>
      <form method="post" action="<?= View::e($backupUrl) ?>" class="inline-form" data-confirm="با ساخت توکن جدید Cron، نشانی قبلی دیگر کار نخواهد کرد. ادامه می‌دهید؟">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="rotate_cron_token">
        <button type="submit" class="btn btn--sm btn--secondary">تغییر توکن Cron</button>
      </form>
    </div>
    <p class="m-0 text-sm">
      اسکریپت <code>admin/cron.php</code> هنگام اجرا بکاپ دوره‌ای، بررسی سلامت SQLite، پاکسازی توکن‌های منقضی‌شده و بازسازی Sitemap را انجام می‌دهد. در بخش <strong>Cron Jobs</strong> پنل cPanel یکی از دو دستور زیر را روی اجرای روزانه (مثلاً ساعت ۰۳:۰۰ بامداد) تنظیم کنید:
    </p>

    <div class="field">
      <label>روش ۱ — اجرای مستقیم PHP CLI (پیشنهادی در cPanel):</label>
      <input class="input mono text-sm" type="text" readonly dir="ltr" value="0 3 * * * /usr/local/bin/php -q <?= View::e($cliPath) ?>">
    </div>

    <div class="field">
      <label>روش ۲ — فراخوانی امن HTTP با توکن اختصاصی:</label>
      <input class="input mono text-sm" type="text" readonly dir="ltr" value="0 3 * * * curl -fsS &quot;<?= View::e($cronHttpBase) ?>&quot; >/dev/null 2>&1">
    </div>
  </div>
</details>
