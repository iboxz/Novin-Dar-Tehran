<?php
declare(strict_types=1);

use NdtAdmin\Core\Config;
use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

/** @var Config $config */
/** @var string $pageTitle */
/** @var string $content */
/** @var array<string, mixed>|null $user */
/** @var array<int, array{type: string, message: string}> $flashes */

$activeNav = $activeNav ?? 'products';
$timezone = $timezone ?? Config::DEFAULT_TIMEZONE;
$adminUrl = $config->adminBaseUrl;
$siteUrl = $config->siteBaseUrlPath ?: '/';
$logoUrl = $config->siteBaseUrlPath . '/assets/logo/NDT-logo-mark.svg';
$username = (string) ($user['username'] ?? 'مدیر');
$avatarInitial = mb_strtoupper(mb_substr($username, 0, 1, 'UTF-8'), 'UTF-8');
$todayJalali = JalaliDate::formatDate(time(), $timezone, true);
$bodyClass = trim((string) ($bodyClass ?? ''));
$newInquiriesCount = max(0, (int) ($newInquiriesCount ?? 0));

$primaryNav = [
    ['id' => 'inquiries', 'label' => 'درخواست‌ها', 'href' => Router::url($config, 'inquiries'), 'badge' => $newInquiriesCount, 'icon' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>'],
    ['id' => 'products', 'label' => 'محصولات', 'href' => Router::url($config, 'products'), 'icon' => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><path d="M3.3 7 12 12l8.7-5M12 22V12"/>'],
    ['id' => 'articles', 'label' => 'مقالات', 'href' => Router::url($config, 'articles'), 'icon' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M16 13H8M16 17H8M10 9H8"/>'],
    ['id' => 'content', 'label' => 'متن صفحات', 'href' => Router::url($config, 'content'), 'icon' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>'],
    ['id' => 'global', 'label' => 'تماس و منو', 'href' => Router::url($config, 'global'), 'icon' => '<path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>'],
    ['id' => 'media', 'label' => 'تصاویر', 'href' => Router::url($config, 'media'), 'icon' => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/>'],
    ['id' => 'publish', 'label' => 'انتشار روی سایت', 'href' => Router::url($config, 'publish'), 'icon' => '<path d="M12 2v10"/><path d="m17 7-5-5-5 5"/><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>', 'highlight' => true],
];

$mobileNav = array_values(array_filter($primaryNav, static fn (array $it): bool => !in_array($it['id'], ['global', 'media'], true)));

$toolsNav = [
    ['id' => 'dashboard', 'label' => 'پیشخوان وضعیت', 'href' => Router::url($config, 'dashboard'), 'icon' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>'],
    ['id' => 'quality', 'label' => 'بررسی سئو و کیفیت', 'href' => Router::url($config, 'quality'), 'icon' => '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>'],
    ['id' => 'sitemap', 'label' => 'نقشهٔ سایت', 'href' => Router::url($config, 'sitemap'), 'icon' => '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/>'],
    ['id' => 'backup', 'label' => 'نسخهٔ پشتیبان', 'href' => Router::url($config, 'backup'), 'icon' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>'],
    ['id' => 'settings', 'label' => 'تنظیمات سایت', 'href' => Router::url($config, 'settings'), 'icon' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>'],
    ['id' => 'security', 'label' => 'امنیت و ورود', 'href' => Router::url($config, 'security'), 'icon' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>'],
    ['id' => 'system', 'label' => 'وضعیت سیستم', 'href' => Router::url($config, 'system'), 'icon' => '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>'],
    ['id' => 'audit', 'label' => 'گزارش فعالیت‌ها', 'href' => Router::url($config, 'audit'), 'icon' => '<path d="M12 8v4l3 3"/><circle cx="12" cy="12" r="10"/>'],
];

$toolsActiveIds = array_column($toolsNav, 'id');
$toolsGroupOpen = in_array($activeNav, $toolsActiveIds, true);
?>
<!doctype html>
<html lang="fa" dir="rtl" data-theme="light" data-dark-disabled="1">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow,noarchive">
<title><?= View::e($pageTitle) ?> | <?= View::e(Config::APP_NAME) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= View::e($logoUrl) ?>">
<?php foreach (($extraStylesheets ?? []) as $extraSheet): ?>
  <?php if (is_string($extraSheet) && $extraSheet !== ''): ?>
<link rel="stylesheet" href="<?= View::e($extraSheet) ?>">
  <?php endif; ?>
<?php endforeach; ?>
<link rel="stylesheet" href="<?= View::e($adminUrl) ?>/assets/css/admin.css">
</head>
<body<?= $bodyClass !== '' ? ' class="' . View::e($bodyClass) . '"' : '' ?>>
<a class="skip-link" href="#main-content">رفتن به محتوای اصلی</a>

<div class="app-shell">
  <div id="sidebar-backdrop" class="sidebar-backdrop" hidden></div>

  <aside id="admin-sidebar" class="sidebar" aria-label="منوی مدیریت">
    <div class="sidebar-head">
      <a class="brand-link" href="<?= View::e(Router::url($config, 'products')) ?>">
        <span class="brand-mark"><img src="<?= View::e($logoUrl) ?>" alt="لوگوی نوین درب تهران"></span>
        <span class="brand-text">
          <span class="brand-title">نوین درب تهران</span>
          <span class="brand-sub">مدیریت سایت</span>
        </span>
      </a>
      <button type="button" class="sidebar-collapse-btn" data-sidebar-collapse aria-label="جمع یا باز کردن منو" aria-expanded="true" title="جمع/باز کردن سایدبار">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>
      </button>
    </div>

    <nav class="sidebar-nav" aria-label="ناوبری بخش‌های پنل">
      <div>
        <div class="nav-section-title">بخش‌های اصلی</div>
        <ul class="nav-list">
          <?php foreach ($primaryNav as $item): ?>
            <li>
              <a class="nav-link<?= !empty($item['highlight']) ? ' nav-link--publish' : '' ?>" href="<?= View::e($item['href']) ?>"<?= $activeNav === $item['id'] ? ' aria-current="page"' : '' ?>>
                <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $item['icon'] ?></svg>
                <span class="nav-label"><?= View::e($item['label']) ?></span>
                <?php if (!empty($item['badge'])): ?>
                  <span class="nav-badge nav-badge--alert"><?= View::faNum((int) $item['badge']) ?></span>
                <?php endif; ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>

      <details class="sidebar-tools-group"<?= $toolsGroupOpen ? ' open' : '' ?>>
        <summary class="nav-section-title nav-section-toggle">
          <span>ابزارهای پیشرفته و تنظیمات</span>
          <svg class="nav-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </summary>
        <ul class="nav-list nav-list--compact">
          <?php foreach ($toolsNav as $item): ?>
            <li>
              <a class="nav-link" href="<?= View::e($item['href']) ?>"<?= $activeNav === $item['id'] ? ' aria-current="page"' : '' ?>>
                <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $item['icon'] ?></svg>
                <span class="nav-label"><?= View::e($item['label']) ?></span>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </details>
    </nav>

    <div class="sidebar-foot">
      <div class="sidebar-foot-text sidebar-cta-foot">
        <a href="<?= View::e($siteUrl) ?>" target="_self" class="btn btn--sm btn--secondary btn--full">مشاهدهٔ سایت ↗</a>
      </div>
    </div>
  </aside>

  <div class="main-col">
    <header class="topbar">
      <div class="topbar-start">
        <button type="button" class="mobile-menu-btn" data-mobile-menu aria-label="باز کردن منوی موبایل" aria-controls="admin-sidebar" aria-expanded="false">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
        </button>

        <div class="topbar-search">
          <label class="sr-only" for="global-quick-search">جستجوی سریع در پنل</label>
          <svg class="topbar-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
          <input id="global-quick-search" type="search" placeholder="جستجوی سریع بخش‌ها (Ctrl+K)" autocomplete="off">
          <div id="global-search-results" class="search-results-pop" hidden></div>
        </div>
      </div>

      <div class="topbar-end">
        <span class="topbar-date"><?= View::e($todayJalali) ?></span>

        <div class="user-menu-wrap">
          <button type="button" class="user-menu-trigger" data-user-menu-btn aria-expanded="false" aria-haspopup="menu">
            <span class="user-avatar" aria-hidden="true"><?= View::e($avatarInitial) ?></span>
            <span><?= View::e($username) ?></span>
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
          </button>

          <div class="user-dropdown" data-user-menu-dropdown role="menu" hidden>
            <a href="<?= View::e(Router::url($config, 'publish')) ?>" role="menuitem">انتشار روی سایت</a>
            <a href="<?= View::e(Router::url($config, 'settings')) ?>" role="menuitem">تنظیمات سایت</a>
            <a href="<?= View::e(Router::url($config, 'backup')) ?>" role="menuitem">نسخهٔ پشتیبان</a>
            <a href="<?= View::e(Router::url($config, 'security')) ?>" role="menuitem">امنیت و ورود</a>
            <form method="post" action="<?= View::e(Router::url($config, 'logout')) ?>">
              <?= Csrf::field() ?>
              <button type="submit" class="danger-item" role="menuitem" data-confirm="آیا از خروج از این دستگاه اطمینان دارید؟">خروج از این دستگاه</button>
            </form>
          </div>
        </div>
      </div>
    </header>

    <main id="main-content" class="page-main">
      <?= $content ?>
    </main>
  </div>
</div>

<nav class="mobile-bottom-nav" aria-label="دسترسی سریع موبایل">
  <?php foreach ($mobileNav as $item): ?>
    <a href="<?= View::e($item['href']) ?>"<?= $activeNav === $item['id'] ? ' aria-current="page"' : '' ?>>
      <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><?= $item['icon'] ?></svg>
      <span><?= View::e($item['label']) ?></span>
    </a>
  <?php endforeach; ?>
</nav>

<?php if (!empty($flashes)): ?>
  <div class="toast-stack" aria-live="polite" aria-atomic="true">
    <?php foreach ($flashes as $toast): ?>
      <div class="toast toast--<?= View::e($toast['type']) ?>" role="status">
        <span><?= View::e($toast['message']) ?></span>
        <button type="button" class="toast-close" aria-label="بستن اعلان">×</button>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<dialog id="confirm-modal" class="admin-modal" aria-labelledby="confirm-modal-title">
  <div class="modal-inner">
    <h2 id="confirm-modal-title" class="card-title">تأیید عملیات</h2>
    <p id="confirm-modal-message" class="page-subtitle"></p>
    <div class="modal-actions">
      <button type="button" id="confirm-modal-cancel" class="btn btn--secondary">انصراف</button>
      <button type="button" id="confirm-modal-ok" class="btn btn--primary">تأیید و ادامه</button>
    </div>
  </div>
</dialog>

<script src="<?= View::e($adminUrl) ?>/assets/js/admin.js"></script>
<?php foreach (($extraScripts ?? []) as $extraScript): ?>
  <?php if (is_string($extraScript) && $extraScript !== ''): ?>
<script src="<?= View::e($adminUrl . '/' . ltrim($extraScript, '/')) ?>"></script>
  <?php endif; ?>
<?php endforeach; ?>
</body>
</html>
