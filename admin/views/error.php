<?php
declare(strict_types=1);

use NdtAdmin\Core\Config;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

/** @var Config $config */
/** @var int $errorCode */
/** @var string $customMessage */

$adminUrl = $config->adminBaseUrl;
$logoUrl = $config->siteBaseUrlPath . '/assets/logo/NDT-logo-mark.svg';
$homeHref = !empty($user) ? Router::url($config, 'dashboard') : Router::url($config, 'login');

$errorMap = [
    403 => [
        'badgeClass' => 'badge--err',
        'badge' => 'خطای ۴۰۳',
        'pageTitle' => 'خطای ۴۰۳ — دسترسی غیرمجاز',
        'heading' => 'دسترسی به این بخش مجاز نیست',
        'message' => 'شما مجوز دسترسی به این مسیر یا منبع را ندارید.',
        'btn' => 'بازگشت به پنل',
    ],
    404 => [
        'badgeClass' => 'badge--warn',
        'badge' => 'خطای ۴۰۴',
        'pageTitle' => 'خطای ۴۰۴ — صفحه پیدا نشد',
        'heading' => 'صفحهٔ درخواستی یافت نشد',
        'message' => 'نشانی واردشده در پنل مدیریت نوین درب تهران وجود ندارد یا جابه‌جا شده است.',
        'btn' => 'بازگشت به داشبورد',
    ],
    500 => [
        'badgeClass' => 'badge--err',
        'badge' => 'خطای ۵۰۰',
        'pageTitle' => 'خطای ۵۰۰ — خطای داخلی سرور',
        'heading' => 'خطای داخلی سرور رخ داد',
        'message' => 'جزئیات خطا بهصورت امن در فایل لاگ سرور ثبت شد. لطفاً لحظاتی دیگر دوباره تلاش کنید.',
        'btn' => 'بازگشت به پنل',
    ],
];

$meta = $errorMap[$errorCode] ?? $errorMap[404];
$displayMsg = !empty($customMessage) ? $customMessage : $meta['message'];
$showDebug = ($errorCode === 500 && !empty($user) && !empty($debugInfo) && is_array($debugInfo));
?>
<!doctype html>
<html lang="fa" dir="rtl" data-theme="light" data-dark-disabled="1">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow,noarchive">
<title><?= View::e($meta['pageTitle']) ?> | <?= View::e(Config::APP_NAME) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= View::e($logoUrl) ?>">
<link rel="stylesheet" href="<?= View::e($adminUrl) ?>/assets/css/admin.css">
</head>
<body class="auth-page">
  <main class="auth-card<?= $showDebug ? ' auth-card--wide' : '' ?>">
    <div class="auth-brand">
      <span class="auth-brand-mark"><img src="<?= View::e($logoUrl) ?>" alt="لوگوی نوین درب تهران"></span>
      <div>
        <span class="badge <?= View::e($meta['badgeClass']) ?>"><?= View::e($meta['badge']) ?></span>
        <h1 class="page-title auth-title mt-xs"><?= View::e($meta['heading']) ?></h1>
      </div>
    </div>
    <p class="page-subtitle"><?= View::e($displayMsg) ?></p>
    <?php if ($showDebug): ?>
      <div class="alert alert--warning" role="alert">
        <div>
          <strong>حالت عیب‌یابی (Debug Mode) فعال است</strong>
          <p class="page-subtitle">جزئیات زیر فقط برای مدیر واردشده نمایش داده می‌شود. پس از رفع خطا، حتماً این گزینه را در «تنظیمات» خاموش کنید.</p>
        </div>
      </div>
      <pre class="code-box"><?= View::e(
          'Type: ' . (string) ($debugInfo['class'] ?? 'Throwable') . "\n"
          . 'File: ' . (string) ($debugInfo['file'] ?? '') . ':' . (string) ($debugInfo['line'] ?? 0) . "\n"
          . 'Message: ' . (string) ($debugInfo['message'] ?? '')
      ) ?></pre>
    <?php endif; ?>
    <div>
      <a class="btn btn--primary" href="<?= View::e($homeHref) ?>"><?= View::e($meta['btn']) ?></a>
    </div>
  </main>
</body>
</html>
