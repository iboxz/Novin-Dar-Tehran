<?php
declare(strict_types=1);

require_once __DIR__ . '/admin/core/Bootstrap.php';

use NdtAdmin\Core\Bootstrap;
use NdtAdmin\Core\InquiryRateLimitException;
use NdtAdmin\Core\InquiryStore;

const NDT_INQUIRY_MAX_BODY_BYTES = 16384;

function ndtInquiryRespond(int $status, array $body): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    header('Allow: POST');
    ndtInquiryRespond(405, [
        'ok' => false,
        'error' => 'این مسیر فقط برای ثبت درخواست با متد POST است.',
    ]);
}

$contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''), 2)[0]));
if ($contentType !== 'application/json') {
    ndtInquiryRespond(415, [
        'ok' => false,
        'error' => 'نوع محتوای درخواست پشتیبانی نمی‌شود.',
    ]);
}

$contentLength = filter_var($_SERVER['CONTENT_LENGTH'] ?? null, FILTER_VALIDATE_INT);
if ($contentLength !== false && $contentLength > NDT_INQUIRY_MAX_BODY_BYTES) {
    ndtInquiryRespond(413, [
        'ok' => false,
        'error' => 'حجم اطلاعات ارسالی بیش از حد مجاز است.',
    ]);
}

$rawBody = file_get_contents('php://input', false, null, 0, NDT_INQUIRY_MAX_BODY_BYTES + 1);
if ($rawBody === false || strlen($rawBody) > NDT_INQUIRY_MAX_BODY_BYTES) {
    ndtInquiryRespond(413, [
        'ok' => false,
        'error' => 'حجم اطلاعات ارسالی بیش از حد مجاز است.',
    ]);
}

try {
    $decoded = json_decode($rawBody, false, 512, JSON_THROW_ON_ERROR);
} catch (JsonException) {
    ndtInquiryRespond(400, [
        'ok' => false,
        'error' => 'ساختار اطلاعات ارسالی معتبر نیست.',
    ]);
}

if (!$decoded instanceof stdClass) {
    ndtInquiryRespond(400, [
        'ok' => false,
        'error' => 'ساختار اطلاعات ارسالی معتبر نیست.',
    ]);
}

$payload = get_object_vars($decoded);
foreach ($payload as $value) {
    if (!is_scalar($value) && $value !== null) {
        ndtInquiryRespond(400, [
            'ok' => false,
            'error' => 'ساختار اطلاعات ارسالی معتبر نیست.',
        ]);
    }
}

$lang = strtolower((string) ($payload['lang'] ?? 'fa')) === 'en' ? 'en' : 'fa';

try {
    $app = Bootstrap::bootPublic();
    $result = $app->inquiries->createPublicInquiry(
        $payload,
        $app->config->clientIp(),
        $app->config->userAgent()
    );

    ndtInquiryRespond(201, [
        'ok' => true,
        'ref_code' => (string) $result['ref_code'],
    ]);
} catch (InquiryRateLimitException $e) {
    ndtInquiryRespond(429, ['ok' => false, 'error' => $e->getMessage()]);
} catch (InvalidArgumentException $e) {
    ndtInquiryRespond(422, ['ok' => false, 'error' => $e->getMessage()]);
} catch (RuntimeException $e) {
    error_log('[NDT public inquiry] ' . $e::class . ': ' . $e->getMessage());
    ndtInquiryRespond(503, [
        'ok' => false,
        'error' => $lang === 'en'
            ? 'Could not save your request right now. Please try again or call our office.'
            : 'در حال حاضر ذخیرهٔ درخواست ممکن نیست؛ لطفاً دوباره تلاش کنید یا با دفتر تماس بگیرید.',
    ]);
} catch (Throwable $e) {
    error_log('[NDT public inquiry] ' . $e::class . ': ' . $e->getMessage());
    ndtInquiryRespond(500, [
        'ok' => false,
        'error' => $lang === 'en'
            ? 'An unexpected error occurred. Please try again or call our office.'
            : 'خطای پیش‌بینی‌نشده‌ای رخ داد؛ لطفاً دوباره تلاش کنید یا با دفتر تماس بگیرید.',
    ]);
}
