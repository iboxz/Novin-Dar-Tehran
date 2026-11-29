<?php
declare(strict_types=1);

namespace NdtAdmin\Modules;

use NdtAdmin\Core\Bootstrap;
use NdtAdmin\Core\Flash;
use NdtAdmin\Core\JalaliDate;
use NdtAdmin\Core\Router;

/**
 * Unified Media Library Controller (?p=media).
 * Centralizes multi-file upload, usage tracking across products & articles,
 * client/server safe resizing, WebP companion generation, and safe deletion.
 */
final class MediaController
{
    public function __construct(private readonly Bootstrap $app)
    {
    }

    public function index(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($method === 'POST') {
            $action = trim((string) ($_POST['action'] ?? ($_GET['action'] ?? '')));
            $this->handlePost($action);
            return;
        }

        $this->renderLibrary();
    }

    private function handlePost(string $action): void
    {
        $user = $this->app->auth->currentUser();
        $uid = (int) ($user['id'] ?? 0);
        $uname = (string) ($user['username'] ?? 'admin');
        $isAjax = !empty($_POST['ajax']) || (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest');

        switch ($action) {
            case 'upload': {
                $altBase = trim((string) ($_POST['alt'] ?? ''));
                $slugHint = trim((string) ($_POST['slug_hint'] ?? ''));
                $resize = !isset($_POST['no_resize']);
                $makeWebp = !empty($_POST['make_webp']);

                $files = $this->normalizeUploadedFiles($_FILES['images'] ?? ($_FILES['image'] ?? []));
                if ($files === []) {
                    if ($isAjax) {
                        $this->jsonResponse(['ok' => false, 'error' => 'هیچ فایلی برای آپلود انتخاب نشده است.']);
                    }
                    Flash::add('error', 'لطفاً حداقل یک تصویر انتخاب کنید.');
                    $this->app->router->redirect(Router::url($this->app->config, 'media'));
                }

                $uploaded = [];
                $errors = [];
                $warnings = [];

                foreach ($files as $file) {
                    $origBase = pathinfo((string) ($file['name'] ?? 'image'), PATHINFO_FILENAME);
                    $alt = $altBase !== '' ? $altBase : $this->humanizeFilename($origBase);
                    if (mb_strlen($alt, 'UTF-8') < 3) {
                        $alt = 'تصویر سایت نوین درب تهران';
                    }
                    $res = $this->app->media->upload($file, $alt, $slugHint !== '' ? $slugHint : $origBase, $resize, $makeWebp);
                    if (!empty($res['ok'])) {
                        $uploaded[] = $res;
                        foreach ((array) ($res['warnings'] ?? []) as $w) {
                            $warnings[] = (string) $w;
                        }
                    } else {
                        $errors[] = ((string) ($file['name'] ?? 'فایل')) . ': ' . (string) ($res['error'] ?? 'خطا در آپلود');
                    }
                }

                if ($uploaded !== []) {
                    $this->app->audit->record($uid ?: null, $uname, 'media_uploaded', 'media', (string) count($uploaded), [
                        'files' => array_map(static fn ($u) => (string) ($u['filename'] ?? ''), $uploaded),
                    ]);
                }

                if ($isAjax) {
                    $first = $uploaded[0] ?? null;
                    $this->jsonResponse([
                        'ok' => $uploaded !== [],
                        'uploaded' => $uploaded,
                        'filename' => $first['filename'] ?? '',
                        'url' => $first['url'] ?? '',
                        'default_alt' => $first['default_alt'] ?? '',
                        'width' => $first['width'] ?? 0,
                        'height' => $first['height'] ?? 0,
                        'warnings' => $warnings,
                        'errors' => $errors,
                        'error' => $errors[0] ?? '',
                    ]);
                }

                if ($uploaded !== []) {
                    Flash::add('success', JalaliDate::toPersianDigits(count($uploaded)) . ' تصویر با موفقیت در کتابخانهٔ رسانه ذخیره شد.');
                }
                foreach ($warnings as $w) {
                    Flash::add('warning', $w);
                }
                if ($errors !== []) {
                    Flash::add('error', implode(' | ', $errors));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'media'));
            }

            case 'delete': {
                $fn = trim((string) ($_POST['filename'] ?? ''));
                $products = $this->app->products->all('product');
                $articles = $this->app->articles->all('article');
                $res = $this->app->media->deleteUnused($fn, $products, $articles);

                if ($res['ok']) {
                    $this->app->audit->record($uid ?: null, $uname, 'media_deleted', 'media', basename($fn), []);
                    if ($isAjax) {
                        $this->jsonResponse(['ok' => true]);
                    }
                    Flash::add('success', 'تصویر «' . basename($fn) . '» با ذخیرهٔ نسخهٔ پشتیبان حذف شد.');
                } else {
                    if ($isAjax) {
                        $this->jsonResponse(['ok' => false, 'error' => (string) ($res['error'] ?? 'حذف تصویر ممکن نشد.')]);
                    }
                    Flash::add('error', (string) ($res['error'] ?? 'حذف تصویر ممکن نشد.'));
                }
                $this->app->router->redirect(Router::url($this->app->config, 'media'));
            }

            default:
                Flash::add('error', 'عملیات درخواستی نامعتبر است.');
                $this->app->router->redirect(Router::url($this->app->config, 'media'));
        }
    }

    private function renderLibrary(): void
    {
        $products = $this->app->products->all('product');
        $articles = $this->app->articles->all('article');
        $mediaItems = $this->app->media->allWithUsage($products, $articles);
        $mediaCaps = $this->app->media->capabilities();
        $timezone = $this->app->db->getSetting('timezone', 'Asia/Tehran') ?: 'Asia/Tehran';

        $usedCount = 0;
        $unusedCount = 0;
        $totalBytes = 0;
        foreach ($mediaItems as $m) {
            $totalBytes += (int) ($m['size_bytes'] ?? 0);
            if (!empty($m['used_by'])) {
                $usedCount++;
            } else {
                $unusedCount++;
            }
        }

        echo $this->app->view->render('media', [
            'pageTitle' => 'کتابخانهٔ رسانه',
            'activeNav' => 'media',
            'user' => $this->app->auth->currentUser(),
            'mediaItems' => $mediaItems,
            'mediaCaps' => $mediaCaps,
            'usedCount' => $usedCount,
            'unusedCount' => $unusedCount,
            'totalBytes' => $totalBytes,
            'timezone' => $timezone,
        ]);
    }

    /**
     * @param array<string, mixed> $raw
     * @return array<int, array<string, mixed>>
     */
    private function normalizeUploadedFiles(array $raw): array
    {
        if ($raw === []) {
            return [];
        }
        if (!isset($raw['name'])) {
            return [];
        }
        if (!is_array($raw['name'])) {
            return ((int) ($raw['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) ? [] : [$raw];
        }
        $out = [];
        $count = count($raw['name']);
        for ($i = 0; $i < $count; $i++) {
            $err = (int) ($raw['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = [
                'name' => $raw['name'][$i] ?? '',
                'type' => $raw['type'][$i] ?? '',
                'tmp_name' => $raw['tmp_name'][$i] ?? '',
                'error' => $err,
                'size' => $raw['size'][$i] ?? 0,
            ];
        }
        return $out;
    }

    private function humanizeFilename(string $base): string
    {
        $clean = trim(str_replace(['-', '_', '.'], ' ', $base));
        return preg_replace('/\s+/u', ' ', $clean) ?? 'تصویر محصول';
    }

    /**
     * @param array<string, mixed> $data
     */
    private function jsonResponse(array $data): never
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{"ok":false}';
        exit;
    }
}
