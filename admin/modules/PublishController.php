<?php
declare(strict_types=1);

namespace NdtAdmin\Modules;

use NdtAdmin\Core\Bootstrap;
use NdtAdmin\Core\Csrf;
use NdtAdmin\Core\Flash;
use NdtAdmin\Core\Publisher;
use NdtAdmin\Core\Router;

/**
 * Unified Site Publish Center Controller (Phase 5: Layers B0, B1; extended in B3/B4 for Quality & Backup).
 */
final class PublishController
{
    public function __construct(private readonly Bootstrap $app)
    {
    }

    public function index(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'POST') {
            $this->handlePublishPost();
            return;
        }

        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';
        $requestedScopes = $_GET['scopes'] ?? Publisher::ALL_SCOPES;
        if (!is_array($requestedScopes)) {
            $requestedScopes = Publisher::ALL_SCOPES;
        }
        $selectedScopes = array_values(array_intersect(
            Publisher::ALL_SCOPES,
            array_map(static fn ($s): string => trim((string) $s), $requestedScopes)
        ));
        if ($selectedScopes === []) {
            $selectedScopes = Publisher::ALL_SCOPES;
        }

        $pending = $this->app->publisher->collectPendingSummary();
        $previewPlan = $this->app->publisher->preview($selectedScopes, []);
        $history = $this->app->publisher->listUnifiedHistory(30);
        $supportedTokens = $this->app->publisher->supportedTokens();

        $redirects = [];
        try {
            $redirects = $this->app->db->pdo()->query(
                'SELECT id, source_path, target_path, reason, created_at FROM redirects ORDER BY id DESC'
            )->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            $redirects = [];
        }

        $draftProducts = [];
        foreach ($this->app->products->all('product') as $pr) {
            if (($pr['status'] ?? '') === \NdtAdmin\Core\ProductStore::STATUS_DRAFT) {
                $draftProducts[] = [
                    'id' => (int) $pr['id'],
                    'title' => (string) (($pr['data']['title_fa'] ?? '') !== '' ? $pr['data']['title_fa'] : ($pr['title'] ?? $pr['slug'])),
                ];
            }
        }

