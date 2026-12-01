<?php
declare(strict_types=1);

use NdtAdmin\Core\Config;
use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

/** @var Config $config */
/** @var string $activeTab */
/** @var array<string, mixed> $profile */
/** @var array<int, array<string, string>> $navFa */
/** @var array<int, array<string, string>> $navEn */
/** @var array<string, mixed> $chromeFa */
/** @var array<string, mixed> $chromeEn */
/** @var array<string, array<string, mixed>> $syncFiles */
/** @var bool $hasPending */
/** @var array<int, array<string, mixed>> $mediaItems */

$globalUrl = Router::url($config, 'global');
$contentUrl = Router::url($config, 'content');
$phonesText = implode("\n", (array) ($profile['phones'] ?? []));
$socialsText = implode("\n", (array) ($profile['socials'] ?? []));
$altNamesText = implode(', ', (array) ($profile['alt_names'] ?? []));
$daysSelected = (array) ($profile['hours_structured']['dayOfWeek'] ?? []);
$weekDays = [
    'Saturday'  => 'شنبه',
    'Sunday'    => 'یکشنبه',
    'Monday'    => 'دوشنبه',
    'Tuesday'   => 'سه‌شنبه',
    'Wednesday' => 'چهارشنبه',
    'Thursday'  => 'پنج‌شنبه',
    'Friday'    => 'جمعه',
];
?>

<div class="page-header">
  <div>
    <h1 class="page-title">پروفایل کسب‌وکار، ناوبری و هدر/فوتر (SSOT)</h1>
    <p class="page-subtitle">تغییرات از این منبع واحد به‌صورت خودکار در <span class="mono">src/chrome.js</span>، صفحهٔ تماس و <span class="mono">llms*.txt</span> همگام‌سازی می‌شوند.</p>
  </div>
  <div class="page-actions">
    <?php if ($hasPending): ?>
      <span class="badge badge--warn">تغییرات همگام‌نشده دارد</span>
    <?php else: ?>
      <span class="badge badge--ok">همهٔ فایل‌های سراسری هماهنگ</span>
    <?php endif; ?>
    <a class="btn btn--secondary" href="<?= View::e($contentUrl) ?>">ویرایشگر صفحات</a>
  </div>
</div>

<div class="helper-banner" role="note">
  <span><strong>تنظیم یک‌جا:</strong> با ویرایش شماره تماس، واتساپ، ساعات کاری یا منو در این بخش، هدر، فوتر، صفحهٔ تماس و فایل‌های <span class="mono">llms.txt</span> به‌صورت یکجا به‌روز می‌شوند.</span>
</div>

<div class="tabs" role="tablist" aria-label="تنظیمات سراسری سایت">
  <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'global', ['tab' => 'profile'])) ?>" aria-selected="<?= $activeTab === 'profile' ? 'true' : 'false' ?>">پروفایل کسب‌وکار و تماس</a>
  <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'global', ['tab' => 'nav'])) ?>" aria-selected="<?= $activeTab === 'nav' ? 'true' : 'false' ?>">منوهای ناوبری (FA / EN)</a>
  <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'global', ['tab' => 'chrome'])) ?>" aria-selected="<?= $activeTab === 'chrome' ? 'true' : 'false' ?>">هدر، فوتر و کپی‌رایت</a>
  <a class="tab-btn" role="tab" href="<?= View::e(Router::url($config, 'global', ['tab' => 'sync'])) ?>" aria-selected="<?= $activeTab === 'sync' ? 'true' : 'false' ?>">پیش‌نمایش همگام‌سازی و انتشار <?= $hasPending ? '•' : '' ?></a>
</div>

