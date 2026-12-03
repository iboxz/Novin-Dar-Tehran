<?php
declare(strict_types=1);

require_once __DIR__ . '/core/Bootstrap.php';

use NdtAdmin\Core\Bootstrap;
use NdtAdmin\Modules\ArticlesController;
use NdtAdmin\Modules\AuthController;
use NdtAdmin\Modules\ContentController;
use NdtAdmin\Modules\DashboardController;
use NdtAdmin\Modules\InquiriesController;
use NdtAdmin\Modules\MediaController;
use NdtAdmin\Modules\ProductsController;
use NdtAdmin\Modules\PublishController;
use NdtAdmin\Modules\SettingsController;
use NdtAdmin\Modules\SitemapController;

$app = Bootstrap::boot(true);

$routes = [
    'setup'          => [AuthController::class,      'setup',         false],
    'login'          => [AuthController::class,      'login',         false],
    'reset-password' => [AuthController::class,      'resetPassword', false],
    'logout'         => [AuthController::class,      'logout',        true],
    'dashboard'      => [DashboardController::class, 'index',         true],
    'inquiries'      => [InquiriesController::class, 'index',         true],
    'products'       => [ProductsController::class,  'index',         true],
    'articles'       => [ArticlesController::class,  'index',         true],
    'media'          => [MediaController::class,     'index',         true],
    'content'        => [ContentController::class,   'index',         true],
    'global'         => [ContentController::class,   'globalProfile', true],
    'publish'        => [PublishController::class,   'index',         true],
    'quality'        => [PublishController::class,   'quality',       true],
    'backup'         => [PublishController::class,   'backup',        true],
    'sitemap'        => [SitemapController::class,   'index',         true],
    'security'       => [SettingsController::class,  'security',      true],
    'settings'       => [SettingsController::class,  'settings',      true],
    'system'         => [SettingsController::class,  'system',        true],
    'audit'          => [SettingsController::class,  'audit',         true],
];

foreach ($routes as $name => [$controllerClass, $method, $requiresAuth]) {
    $app->router->register(
        $name,
        static fn () => (new $controllerClass($app))->$method(),
        $requiresAuth,
        ['controller' => $controllerClass, 'method' => $method]
    );
}

$app->router->dispatch();
