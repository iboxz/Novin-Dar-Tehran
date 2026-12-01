<?php
/**
 * Unified Site Publish Center & Dynamic Tokens Reference (Phase 5: Layers B0 & B1).
 * Strict CSP compliance: zero inline scripts/styles.
 *
 * @var NdtAdmin\Core\Config $config
 * @var string $timezone
 * @var array<string, mixed> $pendingSummary
 * @var array<int, string> $selectedScopes
 * @var array<int, string> $allScopes
 * @var array<string, mixed> $previewPlan
 * @var array<int, array<string, mixed>> $publishHistory
 * @var array<string, array{token: string, label: string, value: string}> $supportedTokens
 * @var array<int, array<string, mixed>> $redirects
 */

declare(strict_types=1);

use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

$publishUrl = Router::url($config, 'publish');
$modules = (array) ($pendingSummary['modules'] ?? []);
$totalPending = (int) ($pendingSummary['total_pending_items'] ?? 0);

$scopeLabels = [
    'global'   => 'پروفایل و ناوبری سراسری',
    'products' => 'محصولات و خدمات',
    'articles' => 'مقالات فنی',
    'content'  => 'متن صفحات و JS',
    'seo'      => 'سئو، JSON-LD و ریدایرکت ۳۰۱',
];

$errors = (array) ($previewPlan['errors'] ?? []);
$warnings = (array) ($previewPlan['warnings'] ?? []);
$conflicts = (array) ($previewPlan['conflicts'] ?? []);
$diffs = (array) ($previewPlan['diffs'] ?? []);
$changesCount = (int) ($previewPlan['changes_count'] ?? 0);
$countWarnings = (array) ($previewPlan['countWarnings'] ?? []);
$brokenLinks = (array) ($previewPlan['brokenLinks'] ?? ['errors' => [], 'warnings' => []]);
$brokenErrors = (array) ($brokenLinks['errors'] ?? $brokenLinks['blocking'] ?? []);
$unresolvedTokens = (array) ($previewPlan['unresolvedTokens'] ?? []);
$roundTrip = (array) ($previewPlan['roundTrip'] ?? []);
$sitemapPreview = $previewPlan['sitemapPreview'] ?? null;

$rtProductsOk = !empty($roundTrip['products']['passed']);
$rtArticlesOk = !empty($roundTrip['articles']['passed']);
$rtSlotsOk = !empty($roundTrip['slots']['ok']);
$hasBlockers = ($errors !== []) || ($brokenErrors !== []) || ($unresolvedTokens !== []);
?>

<div class="page-header">
  <div>
    <h1 class="page-title">مرکز انتشار یکپارچهٔ کل سایت</h1>
    <p class="page-subtitle">هم‌زمان‌سازی وابستهٔ همهٔ بخش‌ها (محصولات، مقالات، پروفایل، ویرایشگر متن و تنظیمات سئو) در یک تراکنش با اسنپ‌شات، Rollback و جایگزینی توکن‌های پویا.</p>
  </div>
  <div class="page-actions">
    <a class="btn btn--secondary" href="<?= View::e(Router::url($config, 'sitemap')) ?>">وضعیت Sitemap</a>
    <a class="btn btn--secondary" href="<?= View::e(Router::url($config, 'content')) ?>">ویرایشگر صفحات</a>
  </div>
</div>

<div class="helper-banner" role="note">
  <span><strong>ساده‌ترین روش انتشار:</strong> هر تغییری که در محصولات، مقالات یا صفحات ذخیره کرده‌اید، با زدن دکمهٔ سبز زیر هم‌زمان روی صفحات اصلی سایت و نقشهٔ سایت (<span class="mono">sitemap.xml</span>) اعمال می‌شود.</span>
</div>

