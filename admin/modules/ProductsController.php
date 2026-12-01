<?php
declare(strict_types=1);

namespace NdtAdmin\Modules;

use NdtAdmin\Core\ArticleStore;
use NdtAdmin\Core\Bootstrap;
use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\Flash;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\ProductStore;
use NdtAdmin\Core\Router;

/**
 * Full Product Management & Unified Static Publishing Controller (Phase 2).
 */
final class ProductsController
{
    public function __construct(private readonly Bootstrap $app)
    {
    }

    public function index(): void
    {
        $this->app->products->ensureSeeded();
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if ($method === 'POST') {
            $action = trim((string) ($_POST['action'] ?? ($_GET['action'] ?? '')));
            $this->handlePost($action);
            return;
        }

        $action = trim((string) ($_GET['action'] ?? 'list'));
        match ($action) {
            'new'          => $this->renderEdit(null),
            'edit'         => $this->renderEdit((int) ($_GET['id'] ?? 0)),
            'preview'      => $this->renderSignedPreview((int) ($_GET['id'] ?? 0), (string) ($_GET['token'] ?? '')),
            'slug-suggest' => $this->renderSlugSuggestJson((string) ($_GET['title'] ?? '')),
            default        => $this->renderList(),
        };
    }

    public function previewToken(int $productId, int $ttlSeconds = 21600): string
    {
        $exp = time() + $ttlSeconds;
        $secret = $this->getOrCreatePreviewSecret();
        $sig = hash_hmac('sha256', "preview:{$productId}:{$exp}", $secret);
        return $exp . '.' . $sig;
    }

    private function verifyPreviewToken(int $productId, string $token): bool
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
        $expected = hash_hmac('sha256', "preview:{$productId}:{$exp}", $secret);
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
                $payload = $this->extractProductPostPayload($_POST);
                $publishAfter = ($action === 'save-and-publish');
                $isAjaxPublish = $publishAfter && !empty($_POST['ajax_publish']);
                $respondSavePublish = function (bool $ok, ?int $targetId, ?string $publishedUrl = null) use ($isAjaxPublish): never {
                    $redirectUrl = ($targetId !== null && $targetId > 0)
                        ? Router::url($this->app->config, 'products', ['action' => 'edit', 'id' => $targetId])
                        : Router::url($this->app->config, 'products', ['action' => 'new']);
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
                    $payload['status'] = ProductStore::STATUS_PUBLISHED;
                }

                $res = $this->app->products->saveProduct($payload, $uid, $uname, $id, false);
                if (!$res['ok']) {
                    $_SESSION['_ndt_old_product_' . ($id ?? 0)] = $payload;
                    Flash::add('error', implode(' | ', $res['errors'] ?? ['خطا در ذخیرهٔ محصول.']));
                    $respondSavePublish(false, $id);
                }
                $savedId = (int) $res['id'];
                unset($_SESSION['_ndt_old_product_' . ($id ?? 0)], $_SESSION['_ndt_old_product_' . $savedId]);
                $_SESSION['_ndt_save_confirmed'] = true;

                if ($publishAfter) {
                    $pub = $this->app->publisher->publish(['products'], ['__auto_overwrite' => '1'], $uid, $uname);
                    if (empty($pub['ok'])) {
                        Flash::add('warning', 'پیش‌نویس ذخیره شد اما انتشار عمومی با هشدار/توقف مواجه شد: ' . implode(' | ', (array) ($pub['errors'] ?? [])));
                        $respondSavePublish(false, $savedId);
                    }
                    Flash::add('success', 'محصول ذخیره و در کل سایت و نقشهٔ سایت با موفقیت منتشر شد.');
                    if (!empty($pub['warning'])) {
                        Flash::add('warning', (string) $pub['warning']);
                    }
                    $savedRow = $this->app->products->findById($savedId);
                    $savedSlug = trim((string) ($savedRow['slug'] ?? ($payload['slug'] ?? '')));
                    $liveTarget = $savedSlug !== '' ? ('products/' . $savedSlug . '.html') : 'products.html';
                    $respondSavePublish(true, $savedId, Router::publicPageUrl($this->app->config, $liveTarget));
                }