<?php if ($activeTab === 'profile'): ?>
  <section class="card">
    <div class="card-head">
      <h2 class="card-title">هویت کسب‌وکار، تلفن، پیام‌رسان، آدرس و ساعات کاری</h2>
    </div>
    <div class="card-body">
      <form method="post" action="<?= View::e($globalUrl) ?>" class="form-grid form-grid--2">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="save_profile">

        <div class="field">
          <label for="bp-name-fa">نام فارسی کسب‌وکار</label>
          <input class="input" id="bp-name-fa" name="name_fa" type="text" required value="<?= View::e((string) ($profile['name_fa'] ?? '')) ?>">
        </div>

        <div class="field">
          <label for="bp-name-en">نام انگلیسی کسب‌وکار</label>
          <input class="input" id="bp-name-en" name="name_en" type="text" dir="ltr" required value="<?= View::e((string) ($profile['name_en'] ?? '')) ?>">
        </div>

        <div class="field field--full">
          <label for="bp-alt">نام‌های جایگزین برند (با کاما جدا شوند)</label>
          <input class="input" id="bp-alt" name="alt_names" type="text" dir="ltr" value="<?= View::e($altNamesText) ?>">
        </div>

        <div class="field">
          <label for="bp-phones">شماره‌های تماس ایران (هر شماره در یک خط — خالی بگذارید اگر هنوز ثبت نشده)</label>
          <textarea class="textarea textarea--compact mono" id="bp-phones" name="phones" dir="ltr" rows="3" placeholder="021XXXXXXXX یا 0912XXXXXXX"><?= View::e($phonesText) ?></textarea>
        </div>

        <div class="field">
          <label for="bp-messenger">لینک پیام‌رسان رسمی (فقط HTTPS)</label>
          <input class="input mono" id="bp-messenger" name="messenger" type="url" dir="ltr" value="<?= View::e((string) ($profile['messenger'] ?? '')) ?>" placeholder="https://wa.me/989...">
          <label for="bp-email" class="mt-xs">ایمیل رسمی (اختیاری)</label>
          <input class="input mono" id="bp-email" name="email" type="email" dir="ltr" value="<?= View::e((string) ($profile['email'] ?? '')) ?>" placeholder="info@example.ir">
        </div>

        <div class="field">
          <label for="bp-hours-fa">ساعات کاری خلاصه (فارسی — هدر/فوتر)</label>
          <input class="input" id="bp-hours-fa" name="hours_short_fa" type="text" value="<?= View::e((string) ($profile['hours_short_fa'] ?? '')) ?>">
        </div>

        <div class="field">
          <label for="bp-hours-detail-fa">ساعات کاری کامل (صفحهٔ تماس با ما)</label>
          <input class="input" id="bp-hours-detail-fa" name="hours_detail_fa" type="text" value="<?= View::e((string) ($profile['hours_detail_fa'] ?? '')) ?>">
        </div>

        <div class="field">
          <label for="bp-hours-en">ساعات کاری خلاصه (انگلیسی)</label>
          <input class="input" id="bp-hours-en" name="hours_short_en" type="text" dir="ltr" value="<?= View::e((string) ($profile['hours_short_en'] ?? '')) ?>">
        </div>

        <div class="field">
          <label>ساعت شروع و پایان ساختاریافته (Schema)</label>
          <div class="row-actions">
            <input class="input input--toolbar mono" name="opens" type="text" dir="ltr" value="<?= View::e((string) ($profile['hours_structured']['opens'] ?? '08:00')) ?>" placeholder="08:00">
            <span>تا</span>
            <input class="input input--toolbar mono" name="closes" type="text" dir="ltr" value="<?= View::e((string) ($profile['hours_structured']['closes'] ?? '18:00')) ?>" placeholder="18:00">
          </div>
        </div>

        <div class="field field--full">
          <label>روزهای کاری (Schema OpeningHours)</label>
          <div class="checkbox-group">
            <?php foreach ($weekDays as $enDay => $faDay): ?>
              <label class="checkbox-pill">
                <input type="checkbox" name="day_of_week[]" value="<?= View::e($enDay) ?>"<?= in_array($enDay, $daysSelected, true) ? ' checked' : '' ?>>
                <span><?= View::e($faDay) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="field">
          <label for="bp-area-fa">محدودهٔ خدمات (فارسی)</label>
          <input class="input" id="bp-area-fa" name="area_served_fa" type="text" value="<?= View::e((string) ($profile['area_served_fa'] ?? '')) ?>">
        </div>

        <div class="field">
          <label for="bp-area-en">محدودهٔ خدمات (انگلیسی)</label>
          <input class="input" id="bp-area-en" name="area_served_en" type="text" dir="ltr" value="<?= View::e((string) ($profile['area_served_en'] ?? '')) ?>">
        </div>

        <div class="field">
          <label for="bp-city">شهر و استان</label>
          <div class="row-actions">
            <input class="input" id="bp-city" name="address_city" type="text" value="<?= View::e((string) ($profile['address']['city'] ?? 'تهران')) ?>" placeholder="شهر">
            <input class="input" name="address_province" type="text" value="<?= View::e((string) ($profile['address']['province'] ?? 'تهران')) ?>" placeholder="استان">
          </div>
        </div>

        <div class="field">
          <label for="bp-street">نشانی فیزیکی (اختیاری — در صورت خالی بودن در اسکیما درج نمی‌شود)</label>
          <input class="input" id="bp-street" name="address_street" type="text" value="<?= View::e((string) ($profile['address']['street'] ?? '')) ?>">
        </div>

        <div class="field field--full">
          <label for="bp-socials">لینک شبکه‌های اجتماعی (هر لینک https:// در یک خط، اختیاری)</label>
          <textarea class="textarea textarea--compact mono" id="bp-socials" name="socials" dir="ltr" rows="2" placeholder="https://instagram.com/..."><?= View::e($socialsText) ?></textarea>
        </div>

        <div class="field field--full row-actions">
          <button type="submit" class="btn btn--primary">ذخیرهٔ پروفایل کسب‌وکار</button>
        </div>
      </form>
    </div>
  </section>

<?php elseif ($activeTab === 'nav'): ?>
  <div class="grid-2">
    <?php foreach (['fa' => ['title' => 'منوی ناوبری فارسی (FA)', 'items' => $navFa], 'en' => ['title' => 'منوی ناوبری انگلیسی (EN)', 'items' => $navEn]] as $langCode => $navSet): ?>
      <section class="card">
        <div class="card-head">
          <h2 class="card-title"><?= View::e($navSet['title']) ?></h2>
        </div>
        <div class="card-body">
          <form method="post" action="<?= View::e($globalUrl) ?>" class="stack-md">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save_nav">
            <input type="hidden" name="lang" value="<?= View::e($langCode) ?>">

            <div class="repeatable-list" data-global-nav-list="<?= View::e($langCode) ?>">
              <?php foreach ($navSet['items'] as $idx => $item): ?>
                <div class="repeatable-row repeatable-row--3" data-nav-row>
                  <input class="input mono" type="text" dir="ltr" name="items[<?= $idx ?>][id]" value="<?= View::e((string) $item['id']) ?>" placeholder="شناسه">
                  <input class="input" type="text" dir="<?= $langCode === 'en' ? 'ltr' : 'rtl' ?>" name="items[<?= $idx ?>][title]" value="<?= View::e((string) $item['title']) ?>" placeholder="عنوان منو">
                  <input class="input mono" type="text" dir="ltr" name="items[<?= $idx ?>][href]" value="<?= View::e((string) $item['href']) ?>" placeholder="مسیر (href)">
                  <div class="row-actions">
                    <button type="button" class="btn btn--sm btn--danger" data-remove-nav-row>حذف</button>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <div class="row-actions">
              <button type="button" class="btn btn--secondary btn--sm" data-add-nav-row="<?= View::e($langCode) ?>">+ افزودن آیتم منو</button>
              <button type="submit" class="btn btn--primary">ذخیرهٔ منوی <?= strtoupper($langCode) ?></button>
            </div>
          </form>
        </div>
      </section>
    <?php endforeach; ?>
  </div>

<?php elseif ($activeTab === 'chrome'): ?>
  <div class="grid-2">
    <?php foreach (['fa' => ['title' => 'هدر و فوتر فارسی (FA)', 'data' => $chromeFa, 'dir' => 'rtl'], 'en' => ['title' => 'Header & Footer (EN)', 'data' => $chromeEn, 'dir' => 'ltr']] as $langCode => $cSet): ?>
      <?php $cd = $cSet['data']; $dir = $cSet['dir']; ?>
      <section class="card">
        <div class="card-head">
          <h2 class="card-title"><?= View::e($cSet['title']) ?></h2>
        </div>
        <div class="card-body">
          <form method="post" action="<?= View::e($globalUrl) ?>" class="form-grid">
            <?= Csrf::field() ?>
            <input type="hidden" name="action" value="save_chrome">
            <input type="hidden" name="lang" value="<?= View::e($langCode) ?>">

            <div class="field">
              <label>برچسب دکمهٔ هدر</label>
              <input class="input" name="chrome[header_cta_label]" dir="<?= View::e($dir) ?>" value="<?= View::e((string) ($cd['header_cta_label'] ?? '')) ?>">
            </div>
            <div class="field">
              <label>مسیر دکمهٔ هدر (href)</label>
              <input class="input mono" name="chrome[header_cta_href]" dir="ltr" value="<?= View::e((string) ($cd['header_cta_href'] ?? '')) ?>">
            </div>
            <div class="field">
              <label>روتیتر فوتر (Eyebrow)</label>
              <input class="input" name="chrome[footer_eyebrow]" dir="<?= View::e($dir) ?>" value="<?= View::e((string) ($cd['footer_eyebrow'] ?? '')) ?>">
            </div>
            <div class="field">
              <label>بخش اول و بخش تاکیدی تیتر فوتر</label>
              <div class="row-actions">
                <input class="input" name="chrome[footer_title_start]" dir="<?= View::e($dir) ?>" value="<?= View::e((string) ($cd['footer_title_start'] ?? '')) ?>">
                <input class="input" name="chrome[footer_title_accent]" dir="<?= View::e($dir) ?>" value="<?= View::e((string) ($cd['footer_title_accent'] ?? '')) ?>">
              </div>
            </div>
            <div class="field">
              <label>توضیحات فوتر</label>
              <textarea class="textarea textarea--compact" name="chrome[footer_description]" dir="<?= View::e($dir) ?>" rows="2"><?= View::e((string) ($cd['footer_description'] ?? '')) ?></textarea>
            </div>
            <div class="field">
              <label>دکمهٔ اول فوتر (برچسب / لینک)</label>
              <div class="row-actions">
                <input class="input" name="chrome[footer_primary_label]" dir="<?= View::e($dir) ?>" value="<?= View::e((string) ($cd['footer_primary_label'] ?? '')) ?>">
                <input class="input mono" name="chrome[footer_primary_href]" dir="ltr" value="<?= View::e((string) ($cd['footer_primary_href'] ?? '')) ?>">
              </div>
            </div>
            <div class="field">
              <label>دکمهٔ دوم فوتر (برچسب / لینک)</label>
              <div class="row-actions">
                <input class="input" name="chrome[footer_secondary_label]" dir="<?= View::e($dir) ?>" value="<?= View::e((string) ($cd['footer_secondary_label'] ?? '')) ?>">
                <input class="input mono" name="chrome[footer_secondary_href]" dir="ltr" value="<?= View::e((string) ($cd['footer_secondary_href'] ?? '')) ?>">
              </div>
            </div>
            <div class="field">
              <label>عنوان ستون خدمات فوتر</label>
              <input class="input" name="chrome[services_heading]" dir="<?= View::e($dir) ?>" value="<?= View::e((string) ($cd['services_heading'] ?? '')) ?>">
            </div>
            <div class="field">
              <label>متن کپی‌رایت ({jalali_year} یا {year} پشتیبانی می‌شود)</label>
              <input class="input" name="chrome[legal]" dir="<?= View::e($dir) ?>" value="<?= View::e((string) ($cd['legal'] ?? '')) ?>">
            </div>
            <div class="field">
              <label>برچسب بازگشت به بالا</label>
              <input class="input" name="chrome[to_top_label]" dir="<?= View::e($dir) ?>" value="<?= View::e((string) ($cd['to_top_label'] ?? '')) ?>">
            </div>

            <div class="row-actions">
              <button type="submit" class="btn btn--primary">ذخیرهٔ تنظیمات <?= strtoupper($langCode) ?></button>
            </div>
          </form>
        </div>
      </section>
    <?php endforeach; ?>
  </div>

<?php elseif ($activeTab === 'sync'): ?>
  <section class="card">
    <div class="card-head">
      <h2 class="card-title">پیش‌نمایش فایل‌های تحت تأثیر و انتشار سراسری</h2>
      <form method="post" action="<?= View::e($globalUrl) ?>" class="inline-form" data-publish-open="1">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="publish_global">
        <button type="submit" class="btn btn--primary"<?= !$hasPending ? ' disabled' : '' ?> data-confirm="آیا فایل‌های سراسری با اسنپ‌شات بازگشت به‌روزرسانی شوند؟">انتشار تغییرات سراسری</button>
      </form>
    </div>
    <div class="card-body stack-md">
      <?php foreach ($syncFiles as $relPath => $info): ?>
        <details class="diff-card"<?= !empty($info['changed']) ? ' open' : '' ?>>
          <summary class="diff-card-head">
            <span class="mono"><?= View::e($relPath) ?></span>
            <span class="badge <?= !empty($info['changed']) ? 'badge--warn' : 'badge--ok' ?>">
              <?= !empty($info['changed']) ? 'دارای تغییر' : 'هماهنگ' ?>
            </span>
          </summary>
          <?php if (!empty($info['diff'])): ?>
            <div class="diff-viewer">
              <?php foreach ($info['diff'] as $dl): ?>
                <div class="diff-line diff-line--<?= View::e($dl['type']) ?>">
                  <span class="diff-ln"><?= $dl['old'] !== null ? (int) $dl['old'] : '' ?></span>
                  <span class="diff-ln"><?= $dl['new'] !== null ? (int) $dl['new'] : '' ?></span>
                  <span><?= $dl['type'] === 'add' ? '+' : ($dl['type'] === 'del' ? '-' : ' ') ?></span>
                  <span><?= View::e($dl['text']) ?></span>
                </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="card-body text-sm text-muted">بدون تفاوت نسبت به نسخهٔ روی دیسک.</div>
          <?php endif; ?>
        </details>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>
