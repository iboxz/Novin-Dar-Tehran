<?php
declare(strict_types=1);

namespace NdtAdmin\Modules;

use DateTimeImmutable;
use DateTimeZone;
use NdtAdmin\Core\Bootstrap;
use NdtAdmin\Core\Flash;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\Validator;

/**
 * Handles Settings & Devices/Security tabs (views/settings.php)
 * and System Health & Audit Log tabs (views/system.php).
 */
final class SettingsController
{
    public function __construct(private readonly Bootstrap $app)
    {
    }

    public function settings(): void
    {
        $user = $this->app->auth->currentUser();
        $userId = (int) $user['id'];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string) ($_POST['action'] ?? 'save_general');

            if ($action === 'save_general') {
                $baseUrl = Validator::normalizeBaseUrl((string) ($_POST['base_url'] ?? ''));
                $timezone = trim((string) ($_POST['timezone'] ?? 'Asia/Tehran'));
                $siteName = trim((string) ($_POST['site_name'] ?? 'نوین درب تهران'));

                $urlErr = Validator::validateBaseUrl($baseUrl);
                $tzErr = Validator::validateTimezone($timezone);

                if ($urlErr !== null) {
                    Flash::add('error', $urlErr);
                } elseif ($tzErr !== null) {
                    Flash::add('error', $tzErr);
                } elseif ($siteName === '') {
                    Flash::add('error', 'نام سایت نمی‌تواند خالی باشد.');
                } else {
                    $debugMode = !empty($_POST['debug_mode']) ? '1' : '0';

                    $this->app->db->setSetting('base_url', $baseUrl);
                    $this->app->db->setSetting('timezone', $timezone);
                    $this->app->db->setSetting('site_name', mb_substr($siteName, 0, 120, 'UTF-8'));
                    $this->app->db->setSetting('debug_mode', $debugMode);

                    $this->app->audit->record($userId, (string) $user['username'], 'settings_updated', 'settings', 'general', [
                        'base_url' => $baseUrl,
                        'timezone' => $timezone,
                        'debug_mode' => $debugMode,
                    ]);
                    Flash::add('success', 'تنظیمات عمومی با موفقیت ذخیره شد. در صورت تغییر دامنه، Sitemap را بازتولید کنید.');
                    if ($debugMode === '1') {
                        Flash::add('warning', 'حالت عیب‌یابی روشن است؛ پس از رفع خطا حتماً آن را خاموش کنید.');
                    }
                }
                $this->app->router->redirect(Router::url($this->app->config, 'settings'));
            }

            if ($action === 'change_password') {
                $this->handlePasswordChange($userId, 'settings');
            }

