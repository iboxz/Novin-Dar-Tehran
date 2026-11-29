<?php
declare(strict_types=1);

use NdtAdmin\Core\Config;
use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

/** @var Config $config */
/** @var string $activeTab 'settings'|'security' */
/** @var string $timezone */
?>

<div class="page-header">
  <div>
    <?php if ($activeTab === 'security'): ?>
      <h1 class="page-title">دستگاه‌ها و امنیت حساب</h1>
      <p class="page-subtitle">مدیریت نشست‌های دائمی مرورگرها، تغییر رمز عبور و بازیابی بدون ایمیل</p>
    <?php else: ?>
      <h1 class="page-title">تنظیمات پنل و سایت</h1>
      <p class="page-subtitle">پیکربندی آدرس پایهٔ سایت، منطقهٔ زمانی و مدیریت رمز عبور</p>
    <?php endif; ?>
  </div>
  <?php if ($activeTab === 'security'): ?>
    <div class="page-actions">
      <?php if (count($devices ?? []) > 1): ?>
        <form method="post" action="<?= View::e(Router::url($config, 'security')) ?>">
          <?= Csrf::field() ?>
          <input type="hidden" name="action" value="revoke_others">
          <button type="submit" class="btn btn--secondary" data-confirm="آیا همهٔ دستگاه‌های دیگر (به‌جز همین مرورگر) خارج شوند؟">خروج همهٔ دستگاه‌های دیگر</button>
        </form>
      <?php endif; ?>
      <form method="post" action="<?= View::e(Router::url($config, 'security')) ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="revoke_all">
        <button type="submit" class="btn btn--danger" data-confirm="آیا از همهٔ دستگاه‌ها از جمله همین مرورگر خارج می‌شوید؟">خروج از همهٔ دستگاه‌ها</button>
      </form>
    </div>
  <?php endif; ?>
</div>

<nav class="tabs" aria-label="تنظیمات و امنیت">
  <a class="tab-btn" href="<?= View::e(Router::url($config, 'settings')) ?>" aria-selected="<?= $activeTab === 'settings' ? 'true' : 'false' ?>">
    تنظیمات
  </a>
  <a class="tab-btn" href="<?= View::e(Router::url($config, 'security')) ?>" aria-selected="<?= $activeTab === 'security' ? 'true' : 'false' ?>">
    دستگاه‌ها و امنیت
  </a>
</nav>