                Flash::add('success', 'پیش‌نویس محصول با موفقیت در پایگاه داده ذخیره شد. برای اعمال عمومی روی «انتشار آنی روی سایت» یا «ذخیره و انتشار» بزنید.');
                $this->redirectToEdit($savedId);
            }

            case 'preview-live': {
                $id = isset($_POST['id']) && (int) $_POST['id'] > 0 ? (int) $_POST['id'] : null;
                $payload = $this->extractProductPostPayload($_POST);
                $existing = $id !== null ? $this->app->products->findById($id) : null;
                $baseData = is_array($existing['data'] ?? null) ? $existing['data'] : [];
                $d = array_merge($baseData, $payload['data']);
                if (isset($baseData['rendering']) && is_array($baseData['rendering'])) {
                    $d['rendering'] = array_merge($baseData['rendering'], is_array($payload['data']['rendering'] ?? null) ? $payload['data']['rendering'] : []);
                }
                if (isset($baseData['en']) && is_array($baseData['en'])) {
                    $d['en'] = array_merge($baseData['en'], is_array($payload['data']['en'] ?? null) ? $payload['data']['en'] : []);
                }
                if (trim((string) ($d['title_fa'] ?? '')) === '') {
                    $d['title_fa'] = 'پیش‌نمایش محصول';
                }
                if (trim((string) ($d['hero_title_fa'] ?? '')) === '') {
                    $d['hero_title_fa'] = (string) $d['title_fa'];
                }
                $slug = trim((string) ($payload['slug'] ?? ''));
                if ($slug === '') {
                    $slug = trim((string) ($existing['slug'] ?? '')) ?: (ArticleStore::transliterateSlug((string) $d['title_fa']) ?: 'preview-product');
                }

                $previewProduct = array_merge($existing ?? [], [
                    'id' => $id ?? 0,
                    'slug' => $slug,
                    'status' => (string) ($payload['status'] ?? ProductStore::STATUS_DRAFT),
                    'title' => (string) $d['title_fa'],
                    'has_3d' => !empty($existing['has_3d']) || !empty($d['rendering']['has_3d']),
                    'data' => $d,
                    'draft_data' => $d,
                ]);

                $all = $this->app->products->all('product');
                $previewList = [];
                $seen = false;
                foreach ($all as $item) {
                    if ($id !== null && (int) $item['id'] === $id) {
                        $previewList[] = $previewProduct;
                        $seen = true;
                    } elseif (($item['status'] ?? '') === ProductStore::STATUS_PUBLISHED) {
                        $previewList[] = $item;
                    }
                }
                if (!$seen) {
                    $previewList[] = $previewProduct;
                }

                $baseUrl = $this->app->generator->effectiveBaseUrl();
                $editUrl = $id !== null
                    ? Router::url($this->app->config, 'products', ['action' => 'edit', 'id' => $id])
                    : Router::url($this->app->config, 'products', ['action' => 'new']);

                header('Content-Type: text/html; charset=utf-8');
                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
                header('Pragma: no-cache');
                header('X-Robots-Tag: noindex, nofollow');
                echo $this->app->generator->renderProductHtml($previewProduct, $previewList, $baseUrl, true, $editUrl);
                exit;
            }

            case 'autosave': {
                header('Content-Type: application/json; charset=utf-8');
                $id = isset($_POST['id']) && (int) $_POST['id'] > 0 ? (int) $_POST['id'] : null;
                if ($id === null) {
                    echo json_encode(['ok' => false, 'error' => 'برای ذخیرهٔ خودکار سرور ابتدا محصول را یک‌بار ذخیره کنید.'], JSON_UNESCAPED_UNICODE) ?: '{"ok":false}';
                    exit;
                }
                $payload = $this->extractProductPostPayload($_POST);
                $res = $this->app->products->saveProduct($payload, $uid, $uname, $id, false);
                $tz = (string) ($this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran');
                echo json_encode([
                    'ok' => $res['ok'],
                    'id' => $res['id'] ?? $id,
                    'version' => $res['version'] ?? null,
                    'saved_at' => JalaliDate::formatDateTime(time(), $tz, false),
                    'errors' => $res['errors'] ?? [],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{"ok":false}';
                exit;
            }

            case 'reorder': {
                $all = $this->app->products->all('product');
                $ordered = array_map(static fn ($p) => (int) $p['id'], $all);

                if (!empty($_POST['move_id']) && !empty($_POST['direction'])) {
                    $moveId = (int) $_POST['move_id'];
                    $dir = (string) $_POST['direction'];
                    $idx = array_search($moveId, $ordered, true);
                    if ($idx !== false) {
                        $swapIdx = $dir === 'up' ? $idx - 1 : $idx + 1;
                        if ($swapIdx >= 0 && $swapIdx < count($ordered)) {
                            [$ordered[$idx], $ordered[$swapIdx]] = [$ordered[$swapIdx], $ordered[$idx]];
                        }
                    }
                } elseif (!empty($_POST['order'])) {
                    $rawOrder = is_array($_POST['order']) ? $_POST['order'] : explode(',', (string) $_POST['order']);
                    $parsed = array_values(array_filter(array_map('intval', $rawOrder), static fn ($v) => $v > 0));
                    if ($parsed !== []) {
                        // Append any remaining IDs not sent defensively
                        foreach ($ordered as $existingId) {
                            if (!in_array($existingId, $parsed, true)) {
                                $parsed[] = $existingId;
                            }
                        }
                        $ordered = $parsed;
                    }
                }

                $this->app->products->reorder($ordered, $uid, $uname);
                if (!empty($_POST['ajax'])) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE) ?: '{"ok":true}';
                    exit;
                }
                Flash::add('success', 'ترتیب نمایش محصولات ذخیره شد (برای اعمال روی سایت عمومی، دکمهٔ «انتشار یکپارچه» را بزنید).');
                $this->app->router->redirect(Router::url($this->app->config, 'products'));
            }

            case 'duplicate': {
                $id = (int) ($_POST['id'] ?? 0);
                $dup = $this->app->products->duplicate($id, $uid, $uname);
                if ($dup['ok']) {
                    Flash::add('success', 'نسخهٔ کپی به‌عنوان پیش‌نویس ساخته شد.');
                    $this->redirectToEdit((int) $dup['id']);
                }
                Flash::add('error', (string) ($dup['error'] ?? 'تکثیر محصول ناموفق بود.'));
                $this->app->router->redirect(Router::url($this->app->config, 'products'));
            }

            case 'set-status': {
                $id = (int) ($_POST['id'] ?? 0);
                $status = (string) ($_POST['status'] ?? ProductStore::STATUS_DRAFT);
                if ($this->app->products->setStatus($id, $status, $uid, $uname)) {
                    $label = match ($status) {
                        ProductStore::STATUS_PUBLISHED => 'آمادهٔ انتشار',
                        ProductStore::STATUS_ARCHIVED => 'آرشیو شده (در انتشار بعدی از سایت حذف می‌شود)',
                        default => 'پیش‌نویس',
                    };
                    Flash::add('success', 'وضعیت محصول به «' . $label . '» تغییر یافت.');
                } else {
                    Flash::add('error', 'تغییر وضعیت ناموفق بود.');
                }
                $this->app->router->redirect(Router::url($this->app->config, 'products'));
            }

            case 'delete': {
                $id = (int) ($_POST['id'] ?? 0);
                $confirmTitle = trim((string) ($_POST['confirm_title'] ?? ''));
                $redirectTarget = trim((string) ($_POST['redirect_target'] ?? '/products'));
                $pruneImages = !empty($_POST['prune_orphans']);

                $product = $this->app->products->findById($id);
                if (!$product) {
                    Flash::add('error', 'محصول موردنظر یافت نشد.');
                    $this->app->router->redirect(Router::url($this->app->config, 'products'));
                }

                $expectedTitle = trim((string) ($product['data']['title_fa'] ?? $product['title']));
                if ($confirmTitle === '' || $confirmTitle !== $expectedTitle) {
                    Flash::add('error', 'عنوان واردشده دقیقاً با «' . $expectedTitle . '» مطابقت ندارد؛ حذف انجام نشد.');
                    $this->app->router->redirect(Router::url($this->app->config, 'products'));
                }

                if ($redirectTarget === '' || !str_starts_with($redirectTarget, '/')) {
                    $redirectTarget = '/products';
                }

                // Collect candidate images before removing product row
                $candidateFiles = $this->collectProductMediaFilenames($product);
                $this->app->products->permanentlyDelete($id, $redirectTarget, $uid, $uname);

                $prunedMsg = '';
                if ($pruneImages && $candidateFiles !== []) {
                    $remaining = $this->app->products->all('product');
                    $allArticles = $this->app->articles->all('article');
                    $pr = $this->app->media->pruneOrphans($candidateFiles, $remaining, $allArticles);
                    if ($pr['deleted'] > 0) {
                        $prunedMsg = ' و ' . JalaliDate::toPersianDigits($pr['deleted']) . ' تصویر بی‌استفاده پاکسازی شد';
                    }
                }

                Flash::add('success', 'محصول حذف و ریدایرکت ۳۰۱ ثبت شد' . $prunedMsg . '. برای اعمال روی سایت، دکمهٔ «انتشار روی سایت» را بزنید.');
                $this->app->router->redirect(Router::url($this->app->config, 'products'));
            }

            case 'media-upload': {
                $file = $_FILES['image'] ?? [];
                $alt = (string) ($_POST['alt'] ?? '');
                $slugHint = (string) ($_POST['slug_hint'] ?? '');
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
                $allArticles = $this->app->articles->all('article');
                $res = $this->app->media->deleteUnused($fn, $products, $allArticles);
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
                $scopeRaw = (string) ($_POST['scope'] ?? 'products');
                $scopes = $scopeRaw === 'all' ? \NdtAdmin\Core\Publisher::ALL_SCOPES : ['products'];
                $res = $this->app->publisher->publish($scopes, $conflictChoices, $uid, $uname);
                $ok = !empty($res['ok']);
                if ($ok) {
                    Flash::add(
                        'success',
                        'انتشار بخش محصولات با موفقیت انجام شد ('
                        . JalaliDate::toPersianDigits(count((array) ($res['written'] ?? []))) . ' فایل به‌روزرسانی شد).'
                    );
                    if (!empty($res['warning'])) {
                        Flash::add('warning', (string) $res['warning']);
                    }
                } else {
                    Flash::add('error', implode(' | ', (array) ($res['errors'] ?? ['خطا در انتشار محصولات.'])));
                }
                $redirectUrl = (($_POST['return_to'] ?? '') === 'list')
                    ? Router::url($this->app->config, 'products')
                    : Router::url($this->app->config, 'publish', ['scopes' => ['products']]);
                if ($isAjaxPublish) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode([
                        'ok' => $ok,
                        'published_url' => $ok ? Router::publicPageUrl($this->app->config, 'products.html') : null,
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
                $this->app->router->redirect(Router::url($this->app->config, 'publish', ['scopes' => ['products']]));
            }

            default:
                Flash::add('error', 'عملیات درخواستی معتبر نیست.');
                $this->app->router->redirect(Router::url($this->app->config, 'products'));
        }
    }

    private function renderList(): void
    {
        $tab = trim((string) ($_GET['tab'] ?? 'list'));
        if ($tab === 'media') {
            $this->app->router->redirect(Router::url($this->app->config, 'media'));
        }
        if ($tab === 'publish') {
            $this->app->router->redirect(Router::url($this->app->config, 'publish', ['scopes' => ['products']]));
        }

        $products = $this->app->products->all('product');
        $allArticles = $this->app->articles->all('article');
        $categories = $this->app->products->categories();
        $mediaItems = $this->app->media->allWithUsage($products, $allArticles);
        $mediaCaps = $this->app->media->capabilities();
        $preview = $this->app->generator->preview();
        $history = $this->app->generator->listPublishHistory(30);
        $redirects = $this->app->products->redirects();
        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';

        $previewTokens = [];
        $referencingArticlesMap = [];
        foreach ($products as $p) {
            $pid = (int) $p['id'];
            $slug = (string) $p['slug'];
            $previewTokens[$pid] = $this->previewToken($pid);
            $referencingArticlesMap[$slug] = $this->app->articles->findReferencingArticles($slug);
        }

        echo $this->app->view->render('products', [
            'pageTitle' => 'مدیریت محصولات و انتشار یکپارچه',
            'activeNav' => 'products',
            'user' => $this->app->auth->currentUser(),
            'timezone' => $timezone,
            'activeTab' => $tab,
            'products' => $products,
            'categories' => $categories,
            'mediaItems' => $mediaItems,
            'mediaCaps' => $mediaCaps,
            'previewPlan' => $preview,
            'publishHistory' => $history,
            'redirects' => $redirects,
            'previewTokens' => $previewTokens,
            'referencingArticlesMap' => $referencingArticlesMap,
            'pendingCount' => $this->app->products->countPendingChanges(),
        ]);
    }

    private function renderEdit(?int $productId): void
    {
        $isNew = ($productId === null || $productId <= 0);
        $product = $isNew ? null : $this->app->products->findById($productId);

        if (!$isNew && $product === null) {
            Flash::add('error', 'محصول موردنظر یافت نشد.');
            $this->app->router->redirect(Router::url($this->app->config, 'products'));
        }

        $allProducts = $this->app->products->all('product');
        $allArticles = $this->app->articles->all('article');
        $categories = $this->app->products->categories();
        $mediaItems = $this->app->media->allWithUsage($allProducts, $allArticles);
        $mediaCaps = $this->app->media->capabilities();

        if ($product === null) {
            $product = [
                'id' => 0,
                'slug' => '',
                'status' => ProductStore::STATUS_DRAFT,
                'version' => 1,
                'has_3d' => false,
                'published_at' => null,
                'data' => [
                    'slug' => '',
                    'title_fa' => '',
                    'hero_title_fa' => '',
                    'kicker_fa' => '',
                    'lead_fa' => '',
                    'short_intro_title_fa' => 'معرفی کوتاه محصول',
                    'short_intro_fa' => '',
                    'layout_variant' => 'specs',
                    'hero_primary_cta_label' => 'درخواست مشاوره و قیمت',
                    'hero_secondary_cta_label' => 'بازگشت به لیست محصولات',
                    'hero_secondary_cta_href' => '../products',
                    'home_summary_fa' => '',
                    'catalog_use_fa' => '',
                    'catalog_meta_label_fa' => '',
                    'catalog_categories' => ['vehicle'],
                    'catalog_features' => ['', ''],
                    'products_js_summary' => '',
                    'prose_kicker_fa' => 'معرفی و کاربردها',
                    'prose_heading_fa' => 'شرح کامل *محصول*',
                    'prose_blocks' => [
                        ['title' => 'تنوع مدل‌ها و کاربرد', 'text' => ''],
                        ['title' => 'ساختار فنی و ایمنی', 'text' => ''],
                    ],
                    'specs_kicker_fa' => 'مشخصات فنی',
                    'specs_heading_fa' => 'پارامترها و *مشخصات پایه*',
                    'specs' => [
                        ['label' => '', 'value' => ''],
                    ],
                    'scope_kicker_fa' => 'دامنهٔ خدمات',
                    'scope_heading_fa' => 'خدمات ما برای *این محصول*',
                    'scope_items' => [
                        ['title' => 'طراحی و نصب', 'text' => ''],
                        ['title' => 'تعمیر و عیب‌یابی', 'text' => ''],
                        ['title' => 'سرویس دوره‌ای', 'text' => ''],
                    ],
                    'faq_kicker_fa' => 'پرسش‌های پرتکرار',
                    'faq_heading_fa' => 'سوالات متداول *خریداران*',
                    'faqs' => [
                        ['question' => '', 'answer' => ''],
                        ['question' => '', 'answer' => ''],
                        ['question' => '', 'answer' => ''],
                    ],
                    'related_title' => 'سایر محصولات نوین درب تهران',
                    'related_mode' => 'all_others',
                    'related_slugs' => [],
                    'related_notes' => [],
                    'cover_image' => '',
                    'cover_alt' => '',
                    'chrome_nav_img' => '',
                    'images_fa' => [],
                    'seo' => [
                        'meta_title' => '',
                        'meta_description' => '',
                        'og_title' => '',
                        'og_description' => '',
                        'twitter_title' => '',
                        'twitter_description' => '',
                        'og_image' => '',
                        'og_image_alt' => '',
                        'service_type' => '',
                        'service_description' => '',
                        'jsonld_list_desc' => '',
                        'home_jsonld_desc' => '',
                    ],
                    'en' => [
                        'enabled' => false,
                        'title' => '',
                        'chrome_title' => '',
                        'home_summary' => '',
                        'specs' => [],
                        'overview' => '',
                        'detail_specs' => [],
                        'applications' => [],
                        'scope' => [],
                        'jsonld_description' => '',
                        'images' => [],
                    ],
                    'rendering' => [
                        'has_3d' => false,
                    ],
                ],
            ];
        }

        if (!is_array($product['data'] ?? null)) {
            $product['data'] = [];
        }

        $oldKey = '_ndt_old_product_' . ($isNew ? 0 : (int) $product['id']);
        if (!empty($_SESSION[$oldKey]) && is_array($_SESSION[$oldKey])) {
            $oldPayload = $_SESSION[$oldKey];
            unset($_SESSION[$oldKey]);
            if (isset($oldPayload['slug']) && ($isNew || empty($product['published_at']))) {
                $product['slug'] = (string) $oldPayload['slug'];
            }
            if (isset($oldPayload['status'])) {
                $product['status'] = (string) $oldPayload['status'];
            }
            if (is_array($oldPayload['data'] ?? null)) {
                $product['data'] = array_merge($product['data'], $oldPayload['data']);
            }
        }

        $saveConfirmed = !empty($_SESSION['_ndt_save_confirmed']);
        unset($_SESSION['_ndt_save_confirmed']);

        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';
        $editTitle = (string) (($product['data']['title_fa'] ?? '') !== '' ? $product['data']['title_fa'] : ($product['title'] ?? $product['slug']));

        $siteBase = rtrim($this->app->config->siteBaseUrlPath, '/');
        echo $this->app->view->render('product-edit', [
            'pageTitle' => $isNew ? 'افزودن محصول جدید' : ('ویرایش: ' . $editTitle),
            'activeNav' => 'products',
            'bodyClass' => 'is-canvas-editor',
            'user' => $this->app->auth->currentUser(),
            'timezone' => $timezone,
            'isNew' => $isNew,
            'product' => $product,
            'saveConfirmed' => $saveConfirmed,
            'allProducts' => $allProducts,
            'categories' => $categories,
            'mediaItems' => $mediaItems,
            'mediaCaps' => $mediaCaps,
            'previewToken' => $isNew ? '' : $this->previewToken((int) $product['id']),
            'csrfToken' => Csrf::token(),
            'extraStylesheets' => [$siteBase . '/src/chrome.css', $siteBase . '/src/products.css'],
            'extraScripts' => ['assets/js/inline-engine.js', 'assets/js/product-editor.js'],
        ]);
    }

    private function renderSignedPreview(int $id, string $token): void
    {
        $product = $this->app->products->findById($id);
        if (!$product || !$this->verifyPreviewToken($id, $token)) {
            $this->app->router->renderError(403, 'توکن پیش‌نمایش امضاشده معتبر نیست یا منقضی شده است.');
            return;
        }

        // Force using draft_data and ensure preview includes this product even if still in draft
        $product['data'] = $product['draft_data'];
        $all = $this->app->products->all('product');
        $previewList = [];
        $seen = false;
        foreach ($all as $item) {
            if ((int) $item['id'] === $id) {
                $previewList[] = $product;
                $seen = true;
            } elseif ($item['status'] === ProductStore::STATUS_PUBLISHED) {
                $previewList[] = $item;
            }
        }
        if (!$seen) {
            $previewList[] = $product;
        }

        $baseUrl = $this->app->generator->effectiveBaseUrl();
        $editUrl = Router::url($this->app->config, 'products', ['action' => 'edit', 'id' => $id]);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow');
        echo $this->app->generator->renderProductHtml($product, $previewList, $baseUrl, true, $editUrl);
        exit;
    }

    /**
     * Normalize nested POST arrays from product-edit.php form cleanly.
     *
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function extractProductPostPayload(array $post): array
    {
        $data = is_array($post['data'] ?? null) ? $post['data'] : [];

        $rekeyPairs = static function (mixed $raw, string $k1, string $k2): array {
            if (!is_array($raw)) {
                return [];
            }
            $out = [];
            foreach ($raw as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $v1 = trim((string) ($item[$k1] ?? ''));
                $v2 = trim((string) ($item[$k2] ?? ''));
                if ($v1 !== '' || $v2 !== '') {
                    $out[] = [$k1 => $v1, $k2 => $v2];
                }
            }
            return $out;
        };

        $rekeyImages = static function (mixed $raw): array {
            if (!is_array($raw)) {
                return [];
            }
            $out = [];
            foreach ($raw as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $src = basename(trim((string) ($item['src'] ?? '')));
                if ($src === '') {
                    continue;
                }
                $out[] = [
                    'src' => $src,
                    'title' => trim((string) ($item['title'] ?? '')),
                    'alt' => trim((string) ($item['alt'] ?? '')),
                ];
            }
            return $out;
        };

        $rekeyEnPairs = static function (mixed $raw): array {
            if (!is_array($raw)) {
                return [];
            }
            $out = [];
            foreach ($raw as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $k = trim((string) ($item['label'] ?? ($item[0] ?? '')));
                $v = trim((string) ($item['value'] ?? ($item[1] ?? '')));
                if ($k !== '' || $v !== '') {
                    $out[] = [$k, $v];
                }
            }
            return $out;
        };

        $data['suitable_spaces'] = $rekeyPairs($data['suitable_spaces'] ?? [], 'title', 'text');
        $data['prose_blocks'] = $rekeyPairs($data['prose_blocks'] ?? [], 'title', 'text');
        $data['specs'] = $rekeyPairs($data['specs'] ?? [], 'label', 'value');
        $data['scope_items'] = $rekeyPairs($data['scope_items'] ?? [], 'title', 'text');
        $data['faqs'] = $rekeyPairs($data['faqs'] ?? [], 'question', 'answer');
        $data['images_fa'] = $rekeyImages($data['images_fa'] ?? []);

        $data['catalog_features'] = array_values(array_filter(array_map(
            static fn ($v) => trim((string) $v),
            (array) ($data['catalog_features'] ?? [])
        ), static fn ($v) => $v !== ''));

        $data['card_summary_custom'] = !empty($data['card_summary_custom']);

        $en = is_array($data['en'] ?? null) ? $data['en'] : [];
        $en['enabled'] = !empty($en['enabled']);
        $en['specs'] = $rekeyEnPairs($en['specs'] ?? []);
        $en['detail_specs'] = $rekeyEnPairs($en['detail_specs'] ?? []);
        $en['images'] = $rekeyImages($en['images'] ?? []);

        $appsRaw = isset($en['applications_text'])
            ? preg_split('/\r?\n/', (string) $en['applications_text'])
            : (array) ($en['applications'] ?? []);
        $en['applications'] = array_values(array_filter(array_map(
            static fn ($v) => trim((string) $v),
            is_array($appsRaw) ? $appsRaw : []
        ), static fn ($v) => $v !== ''));

        $scopeRaw = isset($en['scope_text'])
            ? preg_split('/\r?\n/', (string) $en['scope_text'])
            : (array) ($en['scope'] ?? []);
        $en['scope'] = array_values(array_filter(array_map(
            static fn ($v) => trim((string) $v),
            is_array($scopeRaw) ? $scopeRaw : []
        ), static fn ($v) => $v !== ''));
        $data['en'] = $en;

        return [
            'slug' => (string) ($post['slug'] ?? ''),
            'status' => (string) ($post['status'] ?? ProductStore::STATUS_DRAFT),
            'version' => (int) ($post['version'] ?? 1),
            'data' => $data,
        ];
    }

    private function renderSlugSuggestJson(string $title): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $slug = ArticleStore::transliterateSlug($title);
        echo json_encode([
            'ok' => $slug !== '',
            'slug' => $slug,
        ], JSON_UNESCAPED_UNICODE) ?: '{"ok":false}';
        exit;
    }

    /**
     * @param array<string, mixed> $product
     * @return array<int, string>
     */
    private function collectProductMediaFilenames(array $product): array
    {
        $d = is_array($product['data'] ?? null) ? $product['data'] : [];
        $files = [];
        foreach ([$d['cover_image'] ?? '', $d['chrome_nav_img'] ?? '', $d['seo']['og_image'] ?? ''] as $f) {
            $b = basename(trim((string) $f));
            if ($b !== '') {
                $files[] = $b;
            }
        }
        foreach ((array) ($d['images_fa'] ?? []) as $img) {
            if (!empty($img['src'])) {
                $files[] = basename((string) $img['src']);
            }
        }
        foreach ((array) ($d['en']['images'] ?? []) as $img) {
            if (!empty($img['src'])) {
                $files[] = basename((string) $img['src']);
            }
        }
        return array_values(array_unique($files));
    }

    private function redirectToEdit(?int $id): never
    {
        if ($id !== null && $id > 0) {
            $this->app->router->redirect(Router::url($this->app->config, 'products', ['action' => 'edit', 'id' => $id]));
        }
        $this->app->router->redirect(Router::url($this->app->config, 'products', ['action' => 'new']));
    }
}
