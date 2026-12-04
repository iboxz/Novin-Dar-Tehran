<?php
declare(strict_types=1);

use NdtAdmin\Core\ArticleStore;
use NdtAdmin\Core\Config;
use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\View;

/** @var Config $config */
/** @var string $activeTab */
/** @var array<int, array<string, mixed>> $articles */
/** @var array<int, array<string, mixed>> $categories */
/** @var array<int, array<string, mixed>> $products */
/** @var array<string, mixed> $previewPlan */
/** @var array<int, string> $previewTokens */
/** @var array<string, int> $counts */
/** @var int $pendingCount */
/** @var string $timezone */

$articlesUrl = Router::url($config, 'articles');
$newArticleUrl = Router::url($config, 'articles', ['action' => 'new']);
$publishUrl = Router::url($config, 'publish');
$changesCount = (int) ($previewPlan['changes_count'] ?? 0);

$catTitles = [];
foreach ($categories as $cat) {
    $catTitles[(string) $cat['key']] = (string) $cat['title_fa'];
}
$prodTitles = [];
foreach ($products as $pr) {
    $pd = is_array($pr['data'] ?? null) ? $pr['data'] : [];
    $prodTitles[(string) $pr['slug']] = (string) (($pd['title_fa'] ?? '') !== '' ? $pd['title_fa'] : $pr['title']);
}

$activeArticles = [];
$cntAllActive = 0;
$cntPublished = 0;
$cntDraft = 0;
$cntLegacy = 0;
$cntArchived = 0;

foreach ($articles as $a) {
    $st = (string) ($a['status'] ?? ArticleStore::STATUS_DRAFT);
    if ($st === ArticleStore::STATUS_ARCHIVED) {
        $cntArchived++;
    } else {
        $cntAllActive++;
        if ($st === ArticleStore::STATUS_PUBLISHED) {
            $cntPublished++;
            $activeArticles[] = $a;
        } elseif ($st === ArticleStore::STATUS_LEGACY_CARD) {
            $cntLegacy++;
        } else {
            $cntDraft++;
        }
    }
}

$openCatsOnLoad = (!empty($_GET['open_cats']) || $activeTab === 'categories' || !empty($_GET['edit_cat']));
$editCatKey = trim((string) ($_GET['edit_cat'] ?? ''));
$editCatRow = null;
if ($editCatKey !== '') {
    foreach ($categories as $c) {
        if ((string) $c['key'] === $editCatKey) {
            $editCatRow = $c;
            break;
        }
    }
}
?>

<div class="page-header">
  <div>
    <h1 class="page-title">مقالات</h1>
    <p class="page-subtitle">نگارش، سازمان‌دهی و انتشار مطالب آموزشی و راهنماهای تخصصی سایت</p>
  </div>
  <div class="page-actions">
    <form method="post" action="<?= View::e($articlesUrl) ?>" class="inline-form" data-confirm="فایل‌های articles.html و articles/*.html بررسی و مقاله‌های تازه وارد پنل می‌شوند. تغییر مقاله‌های منتشرشده فقط در صورت نداشتن پیش‌نویس معلق اعمال خواهد شد. ادامه می‌دهید؟">
      <?= Csrf::field() ?>
      <input type="hidden" name="action" value="sync-site">
      <button type="submit" class="btn btn--secondary">همگام‌سازی از سایت</button>
    </form>
    <button type="button" class="btn btn--secondary" data-open-modal="article-categories-modal">
      <?= $categories === [] ? '+ ساخت دسته‌بندی' : 'دسته‌بندی‌ها (' . View::faNum(count($categories)) . ')' ?>
    </button>
    <a class="btn btn--secondary" href="<?= View::e($publishUrl) ?>">
      انتشار روی سایت
      <?php if ($pendingCount > 0 || $changesCount > 0): ?>
        <span class="badge badge--warn"><?= View::faNum(max($pendingCount, $changesCount)) ?></span>
      <?php endif; ?>
    </a>
    <a class="btn btn--primary" href="<?= View::e($newArticleUrl) ?>">+ مقالهٔ جدید</a>
  </div>
