<?php
declare(strict_types=1);

namespace NdtAdmin\Modules;

use NdtAdmin\Core\Bootstrap;
use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\Flash;
use NdtAdmin\Core\GlobalContent;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Publisher;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\SafeWriter;
use NdtAdmin\Core\Validator;

/**
 * Global Page Text Editor, Business Profile/Chrome Manager, Safe Sibling Structure Editor (A5),
 * and Per-Page Diff/Publish/Rollback Controller (Phase 4: Layers A4–A6).
 */
final class ContentController
{
    public function __construct(private readonly Bootstrap $app)
    {
    }

    public function index(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'POST') {
            $action = trim((string) ($_POST['action'] ?? ($_GET['action'] ?? '')));
            $this->handleContentPost($action);
            return;
        }

        $action = trim((string) ($_GET['action'] ?? ''));
        if ($action === 'preview_iframe') {
            $page = $this->sanitizeEditablePage((string) ($_GET['page'] ?? ''));
            $this->renderPreviewIframe($page);
            return;
        }

        $page = trim((string) ($_GET['page'] ?? ''));
        if ($page !== '') {
            $valid = $this->sanitizeEditablePage($page);
            if ($valid === null) {
                Flash::add('error', 'صفحه یا فایل انتخاب‌شده در فهرست ویرایشگر صفحات قرار ندارد.');
                $this->app->router->redirect(Router::url($this->app->config, 'content'));
            }
            $this->renderPageEditor($valid);
            return;
        }

