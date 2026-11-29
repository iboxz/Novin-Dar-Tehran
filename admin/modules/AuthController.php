<?php
declare(strict_types=1);

namespace NdtAdmin\Modules;

use NdtAdmin\Core\Auth;
use NdtAdmin\Core\Bootstrap;
use NdtAdmin\Core\Config;
use NdtAdmin\Core\Flash;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\Validator;

/**
 * Handles one-time setup, login, logout, and file-token password recovery.
 */
final class AuthController
{
    public function __construct(private readonly Bootstrap $app)
    {
    }

    public function setup(): void
    {
        $config = $this->app->config;
        $isLocked = $config->isSetupLocked() || $this->app->auth->hasAnyUser();
        if ($isLocked) {
            http_response_code(403);
            echo $this->app->view->render('auth', [
                'mode' => 'setup',
                'pageTitle' => 'نصب اولیه قفل شده است',
                'locked' => true,
                'errors' => [],
                'old' => [],
                'storagePath' => $config->storagePath,
                'storageIsExternal' => $config->storageIsExternal,
                'storageWritable' => $config->storageIsWritable,
            ], false);
            return;
        }

        $scheme = $config->isHttps() ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'example.com');
        $suggestedBaseUrl = $scheme . '://' . $host . $config->siteBaseUrlPath;

        $errors = [];
        $old = [
            'username' => '',
            'base_url' => $suggestedBaseUrl,
            'timezone' => Config::DEFAULT_TIMEZONE,
        ];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $confirm = (string) ($_POST['password_confirm'] ?? '');
            $baseUrl = Validator::normalizeBaseUrl((string) ($_POST['base_url'] ?? ''));
            $timezone = trim((string) ($_POST['timezone'] ?? Config::DEFAULT_TIMEZONE));

            $old['username'] = $username;
            $old['base_url'] = $baseUrl;
            $old['timezone'] = $timezone;

            if (!$config->storageIsWritable) {
                $errors[] = 'مسیر ذخیره‌سازی (' . $config->storagePath . ') قابل نوشتن نیست. دسترسی پوشه را در File Manager بررسی کنید.';
            }
            if ($err = Validator::validateUsername($username)) {
                $errors[] = $err;
            }
            if ($err = Validator::validateStrongPassword($password)) {
                $errors[] = $err;
            }
            if ($password !== $confirm) {
                $errors[] = 'تکرار رمز عبور با رمز واردشده مطابقت ندارد.';
            }
            if ($err = Validator::validateBaseUrl($baseUrl)) {
                $errors[] = $err;
            }
            if ($err = Validator::validateTimezone($timezone)) {
                $errors[] = $err;
            }

            if ($errors === []) {
                $pdo = $this->app->db->pdo();
                $pdo->beginTransaction();
                try {
                    $now = gmdate('Y-m-d\TH:i:s\Z');
                    $stmt = $pdo->prepare(
                        'INSERT INTO users (username, password_hash, role, password_changed_at, created_at, updated_at)
                         VALUES (:username, :hash, :role, :pca, :cat, :uat)'
                    );
                    $stmt->execute([
                        ':username' => $username,
                        ':hash' => Auth::hashPassword($password),
                        ':role' => 'admin',
                        ':pca' => $now,
                        ':cat' => $now,
                        ':uat' => $now,
                    ]);
                    $userId = (int) $pdo->lastInsertId();

                    $this->app->db->setSetting('base_url', $baseUrl);
                    $this->app->db->setSetting('timezone', $timezone);
                    $this->app->db->setSetting('site_name', 'نوین درب تهران');
                    $this->app->db->setSetting('installed_at', $now);

                    $pdo->commit();

                    $this->app->registry->scan();

                    $lockPayload = json_encode([
                        'locked' => true,
                        'installed_at' => $now,
                        'install_id' => bin2hex(random_bytes(16)),
                        'php_version' => PHP_VERSION,
                        'storage_mode' => $config->storageIsExternal ? 'external' : 'fallback',
                    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

                    $tmpLock = $config->storagePath . DIRECTORY_SEPARATOR . '.setup.lock.tmp.' . bin2hex(random_bytes(4));
                    if (@file_put_contents($tmpLock, (string) $lockPayload, LOCK_EX) === false) {
                        throw new \RuntimeException('امکان ایجاد فایل قفل setup.lock وجود ندارد.');
                    }
                    @chmod($tmpLock, 0640);
                    if (!@rename($tmpLock, $config->lockFilePath)) {
                        @unlink($tmpLock);
                        throw new \RuntimeException('نهایی‌سازی فایل قفل setup.lock ناموفق بود.');
                    }

                    $this->app->audit->record($userId, $username, 'initial_setup_completed', 'system', 'setup.lock', [
                        'base_url' => $baseUrl,
                        'timezone' => $timezone,
                        'storage_external' => $config->storageIsExternal,
                    ]);
                    $this->app->logger->info('setup', 'Initial setup completed and locked', ['username' => $username]);

                    session_regenerate_id(true);
                    Flash::add('success', 'نصب اولیه با موفقیت انجام و مسیر نصب قفل شد. اکنون با حساب مدیر وارد شوید.');
                    $this->app->router->redirect(Router::url($config, 'login'));
                } catch (\Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errors[] = 'خطا در تکمیل نصب: ' . $e->getMessage();
                }
            }
        }

        echo $this->app->view->render('auth', [
            'mode' => 'setup',
            'pageTitle' => 'راه‌اندازی اولیهٔ پنل مدیریت',
            'locked' => false,
            'errors' => $errors,
            'old' => $old,
            'storagePath' => $config->storagePath,
            'storageIsExternal' => $config->storageIsExternal,
            'storageWritable' => $config->storageIsWritable,
        ], false);
    }

