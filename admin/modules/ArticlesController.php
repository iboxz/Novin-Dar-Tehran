<?php
declare(strict_types=1);

namespace NdtAdmin\Modules;

use NdtAdmin\Core\ArticleStore;
use NdtAdmin\Core\BlockRegistry;
use NdtAdmin\Core\Bootstrap;
use NdtAdmin\Core\Flash;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\SafeWriter;

/**
 * Full Articles, Categories, Block Editor, Revisions & Publishing Controller (Phase 3).
 */
final class ArticlesController
{
    public function __construct(private readonly Bootstrap $app)
    {
    }

    public function index(): void
    {
        $this->app->articles->ensureSeeded();
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if ($method === 'POST') {
            $action = trim((string) ($_POST['action'] ?? ($_GET['action'] ?? '')));
            $this->handlePost($action);
            return;
        }

        $action = trim((string) ($_GET['action'] ?? 'list'));
        match ($action) {
            'new'           => $this->renderEdit(null),
            'edit'          => $this->renderEdit((int) ($_GET['id'] ?? 0)),
            'preview'       => $this->renderSignedPreview((int) ($_GET['id'] ?? 0), (string) ($_GET['token'] ?? '')),
            'revision-diff' => $this->renderRevisionDiffJson((int) ($_GET['id'] ?? 0), (int) ($_GET['rev_id'] ?? 0)),
            'slug-suggest'  => $this->renderSlugSuggestJson((string) ($_GET['title'] ?? '')),
            default         => $this->renderList(),
        };
    }

    public function previewToken(int $articleId, int $ttlSeconds = 21600): string
    {
        $exp = time() + $ttlSeconds;
        $secret = $this->getOrCreatePreviewSecret();
        $sig = hash_hmac('sha256', "article_preview:{$articleId}:{$exp}", $secret);
        return $exp . '.' . $sig;
    }

    private function verifyPreviewToken(int $articleId, string $token): bool
    {
        if (!str_contains($token, '.')) {
            return false;
        }
        [$expStr, $sig] = explode('.', $token, 2);
        if (!ctype_digit($expStr) || !preg_match('/^[a-f0-9]{64}$/', $sig)) {
            return false;
        }
        $exp = (int) $expStr;
        if ($exp < time()) {
            return false;
        }
        $secret = $this->getOrCreatePreviewSecret();
        $expected = hash_hmac('sha256', "article_preview:{$articleId}:{$exp}", $secret);
        return hash_equals($expected, $sig);
    }

    private function getOrCreatePreviewSecret(): string
    {
        $secret = (string) $this->app->db->getSetting('preview_secret', '');
        if (strlen($secret) < 32) {
            $secret = bin2hex(random_bytes(32));
            $this->app->db->setSetting('preview_secret', $secret);
        }
        return $secret;
    }

