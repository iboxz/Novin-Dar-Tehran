<?php
declare(strict_types=1);

namespace NdtAdmin\Modules;

use NdtAdmin\Core\Bootstrap;
use NdtAdmin\Core\Flash;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\Sitemap;
use NdtAdmin\Core\Validator;

final class DashboardController
{
    public function __construct(private readonly Bootstrap $app)
    {
    }

    public function index(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string) ($_POST['action'] ?? '');
            $user = $this->app->auth->currentUser();
            if ($action === 'rescan') {
                $res = $this->app->registry->scan();
                $this->app->audit->record((int) $user['id'], (string) $user['username'], 'registry_scan', 'registry', 'all', $res);
                Flash::add('success', 'اسکن صفحات سایت انجام شد (' . \NdtAdmin\Core\JalaliDate::toPersianDigits($res['scanned']) . ' فایل بررسی شد).');
            } elseif ($action === 'rebuild_sitemap') {
                $res = Sitemap::rebuild(null, true, (int) $user['id'], (string) $user['username']);
                if ($res['ok']) {
                    Flash::add('success', 'فایل sitemap.xml با ' . \NdtAdmin\Core\JalaliDate::toPersianDigits($res['url_count']) . ' نشانی بازتولید و ذخیره شد.');
                } else {
                    Flash::add('error', implode(' | ', $res['errors']));
                }
            }
            $this->app->router->redirect(Router::url($this->app->config, 'dashboard'));
        }

        $siteAudit = $this->app->seo->auditSite();
        $stats = $this->app->registry->stats();
        $pendingSummary = $this->app->publisher->collectPendingSummary();
        $backups = $this->app->backup->listBackups();

        $settings = $this->app->db->allSettings();
        $baseUrl = $settings['base_url'] ?? '';
        $timezone = $settings['timezone'] ?? 'Asia/Tehran';
        $sitemapContent = $this->app->writer->readSiteFile('sitemap.xml') ?? '';
        $robotsContent = $this->app->writer->readSiteFile('robots.txt') ?? '';

        $warnings = [];
        if (Validator::validateBaseUrl($baseUrl) !== null) {
            $warnings[] = [
                'level' => 'error',
                'title' => 'آدرس پایهٔ سایت نامعتبر است',
                'text' => 'برای تولید صحیح sitemap.xml و متاتگ‌های canonical باید دامنهٔ واقعی سایت در تنظیمات ثبت شود.',
                'action_label' => 'ویرایش تنظیمات',
                'action_url' => Router::url($this->app->config, 'settings'),
            ];
        }
        if ($sitemapContent === '' || str_contains($sitemapContent, 'YOUR-DOMAIN.com') || str_contains($sitemapContent, 'PLACEHOLDER')) {
            $warnings[] = [
                'level' => 'warning',
                'title' => 'فایل sitemap.xml هنوز دارای نشانی نمونه یا ناقص است',
                'text' => 'پیش از معرفی به گوگل، نقشهٔ سایت را از بخش «مدیریت Sitemap» بازتولید و ذخیره کنید.',
                'action_label' => 'مدیریت Sitemap',
                'action_url' => Router::url($this->app->config, 'sitemap'),
            ];
        }
        if ($robotsContent === '' || str_contains($robotsContent, 'YOUR-DOMAIN.com') || !str_contains($robotsContent, 'Disallow: /admin')) {
            $warnings[] = [
                'level' => 'warning',
                'title' => 'فایل robots.txt نیازمند به‌روزرسانی است',
                'text' => 'نشانی Sitemap یا قانون مسدودسازی /admin/ در robots.txt تنظیم نشده است.',
                'action_label' => 'تنظیم robots.txt',
                'action_url' => Router::url($this->app->config, 'sitemap', ['tab' => 'robots']),
            ];
        }
        if (!$this->app->config->storageIsExternal) {
            $warnings[] = [
                'level' => 'info',
                'title' => 'ذخیره‌سازی در حالت fallback داخل admin/storage است',
                'text' => 'به دلیل محدودیت نوشتن در پوشهٔ بالاتر از ریشهٔ سایت، داده‌ها با محافظت .htaccess در admin/storage ذخیره می‌شوند.',
                'action_label' => 'بررسی سیستم',
                'action_url' => Router::url($this->app->config, 'system'),
            ];
        }
        if (!$this->app->config->isHttps()) {
            $warnings[] = [
                'level' => 'warning',
                'title' => 'اتصال فعلی بدون HTTPS است',
                'text' => 'در محیط تولید روی cPanel برای امنیت کوکی‌های دائمی، حتماً SSL/HTTPS را فعال نگه دارید.',
                'action_label' => 'بررسی سیستم',
                'action_url' => Router::url($this->app->config, 'system'),
            ];
        }

        $user = $this->app->auth->currentUser();
        $devices = $this->app->auth->listActiveDevices((int) $user['id']);
        $recentLogs = $this->app->audit->latest(8);

        $this->app->articles->ensureSeeded();
        $allArticles = $this->app->articles->all('article');
        $articleStats = ['total' => count($allArticles), 'published' => 0, 'draft' => 0, 'legacy_card' => 0];
        foreach ($allArticles as $artRow) {
            $st = (string) ($artRow['status'] ?? '');
            if ($st === \NdtAdmin\Core\ArticleStore::STATUS_PUBLISHED) {
                $articleStats['published']++;
            } elseif ($st === \NdtAdmin\Core\ArticleStore::STATUS_DRAFT) {
                $articleStats['draft']++;
            } elseif ($st === \NdtAdmin\Core\ArticleStore::STATUS_LEGACY_CARD) {
                $articleStats['legacy_card']++;
            }
        }

        // Phase 5 (Layer B6): Launch Readiness Checklist
        $profile = $this->app->globalContent->getBusinessProfile();
        $phoneOk = !empty($profile['phones'][0]) && !str_contains((string) ($profile['phones'][0] ?? ''), 'PLACEHOLDER');
        $baseUrlOk = ($baseUrl !== '' && Validator::validateBaseUrl($baseUrl) === null && !str_contains($baseUrl, 'YOUR-DOMAIN.com'));

        $residualFiles = 0;
        foreach ($this->app->textSlots->discoverEditableTargets(true) as $rp) {
            $raw = $this->app->writer->readSiteFile($rp) ?? '';
            if ($raw === '' || (str_ends_with($rp, '.html') && $this->app->textSlots->isStarterStubHtml($raw))) {
                continue;
            }
            if (preg_match('/\[PLACEHOLDER_[A-Z0-9_]+\]|YOUR-DOMAIN\.com/i', $raw)) {
                $residualFiles++;
            }
        }

        $totalPending = (int) ($pendingSummary['total_pending_items'] ?? 0);
        $seoCriticalCount = count((array) ($siteAudit['critical'] ?? []));
        $seoWarningCount = count((array) ($siteAudit['warnings'] ?? []));
        $seoScore = (int) ($siteAudit['score'] ?? 100);
        $sitemapReady = ($sitemapContent !== '' && !str_contains($sitemapContent, 'YOUR-DOMAIN.com') && !str_contains($sitemapContent, 'PLACEHOLDER'));
        $robotsReady = ($robotsContent !== '' && str_contains($robotsContent, 'Disallow: /admin') && !str_contains($robotsContent, 'YOUR-DOMAIN.com'));
        $lastBackupAt = (string) ($settings['last_backup_at'] ?? '');
        $lastBackupFile = (string) ($settings['last_backup_file'] ?? '');
        $lastCronAt = (string) ($settings['last_cron_at'] ?? '');
        $backupReady = count($backups) > 0;
        $debugOff = ($settings['debug_mode'] ?? '0') !== '1';
        $securityReady = $this->app->config->isSetupLocked() && $debugOff && $this->app->config->isHttps();

        $launchChecklist = [
            [
                'label' => 'دامنهٔ اصلی سایت (Base URL)',
                'ok' => $baseUrlOk,
                'level' => $baseUrlOk ? 'ok' : 'err',
                'detail' => $baseUrlOk ? $baseUrl : 'دامنهٔ واقعی هنوز ثبت نشده است',
                'action_label' => 'تنظیمات',
                'action_url' => Router::url($this->app->config, 'settings'),
            ],
            [
                'label' => 'تلفن و پروفایل کسب‌وکار (SSOT)',
                'ok' => $phoneOk,
                'level' => $phoneOk ? 'ok' : 'warn',
                'detail' => $phoneOk ? (string) ($profile['phones'][0] ?? '') : 'شماره تماس واقعی در پروفایل وارد نشده است',
                'action_label' => 'پروفایل کسب‌وکار',
                'action_url' => Router::url($this->app->config, 'global'),
            ],
            [
                'label' => 'پاک‌بودن از عبارات نمونه (PLACEHOLDER)',
                'ok' => $residualFiles === 0,
                'level' => $residualFiles === 0 ? 'ok' : 'warn',
                'detail' => $residualFiles === 0
                    ? 'هیچ PLACEHOLDER یا YOUR-DOMAIN.com یافت نشد'
                    : \NdtAdmin\Core\JalaliDate::toPersianDigits($residualFiles) . ' فایل هنوز عبارت نمونه دارد',
                'action_label' => 'مرکز کیفیت',
                'action_url' => Router::url($this->app->config, 'quality'),
            ],
            [
                'label' => 'همگام‌سازی و انتشار تغییرات معوق',
                'ok' => $totalPending === 0,
                'level' => $totalPending === 0 ? 'ok' : 'warn',
                'detail' => $totalPending === 0
                    ? 'همهٔ ماژول‌ها منتشر و هماهنگ هستند'
                    : \NdtAdmin\Core\JalaliDate::toPersianDigits($totalPending) . ' مورد تغییر منتشرنشده وجود دارد',
                'action_label' => 'انتشار یکپارچه',
                'action_url' => Router::url($this->app->config, 'publish'),
            ],
            [
                'label' => 'امتیاز سئو، لینک‌های داخلی و متاتگ‌ها',
                'ok' => $seoCriticalCount === 0,
                'level' => $seoCriticalCount === 0 ? ($seoWarningCount === 0 ? 'ok' : 'warn') : 'err',
                'detail' => 'امتیاز ' . \NdtAdmin\Core\JalaliDate::toPersianDigits($seoScore) . ' از ۱۰۰ ('
                    . \NdtAdmin\Core\JalaliDate::toPersianDigits($seoCriticalCount) . ' بحرانی / '
                    . \NdtAdmin\Core\JalaliDate::toPersianDigits($seoWarningCount) . ' هشدار)',
                'action_label' => 'گزارش کیفیت',
                'action_url' => Router::url($this->app->config, 'quality'),
            ],
            [
                'label' => 'آماده‌بودن Sitemap و Robots.txt',
                'ok' => $sitemapReady && $robotsReady,
                'level' => ($sitemapReady && $robotsReady) ? 'ok' : 'warn',
                'detail' => ($sitemapReady && $robotsReady) ? 'نقشهٔ سایت و robots.txt آماده است' : 'نیاز به بازتولید Sitemap یا اصلاح robots.txt',
                'action_label' => 'مدیریت Sitemap',
                'action_url' => Router::url($this->app->config, 'sitemap'),
            ],
            [
                'label' => 'وجود بکاپ کامل سایت و پایگاه داده',
                'ok' => $backupReady,
                'level' => $backupReady ? 'ok' : 'warn',
                'detail' => $backupReady
                    ? \NdtAdmin\Core\JalaliDate::toPersianDigits(count($backups)) . ' آرشیو Zip موجود'
                    : 'هنوز هیچ بکاپ کامل Zip گرفته نشده است',
                'action_label' => 'بکاپ و Cron',
                'action_url' => Router::url($this->app->config, 'backup'),
            ],
            [
                'label' => 'سخت‌افزارسازی امنیتی (Lock / HTTPS / Debug)',
                'ok' => $securityReady,
                'level' => $securityReady ? 'ok' : 'warn',
                'detail' => $securityReady
                    ? 'قفل نصب فعال، Debug خاموش، HTTPS برقرار'
                    : (!$debugOff ? 'Debug Mode روشن است' : (!$this->app->config->isHttps() ? 'HTTPS فعال نیست' : 'نیاز به بررسی امنیتی')),
                'action_label' => 'امنیت',
                'action_url' => Router::url($this->app->config, 'security'),
            ],
        ];

        $launchReadyCount = 0;
        foreach ($launchChecklist as $chk) {
            if (!empty($chk['ok'])) {
                $launchReadyCount++;
            }
        }

        $inquiryStats = $this->app->inquiries->statusCounts();

        echo $this->app->view->render('dashboard', [
            'pageTitle' => 'داشبورد مدیریت',
            'activeNav' => 'dashboard',
            'user' => $user,
            'timezone' => $timezone,
            'stats' => $stats,
            'articleStats' => $articleStats,
            'inquiryStats' => $inquiryStats,
            'newInquiriesCount' => (int) ($inquiryStats['new'] ?? 0),
            'settings' => $settings,
            'warnings' => $warnings,
            'recentLogs' => $recentLogs,
            'deviceCount' => count($devices),
            'sitemapHasPlaceholder' => str_contains($sitemapContent, 'YOUR-DOMAIN.com') || str_contains($sitemapContent, 'PLACEHOLDER'),
            'sitemapExists' => $sitemapContent !== '',
            'pendingSummary' => $pendingSummary,
            'siteAudit' => $siteAudit,
            'backupsCount' => count($backups),
            'lastBackupAt' => $lastBackupAt,
            'lastBackupFile' => $lastBackupFile,
            'lastCronAt' => $lastCronAt,
            'launchChecklist' => $launchChecklist,
            'launchReadyCount' => $launchReadyCount,
            'launchTotalCount' => count($launchChecklist),
            'totpEnabled' => !empty($user['totp_enabled']),
        ]);
    }
}