    public function login(): void
    {
        $error = null;
        $username = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $step = trim((string) ($_POST['login_step'] ?? 'password'));

            if ($step === 'cancel_2fa') {
                $this->app->auth->clearPending2fa();
                $this->app->router->redirect(Router::url($this->app->config, 'login'));
            } elseif ($step === 'totp') {
                $code = trim((string) ($_POST['totp_code'] ?? ''));
                $result = $this->app->auth->completeTotpLogin($code);
                if (!empty($result['ok'])) {
                    Flash::add('success', 'ورود با احراز هویت دوعاملی تأیید شد. این دستگاه متصل می‌ماند.');
                    $this->app->router->redirect(Router::url($this->app->config, 'dashboard'));
                }
                $error = $result['error'] ?? 'تأیید دوعاملی ناموفق بود.';
            } else {
                $username = trim((string) ($_POST['username'] ?? ''));
                $password = (string) ($_POST['password'] ?? '');

                $result = $this->app->auth->login($username, $password);
                if (!empty($result['ok'])) {
                    Flash::add('success', 'خوش آمدید! این دستگاه برای ورودهای بعدی بهصورت خودکار متصل می‌ماند.');
                    $this->app->router->redirect(Router::url($this->app->config, 'dashboard'));
                }
                if (!empty($result['requires_2fa'])) {
                    $this->app->router->redirect(Router::url($this->app->config, 'login'));
                }
                $error = $result['error'] ?? 'ورود ناموفق بود.';
            }
        }

        echo $this->app->view->render('auth', [
            'mode' => 'login',
            'pageTitle' => 'ورود به پنل مدیریت',
            'error' => $error,
            'username' => $username,
            'pending2fa' => $this->app->auth->hasPending2fa(),
            'resetTokenExists' => is_file($this->app->config->resetTokenPath),
        ], false);
    }

    public function logout(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->app->auth->logout();
            Flash::add('info', 'با موفقیت خارج شدید و توکن این دستگاه باطل شد.');
        }
        $this->app->router->redirect(Router::url($this->app->config, 'login'));
    }

    public function resetPassword(): void
    {
        if ($this->app->auth->authenticate() !== null) {
            $this->app->router->redirect(Router::url($this->app->config, 'security'));
        }

        $error = null;
        $username = '';

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $token = (string) ($_POST['reset_token'] ?? '');
            $newPassword = (string) ($_POST['new_password'] ?? '');
            $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

            if ($newPassword !== $confirmPassword) {
                $error = 'تکرار رمز عبور جدید با رمز واردشده یکسان نیست.';
            } else {
                $res = $this->app->auth->resetWithFileToken($username, $token, $newPassword);
                if ($res['ok']) {
                    Flash::add('success', 'رمز عبور با موفقیت تغییر یافت و همهٔ دستگاه‌های قبلی خارج شدند. اکنون وارد شوید.');
                    $this->app->router->redirect(Router::url($this->app->config, 'login'));
                }
                $error = $res['error'] ?? 'بازیابی رمز عبور ناموفق بود.';
            }
        }

        echo $this->app->view->render('auth', [
            'mode' => 'reset',
            'pageTitle' => 'بازیابی رمز عبور با فایل توکن',
            'error' => $error,
            'username' => $username,
            'tokenFileExists' => is_file($this->app->config->resetTokenPath),
            'tokenPathDisplay' => $this->app->config->resetTokenPath,
        ], false);
    }
}