    private function handlePost(string $action): void
    {
        $user = $this->app->auth->currentUser();
        $uid = (int) ($user['id'] ?? 0);
        $uname = (string) ($user['username'] ?? 'admin');

        switch ($action) {
            case '':
            case 'save':
            case 'save-and-publish': {
                $id = isset($_POST['id']) && (int) $_POST['id'] > 0 ? (int) $_POST['id'] : null;
                $payload = $this->extractArticlePostPayload($_POST);
                $publishAfter = ($action === 'save-and-publish');
                $isAjaxPublish = $publishAfter && !empty($_POST['ajax_publish']);
                $respondSavePublish = function (bool $ok, ?int $targetId, ?string $publishedUrl = null) use ($isAjaxPublish): never {
                    $redirectUrl = ($targetId !== null && $targetId > 0)
                        ? Router::url($this->app->config, 'articles', ['action' => 'edit', 'id' => $targetId])
                        : Router::url($this->app->config, 'articles', ['action' => 'new']);
                    if ($isAjaxPublish) {
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode([
                            'ok' => $ok,
                            'published_url' => $publishedUrl,
                            'redirect_url' => $redirectUrl,
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{"ok":false}';
                        exit;
                    }
                    $this->app->router->redirect($redirectUrl);
                };

                if ($publishAfter) {
                    $payload['status'] = ArticleStore::STATUS_PUBLISHED;
                }

                $res = $this->app->articles->saveArticle($payload, $uid, $uname, $id, true, false, '');
                if (!$res['ok']) {
                    $_SESSION['_ndt_old_article_' . ($id ?? 0)] = $payload;
                    Flash::add('error', implode(' | ', $res['errors'] ?? ['خطا در ذخیرهٔ مقاله.']));
                    $respondSavePublish(false, $id);
                }

                $savedId = (int) $res['id'];
                unset($_SESSION['_ndt_old_article_' . ($id ?? 0)], $_SESSION['_ndt_old_article_' . $savedId]);
                $_SESSION['_ndt_save_confirmed'] = true;

                foreach ((array) ($res['warnings'] ?? []) as $w) {
                    Flash::add('warning', (string) $w);
                }

                if ($publishAfter) {
                    $pub = $this->app->publisher->publish(['articles'], ['__auto_overwrite' => '1'], $uid, $uname);
                    if (empty($pub['ok'])) {
                        Flash::add('warning', 'مقاله در پایگاه داده ذخیره شد اما انتشار عمومی با توقف مواجه شد: ' . implode(' | ', (array) ($pub['errors'] ?? [])));
                        $respondSavePublish(false, $savedId);
                    }
                    Flash::add(
                        'success',
                        'مقاله ذخیره و در بخش مقالات و نقشهٔ سایت منتشر شد (' . JalaliDate::toPersianDigits(count((array) ($pub['written'] ?? []))) . ' فایل به‌روزرسانی شد).'
                    );
                    if (!empty($pub['warning'])) {
                        Flash::add('warning', (string) $pub['warning']);
                    }
                    $savedRow = $this->app->articles->findById($savedId);
                    $savedSlug = trim((string) ($savedRow['slug'] ?? ($payload['slug'] ?? '')));
                    $liveTarget = $savedSlug !== '' ? ('articles/' . $savedSlug . '.html') : 'articles.html';
                    $respondSavePublish(true, $savedId, Router::publicPageUrl($this->app->config, $liveTarget));
                }

                Flash::add('success', 'مقاله در پایگاه داده ذخیره شد. برای اعمال عمومی روی سایت، «انتشار آنی روی سایت» یا «ذخیره و انتشار» را بزنید.');
                $this->redirectToEdit($savedId);
            }

            case 'preview-live': {
                $id = isset($_POST['id']) && (int) $_POST['id'] > 0 ? (int) $_POST['id'] : null;
                $payload = $this->extractArticlePostPayload($_POST);
                $existing = $id !== null ? $this->app->articles->findById($id) : null;
                $baseData = is_array($existing['draft_data'] ?? null) ? $existing['draft_data'] : [];
                $d = array_merge($baseData, $payload['data']);
                if (trim((string) ($d['title'] ?? '')) === '') {
                    $d['title'] = 'پیش‌نمایش مقاله';
                }
                if (trim((string) ($d['hero_title_fa'] ?? '')) === '') {
                    $d['hero_title_fa'] = (string) $d['title'];
                }
                if (trim((string) ($d['published_at'] ?? '')) === '') {
                    $d['published_at'] = gmdate('Y-m-d');
                }
                if (trim((string) ($d['modified_at'] ?? '')) === '') {
                    $d['modified_at'] = gmdate('Y-m-d');
                }
                $d['cover_image'] = basename((string) preg_replace('/[?#].*$/', '', trim((string) ($d['cover_image'] ?? ''))));
                $existingRawById = [];
                foreach ((array) ($baseData['blocks'] ?? []) as $eb) {
                    if (is_array($eb) && ($eb['type'] ?? '') === 'raw_locked' && !empty($eb['id'])) {
                        $existingRawById[(string) $eb['id']] = (string) ($eb['html'] ?? '');
                    }
                }
                $d['blocks'] = $this->app->articles->normalizeBlocks((array) ($d['blocks'] ?? []), $existingRawById);
                $metrics = ArticleStore::computeMetrics($d);
                $d['word_count'] = $metrics['word_count'];
                $d['reading_minutes'] = $metrics['reading_minutes'];

                $slug = trim((string) ($payload['slug'] ?? ''));
                if ($slug === '') {
                    $slug = trim((string) ($existing['slug'] ?? '')) ?: (ArticleStore::transliterateSlug((string) $d['title']) ?: 'preview-article');
                }

                $previewArticle = array_merge($existing ?? [], [
                    'id' => $id ?? 0,
                    'slug' => $slug,
                    'status' => (string) ($payload['status'] ?? ArticleStore::STATUS_DRAFT),
                    'title' => (string) $d['title'],
                    'category' => (string) ($d['category'] ?? 'guide'),
                    'author' => (string) ($d['author'] ?? 'تیم فنی نوین درب'),
                    'published_at' => (string) $d['published_at'],
                    'related_product_key' => (string) ($d['related_product_key'] ?? ''),
                    'featured' => !empty($d['featured']),
                    'data' => $d,
                    'draft_data' => $d,
                ]);

                $allCatalogArticles = $this->app->articles->catalogItems(true);
                $replaced = false;
                foreach ($allCatalogArticles as $idx => $catArt) {
                    if ($id !== null && (int) ($catArt['id'] ?? 0) === $id) {
                        $allCatalogArticles[$idx] = $previewArticle;
                        $replaced = true;
                        break;
                    }
                }
                if (!$replaced) {
                    $allCatalogArticles[] = $previewArticle;
                }

                $catTitles = [];
                foreach ($this->app->articles->categories() as $cat) {
                    $catTitles[(string) $cat['key']] = (string) ($cat['title_fa'] ?? $cat['key']);
                }
                $prodTitles = [];
                foreach ($this->app->products->all('product') as $prod) {
                    $pSlug = (string) ($prod['slug'] ?? '');
                    if ($pSlug !== '') {
                        $prodTitles[$pSlug] = (string) ($prod['data']['title_fa'] ?? ($prod['title'] ?? $pSlug));
                    }
                }

                $editUrl = $id !== null
                    ? Router::url($this->app->config, 'articles', ['action' => 'edit', 'id' => $id])
                    : Router::url($this->app->config, 'articles', ['action' => 'new']);
                $baseUrl = $this->app->generator->effectiveBaseUrl();
                $html = $this->app->generator->renderArticleHtml($previewArticle, $allCatalogArticles, $catTitles, $prodTitles, $baseUrl, true, $editUrl);

                header('Content-Type: text/html; charset=utf-8');
                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
                header('Pragma: no-cache');
                header('X-Robots-Tag: noindex, nofollow');
                echo $html;
                exit;
            }

            case 'autosave': {
                header('Content-Type: application/json; charset=utf-8');
                $id = isset($_POST['id']) && (int) $_POST['id'] > 0 ? (int) $_POST['id'] : null;
                if ($id === null) {
                    echo json_encode(['ok' => false, 'error' => 'برای ذخیرهٔ خودکار، ابتدا مقاله را یک‌بار ذخیره کنید.'], JSON_UNESCAPED_UNICODE) ?: '{"ok":false}';
                    exit;
                }
                $payload = $this->extractArticlePostPayload($_POST);
                $res = $this->app->articles->saveArticle($payload, $uid, $uname, $id, false, true, '');
                $tz = (string) ($this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran');
                if ($res['ok']) {
                    $saved = $this->app->articles->findById($id);
                    $d = is_array($saved['draft_data'] ?? null) ? $saved['draft_data'] : [];
                    $metrics = ArticleStore::computeMetrics($d);
                    echo json_encode([
                        'ok' => true,
                        'version' => (int) ($res['version'] ?? 1),
                        'word_count' => $metrics['word_count'],
                        'reading_minutes' => $metrics['reading_minutes'],
                        'saved_at' => JalaliDate::formatDateTime(time(), $tz, true),
                    ], JSON_UNESCAPED_UNICODE) ?: '{"ok":true}';
                } else {
                    echo json_encode([
                        'ok' => false,
                        'error' => implode(' ', $res['errors'] ?? ['خطا در ذخیرهٔ خودکار']),
                    ], JSON_UNESCAPED_UNICODE) ?: '{"ok":false}';
                }
                exit;
            }

            case 'convert-legacy': {
                $id = (int) ($_POST['id'] ?? 0);
                $res = $this->app->articles->convertLegacyToDraft([$id], $uid, $uname);
                if ($res['converted'] > 0) {
                    Flash::add('success', 'کارت قدیمی به پیش‌نویس ساختاریافته تبدیل شد. اکنون متن جایگزین بلوک‌ها را تکمیل کنید.');
                    $this->redirectToEdit($id);
                }
                Flash::add('error', 'تبدیل مقاله به پیش‌نویس انجام نشد (یا قبلاً تبدیل شده است).');
                $this->app->router->redirect(Router::url($this->app->config, 'articles'));
            }

            case 'duplicate': {
                $id = (int) ($_POST['id'] ?? 0);
                $dup = $this->app->articles->duplicate($id, $uid, $uname);
                if ($dup['ok']) {
                    Flash::add('success', 'نسخهٔ کپی مقاله به‌عنوان پیش‌نویس ساخته شد.');
                    $this->redirectToEdit((int) $dup['id']);
                }
                Flash::add('error', (string) ($dup['error'] ?? 'تکثیر مقاله ناموفق بود.'));
                $this->app->router->redirect(Router::url($this->app->config, 'articles'));
            }

            case 'set-status': {
                $id = (int) ($_POST['id'] ?? 0);
                $status = (string) ($_POST['status'] ?? ArticleStore::STATUS_DRAFT);
                if ($this->app->articles->setStatus($id, $status, $uid, $uname)) {
                    $label = match ($status) {
                        ArticleStore::STATUS_PUBLISHED => 'آمادهٔ انتشار (برای اعمال عمومی منتشر کنید)',
                        ArticleStore::STATUS_ARCHIVED => 'آرشیو شده (در انتشار بعدی از سایت حذف می‌شود)',
                        default => 'پیش‌نویس',
                    };
                    Flash::add('success', 'وضعیت مقاله به «' . $label . '» تغییر یافت.');
                } else {
                    Flash::add('error', 'تغییر وضعیت به «منتشرشده» امکان‌پذیر نیست؛ ابتدا عنوان، متای سئو، حداقل ۳ تیتر H2 یا متن جایگزین را در صفحهٔ ویرایش تکمیل کنید.');
                }
                $this->app->router->redirect(Router::url($this->app->config, 'articles'));
            }

            case 'delete': {
                $id = (int) ($_POST['id'] ?? 0);
                $confirmTitle = trim((string) ($_POST['confirm_title'] ?? ''));
                $redirectTarget = trim((string) ($_POST['redirect_target'] ?? '/articles'));
                $pruneImages = !empty($_POST['prune_orphans']);

                $article = $this->app->articles->findById($id);
                if (!$article) {
                    Flash::add('error', 'مقالهٔ موردنظر یافت نشد.');
                    $this->app->router->redirect(Router::url($this->app->config, 'articles'));
                }

                $expectedTitle = trim((string) ($article['data']['title'] ?? $article['title']));
                if ($confirmTitle === '' || $confirmTitle !== $expectedTitle) {
                    Flash::add('error', 'عنوان واردشده دقیقاً با «' . $expectedTitle . '» مطابقت ندارد؛ حذف انجام نشد.');
                    $this->app->router->redirect(Router::url($this->app->config, 'articles'));
                }

                if ($redirectTarget === '' || !str_starts_with($redirectTarget, '/')) {
                    $redirectTarget = '/articles';
                }

                $candidateFiles = $this->collectArticleMediaFilenames($article);
                $this->app->articles->permanentlyDelete($id, $redirectTarget, $uid, $uname);

                $prunedMsg = '';
                if ($pruneImages && $candidateFiles !== []) {
                    $allProducts = $this->app->products->all('product');
                    $remainingArticles = $this->app->articles->all('article');
                    $pr = $this->app->media->pruneOrphans($candidateFiles, $allProducts, $remainingArticles);
                    if ($pr['deleted'] > 0) {
                        $prunedMsg = ' و ' . JalaliDate::toPersianDigits($pr['deleted']) . ' تصویر بی‌استفاده پاکسازی شد';
                    }
                }

                Flash::add('success', 'مقاله حذف و ریدایرکت ۳۰۱ ثبت شد' . $prunedMsg . '. برای اعمال روی سایت، دکمهٔ «انتشار روی سایت» را بزنید.');
                $this->app->router->redirect(Router::url($this->app->config, 'articles'));
            }

            case 'bulk': {
                $op = trim((string) ($_POST['bulk_op'] ?? ''));
                $ids = is_array($_POST['selected_ids'] ?? null) ? $_POST['selected_ids'] : [];
                $catKey = trim((string) ($_POST['bulk_category'] ?? ''));
                $res = $this->app->articles->bulkAction($op, $ids, $catKey, $uid, $uname);
                Flash::add($res['ok'] ? 'success' : 'error', $res['message']);
                $this->app->router->redirect(Router::url($this->app->config, 'articles'));
            }

            case 'cat-save': {
                $key = trim((string) ($_POST['key'] ?? ''));
                $res = $this->app->articles->saveCategory($key, [
                    'title_fa' => (string) ($_POST['title_fa'] ?? ''),
                    'title_en' => (string) ($_POST['title_en'] ?? ''),
                    'meta_label_fa' => (string) ($_POST['meta_label_fa'] ?? ''),
                    'sort_order' => (int) ($_POST['sort_order'] ?? 0),
                ], $uid, $uname);
                if ($res['ok']) {
                    Flash::add('success', 'دسته‌بندی مقاله ذخیره شد (در انتشار بعدی فیلترهای سایت به‌روزرسانی می‌شوند).');
                } else {
                    Flash::add('error', (string) ($res['error'] ?? 'خطا در ذخیرهٔ دسته‌بندی.'));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'articles', ['open_cats' => '1']));
            }

            case 'cat-reorder': {
                $moveKey = trim((string) ($_POST['move_key'] ?? ''));
                $dir = trim((string) ($_POST['direction'] ?? ''));
                $cats = $this->app->articles->categories();
                $keys = array_map(static fn ($c) => (string) $c['key'], $cats);
                $idx = array_search($moveKey, $keys, true);
                if ($idx !== false) {
                    $swapIdx = $dir === 'up' ? $idx - 1 : $idx + 1;
                    if ($swapIdx >= 0 && $swapIdx < count($keys)) {
                        [$keys[$idx], $keys[$swapIdx]] = [$keys[$swapIdx], $keys[$idx]];
                        $this->app->articles->reorderCategories($keys, $uid, $uname);
                        Flash::add('success', 'ترتیب دسته‌بندی‌ها به‌روزرسانی شد.');
                    }
                }
                $this->app->router->redirect(Router::url($this->app->config, 'articles', ['open_cats' => '1']));
            }

            case 'cat-delete': {
                $key = trim((string) ($_POST['key'] ?? ''));
                $res = $this->app->articles->deleteCategory($key, $uid, $uname);
                if ($res['ok']) {
                    Flash::add('success', 'دسته‌بندی حذف شد.');
                } else {
                    Flash::add('error', (string) ($res['error'] ?? 'حذف دسته‌بندی ممکن نشد.'));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'articles', ['open_cats' => '1']));
            }

            case 'restore-revision': {
                $articleId = (int) ($_POST['article_id'] ?? 0);
                $revId = (int) ($_POST['revision_id'] ?? 0);
                $res = $this->app->articles->restoreRevision($articleId, $revId, $uid, $uname);
                if ($res['ok']) {
                    Flash::add('success', 'نسخهٔ انتخاب‌شده با موفقیت به پیش‌نویس فعلی بازگردانی شد.');
                } else {
                    Flash::add('error', (string) ($res['error'] ?? 'بازگردانی نسخه ناموفق بود.'));
                }
                $this->redirectToEdit($articleId);
            }

            case 'media-upload': {
                $file = $_FILES['image'] ?? [];
                $alt = (string) ($_POST['alt'] ?? '');
                $slugHint = (string) ($_POST['slug_hint'] ?? 'article');
                $resize = !isset($_POST['no_resize']);
                $makeWebp = !empty($_POST['make_webp']);

                $res = $this->app->media->upload(is_array($file) ? $file : [], $alt, $slugHint, $resize, $makeWebp);
                if (!empty($_POST['ajax'])) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{"ok":false}';
                    exit;
                }
                if ($res['ok']) {
                    Flash::add('success', 'تصویر با نام «' . $res['filename'] . '» در کتابخانه ذخیره شد.');
                    foreach ((array) ($res['warnings'] ?? []) as $w) {
                        Flash::add('warning', (string) $w);
                    }
                } else {
                    Flash::add('error', (string) ($res['error'] ?? 'آپلود ناموفق بود.'));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'media'));
            }

            case 'media-delete': {
                $fn = (string) ($_POST['filename'] ?? '');
                $products = $this->app->products->all('product');
                $articles = $this->app->articles->all('article');
                $res = $this->app->media->deleteUnused($fn, $products, $articles);
                if ($res['ok']) {
                    Flash::add('success', 'تصویر «' . basename($fn) . '» با بکاپ ایمن حذف شد.');
                } else {
                    Flash::add('error', (string) ($res['error'] ?? 'حذف تصویر ممکن نشد.'));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'media'));
            }

