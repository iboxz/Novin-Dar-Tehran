<?php
declare(strict_types=1);

namespace NdtAdmin\Modules;

use NdtAdmin\Core\Bootstrap;
use NdtAdmin\Core\Flash;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;
use NdtAdmin\Core\SafeWriter;
use NdtAdmin\Core\Sitemap;
use NdtAdmin\Core\Validator;

final class SitemapController
{
    public function __construct(private readonly Bootstrap $app)
    {
    }

    public function index(): void
    {
        $activeTab = (string) ($_GET['tab'] ?? 'sitemap');
        if (!in_array($activeTab, ['sitemap', 'robots', 'gsc'], true)) {
            $activeTab = 'sitemap';
        }

        $user = $this->app->auth->currentUser();
        $baseUrl = Validator::normalizeBaseUrl((string) $this->app->db->getSetting('base_url', ''));
        if ($baseUrl === '' || Validator::validateBaseUrl($baseUrl) !== null) {
            $baseUrl = Validator::detectRequestBaseUrl();
        }
        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';
        $currentRobots = $this->app->writer->readSiteFile('robots.txt') ?? '';
        $robotsDraft = $currentRobots;
        $robotsDiff = null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $action = (string) ($_POST['action'] ?? '');

            if ($action === 'rescan_registry') {
                $scan = $this->app->registry->scan();
                $this->app->audit->record((int) $user['id'], (string) $user['username'], 'registry_scan', 'registry', 'all', $scan);
                Flash::add('success', 'اسکن صفحات تکمیل شد: ' . JalaliDate::toPersianDigits($scan['scanned']) . ' صفحه یافت شد.');
                $this->app->router->redirect(Router::url($this->app->config, 'sitemap', ['tab' => 'sitemap']));
            }

            if ($action === 'rebuild_sitemap') {
                $res = Sitemap::rebuild($baseUrl, true, (int) $user['id'], (string) $user['username']);
                if ($res['ok']) {
                    Flash::add('success', 'فایل sitemap.xml با موفقیت بازتولید و بهصورت اتمیک ذخیره شد (' . JalaliDate::toPersianDigits($res['url_count']) . ' نشانی).');
                } else {
                    Flash::add('error', implode(' | ', $res['errors']));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'sitemap', ['tab' => 'sitemap']));
            }

            if ($action === 'preview_robots' || $action === 'standardize_robots' || $action === 'save_robots') {
                $activeTab = 'robots';
                $submitted = (string) ($_POST['robots_content'] ?? $currentRobots);
                if ($action === 'standardize_robots') {
                    $submitted = $this->standardizeRobotsTxt($submitted, $baseUrl);
                }

                $err = Validator::validateRobotsTxt($submitted);
                if ($err !== null) {
                    Flash::add('error', $err);
                    $robotsDraft = $submitted;
                } elseif ($action === 'save_robots') {
                    // Normalize CRLF -> LF
                    $normalized = str_replace(["\r\n", "\r"], "\n", $submitted);
                    if (!str_ends_with($normalized, "\n")) {
                        $normalized .= "\n";
                    }
                    $this->app->writer->writeSiteFile('robots.txt', $normalized);
                    $this->app->audit->record((int) $user['id'], (string) $user['username'], 'robots_updated', 'robots', 'robots.txt', [
                        'bytes' => strlen($normalized),
                    ]);
                    Flash::add('success', 'فایل robots.txt با بکاپ نسخهٔ قبلی ذخیره شد.');
                    $this->app->router->redirect(Router::url($this->app->config, 'sitemap', ['tab' => 'robots']));
                } else {
                    $robotsDraft = $submitted;
                    $robotsDiff = SafeWriter::computeDiff($currentRobots, $robotsDraft);
                    if ($action === 'standardize_robots') {
                        Flash::add('info', 'پیش‌نمایش استانداردسازی robots.txt آماده شد. تغییرات را بررسی کرده و در صورت تأیید ذخیره کنید.');
                    }
                }
            }
        }

        // Compute non-writing sitemap preview + diff
        $preview = $this->app->sitemap->generate($baseUrl, false);
        $currentSitemap = $this->app->writer->readSiteFile('sitemap.xml') ?? '';
        $pages = $this->app->registry->all();

        echo $this->app->view->render('sitemap', [
            'pageTitle' => 'مدیریت Sitemap و robots.txt',
            'activeNav' => 'sitemap',
            'activeTab' => $activeTab,
            'user' => $user,
            'timezone' => $timezone,
            'baseUrl' => $baseUrl,
            'baseUrlValid' => Validator::validateBaseUrl($baseUrl) === null,
            'preview' => $preview,
            'currentSitemap' => $currentSitemap,
            'sitemapBackups' => $this->app->writer->listBackups('sitemap.xml'),
            'robotsBackups' => $this->app->writer->listBackups('robots.txt'),
            'currentRobots' => $currentRobots,
            'robotsDraft' => $robotsDraft,
            'robotsDiff' => $robotsDiff,
            'pages' => $pages,
            'lastBuild' => $this->app->db->getSetting('last_sitemap_build', ''),
            'lastCount' => $this->app->db->getSetting('last_sitemap_count', '0'),
        ]);
    }

    /**
     * Safely ensure Disallow: /admin/ under User-agent: * and valid Sitemap line
     * while preserving all existing crawler rules (including AI crawlers).
     */
    private function standardizeRobotsTxt(string $content, string $baseUrl): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $content);
        $lines = $normalized === '' ? [] : explode("\n", $normalized);

        $out = [];
        $inWildcardAgent = false;
        $hasAdminDisallowInWildcard = false;
        $hasWildcardBlock = false;
        $sitemapLine = Validator::validateBaseUrl($baseUrl) === null
            ? 'Sitemap: ' . $baseUrl . '/sitemap.xml'
            : 'Sitemap: https://YOUR-DOMAIN.com/sitemap.xml';

        foreach ($lines as $line) {
            $trimmed = trim($line);

            // Replace existing Sitemap directive cleanly
            if (preg_match('/^Sitemap:\s*/i', $trimmed)) {
                continue;
            }

            if (preg_match('/^User-agent:\s*(.+)$/i', $trimmed, $m)) {
                if ($inWildcardAgent && !$hasAdminDisallowInWildcard) {
                    $out[] = 'Disallow: /admin/';
                    $hasAdminDisallowInWildcard = true;
                }
                $agent = trim($m[1]);
                $inWildcardAgent = ($agent === '*');
                if ($inWildcardAgent) {
                    $hasWildcardBlock = true;
                }
                $out[] = $line;
                continue;
            }

            if ($inWildcardAgent && preg_match('/^Disallow:\s*\/admin\/?\s*$/i', $trimmed)) {
                $hasAdminDisallowInWildcard = true;
            }

            $out[] = $line;
        }

        if ($inWildcardAgent && !$hasAdminDisallowInWildcard) {
            $out[] = 'Disallow: /admin/';
        }

        if (!$hasWildcardBlock) {
            array_unshift($out, 'User-agent: *', 'Allow: /', 'Disallow: /admin/', '');
        }

        // Trim trailing empty lines then append Sitemap
        while ($out !== [] && trim((string) end($out)) === '') {
            array_pop($out);
        }
        $out[] = '';
        $out[] = $sitemapLine;

        return implode("\n", $out) . "\n";
    }
}
