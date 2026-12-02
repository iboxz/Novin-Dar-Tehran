<?php
/**
 * Clean Products List View (Stage A Redesign).
 * Strict CSP compliance: zero inline scripts/styles.
 *
 * @var NdtAdmin\Core\Config $config
 * @var string $timezone
 * @var array<int, array<string, mixed>> $products
 * @var array<int, array<string, mixed>> $categories
 * @var array<string, mixed> $previewPlan
 * @var array<int, string> $previewTokens
 * @var int $pendingCount
 * @var array<string, array<int, array<string, mixed>>> $referencingArticlesMap
 */

declare(strict_types=1);

use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\ProductStore;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

$productsUrl = Router::url($config, 'products');
$newUrl = Router::url($config, 'products', ['action' => 'new']);
$publishUrl = Router::url($config, 'publish');
$countWarnings = (array) ($previewPlan['countWarnings'] ?? []);
$changesCount = (int) ($previewPlan['changes_count'] ?? 0);

$catTitles = [];
foreach ($categories as $cat) {
    $catTitles[(string) $cat['key']] = (string) $cat['title_fa'];
}

$cntAllActive = 0;
$cntPublished = 0;
$cntDraft = 0;
$cntArchived = 0;
$activeProducts = [];

foreach ($products as $pr) {
    $st = (string) ($pr['status'] ?? ProductStore::STATUS_DRAFT);
    if ($st === ProductStore::STATUS_ARCHIVED) {
        $cntArchived++;
    } else {
        $cntAllActive++;
        $activeProducts[] = $pr;
        if ($st === ProductStore::STATUS_PUBLISHED) {
            $cntPublished++;
        } else {
            $cntDraft++;
        }
    }
}
?>

<div class="page-header">
  <div>
    <h1 class="page-title">محصولات</h1>
    <p class="page-subtitle">محصولات سایت را مستقیم ویرایش، مرتب یا منتشر کنید</p>
  </div>
  <div class="page-actions">
    <a class="btn btn--secondary" href="<?= View::e($publishUrl) ?>">
      انتشار روی سایت
      <?php if ($pendingCount > 0 || $changesCount > 0): ?>
        <span class="badge badge--warn"><?= View::faNum(max($pendingCount, $changesCount)) ?></span>
      <?php endif; ?>
    </a>
    <a class="btn btn--primary" href="<?= View::e($newUrl) ?>">+ محصول جدید</a>
  </div>
</div>

<div class="helper-banner" role="note">
  <span><strong>راهنمای سریع:</strong> برای ویرایش روی نام محصول کلیک کنید و برای تغییر ترتیب نمایش، دستگیرهٔ <span class="mono">⋮⋮</span> را بکشید. در پایان از بخش <strong>«انتشار روی سایت»</strong> تغییرات را هم‌زمان روی سایت ثبت کنید.</span>
</div>

<?php if ($countWarnings !== []): ?>
  <section class="alert alert--warning" aria-label="یادآوری تعداد محصولات در صفحات سایت">
    <div class="stack-sm">
      <strong>تعداد محصولات منتشرشده تغییر کرده است (<?= View::faNum((int) ($previewPlan['published_count'] ?? 0)) ?> محصول)</strong>
      <p class="m-0 text-sm">در بخشی از متون ثابت سایت هنوز عدد «هفت / ۷» دیده می‌شود؛ می‌توانید از بخش «متن صفحات سایت» آن را به‌روزرسانی کنید.</p>
    </div>
  </section>
<?php endif; ?>

