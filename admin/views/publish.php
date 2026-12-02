<?php
/**
 * Unified Site Publish Center — Minimal Non-Technical First View + Collapsible Technical Details.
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
    'global'   => 'اطلاعات تماس و منوها',
    'products' => 'محصولات و خدمات',
    'articles' => 'مقالات فنی',
    'content'  => 'متن صفحات سایت',
    'seo'      => 'سئو و نقشهٔ سایت',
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
$hasWarnings = ($warnings !== [] || !empty($brokenLinks['warnings']) || $countWarnings !== []);
$isFilteredScope = count($selectedScopes) !== count($allScopes);

$changedModuleBadges = [];
foreach ($modules as $mKey => $mod) {
    $cnt = (int) ($mod['count'] ?? 0);
    if ($cnt > 0) {
        $changedModuleBadges[] = (string) ($mod['label'] ?? $mKey) . ' (' . JalaliDate::toPersianDigits($cnt) . ')';
    }
}

$heroClass = 'publish-hero-card';
if ($hasBlockers) {
    $heroClass .= ' publish-hero-card--error';
} elseif ($totalPending > 0 || $changesCount > 0) {
    $heroClass .= ' publish-hero-card--ready';
} else {
    $heroClass .= ' publish-hero-card--synced';
}
?>

<div class="page-header">
  <div>
    <h1 class="page-title">انتشار تغییرات روی سایت</h1>
    <p class="page-subtitle">همهٔ تغییراتی که در محصولات، مقالات، متن صفحات و اطلاعات تماس ذخیره کرده‌اید با یک کلیک روی کل سایت همگام می‌شوند.</p>
  </div>
</div>

<!-- Main Confirmation Form & Hero -->
<form method="post" action="<?= View::e($publishUrl) ?>" class="stack-md" data-publish-open="1">
  <?= Csrf::field() ?>
  <input type="hidden" name="action" value="publish">
  <?php foreach ($selectedScopes as $sc): ?>
    <input type="hidden" name="scopes[]" value="<?= View::e($sc) ?>">
  <?php endforeach; ?>

  <section class="<?= View::e($heroClass) ?>" aria-label="تأیید و انتشار یکپارچه روی سایت">
    <div class="publish-hero-copy">
      <?php if ($hasBlockers): ?>
        <span class="badge badge--err">نیازمند اصلاح پیش از انتشار</span>
        <h2 class="publish-hero-title">پیش از انتشار باید خطاهای زیر برطرف شوند</h2>
        <p class="publish-hero-desc">موارد مشخص‌شده در کادر خطا را اصلاح کنید و دوباره این صفحه را باز نمایید.</p>
      <?php elseif ($totalPending > 0 || $changesCount > 0): ?>
        <span class="badge badge--warn">آمادهٔ انتشار و همگام‌سازی</span>
        <h2 class="publish-hero-title">تغییرات جدید آمادهٔ نمایش روی سایت هستند</h2>
        <p class="publish-hero-desc">
          با زدن دکمهٔ تأیید،
          <?php if ($changesCount > 0): ?>
            <strong><?= View::faNum($changesCount) ?> بخش و صفحهٔ سایت</strong>
          <?php else: ?>
            <strong>همهٔ بخش‌های سایت</strong>
          <?php endif; ?>
          به‌صورت یکپارچه به‌روزرسانی و همگام می‌شوند.
        </p>
        <?php if ($changedModuleBadges !== []): ?>
          <div class="publish-pending-pills">
            <?php foreach ($changedModuleBadges as $mb): ?>
              <span class="badge badge--info"><?= View::e($mb) ?></span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      <?php else: ?>
        <span class="badge badge--ok">همگام ✓</span>
        <h2 class="publish-hero-title">همهٔ بخش‌های سایت همگام و به‌روز هستند</h2>
        <p class="publish-hero-desc">در حال حاضر تغییر منتشرنشده‌ای وجود ندارد. در صورت نیاز می‌توانید همگام‌سازی کامل سایت را دوباره اجرا کنید.</p>
      <?php endif; ?>
    </div>

    <div class="publish-hero-cta">
      <?php if ($isFilteredScope): ?>
        <a class="btn btn--secondary" href="<?= View::e($publishUrl) ?>">انتشار کل سایت</a>
      <?php endif; ?>
      <button
        type="submit"
        class="btn btn--lg <?= ($totalPending > 0 || $changesCount > 0 || $hasBlockers) ? 'btn--primary' : 'btn--secondary' ?>"
        <?= $hasBlockers ? 'disabled' : '' ?>
        data-confirm="آیا همهٔ تغییرات ذخیره‌شده به‌صورت یکپارچه روی کل سایت منتشر و همگام‌سازی شوند؟"
      >
        <?= ($totalPending > 0 || $changesCount > 0) ? 'تأیید و انتشار همهٔ تغییرات روی سایت' : 'همگام‌سازی مجدد کل سایت' ?>
      </button>
    </div>
  </section>

  <?php if ($hasBlockers): ?>
    <section class="alert alert--error" role="alert">
      <div class="stack-sm">
        <strong>مواردی که مانع انتشار هستند:</strong>
        <ul class="list-clean">
          <?php foreach ($errors as $err): ?>
            <li><?= View::e((string) $err) ?></li>
          <?php endforeach; ?>
          <?php foreach ($brokenErrors as $bl): ?>
            <li>
              لینک شکسته در <span class="mono"><?= View::e((string) ($bl['source'] ?? '')) ?></span> →
              <span class="mono"><?= View::e((string) ($bl['target'] ?? '')) ?></span>
              (<?= View::e((string) ($bl['reason'] ?? '')) ?>)
            </li>
          <?php endforeach; ?>
          <?php foreach ($unresolvedTokens as $uFile => $toks): ?>
            <li>مقدار پویا تکمیل‌نشده در <span class="mono"><?= View::e((string) $uFile) ?></span>: <?= View::e(implode('، ', (array) $toks)) ?></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </section>
  <?php endif; ?>

  <?php if ($conflicts !== []): ?>
    <section class="alert alert--error" aria-label="تغییر دستی فایل‌ها روی سرور">
      <div class="stack-sm">
        <strong>برخی فایل‌های سایت بیرون از پنل تغییر داده شده‌اند:</strong>
        <p class="m-0 text-sm">مشخص کنید کدام نسخه روی سایت باقی بماند (نسخهٔ قبلی به‌صورت خودکار ذخیره می‌شود):</p>
        <?php foreach ($conflicts as $c): ?>
          <?php $cid = (string) ($c['id'] ?? ''); ?>
          <div class="conflict-box">
            <div>
              <strong><?= View::e((string) ($c['label'] ?? $c['file'] ?? $cid)) ?></strong>
              <?php if (!empty($c['reason'])): ?>
                <span class="text-sm text-muted"> — <?= View::e((string) $c['reason']) ?></span>
              <?php endif; ?>
            </div>
            <div class="conflict-options">
              <label><input type="radio" name="conflict[<?= View::e($cid) ?>]" value="overwrite" checked> جایگزینی با تغییرات پنل</label>
              <label><input type="radio" name="conflict[<?= View::e($cid) ?>]" value="keep"> حفظ نسخهٔ فعلی سرور</label>
              <label><input type="radio" name="conflict[<?= View::e($cid) ?>]" value="abort"> لغو انتشار</label>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
  <?php if (!empty($draftProducts)): ?>
    <section class="alert alert--warning" role="status">
      <div class="stack-sm">
        <strong>توجه: <?= View::faNum(count($draftProducts)) ?> محصول در حالت «پیش‌نویس» قرار دارد و در هدر، فوتر و صفحهٔ اصلی نمایش داده نمی‌شود:</strong>
        <div class="row-actions">
          <?php foreach ($draftProducts as $dp): ?>
            <a class="badge badge--warn" href="<?= View::e(Router::url($config, 'products', ['action' => 'edit', 'id' => (int) $dp['id']])) ?>">
              <?= View::e((string) $dp['title']) ?> (ویرایش وضعیت ↗)
            </a>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
  <?php endif; ?>
</form>

<!-- Simple Module Overview Strip -->
<section class="publish-modules-grid" aria-label="وضعیت بخش‌های سایت">
  <?php foreach ($modules as $mKey => $mod): ?>
    <?php
      $cnt = (int) ($mod['count'] ?? 0);
      $route = (string) ($mod['route'] ?? 'dashboard');
      $mUrl = Router::url($config, $route);
    ?>
    <article class="publish-module-card">
      <div class="publish-module-top">
        <span class="publish-module-name"><?= View::e((string) ($mod['label'] ?? $mKey)) ?></span>
        <span class="badge <?= $cnt > 0 ? 'badge--warn' : 'badge--ok' ?>">
          <?= $cnt > 0 ? View::faNum($cnt) . ' تغییر جدید' : 'هماهنگ ✓' ?>
        </span>
      </div>
      <?php if ($mKey === 'content' && !empty($mod['pages'])): ?>
        <div class="text-sm text-muted">
          <?= View::e(implode('، ', array_slice(array_keys((array) $mod['pages']), 0, 2))) ?>
          <?php if (count((array) $mod['pages']) > 2): ?>و ...<?php endif; ?>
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
        <div class="text-sm text-muted">تغییر منتشرنشده‌ای ندارد</div>
      <?php endif; ?>
      <a class="publish-module-link" href="<?= View::e($mUrl) ?>">ویرایش این بخش ↗</a>
    </article>
  <?php endforeach; ?>
</section>

<!-- Technical & Advanced Details (Collapsed by default) -->
<div class="stack-md">
  <details class="adv-accordion"<?= ($hasWarnings || $isFilteredScope) ? ' open' : '' ?>>
    <summary>
      <span>بررسی‌های فنی و انتخاب بخش‌های دلخواه</span>
      <span class="badge <?= $hasBlockers ? 'badge--err' : ($hasWarnings ? 'badge--warn' : 'badge--ok') ?>">
        <?= $hasBlockers ? 'دارای خطا' : ($hasWarnings ? 'دارای یادآوری' : 'تأییدشده ✓') ?>
      </span>
    </summary>
    <div class="adv-accordion-body">
      <div class="rt-list">
        <?php if (in_array('products', $selectedScopes, true)): ?>
          <span class="badge <?= $rtProductsOk ? 'badge--ok' : 'badge--err' ?>">
            <?= $rtProductsOk ? '✓' : '✕' ?> ساختار محصولات سالم است
          </span>
        <?php endif; ?>
        <?php if (in_array('articles', $selectedScopes, true)): ?>
          <span class="badge <?= $rtArticlesOk ? 'badge--ok' : 'badge--err' ?>">
            <?= $rtArticlesOk ? '✓' : '✕' ?> ساختار مقالات سالم است
          </span>
        <?php endif; ?>
        <?php if (in_array('content', $selectedScopes, true)): ?>
          <span class="badge <?= $rtSlotsOk ? 'badge--ok' : 'badge--err' ?>">
            <?= $rtSlotsOk ? '✓' : '✕' ?> متن صفحات سالم است (<?= View::faNum((int) ($roundTrip['slots']['checked'] ?? 0)) ?> فایل)
          </span>
        <?php endif; ?>
      </div>

      <?php if ($hasWarnings): ?>
        <div class="alert alert--warning">
          <div class="stack-sm">
            <strong>یادآوری‌ها:</strong>
            <ul class="list-clean">
              <?php foreach ($warnings as $w): ?>
                <li><?= View::e((string) $w) ?></li>
              <?php endforeach; ?>
              <?php foreach ((array) ($brokenLinks['warnings'] ?? []) as $bw): ?>
                <li>لینک داخلی: <span class="mono"><?= View::e((string) ($bw['source'] ?? '')) ?></span> → <span class="mono"><?= View::e((string) ($bw['target'] ?? '')) ?></span> (<?= View::e((string) ($bw['reason'] ?? '')) ?>)</li>
              <?php endforeach; ?>
              <?php foreach ($countWarnings as $cw): ?>
                <li>شمارش ثابت در <span class="mono"><?= View::e((string) $cw['file']) ?>:<?= (int) $cw['line'] ?></span> («<?= View::e((string) $cw['match']) ?>»)</li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
      <?php endif; ?>

      <form method="get" action="<?= View::e($config->adminBaseUrl . '/index.php') ?>" class="stack-sm">
        <input type="hidden" name="p" value="publish">
        <div class="text-sm text-muted">انتشار محدود به بخش‌های خاص (پیشنهاد می‌شود همه انتخاب بمانند تا سایت کاملاً همگام باشد):</div>
        <div class="checkbox-group">
          <?php foreach ($allScopes as $sc): ?>
            <label class="checkbox-pill">
              <input type="checkbox" name="scopes[]" value="<?= View::e($sc) ?>" <?= in_array($sc, $selectedScopes, true) ? 'checked' : '' ?>>
              <span><?= View::e($scopeLabels[$sc] ?? $sc) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <div class="row-actions">
          <button type="submit" class="btn btn--sm btn--secondary">اعمال فیلتر بخش‌ها</button>
          <?php if ($isFilteredScope): ?>
            <a class="btn btn--sm btn--secondary" href="<?= View::e($publishUrl) ?>">بازگشت به کل سایت</a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </details>

  <details class="adv-accordion">
    <summary>
      <span>جزئیات فنی فایل‌های در حال تغییر</span>
      <span class="badge badge--neutral"><?= View::faNum($changesCount) ?> فایل</span>
    </summary>
    <div class="adv-accordion-body">
      <?php if ($diffs === []): ?>
        <p class="m-0 text-sm text-muted">همهٔ فایل‌های سایت با آخرین وضعیت ذخیره‌شده برابر هستند.</p>
      <?php else: ?>
        <?php foreach ($diffs as $item): ?>
          <details class="diff-card">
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
          پس از انتشار، نقشهٔ سایت (<span class="mono">sitemap.xml</span>) نیز با <?= View::faNum((int) ($sitemapPreview['url_count'] ?? 0)) ?> نشانی به‌روزرسانی می‌شود.
        </div>
      <?php endif; ?>
    </div>
  </details>

  <details class="adv-accordion">
    <summary>
      <span>تاریخچهٔ انتشارها و بازگشت به نسخهٔ قبل</span>
      <span class="badge badge--neutral"><?= View::faNum(count($publishHistory)) ?> مورد</span>
    </summary>
    <div class="adv-accordion-body">
      <?php if ($publishHistory === []): ?>
        <p class="m-0 text-sm text-muted">هنوز انتشاری ثبت نشده است.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="data-table">
            <thead>
              <tr>
                <th>خلاصه</th>
                <th>کاربر</th>
                <th>زمان</th>
                <th>بازگشت</th>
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
                  <td>
                    <div><?= View::e((string) ($row['summary'] ?? '')) ?></div>
                    <?php if ($isRolledBack): ?>
                      <span class="badge badge--warn">بازگردانی‌شده</span>
                    <?php endif; ?>
                  </td>
                  <td><?= View::e($pubUser) ?></td>
                  <td class="text-sm"><?= View::e(JalaliDate::formatDateTime((string) ($row['created_at'] ?? ''), $timezone, true)) ?></td>
                  <td>
                    <?php if ($sid !== '' && str_starts_with($sid, 'pub_')): ?>
                      <form method="post" action="<?= View::e($publishUrl) ?>" data-confirm="آیا سایت به وضعیت قبل از این انتشار برگردانده شود؟">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="rollback">
                        <input type="hidden" name="snapshot_id" value="<?= View::e($sid) ?>">
                        <button type="submit" class="btn btn--sm btn--secondary">بازگشت به این نسخه</button>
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
    </div>
  </details>

  <?php if ($supportedTokens !== [] || $redirects !== []): ?>
    <details class="adv-accordion">
      <summary>
        <span>تنظیمات پیشرفته (مقادیر خودکار و تغییر مسیرهای ۳۰۱)</span>
        <span class="badge badge--neutral"><?= View::faNum(count($supportedTokens) + count($redirects)) ?></span>
      </summary>
      <div class="adv-accordion-body">
        <?php if ($supportedTokens !== []): ?>
          <div class="table-wrap">
            <table class="data-table">
              <thead>
                <tr>
                  <th>کد خودکار</th>
                  <th>توضیح</th>
                  <th>مقدار فعلی</th>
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
        <?php endif; ?>

        <?php if ($redirects !== []): ?>
          <div class="table-wrap">
            <table class="data-table">
              <thead>
                <tr>
                  <th>مسیر قبلی</th>
                  <th>مسیر جدید</th>
                  <th>توضیح</th>
                  <th>تاریخ</th>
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
        <?php endif; ?>
      </div>
    </details>
  <?php endif; ?>
</div>