<!-- Pending Queue Overview Cards -->
<section class="stats-grid" aria-label="صف تغییرات منتشرنشده در ماژول‌ها">
  <?php foreach ($modules as $mKey => $mod): ?>
    <?php
      $cnt = (int) ($mod['count'] ?? 0);
      $route = (string) ($mod['route'] ?? 'dashboard');
      $mUrl = Router::url($config, $route);
    ?>
    <article class="stat-card">
      <div class="stat-card-top">
        <span class="stat-label"><?= View::e((string) ($mod['label'] ?? $mKey)) ?></span>
        <span class="badge <?= $cnt > 0 ? 'badge--warn' : 'badge--ok' ?>">
          <?= $cnt > 0 ? View::faNum($cnt) . ' در انتظار' : 'هماهنگ' ?>
        </span>
      </div>
      <div class="stat-value stat-value--compact">
        <a class="product-row-title" href="<?= View::e($mUrl) ?>">باز کردن بخش ↗</a>
      </div>
      <?php if ($mKey === 'content' && !empty($mod['pages'])): ?>
        <div class="text-sm text-muted">
          <?= View::e(implode('، ', array_slice(array_keys((array) $mod['pages']), 0, 3))) ?>
          <?php if (count((array) $mod['pages']) > 3): ?>...<?php endif; ?>
        </div>
      <?php elseif (!empty($mod['items'])): ?>
        <?php
          $previewTitles = [];
          foreach (array_slice((array) $mod['items'], 0, 2) as $it) {
              $previewTitles[] = is_array($it) ? (string) ($it['title'] ?? $it['slug'] ?? '') : (string) $it;
          }
        ?>
        <div class="text-sm text-muted"><?= View::e(implode(' • ', $previewTitles)) ?></div>
      <?php else: ?>
        <div class="text-sm text-muted">تغییر منتشرنشده‌ای ثبت نشده است.</div>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
</section>

<!-- Scope Filter (GET) inside Progressive Disclosure -->
<details class="adv-accordion"<?= count($selectedScopes) !== count($allScopes) ? ' open' : '' ?>>
  <summary>انتخاب بخش‌های دلخواه برای انتشار محدود (پیش‌فرض: کل سایت • صف <?= View::faNum($totalPending) ?> مورد)</summary>
  <div class="adv-accordion-body">
    <form method="get" action="<?= View::e($config->adminBaseUrl . '/index.php') ?>" class="stack-md">
      <input type="hidden" name="p" value="publish">
      <div class="checkbox-group">
        <?php foreach ($allScopes as $sc): ?>
          <label class="checkbox-pill">
            <input type="checkbox" name="scopes[]" value="<?= View::e($sc) ?>" <?= in_array($sc, $selectedScopes, true) ? 'checked' : '' ?>>
            <span><?= View::e($scopeLabels[$sc] ?? $sc) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
      <div class="page-actions">
        <button type="submit" class="btn btn--secondary">محاسبهٔ پیش‌نمایش محدودهٔ انتخابی</button>
        <a class="btn btn--secondary" href="<?= View::e($publishUrl) ?>">انتخاب همهٔ ماژول‌ها</a>
      </div>
    </form>
  </div>
</details>

