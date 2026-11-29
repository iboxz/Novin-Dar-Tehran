<?php
declare(strict_types=1);

use NdtAdmin\Core\View;

return [
    'type' => 'video',
    'order' => 80,
    'label' => 'ویدیوی آموزشی',
    'category' => 'رسانه و نمایش',
    'description' => 'نمایش ویدیوی آپارات یا فایل ویدیویی MP4 همراه با توضیح',
    'keywords' => ['video', 'aparat', 'mp4', 'ویدیو', 'فیلم'],
    'icon' => 'video',
    'defaults' => [
        'url' => '',
        'title' => '',
        'caption' => '',
    ],
    'inspector' => [],
    'sanitize' => static function (array $block): ?array {
        $url = trim((string) ($block['url'] ?? ''));
        if ($url === '' || preg_match('/^(javascript|data|vbscript):/i', $url)) {
            return null;
        }
        $valid = str_starts_with($url, '/assets/')
            || str_starts_with($url, 'assets/')
            || (bool) preg_match('/^https:\/\/(www\.)?aparat\.com\/(v|video\/video\/embed)\//i', $url)
            || (bool) preg_match('/^https?:\/\/.+\.(mp4|webm)(\?.*)?$/i', $url);
        if (!$valid && !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        return [
            'url' => $url,
            'title' => trim(strip_tags((string) ($block['title'] ?? ''))),
            'caption' => trim(strip_tags((string) ($block['caption'] ?? ''))),
        ];
    },
    'extractText' => static function (array $block): array {
        return [(string) ($block['title'] ?? ''), (string) ($block['caption'] ?? '')];
    },
    'renderHtml' => static function (array $block, string $indent): string {
        $url = trim((string) ($block['url'] ?? ''));
        if ($url === '') {
            return '';
        }
        $title = trim((string) ($block['title'] ?? '')) ?: 'ویدیوی آموزشی';
        $caption = trim((string) ($block['caption'] ?? ''));
        $capHtml = $caption !== '' ? ("\n" . $indent . '  <figcaption class="article-figcaption">' . View::e($caption) . '</figcaption>') : '';

        if (preg_match('/aparat\.com\/v\/([a-zA-Z0-9_-]+)/i', $url, $m)) {
            $embed = 'https://www.aparat.com/video/video/embed/videohash/' . rawurlencode($m[1]) . '/vt/frame';
            return $indent . "<figure class=\"article-video\">\n"
                . $indent . "  <div class=\"article-video-frame\">\n"
                . $indent . '    <iframe src="' . View::e($embed) . '" title="' . View::e($title) . "\" loading=\"lazy\" allowfullscreen></iframe>\n"
                . $indent . "  </div>{$capHtml}\n"
                . $indent . '</figure>';
        }

        if (preg_match('/\.(mp4|webm)(\?.*)?$/i', $url)) {
            $src = str_starts_with($url, '/') ? ('..' . $url) : $url;
            return $indent . "<figure class=\"article-video\">\n"
                . $indent . "  <div class=\"article-video-frame\">\n"
                . $indent . '    <video controls preload="metadata" src="' . View::e($src) . '" aria-label="' . View::e($title) . "\"></video>\n"
                . $indent . "  </div>{$capHtml}\n"
                . $indent . '</figure>';
        }

        return $indent . "<aside class=\"article-aside-note\">\n"
            . $indent . '  <h3 class="article-aside-heading">' . View::e($title) . "</h3>\n"
            . ($caption !== '' ? ($indent . '  <p>' . View::e($caption) . "</p>\n") : '')
            . $indent . '  <a class="btn btn--secondary" href="' . View::e($url) . "\" target=\"_blank\" rel=\"noopener noreferrer nofollow\">مشاهدهٔ ویدیو ↗</a>\n"
            . $indent . '</aside>';
    },
];