            case 'publish': {
                $isAjaxPublish = !empty($_POST['ajax_publish']);
                $conflictChoices = is_array($_POST['conflict'] ?? null) ? $_POST['conflict'] : [];
                $scopeRaw = (string) ($_POST['scope'] ?? 'articles');
                $scopes = $scopeRaw === 'all' ? \NdtAdmin\Core\Publisher::ALL_SCOPES : ['articles'];
                $res = $this->app->publisher->publish($scopes, $conflictChoices, $uid, $uname);
                $ok = !empty($res['ok']);
                if ($ok) {
                    Flash::add(
                        'success',
                        'انتشار بخش مقالات با موفقیت انجام شد ('
                        . JalaliDate::toPersianDigits(count((array) ($res['written'] ?? []))) . ' فایل به‌روزرسانی شد).'
                    );
                    if (!empty($res['warning'])) {
                        Flash::add('warning', (string) $res['warning']);
                    }
                } else {
                    Flash::add('error', implode(' | ', (array) ($res['errors'] ?? ['خطا در انتشار مقالات.'])));
                }
                $redirectUrl = (($_POST['return_to'] ?? '') === 'list')
                    ? Router::url($this->app->config, 'articles')
                    : Router::url($this->app->config, 'publish', ['scopes' => ['articles']]);
                if ($isAjaxPublish) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode([
                        'ok' => $ok,
                        'published_url' => $ok ? Router::publicPageUrl($this->app->config, 'articles.html') : null,
                        'redirect_url' => $redirectUrl,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{"ok":false}';
                    exit;
                }
                $this->app->router->redirect($redirectUrl);
            }

            case 'rollback': {
                $sid = (string) ($_POST['snapshot_id'] ?? '');
                $res = $this->app->generator->rollback($sid, $uid, $uname);
                if (!empty($res['ok'])) {
                    Flash::add('success', 'بازگردانی اسنپ‌شات با موفقیت انجام شد (' . JalaliDate::toPersianDigits((int) ($res['restored'] ?? 0)) . ' فایل).');
                } else {
                    Flash::add('error', (string) ($res['error'] ?? 'بازگردانی اسنپ‌شات ناموفق بود.'));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'publish', ['scopes' => ['articles']]));
            }