<!-- Pre-flight Gates & Alerts -->
<section class="card">
  <div class="card-head">
    <h2 class="card-title">بررسی‌های پیش از انتشار (Pre-flight Gates)</h2>
    <span class="badge <?= $hasBlockers ? 'badge--err' : 'badge--ok' ?>">
      <?= $hasBlockers ? 'دارای خطای مسدودکننده' : 'آمادهٔ انتشار ایمن' ?>
    </span>
  </div>
  <div class="card-body stack-md">
    <div class="rt-list">
      <?php if (in_array('products', $selectedScopes, true)): ?>
        <div class="rt-item">
          <span class="badge <?= $rtProductsOk ? 'badge--ok' : 'badge--err' ?>">
            <?= $rtProductsOk ? '✓' : '✕' ?> تطابق قالب محصولات (Round-Trip)
          </span>
        </div>
      <?php endif; ?>
      <?php if (in_array('articles', $selectedScopes, true)): ?>
        <div class="rt-item">
          <span class="badge <?= $rtArticlesOk ? 'badge--ok' : 'badge--err' ?>">
            <?= $rtArticlesOk ? '✓' : '✕' ?> تطابق قالب مقالات (Round-Trip)
          </span>
        </div>
      <?php endif; ?>
      <?php if (in_array('content', $selectedScopes, true)): ?>
        <div class="rt-item">
          <span class="badge <?= $rtSlotsOk ? 'badge--ok' : 'badge--err' ?>">
            <?= $rtSlotsOk ? '✓' : '✕' ?> تطابق بایتی ویرایشگر متن صفحات (<?= View::faNum((int) ($roundTrip['slots']['checked'] ?? 0)) ?> فایل)
          </span>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($errors !== []): ?>
      <div class="alert alert--error" role="alert">
        <div class="stack-sm">
          <strong>خطاهای مسدودکنندهٔ انتشار:</strong>
          <ul class="list-clean">
            <?php foreach ($errors as $err): ?>
              <li><?= View::e((string) $err) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($brokenErrors !== []): ?>
      <div class="alert alert--error" role="alert">
        <div class="stack-sm">
          <strong>لینک‌های داخلی شکسته (مسدودکننده):</strong>
          <ul class="list-clean">
            <?php foreach ($brokenErrors as $bl): ?>
              <li>
                <span class="mono"><?= View::e((string) ($bl['source'] ?? '')) ?></span> →
                <span class="mono"><?= View::e((string) ($bl['target'] ?? '')) ?></span>
                (<?= View::e((string) ($bl['reason'] ?? '')) ?>)
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($unresolvedTokens !== []): ?>
      <div class="alert alert--error" role="alert">
        <div class="stack-sm">
          <strong>توکن‌های پویا حل‌نشده در متن‌ها:</strong>
          <ul class="list-clean">
            <?php foreach ($unresolvedTokens as $uFile => $toks): ?>
              <li><span class="mono"><?= View::e((string) $uFile) ?></span>: <?= View::e(implode('، ', (array) $toks)) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    <?php endif; ?>

    <?php if ($warnings !== [] || !empty($brokenLinks['warnings']) || $countWarnings !== []): ?>
      <div class="alert alert--warning">
        <div class="stack-sm">
          <strong>هشدارهای غیردسدودکننده:</strong>
          <ul class="list-clean">
            <?php foreach ($warnings as $w): ?>
              <li><?= View::e((string) $w) ?></li>
            <?php endforeach; ?>
            <?php foreach ((array) ($brokenLinks['warnings'] ?? []) as $bw): ?>
              <li>لینک داخلی: <span class="mono"><?= View::e((string) ($bw['source'] ?? '')) ?></span> → <span class="mono"><?= View::e((string) ($bw['target'] ?? '')) ?></span> (<?= View::e((string) ($bw['reason'] ?? '')) ?>)</li>
            <?php endforeach; ?>
            <?php foreach ($countWarnings as $cw): ?>
              <li>شمارش ثابت در <span class="mono"><?= View::e((string) $cw['file']) ?>:<?= (int) $cw['line'] ?></span> («<?= View::e((string) $cw['match']) ?>») — می‌توانید با توکن <code>{{products_count_fa_words}}</code> جایگزین کنید.</li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- Unified Publish POST Form + Hero CTA + Diffs -->
