<?php
/**
 * Site-Wide Quality Audit, GD Image Optimizer, Custom 301 Redirects & IndexNow (Phase 5: Layers B2 & B3).
 * Strict CSP compliance: zero inline scripts/styles.
 *
 * @var NdtAdmin\Core\Config $config
 * @var string $timezone
 * @var array<string, mixed> $auditReport
 * @var array<int, array<string, mixed>> $seoRedirects
 * @var array<int, array<string, mixed>> $redirectIssues
 * @var bool $indexnowEnabled
 * @var string $indexnowKey
 * @var string $indexnowStatus
 * @var string $baseUrl
 */

declare(strict_types=1);

use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

$qualityUrl = Router::url($config, 'quality');
$publishSeoUrl = Router::url($config, 'publish', ['scopes' => ['seo']]);

$score = (int) ($auditReport['score'] ?? 0);
$pagesChecked = (int) ($auditReport['pages_checked'] ?? 0);
$stubSkipped = !empty($auditReport['stub_skipped']);
$critical = (array) ($auditReport['critical'] ?? []);
$warnings = (array) ($auditReport['warnings'] ?? []);
$passed = (array) ($auditReport['passed'] ?? []);
$largeImages = (array) ($auditReport['large_images'] ?? []);
$orphanImages = (array) ($auditReport['orphan_images'] ?? []);
$mediaCaps = (array) ($auditReport['media_caps'] ?? []);
$gdEnabled = !empty($mediaCaps['gd']);

$scoreBadgeClass = $score >= 85 ? 'badge--ok' : ($score >= 60 ? 'badge--warn' : 'badge--err');
?>

<div class="page-header">
  <div>
    <h1 class="page-title">مرکز کیفیت، سلامت فنی و سئوی کل سایت</h1>
    <p class="page-subtitle">بررسی خودکار لینک‌های داخلی، تصاویر و متن جایگزین، تیترها، متا تگ‌ها، حجم رسانه، ریدایرکت‌های ۳۰۱ و IndexNow.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn--secondary" href="<?= View::e($qualityUrl) ?>">اسکن مجدد سایت</a>
    <a class="btn btn--primary" href="<?= View::e($publishSeoUrl) ?>">انتشار تغییرات سئو و ریدایرکت ↗</a>
  </div>
</div>

<div class="helper-banner" role="note">
  <span><strong>بررسی سلامت سایت:</strong> این صفحه لینک‌های شکسته، تصاویر حجیم و تنظیمات سئو را بررسی می‌کند تا پیش از انتشار مطمئن باشید سایت بدون خطاست.</span>
</div>

<?php if ($stubSkipped): ?>
  <div class="alert alert--info">
    فایل <code>index.html</code> در محیط توسعه استاب Vite است و از ممیزی HTML کنار گذاشته شد؛ در هاست اصلی cPanel صفحهٔ اصلی نیز به‌طور کامل ممیزی می‌شود.
  </div>
<?php endif; ?>