        echo $this->app->view->render('publish', [
            'pageTitle' => 'مرکز انتشار یکپارچهٔ سایت',
            'activeNav' => 'publish',
            'user' => $this->app->auth->currentUser(),
            'timezone' => $timezone,
            'pendingSummary' => $pending,
            'draftProducts' => $draftProducts,
            'selectedScopes' => $selectedScopes,
            'allScopes' => Publisher::ALL_SCOPES,
            'previewPlan' => $previewPlan,
            'publishHistory' => $history,
            'supportedTokens' => $supportedTokens,
            'redirects' => $redirects,
            'csrfToken' => Csrf::token(),
        ]);
    }

    private function handlePublishPost(): void
    {
        $action = trim((string) ($_POST['action'] ?? 'publish'));
        $user = $this->app->auth->currentUser();
        $uid = (int) ($user['id'] ?? 0);
        $uname = (string) ($user['username'] ?? 'admin');

        if ($action === 'rollback') {
            $snapshotId = trim((string) ($_POST['snapshot_id'] ?? ''));
            $res = $this->app->publisher->rollback($snapshotId, $uid, $uname);
            if (!empty($res['ok'])) {
                Flash::add('success', 'بازگردانی کامل اسنپ‌شات با موفقیت انجام شد (' . (int) ($res['restored'] ?? 0) . ' فایل بازیابی گردید).');
            } else {
                Flash::add('error', (string) ($res['error'] ?? 'بازگردانی اسنپ‌شات ناموفق بود.'));
            }
            $this->app->router->redirect(Router::url($this->app->config, 'publish'));
        }

        $rawScopes = $_POST['scopes'] ?? Publisher::ALL_SCOPES;
        if (!is_array($rawScopes)) {
            $rawScopes = Publisher::ALL_SCOPES;
        }
        $scopes = array_values(array_intersect(
            Publisher::ALL_SCOPES,
            array_map(static fn ($s): string => trim((string) $s), $rawScopes)
        ));
        if ($scopes === []) {
            $scopes = Publisher::ALL_SCOPES;
        }

        $rawConflicts = $_POST['conflict'] ?? [];
        $conflictChoices = [];
        if (is_array($rawConflicts)) {
            foreach ($rawConflicts as $k => $v) {
                $ck = trim((string) $k);
                $cv = trim((string) $v);
                if ($ck !== '' && in_array($cv, ['overwrite', 'keep', 'abort'], true)) {
                    $conflictChoices[$ck] = $cv;
                }
            }
        }

        $isAjaxPublish = !empty($_POST['ajax_publish']);
        $res = $this->app->publisher->publish($scopes, $conflictChoices, $uid, $uname);
        $ok = !empty($res['ok']);
        if ($ok) {
            $writtenCount = count((array) ($res['written'] ?? []));
            $deletedCount = count((array) ($res['deleted'] ?? []));
            $msg = "انتشار یکپارچه با موفقیت انجام شد ({$writtenCount} فایل به‌روزرسانی و {$deletedCount} فایل حذف شد).";
            if (!empty($res['warning'])) {
                $msg .= ' هشدار: ' . (string) $res['warning'];
            }
            Flash::add('success', $msg);
        } else {
            $errs = (array) ($res['errors'] ?? ['انتشار با خطا متوقف شد.']);
            Flash::add('error', implode(' | ', $errs));
        }

        $redirectUrl = Router::url($this->app->config, 'publish', ['scopes' => $scopes]);
        if ($isAjaxPublish) {
            $targetRel = 'index.html';
            if ($scopes === ['products']) {
                $targetRel = 'products.html';
            } elseif ($scopes === ['articles']) {
                $targetRel = 'articles.html';
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => $ok,
                'published_url' => $ok ? Router::publicPageUrl($this->app->config, $targetRel) : null,
                'redirect_url' => $redirectUrl,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{"ok":false}';
            exit;
        }

        $this->app->router->redirect($redirectUrl);
    }

    // =========================================================================
    // Layer B3: Site-Wide Quality Audit, GD Optimizer, 301 Redirects & IndexNow
    // =========================================================================

    public function quality(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'POST') {
            $this->handleQualityPost();
            return;
        }

        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';
        $auditReport = $this->app->seo->auditSite();
        $seoRedirects = $this->app->seo->listSeoRedirects();
        $redirectIssues = $this->app->seo->detectRedirectIssues();
        $indexnowEnabled = $this->app->db->getSetting('indexnow_enabled', '0') === '1';
        $indexnowKey = $this->app->seo->getIndexNowKey();
        $indexnowStatus = (string) $this->app->db->getSetting('indexnow_last_status', '');
        $baseUrl = $this->app->generator->effectiveBaseUrl();

        echo $this->app->view->render('quality', [
            'pageTitle' => 'ممیزی کیفیت سایت، سئو و ریدایرکت‌ها',
            'activeNav' => 'quality',
            'user' => $this->app->auth->currentUser(),
            'timezone' => $timezone,
            'auditReport' => $auditReport,
            'seoRedirects' => $seoRedirects,
            'redirectIssues' => $redirectIssues,
            'indexnowEnabled' => $indexnowEnabled,
            'indexnowKey' => $indexnowKey,
            'indexnowStatus' => $indexnowStatus,
            'baseUrl' => $baseUrl,
            'csrfToken' => Csrf::token(),
        ]);
    }

    private function handleQualityPost(): void
    {
        $action = trim((string) ($_POST['action'] ?? ''));
        $user = $this->app->auth->currentUser();
        $uid = (int) ($user['id'] ?? 0);
        $uname = (string) ($user['username'] ?? 'admin');

        switch ($action) {
            case 'add_redirect': {
                $src = trim((string) ($_POST['source_path'] ?? ''));
                $dst = trim((string) ($_POST['target_path'] ?? ''));
                $note = trim((string) ($_POST['note'] ?? ''));
                $res = $this->app->seo->addSeoRedirect($src, $dst, $note);
                if (!empty($res['ok'])) {
                    $this->app->audit->record($uid ?: null, $uname, 'seo_redirect_added', 'redirect', (string) ($res['id'] ?? ''), [
                        'source' => $src,
                        'target' => $dst,
                    ]);
                    Flash::add('success', 'ریدایرکت ۳۰۱ ثبت شد. برای نوشتن در .htaccess از «مرکز انتشار یکپارچه» منتشر کنید.');
                } else {
                    Flash::add('error', (string) ($res['error'] ?? 'خطا در ثبت ریدایرکت.'));
                }
                break;
            }
            case 'delete_redirect': {
                $id = (int) ($_POST['id'] ?? 0);
                if ($id > 0 && $this->app->seo->deleteSeoRedirect($id)) {
                    $this->app->audit->record($uid ?: null, $uname, 'seo_redirect_deleted', 'redirect', (string) $id, []);
                    Flash::add('success', 'ریدایرکت حذف شد. پس از انتشار بعدی .htaccess به‌روزرسانی می‌شود.');
                } else {
                    Flash::add('error', 'ریدایرکت انتخاب‌شده یافت نشد.');
                }
                break;
            }
            case 'save_indexnow': {
                $enabled = !empty($_POST['indexnow_enabled']) ? '1' : '0';
                $this->app->db->setSetting('indexnow_enabled', $enabled);
                if ($enabled === '1') {
                    $this->app->seo->ensureIndexNowKey();
                    Flash::add('success', 'ارسال خودکار IndexNow پس از انتشار فعال و کلید امنیتی آماده شد.');
                } else {
                    Flash::add('success', 'IndexNow غیرفعال شد.');
                }
                $this->app->audit->record($uid ?: null, $uname, 'indexnow_toggled', 'settings', 'indexnow', ['enabled' => $enabled]);
                break;
            }
            case 'ping_indexnow': {
                $baseUrl = \NdtAdmin\Core\Validator::normalizeBaseUrl((string) $this->app->db->getSetting('base_url', ''));
                if ($baseUrl === '') {
                    Flash::add('error', 'ابتدا دامنهٔ اصلی سایت را در تنظیمات ثبت کنید.');
                    break;
                }
                $urls = [];
                foreach ($this->app->registry->all(null, null, true) as $entry) {
                    $up = (string) ($entry['url_path'] ?? '');
                    if ($up !== '' && $up !== '/404.html') {
                        $urls[] = $baseUrl . $up;
                    }
                }
                if ($urls === []) {
                    $urls[] = $baseUrl . '/';
                }
                $err = $this->app->seo->pingIndexNowIfEnabled($urls);
                if ($err === null) {
                    Flash::add('success', 'درخواست IndexNow برای نشانی‌های ایندکس‌پذیر سایت ارسال شد.');
                } else {
                    Flash::add('warning', $err);
                }
                break;
            }
            case 'optimize_image': {
                $filename = trim((string) ($_POST['filename'] ?? ''));
                $res = $this->app->seo->optimizeLargeImage($filename);
                if (!empty($res['ok'])) {
                    $this->app->audit->record($uid ?: null, $uname, 'image_optimized', 'media', $filename, $res);
                    Flash::add('success', $res['message']);
                } else {
                    Flash::add('error', $res['message']);
                }
                break;
            }
            case 'optimize_all_images': {
                $audit = $this->app->seo->auditSite();
                $large = (array) ($audit['large_images'] ?? []);
                $okCount = 0;
                $failCount = 0;
                $lastMsg = '';
                foreach ($large as $img) {
                    $fn = (string) ($img['filename'] ?? '');
                    if ($fn === '') {
                        continue;
                    }
                    $r = $this->app->seo->optimizeLargeImage($fn);
                    if (!empty($r['ok'])) {
                        $okCount++;
                    } else {
                        $failCount++;
                        $lastMsg = $r['message'];
                    }
                }
                $this->app->audit->record($uid ?: null, $uname, 'images_batch_optimized', 'media', 'batch', ['ok' => $okCount, 'fail' => $failCount]);
                if ($okCount > 0 && $failCount === 0) {
                    Flash::add('success', "{$okCount} تصویر بزرگ با موفقیت بهینه‌سازی شد.");
                } elseif ($okCount > 0) {
                    Flash::add('warning', "{$okCount} تصویر بهینه شد و {$failCount} مورد ناموفق بود ({$lastMsg}).");
                } else {
                    Flash::add('error', $lastMsg !== '' ? $lastMsg : 'تصویر حجیمی برای بهینه‌سازی یافت نشد.');
                }
                break;
            }
            default:
                Flash::add('error', 'عملیات درخواستی معتبر نیست.');
        }

        $this->app->router->redirect(Router::url($this->app->config, 'quality'));
    }

    // =========================================================================
    // Layer B4: Full Backup, Verified Restore & Cron Automation
    // =========================================================================

    public function backup(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'POST') {
            $this->handleBackupPost();
            return;
        }

        $action = trim((string) ($_GET['action'] ?? ''));
        if ($action === 'download') {
            $token = trim((string) ($_GET['token'] ?? ''));
            $user = $this->app->auth->currentUser();
            $uid = (int) ($user['id'] ?? 0);
            $absPath = $this->app->backup->consumeDownloadToken($token, $uid);
            if ($absPath === null) {
                Flash::add('error', 'لینک دانلود یک‌بارمصرف نامعتبر است یا منقضی شده است.');
                $this->app->router->redirect(Router::url($this->app->config, 'backup'));
            }
            $this->app->audit->record($uid ?: null, (string) ($user['username'] ?? 'admin'), 'backup_downloaded', 'backup', basename($absPath), []);
            $this->app->backup->streamArchive($absPath, basename($absPath));
        }

        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';
        $cronToken = $this->app->backup->ensureCronToken(false);

        echo $this->app->view->render('backup', [
            'pageTitle' => 'بکاپ کامل سایت و Cron',
            'activeNav' => 'backup',
            'user' => $this->app->auth->currentUser(),
            'timezone' => $timezone,
            'zipAvailable' => $this->app->backup->isZipAvailable(),
            'backups' => $this->app->backup->listBackups(),
            'cronToken' => $cronToken,
            'lastBackupAt' => (string) $this->app->db->getSetting('last_backup_at', ''),
            'lastCronAt' => (string) $this->app->db->getSetting('last_cron_at', ''),
            'lastCronStatus' => (string) $this->app->db->getSetting('last_cron_status', ''),
            'baseUrl' => $this->app->generator->effectiveBaseUrl(),
            'csrfToken' => Csrf::token(),
        ]);
    }

    private function handleBackupPost(): void
    {
        $action = trim((string) ($_POST['action'] ?? ''));
        $user = $this->app->auth->currentUser();
        $uid = (int) ($user['id'] ?? 0);
        $uname = (string) ($user['username'] ?? 'admin');

        switch ($action) {
            case 'create_backup': {
                $res = $this->app->backup->createFullBackup($uid, $uname, 'manual');
                if (!empty($res['ok'])) {
                    Flash::add('success', 'بکاپ کامل با موفقیت ایجاد شد: ' . (string) ($res['filename'] ?? ''));
                } else {
                    Flash::add('error', (string) ($res['error'] ?? 'ایجاد بکاپ ناموفق بود.'));
                }
                break;
            }
            case 'download_backup': {
                $fn = trim((string) ($_POST['filename'] ?? ''));
                $tok = $this->app->backup->createDownloadToken($fn, $uid);
                if ($tok === null) {
                    Flash::add('error', 'فایل بکاپ معتبر نیست.');
                    break;
                }
                $this->app->router->redirect(Router::url($this->app->config, 'backup', ['action' => 'download', 'token' => $tok]));
            }
            case 'restore_backup': {
                $fn = trim((string) ($_POST['filename'] ?? ''));
                $res = $this->app->backup->restore($fn, $uid, $uname);
                if (!empty($res['ok'])) {
                    Flash::add(
                        'success',
                        'بازیابی کامل از «' . $fn . '» انجام شد (' . (int) ($res['restored_files'] ?? 0) . ' فایل + پایگاه داده). بکاپ ایمنی قبلی: ' . (string) ($res['safety_backup'] ?? '')
                    );
                } else {
                    Flash::add('error', (string) ($res['error'] ?? 'بازیابی ناموفق بود.'));
                }
                break;
            }
            case 'delete_backup': {
                $fn = trim((string) ($_POST['filename'] ?? ''));
                if ($this->app->backup->deleteBackup($fn, $uid, $uname)) {
                    Flash::add('success', 'فایل بکاپ «' . $fn . '» حذف شد.');
                } else {
                    Flash::add('error', 'فایل بکاپ یافت نشد.');
                }
                break;
            }
            case 'rotate_cron_token': {
                $this->app->backup->ensureCronToken(true);
                $this->app->audit->record($uid ?: null, $uname, 'cron_token_rotated', 'settings', 'cron_token', []);
                Flash::add('success', 'توکن امنیتی Cron بازتولید شد؛ دستور cPanel خود را به‌روزرسانی کنید.');
                break;
            }
            default:
                Flash::add('error', 'عملیات بکاپ معتبر نیست.');
        }

        $this->app->router->redirect(Router::url($this->app->config, 'backup'));
    }
}
