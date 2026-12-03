<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use RuntimeException;

// ============================================================================
// Router
// ============================================================================

/**
 * Lightweight Front Controller Router enforcing setup lock, authentication,
 * CSRF validation on all POST mutations, and branded error views.
 */
final class Router
{
    /** @var array<string, array{handler: callable, auth: bool, meta: array<string, mixed>}> */
    private array $routes = [];

    public function __construct(
        private readonly Config $config,
        private readonly Auth $auth,
        private readonly View $view,
        private readonly Logger $logger,
        private readonly ?Database $db = null
    ) {
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function register(string $route, callable $handler, bool $requiresAuth = true, array $meta = []): void
    {
        $this->routes[$route] = [
            'handler' => $handler,
            'auth' => $requiresAuth,
            'meta' => $meta,
        ];
    }

    /**
     * @return array<string, array{auth: bool, meta: array<string, mixed>}>
     */
    public function registeredRoutes(): array
    {
        $out = [];
        foreach ($this->routes as $name => $entry) {
            $out[$name] = [
                'auth' => $entry['auth'],
                'meta' => $entry['meta'],
            ];
        }
        return $out;
    }

    public static function url(Config $config, string $route = 'dashboard', array $params = []): string
    {
        $query = array_merge(['p' => $route], $params);
        return $config->adminBaseUrl . '/index.php?' . http_build_query($query);
    }

    public static function publicPageUrl(Config $config, string $relPath = 'index.html'): string
    {
        $base = rtrim($config->siteBaseUrlPath, '/');
        $clean = ltrim(str_replace('\\', '/', trim($relPath)), '/');
        $clean = (string) preg_replace('/[?#].*$/', '', $clean);

        if ($clean === '' || $clean === 'index.html') {
            $path = ($base !== '' ? $base : '') . '/';
        } elseif ($clean === 'en/index.html' || $clean === 'en' || $clean === 'en/') {
            $path = $base . '/en/';
        } elseif (str_ends_with($clean, '.html')) {
            $path = $base . '/' . substr($clean, 0, -5);
        } elseif (preg_match('/^(products|articles)\/[a-z0-9-]+$/i', $clean)) {
            $path = $base . '/' . $clean;
        } else {
            $path = ($base !== '' ? $base : '') . '/';
        }

        return $path . '?_pub=' . time();
    }

    public function dispatch(): void
    {
        $route = trim((string) ($_GET['p'] ?? ''));

        // Allow explicit error rendering (e.g. Apache ErrorDocument) and setup route before setup lock
        if ($route !== 'setup' && $route !== 'error' && (!$this->config->isSetupLocked() || !$this->auth->hasAnyUser())) {
            $this->redirect($this->config->adminBaseUrl . '/setup.php');
        }

        $user = $route === 'setup' ? null : $this->auth->authenticate();

        if ($route === '') {
            $route = $user !== null ? 'dashboard' : 'login';
        }

        if ($route === 'error') {
            $code = (int) ($_GET['code'] ?? 404);
            if (!in_array($code, [403, 404, 500], true)) {
                $code = 404;
            }
            $this->renderError($code);
            return;
        }

        if (!isset($this->routes[$route])) {
            $this->renderError(404);
            return;
        }

        $entry = $this->routes[$route];

        if ($entry['auth'] && $user === null) {
            Flash::add('warning', 'برای ادامه لطفاً وارد حساب مدیریت شوید.');
            $this->redirect(self::url($this->config, 'login'));
        }

        if ($route === 'login' && $user !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $this->redirect(self::url($this->config, 'dashboard'));
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $submittedCsrf = $_POST['_csrf'] ?? null;
            if (!Csrf::verify(is_string($submittedCsrf) ? $submittedCsrf : null)) {
                $this->logger->warning('csrf', 'CSRF verification failed', ['route' => $route]);
                $this->renderError(403, 'نشست امنیتی فرم معتبر نیست یا منقضی شده است. لطفاً صفحه را تازه کرده و دوباره تلاش کنید.');
                return;
            }
        }

        try {
            ($entry['handler'])();
        } catch (\Throwable $e) {
            $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
            $rawUri = (string) ($_SERVER['REQUEST_URI'] ?? '');
            $sanitizedUri = preg_replace('/([?&](?:token|csrf|_csrf)=)[^&#]+/i', '$1[REDACTED]', $rawUri) ?? $rawUri;

            $this->logger->error('router', 'Unhandled exception on route ' . $route, [
                'exception_class' => $e::class,
                'exception' => $e->getMessage(),
                'file' => basename($e->getFile()) . ':' . $e->getLine(),
                'line' => $e->getLine(),
                'route' => $route,
                'method' => $method,
                'request_uri' => $sanitizedUri,
            ]);
            $this->renderError(500, '', $e);
        }
    }

    public function redirect(string $url): never
    {
        header('Location: ' . $url, true, 302);
        exit;
    }

    public function renderError(int $code, string $customMessage = '', ?\Throwable $exception = null): void
    {
        http_response_code($code);
        $user = $this->auth->currentUser();
        $debugInfo = null;

        if (
            $code === 500
            && $exception !== null
            && $user !== null
            && $this->db !== null
            && $this->db->getSetting('debug_mode', '0') === '1'
        ) {
            $debugInfo = [
                'class' => $exception::class,
                'message' => $this->sanitizeDebugMessage($exception->getMessage()),
                'file' => basename($exception->getFile()),
                'line' => $exception->getLine(),
            ];
        }

        echo $this->view->render('error', [
            'pageTitle' => 'خطای ' . JalaliDate::toPersianDigits($code),
            'errorCode' => in_array($code, [403, 404, 500], true) ? $code : 404,
            'customMessage' => $customMessage,
            'user' => $user,
            'debugInfo' => $debugInfo,
        ], false);
    }

    private function sanitizeDebugMessage(string $message): string
    {
        $clean = str_replace(
            [$this->config->storagePath, $this->config->siteRoot],
            ['[STORAGE]', '[SITE_ROOT]'],
            $message
        );
        return mb_substr($clean, 0, 500, 'UTF-8');
    }
}

// ============================================================================
// View
// ============================================================================

/**
 * Minimal template renderer with escaping helpers by default.
 */
final class View
{
    public function __construct(
        private readonly Config $config,
        private readonly ?Database $db = null
    ) {
    }

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function faNum(string|int|float $value): string
    {
        return JalaliDate::toPersianDigits($value);
    }