<?php if ($activeTab === 'security'): ?>
  <section class="card">
    <div class="card-head">
      <h2 class="card-title">دستگاه‌های لاگین‌شده (ورود دائمی با چرخش توکن)</h2>
      <span class="badge badge--neutral"><?= View::faNum(count($devices ?? [])) ?> دستگاه فعال</span>
    </div>

    <?php if (empty($devices)): ?>
      <div class="empty-state">هیچ دستگاه فعالی ثبت نشده است.</div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="data-table">
          <thead>
            <tr>
              <th>دستگاه و مرورگر</th>
              <th>نشانی IP</th>
              <th>تاریخ ورود</th>
              <th>آخرین فعالیت</th>
              <th>عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($devices as $dev): ?>
              <?php $isCurrent = ($currentSelector !== null && $currentSelector === $dev['selector']); ?>
              <tr>
                <td>
                  <strong><?= View::e($dev['device_name']) ?></strong>
                  <?php if ($isCurrent): ?>
                    <span class="badge badge--ok">این دستگاه</span>
                  <?php endif; ?>
                  <div class="field-hint"><?= View::e($dev['browser']) ?> • <?= View::e($dev['os']) ?></div>
                </td>
                <td class="mono"><?= View::e($dev['ip_address']) ?></td>
                <td><?= View::e(JalaliDate::formatDateTime($dev['created_at'], $timezone, false)) ?></td>
                <td><?= View::e(JalaliDate::formatDateTime($dev['last_seen_at'], $timezone, false)) ?></td>
                <td>
                  <form method="post" action="<?= View::e(Router::url($config, 'security')) ?>">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="revoke_device">
                    <input type="hidden" name="device_id" value="<?= (int) $dev['id'] ?>">
                    <button type="submit" class="btn btn--sm btn--danger" data-confirm="<?= $isCurrent ? 'با خروج این دستگاه، همین نشست فعلی بسته می‌شود. ادامه می‌دهید؟' : 'دسترسی این دستگاه لغو شود؟' ?>">
                      <?= $isCurrent ? 'خروج این دستگاه' : 'لغو دسترسی' ?>
                    </button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <div class="grid-2">
    <section class="card">
      <div class="card-head">
        <h2 class="card-title">تغییر رمز عبور</h2>
      </div>
      <div class="card-body">
        <form method="post" action="<?= View::e(Router::url($config, 'security')) ?>" class="form-grid">
          <?= Csrf::field() ?>
          <input type="hidden" name="action" value="change_password">

          <div class="field">
            <label for="sec-current-pw">رمز عبور فعلی</label>
            <input id="sec-current-pw" name="current_password" type="password" class="input" required dir="ltr" autocomplete="current-password">
          </div>

          <div class="field">
            <label for="sec-new-pw">رمز عبور جدید</label>
            <input id="sec-new-pw" name="new_password" type="password" class="input" required minlength="12" dir="ltr" autocomplete="new-password" data-password-strength="sec-pw-meter">
            <div id="sec-pw-meter" class="strength-meter" aria-live="polite">
              <div class="strength-bar"><div class="strength-fill"></div></div>
              <span class="strength-text">حداقل ۱۲ کاراکتر شامل حروف بزرگ، کوچک، عدد و نماد</span>
            </div>
          </div>

          <div class="field">
            <label for="sec-confirm-pw">تکرار رمز عبور جدید</label>
            <input id="sec-confirm-pw" name="confirm_password" type="password" class="input" required minlength="12" dir="ltr" autocomplete="new-password">
          </div>

          <p class="field-hint">پس از تغییر رمز، تمام دستگاه‌های دیگر به‌صورت خودکار خارج می‌شوند.</p>

          <button type="submit" class="btn btn--primary">تغییر رمز عبور</button>
        </form>
      </div>
    </section>

    <section class="card">
      <div class="card-head">
        <h2 class="card-title">تغییر نام کاربری مدیر</h2>
      </div>
      <div class="card-body">
        <form method="post" action="<?= View::e(Router::url($config, 'security')) ?>" class="form-grid">
          <?= Csrf::field() ?>
          <input type="hidden" name="action" value="change_username">

          <div class="field">
            <label for="sec-new-user">نام کاربری جدید</label>
            <input id="sec-new-user" name="new_username" type="text" class="input" required minlength="3" maxlength="32" dir="ltr" value="<?= View::e((string) ($user['username'] ?? '')) ?>">
          </div>

          <div class="field">
            <label for="sec-user-pw">تأیید رمز عبور فعلی</label>
            <input id="sec-user-pw" name="current_password" type="password" class="input" required dir="ltr" autocomplete="current-password">
          </div>

          <button type="submit" class="btn btn--secondary">ذخیرهٔ نام کاربری جدید</button>
        </form>
      </div>
    </section>
  </div>

  <!-- Optional RFC 6238 TOTP 2FA + Security Checklist -->
  <div class="grid-2">
    <section class="card">
      <div class="card-head">
        <h2 class="card-title">احراز هویت دوعاملی (2FA — TOTP)</h2>
        <span class="badge <?= !empty($totpEnabled) ? 'badge--ok' : 'badge--neutral' ?>">
          <?= !empty($totpEnabled) ? 'فعال' : 'غیرفعال (اختیاری)' ?>
        </span>
      </div>
      <div class="card-body stack-md">
        <?php if (!empty($newRecoveryCodes)): ?>
          <div class="alert alert--warning">
            <div class="stack-sm">
              <strong>کدهای بازیابی یک‌بارمصرف (فقط همین یک بار نمایش داده می‌شوند):</strong>
              <div class="mono"><?= View::e(implode('  |  ', $newRecoveryCodes)) ?></div>
            </div>
          </div>
        <?php endif; ?>

        <?php if (!empty($totpEnabled)): ?>
          <p class="m-0 text-sm text-muted">
            ورود از مرورگرهای جدید نیازمند کد ۶ رقمی اپلیکیشن Authenticator (مانند Google Authenticator یا Aegis) است.
          </p>
          <form method="post" action="<?= View::e(Router::url($config, 'security')) ?>" class="form-grid" data-confirm="آیا از غیرفعال‌سازی احراز هویت دوعاملی مطمئن هستید؟">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="totp_disable">

            <div class="field">
              <label for="dis-totp-pw">رمز عبور فعلی</label>
              <input id="dis-totp-pw" name="current_password" type="password" class="input" required dir="ltr">
            </div>

            <div class="field">
              <label for="dis-totp-code">کد ۶ رقمی فعلی یا کد بازیابی</label>
              <input id="dis-totp-code" name="totp_code" type="text" class="input mono" required dir="ltr" autocomplete="off">
            </div>

            <button type="submit" class="btn btn--danger">غیرفعال‌سازی 2FA</button>
          </form>
        <?php elseif (!empty($totpEnrollment)): ?>
          <div class="stack-sm">
            <p class="m-0 text-sm">۱) کد QR زیر را در اپلیکیشن Authenticator اسکن کنید یا کلید متنی را وارد نمایید:</p>
            <div class="qr-box">
              <img src="<?= View::e((string) $totpEnrollment['qr_data_uri']) ?>" alt="QR کد احراز هویت دوعاملی" width="168" height="168">
            </div>
            <div class="field">
              <label>کلید مخفی Base32:</label>
              <input type="text" class="input mono text-sm" readonly dir="ltr" value="<?= View::e((string) $totpEnrollment['secret']) ?>">
            </div>
          </div>

          <form method="post" action="<?= View::e(Router::url($config, 'security')) ?>" class="form-grid">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="totp_confirm">

            <div class="field">
              <label for="enr-totp-code">۲) کد ۶ رقمی نمایش‌داده‌شده در اپ</label>
              <input id="enr-totp-code" name="totp_code" type="text" class="input mono" required maxlength="6" dir="ltr" autocomplete="one-time-code" placeholder="123456">
            </div>

            <div class="field">
              <label for="enr-totp-pw">رمز عبور فعلی</label>
              <input id="enr-totp-pw" name="current_password" type="password" class="input" required dir="ltr">
            </div>

            <div class="row-actions">
              <button type="submit" class="btn btn--primary">تأیید و فعال‌سازی 2FA</button>
            </div>
          </form>
          <form method="post" action="<?= View::e(Router::url($config, 'security')) ?>">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="totp_cancel">
            <button type="submit" class="btn btn--sm btn--secondary">انصراف</button>
          </form>
        <?php else: ?>
          <p class="m-0 text-sm text-muted">
            به صورت پیش‌فرض غیرفعال است. با فعال‌سازی TOTP، ورود در دستگاه‌های جدید نیازمند کد زمان‌محور ۶ رقمی خواهد بود.
          </p>
          <form method="post" action="<?= View::e(Router::url($config, 'security')) ?>">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="totp_start">
            <button type="submit" class="btn btn--primary">شروع فعال‌سازی 2FA</button>
          </form>
        <?php endif; ?>
      </div>
    </section>

    <section class="card card--tint">
      <div class="card-head">
        <h2 class="card-title">چک‌لیست امنیت فایل‌ها و تنظیمات</h2>
      </div>
      <div class="table-wrap">
        <table class="data-table">
          <tbody>
            <?php foreach (($securityChecklist ?? []) as $chk): ?>
              <?php
                $lvl = (string) ($chk['level'] ?? 'info');
                $badgeCls = $lvl === 'ok' ? 'badge--ok' : ($lvl === 'err' ? 'badge--err' : ($lvl === 'warn' ? 'badge--warn' : 'badge--neutral'));
              ?>
              <tr>
                <td><strong><?= View::e((string) $chk['label']) ?></strong></td>
                <td><span class="badge <?= $badgeCls ?>"><?= View::e((string) $chk['detail']) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>

  <section class="card">
    <div class="card-head">
      <h2 class="card-title">بازیابی اضطراری بدون ایمیل (File Token)</h2>
    </div>
    <div class="card-body form-grid">
      <p class="page-subtitle">در صورت فراموشی رمز عبور، بدون نیاز به سرور ایمیل می‌توانید از طریق File Manager هاست رمز را بازیابی کنید:</p>
      <ol class="list-clean stack-sm">
        <li>یک فایل با نام <span class="mono">reset-password.token</span> در مسیر زیر بسازید:
          <div class="mono mt-xs break-all"><?= View::e($resetTokenPath ?? '') ?></div>
        </li>
        <li>یک عبارت تصادفی حداقل ۲۴ کاراکتری داخل فایل ذخیره کنید (اعتبار: ۶۰ دقیقه).</li>
        <li>در صفحهٔ ورود روی «فراموشی رمز عبور» کلیک کرده و توکن را وارد کنید.</li>
      </ol>
      <div>
        <button type="button" class="btn btn--sm btn--secondary" data-copy-text="<?= View::e($resetTokenPath ?? '') ?>">کپی مسیر فایل توکن</button>
      </div>
    </div>
  </section>