<form method="post" action="<?= View::e($publishUrl) ?>" class="stack-md" data-publish-open="1">
  <?= Csrf::field() ?>
  <input type="hidden" name="action" value="publish">
  <?php foreach ($selectedScopes as $sc): ?>
    <input type="hidden" name="scopes[]" value="<?= View::e($sc) ?>">
  <?php endforeach; ?>

  <section class="publish-hero-card" aria-label="انتشار سریع کل سایت">
    <div class="publish-hero-copy">
      <h2 class="card-title">
        <?= $hasBlockers
            ? 'پیش از انتشار باید خطاهای مسدودکننده برطرف شوند'
            : ($changesCount > 0
                ? View::faNum($changesCount) . ' فایل آمادهٔ به‌روزرسانی و انتشار است'
                : 'همهٔ فایل‌های سایت هماهنگ هستند') ?>
      </h2>
      <p class="m-0 text-sm text-muted">
        <?= $hasBlockers
            ? 'موارد قرمز بالا را اصلاح کنید و دوباره صفحه را بازنشانی نمایید.'
            : 'با یک کلیک همهٔ صفحات عمومی، کارت‌های فهرست و sitemap.xml با نسخهٔ پشتیبان به‌روز می‌شوند.' ?>
      </p>
    </div>
    <div class="row-actions">
      <button
        type="submit"
        class="btn btn--primary"
        <?= $hasBlockers ? 'disabled' : '' ?>
        data-confirm="آیا همهٔ تغییرات نمایش‌داده‌شده در یک تراکنش امن با اسنپ‌شات و بازسازی Sitemap منتشر شوند؟"
      >
        انتشار همهٔ تغییرات روی سایت
      </button>
    </div>
  </section>

  <?php if ($conflicts !== []): ?>
    <section class="alert alert--error" aria-label="تعارض تغییر دستی روی فایل‌ها">
      <div class="stack-sm">
        <strong>تعارض تغییرات دستی (خارج از پنل) شناسایی شد!</strong>
        <p class="m-0 text-sm">پیش از انتشار نهایی، تصمیم خود را برای هر مورد زیر انتخاب کنید:</p>
        <?php foreach ($conflicts as $c): ?>
          <?php $cid = (string) ($c['id'] ?? ''); ?>
          <div class="conflict-box">
            <div>
              <strong class="mono"><?= View::e((string) ($c['file'] ?? $cid)) ?></strong>
              — <span class="text-sm"><?= View::e((string) ($c['label'] ?? '')) ?> (<?= View::e((string) ($c['reason'] ?? '')) ?>)</span>
            </div>
            <div class="conflict-options">
              <label><input type="radio" name="conflict[<?= View::e($cid) ?>]" value="overwrite" checked> بازنویسی با نسخهٔ پنل (بکاپ ذخیره می‌شود)</label>
              <label><input type="radio" name="conflict[<?= View::e($cid) ?>]" value="keep"> حفظ تغییر دستی روی دیسک</label>
              <label><input type="radio" name="conflict[<?= View::e($cid) ?>]" value="abort"> لغو انتشار</label>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <section class="card">
    <div class="card-head">
      <h2 class="card-title">پیش‌نمایش تغییرات روی فایل‌های سایت (<?= View::faNum($changesCount) ?> فایل)</h2>
      <button
        type="submit"
        class="btn btn--primary"
        <?= $hasBlockers ? 'disabled' : '' ?>
        data-confirm="آیا همهٔ تغییرات نمایش‌داده‌شده در یک تراکنش امن با اسنپ‌شات و بازسازی Sitemap منتشر شوند؟"
      >
        انتشار یکپارچهٔ سایت (<?= View::faNum($changesCount) ?> فایل)
      </button>
    </div>
    <div class="card-body stack-md">
      <?php if ($diffs === []): ?>
        <p class="m-0 text-muted">در محدودهٔ انتخاب‌شده، همهٔ فایل‌های دیسک با وضعیت پایگاه داده هماهنگ هستند. در صورت نیاز همچنان می‌توانید بازسازی کامل و Sitemap را اجرا کنید.</p>
      <?php else: ?>
        <?php foreach ($diffs as $item): ?>
          <details class="diff-card" <?= count($diffs) <= 3 ? 'open' : '' ?>>
            <summary class="diff-card-head">
              <span class="mono"><?= View::e((string) $item['file']) ?></span>
              <span class="row-actions">
                <span class="badge badge--ok">+<?= View::faNum((int) ($item['added'] ?? 0)) ?></span>
                <span class="badge badge--err">-<?= View::faNum((int) ($item['removed'] ?? 0)) ?></span>
                <span class="badge badge--info"><?= View::e((string) ($item['action'] ?? 'update')) ?></span>
              </span>
            </summary>
            <div class="diff-viewer">
              <?php
                $shown = 0;
                foreach ((array) ($item['diff'] ?? []) as $ln) {
                    if (($ln['type'] ?? '') === 'equal') {
                        continue;
                    }
                    $cls = $ln['type'] === 'add' ? 'diff-line--add' : 'diff-line--del';
                    $sign = $ln['type'] === 'add' ? '+' : '-';
                    $oldN = $ln['old_line'] ?? '';
                    $newN = $ln['new_line'] ?? '';
                    echo '<div class="diff-line ' . $cls . '">'
                        . '<span class="diff-ln">' . View::e((string) $oldN) . '</span>'
                        . '<span class="diff-ln">' . View::e((string) $newN) . '</span>'
                        . '<span>' . $sign . '</span>'
                        . '<span>' . View::e((string) ($ln['text'] ?? '')) . '</span>'
                        . '</div>';
                    if (++$shown >= 180) {
                        echo '<div class="diff-line"><span class="diff-ln">…</span><span class="diff-ln">…</span><span></span><span>ادامهٔ تغییرات خلاصه شد</span></div>';
                        break;
                    }
                }
              ?>
            </div>
          </details>
        <?php endforeach; ?>
      <?php endif; ?>

      <?php if (is_array($sitemapPreview)): ?>
        <div class="text-sm text-muted">
          پس از انتشار، <span class="mono">sitemap.xml</span> نیز با <?= View::faNum((int) ($sitemapPreview['url_count'] ?? 0)) ?> نشانی معتبر به‌روزرسانی می‌شود.
        </div>
      <?php endif; ?>
    </div>
  </section>
