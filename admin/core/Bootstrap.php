<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

/**
 * Bootstrap container initializing explicit class-map autoloading, security headers,
 * timezone, database migrations, and core services without Composer.
 */
final class Bootstrap
{
    /**
     * Explicit Class -> File map supporting multiple classes per merged file.
     * Relative to adminRoot.
     */
    private const CLASS_MAP = [
        // Core
        'NdtAdmin\\Core\\Bootstrap'                      => 'core/Bootstrap.php',
        'NdtAdmin\\Core\\Config'                         => 'core/Config.php',
        'NdtAdmin\\Core\\StorageResolver'                => 'core/Config.php',
        'NdtAdmin\\Core\\Database'                       => 'core/Database.php',
        'NdtAdmin\\Core\\Migrator'                       => 'core/Database.php',
        'NdtAdmin\\Core\\Logger'                         => 'core/Logger.php',
        'NdtAdmin\\Core\\AuditLog'                       => 'core/Logger.php',
        'NdtAdmin\\Core\\Csrf'                           => 'core/Support.php',
        'NdtAdmin\\Core\\Flash'                          => 'core/Support.php',
        'NdtAdmin\\Core\\Validator'                      => 'core/Support.php',
        'NdtAdmin\\Core\\JalaliDate'                     => 'core/Support.php',
        'NdtAdmin\\Core\\Router'                         => 'core/Http.php',
        'NdtAdmin\\Core\\View'                           => 'core/Http.php',
        'NdtAdmin\\Core\\Auth'                           => 'core/Auth.php',
        'NdtAdmin\\Core\\SafeWriter'                     => 'core/SafeWriter.php',
        'NdtAdmin\\Core\\Registry'                       => 'core/Registry.php',
        'NdtAdmin\\Core\\Sitemap'                           => 'core/Sitemap.php',
        'NdtAdmin\\Core\\ProductStore'                      => 'core/ProductStore.php',
        'NdtAdmin\\Core\\ArticleStore'                      => 'core/ArticleStore.php',
        'NdtAdmin\\Core\\BlockRegistry'                     => 'core/BlockRegistry.php',
        'NdtAdmin\\Core\\Media'                             => 'core/Media.php',
        'NdtAdmin\\Core\\Generator'                         => 'core/Generator.php',
        'NdtAdmin\\Core\\TextSlots'                         => 'core/TextSlots.php',
        'NdtAdmin\\Core\\GlobalContent'                     => 'core/GlobalContent.php',
        'NdtAdmin\\Core\\Publisher'                         => 'core/Publisher.php',
        'NdtAdmin\\Core\\Seo'                               => 'core/Seo.php',
        'NdtAdmin\\Core\\Backup'                            => 'core/Backup.php',
        'NdtAdmin\\Core\\InquiryStore'                      => 'core/InquiryStore.php',
        'NdtAdmin\\Core\\InquiryRateLimitException'          => 'core/InquiryStore.php',
        'NdtAdmin\\Core\\Contracts\\ContentStoreInterface'  => 'core/Contracts.php',
        'NdtAdmin\\Core\\Contracts\\GeneratorInterface'     => 'core/Contracts.php',

        // Modules
        'NdtAdmin\\Modules\\AuthController'                 => 'modules/AuthController.php',
        'NdtAdmin\\Modules\\DashboardController'            => 'modules/DashboardController.php',
        'NdtAdmin\\Modules\\ProductsController'             => 'modules/ProductsController.php',
        'NdtAdmin\\Modules\\ArticlesController'             => 'modules/ArticlesController.php',
        'NdtAdmin\\Modules\\InquiriesController'            => 'modules/InquiriesController.php',
        'NdtAdmin\\Modules\\MediaController'                => 'modules/MediaController.php',
        'NdtAdmin\\Modules\\ContentController'              => 'modules/ContentController.php',
        'NdtAdmin\\Modules\\PublishController'              => 'modules/PublishController.php',
        'NdtAdmin\\Modules\\SitemapController'              => 'modules/SitemapController.php',
        'NdtAdmin\\Modules\\SettingsController'             => 'modules/SettingsController.php',
    ];

    public readonly Config $config;
    public readonly Database $db;
    public readonly Logger $logger;
    public readonly AuditLog $audit;
    public readonly SafeWriter $writer;
    public readonly Registry $registry;
    public readonly Sitemap $sitemap;
    public readonly ProductStore $products;
    public readonly ArticleStore $articles;
    public readonly Media $media;
    public readonly Generator $generator;
    public readonly TextSlots $textSlots;
    public readonly GlobalContent $globalContent;
    public readonly Publisher $publisher;
    public readonly Seo $seo;
    public readonly Backup $backup;
    public readonly InquiryStore $inquiries;
    public readonly Auth $auth;
    public readonly View $view;
    public readonly Router $router;