            default:
                Flash::add('error', 'عملیات درخواستی معتبر نیست.');
                $this->app->router->redirect(Router::url($this->app->config, 'articles'));
        }
    }

    private function renderList(): void
    {
        $tab = trim((string) ($_GET['tab'] ?? 'list'));
        if ($tab === 'media') {
            $this->app->router->redirect(Router::url($this->app->config, 'media'));
        }
        if ($tab === 'publish') {
            $this->app->router->redirect(Router::url($this->app->config, 'publish', ['scopes' => ['articles']]));
        }
        if (!in_array($tab, ['list', 'categories'], true)) {
            $tab = 'list';
        }

        $articles = $this->app->articles->all('article');
        $categories = $this->app->articles->categories();
        $products = $this->app->products->all('product');
        $mediaItems = $this->app->media->allWithUsage($products, $articles);
        $mediaCaps = $this->app->media->capabilities();
        $preview = $this->app->generator->preview('articles');
        $history = $this->app->generator->listPublishHistory(30);
        $redirects = $this->app->products->redirects();
        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';

        $counts = [
            'total' => count($articles),
            'published' => 0,
            'draft' => 0,
            'legacy_card' => 0,
            'archived' => 0,
            'sample' => 0,
            'pending' => 0,
        ];
        $previewTokens = [];
        foreach ($articles as $art) {
            $aid = (int) $art['id'];
            $previewTokens[$aid] = $this->previewToken($aid);
            $st = (string) ($art['status'] ?? '');
            if (isset($counts[$st])) {
                $counts[$st]++;
            }
            if (!empty($art['is_sample'])) {
                $counts['sample']++;
            }
            if (!empty($art['has_unpublished_changes'])) {
                $counts['pending']++;
            }
        }

        echo $this->app->view->render('articles', [
            'pageTitle' => 'مدیریت مقالات و بلاگ فنی',
            'activeNav' => 'articles',
            'user' => $this->app->auth->currentUser(),
            'timezone' => $timezone,
            'activeTab' => $tab,
            'articles' => $articles,
            'categories' => $categories,
            'products' => $products,
            'mediaItems' => $mediaItems,
            'mediaCaps' => $mediaCaps,
            'previewPlan' => $preview,
            'publishHistory' => $history,
            'redirects' => $redirects,
            'previewTokens' => $previewTokens,
            'counts' => $counts,
            'pendingCount' => $counts['pending'],
        ]);
    }

    private function renderEdit(?int $articleId): void
    {
        $isNew = ($articleId === null || $articleId <= 0);
        $article = $isNew ? null : $this->app->articles->findById($articleId);

        if (!$isNew && $article === null) {
            Flash::add('error', 'مقالهٔ موردنظر یافت نشد.');
            $this->app->router->redirect(Router::url($this->app->config, 'articles'));
        }

        $allProducts = $this->app->products->all('product');
        $allArticles = $this->app->articles->all('article');
        $categories = $this->app->articles->categories();
        $mediaItems = $this->app->media->allWithUsage($allProducts, $allArticles);
        $mediaCaps = $this->app->media->capabilities();
        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';
        $revisions = $isNew ? [] : $this->app->articles->revisions((int) $article['id']);

        if ($article === null) {
            $todayGreg = gmdate('Y-m-d');
            $article = [
                'id' => 0,
                'slug' => '',
                'status' => ArticleStore::STATUS_DRAFT,
                'featured' => 0,
                'is_sample' => 0,
                'version' => 1,
                'published_at' => $todayGreg,
                'data' => [
                    'slug' => '',
                    'title' => '',
                    'hero_title_fa' => '',
                    'short_title' => '',
                    'lead' => '',
                    'summary_custom' => false,
                    'excerpt' => '',
                    'category' => $categories[0]['key'] ?? 'guide',
                    'related_product_key' => '',
                    'featured' => false,
                    'audience_fa' => 'سازندگان، مدیران ساختمان و کارفرمایان',
                    'author' => 'تحریریه فنی نوین درب تهران',
                    'head_author' => 'تیم فنی نوین درب تهران',
                    'published_at' => $todayGreg,
                    'cover_image' => '',
                    'cover_alt' => '',
                    'cover_caption' => '',
                    'aside_note_heading' => 'بررسی ورودی ساختمان',
                    'aside_note_text' => 'مشخصات پروژه را ارسال کنید تا مهندسان نوین درب بهترین راهکار را پیشنهاد دهند.',
                    'aside_note_cta_label' => 'ثبت درخواست مشاوره',
                    'aside_note_cta_href' => '/contact',
                    'auto_number_h2' => true,
                    'blocks' => [
                        ['id' => 'b-1', 'type' => 'paragraph', 'lead_intro' => true, 'text' => '', 'runs' => []],
                        ['id' => 'b-2', 'type' => 'h2', 'text' => 'معرفی و اهمیت فنی', 'runs' => [['v' => 'معرفی و اهمیت فنی']]],
                        ['id' => 'b-3', 'type' => 'paragraph', 'lead_intro' => false, 'text' => '', 'runs' => []],
                        ['id' => 'b-4', 'type' => 'h2', 'text' => 'نکات انتخاب و استانداردهای اجرا', 'runs' => [['v' => 'نکات انتخاب و استانداردهای اجرا']]],
                        ['id' => 'b-5', 'type' => 'paragraph', 'lead_intro' => false, 'text' => '', 'runs' => []],
                        ['id' => 'b-6', 'type' => 'h2', 'text' => 'نگهداری و سرویس دوره‌ای', 'runs' => [['v' => 'نگهداری و سرویس دوره‌ای']]],
                        ['id' => 'b-7', 'type' => 'paragraph', 'lead_intro' => false, 'text' => '', 'runs' => []],
                    ],
                    'related_mode' => 'auto',
                    'related_slugs' => [],
                    'noscript_footer_text_fa' => 'نوین درب تهران — خدمات نصب، تعمیر و سرویس در تهران.',
                    'seo' => [
                        'meta_title' => '',
                        'meta_description' => '',
                        'og_image' => '',
                        'og_image_alt' => '',
                        'noindex' => false,
                    ],
                ],
                'draft_data' => [],
            ];
            $article['draft_data'] = $article['data'];
        }

        $aid = (int) ($article['id'] ?? 0);
        $oldKey = '_ndt_old_article_' . ($isNew ? 0 : $aid);
        if (!empty($_SESSION[$oldKey]) && is_array($_SESSION[$oldKey])) {
            $oldPayload = $_SESSION[$oldKey];
            unset($_SESSION[$oldKey]);
            if (isset($oldPayload['slug'])) {
                $article['slug'] = (string) $oldPayload['slug'];
            }
            if (isset($oldPayload['status'])) {
                $article['status'] = (string) $oldPayload['status'];
            }
            if (is_array($oldPayload['data'] ?? null)) {
                $article['draft_data'] = array_merge($article['draft_data'] ?? [], $oldPayload['data']);
                $article['data'] = $article['draft_data'];
            }
        }

        $saveConfirmed = !empty($_SESSION['_ndt_save_confirmed']);
        unset($_SESSION['_ndt_save_confirmed']);

        echo $this->app->view->render('article-edit', [
            'pageTitle' => $isNew ? 'مقالهٔ جدید' : 'ویرایش مقاله: ' . (string) ($article['draft_data']['title'] ?? $article['title']),
            'activeNav' => 'articles',
            'bodyClass' => 'is-canvas-editor',
            'user' => $this->app->auth->currentUser(),
            'timezone' => $timezone,
            'isNew' => $isNew,
            'article' => $article,
            'saveConfirmed' => $saveConfirmed,
            'revisions' => $revisions,
            'categories' => $categories,
            'allProducts' => $allProducts,
            'allArticles' => $allArticles,
            'mediaItems' => $mediaItems,
            'mediaCaps' => $mediaCaps,
            'blockSchemas' => BlockRegistry::clientSchemas(),
            'previewToken' => $aid > 0 ? $this->previewToken($aid) : '',
            'extraStylesheets' => [
                $this->app->config->siteBaseUrlPath . '/src/chrome.css',
                $this->app->config->siteBaseUrlPath . '/src/articles.css',
            ],
            'extraScripts' => [
                'assets/js/inline-engine.js',
                'assets/js/editor.js',
            ],
        ]);
    }

    private function renderSignedPreview(int $articleId, string $token): void
    {
        if ($articleId <= 0 || !$this->verifyPreviewToken($articleId, $token)) {
            $this->app->router->renderError(403, 'توکن پیش‌نمایش منقضی یا نامعتبر است. لطفاً از داخل صفحهٔ فهرست یا ویرایش مقاله دوباره دکمهٔ «پیش‌نمایش» را بزنید.');
            return;
        }

        $article = $this->app->articles->findById($articleId);
        if (!$article) {
            $this->app->router->renderError(404, 'مقالهٔ درخواستی در پایگاه داده موجود نیست.');
            return;
        }

        $article['data'] = $article['draft_data'];
        $editUrl = Router::url($this->app->config, 'articles', ['action' => 'edit', 'id' => $articleId]);
        $allCatalogArticles = $this->app->articles->catalogItems(true);
        $catTitles = [];
        foreach ($this->app->articles->categories() as $cat) {
            $catTitles[(string) $cat['key']] = (string) ($cat['title_fa'] ?? $cat['key']);
        }
        $prodTitles = [];
        foreach ($this->app->products->all('product') as $prod) {
            $pSlug = (string) ($prod['slug'] ?? '');
            if ($pSlug !== '') {
                $prodTitles[$pSlug] = (string) ($prod['data']['title_fa'] ?? ($prod['title'] ?? $pSlug));
            }
        }
        $baseUrl = $this->app->generator->effectiveBaseUrl();
        $html = $this->app->generator->renderArticleHtml($article, $allCatalogArticles, $catTitles, $prodTitles, $baseUrl, true, $editUrl);

        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow');
        echo $html;
        exit;
    }

    private function renderRevisionDiffJson(int $articleId, int $revId): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $article = $this->app->articles->findById($articleId);
        $rev = $this->app->articles->revisionById($articleId, $revId);
        if (!$article || !$rev) {
            echo json_encode(['ok' => false, 'error' => 'نسخهٔ انتخاب‌شده یافت نشد.'], JSON_UNESCAPED_UNICODE) ?: '{"ok":false}';
            return;
        }

        $tz = (string) ($this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran');
        $revData = is_array($rev['data'] ?? null) ? $rev['data'] : [];
        $curData = is_array($article['draft_data'] ?? null) ? $article['draft_data'] : [];

        $revSummary = $this->flattenRevisionPreview($revData);
        $curSummary = $this->flattenRevisionPreview($curData);
        $diff = SafeWriter::computeDiff($revSummary, $curSummary);

        echo json_encode([
            'ok' => true,
            'revision' => [
                'id' => (int) $rev['id'],
                'version' => (int) $rev['version'],
                'author' => (string) ($rev['author_username'] ?? 'admin'),
                'note' => (string) ($rev['note'] ?? ''),
                'created_at' => JalaliDate::formatDateTime((string) ($rev['created_at'] ?? ''), $tz, true),
            ],
            'current_version' => (int) $article['version'],
            'diff' => $diff,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{"ok":false}';
    }

    private function renderSlugSuggestJson(string $title): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $slug = ArticleStore::transliterateSlug($title);
        echo json_encode([
            'ok' => $slug !== '',
            'slug' => $slug,
        ], JSON_UNESCAPED_UNICODE) ?: '{"ok":false}';
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function extractArticlePostPayload(array $post): array
    {
        $data = is_array($post['data'] ?? null) ? $post['data'] : [];
        $data['featured'] = !empty($data['featured']);
        $data['summary_custom'] = !empty($data['summary_custom']);
        $data['auto_number_h2'] = array_key_exists('auto_number_h2', $data)
            ? !empty($data['auto_number_h2'])
            : !empty($data['auto_number_sections']);

        // Normalize spec items if provided
        if (isset($data['spec_items']) && is_array($data['spec_items'])) {
            $specs = [];
            foreach ($data['spec_items'] as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $k = trim((string) ($row['label'] ?? ''));
                $v = trim((string) ($row['value'] ?? ''));
                if ($k !== '' || $v !== '') {
                    $specs[] = ['label' => $k, 'value' => $v];
                }
            }
            $data['spec_items'] = $specs;
        }

        // Decode structured blocks JSON submitted by block editor
        $blocksJson = (string) ($post['blocks_json'] ?? '');
        if ($blocksJson !== '') {
            $decoded = json_decode($blocksJson, true);
            if (is_array($decoded)) {
                $data['blocks'] = $decoded;
            }
        } elseif (!is_array($data['blocks'] ?? null)) {
            $data['blocks'] = [];
        }

        // Preserve any raw_locked blocks verbatim from existing DB draft if omitted or matched by id
        $id = isset($post['id']) && (int) $post['id'] > 0 ? (int) $post['id'] : null;
        if ($id !== null) {
            $existing = $this->app->articles->findById($id);
            if ($existing) {
                $existingLocked = [];
                foreach ((array) ($existing['draft_data']['blocks'] ?? []) as $eb) {
                    if (is_array($eb) && ($eb['type'] ?? '') === 'raw_locked' && !empty($eb['id'])) {
                        $existingLocked[(string) $eb['id']] = (string) ($eb['html'] ?? '');
                    }
                }
                if ($existingLocked !== [] && is_array($data['blocks'])) {
                    foreach ($data['blocks'] as &$blk) {
                        if (is_array($blk) && ($blk['type'] ?? '') === 'raw_locked' && !empty($blk['id'])) {
                            $bid = (string) $blk['id'];
                            if (isset($existingLocked[$bid])) {
                                $blk['html'] = $existingLocked[$bid];
                            }
                        }
                    }
                    unset($blk);
                }
            }
        }

        // Normalize SEO sub-array
        $seo = is_array($data['seo'] ?? null) ? $data['seo'] : [];
        $seo['noindex'] = !empty($seo['noindex']);
        $data['seo'] = $seo;

        // Normalize related slugs (max 3 unique)
        $relMode = (string) ($data['related_mode'] ?? 'auto');
        $data['related_mode'] = in_array($relMode, ['auto', 'manual'], true) ? $relMode : 'auto';
        $relSlugs = [];
        foreach ((array) ($data['related_slugs'] ?? []) as $rs) {
            $clean = trim((string) $rs);
            if ($clean !== '' && !in_array($clean, $relSlugs, true)) {
                $relSlugs[] = $clean;
                if (count($relSlugs) >= 3) {
                    break;
                }
            }
        }
        $data['related_slugs'] = $relSlugs;

        return [
            'slug' => (string) ($post['slug'] ?? ''),
            'status' => (string) ($post['status'] ?? ArticleStore::STATUS_DRAFT),
            'version' => (int) ($post['version'] ?? 1),
            'data' => $data,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function flattenRevisionPreview(array $data): string
    {
        $seo = is_array($data['seo'] ?? null) ? $data['seo'] : [];
        $lines = [
            'عنوان: ' . (string) ($data['title'] ?? ''),
            'تیتر Hero: ' . (string) ($data['hero_title_fa'] ?? ($data['hero_title'] ?? '')),
            'لید: ' . (string) ($data['lead'] ?? ''),
            'دسته‌بندی: ' . (string) ($data['category'] ?? ''),
            'محصول مرتبط: ' . (string) ($data['related_product_key'] ?? ''),
            'تصویر شاخص: ' . (string) ($data['cover_image'] ?? ''),
            'عنوان سئو: ' . (string) ($seo['meta_title'] ?? ($seo['title'] ?? '')),
            'توضیحات سئو: ' . (string) ($seo['meta_description'] ?? ($seo['description'] ?? '')),
            '--- بلوک‌های محتوا ---',
        ];
        foreach ((array) ($data['blocks'] ?? []) as $idx => $b) {
            if (!is_array($b)) {
                continue;
            }
            $type = (string) ($b['type'] ?? 'paragraph');
            $num = $idx + 1;
            $extracted = implode(' | ', BlockRegistry::extractText($b));
            if ($type === 'image') {
                $lines[] = "[{$num}:image] " . (string) ($b['src'] ?? '') . ' (' . (string) ($b['alt'] ?? '') . ')';
            } elseif ($type === 'gallery') {
                $srcs = array_map(static fn ($it): string => is_array($it) ? (string) ($it['src'] ?? '') : '', (array) ($b['items'] ?? []));
                $lines[] = "[{$num}:gallery] " . implode(', ', array_filter($srcs));
            } elseif ($extracted !== '') {
                $lines[] = "[{$num}:{$type}] {$extracted}";
            } else {
                $lines[] = "[{$num}:{$type}]";
            }
        }
        return implode("\n", $lines);
    }

    /**
     * @param array<string, mixed> $article
     * @return array<int, string>
     */
    private function collectArticleMediaFilenames(array $article): array
    {
        $d = is_array($article['data'] ?? null) ? $article['data'] : [];
        $files = [];
        foreach ([$d['cover_image'] ?? '', $d['seo']['og_image'] ?? ''] as $f) {
            $b = basename(trim((string) $f));
            if ($b !== '') {
                $files[] = $b;
            }
        }
        foreach ((array) ($d['blocks'] ?? []) as $blk) {
            if (!is_array($blk)) {
                continue;
            }
            if (($blk['type'] ?? '') === 'image' && !empty($blk['src'])) {
                $files[] = basename((string) $blk['src']);
            } elseif (($blk['type'] ?? '') === 'gallery') {
                foreach ((array) ($blk['items'] ?? []) as $git) {
                    if (is_array($git) && !empty($git['src'])) {
                        $files[] = basename((string) $git['src']);
                    }
                }
            }
        }
        return array_values(array_unique($files));
    }

    private function redirectToEdit(?int $id): never
    {
        if ($id !== null && $id > 0) {
            $this->app->router->redirect(Router::url($this->app->config, 'articles', ['action' => 'edit', 'id' => $id]));
        }
        $this->app->router->redirect(Router::url($this->app->config, 'articles', ['action' => 'new']));
    }
}