    public static function safeUrl(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '' || str_starts_with($trimmed, '/') || str_starts_with($trimmed, '?') || str_starts_with($trimmed, '#')) {
            return $trimmed;
        }
        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        if (in_array($scheme, ['http', 'https'], true)) {
            return $trimmed;
        }
        return '#';
    }

    /**
     * Render a view inside the main admin layout.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $viewName, array $data = [], bool $useLayout = true): string
    {
        $viewFile = $this->resolveViewPath($viewName);
        if (!is_file($viewFile)) {
            throw new RuntimeException('قالب صفحه یافت نشد: ' . $viewName);
        }

        $data['config'] = $this->config;
        $data['flashes'] = $data['flashes'] ?? Flash::consume();

        $content = $this->renderFile($viewFile, $data);

        if (!$useLayout) {
            return $content;
        }

        if (!isset($data['newInquiriesCount'])) {
            $data['newInquiriesCount'] = $this->countNewInquiries();
        }
        $data['content'] = $content;
        $layoutFile = $this->resolveViewPath('layout');
        return $this->renderFile($layoutFile, $data);
    }

    private function countNewInquiries(): int
    {
        if ($this->db === null) {
            return 0;
        }
        try {
            $stmt = $this->db->pdo()->prepare('SELECT COUNT(*) FROM inquiries WHERE status = :st');
            $stmt->execute([':st' => InquiryStore::STATUS_NEW]);
            return (int) $stmt->fetchColumn();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderFile(string $filePath, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            include $filePath;
            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }

    private function resolveViewPath(string $viewName): string
    {
        $clean = str_replace(['..', '\\'], ['', '/'], trim($viewName, '/'));
        return $this->config->viewsPath . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean) . '.php';
    }
}