    private static bool $autoloadRegistered = false;

    public static function boot(bool $runMigrations = true): self
    {
        self::registerAutoloader();
        self::sendSecurityHeaders();

        $app = new self();
        if ($runMigrations) {
            (new Migrator($app->db))->migrate();
            $tz = $app->db->getSetting('timezone', Config::DEFAULT_TIMEZONE) ?: Config::DEFAULT_TIMEZONE;
            if (in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
                date_default_timezone_set($tz);
            } else {
                date_default_timezone_set(Config::DEFAULT_TIMEZONE);
            }
        } else {
            date_default_timezone_set(Config::DEFAULT_TIMEZONE);
        }

        $app->auth->initSession();
        return $app;
    }

    /**
     * Lightweight boot for public submission endpoints without starting admin sessions.
     */
    public static function bootPublic(bool $runMigrations = true): self
    {
        self::registerAutoloader();

        $app = new self();
        if ($runMigrations) {
            (new Migrator($app->db))->migrate();
            $tz = $app->db->getSetting('timezone', Config::DEFAULT_TIMEZONE) ?: Config::DEFAULT_TIMEZONE;
            if (in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
                date_default_timezone_set($tz);
            } else {
                date_default_timezone_set(Config::DEFAULT_TIMEZONE);
            }
        } else {
            date_default_timezone_set(Config::DEFAULT_TIMEZONE);
        }

        return $app;
    }

    private function __construct()
    {
        $this->config = new Config();
        $this->db = new Database($this->config);
        $this->logger = new Logger($this->config);
        $this->audit = new AuditLog($this->db, $this->config);
        $this->writer = new SafeWriter($this->config, $this->logger);
        $this->registry = new Registry($this->config, $this->db, $this->logger);
        $this->sitemap = new Sitemap($this->config, $this->db, $this->registry, $this->writer, $this->audit, $this->logger);
        $this->media = new Media($this->config, $this->db, $this->writer, $this->logger);
        $this->products = new ProductStore($this->config, $this->db, $this->audit, $this->logger);
        $this->articles = new ArticleStore($this->config, $this->db, $this->audit, $this->logger);
        $this->generator = new Generator($this->config, $this->db, $this->products, $this->articles, $this->writer, $this->registry, $this->sitemap, $this->audit, $this->logger);
        $this->textSlots = new TextSlots($this->config, $this->db, $this->writer);
        $this->globalContent = new GlobalContent($this->config, $this->db, $this->writer, $this->audit, $this->logger);
        $this->publisher = new Publisher(
            $this->config,
            $this->db,
            $this->writer,
            $this->products,
            $this->articles,
            $this->generator,
            $this->textSlots,
            $this->globalContent,
            $this->registry,
            $this->sitemap,
            $this->audit,
            $this->logger
        );
        $this->seo = new Seo(
            $this->config,
            $this->db,
            $this->writer,
            $this->products,
            $this->articles,
            $this->globalContent,
            $this->textSlots,
            $this->generator,
            $this->media,
            $this->registry,
            $this->audit,
            $this->logger
        );
        $this->publisher->setSeo($this->seo);
        $this->backup = new Backup($this->config, $this->db, $this->writer, $this->audit, $this->logger);
        $this->inquiries = new InquiryStore($this->config, $this->db, $this->audit, $this->logger);
        $this->auth = new Auth($this->config, $this->db, $this->logger, $this->audit);
        $this->view = new View($this->config, $this->db);
        $this->router = new Router($this->config, $this->auth, $this->view, $this->logger, $this->db);
    }

    /**
     * @return array<string, string>
     */
    public static function classMap(): array
    {
        return self::CLASS_MAP;
    }

    public static function registerAutoloader(): void
    {
        if (self::$autoloadRegistered) {
            return;
        }
        self::$autoloadRegistered = true;

        $adminRoot = dirname(__DIR__);
        spl_autoload_register(static function (string $class) use ($adminRoot): void {
            $rel = self::CLASS_MAP[$class] ?? null;
            if ($rel !== null) {
                $file = $adminRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
                if (is_file($file)) {
                    require_once $file;
                }
            }
        });
    }

    public static function sendSecurityHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        $isPreviewIframe = (($_GET['p'] ?? '') === 'content' && ($_GET['action'] ?? '') === 'preview_iframe');
        $frameOption = $isPreviewIframe ? 'SAMEORIGIN' : 'DENY';
        $frameAncestor = $isPreviewIframe ? "'self'" : "'none'";

        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('X-Frame-Options: ' . $frameOption);
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=(), usb=()');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors {$frameAncestor}; base-uri 'self'; object-src 'none'");
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }
}