<section class="card" data-filter-table="#products-table" data-default-exclude="archived">
  <div class="list-toolbar">
    <div class="status-pills" role="tablist" aria-label="فیلتر وضعیت محصولات">
      <button type="button" class="status-pill is-active" data-status-pill="active">همه (<?= View::faNum($cntAllActive) ?>)</button>
      <button type="button" class="status-pill" data-status-pill="published">منتشرشده (<?= View::faNum($cntPublished) ?>)</button>
      <button type="button" class="status-pill" data-status-pill="draft">پیش‌نویس (<?= View::faNum($cntDraft) ?>)</button>
      <button type="button" class="status-pill" data-status-pill="archived">زباله‌دان (<?= View::faNum($cntArchived) ?>)</button>
    </div>

    <div class="list-toolbar-filters">
      <input type="search" class="input input--toolbar" data-table-search placeholder="جستجوی نام محصول..." aria-label="جستجوی محصول">
      <select class="select select--toolbar" data-table-select="category" aria-label="فیلتر دسته‌بندی">
        <option value="">همهٔ دسته‌ها</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?= View::e((string) $cat['key']) ?>"><?= View::e((string) $cat['title_fa']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <div class="table-wrap">
    <table class="data-table data-table--clean" id="products-table">
      <thead>
        <tr>
          <th class="col-drag" aria-label="ترتیب"></th>
          <th>محصول</th>
          <th>وضعیت</th>
          <th class="col-actions" aria-label="عملیات"></th>
        </tr>
      </thead>
      <tbody data-sortable-body data-reorder-url="<?= View::e($productsUrl) ?>" data-csrf="<?= View::e(Csrf::token()) ?>">
        <?php foreach ($products as $idx => $p): ?>
          <?php
            $pid = (int) $p['id'];
            $slug = (string) $p['slug'];
            $d = is_array($p['data'] ?? null) ? $p['data'] : [];
            $titleFa = (string) ($d['title_fa'] ?? $p['title']);
            $coverCandidates = [
                (string) ($d['cover_image'] ?? ''),
                is_array($d['images_fa'][0] ?? null) ? (string) ($d['images_fa'][0]['src'] ?? '') : '',
                (string) ($d['chrome_nav_img'] ?? ''),
                is_array($d['seo'] ?? null) ? (string) ($d['seo']['og_image'] ?? '') : '',
            ];
            $cover = '';
            foreach ($coverCandidates as $cand) {
                $clean = basename((string) preg_replace('/[?#].*$/', '', trim($cand)));
                if ($clean !== '') {
                    $cover = $clean;
                    break;
                }
            }
            $listImgBase = isset($imgBase) && is_string($imgBase) && $imgBase !== ''
                ? $imgBase
                : (rtrim($config->siteBaseUrlPath, '/') . '/assets/projects-images/');
            $catKey = (string) ($p['category_key'] ?? 'vehicle');
            $catTitle = $catTitles[$catKey] ?? $catKey;
            $status = (string) ($p['status'] ?? ProductStore::STATUS_DRAFT);
            $hasPending = !empty($p['has_unpublished_changes']);
            $relUpdated = JalaliDate::relativeTime((string) ($p['updated_at'] ?? ''), $timezone);
            $editLink = Router::url($config, 'products', ['action' => 'edit', 'id' => $pid]);
            $previewLink = Router::url($config, 'products', ['action' => 'preview', 'id' => $pid, 'token' => $previewTokens[$pid] ?? '']);
            $refArticles = (array) ($referencingArticlesMap[$slug] ?? []);
            $refTitles = array_map(static fn ($ra) => (string) ($ra['title'] ?? ''), $refArticles);
            $archiveConfirm = ($status === ProductStore::STATUS_PUBLISHED && $refArticles !== [])
                ? View::faNum(count($refArticles)) . ' مقاله به این محصول ارجاع دارند (' . implode('، ', array_slice($refTitles, 0, 3)) . '). انتقال به سطل ممکن است لینک آن مقالات را تحت‌تأثیر قرار دهد. ادامه می‌دهید؟'
                : 'این محصول به زباله‌دان منتقل شود؟';
          ?>
          <tr
            data-product-id="<?= $pid ?>"
            data-category="<?= View::e($catKey) ?>"
            data-status="<?= View::e($status) ?>"
            data-row-href="<?= View::e($editLink) ?>"
            class="is-clickable-row"
            draggable="true"
            <?= $status === ProductStore::STATUS_ARCHIVED ? 'hidden' : '' ?>
          >
            <td class="sort-cell">
              <span class="drag-handle" title="بکشید تا ترتیب در سایت تغییر کند" aria-hidden="true">⋮⋮</span>
            </td>
            <td>
              <div class="list-item-main">
                <?php if ($cover !== ''): ?>
                  <img class="admin-thumb" src="<?= View::e($listImgBase . rawurlencode($cover)) ?>" alt="<?= View::e($titleFa) ?>" width="56" height="42" loading="lazy">
                <?php else: ?>
                  <span class="admin-thumb admin-thumb--empty" aria-hidden="true">تصویر</span>
                <?php endif; ?>
                <div class="list-item-copy">
                  <a class="product-row-title" href="<?= View::e($editLink) ?>"><?= View::e($titleFa) ?></a>
                  <div class="list-item-sub">
                    <span><?= View::e($catTitle) ?></span>
                    <span>•</span>
                    <span><?= View::e($relUpdated) ?></span>
                  </div>
                </div>
              </div>
            </td>
            <td>
              <div class="row-actions">
                <?php if ($status === ProductStore::STATUS_PUBLISHED): ?>
                  <span class="badge badge--ok">منتشرشده</span>
                <?php elseif ($status === ProductStore::STATUS_ARCHIVED): ?>
                  <span class="badge badge--neutral">زباله‌دان</span>
                <?php else: ?>
                  <span class="badge badge--warn">پیش‌نویس</span>
                <?php endif; ?>
                <?php if ($hasPending && $status !== ProductStore::STATUS_ARCHIVED): ?>
                  <span class="badge badge--info">تغییر جدید</span>
                <?php endif; ?>
              </div>
            </td>
            <td class="col-actions">
              <?php if ($status === ProductStore::STATUS_ARCHIVED): ?>
                <div class="row-actions">
                  <form method="post" action="<?= View::e($productsUrl) ?>" class="inline-form">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="set-status">
                    <input type="hidden" name="id" value="<?= $pid ?>">
                    <input type="hidden" name="status" value="<?= View::e(ProductStore::STATUS_DRAFT) ?>">
                    <button type="submit" class="btn btn--sm btn--secondary">بازگردانی</button>
                  </form>
                  <button
                    type="button"
                    class="btn btn--sm btn--danger"
                    data-open-delete-modal
                    data-delete-id="<?= $pid ?>"
                    data-delete-title="<?= View::e($titleFa) ?>"
                    data-delete-slug="<?= View::e($slug) ?>"
                    data-ref-articles="<?= View::e(json_encode($refArticles, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]') ?>"
                  >حذف دائم</button>
                </div>
              <?php else: ?>
                <div class="kebab-wrap" data-kebab-menu>
                  <button type="button" class="kebab-btn" data-kebab-toggle aria-expanded="false" aria-haspopup="menu" aria-label="گزینه‌های <?= View::e($titleFa) ?>">⋯</button>
                  <div class="kebab-dropdown" data-kebab-panel role="menu" hidden>
                    <a class="kebab-item" href="<?= View::e($editLink) ?>" role="menuitem">ویرایش صفحه</a>
                    <a class="kebab-item" href="<?= View::e($previewLink) ?>" target="_blank" rel="noopener" role="menuitem">پیش‌نمایش</a>
                    <form method="post" action="<?= View::e($productsUrl) ?>">
                      <?= Csrf::field() ?>
                      <input type="hidden" name="action" value="duplicate">
                      <input type="hidden" name="id" value="<?= $pid ?>">
                      <button type="submit" class="kebab-item" role="menuitem">ساخت کپی</button>
                    </form>
                    <form method="post" action="<?= View::e($productsUrl) ?>">
                      <?= Csrf::field() ?>
                      <input type="hidden" name="action" value="set-status">
                      <input type="hidden" name="id" value="<?= $pid ?>">
                      <input type="hidden" name="status" value="<?= View::e($status === ProductStore::STATUS_PUBLISHED ? ProductStore::STATUS_DRAFT : ProductStore::STATUS_PUBLISHED) ?>">
                      <button type="submit" class="kebab-item" role="menuitem">
                        <?= $status === ProductStore::STATUS_PUBLISHED ? 'تبدیل به پیش‌نویس' : 'تأیید برای انتشار' ?>
                      </button>
                    </form>
                    <div class="kebab-sep" aria-hidden="true"></div>
                    <form method="post" action="<?= View::e($productsUrl) ?>">
                      <?= Csrf::field() ?>
                      <input type="hidden" name="action" value="reorder">
                      <input type="hidden" name="move_id" value="<?= $pid ?>">
                      <button type="submit" name="direction" value="up" class="kebab-item" <?= $idx === 0 ? 'disabled' : '' ?> role="menuitem">انتقال به بالا</button>
                      <button type="submit" name="direction" value="down" class="kebab-item" <?= $idx === count($products) - 1 ? 'disabled' : '' ?> role="menuitem">انتقال به پایین</button>
                    </form>
                    <div class="kebab-sep" aria-hidden="true"></div>
                    <form method="post" action="<?= View::e($productsUrl) ?>">
                      <?= Csrf::field() ?>
                      <input type="hidden" name="action" value="set-status">
                      <input type="hidden" name="id" value="<?= $pid ?>">
                      <input type="hidden" name="status" value="<?= View::e(ProductStore::STATUS_ARCHIVED) ?>">
                      <button type="submit" class="kebab-item kebab-item--danger" data-confirm="<?= View::e($archiveConfirm) ?>" role="menuitem">انتقال به سطل</button>
                    </form>
                  </div>
                </div>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p class="empty-state" data-table-empty hidden>محصولی با این فیلتر پیدا نشد.</p>
  </div>