</div>

<div class="helper-banner" role="note">
  <span><strong>راهنمای سریع:</strong> برای ویرایش روی نام هر مقاله کلیک کنید. پس از ذخیرهٔ تغییرات، از بخش <strong>«انتشار روی سایت»</strong> همهٔ مطالب را هم‌زمان روی سایت ثبت کنید.</span>
</div>

<?php if (($counts['sample'] ?? 0) > 0): ?>
  <div class="alert alert--info" role="status">
    <div>
      <strong>مقالات نیازمند تکمیل:</strong>
      <?= View::faNum((int) $counts['sample']) ?> مورد از مقالات اولیه هنوز متن کامل ندارند؛ روی هر مورد کلیک کنید تا تبدیل و ویرایش شود.
    </div>
  </div>
<?php endif; ?>

<section class="card" data-filter-table="#articles-table" data-default-exclude="archived">
  <div class="list-toolbar">
    <div class="status-pills" role="tablist" aria-label="فیلتر وضعیت مقالات">
      <button type="button" class="status-pill is-active" data-status-pill="active">همه (<?= View::faNum($cntAllActive) ?>)</button>
      <button type="button" class="status-pill" data-status-pill="published">منتشرشده (<?= View::faNum($cntPublished) ?>)</button>
      <button type="button" class="status-pill" data-status-pill="draft">پیش‌نویس (<?= View::faNum($cntDraft) ?>)</button>
      <?php if ($cntLegacy > 0): ?>
        <button type="button" class="status-pill" data-status-pill="legacy_card">نیاز به نگارش (<?= View::faNum($cntLegacy) ?>)</button>
      <?php endif; ?>
      <button type="button" class="status-pill" data-status-pill="archived">زباله‌دان (<?= View::faNum($cntArchived) ?>)</button>
    </div>

    <div class="list-toolbar-filters">
      <input type="search" class="input input--toolbar" data-table-search placeholder="جستجوی عنوان مقاله..." aria-label="جستجو در مقالات">
      <select class="select select--toolbar" data-table-select="category" aria-label="فیلتر دسته‌بندی">
        <option value="">همهٔ دسته‌ها</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?= View::e((string) $cat['key']) ?>"><?= View::e((string) $cat['title_fa']) ?></option>
        <?php endforeach; ?>
      </select>
      <select class="select select--toolbar" data-table-select="product" aria-label="فیلتر محصول مرتبط">
        <option value="">همهٔ محصولات</option>
        <option value="_none">عمومی</option>
        <?php foreach ($products as $pr): ?>
          <option value="<?= View::e((string) $pr['slug']) ?>"><?= View::e($prodTitles[(string) $pr['slug']] ?? (string) $pr['title']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <!-- Contextual Bulk Bar: hidden until >=1 row checkbox is checked -->
  <form method="post" action="<?= View::e($articlesUrl) ?>" id="articles-bulk-form" class="bulk-context-bar" data-bulk-bar="#articles-table" hidden>
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="bulk">
    <span class="bulk-count-badge" data-bulk-count>۰ مورد انتخاب شده</span>
    <select class="select select--toolbar" name="bulk_op" aria-label="عملیات گروهی">
      <option value="">انتخاب عملیات گروهی...</option>
      <option value="convert-legacy">تبدیل به پیش‌نویس قابل ویرایش</option>
      <option value="publish">تأیید برای انتشار</option>
      <option value="draft">تبدیل به پیش‌نویس</option>
      <option value="archive">انتقال به سطل</option>
      <option value="set-category">تغییر دسته ←</option>
    </select>
    <select class="select select--toolbar" name="bulk_category" aria-label="دسته‌بندی هدف گروهی">
      <option value="">دستهٔ مقصد...</option>
      <?php foreach ($categories as $cat): ?>
        <option value="<?= View::e((string) $cat['key']) ?>"><?= View::e((string) $cat['title_fa']) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn--sm btn--primary">اجرا</button>
  </form>

  <div class="table-wrap">
    <table class="data-table data-table--clean" id="articles-table">
      <thead>
        <tr>
          <th class="col-check"><input type="checkbox" data-select-all="#articles-table" aria-label="انتخاب همهٔ مقالات"></th>
          <th>مقاله</th>
          <th>وضعیت</th>
          <th class="col-actions" aria-label="عملیات"></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($articles as $art): ?>
          <?php
            $aid = (int) $art['id'];
            $slug = (string) $art['slug'];
            $d = is_array($art['draft_data'] ?? null) ? $art['draft_data'] : [];
            $title = (string) ($d['title'] ?? $art['title']);
            $cover = (string) ($d['cover_image'] ?? '');
            $catKey = (string) ($d['category'] ?? ($art['category'] ?? ''));
            $catTitle = $catKey !== '' ? (string) ($catTitles[$catKey] ?? '') : '';
            $prodKey = (string) ($d['related_product_key'] ?? ($art['related_product_key'] ?? ''));
            $status = (string) ($art['status'] ?? ArticleStore::STATUS_DRAFT);
            $isFeatured = !empty($d['featured']);
            $hasPending = !empty($art['has_unpublished_changes']);
            $metrics = ArticleStore::computeMetrics($d);
            $relUpdated = JalaliDate::relativeTime((string) ($art['updated_at'] ?? ''), $timezone);
            $editLink = Router::url($config, 'articles', ['action' => 'edit', 'id' => $aid]);
            $previewLink = Router::url($config, 'articles', ['action' => 'preview', 'id' => $aid, 'token' => $previewTokens[$aid] ?? '']);
          ?>
          <tr
            data-article-id="<?= $aid ?>"
            data-category="<?= View::e($catKey) ?>"
            data-status="<?= View::e($status) ?>"
            data-product="<?= View::e($prodKey !== '' ? $prodKey : '_none') ?>"
            data-row-href="<?= View::e($editLink) ?>"
            class="is-clickable-row"
            <?= $status === ArticleStore::STATUS_ARCHIVED ? 'hidden' : '' ?>
          >
            <td class="col-check">
              <input type="checkbox" name="selected_ids[]" value="<?= $aid ?>" form="articles-bulk-form" data-bulk-row aria-label="انتخاب <?= View::e($title) ?>">
            </td>
            <td>
              <div class="list-item-main">
                <?php if ($cover !== ''): ?>
                  <img class="admin-thumb" src="../assets/projects-images/<?= View::e(basename($cover)) ?>" alt="<?= View::e($title) ?>" width="56" height="42" loading="lazy">
                <?php else: ?>
                  <span class="admin-thumb admin-thumb--empty" aria-hidden="true">مقاله</span>
                <?php endif; ?>
                <div class="list-item-copy">
                  <div class="row-actions">
                    <a class="product-row-title" href="<?= View::e($editLink) ?>"><?= View::e($title) ?></a>
                    <?php if ($isFeatured): ?>
                      <span class="badge badge--info">ویژه</span>
                    <?php endif; ?>
                  </div>
                  <div class="list-item-sub">
                    <?php if ($catTitle !== ''): ?>
                      <span><?= View::e($catTitle) ?></span>
                      <span>•</span>
                    <?php endif; ?>
                    <?php if ($prodKey !== ''): ?>
                      <span><?= View::e($prodTitles[$prodKey] ?? $prodKey) ?></span>
                      <span>•</span>
                    <?php endif; ?>
                    <?php if ($status === ArticleStore::STATUS_LEGACY_CARD): ?>
                      <span>حدود <?= View::faNum((int) $metrics['reading_minutes']) ?> دقیقه</span>
                    <?php else: ?>
                      <span><?= View::faNum((int) $metrics['word_count']) ?> کلمه (~<?= View::faNum((int) $metrics['reading_minutes']) ?> دقیقه)</span>
                    <?php endif; ?>
                    <span>•</span>
                    <span><?= View::e($relUpdated) ?></span>
                  </div>
                </div>
              </div>
            </td>
            <td>
              <div class="row-actions">
                <?php if ($status === ArticleStore::STATUS_PUBLISHED): ?>
                  <span class="badge badge--ok">منتشرشده</span>
                <?php elseif ($status === ArticleStore::STATUS_LEGACY_CARD): ?>
                  <span class="badge badge--warn">نیاز به نگارش</span>
                <?php elseif ($status === ArticleStore::STATUS_ARCHIVED): ?>
                  <span class="badge badge--neutral">زباله‌دان</span>
                <?php else: ?>
                  <span class="badge badge--warn">پیش‌نویس</span>
                <?php endif; ?>
                <?php if ($hasPending && $status !== ArticleStore::STATUS_ARCHIVED): ?>
                  <span class="badge badge--info">تغییر جدید</span>
                <?php endif; ?>
              </div>
            </td>
            <td class="col-actions">
              <?php if ($status === ArticleStore::STATUS_ARCHIVED): ?>
                <div class="row-actions">
                  <form method="post" action="<?= View::e($articlesUrl) ?>" class="inline-form">
                    <?= Csrf::field() ?>
                    <input type="hidden" name="action" value="set-status">
                    <input type="hidden" name="id" value="<?= $aid ?>">
                    <input type="hidden" name="status" value="<?= View::e(ArticleStore::STATUS_DRAFT) ?>">
                    <button type="submit" class="btn btn--sm btn--secondary">بازگردانی</button>
                  </form>
                  <button
                    type="button"
                    class="btn btn--sm btn--danger"
                    data-open-article-delete-modal
                    data-delete-id="<?= $aid ?>"
                    data-delete-title="<?= View::e($title) ?>"
                    data-delete-slug="<?= View::e($slug) ?>"
                  >حذف دائم</button>
                </div>
              <?php else: ?>
                <div class="kebab-wrap" data-kebab-menu>
                  <button type="button" class="kebab-btn" data-kebab-toggle aria-expanded="false" aria-haspopup="menu" aria-label="گزینه‌های <?= View::e($title) ?>">⋯</button>
                  <div class="kebab-dropdown" data-kebab-panel role="menu" hidden>
                    <a class="kebab-item" href="<?= View::e($editLink) ?>" role="menuitem">ویرایش مقاله</a>
                    <?php if ($status === ArticleStore::STATUS_LEGACY_CARD): ?>
                      <form method="post" action="<?= View::e($articlesUrl) ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="convert-legacy">
                        <input type="hidden" name="id" value="<?= $aid ?>">
                        <button type="submit" class="kebab-item" role="menuitem">تبدیل به مقالهٔ کامل</button>
                      </form>
                    <?php else: ?>
                      <a class="kebab-item" href="<?= View::e($previewLink) ?>" target="_blank" rel="noopener" role="menuitem">پیش‌نمایش</a>
                    <?php endif; ?>
                    <form method="post" action="<?= View::e($articlesUrl) ?>">
                      <?= Csrf::field() ?>
                      <input type="hidden" name="action" value="duplicate">
                      <input type="hidden" name="id" value="<?= $aid ?>">
                      <button type="submit" class="kebab-item" role="menuitem">ساخت کپی</button>
                    </form>
                    <?php if ($status !== ArticleStore::STATUS_LEGACY_CARD): ?>
                      <form method="post" action="<?= View::e($articlesUrl) ?>">
                        <?= Csrf::field() ?>
                        <input type="hidden" name="action" value="set-status">
                        <input type="hidden" name="id" value="<?= $aid ?>">
                        <input type="hidden" name="status" value="<?= View::e($status === ArticleStore::STATUS_PUBLISHED ? ArticleStore::STATUS_DRAFT : ArticleStore::STATUS_PUBLISHED) ?>">
                        <button type="submit" class="kebab-item" role="menuitem">
                          <?= $status === ArticleStore::STATUS_PUBLISHED ? 'تبدیل به پیش‌نویس' : 'تأیید برای انتشار' ?>
                        </button>
                      </form>
                    <?php endif; ?>
                    <div class="kebab-sep" aria-hidden="true"></div>
                    <form method="post" action="<?= View::e($articlesUrl) ?>">
                      <?= Csrf::field() ?>
                      <input type="hidden" name="action" value="set-status">
                      <input type="hidden" name="id" value="<?= $aid ?>">
                      <input type="hidden" name="status" value="<?= View::e(ArticleStore::STATUS_ARCHIVED) ?>">
                      <button type="submit" class="kebab-item kebab-item--danger" data-confirm="این مقاله به زباله‌دان منتقل شود؟" role="menuitem">انتقال به سطل</button>
                    </form>
                  </div>
                </div>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p class="empty-state" data-table-empty hidden>مقاله‌ای با این مشخصات یافت نشد.</p>
  </div>
</section>

<!-- Permanent Delete Modal (triggered ONLY from Trash view) -->
<dialog id="article-delete-modal" class="admin-modal" aria-labelledby="art-delete-modal-title">
  <form method="post" action="<?= View::e($articlesUrl) ?>" class="modal-inner" id="article-delete-form">
    <?= Csrf::field() ?>
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="id" value="" id="art-delete-modal-id">

    <h2 id="art-delete-modal-title" class="card-title">حذف دائمی مقاله و هدایت بازدیدکنندگان</h2>
    <p class="m-0 text-sm">
      برای حذف همیشگی مقاله <strong id="art-delete-modal-name"></strong>، عنوان دقیق آن را بنویسید. آدرس قبلی (<span class="mono" id="art-delete-modal-path"></span>) پس از انتشار بعدی به صفحهٔ جایگزین منتقل می‌شود.
    </p>

    <div class="field">
      <label for="art-delete-confirm-title">تأیید عنوان دقیق مقاله</label>
      <input class="input" id="art-delete-confirm-title" name="confirm_title" type="text" required autocomplete="off">
    </div>

    <div class="field">
      <label for="art-delete-redirect-target">صفحهٔ جایگزین برای بازدیدکنندگان قدیمی (ریدایرکت ۳۰۱)</label>
      <select class="select" id="art-delete-redirect-target" name="redirect_target">
        <option value="/articles">فهرست همهٔ مقالات</option>
        <option value="/">صفحهٔ اصلی سایت</option>
        <?php foreach ($activeArticles as $aa): ?>
          <?php $aaDraft = is_array($aa['draft_data'] ?? null) ? $aa['draft_data'] : []; ?>
          <option value="/articles/<?= View::e((string) $aa['slug']) ?>"><?= View::e((string) (($aaDraft['title'] ?? '') !== '' ? $aaDraft['title'] : $aa['title'])) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <label class="checkbox-row">
      <input type="checkbox" name="prune_orphans" value="1">
      <span>پاکسازی خودکار تصاویر بدون استفادهٔ این مقاله</span>
    </label>

    <div class="modal-actions">
      <button type="button" class="btn btn--secondary" data-close-article-delete-modal>انصراف</button>
      <button type="submit" class="btn btn--danger" id="art-delete-confirm-submit" disabled data-no-loading>حذف دائم</button>
    </div>
  </form>
</dialog>

<!-- Categories Management Modal -->
<dialog id="article-categories-modal" class="admin-modal admin-modal--wide" aria-labelledby="art-cats-modal-title"<?= $openCatsOnLoad ? ' data-auto-open="1"' : '' ?>>
  <div class="modal-inner stack-md">
    <div class="row-actions row-actions--between">
      <h2 id="art-cats-modal-title" class="card-title">دسته‌بندی‌های مقالات</h2>
      <button type="button" class="btn btn--sm btn--secondary" data-close-modal="article-categories-modal">بستن</button>
    </div>

    <div class="grid-2">
      <form method="post" action="<?= View::e($articlesUrl) ?>" class="form-grid card card--tint card-body">
        <?= Csrf::field() ?>
        <input type="hidden" name="action" value="cat-save">
        <input type="hidden" name="sort_order" value="<?= View::e((string) ($editCatRow['sort_order'] ?? '0')) ?>">

        <h3 class="card-title"><?= $editCatRow ? 'ویرایش دسته: ' . View::e((string) $editCatRow['title_fa']) : 'افزودن دستهٔ جدید' ?></h3>

        <div class="field">
          <label for="cat-title-fa">نام فارسی دسته‌بندی *</label>
          <input class="input" id="cat-title-fa" name="title_fa" type="text" required value="<?= View::e((string) ($editCatRow['title_fa'] ?? '')) ?>" placeholder="مثلاً: راهنمای انتخاب">
        </div>

        <div class="field">
          <label for="cat-key">شناسهٔ انگلیسی دسته (اختیاری — در صورت خالی بودن خودکار ساخته می‌شود)</label>
          <input
            class="input mono"
            id="cat-key"
            name="key"
            type="text"
            dir="ltr"
            pattern="[a-z][a-z0-9_-]{1,40}"
            value="<?= View::e((string) ($editCatRow['key'] ?? '')) ?>"
            <?= $editCatRow ? 'readonly' : '' ?>
            placeholder="مثلاً: maintenance (اختیاری)"
          >
        </div>

        <div class="field">
          <label for="cat-meta-fa">برچسب کوتاه روی کارت</label>
          <input class="input" id="cat-meta-fa" name="meta_label_fa" type="text" value="<?= View::e((string) ($editCatRow['meta_label_fa'] ?? '')) ?>" placeholder="انتخاب و خرید">
        </div>

        <div class="row-actions">
          <button type="submit" class="btn btn--primary"><?= $editCatRow ? 'ذخیرهٔ تغییرات' : 'افزودن دسته' ?></button>
          <?php if ($editCatRow): ?>
            <a class="btn btn--secondary" href="<?= View::e(Router::url($config, 'articles', ['open_cats' => '1'])) ?>">انصراف</a>
          <?php endif; ?>
        </div>
      </form>

      <div class="table-wrap card">
        <table class="data-table">
          <thead>
            <tr>
              <th>نام دسته</th>
              <th>مقالات</th>
              <th>عملیات</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($categories === []): ?>
              <tr>
                <td colspan="3" class="text-sm text-muted">هنوز دسته‌بندی‌ای ساخته نشده است. تا زمانی که دسته‌بندی نسازید، بخش فیلتر دسته‌ها در سایت نمایش داده نمی‌شود.</td>
              </tr>
            <?php endif; ?>
            <?php foreach ($categories as $idx => $cat): ?>
              <?php $ck = (string) $cat['key']; $cnt = (int) ($cat['article_count'] ?? 0); ?>
              <tr>
                <td><strong><?= View::e((string) $cat['title_fa']) ?></strong></td>
                <td><span class="badge badge--neutral"><?= View::faNum($cnt) ?></span></td>
                <td>
                  <div class="row-actions">
                    <form method="post" action="<?= View::e($articlesUrl) ?>" class="inline-form">
                      <?= Csrf::field() ?>
                      <input type="hidden" name="action" value="cat-reorder">
                      <input type="hidden" name="move_key" value="<?= View::e($ck) ?>">
                      <button type="submit" name="direction" value="up" class="btn btn--sm btn--secondary" <?= $idx === 0 ? 'disabled' : '' ?> aria-label="انتقال به بالا">↑</button>
                      <button type="submit" name="direction" value="down" class="btn btn--sm btn--secondary" <?= $idx === count($categories) - 1 ? 'disabled' : '' ?> aria-label="انتقال به پایین">↓</button>
                    </form>
                    <a class="btn btn--sm btn--secondary" href="<?= View::e(Router::url($config, 'articles', ['open_cats' => '1', 'edit_cat' => $ck])) ?>">ویرایش</a>
                    <form method="post" action="<?= View::e($articlesUrl) ?>" class="inline-form">
                      <?= Csrf::field() ?>
                      <input type="hidden" name="action" value="cat-delete">
                      <input type="hidden" name="key" value="<?= View::e($ck) ?>">
                      <button type="submit" class="btn btn--sm btn--danger" <?= $cnt > 0 ? 'disabled title="ابتدا مقالات این دسته را تغییر دهید"' : '' ?>>حذف</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</dialog>