        $tab = trim((string) ($_GET['tab'] ?? 'overview'));
        if (!in_array($tab, ['overview', 'search', 'history'], true)) {
            $tab = 'overview';
        }
        $this->renderOverview($tab);
    }

    public function globalProfile(): void
    {
        $this->app->globalContent->ensureSeeded();
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'POST') {
            $action = trim((string) ($_POST['action'] ?? ''));
            $this->handleGlobalPost($action);
            return;
        }

        $tab = trim((string) ($_GET['tab'] ?? 'profile'));
        if (!in_array($tab, ['profile', 'nav', 'chrome', 'sync'], true)) {
            $tab = 'profile';
        }

        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';
        $allProducts = $this->app->products->all('product');
        $allArticles = $this->app->articles->all('article');

        echo $this->app->view->render('global', [
            'pageTitle' => 'پروفایل کسب‌وکار، ناوبری و هدر/فوتر',
            'activeNav' => 'global',
            'activeTab' => $tab,
            'user' => $this->app->auth->currentUser(),
            'timezone' => $timezone,
            'profile' => $this->app->globalContent->getBusinessProfile(),
            'navFa' => $this->app->globalContent->getNav('fa'),
            'navEn' => $this->app->globalContent->getNav('en'),
            'chromeFa' => $this->app->globalContent->getChrome('fa'),
            'chromeEn' => $this->app->globalContent->getChrome('en'),
            'syncFiles' => $this->app->globalContent->buildSyncFiles(),
            'hasPending' => $this->app->globalContent->hasPendingChanges(),
            'mediaItems' => $this->app->media->allWithUsage($allProducts, $allArticles),
            'csrfToken' => Csrf::token(),
            'extraScripts' => ['assets/js/inline-engine.js', 'assets/js/content-editor.js'],
        ]);
    }

    // =========================================================================
    // Content Overview, Editor & Iframe Preview
    // =========================================================================

    private function renderOverview(string $tab): void
    {
        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';
        $cards = $this->app->textSlots->listFilesSummary();
        $markerAudit = $this->app->textSlots->auditMarkers();
        $brokenMarkers = array_values(array_filter($markerAudit, static fn (array $m): bool => empty($m['ok'])));

        $searchQuery = trim((string) ($_GET['q'] ?? ''));
        $searchFile = trim((string) ($_GET['file'] ?? ''));
        $caseSensitive = !empty($_GET['case']);
        $searchResults = ($tab === 'search' && $searchQuery !== '')
            ? $this->app->textSlots->searchAcrossSite($searchQuery, $caseSensitive, $searchFile !== '' ? $searchFile : null)
            : [];

        $history = $this->listContentPublishHistory(25);
        $editableTargets = $this->app->textSlots->discoverEditableTargets(false);

        echo $this->app->view->render('content', [
            'pageTitle' => 'ویرایشگر سراسری محتوای صفحات',
            'activeNav' => 'content',
            'mode' => 'overview',
            'activeTab' => $tab,
            'user' => $this->app->auth->currentUser(),
            'timezone' => $timezone,
            'cards' => $cards,
            'brokenMarkers' => $brokenMarkers,
            'editableTargets' => $editableTargets,
            'searchQuery' => $searchQuery,
            'searchFile' => $searchFile,
            'caseSensitive' => $caseSensitive,
            'searchResults' => $searchResults,
            'publishHistory' => $history,
            'csrfToken' => Csrf::token(),
            'extraScripts' => ['assets/js/inline-engine.js', 'assets/js/content-editor.js'],
        ]);
    }

    private function renderPageEditor(string $relPath): void
    {
        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';
        $subTab = trim((string) ($_GET['tab'] ?? 'slots'));
        if (!in_array($subTab, ['slots', 'seo', 'structure', 'diff'], true)) {
            $subTab = 'slots';
        }

        $scan = $this->app->textSlots->loadFileWithDrafts($relPath);
        $pageMeta = $this->app->textSlots->getPageMeta($relPath);
        $groups = $this->app->textSlots->listRepeatableGroups($relPath);
        $buildPreview = $this->app->textSlots->buildUpdatedContent($relPath, true, [$this->app->publisher, 'resolveTokens']);
        $diffLines = !empty($buildPreview['has_changes'])
            ? SafeWriter::computeDiff($buildPreview['original'], $buildPreview['updated'])
            : [];
        $roundTrip = $this->app->textSlots->verifyNoOpRoundTrip($relPath);
        $editableTargets = $this->app->textSlots->discoverEditableTargets(false);

        $allProducts = $this->app->products->all('product');
        $allArticles = $this->app->articles->all('article');
        $mediaItems = $this->app->media->allWithUsage($allProducts, $allArticles);
        $history = $this->listContentPublishHistory(15);

        $isDetailLocked = str_starts_with($relPath, 'products/') || str_starts_with($relPath, 'articles/');
        $isHtml = str_ends_with($relPath, '.html');

        echo $this->app->view->render('content', [
            'pageTitle' => 'ویرایش محتوا: ' . $relPath,
            'activeNav' => 'content',
            'mode' => 'editor',
            'activeTab' => $subTab,
            'user' => $this->app->auth->currentUser(),
            'timezone' => $timezone,
            'pagePath' => $relPath,
            'isHtml' => $isHtml,
            'isDetailLocked' => $isDetailLocked,
            'scan' => $scan,
            'pageMeta' => $pageMeta,
            'repeatableGroups' => $groups,
            'buildPreview' => $buildPreview,
            'diffLines' => $diffLines,
            'roundTrip' => $roundTrip,
            'editableTargets' => $editableTargets,
            'mediaItems' => $mediaItems,
            'publishHistory' => $history,
            'supportedTokens' => $this->app->publisher->supportedTokens(),
            'baseUrl' => $this->app->generator->effectiveBaseUrl(),
            'csrfToken' => Csrf::token(),
            'extraScripts' => ['assets/js/inline-engine.js', 'assets/js/content-editor.js'],
        ]);
    }

    /**
     * Render sanitized HTML preview for the <iframe> inside the Page Editor.
     * Neutralizes sp-hold preloader & strips inline <script>/<style> so strict CSP works cleanly.
     */
    private function renderPreviewIframe(?string $relPath): void
    {
        if ($relPath === null || !str_ends_with($relPath, '.html')) {
            http_response_code(404);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><body><p>پیش‌نمایش فقط برای صفحات HTML در دسترس است.</p></body></html>';
            exit;
        }

        $built = $this->app->textSlots->buildUpdatedContent($relPath, true, [$this->app->publisher, 'resolveTokens']);
        $html = (string) $built['updated'];

        if ($this->app->textSlots->isStarterStubHtml($html)) {
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><link rel="stylesheet" href="'
                . htmlspecialchars($this->app->config->adminBaseUrl, ENT_QUOTES, 'UTF-8')
                . '/assets/css/admin.css"></head><body><div class="card-body"><h2>نسخهٔ پایهٔ Vite در محیط توسعه</h2><p class="text-muted">فایل index.html در محیط استاب Vite قرار دارد. روی هاست cPanel پیش‌نمایش کامل صفحهٔ اصلی به‌صورت زنده نمایش داده می‌شود.</p></div></body></html>';
            exit;
        }

        // Remove splash preloader hold class & splash module/inline scripts + inline <style> for strict CSP
        $html = preg_replace('/(<html\b[^>]*\bclass="[^"]*)\bsp-hold\b([^"]*")/i', '$1$2', $html) ?? $html;
        $html = preg_replace('/<style\b[^>]*>.*?<\/style>/is', '', $html) ?? $html;
        $html = preg_replace('/<script\b[^>]*src="[^"]*splash\.js[^"]*"[^>]*><\/script>/is', '', $html) ?? $html;
        $html = preg_replace('/<script(?![^>]*\bsrc=)[^>]*>.*?<\/script>/is', '', $html) ?? $html;

        $siteBase = rtrim($this->app->config->siteBaseUrlPath, '/');
        $baseHref = $siteBase . ($relPath === 'en/index.html' ? '/en/' : '/');
        if ($baseHref === '//') {
            $baseHref = '/';
        }
        $baseTag = "\n  <base href=\"" . htmlspecialchars($baseHref, ENT_QUOTES, 'UTF-8') . '">';
        $html = preg_replace('/<head\b[^>]*>/i', '$0' . $baseTag, $html, 1) ?? $html;

        header('Content-Type: text/html; charset=utf-8');
        echo $html;
        exit;
    }

    // =========================================================================
    // POST Handlers (Content Slots, Search & Replace, A5 Structure, A6 Publish)
    // =========================================================================

    private function handleContentPost(string $action): void
    {
        $user = $this->app->auth->currentUser();
        $uid = (int) ($user['id'] ?? 0);
        $uname = (string) ($user['username'] ?? 'admin');
        $isAjax = !empty($_POST['ajax']);

        switch ($action) {
            case '':
            case 'save_slots':
            case 'autosave_slots': {
                $page = $this->sanitizeEditablePage((string) ($_POST['page'] ?? ''));
                if ($page === null) {
                    $this->respondError($isAjax, 'فایل هدف معتبر نیست.', 'content');
                }
                $rawSlots = is_array($_POST['slots'] ?? null) ? $_POST['slots'] : [];
                $rawTokens = is_array($_POST['tokens'] ?? null) ? $_POST['tokens'] : [];

                $items = [];
                foreach ($rawSlots as $slotId => $val) {
                    $items[] = [
                        'slot_id' => (string) $slotId,
                        'value' => (string) $val,
                        'token_value' => isset($rawTokens[$slotId]) ? (string) $rawTokens[$slotId] : null,
                    ];
                }

                $status = $action === 'autosave_slots' ? 'draft' : 'pending';
                $res = $this->app->textSlots->saveDraftEdits($page, $items, $uid, $uname, $status);

                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    $tz = (string) ($this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran');
                    echo json_encode([
                        'ok' => $res['ok'],
                        'saved' => $res['saved'],
                        'reverted' => $res['reverted'],
                        'saved_at' => JalaliDate::formatDateTime(time(), $tz, false),
                        'errors' => $res['errors'],
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{"ok":false}';
                    exit;
                }

                if ($res['ok']) {
                    $this->app->audit->record($uid ?: null, $uname, 'content_slots_saved', 'page_content', $page, [
                        'saved' => $res['saved'],
                        'reverted' => $res['reverted'],
                    ]);
                    Flash::add(
                        'success',
                        'پیش‌نویس تغییرات ذخیره شد ('
                        . JalaliDate::toPersianDigits((int) $res['saved']) . ' تغییر، '
                        . JalaliDate::toPersianDigits((int) $res['reverted']) . ' بازگردانی).'
                    );
                } else {
                    Flash::add('error', implode(' | ', $res['errors']));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'content', ['page' => $page]));
            }

            case 'save_page_meta': {
                $page = $this->sanitizeEditablePage((string) ($_POST['page'] ?? ''));
                if ($page === null || !str_ends_with($page, '.html')) {
                    if ($isAjax) {
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode(['ok' => false, 'error' => 'فایل HTML معتبر نیست.'], JSON_UNESCAPED_UNICODE) ?: '{"ok":false}';
                        exit;
                    }
                    Flash::add('error', 'فایل HTML معتبر نیست.');
                    $this->app->router->redirect(Router::url($this->app->config, 'content'));
                }
                $meta = is_array($_POST['meta'] ?? null) ? $_POST['meta'] : [];
                foreach ($meta as $k => $v) {
                    $str = (string) $v;
                    if (preg_match('/<[a-zA-Z!\/?][^>]*>/', $str)) {
                        $errMsg = "کد HTML خام در فیلد {$k} مجاز نیست.";
                        if ($isAjax) {
                            header('Content-Type: application/json; charset=utf-8');
                            echo json_encode(['ok' => false, 'error' => $errMsg], JSON_UNESCAPED_UNICODE) ?: '{"ok":false}';
                            exit;
                        }
                        Flash::add('error', $errMsg);
                        $this->app->router->redirect(Router::url($this->app->config, 'content', ['page' => $page, 'tab' => 'seo']));
                    }
                }
                $this->app->textSlots->savePageMeta($page, array_map(static fn ($v) => (string) $v, $meta));
                $this->app->audit->record($uid ?: null, $uname, 'page_meta_saved', 'page_meta', $page, []);
                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE) ?: '{"ok":true}';
                    exit;
                }
                Flash::add('success', 'متادیتای سئو و شبکه‌های اجتماعی صفحه ذخیره شد (برای اعمال روی فایل، «انتشار این صفحه» را بزنید).');
                $this->app->router->redirect(Router::url($this->app->config, 'content', ['page' => $page, 'tab' => 'seo']));
            }

            case 'revert_slot': {
                $page = $this->sanitizeEditablePage((string) ($_POST['page'] ?? ''));
                $slotId = (string) ($_POST['slot_id'] ?? '');
                if ($page === null || $slotId === '') {
                    $this->respondError($isAjax, 'اسلات یا صفحه معتبر نیست.', 'content');
                }
                $scan = $this->app->textSlots->scanFile($page);
                $origVal = null;
                foreach ($scan['slots'] as $s) {
                    if ($s['slot_id'] === $slotId) {
                        $origVal = (string) $s['value'];
                        break;
                    }
                }
                if ($origVal === null) {
                    $this->respondError($isAjax, 'اسلات مورد نظر یافت نشد.', 'content');
                }
                $res = $this->app->textSlots->saveDraftEdits($page, [['slot_id' => $slotId, 'value' => $origVal]], $uid, $uname);
                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => $res['ok'], 'original' => $origVal], JSON_UNESCAPED_UNICODE) ?: '{"ok":false}';
                    exit;
                }
                Flash::add('success', 'مقدار اسلات به متن فعلی روی دیسک بازگردانده شد.');
                $this->app->router->redirect(Router::url($this->app->config, 'content', ['page' => $page]));
            }

            case 'search_replace': {
                $find = (string) ($_POST['find'] ?? '');
                $replace = (string) ($_POST['replace'] ?? '');
                $caseSensitive = !empty($_POST['case']);
                $selected = is_array($_POST['selected'] ?? null) ? $_POST['selected'] : [];
                $fileFilter = trim((string) ($_POST['file_filter'] ?? ''));

                if (trim($find) === '' || $selected === []) {
                    Flash::add('error', 'عبارت جستجو و حداقل یک مورد برای جایگزینی الزامی است.');
                    $this->app->router->redirect(Router::url($this->app->config, 'content', ['tab' => 'search']));
                }
                if (preg_match('/<[a-zA-Z!\/?][^>]*>/', $replace)) {
                    Flash::add('error', 'کد HTML خام در متن جایگزین مجاز نیست.');
                    $this->app->router->redirect(Router::url($this->app->config, 'content', ['tab' => 'search', 'q' => $find]));
                }

                // Group selected entries `[page_path|slot_id]` by page_path
                $byPage = [];
                foreach ($selected as $compound) {
                    if (!is_string($compound) || !str_contains($compound, '|')) {
                        continue;
                    }
                    [$pPath, $slotId] = explode('|', $compound, 2);
                    $validPage = $this->sanitizeEditablePage($pPath);
                    if ($validPage !== null && $slotId !== '') {
                        $byPage[$validPage][] = $slotId;
                    }
                }

                $totalUpdated = 0;
                $errors = [];
                foreach ($byPage as $pPath => $slotIds) {
                    $loaded = $this->app->textSlots->loadFileWithDrafts($pPath);
                    $slotMap = [];
                    foreach ($loaded['slots'] as $s) {
                        $slotMap[(string) $s['slot_id']] = $s;
                    }
                    $items = [];
                    foreach ($slotIds as $sid) {
                        if (!isset($slotMap[$sid]) || !empty($slotMap[$sid]['readonly'])) {
                            continue;
                        }
                        $curVal = (string) ($slotMap[$sid]['draft_value'] ?? $slotMap[$sid]['value']);
                        $newVal = $caseSensitive
                            ? str_replace($find, $replace, $curVal)
                            : str_ireplace($find, $replace, $curVal);
                        if ($newVal !== $curVal) {
                            $items[] = ['slot_id' => $sid, 'value' => $newVal];
                        }
                    }
                    if ($items !== []) {
                        $res = $this->app->textSlots->saveDraftEdits($pPath, $items, $uid, $uname, 'pending');
                        if ($res['ok']) {
                            $totalUpdated += (int) $res['saved'];
                        } else {
                            $errors = array_merge($errors, $res['errors']);
                        }
                    }
                }

                if ($errors !== []) {
                    Flash::add('error', implode(' | ', $errors));
                } else {
                    $this->app->audit->record($uid ?: null, $uname, 'content_search_replace', 'page_content', 'batch', [
                        'updated_slots' => $totalUpdated,
                        'pages' => array_keys($byPage),
                    ]);
                    Flash::add('success', JalaliDate::toPersianDigits($totalUpdated) . ' اسلات در پیش‌نویس جایگزین شد. برای انتشار به صفحهٔ هر فایل یا «انتشار یکپارچه» بروید.');
                }
                $this->app->router->redirect(Router::url($this->app->config, 'content', [
                    'tab' => 'search',
                    'q' => $find,
                    'file' => $fileFilter,
                ]));
            }

            case 'structural_action': {
                // Layer A5: Preview diff or apply structural sibling action with snapshot
                $page = $this->sanitizeEditablePage((string) ($_POST['page'] ?? ''));
                $groupId = trim((string) ($_POST['group_id'] ?? ''));
                $op = trim((string) ($_POST['op'] ?? ''));
                $idx = (int) ($_POST['index'] ?? -1);
                $primaryText = (string) ($_POST['primary_text'] ?? '');
                $secondaryText = (string) ($_POST['secondary_text'] ?? '');
                $confirmApply = !empty($_POST['confirm_apply']);

                if ($page === null || $groupId === '' || $op === '') {
                    $this->respondError($isAjax, 'پارامترهای تغییر ساختار کامل نیست.', 'content');
                }

                $res = $this->app->textSlots->applyStructuralAction($page, $groupId, $op, [
                    'index' => $idx,
                    'primary_text' => $primaryText,
                    'secondary_text' => $secondaryText,
                ]);

                if (empty($res['ok'])) {
                    $this->respondError($isAjax, (string) ($res['error'] ?? 'خطا در تغییر ساختار.'), 'content', ['page' => $page, 'tab' => 'structure']);
                }

                $current = $this->app->writer->readSiteFile($page) ?? '';
                $proposed = (string) $res['content'];
                $diff = SafeWriter::computeDiff($current, $proposed);

                // Validate result before returning/writing
                $valErr = str_ends_with($page, '.js')
                    ? $this->app->generator->validateJsDocument($page, $proposed)
                    : $this->app->generator->validateHtmlDocument($page, $proposed);
                if ($valErr !== null) {
                    $this->respondError($isAjax, $valErr, 'content', ['page' => $page, 'tab' => 'structure']);
                }

                if (!$confirmApply) {
                    if ($isAjax) {
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode([
                            'ok' => true,
                            'changed' => $proposed !== $current,
                            'diff' => $diff,
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{"ok":false}';
                        exit;
                    }
                    Flash::add('info', 'لطفاً تغییر ساختار را از بخش ساختارها تأیید کنید.');
                    $this->app->router->redirect(Router::url($this->app->config, 'content', ['page' => $page, 'tab' => 'structure']));
                }

                // Atomic SafeWriter write with snapshot & publish_log entry
                $snapshotId = 'pub_struct_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3));
                $this->app->generator->createSnapshot($snapshotId, [$page], $uname);
                $beforeHash = hash('sha256', $current);
                $afterHash = hash('sha256', $proposed);

                $this->app->writer->writeSiteFile($page, $proposed);
                $this->recordPublishLog($uid, $uname, 'structural_edit', $snapshotId, [$page], [$page => $beforeHash], [$page => $afterHash], 'تغییر ساختار تکرارشونده در ' . $page);
                $this->app->audit->record($uid ?: null, $uname, 'content_structural_edit', 'page_content', $page, [
                    'group_id' => $groupId,
                    'op' => $op,
                    'snapshot' => $snapshotId,
                ]);

                if ($isAjax) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => true, 'applied' => true], JSON_UNESCAPED_UNICODE) ?: '{"ok":true}';
                    exit;
                }
                Flash::add('success', 'تغییر ساختار با ایمنی کامل و اسنپ‌شات بازگشت روی فایل اعمال شد.');
                $this->app->router->redirect(Router::url($this->app->config, 'content', ['page' => $page, 'tab' => 'structure']));
            }

            case 'publish_page': {
                // Layer A6: Per-page Round-Trip safety check + Atomic SafeWriter write + Sitemap rebuild
                $isAjaxPublish = !empty($_POST['ajax_publish']);
                $respondPublish = function (bool $ok, string $redirectUrl, ?string $publishedUrl = null): never {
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

                $page = $this->sanitizeEditablePage((string) ($_POST['page'] ?? ''));
                if ($page === null) {
                    Flash::add('error', 'فایل مورد نظر معتبر نیست.');
                    $respondPublish(false, Router::url($this->app->config, 'content'));
                }

                $ignoreConflicts = (($_POST['conflict_mode'] ?? '') === 'overwrite');
                $rt = $this->app->textSlots->verifyNoOpRoundTrip($page);
                if (empty($rt['ok'])) {
                    Flash::add('error', 'بررسی ایمنی Round-Trip ناموفق بود؛ انتشار متوقف شد.');
                    $respondPublish(false, Router::url($this->app->config, 'content', ['page' => $page, 'tab' => 'diff']));
                }

                $built = $this->app->textSlots->buildUpdatedContent($page, $ignoreConflicts, [$this->app->publisher, 'resolveTokens']);
                if (!empty($built['conflicts'])) {
                    Flash::add('error', 'تضاد تغییر خارجی روی دیسک وجود دارد. برای بازنویسی یا بررسی، به تب Diff بروید.');
                    $respondPublish(false, Router::url($this->app->config, 'content', ['page' => $page, 'tab' => 'diff']));
                }

                $liveTarget = str_ends_with($page, '.html') ? $page : 'index.html';
                $publishedUrl = Router::publicPageUrl($this->app->config, $liveTarget);

                if (empty($built['has_changes'])) {
                    $this->app->textSlots->markPublished($page);
                    Flash::add('info', 'تغییر جدیدی نسبت به فایل فعلی روی دیسک وجود ندارد.');
                    $respondPublish(true, Router::url($this->app->config, 'content', ['page' => $page]), $publishedUrl);
                }

                $proposed = (string) $built['updated'];
                $unresolved = Publisher::findUnresolvedTokens($proposed);
                if ($unresolved !== []) {
                    Flash::add('error', 'توکن‌های پویا حل‌نشده در خروجی وجود دارد: ' . implode('، ', $unresolved));
                    $respondPublish(false, Router::url($this->app->config, 'content', ['page' => $page, 'tab' => 'diff']));
                }
                $valErr = str_ends_with($page, '.js')
                    ? $this->app->generator->validateJsDocument($page, $proposed)
                    : $this->app->generator->validateHtmlDocument($page, $proposed);
                if ($valErr !== null) {
                    Flash::add('error', $valErr);
                    $respondPublish(false, Router::url($this->app->config, 'content', ['page' => $page, 'tab' => 'diff']));
                }

                $snapshotId = 'pub_page_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3));
                $this->app->generator->createSnapshot($snapshotId, [$page], $uname);
                $beforeHash = hash('sha256', (string) $built['original']);
                $afterHash = hash('sha256', $proposed);

                $this->app->writer->writeSiteFile($page, $proposed);
                $this->app->textSlots->markPublished($page);

                if (str_ends_with($page, '.html')) {
                    $this->app->registry->scan();
                    $this->app->sitemap->rebuild(null, true, $uid, $uname);
                }

                $this->recordPublishLog($uid, $uname, 'content_publish_page', $snapshotId, [$page], [$page => $beforeHash], [$page => $afterHash], 'انتشار صفحهٔ ' . $page);
                $this->app->audit->record($uid ?: null, $uname, 'content_publish_page', 'page_content', $page, [
                    'snapshot' => $snapshotId,
                    'applied_slots' => $built['applied'],
                ]);

                Flash::add('success', 'تغییرات «' . $page . '» با اسنپ‌شات بازگشت منتشر شد.');
                $respondPublish(true, Router::url($this->app->config, 'content', ['page' => $page]), $publishedUrl);
            }

            case 'rollback_snapshot': {
                $sid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($_POST['snapshot_id'] ?? ''));
                $returnPage = $this->sanitizeEditablePage((string) ($_POST['page'] ?? ''));
                if ($sid === '') {
                    Flash::add('error', 'شناسهٔ اسنپ‌شات نامعتبر است.');
                    $this->app->router->redirect(Router::url($this->app->config, 'content'));
                }
                try {
                    $restored = $this->app->generator->restoreSnapshotFiles($sid);
                    $this->app->registry->scan();
                    $this->app->sitemap->rebuild(null, false);
                    $this->app->audit->record($uid ?: null, $uname, 'content_rollback', 'snapshot', $sid, ['restored' => $restored]);
                    Flash::add('success', 'اسنپ‌شات با موفقیت بازگردانی شد (' . JalaliDate::toPersianDigits($restored) . ' فایل).');
                } catch (\Throwable $e) {
                    Flash::add('error', 'خطا در بازگردانی اسنپ‌شات: ' . $e->getMessage());
                }
                if ($returnPage !== null) {
                    $this->app->router->redirect(Router::url($this->app->config, 'content', ['page' => $returnPage]));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'content', ['tab' => 'history']));
            }

            default:
                Flash::add('error', 'عملیات درخواستی معتبر نیست.');
                $this->app->router->redirect(Router::url($this->app->config, 'content'));
        }
    }

    // =========================================================================
    // Global Profile / Navigation / Chrome POST Handler
    // =========================================================================

    private function handleGlobalPost(string $action): void
    {
        $user = $this->app->auth->currentUser();
        $uid = (int) ($user['id'] ?? 0);
        $uname = (string) ($user['username'] ?? 'admin');

        switch ($action) {
            case 'save_profile': {
                $res = $this->app->globalContent->saveBusinessProfile($_POST, $uid, $uname);
                if ($res['ok']) {
                    Flash::add('success', 'پروفایل کسب‌وکار ذخیره شد. برای اعمال روی سایت عمومی به تب «همگام‌سازی و انتشار» بروید.');
                } else {
                    Flash::add('error', implode(' | ', $res['errors']));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'global', ['tab' => 'profile']));
            }

            case 'save_nav': {
                $lang = ((string) ($_POST['lang'] ?? 'fa')) === 'en' ? 'en' : 'fa';
                $items = is_array($_POST['items'] ?? null) ? $_POST['items'] : [];
                $res = $this->app->globalContent->saveNav($lang, $items, $uid, $uname);
                if ($res['ok']) {
                    Flash::add('success', 'منوی ناوبری (' . strtoupper($lang) . ') ذخیره شد.');
                } else {
                    Flash::add('error', implode(' | ', $res['errors']));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'global', ['tab' => 'nav']));
            }

            case 'save_chrome': {
                $lang = ((string) ($_POST['lang'] ?? 'fa')) === 'en' ? 'en' : 'fa';
                $payload = is_array($_POST['chrome'] ?? null) ? $_POST['chrome'] : [];
                $res = $this->app->globalContent->saveChrome($lang, $payload, $uid, $uname);
                if ($res['ok']) {
                    Flash::add('success', 'تنظیمات هدر/فوتر (' . strtoupper($lang) . ') ذخیره شد.');
                } else {
                    Flash::add('error', implode(' | ', $res['errors']));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'global', ['tab' => 'chrome']));
            }

            case 'publish_global': {
                $isAjaxPublish = !empty($_POST['ajax_publish']);
                $syncRedirect = Router::url($this->app->config, 'global', ['tab' => 'sync']);
                $respondGlobalPublish = function (bool $ok, ?string $publishedUrl = null) use ($isAjaxPublish, $syncRedirect): never {
                    if ($isAjaxPublish) {
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode([
                            'ok' => $ok,
                            'published_url' => $publishedUrl,
                            'redirect_url' => $syncRedirect,
                        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{"ok":false}';
                        exit;
                    }
                    $this->app->router->redirect($syncRedirect);
                };

                $syncFiles = $this->app->globalContent->buildSyncFiles();
                $toWrite = [];
                $beforeHashes = [];
                $afterHashes = [];
                foreach ($syncFiles as $relPath => $info) {
                    if (empty($info['changed'])) {
                        continue;
                    }
                    $proposed = (string) $info['proposed'];
                    if (str_ends_with($relPath, '.js')) {
                        $err = $this->app->generator->validateJsDocument($relPath, $proposed);
                    } elseif (str_ends_with($relPath, '.html')) {
                        $err = $this->app->generator->validateHtmlDocument($relPath, $proposed);
                    } else {
                        $err = trim($proposed) === '' ? "{$relPath}: خروجی خالی است." : null;
                    }
                    if ($err !== null) {
                        Flash::add('error', $err);
                        $respondGlobalPublish(false);
                    }
                    $toWrite[$relPath] = $proposed;
                    $beforeHashes[$relPath] = hash('sha256', (string) $info['current']);
                    $afterHashes[$relPath] = hash('sha256', $proposed);
                }

                $publishedUrl = Router::publicPageUrl($this->app->config, 'index.html');
                if ($toWrite === []) {
                    $this->app->globalContent->markPublished();
                    Flash::add('info', 'فایل‌های سراسری سایت هم‌اکنون با تنظیمات هماهنگ هستند.');
                    $respondGlobalPublish(true, $publishedUrl);
                }

                $snapshotId = 'pub_global_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(3));
                $this->app->generator->createSnapshot($snapshotId, array_keys($toWrite), $uname);

                try {
                    foreach ($toWrite as $relPath => $bytes) {
                        $this->app->writer->writeSiteFile($relPath, $bytes);
                    }
                } catch (\Throwable $e) {
                    $this->app->generator->restoreSnapshotFiles($snapshotId);
                    Flash::add('error', 'خطا هنگام نوشتن فایل‌های سراسری (تغییرات بازگردانی شد): ' . $e->getMessage());
                    $respondGlobalPublish(false);
                }

                $this->app->globalContent->markPublished();
                if (isset($toWrite['contact.html'])) {
                    $this->app->registry->scan();
                    $this->app->sitemap->rebuild(null, true, $uid, $uname);
                }
                $this->recordPublishLog($uid, $uname, 'global_sync_publish', $snapshotId, array_keys($toWrite), $beforeHashes, $afterHashes, 'همگام‌سازی و انتشار پروفایل/ناوبری سراسری');
                $this->app->audit->record($uid ?: null, $uname, 'global_sync_published', 'global_settings', $snapshotId, [
                    'files' => array_keys($toWrite),
                ]);

                Flash::add('success', 'پروفایل و ناوبری سراسری در ' . JalaliDate::toPersianDigits(count($toWrite)) . ' فایل منتشر شد.');
                $respondGlobalPublish(true, $publishedUrl);
            }

            default:
                Flash::add('error', 'عملیات درخواستی معتبر نیست.');
                $this->app->router->redirect(Router::url($this->app->config, 'global'));
        }
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private function sanitizeEditablePage(string $raw): ?string
    {
        $clean = ltrim(str_replace(['\\', "\0"], ['/', ''], trim($raw)), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            return null;
        }
        $allowed = $this->app->textSlots->discoverEditableTargets(true);
        return in_array($clean, $allowed, true) ? $clean : null;
    }

    /**
     * @param array<string, mixed> $params
     */
    private function respondError(bool $isAjax, string $msg, string $route, array $params = []): never
    {
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE) ?: '{"ok":false}';
            exit;
        }
        Flash::add('error', $msg);
        $this->app->router->redirect(Router::url($this->app->config, $route, $params));
    }

    /**
     * @param array<int, string> $files
     * @param array<string, string> $before
     * @param array<string, string> $after
     */
    private function recordPublishLog(
        int $userId,
        string $username,
        string $action,
        string $snapshotId,
        array $files,
        array $before,
        array $after,
        string $summary = ''
    ): void {
        try {
            $finalSummary = $summary !== '' ? $summary : sprintf('%s (%d فایل)', $action, count($files));
            $stmt = $this->app->db->pdo()->prepare(
                'INSERT INTO publish_log (snapshot_id, user_id, username, action, summary, files_json, hashes_before_json, hashes_after_json, snapshot_path, created_at)
                 VALUES (:sid, :uid, :uname, :act, :sum, :files, :before, :after, :snap, :ts)'
            );
            $stmt->execute([
                ':sid' => $snapshotId,
                ':uid' => $userId > 0 ? $userId : null,
                ':uname' => $username,
                ':act' => $action,
                ':sum' => $finalSummary,
                ':files' => json_encode($files, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]',
                ':before' => json_encode($before, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                ':after' => json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                ':snap' => 'snapshots/' . $snapshotId,
                ':ts' => gmdate('Y-m-d\TH:i:s\Z'),
            ]);
        } catch (\Throwable $e) {
            $this->app->logger->warning('content', 'Could not insert publish_log entry', ['error' => $e->getMessage()]);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function listContentPublishHistory(int $limit = 20): array
    {
        try {
            $stmt = $this->app->db->pdo()->prepare(
                "SELECT * FROM publish_log
                 WHERE action IN ('content_publish_page', 'structural_edit', 'global_sync_publish', 'unified_publish')
                 ORDER BY id DESC LIMIT :lim"
            );
            $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll();
            foreach ($rows as &$r) {
                $r['files'] = json_decode((string) ($r['files_json'] ?? '[]'), true) ?: [];
            }
            return $rows;
        } catch (\Throwable) {
            return [];
        }
    }
}
