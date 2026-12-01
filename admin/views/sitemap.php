<?php
declare(strict_types=1);

use NdtAdmin\Core\Config;
use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

/** @var Config $config */
/** @var string $activeTab */
/** @var string $baseUrl */
/** @var bool $baseUrlValid */
/** @var array<string, mixed> $preview */
/** @var string $currentSitemap */
/** @var array<int, array<string, mixed>> $sitemapBackups */
/** @var array<int, array<string, mixed>> $robotsBackups */
/** @var string $currentRobots */
/** @var string $robotsDraft */
/** @var array<int, array<string, mixed>>|null $robotsDiff */
/** @var array<int, array<string, mixed>> $pages */
/** @var string $lastBuild */
/** @var string $timezone */

$sitemapUrl = $baseUrlValid ? ($baseUrl . '/sitemap.xml') : '';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">مدیریت Sitemap و robots.txt</h1>
    <p class="page-subtitle">تولید نقشهٔ سایت معتبر از Registry، بررسی تغییرات (Diff) قبل از ذخیره و مدیریت امن robots.txt</p>
  </div>
  <div class="page-actions">
    <form method="post" action="<?= View::e(Router::url($config, 'sitemap', ['tab' => 'sitemap'])) ?>">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="rescan_registry">
      <button type="submit" class="btn btn--secondary">اسکن مجدد صفحات</button>
    </form>
  </div>
</div>

<div class="helper-banner" role="note">
  <span><strong>نقشهٔ سایت خودکار:</strong> با هر «ذخیره و انتشار» محصول یا مقاله، فایل <span class="mono">sitemap.xml</span> نیز با آدرس‌های بدون پسوند (<span class="mono">.html</span>) خودکار به‌روز می‌شود.</span>
</div>

<nav class="tabs" aria-label="بخش‌های سئو">
  <a class="tab-btn" href="<?= View::e(Router::url($config, 'sitemap', ['tab' => 'sitemap'])) ?>" aria-selected="<?= $activeTab === 'sitemap' ? 'true' : 'false' ?>">
    نقشهٔ سایت (sitemap.xml)
  </a>
  <a class="tab-btn" href="<?= View::e(Router::url($config, 'sitemap', ['tab' => 'robots'])) ?>" aria-selected="<?= $activeTab === 'robots' ? 'true' : 'false' ?>">
    مدیریت robots.txt
  </a>
  <a class="tab-btn" href="<?= View::e(Router::url($config, 'sitemap', ['tab' => 'gsc'])) ?>" aria-selected="<?= $activeTab === 'gsc' ? 'true' : 'false' ?>">
    راهنمای ثبت در Search Console
  </a>
</nav>