            if ($action === 'change_username') {
                $this->handleUsernameChange($userId, 'settings');
            }
        }

        $settings = $this->app->db->allSettings();
        $commonTimezones = [
            'Asia/Tehran' => 'تهران (Asia/Tehran)',
            'UTC' => 'زمان هماهنگ جهانی (UTC)',
            'Asia/Dubai' => 'دبی (Asia/Dubai)',
            'Europe/Istanbul' => 'استانبول (Europe/Istanbul)',
        ];

        echo $this->app->view->render('settings', [
            'pageTitle' => 'تنظیمات',
            'activeNav' => 'settings',
            'activeTab' => 'settings',
            'user' => $user,
            'timezone' => $settings['timezone'] ?? 'Asia/Tehran',
            'settings' => $settings,
            'commonTimezones' => $commonTimezones,
            'allTimezones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    public function security(): void
    {
        $user = $this->app->auth->currentUser();
        $userId = (int) $user['id'];
        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string) ($_POST['action'] ?? '');

            if ($action === 'revoke_device') {
                $deviceId = (int) ($_POST['device_id'] ?? 0);
                if ($this->app->auth->revokeDevice($userId, $deviceId)) {
                    Flash::add('success', 'دسترسی دستگاه انتخاب‌شده با موفقیت لغو شد.');
                } else {
                    Flash::add('error', 'دستگاه مورد نظر یافت نشد.');
                }
                $this->app->router->redirect(Router::url($this->app->config, 'security'));
            }

            if ($action === 'revoke_others') {
                $count = $this->app->auth->revokeAllDevices($userId, true);
                Flash::add('success', JalaliDate::toPersianDigits($count) . ' دستگاه دیگر با موفقیت خارج شدند.');
                $this->app->router->redirect(Router::url($this->app->config, 'security'));
            }

            if ($action === 'revoke_all') {
                $this->app->auth->revokeAllDevices($userId, false);
                Flash::add('info', 'همهٔ دستگاه‌ها از جمله این مرورگر خارج شدند.');
                $this->app->router->redirect(Router::url($this->app->config, 'login'));
            }

            if ($action === 'change_password') {
                $this->handlePasswordChange($userId, 'security');
            }

            if ($action === 'change_username') {
                $this->handleUsernameChange($userId, 'security');
            }

            if ($action === 'totp_start') {
                $this->app->auth->beginTotpEnrollment((string) $user['username']);
                Flash::add('info', 'کد QR را در اپلیکیشن Authenticator اسکن کرده و کد ۶ رقمی را تأیید کنید.');
                $this->app->router->redirect(Router::url($this->app->config, 'security'));
            }

            if ($action === 'totp_cancel') {
                $this->app->auth->cancelTotpEnrollment();
                $this->app->router->redirect(Router::url($this->app->config, 'security'));
            }

            if ($action === 'totp_confirm') {
                $code = trim((string) ($_POST['totp_code'] ?? ''));
                $pw = (string) ($_POST['current_password'] ?? '');
                $res = $this->app->auth->confirmTotpEnrollment($userId, $code, $pw);
                if (!empty($res['ok'])) {
                    $_SESSION['flash_recovery_codes'] = (array) ($res['recovery_codes'] ?? []);
                    Flash::add('success', 'احراز هویت دوعاملی (2FA) با موفقیت فعال شد. کدهای بازیابی زیر را در جای امن ذخیره کنید.');
                } else {
                    Flash::add('error', (string) ($res['error'] ?? 'فعال‌سازی ۲FA ناموفق بود.'));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'security'));
            }

            if ($action === 'totp_disable') {
                $code = trim((string) ($_POST['totp_code'] ?? ''));
                $pw = (string) ($_POST['current_password'] ?? '');
                $res = $this->app->auth->disableTotp($userId, $pw, $code);
                if (!empty($res['ok'])) {
                    Flash::add('success', 'احراز هویت دوعاملی غیرفعال شد.');
                } else {
                    Flash::add('error', (string) ($res['error'] ?? 'غیرفعال‌سازی ناموفق بود.'));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'security'));
            }
        }

        $devices = $this->app->auth->listActiveDevices($userId);
        $totpEnabled = !empty($user['totp_enabled']);
        $totpEnrollment = (!$totpEnabled && $this->app->auth->hasPendingTotpEnrollment())
            ? $this->app->auth->beginTotpEnrollment((string) $user['username'])
            : null;
        $newRecoveryCodes = is_array($_SESSION['flash_recovery_codes'] ?? null) ? $_SESSION['flash_recovery_codes'] : [];
        unset($_SESSION['flash_recovery_codes']);

        echo $this->app->view->render('settings', [
            'pageTitle' => 'دستگاه‌ها و امنیت',
            'activeNav' => 'security',
            'activeTab' => 'security',
            'user' => $user,
            'timezone' => $timezone,
            'devices' => $devices,
            'currentSelector' => $this->app->auth->currentSelector(),
            'resetTokenPath' => $this->app->config->resetTokenPath,
            'totpEnabled' => $totpEnabled,
            'totpEnrollment' => $totpEnrollment,
            'newRecoveryCodes' => $newRecoveryCodes,
            'securityChecklist' => $this->buildSecurityChecklist($user),
        ]);
    }

    public function system(): void
    {
        $cfg = $this->app->config;
        $requiredExts = [
            'pdo_sqlite' => ['desc' => 'درایور SQLite برای PDO', 'required' => true],
            'mbstring'   => ['desc' => 'پردازش رشته‌های یونیکد و فارسی', 'required' => true],
            'json'       => ['desc' => 'رمزگذاری و خواندن JSON', 'required' => true],
            'openssl'    => ['desc' => 'پشتیبانی رمزنگاری و ارتباط امن', 'required' => true],
            'fileinfo'   => ['desc' => 'تشخیص نوع فایل‌ها', 'required' => true],
            'zip'        => ['desc' => 'آرشیو و بکاپ فشرده', 'required' => true],
            'dom'        => ['desc' => 'تحلیلگر DOM برای اسکن HTML و XML', 'required' => true],
            'libxml'     => ['desc' => 'اعتبارسنجی Sitemap XML', 'required' => true],
            'gd'         => ['desc' => 'تغییر اندازه و تولید WebP تصاویر (اختیاری)', 'required' => false],
        ];

        $extensionsStatus = [];
        foreach ($requiredExts as $ext => $meta) {
            $extensionsStatus[] = [
                'name' => $ext,
                'desc' => $meta['desc'],
                'required' => $meta['required'],
                'loaded' => extension_loaded($ext),
            ];
        }

        $productsDir = $cfg->siteRoot . DIRECTORY_SEPARATOR . 'products';
        $mediaDir = $cfg->siteRoot . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'projects-images';

        $pathsStatus = [
            [
                'label' => 'مسیر ذخیره‌سازی فعال (Storage)',
                'path' => $cfg->storagePath,
                'exists' => is_dir($cfg->storagePath),
                'writable' => is_writable($cfg->storagePath),
                'note' => $cfg->storageIsExternal ? 'خارج از public_html (امنیت حداکثری)' : 'حالت fallback داخل admin/storage با محافظت .htaccess',
            ],
            [
                'label' => 'مسیر پیشنهادی خارج از وب (../ndt-data)',
                'path' => $cfg->externalCandidate,
                'exists' => @is_dir($cfg->externalCandidate),
                'writable' => @is_dir($cfg->externalCandidate) ? @is_writable($cfg->externalCandidate) : @is_writable(dirname($cfg->siteRoot)),
                'note' => $cfg->storageIsExternal ? 'فعال و در حال استفاده' : 'در دسترس نیست (' . $cfg->storageReason . ')',
            ],
            [
                'label' => 'پوشهٔ لاگ خطاها (Logs)',
                'path' => $cfg->logsPath,
                'exists' => is_dir($cfg->logsPath),
                'writable' => is_writable($cfg->logsPath),
                'note' => 'ثبت امن خطاهای داخلی سرور و استثناها',
            ],
            [
                'label' => 'پوشهٔ اسنپ‌شات‌های انتشار (Snapshots)',
                'path' => $cfg->snapshotsPath,
                'exists' => is_dir($cfg->snapshotsPath),
                'writable' => is_writable($cfg->snapshotsPath),
                'note' => 'نگهداری تا ۳۰ نسخه برای بازگشت یک‌کلیکی (Rollback)',
            ],
            [
                'label' => 'پوشهٔ قفل‌های همزمانی (Locks)',
                'path' => $cfg->locksPath,
                'exists' => is_dir($cfg->locksPath),
                'writable' => is_writable($cfg->locksPath),
                'note' => 'جلوگیری از تداخل نوشتن هم‌زمان فایل‌ها',
            ],
            [
                'label' => 'پوشهٔ پشتیبان‌ها (Backups)',
                'path' => $cfg->backupsPath,
                'exists' => is_dir($cfg->backupsPath),
                'writable' => is_writable($cfg->backupsPath),
                'note' => 'نگهداری چرخشی تا ۳۰ نسخه از هر فایل',
            ],
            [
                'label' => 'پوشهٔ صفحات محصولات (products/)',
                'path' => $productsDir,
                'exists' => is_dir($productsDir),
                'writable' => is_dir($productsDir) ? is_writable($productsDir) : is_writable($cfg->siteRoot),
                'note' => 'خروجی HTML صفحات محصول هنگام انتشار',
            ],
            [
                'label' => 'پوشهٔ تصاویر پروژه (assets/projects-images/)',
                'path' => $mediaDir,
                'exists' => is_dir($mediaDir),
                'writable' => is_dir($mediaDir) ? is_writable($mediaDir) : is_writable($cfg->siteRoot . DIRECTORY_SEPARATOR . 'assets'),
                'note' => 'محل ذخیرهٔ تصاویر آپلودشدهٔ کتابخانه رسانه',
            ],
            [
                'label' => 'فایل sitemap.xml در ریشهٔ سایت',
                'path' => $cfg->siteRoot . DIRECTORY_SEPARATOR . 'sitemap.xml',
                'exists' => is_file($cfg->siteRoot . DIRECTORY_SEPARATOR . 'sitemap.xml'),
                'writable' => is_file($cfg->siteRoot . DIRECTORY_SEPARATOR . 'sitemap.xml')
                    ? is_writable($cfg->siteRoot . DIRECTORY_SEPARATOR . 'sitemap.xml')
                    : is_writable($cfg->siteRoot),
                'note' => 'نوشتن فقط از طریق SafeWriter اتمیک',
            ],
            [
                'label' => 'فایل robots.txt در ریشهٔ سایت',
                'path' => $cfg->siteRoot . DIRECTORY_SEPARATOR . 'robots.txt',
                'exists' => is_file($cfg->siteRoot . DIRECTORY_SEPARATOR . 'robots.txt'),
                'writable' => is_file($cfg->siteRoot . DIRECTORY_SEPARATOR . 'robots.txt')
                    ? is_writable($cfg->siteRoot . DIRECTORY_SEPARATOR . 'robots.txt')
                    : is_writable($cfg->siteRoot),
                'note' => 'نوشتن فقط از طریق SafeWriter اتمیک',
            ],
        ];

        $tehranNow = new DateTimeImmutable('now', new DateTimeZone('Asia/Tehran'));
        $serverTz = date_default_timezone_get();
        $configuredTz = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';
        $logInfo = $this->app->logger->tailCurrentLog(50);
        $debugMode = $this->app->db->getSetting('debug_mode', '0') === '1';
        $selfTests = $this->runSystemSelfTest();

        echo $this->app->view->render('system', [
            'pageTitle' => 'بررسی سیستم',
            'activeNav' => 'system',
            'activeTab' => 'system',
            'user' => $this->app->auth->currentUser(),
            'timezone' => $configuredTz,
            'phpVersion' => PHP_VERSION,
            'phpOk' => version_compare(PHP_VERSION, '8.1.0', '>='),
            'serverSoftware' => (string) ($_SERVER['SERVER_SOFTWARE'] ?? 'نامشخص'),
            'isHttps' => $cfg->isHttps(),
            'passwordAlgo' => defined('PASSWORD_ARGON2ID') ? 'ARGON2ID' : 'BCRYPT (cost >= 12)',
            'extensionsStatus' => $extensionsStatus,
            'pathsStatus' => $pathsStatus,
            'setupLocked' => $cfg->isSetupLocked(),
            'tehranJalali' => JalaliDate::formatDateTime($tehranNow->getTimestamp(), 'Asia/Tehran', true),
            'tehranGregorian' => $tehranNow->format('Y-m-d H:i:s'),
            'serverTz' => $serverTz,
            'configuredTz' => $configuredTz,
            'sqliteVersion' => (string) $this->app->db->pdo()->query('SELECT sqlite_version()')->fetchColumn(),
            'logInfo' => $logInfo,
            'debugMode' => $debugMode,
            'selfTests' => $selfTests,
        ]);
    }

    /**
     * Read-only health & route self-test (no DB/file writes).
     *
     * @return array<int, array{group: string, name: string, ok: bool, detail: string}>
     */
    private function runSystemSelfTest(): array
    {
        $results = [];
        $cfg = $this->app->config;
        $pdo = $this->app->db->pdo();

        // 1. Config viewsPath
        $results[] = [
            'group' => 'پیکربندی',
            'name' => 'Config::$viewsPath',
            'ok' => is_dir($cfg->viewsPath),
            'detail' => is_dir($cfg->viewsPath) ? 'مسیر views معتبر است' : 'مسیر views یافت نشد',
        ];

        // 2. Database tables & migration version
        $existingTables = [];
        try {
            $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'");
            $existingTables = $stmt ? $stmt->fetchAll(\PDO::FETCH_COLUMN) : [];
        } catch (\Throwable $e) {
            $existingTables = [];
        }
        $requiredTables = [
            'migrations', 'users', 'device_tokens', 'login_attempts',
            'settings', 'audit_logs', 'page_registry',
            'categories', 'products', 'articles', 'article_revisions',
            'media', 'region_state', 'publish_log', 'redirects',
            'slot_edits', 'page_meta', 'global_settings',
            'inquiries', 'inquiry_events', 'inquiry_rate_limits',
        ];
        $missingTables = array_values(array_diff($requiredTables, $existingTables));
        $results[] = [
            'group' => 'پایگاه‌داده',
            'name' => 'جدول‌های SQLite (فاز ۱ تا ۵ + درخواست‌ها)',
            'ok' => $missingTables === [],
            'detail' => $missingTables === []
                ? 'هر ' . JalaliDate::toPersianDigits(count($requiredTables)) . ' جدول موجود است'
                : 'جدول(های) ناموجود: ' . implode('، ', $missingTables),
        ];

        $maxMigration = 0;
        try {
            $maxMigration = (int) $pdo->query('SELECT COALESCE(MAX(version), 0) FROM migrations')->fetchColumn();
        } catch (\Throwable $e) {
            $maxMigration = 0;
        }
        $results[] = [
            'group' => 'پایگاه‌داده',
            'name' => 'نسخهٔ Migration',
            'ok' => $maxMigration >= 8,
            'detail' => 'نسخهٔ فعلی: ' . JalaliDate::toPersianDigits($maxMigration),
        ];

        $userCols = [];
        try {
            foreach ($pdo->query('PRAGMA table_info(users)')->fetchAll(\PDO::FETCH_ASSOC) as $col) {
                $userCols[] = (string) ($col['name'] ?? '');
            }
        } catch (\Throwable) {
            $userCols = [];
        }
        $missingUserCols = array_values(array_diff(['totp_secret', 'totp_enabled', 'recovery_codes_json'], $userCols));
        $results[] = [
            'group' => 'پایگاه‌داده',
            'name' => 'ستون‌های امنیتی 2FA در جدول users',
            'ok' => $missingUserCols === [],
            'detail' => $missingUserCols === []
                ? 'ستون‌های TOTP و کد بازیابی موجود است'
                : 'ستون(های) ناموجود: ' . implode('، ', $missingUserCols),
        ];

        // 3. Class-Map & Autoload checks
        $missingClasses = [];
        foreach (Bootstrap::classMap() as $fqcn => $relPath) {
            $abs = $cfg->adminRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relPath);
            if (!is_file($abs) || (!class_exists($fqcn) && !interface_exists($fqcn))) {
                $missingClasses[] = $fqcn;
            }
        }
        $results[] = [
            'group' => 'کلاس‌ها (CLASS_MAP)',
            'name' => 'بارگذاری خودکار کلاس‌ها و قراردادها',
            'ok' => $missingClasses === [],
            'detail' => $missingClasses === []
                ? 'هر ' . JalaliDate::toPersianDigits(count(Bootstrap::classMap())) . ' کلاس/رابط قابل بارگذاری است'
                : 'مورد(های) ناموفق: ' . implode('، ', $missingClasses),
        ];

        // 4. Registered routes & controller methods
        $registered = $this->app->router->registeredRoutes();
        $expectedRoutes = [
            'setup', 'login', 'reset-password', 'logout',
            'dashboard', 'inquiries', 'products', 'articles', 'media', 'content', 'global',
            'publish', 'quality', 'backup',
            'sitemap', 'security', 'settings', 'system', 'audit',
        ];
        foreach ($expectedRoutes as $routeName) {
            $meta = $registered[$routeName] ?? null;
            if ($meta === null) {
                $results[] = [
                    'group' => 'مسیرها (Routes)',
                    'name' => '?p=' . $routeName,
                    'ok' => false,
                    'detail' => 'مسیر در index.php ثبت نشده است',
                ];
                continue;
            }
            $routeMeta = is_array($meta['meta'] ?? null) ? $meta['meta'] : $meta;
            $ctrl = (string) ($routeMeta['controller'] ?? '');
            $method = (string) ($routeMeta['method'] ?? '');
            $ok = $ctrl !== '' && $method !== '' && class_exists($ctrl) && method_exists($ctrl, $method);
            $results[] = [
                'group' => 'مسیرها (Routes)',
                'name' => '?p=' . $routeName,
                'ok' => $ok,
                'detail' => $ok
                    ? basename(str_replace('\\', '/', $ctrl)) . '::' . $method . '()'
                    : 'کنترلر یا متد نامعتبر (' . $ctrl . '::' . $method . ')',
            ];
        }

        // 5. Key view templates & cron entrypoint
        $requiredViews = [
            'layout.php', 'error.php', 'auth.php', 'dashboard.php', 'inquiries.php',
            'products.php', 'product-edit.php', 'product-page.template.php',
            'articles.php', 'article-edit.php', 'article-page.template.php',
            'media.php', 'content.php', 'global.php', 'publish.php', 'quality.php', 'backup.php',
            'sitemap.php', 'settings.php', 'system.php',
        ];
        $missingViews = [];
        foreach ($requiredViews as $vf) {
            if (!is_file($cfg->viewsPath . DIRECTORY_SEPARATOR . $vf)) {
                $missingViews[] = $vf;
            }
        }
        $results[] = [
            'group' => 'قالب‌ها (Views)',
            'name' => 'فایل‌های قالب پنل و رندر صفحات',
            'ok' => $missingViews === [],
            'detail' => $missingViews === []
                ? 'هر ' . JalaliDate::toPersianDigits(count($requiredViews)) . ' قالب موجود است'
                : 'قالب(های) ناموجود: ' . implode('، ', $missingViews),
        ];

        $cronExists = is_file($cfg->adminRoot . DIRECTORY_SEPARATOR . 'cron.php');
        $results[] = [
            'group' => 'پیکربندی',
            'name' => 'نقطهٔ ورود زمان‌بندی (cron.php)',
            'ok' => $cronExists,
            'detail' => $cronExists ? 'فایل admin/cron.php موجود است' : 'فایل cron.php یافت نشد',
        ];

        return $results;
    }

    public function audit(): void
    {
        $actionFilter = trim((string) ($_GET['action'] ?? ''));
        $search = trim((string) ($_GET['q'] ?? ''));
        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';

        if (trim((string) ($_GET['export'] ?? '')) === 'csv') {
            $exportLogs = $this->app->audit->latest(2000, $actionFilter, $search);
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="ndt-audit-' . gmdate('Ymd-His') . '.csv"');
            header('X-Content-Type-Options: nosniff');

            $out = fopen('php://output', 'wb');
            if ($out !== false) {
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['ID', 'Username', 'Action', 'TargetType', 'TargetID', 'IP', 'CreatedAt_UTC', 'CreatedAt_Jalali', 'Details']);
                foreach ($exportLogs as $row) {
                    $cells = [
                        (string) ($row['id'] ?? ''),
                        (string) ($row['username'] ?? ''),
                        (string) ($row['action'] ?? ''),
                        (string) ($row['target_type'] ?? ''),
                        (string) ($row['target_id'] ?? ''),
                        (string) ($row['ip_address'] ?? ''),
                        (string) ($row['created_at'] ?? ''),
                        JalaliDate::formatDateTime((string) ($row['created_at'] ?? ''), $timezone, false),
                        (string) ($row['details_json'] ?? ''),
                    ];
                    fputcsv($out, array_map([$this, 'sanitizeCsvCell'], $cells));
                }
                fclose($out);
            }
            exit;
        }

        $logs = $this->app->audit->latest(150, $actionFilter, $search);
        $actions = $this->app->audit->distinctActions();

        echo $this->app->view->render('system', [
            'pageTitle' => 'گزارش فعالیت‌ها (Audit Log)',
            'activeNav' => 'audit',
            'activeTab' => 'audit',
            'user' => $this->app->auth->currentUser(),
            'timezone' => $timezone,
            'logs' => $logs,
            'actions' => $actions,
            'actionFilter' => $actionFilter,
            'search' => $search,
        ]);
    }

    private function handlePasswordChange(int $userId, string $redirectRoute): never
    {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        if ($new !== $confirm) {
            Flash::add('error', 'تکرار رمز عبور جدید با رمز واردشده مطابقت ندارد.');
        } else {
            $res = $this->app->auth->changePassword($userId, $current, $new);
            if ($res['ok']) {
                Flash::add('success', 'رمز عبور با موفقیت تغییر یافت و همهٔ دستگاه‌های دیگر بهصورت خودکار خارج شدند.');
            } else {
                Flash::add('error', $res['error'] ?? 'تغییر رمز عبور ناموفق بود.');
            }
        }
        $this->app->router->redirect(Router::url($this->app->config, $redirectRoute));
    }

    private function handleUsernameChange(int $userId, string $redirectRoute): never
    {
        $newUsername = trim((string) ($_POST['new_username'] ?? ''));
        $currentPw = (string) ($_POST['current_password'] ?? '');
        $res = $this->app->auth->changeUsername($userId, $newUsername, $currentPw);
        if (!empty($res['ok'])) {
            Flash::add('success', 'نام کاربری با موفقیت به «' . $newUsername . '» تغییر یافت.');
        } else {
            Flash::add('error', (string) ($res['error'] ?? 'تغییر نام کاربری ناموفق بود.'));
        }
        $this->app->router->redirect(Router::url($this->app->config, $redirectRoute));
    }

    /**
     * Prevent spreadsheet formula injection (=, +, -, @, tab, CR) on CSV export.
     */
    private function sanitizeCsvCell(string $val): string
    {
        if ($val !== '' && strpbrk($val[0], "=+-@\t\r") !== false) {
            return "'" . $val;
        }
        return $val;
    }

    /**
     * @param array<string, mixed> $user
     * @return array<int, array{label: string, ok: bool, level: string, detail: string}>
     */
    private function buildSecurityChecklist(array $user): array
    {
        $cfg = $this->app->config;
        $storageHtaccess = is_file($cfg->adminRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . '.htaccess');
        $dbPerms = @fileperms($cfg->dbPath);
        $dbWorldReadable = is_int($dbPerms) ? (($dbPerms & 0x0004) !== 0) : false;

        $residualPlaceholders = 0;
        foreach ($this->app->textSlots->discoverEditableTargets(true) as $rp) {
            $raw = $this->app->writer->readSiteFile($rp) ?? '';
            if ($raw === '' || (str_ends_with($rp, '.html') && $this->app->textSlots->isStarterStubHtml($raw))) {
                continue;
            }
            if (preg_match('/\[PLACEHOLDER_[A-Z0-9_]+\]|YOUR-DOMAIN\.com/i', $raw)) {
                $residualPlaceholders++;
            }
        }

        return [
            [
                'label' => 'قفل نصب اولیه (setup.lock)',
                'ok' => $cfg->isSetupLocked(),
                'level' => $cfg->isSetupLocked() ? 'ok' : 'err',
                'detail' => $cfg->isSetupLocked() ? 'فعال' : 'setup.lock وجود ندارد',
            ],
            [
                'label' => 'محافظت پوشهٔ ذخیره‌سازی',
                'ok' => $cfg->storageIsExternal || $storageHtaccess,
                'level' => $cfg->storageIsExternal ? 'ok' : ($storageHtaccess ? 'ok' : 'err'),
                'detail' => $cfg->storageIsExternal ? 'خارج از public_html (../ndt-data)' : ($storageHtaccess ? 'محافظت با admin/storage/.htaccess' : 'محافظت .htaccess یافت نشد'),
            ],
            [
                'label' => 'سطح دسترسی فایل SQLite',
                'ok' => !$dbWorldReadable,
                'level' => !$dbWorldReadable ? 'ok' : 'warn',
                'detail' => is_int($dbPerms) ? sprintf('مجوز %o', $dbPerms & 0777) : 'نامشخص',
            ],
            [
                'label' => 'ارتباط امن HTTPS',
                'ok' => $cfg->isHttps(),
                'level' => $cfg->isHttps() ? 'ok' : 'warn',
                'detail' => $cfg->isHttps() ? 'فعال' : 'در این درخواست HTTPS تشخیص داده نشد',
            ],
            [
                'label' => 'خاموش‌بودن Debug Mode',
                'ok' => $this->app->db->getSetting('debug_mode', '0') !== '1',
                'level' => $this->app->db->getSetting('debug_mode', '0') !== '1' ? 'ok' : 'warn',
                'detail' => $this->app->db->getSetting('debug_mode', '0') !== '1' ? 'خاموش (امن)' : 'روشن — در محیط تولید خاموش کنید',
            ],
            [
                'label' => 'احراز هویت دوعاملی (2FA TOTP)',
                'ok' => !empty($user['totp_enabled']),
                'level' => !empty($user['totp_enabled']) ? 'ok' : 'info',
                'detail' => !empty($user['totp_enabled']) ? 'فعال' : 'غیرفعال (اختیاری)',
            ],
            [
                'label' => 'عبارات نمونهٔ باقیمانده (PLACEHOLDER / YOUR-DOMAIN)',
                'ok' => $residualPlaceholders === 0,
                'level' => $residualPlaceholders === 0 ? 'ok' : 'warn',
                'detail' => $residualPlaceholders === 0 ? 'هیچ موردی باقی نمانده' : JalaliDate::toPersianDigits($residualPlaceholders) . ' فایل حاوی عبارت نمونه است',
            ],
        ];
    }
}