<!-- Score & Audit KPIs -->
<section class="stats-grid" aria-label="شاخص‌های سلامت سایت">
  <article class="stat-card">
    <div class="stat-card-top">
      <span class="stat-label">امتیاز کلی کیفیت</span>
      <span class="badge <?= View::e($scoreBadgeClass) ?>"><?= View::faNum($score) ?> / ۱۰۰</span>
    </div>
    <div class="stat-value"><?= View::faNum($score) ?>%</div>
    <div class="text-sm text-muted"><?= View::faNum($pagesChecked) ?> صفحهٔ عمومی بررسی‌شده</div>
  </article>

  <article class="stat-card">
    <div class="stat-card-top">
      <span class="stat-label">خطاهای بحرانی</span>
      <span class="badge <?= count($critical) > 0 ? 'badge--err' : 'badge--ok' ?>">
        <?= count($critical) > 0 ? 'نیازمند اصلاح' : 'سالم' ?>
      </span>
    </div>
    <div class="stat-value"><?= View::faNum(count($critical)) ?></div>
    <div class="text-sm text-muted">لینک شکسته، عنوان خالی، تصویر ناموجود</div>
  </article>

  <article class="stat-card">
    <div class="stat-card-top">
      <span class="stat-label">هشدارهای بهینه‌سازی</span>
      <span class="badge <?= count($warnings) > 0 ? 'badge--warn' : 'badge--ok' ?>">
        <?= count($warnings) > 0 ? 'قابل بهبود' : 'عالی' ?>
      </span>
    </div>
    <div class="stat-value"><?= View::faNum(count($warnings)) ?></div>
    <div class="text-sm text-muted">طول متا، alt، تکراری یا تصاویر حجیم</div>
  </article>

  <article class="stat-card">
    <div class="stat-card-top">
      <span class="stat-label">تصاویر بالای ۳۰۰ کیلوبایت</span>
      <span class="badge <?= $gdEnabled ? 'badge--ok' : 'badge--warn' ?>">
        <?= $gdEnabled ? 'GD فعال' : 'GD غیرفعال' ?>
      </span>
    </div>
    <div class="stat-value"><?= View::faNum(count($largeImages)) ?></div>
    <div class="text-sm text-muted"><?= View::faNum(count($orphanImages)) ?> تصویر بدون استفاده در کتابخانه</div>
  </article>
</section>

<!-- Passed Checks -->
<?php if ($passed !== []): ?>
  <section class="card card--tint">
    <div class="card-head">
      <h2 class="card-title">موارد تأییدشده</h2>
    </div>
    <div class="card-body">
      <ul class="list-clean">
        <?php foreach ($passed as $okMsg): ?>
          <li><span class="badge badge--ok">✓</span> <?= View::e((string) $okMsg) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </section>
<?php endif; ?>

<!-- Critical Issues Table -->
<section class="card">
  <div class="card-head">
    <h2 class="card-title">خطاهای بحرانی (<?= View::faNum(count($critical)) ?> مورد)</h2>
    <span class="badge <?= count($critical) === 0 ? 'badge--ok' : 'badge--err' ?>">
      <?= count($critical) === 0 ? 'بدون خطای بحرانی' : 'رفع اولویت‌دار' ?>
    </span>
  </div>
  <?php if ($critical === []): ?>
    <div class="card-body text-muted">هیچ خطای بحرانی در صفحات عمومی و تنظیمات سایت یافت نشد.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>دسته</th>
            <th>هدف</th>
            <th>شرح مسئله</th>
            <th>اصلاح سریع</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($critical as $item): ?>
            <?php
              $fRoute = (string) ($item['fix_url_route'] ?? '');
              $fParams = (array) ($item['fix_url_params'] ?? []);
            ?>
            <tr>
              <td><span class="badge badge--err"><?= View::e((string) ($item['category'] ?? '')) ?></span></td>
              <td class="mono text-sm"><?= View::e((string) ($item['target'] ?? '')) ?></td>
              <td><?= View::e((string) ($item['message'] ?? '')) ?></td>
              <td>
                <?php if ($fRoute !== ''): ?>
                  <a class="btn btn--sm btn--secondary" href="<?= View::e(Router::url($config, $fRoute, $fParams)) ?>">ویرایش و رفع ↗</a>
                <?php else: ?>
                  <span class="text-muted text-sm">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- Optimization Warnings Table -->