<?php if ($activeTab === 'sitemap'): ?>
  <?php if (!$baseUrlValid): ?>
    <div class="alert alert--error" role="alert">
      <div>
        <strong>دامنهٔ پایه معتبر نیست:</strong>
        برای تولید Sitemap بدون placeholder، ابتدا آدرس واقعی سایت را در تنظیمات ذخیره کنید.
      </div>
      <a class="btn btn--sm btn--secondary" href="<?= View::e(Router::url($config, 'settings')) ?>">رفتن به تنظیمات</a>
    </div>
  <?php elseif (!$preview['ok']): ?>
    <div class="alert alert--error" role="alert">
      <?= View::e(implode(' | ', $preview['errors'])) ?>
    </div>
  <?php endif; ?>

  <div class="grid-stats">
    <div class="stat-card">
      <span class="stat-label">نشانی‌های قابل ثبت در Sitemap</span>
      <span class="stat-value"><?= View::faNum($preview['url_count'] ?? 0) ?></span>
      <span class="stat-meta">صفحات noindex و 404 به‌صورت خودکار حذف می‌شوند</span>
    </div>
    <div class="stat-card">
      <span class="stat-label">وضعیت اعتبارسنجی XML</span>
      <span class="stat-value">
        <span class="badge <?= !empty($preview['ok']) ? 'badge--ok' : 'badge--err' ?>">
          <?= !empty($preview['ok']) ? 'سالم و بدون Placeholder' : 'دارای خطا' ?>
        </span>
      </span>
      <span class="stat-meta"><?= !empty($preview['is_index']) ? 'حالت Sitemap Index فعال' : 'فایل واحد sitemap.xml' ?></span>
    </div>
    <div class="stat-card">
      <span class="stat-label">نسخه‌های بکاپ Sitemap</span>
      <span class="stat-value"><?= View::faNum(count($sitemapBackups)) ?></span>
      <span class="stat-meta"><?= $lastBuild !== '' ? 'آخرین ساخت: ' . View::e(JalaliDate::formatDateTime($lastBuild, $timezone, false)) : 'هنوز ذخیره نشده' ?></span>
    </div>
  </div>

  <?php if (!empty($preview['ok'])): ?>
    <section class="card">
      <div class="card-head">
        <h2 class="card-title">مقایسه تغییرات (Diff) پیش از ذخیره</h2>
        <form method="post" action="<?= View::e(Router::url($config, 'sitemap', ['tab' => 'sitemap'])) ?>">
          <?= Csrf::field() ?>
          <input type="hidden" name="action" value="rebuild_sitemap">
          <button type="submit" class="btn btn--primary" data-confirm="فایل sitemap.xml با نسخهٔ جدید بازنویسی و از نسخهٔ قبلی بکاپ گرفته شود؟">بازتولید و ذخیرهٔ اتمیک sitemap.xml</button>
        </form>
      </div>
      <div class="card-body form-grid">
        <div class="diff-viewer" aria-label="پیش‌نمایش تغییرات sitemap.xml">
          <?php foreach ($preview['diff'] as $line): ?>
            <div class="diff-line diff-line--<?= View::e($line['type']) ?>">
              <span class="diff-ln"><?= $line['old_line'] !== null ? (int) $line['old_line'] : '' ?></span>
              <span class="diff-ln"><?= $line['new_line'] !== null ? (int) $line['new_line'] : '' ?></span>
              <span><?= $line['type'] === 'add' ? '+' : ($line['type'] === 'del' ? '-' : ' ') ?></span>
              <span><?= View::e($line['text']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>

        <details>
          <summary class="btn btn--sm btn--secondary">مشاهدهٔ کامل خروجی XML تولیدشده</summary>
          <pre class="code-box"><?= View::e($preview['files']['sitemap.xml'] ?? '') ?></pre>
        </details>
      </div>
    </section>
  <?php endif; ?>

  <section class="card" data-filter-table="#registry-pages-table">
    <div class="card-head">
      <h2 class="card-title">صفحات شناسایی‌شده در Registry</h2>
      <span class="badge badge--neutral"><?= View::faNum(count($pages)) ?> مورد</span>
    </div>
    <div class="table-toolbar">
      <input type="search" class="input" data-table-search placeholder="فیلتر صفحات بر اساس عنوان یا مسیر..." aria-label="فیلتر صفحات">
      <select class="select" data-table-select="type" aria-label="فیلتر نوع صفحه">
        <option value="">همهٔ انواع</option>
        <option value="page">page</option>
        <option value="product">product</option>
        <option value="article">article</option>
      </select>
    </div>
    <div class="table-wrap">
      <table id="registry-pages-table" class="data-table">
        <thead>
          <tr>
            <th>مسیر URL</th>
            <th>نوع / زبان</th>
            <th>عنوان</th>
            <th>جفت hreflang</th>
            <th>وضعیت</th>
            <th>آخرین تغییر</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pages as $pg): ?>
            <tr data-type="<?= View::e($pg['type']) ?>">
              <td class="mono"><?= View::e($pg['url_path']) ?></td>
              <td>
                <span class="badge badge--neutral"><?= View::e($pg['type']) ?></span>
                <span class="badge badge--info mono"><?= View::e($pg['lang']) ?></span>
              </td>
              <td><?= View::e($pg['title']) ?></td>
              <td>
                <?php if (!empty($pg['hreflang'])): ?>
                  <span class="badge badge--ok"><?= View::faNum(count($pg['hreflang'])) ?> زبان</span>
                <?php else: ?>
                  <span class="field-hint">—</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge <?= $pg['noindex'] ? 'badge--warn' : 'badge--ok' ?>">
                  <?= $pg['noindex'] ? 'حذف‌شده (noindex)' : 'در Sitemap' ?>
                </span>
              </td>
              <td><?= View::e(JalaliDate::formatDate($pg['last_modified'], $timezone)) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <div class="empty-state" data-table-empty hidden>صفحه‌ای با این فیلتر یافت نشد.</div>
    </div>
  </section>