</form>

<!-- Dynamic Tokens Reference (B1) -->
<section class="card">
  <details>
    <summary class="card-head accordion-summary">
      <h2 class="card-title">راهنمای توکن‌های پویا (جایگزینی خودکار در پیش‌نمایش و انتشار)</h2>
      <span class="badge badge--neutral"><?= View::faNum(count($supportedTokens)) ?> توکن فعال</span>
    </summary>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>توکن قابل درج در متن صفحات و JS</th>
            <th>توضیح</th>
            <th>مقدار زندهٔ فعلی</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($supportedTokens as $tk): ?>
            <tr>
              <td class="mono"><code><?= View::e($tk['token']) ?></code></td>
              <td><?= View::e($tk['label']) ?></td>
              <td><span class="badge badge--info"><?= View::e($tk['value'] !== '' ? $tk['value'] : '—') ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </details>
</section>

<!-- Active Redirects Summary -->
<?php if ($redirects !== []): ?>
  <section class="card">
    <div class="card-head">
      <h2 class="card-title">ریدایرکت‌های ۳۰۱ فعال در <span class="mono">.htaccess</span></h2>
      <span class="badge badge--neutral"><?= View::faNum(count($redirects)) ?> مورد</span>
    </div>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>مسیر مبدا</th>
            <th>مسیر مقصد</th>
            <th>توضیح</th>
            <th>تاریخ ثبت</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($redirects as $rd): ?>
            <tr>
              <td class="mono"><?= View::e((string) $rd['source_path']) ?></td>
              <td class="mono"><?= View::e((string) $rd['target_path']) ?></td>
              <td><?= View::e((string) ($rd['reason'] ?? '')) ?></td>
              <td class="text-sm"><?= View::e(JalaliDate::formatDateTime((string) $rd['created_at'], $timezone, false)) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
<?php endif; ?>

<!-- Unified Snapshot & Rollback History -->
<section class="card">
  <div class="card-head">
    <h2 class="card-title">تاریخچهٔ انتشارها و بازگشت سریع (۳۰ اسنپ‌شات اخیر)</h2>
  </div>
  <?php if ($publishHistory === []): ?>
    <div class="card-body text-muted">هنوز انتشاری در پایگاه داده ثبت نشده است.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>شناسهٔ اسنپ‌شات</th>
            <th>نوع / خلاصه</th>
            <th>کاربر</th>
            <th>وضعیت</th>
            <th>زمان</th>
            <th>بازگردانی</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($publishHistory as $row): ?>
            <?php
              $sid = (string) ($row['snapshot_id'] ?? '');
              $pubUser = (string) ($row['username'] ?? ($row['actor_username'] ?? '—'));
              $pubAction = (string) ($row['action'] ?? 'published');
              $isRolledBack = ($pubAction === 'rolled_back');
            ?>
            <tr>
              <td class="mono"><?= View::e($sid) ?></td>
              <td><?= View::e((string) ($row['summary'] ?? '')) ?></td>
              <td><?= View::e($pubUser) ?></td>
              <td>
                <span class="badge <?= $isRolledBack ? 'badge--warn' : 'badge--ok' ?>">
                  <?= $isRolledBack ? 'بازگردانی‌شده' : View::e($pubAction) ?>
                </span>
              </td>
              <td class="text-sm"><?= View::e(JalaliDate::formatDateTime((string) ($row['created_at'] ?? ''), $timezone, true)) ?></td>
              <td>
                <?php if ($sid !== '' && str_starts_with($sid, 'pub_')): ?>
                  <form method="post" action="<?= View::e($publishUrl) ?>" data-confirm="آیا همهٔ فایل‌های سایت به وضعیت قبل از اسنپ‌شات «<?= View::e($sid) ?>» برگردانده شوند؟">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="rollback">
                    <input type="hidden" name="snapshot_id" value="<?= View::e($sid) ?>">
                    <button type="submit" class="btn btn--sm btn--secondary">بازگردانی (Rollback)</button>
                  </form>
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