<section class="card">
  <div class="card-head">
    <h2 class="card-title">هشدارهای کیفیت و سئو (<?= View::faNum(count($warnings)) ?> مورد)</h2>
  </div>
  <?php if ($warnings === []): ?>
    <div class="card-body text-muted">هیچ هشداری ثبت نشده است.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>دسته</th>
            <th>هدف</th>
            <th>توضیح</th>
            <th>مسیر اصلاح</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($warnings as $item): ?>
            <?php
              $fRoute = (string) ($item['fix_url_route'] ?? '');
              $fParams = (array) ($item['fix_url_params'] ?? []);
            ?>
            <tr>
              <td><span class="badge badge--warn"><?= View::e((string) ($item['category'] ?? '')) ?></span></td>
              <td class="mono text-sm"><?= View::e((string) ($item['target'] ?? '')) ?></td>
              <td><?= View::e((string) ($item['message'] ?? '')) ?></td>
              <td>
                <?php if ($fRoute !== ''): ?>
                  <a class="btn btn--sm btn--secondary" href="<?= View::e(Router::url($config, $fRoute, $fParams)) ?>">بررسی ↗</a>
                <?php else: ?>
                  <span class="text-muted text-sm">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- GD Image Optimizer -->
<section class="card">
  <div class="card-head">
    <h2 class="card-title">بهینه‌ساز تصاویر حجیم (&gt; ۳۰۰ کیلوبایت)</h2>
    <?php if ($largeImages !== []): ?>
      <form method="post" action="<?= View::e($qualityUrl) ?>" class="inline-form">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="optimize_all_images">
        <button type="submit" class="btn btn--sm btn--primary" <?= $gdEnabled ? '' : 'disabled' ?> data-confirm="همهٔ تصاویر بالای ۳۰۰ کیلوبایت با حفظ نسخهٔ بکاپ فشرده‌سازی شوند؟">
          بهینه‌سازی یکجای همه (<?= View::faNum(count($largeImages)) ?>)
        </button>
      </form>
    <?php endif; ?>
  </div>
  <div class="card-body stack-md">
    <?php if (!$gdEnabled): ?>
      <div class="alert alert--warning">افزونهٔ PHP GD روی سرور فعال نیست؛ فشرده‌سازی خودکار تصویر تنها زمانی کار می‌کند که GD در هاست فعال باشد.</div>
    <?php endif; ?>

    <?php if ($largeImages === []): ?>
      <p class="m-0 text-muted">همهٔ تصاویر موجود در <span class="mono">assets/projects-images/</span> کمتر از ۳۰۰ کیلوبایت هستند.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>نام فایل</th>
              <th>ابعاد</th>
              <th>حجم فعلی</th>
              <th>استفاده</th>
              <th>عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($largeImages as $img): ?>
              <?php
                $fn = (string) $img['filename'];
                $kb = round(((int) $img['size_bytes']) / 1024);
              ?>
              <tr>
                <td class="mono text-sm"><?= View::e($fn) ?></td>
                <td class="text-sm"><?= View::faNum((int) $img['width']) ?>×<?= View::faNum((int) $img['height']) ?></td>
                <td><span class="badge badge--warn"><?= View::faNum($kb) ?> KB</span></td>
                <td class="text-sm"><?= View::faNum((int) ($img['usage_count'] ?? 0)) ?> مورد</td>
                <td>
                  <form method="post" action="<?= View::e($qualityUrl) ?>" class="inline-form">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="optimize_image">
                    <input type="hidden" name="filename" value="<?= View::e($fn) ?>">
                    <button type="submit" class="btn btn--sm btn--secondary" <?= $gdEnabled ? '' : 'disabled' ?>>بهینه‌سازی با GD</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- 301 Redirect Manager + IndexNow Settings -->