<?php elseif ($activeTab === 'robots'): ?>
  <section class="card">
    <div class="card-head">
      <div>
        <h2 class="card-title">ویرایشگر امن robots.txt</h2>
        <p class="page-subtitle">قوانین فعلی (از جمله Allow برای خزنده‌های هوش مصنوعی) حفظ می‌شوند.</p>
      </div>
      <span class="badge badge--neutral">بکاپ‌های موجود: <?= View::faNum(count($robotsBackups)) ?></span>
    </div>
    <div class="card-body form-grid">
      <form method="post" action="<?= View::e(Router::url($config, 'sitemap', ['tab' => 'robots'])) ?>" class="form-grid">
        <?= Csrf::field() ?>
        <div class="field">
          <label for="robots-editor">محتوای robots.txt</label>
          <textarea id="robots-editor" name="robots_content" class="textarea mono" rows="16"><?= View::e($robotsDraft) ?></textarea>
          <span class="field-hint">پیشنهاد استاندارد: درج <span class="mono">Disallow: /admin/</span> زیر <span class="mono">User-agent: *</span> و تنظیم خط <span class="mono">Sitemap:</span> با دامنهٔ واقعی.</span>
        </div>

        <div class="page-actions">
          <button type="submit" name="action" value="standardize_robots" class="btn btn--secondary">استانداردسازی خودکار (حفظ AI + افزودن /admin/ و Sitemap)</button>
          <button type="submit" name="action" value="preview_robots" class="btn btn--secondary">پیش‌نمایش Diff</button>
          <button type="submit" name="action" value="save_robots" class="btn btn--primary" data-confirm="آیا فایل robots.txt با محتوای فعلی ویرایشگر ذخیره شود؟ نسخهٔ قبلی بکاپ‌گیری می‌شود.">ذخیرهٔ robots.txt</button>
        </div>
      </form>

      <?php if ($robotsDiff !== null): ?>
        <div>
          <h3 class="card-title">مقایسه تغییرات پیشنهادی robots.txt</h3>
          <div class="diff-viewer">
            <?php foreach ($robotsDiff as $line): ?>
              <div class="diff-line diff-line--<?= View::e($line['type']) ?>">
                <span class="diff-ln"><?= $line['old_line'] !== null ? (int) $line['old_line'] : '' ?></span>
                <span class="diff-ln"><?= $line['new_line'] !== null ? (int) $line['new_line'] : '' ?></span>
                <span><?= $line['type'] === 'add' ? '+' : ($line['type'] === 'del' ? '-' : ' ') ?></span>
                <span><?= View::e($line['text']) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>
    </div>
  </section>

<?php else: ?>
  <section class="card">
    <div class="card-head">
      <h2 class="card-title">راهنمای ثبت Sitemap در Google Search Console</h2>
    </div>
    <div class="card-body form-grid">
      <div class="alert alert--info">
        توجه: سرویس قدیمی پینگ مستقیم گوگل (<span class="mono">/ping?sitemap=</span>) توسط گوگل بازنشسته و حذف شده است؛ ثبت استاندارد فقط از طریق Search Console و فایل <span class="mono">robots.txt</span> انجام می‌شود.
      </div>

      <ol class="list-clean list-clean--relaxed">
        <li>ابتدا مطمئن شوید در بخش تنظیمات، دامنهٔ واقعی سایت ثبت شده و در تب «نقشهٔ سایت» دکمهٔ <strong>بازتولید و ذخیره</strong> را زده‌اید تا هیچ نشانی <span class="mono">YOUR-DOMAIN.com</span> باقی نماند.</li>
        <li>در تب <span class="mono">robots.txt</span> گزینهٔ <strong>استانداردسازی خودکار</strong> را اجرا و ذخیره کنید تا خط <span class="mono">Sitemap:</span> برای همهٔ موتورهای جستجو مشخص باشد.</li>
        <li>وارد پنل <strong>Google Search Console</strong> شوید و ملک دامنه (Domain Property یا URL Prefix) را با رکورد DNS TXT در cPanel Zone Editor تأیید کنید.</li>
        <li>از منوی سمت چپ وارد بخش <strong>Sitemaps</strong> شوید و نشانی زیر را ثبت کنید:
          <?php if ($sitemapUrl !== ''): ?>
            <div class="page-actions mt-sm">
              <code class="badge badge--neutral mono"><?= View::e($sitemapUrl) ?></code>
              <button type="button" class="btn btn--sm btn--secondary" data-copy-text="<?= View::e($sitemapUrl) ?>">کپی نشانی</button>
            </div>
          <?php else: ?>
            <span class="badge badge--warn">ابتدا دامنهٔ پایه را در تنظیمات ثبت کنید</span>
          <?php endif; ?>
        </li>
        <li>پس از ثبت، وضعیت <span class="mono">Success</span> و تعداد صفحات کشف‌شده را بررسی کنید.</li>
      </ol>
    </div>
  </section>
<?php endif; ?>
