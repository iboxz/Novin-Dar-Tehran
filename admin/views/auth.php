<?php
declare(strict_types=1);

use NdtAdmin\Core\Config;
use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

/** @var Config $config */
/** @var string $mode 'login'|'reset'|'setup' */
/** @var string $pageTitle */
/** @var array<int, array{type: string, message: string}> $flashes */

$adminUrl = $config->adminBaseUrl;
$logoUrl = $config->siteBaseUrlPath . '/assets/logo/NDT-logo-mark.svg';
$siteUrl = $config->siteBaseUrlPath ?: '/';
$isWide = ($mode === 'setup' || $mode === 'reset');
?>
<!doctype html>
<html lang="fa" dir="rtl" data-theme="light" data-dark-disabled="1">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow,noarchive">
<title><?= View::e($pageTitle) ?> | <?= View::e(Config::APP_NAME) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= View::e($logoUrl) ?>">
<link rel="stylesheet" href="<?= View::e($adminUrl) ?>/assets/css/admin.css">
</head>
<body class="auth-page">
  <main class="auth-card<?= $isWide ? ' auth-card--wide' : '' ?>">
    <div class="auth-brand">
      <span class="auth-brand-mark"><img src="<?= View::e($logoUrl) ?>" alt="لوگوی نوین درب تهران"></span>
      <div>
        <?php if ($mode === 'setup'): ?>
          <h1 class="page-title auth-title">نوین درب تهران — راه‌اندازی اولیه</h1>
          <p class="page-subtitle">نصب یک‌بارمصرف پنل مدیریت (فاز ۱)</p>
        <?php elseif ($mode === 'reset'): ?>
          <h1 class="page-title auth-title--compact">بازیابی رمز عبور با فایل توکن</h1>
          <p class="page-subtitle">روش امن بدون ایمیل از طریق cPanel File Manager یا FTP</p>
        <?php else: ?>
          <h1 class="page-title auth-title">ورود به پنل مدیریت</h1>
          <p class="page-subtitle">نوین درب تهران</p>
        <?php endif; ?>
      </div>
    </div>

    <?php if (!empty($flashes)): ?>
      <?php foreach ($flashes as $f): ?>
        <div class="alert alert--<?= View::e($f['type'] === 'success' ? 'ok' : ($f['type'] === 'error' ? 'error' : $f['type'])) ?>" role="status">
          <?= View::e($f['message']) ?>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($mode === 'setup'): ?>
      <?php if (!empty($locked)): ?>
        <div class="alert alert--warning" role="alert">
          <div>
            <strong>نصب اولیه قفل شده است</strong>
            <p class="mt-xs m-0">فایل قفل <span class="mono">setup.lock</span> فعال است و حساب مدیر از قبل ایجاد شده است. برای دسترسی به پنل وارد شوید.</p>
          </div>
        </div>
        <div>
          <a class="btn btn--primary" href="<?= View::e(Router::url($config, 'login')) ?>">ورود به پنل مدیریت</a>
        </div>
      <?php else: ?>
        <div class="alert alert--info">
          <div>
            <strong>مسیر ذخیره‌سازی تشخیص‌داده‌شده:</strong>
            <span class="mono"><?= View::e($storagePath) ?></span>
            <?php if (!empty($storageIsExternal)): ?>
              <span class="badge badge--ok">خارج از public_html</span>
            <?php else: ?>
              <span class="badge badge--warn">حالت fallback محافظت‌شده</span>
            <?php endif; ?>
          </div>
        </div>

        <?php if (empty($storageWritable)): ?>
          <div class="alert alert--error" role="alert">
            مسیر ذخیره‌سازی قابل نوشتن نیست. لطفاً سطح دسترسی پوشه را در File Manager روی ۰۷۵۰ یا ۰۷۵۵ قرار دهید.
          </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
          <div class="alert alert--error" role="alert">
            <ul class="list-clean">
              <?php foreach ($errors as $err): ?>
                <li><?= View::e($err) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>

        <form method="post" action="<?= View::e($adminUrl) ?>/setup.php" class="form-grid form-grid--2" novalidate>
          <?= Csrf::field() ?>

          <div class="field">
            <label for="setup-username">نام کاربری مدیر</label>
            <input id="setup-username" name="username" type="text" class="input" required minlength="3" maxlength="32" autocomplete="username" dir="ltr" value="<?= View::e($old['username'] ?? '') ?>" placeholder="ndt_admin">
            <span class="field-hint">حروف انگلیسی، اعداد، نقطه یا خط تیره (۳ تا ۳۲ کاراکتر)</span>
          </div>

          <div class="field">
            <label for="setup-timezone">منطقهٔ زمانی</label>
            <select id="setup-timezone" name="timezone" class="select">
              <option value="Asia/Tehran"<?= ($old['timezone'] ?? '') === 'Asia/Tehran' ? ' selected' : '' ?>>تهران (Asia/Tehran)</option>
              <option value="UTC"<?= ($old['timezone'] ?? '') === 'UTC' ? ' selected' : '' ?>>UTC</option>
            </select>
          </div>

          <div class="field">
            <label for="setup-password">رمز عبور قوی</label>
            <input id="setup-password" name="password" type="password" class="input" required minlength="12" autocomplete="new-password" dir="ltr" data-password-strength="setup-pw-meter">
            <div id="setup-pw-meter" class="strength-meter" aria-live="polite">
              <div class="strength-bar"><div class="strength-fill"></div></div>
              <span class="strength-text">حداقل ۱۲ کاراکتر شامل حروف بزرگ، کوچک، عدد و نماد</span>
            </div>
          </div>

          <div class="field">
            <label for="setup-password-confirm">تکرار رمز عبور</label>
            <input id="setup-password-confirm" name="password_confirm" type="password" class="input" required minlength="12" autocomplete="new-password" dir="ltr">
          </div>

          <div class="field field--full">
            <label for="setup-base-url">آدرس پایهٔ سایت (بدون اسلش پایانی)</label>
            <input id="setup-base-url" name="base_url" type="url" class="input" required dir="ltr" value="<?= View::e($old['base_url'] ?? '') ?>" placeholder="https://novindarbtehran.ir">
            <span class="field-hint">برای تولید sitemap.xml و جایگزینی آدرس‌های نمونه استفاده می‌شود.</span>
          </div>

          <div class="field field--full">
            <button type="submit" class="btn btn--primary">تکمیل نصب و قفل‌کردن setup</button>
          </div>
        </form>
      <?php endif; ?>

    <?php elseif ($mode === 'reset'): ?>
      <div class="alert <?= !empty($tokenFileExists) ? 'alert--ok' : 'alert--info' ?>">
        <div>
          <strong>وضعیت فایل توکن:</strong>
          <?= !empty($tokenFileExists) ? 'فایل توکن در مسیر مجاز شناسایی شد.' : 'فایل توکن هنوز روی سرور قرار داده نشده است.' ?>
          <div class="mono mt-xs text-sm break-all"><?= View::e($tokenPathDisplay ?? '') ?></div>
        </div>
      </div>

      <div class="card card--tint">
        <div class="card-body stack-sm">
          <strong>مراحل بازیابی امن:</strong>
          <ol class="list-clean">
            <li>وارد File Manager هاست cPanel یا FTP شوید.</li>
            <li>در مسیر دقیق بالا یک فایل با نام <span class="mono">reset-password.token</span> بسازید.</li>
            <li>یک رشتهٔ تصادفی حداقل ۲۴ کاراکتری داخل آن ذخیره کنید (حداکثر اعتبار: ۱ ساعت).</li>
            <li>همان رشته و رمز عبور جدید را در فرم زیر ثبت کنید. فایل توکن پس از موفقیت خودکار حذف می‌شود.</li>
          </ol>
        </div>
      </div>

      <?php if (!empty($error)): ?>
        <div class="alert alert--error" role="alert"><?= View::e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= View::e(Router::url($config, 'reset-password')) ?>" class="form-grid form-grid--2">
        <?= Csrf::field() ?>

        <div class="field">
          <label for="reset-username">نام کاربری</label>
          <input id="reset-username" name="username" type="text" class="input" required dir="ltr" value="<?= View::e($username ?? '') ?>">
        </div>

        <div class="field">
          <label for="reset-token">توکن داخل فایل</label>
          <input id="reset-token" name="reset_token" type="text" class="input" required minlength="24" dir="ltr" autocomplete="off">
        </div>

        <div class="field">
          <label for="reset-new-pw">رمز عبور جدید</label>
          <input id="reset-new-pw" name="new_password" type="password" class="input" required minlength="12" dir="ltr" autocomplete="new-password" data-password-strength="reset-pw-meter">
          <div id="reset-pw-meter" class="strength-meter" aria-live="polite">
            <div class="strength-bar"><div class="strength-fill"></div></div>
            <span class="strength-text">حداقل ۱۲ کاراکتر شامل حروف بزرگ، کوچک، عدد و نماد</span>
          </div>
        </div>

        <div class="field">
          <label for="reset-confirm-pw">تکرار رمز عبور جدید</label>
          <input id="reset-confirm-pw" name="confirm_password" type="password" class="input" required minlength="12" dir="ltr" autocomplete="new-password">
        </div>

        <div class="field field--full">
          <button type="submit" class="btn btn--primary">تغییر رمز عبور و خروج همهٔ دستگاه‌ها</button>
        </div>
      </form>

      <div class="auth-links">
        <a href="<?= View::e(Router::url($config, 'login')) ?>">بازگشت به صفحهٔ ورود</a>
      </div>

    <?php else: ?>
      <?php if (!empty($error)): ?>
        <div class="alert alert--error" role="alert"><?= View::e($error) ?></div>
      <?php endif; ?>

      <?php if (!empty($pending2fa)): ?>
        <div class="alert alert--info">
          کد ۶ رقمی اپلیکیشن Authenticator (یا یکی از کدهای بازیابی یک‌بارمصرف) را وارد کنید.
        </div>

        <form method="post" action="<?= View::e(Router::url($config, 'login')) ?>" class="form-grid">
          <?= Csrf::field() ?>
          <input type="hidden" name="login_step" value="totp">

          <div class="field">
            <label for="login-totp">کد ۶ رقمی TOTP یا کد بازیابی</label>
            <input id="login-totp" name="totp_code" type="text" class="input mono" required autofocus autocomplete="one-time-code" dir="ltr" placeholder="123456">
          </div>

          <button type="submit" class="btn btn--primary">تأیید و ورود دائمی این دستگاه</button>
        </form>

        <form method="post" action="<?= View::e(Router::url($config, 'login')) ?>">
          <?= Csrf::field() ?>
          <input type="hidden" name="login_step" value="cancel_2fa">
          <button type="submit" class="btn btn--sm btn--secondary">بازگشت به ورود با نام کاربری</button>
        </form>
      <?php else: ?>
        <form method="post" action="<?= View::e(Router::url($config, 'login')) ?>" class="form-grid">
          <?= Csrf::field() ?>
          <input type="hidden" name="login_step" value="password">

          <div class="field">
            <label for="login-username">نام کاربری</label>
            <input id="login-username" name="username" type="text" class="input" required autocomplete="username" dir="ltr" value="<?= View::e($username ?? '') ?>">
          </div>

          <div class="field">
            <label for="login-password">رمز عبور</label>
            <input id="login-password" name="password" type="password" class="input" required autocomplete="current-password" dir="ltr">
          </div>

          <button type="submit" class="btn btn--primary">ورود و ثبت دائمی این دستگاه</button>
        </form>

        <p class="field-hint m-0">
          پس از اولین ورود موفق، این مرورگر بدون نیاز به ورود مجدد متصل می‌ماند مگر آنکه خروج بزنید یا دستگاه را از بخش امنیت لغو کنید.
        </p>

        <div class="auth-links">
          <a href="<?= View::e(Router::url($config, 'reset-password')) ?>">فراموشی رمز عبور (بازیابی با فایل توکن)</a>
          <a href="<?= View::e($siteUrl) ?>">بازگشت به سایت</a>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </main>

  <script src="<?= View::e($adminUrl) ?>/assets/js/admin.js"></script>
</body>
</html>