<div class="grid-2">
  <section class="card">
    <div class="card-head">
      <h2 class="card-title">مدیریت ریدایرکت‌های ۳۰۱ سئو</h2>
      <span class="badge badge--neutral"><?= View::faNum(count($seoRedirects)) ?> قانون دستی</span>
    </div>
    <div class="card-body stack-md">
      <?php if ($redirectIssues !== []): ?>
        <div class="alert alert--warning">
          <ul class="list-clean">
            <?php foreach ($redirectIssues as $ri): ?>
              <li><?= View::e((string) ($ri['message'] ?? '')) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= View::e($qualityUrl) ?>" class="form-grid">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="add_redirect">

        <div class="field">
          <label for="redir-source">مسیر مبدأ (مثلاً <code>/old-door</code>)</label>
          <input class="input mono" id="redir-source" name="source_path" type="text" required placeholder="/old-page" dir="ltr">
        </div>

        <div class="field">
          <label for="redir-target">مسیر مقصد (مثلاً <code>/products/jack</code>)</label>
          <input class="input mono" id="redir-target" name="target_path" type="text" required placeholder="/products" dir="ltr">
        </div>

        <div class="field">
          <label for="redir-note">توضیح (اختیاری)</label>
          <input class="input" id="redir-note" name="note" type="text" maxlength="120" placeholder="مثلاً: یکپارچه‌سازی نشانی قدیمی">
        </div>

        <button type="submit" class="btn btn--primary">افزودن ریدایرکت ۳۰۱</button>
      </form>

      <?php if ($seoRedirects !== []): ?>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>مبدأ</th>
                <th>مقصد</th>
                <th>تاریخ</th>
                <th>حذف</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($seoRedirects as $rd): ?>
                <tr>
                  <td class="mono text-sm"><?= View::e((string) $rd['source_path']) ?></td>
                  <td class="mono text-sm"><?= View::e((string) $rd['target_path']) ?></td>
                  <td class="text-sm"><?= View::e(JalaliDate::formatDateTime((string) $rd['created_at'], $timezone, false)) ?></td>
                  <td>
                    <form method="post" action="<?= View::e($qualityUrl) ?>" class="inline-form">
                      <?= Csrf::field() ?>
                      <input type="hidden" name="action" value="delete_redirect">
                      <input type="hidden" name="id" value="<?= (int) $rd['id'] ?>">
                      <button type="submit" class="btn btn--sm btn--danger">حذف</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <section class="card">
    <div class="card-head">
      <h2 class="card-title">اعلان IndexNow (اختیاری)</h2>
      <span class="badge <?= $indexnowEnabled ? 'badge--ok' : 'badge--neutral' ?>">
        <?= $indexnowEnabled ? 'فعال' : 'غیرفعال (پیش‌فرض)' ?>
      </span>
    </div>
    <div class="card-body stack-md">
      <p class="m-0 text-sm text-muted">
        با فعال‌سازی IndexNow، پس از انتشار تغییرات روی دامنهٔ HTTPS واقعی، نشانی‌های به‌روزشده به‌صورت خودکار به موتورهای جستجوی پشتیبان IndexNow اطلاع داده می‌شوند.
      </p>

      <form method="post" action="<?= View::e($qualityUrl) ?>" class="form-grid">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="save_indexnow">
        <label class="checkbox-row">
          <input type="checkbox" name="indexnow_enabled" value="1" <?= $indexnowEnabled ? 'checked' : '' ?>>
          <span>فعال‌سازی ارسال خودکار IndexNow هنگام انتشار یکپارچه</span>
        </label>
        <button type="submit" class="btn btn--secondary">ذخیرهٔ وضعیت IndexNow</button>
      </form>

      <?php if ($indexnowKey !== ''): ?>
        <div class="text-sm">
          <div>فایل کلید: <code class="mono"><?= View::e($indexnowKey . '.txt') ?></code></div>
          <?php if ($indexnowStatus !== ''): ?>
            <div class="text-muted mt-xs">آخرین وضعیت: <?= View::e($indexnowStatus) ?></div>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= View::e($qualityUrl) ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="ping_indexnow">
        <button type="submit" class="btn btn--sm btn--primary" <?= ($indexnowEnabled && !str_contains($baseUrl, 'YOUR-DOMAIN.com')) ? '' : 'disabled' ?>>
          ارسال دستی IndexNow اکنون
        </button>
      </form>
    </div>
  </section>
</div>
