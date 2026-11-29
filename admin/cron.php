<?php
declare(strict_types=1);

/**
 * Scheduled Maintenance Entrypoint (Phase 5: Layer B4).
 *
 * Accepts:
 *  - PHP CLI (`php -q /path/to/admin/cron.php`)
 *  - HTTPS/HTTP request with `?token=<cron_token>` verified using timing-safe `hash_equals`
 *
 * Performs:
 *  1) Automated full-site + WAL-safe SQLite Zip backup (14-archive rotation)
 *  2) SQLite integrity_check + cleanup of expired tokens & old login rate limits
 *  3) Registry rescan + Sitemap rebuild (when base_url is configured)
 */

require_once __DIR__ . '/core/Bootstrap.php';

use NdtAdmin\Core\Bootstrap;
use NdtAdmin\Core\Validator;

$isCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg');
if (!$isCli && !headers_sent()) {
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
}

$app = Bootstrap::boot(true);

if (!$app->config->isSetupLocked() || !$app->auth->hasAnyUser()) {
    if (!$isCli) {
        http_response_code(503);
    }
    echo json_encode(['ok' => false, 'error' => 'setup_incomplete'], JSON_UNESCAPED_UNICODE) . "\n";
    exit(1);
}

if (!$isCli) {
    $provided = trim((string) ($_GET['token'] ?? ($_SERVER['HTTP_X_CRON_TOKEN'] ?? '')));
    if (!$app->backup->verifyCronToken($provided)) {
        http_response_code(403);
        $app->logger->warning('cron', 'Unauthorized HTTP cron attempt rejected', ['ip' => $app->config->clientIp()]);
        echo json_encode(['ok' => false, 'error' => 'forbidden'], JSON_UNESCAPED_UNICODE) . "\n";
        exit(1);
    }
}

$report = [
    'ok' => true,
    'started_at' => gmdate('Y-m-d\TH:i:s\Z'),
    'backup' => null,
    'integrity' => null,
    'cleaned_rows' => 0,
    'sitemap' => null,
];

try {
    // 1. Periodic Backup
    $backupRes = $app->backup->createFullBackup(0, 'cron', 'cron');
    $report['backup'] = $backupRes;
    if (empty($backupRes['ok'])) {
        $report['ok'] = false;
    }

    // 2. SQLite Integrity & Expired Rate-Limit / Token Cleanup
    $pdo = $app->db->pdo();
    $integrity = (string) $pdo->query('PRAGMA integrity_check')->fetchColumn();
    $report['integrity'] = $integrity;
    if (strtolower(trim($integrity)) !== 'ok') {
        $report['ok'] = false;
    }

    $cutoff = gmdate('Y-m-d\TH:i:s\Z', time() - 7 * 86400);
    $cleaned = 0;
    $delTokens = $pdo->prepare('DELETE FROM device_tokens WHERE revoked_at IS NOT NULL AND revoked_at < :c');
    $delTokens->execute([':c' => $cutoff]);
    $cleaned += $delTokens->rowCount();

    $delAttempts = $pdo->prepare('DELETE FROM login_attempts WHERE attempted_at < :c');
    $delAttempts->execute([':c' => $cutoff]);
    $cleaned += $delAttempts->rowCount();
    $report['cleaned_rows'] = $cleaned;

    // 3. Registry & Sitemap Sync
    $app->registry->scan();
    $baseUrl = Validator::normalizeBaseUrl((string) $app->db->getSetting('base_url', ''));
    if ($baseUrl !== '' && Validator::validateBaseUrl($baseUrl) === null) {
        $sRes = $app->sitemap->generate($baseUrl, true, 0, 'cron');
        $report['sitemap'] = ['ok' => !empty($sRes['ok']), 'urls' => (int) ($sRes['url_count'] ?? 0)];
    }

    $statusText = ($report['ok'] ? 'موفق' : 'همراه با هشدار')
        . ' — بکاپ: ' . ($backupRes['filename'] ?? ($backupRes['error'] ?? '—'))
        . ' | SQLite: ' . $integrity;

    $app->db->setSetting('last_cron_at', gmdate('Y-m-d\TH:i:s\Z'));
    $app->db->setSetting('last_cron_status', $statusText);
    $app->logger->info('cron', 'Cron run completed', $report);
} catch (\Throwable $e) {
    $report['ok'] = false;
    $report['error'] = $e->getMessage();
    $app->db->setSetting('last_cron_at', gmdate('Y-m-d\TH:i:s\Z'));
    $app->db->setSetting('last_cron_status', 'خطا: ' . $e->getMessage());
    $app->logger->error('cron', 'Cron run failed', ['error' => $e->getMessage()]);
    if (!$isCli) {
        http_response_code(500);
    }
}

echo json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n";