</section>

<!-- Permanent Delete Modal (triggered ONLY from Trash view) -->
<dialog id="product-delete-modal" class="admin-modal" aria-labelledby="delete-modal-title">
  <form method="post" action="<?= View::e($productsUrl) ?>" class="modal-inner" id="product-delete-form">
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="id" value="" id="delete-modal-id">

    <h2 id="delete-modal-title" class="card-title">حذف دائمی محصول و هدایت بازدیدکنندگان</h2>
    <p class="m-0 text-sm">
      برای تأیید حذف همیشگی <strong id="delete-modal-name"></strong>، عنوان دقیق آن را بنویسید. آدرس قبلی (<span class="mono" id="delete-modal-path"></span>) پس از انتشار بعدی به‌صورت خودکار به صفحهٔ جایگزین منتقل می‌شود.
    </p>

    <div id="delete-ref-articles-warn" class="alert alert--warning" hidden>
      <div>
        <strong>توجه: مقالات زیر به این محصول اشاره می‌کنند</strong>
        <ul id="delete-ref-articles-list" class="m-0"></ul>
      </div>
    </div>

    <div class="field">
      <label for="delete-confirm-title">تأیید عنوان دقیق محصول</label>
      <input class="input" id="delete-confirm-title" name="confirm_title" type="text" required autocomplete="off">
    </div>

    <div class="field">
      <label for="delete-redirect-target">صفحهٔ جایگزین برای بازدیدکنندگان قدیمی (ریدایرکت ۳۰۱)</label>
      <select class="select" id="delete-redirect-target" name="redirect_target">
        <option value="/products">فهرست همهٔ محصولات</option>
        <option value="/">صفحهٔ اصلی سایت</option>
        <?php foreach ($activeProducts as $ap): ?>
          <option value="/products/<?= View::e((string) $ap['slug']) ?>"><?= View::e((string) ($ap['data']['title_fa'] ?? $ap['title'])) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <label class="checkbox-row">
      <input type="checkbox" name="prune_orphans" value="1">
      <span>پاکسازی خودکار تصاویر بدون استفادهٔ این محصول</span>
    </label>

    <div class="modal-actions">
      <button type="button" class="btn btn--secondary" data-close-delete-modal>انصراف</button>
      <button type="submit" class="btn btn--danger" id="delete-confirm-submit" disabled data-no-loading>حذف دائم</button>
    </div>
  </form>
</dialog>