<?php else: ?>
  <div class="grid-2">
    <section class="card">
      <div class="card-head">
        <h2 class="card-title">تنظیمات عمومی</h2>
      </div>
      <div class="card-body">
        <form method="post" action="<?= View::e(Router::url($config, 'settings')) ?>" class="form-grid">
          <?= Csrf::field() ?>
          <input type="hidden" name="action" value="save_general">

          <div class="field">
            <label for="set-site-name">عنوان برند در پنل</label>
            <input id="set-site-name" name="site_name" type="text" class="input" required value="<?= View::e($settings['site_name'] ?? 'نوین درب تهران') ?>">
          </div>

          <div class="field">
            <label for="set-base-url">آدرس پایهٔ سایت (Base URL)</label>
            <input id="set-base-url" name="base_url" type="url" class="input" required dir="ltr" value="<?= View::e($settings['base_url'] ?? '') ?>" placeholder="https://novindarbtehran.ir">
            <span class="field-hint">بدون اسلش پایانی؛ در تولید sitemap.xml و robots.txt استفاده می‌شود.</span>
          </div>

          <div class="field">
            <label for="set-timezone">منطقهٔ زمانی (Timezone)</label>
            <select id="set-timezone" name="timezone" class="select">
              <optgroup label="پیشنهادی">
                <?php foreach (($commonTimezones ?? []) as $tzKey => $tzLabel): ?>
                  <option value="<?= View::e($tzKey) ?>"<?= $timezone === $tzKey ? ' selected' : '' ?>><?= View::e($tzLabel) ?></option>
                <?php endforeach; ?>
              </optgroup>
              <optgroup label="سایر مناطق زمانی">
                <?php foreach (($allTimezones ?? []) as $tz): ?>
                  <?php if (!isset($commonTimezones[$tz])): ?>
                    <option value="<?= View::e($tz) ?>"<?= $timezone === $tz ? ' selected' : '' ?>><?= View::e($tz) ?></option>
                  <?php endif; ?>
                <?php endforeach; ?>
              </optgroup>
            </select>
          </div>

          <div class="field">
            <label class="checkbox-row" for="set-debug-mode">
              <input id="set-debug-mode" name="debug_mode" type="checkbox" value="1"<?= (($settings['debug_mode'] ?? '0') === '1') ? ' checked' : '' ?>>
              <span>حالت عیب‌یابی (Debug Mode)</span>
            </label>
            <span class="field-hint">پیش‌فرض خاموش است. وقتی روشن باشد، در خطاهای ۵۰۰ نام کلاس، پیام و فایل/خط خطا فقط برای ادمین واردشده نمایش داده می‌شود؛ پس از رفع مشکل خاموش کنید.</span>
          </div>

          <button type="submit" class="btn btn--primary">ذخیرهٔ تنظیمات</button>
        </form>
      </div>
    </section>

    <section class="card">
      <div class="card-head">
        <h2 class="card-title">تغییر رمز عبور مدیر</h2>
      </div>
      <div class="card-body">
        <form method="post" action="<?= View::e(Router::url($config, 'settings')) ?>" class="form-grid">
          <?= Csrf::field() ?>
          <input type="hidden" name="action" value="change_password">

          <div class="field">
            <label for="set-cur-pw">رمز عبور فعلی</label>
            <input id="set-cur-pw" name="current_password" type="password" class="input" required dir="ltr" autocomplete="current-password">
          </div>

          <div class="field">
            <label for="set-new-pw">رمز عبور جدید</label>
            <input id="set-new-pw" name="new_password" type="password" class="input" required minlength="12" dir="ltr" autocomplete="new-password" data-password-strength="set-pw-meter">
            <div id="set-pw-meter" class="strength-meter" aria-live="polite">
              <div class="strength-bar"><div class="strength-fill"></div></div>
              <span class="strength-text">حداقل ۱۲ کاراکتر شامل حروف بزرگ، کوچک، عدد و نماد</span>
            </div>
          </div>

          <div class="field">
            <label for="set-conf-pw">تکرار رمز عبور جدید</label>
            <input id="set-conf-pw" name="confirm_password" type="password" class="input" required minlength="12" dir="ltr" autocomplete="new-password">
          </div>

          <button type="submit" class="btn btn--primary">به‌روزرسانی رمز عبور</button>
        </form>
      </div>
    </section>
  </div>
<?php endif; ?>
