<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use DateTimeImmutable;
use DateTimeZone;

// ============================================================================
// Csrf
// ============================================================================

/**
 * Per-session CSRF token manager using random_bytes and hash_equals.
 */
final class Csrf
{
    private const SESSION_KEY = '_ndt_csrf_token';

    public static function token(): string
    {
        if (empty($_SESSION[self::SESSION_KEY]) || !is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    public static function rotate(): string
    {
        $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        return $_SESSION[self::SESSION_KEY];
    }

    public static function verify(?string $submittedToken): bool
    {
        if (!is_string($submittedToken) || $submittedToken === '') {
            return false;
        }
        $expected = $_SESSION[self::SESSION_KEY] ?? '';
        if (!is_string($expected) || $expected === '') {
            return false;
        }
        return hash_equals($expected, $submittedToken);
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . View::e(self::token()) . '">';
    }
}

// ============================================================================
// Flash
// ============================================================================

/**
 * Session-backed flash toast notification queue.
 */
final class Flash
{
    private const SESSION_KEY = '_ndt_flash';

    public static function add(string $type, string $message): void
    {
        if (!isset($_SESSION[self::SESSION_KEY]) || !is_array($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = [];
        }
        $allowed = ['success', 'error', 'warning', 'info'];
        $_SESSION[self::SESSION_KEY][] = [
            'type' => in_array($type, $allowed, true) ? $type : 'info',
            'message' => $message,
        ];
    }

    /**
     * Retrieve and clear queued flash messages.
     *
     * @return array<int, array{type: string, message: string}>
     */
    public static function consume(): array
    {
        $items = $_SESSION[self::SESSION_KEY] ?? [];
        unset($_SESSION[self::SESSION_KEY]);
        return is_array($items) ? $items : [];
    }
}

// ============================================================================
// Validator
// ============================================================================

/**
 * Input validation helpers for setup, auth, settings, sitemap, and robots.txt.
 */
final class Validator
{
    public static function validateUsername(string $username): ?string
    {
        $trimmed = trim($username);
        if ($trimmed === '') {
            return 'نام کاربری الزامی است.';
        }
        if (mb_strlen($trimmed, 'UTF-8') < 3 || mb_strlen($trimmed, 'UTF-8') > 32) {
            return 'نام کاربری باید بین ۳ تا ۳۲ کاراکتر باشد.';
        }
        if (!preg_match('/^[a-zA-Z0-9._-]+$/', $trimmed)) {
            return 'نام کاربری فقط می‌تواند شامل حروف انگلیسی، اعداد، نقطه، خط تیره و زیرخط باشد.';
        }
        return null;
    }

    public static function validateStrongPassword(string $password): ?string
    {
        if (mb_strlen($password, 'UTF-8') < 12) {
            return 'رمز عبور باید حداقل ۱۲ کاراکتر باشد.';
        }
        if (!preg_match('/[a-z]/', $password)) {
            return 'رمز عبور باید شامل حداقل یک حرف کوچک انگلیسی باشد.';
        }
        if (!preg_match('/[A-Z]/', $password)) {
            return 'رمز عبور باید شامل حداقل یک حرف بزرگ انگلیسی باشد.';
        }
        if (!preg_match('/[0-9]/', $password)) {
            return 'رمز عبور باید شامل حداقل یک عدد باشد.';
        }
        if (!preg_match('/[^a-zA-Z0-9\s]/', $password)) {
            return 'رمز عبور باید شامل حداقل یک علامت ویژه (مانند @#$!%) باشد.';
        }
        return null;
    }

    public static function validateBaseUrl(string $url): ?string
    {
        $trimmed = rtrim(trim($url), '/');
        if ($trimmed === '') {
            return 'آدرس پایهٔ سایت الزامی است.';
        }
        if (!filter_var($trimmed, FILTER_VALIDATE_URL)) {
            return 'فرمت آدرس پایهٔ سایت معتبر نیست.';
        }
        $parts = parse_url($trimmed);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!in_array($scheme, ['https', 'http'], true) || $host === '') {
            return 'آدرس پایه باید با https:// (یا http:// در محیط تست) شروع شود و دامنهٔ معتبر داشته باشد.';
        }
        if (str_contains($host, 'your-domain.com') || str_contains(strtoupper($trimmed), 'PLACEHOLDER')) {
            return 'لطفاً به جای آدرس نمونه، دامنهٔ واقعی سایت را وارد کنید.';
        }
        if (isset($parts['query']) || isset($parts['fragment'])) {
            return 'آدرس پایهٔ سایت نباید شامل query string یا # باشد.';
        }
        return null;
    }

    public static function normalizeBaseUrl(string $url): string
    {
        return rtrim(trim($url), '/');
    }

    public static function detectRequestBaseUrl(): string
    {
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
        if ($host === '' || str_contains(strtolower($host), 'your-domain.com')) {
            return '';
        }
        // Strip unsafe characters while preserving host:port
        $host = preg_replace('/[^a-zA-Z0-9.\-:\[\]]/', '', $host) ?? '';
        if ($host === '') {
            return '';
        }
        $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https');
        $scheme = $isHttps ? 'https' : 'http';
        $candidate = $scheme . '://' . $host;
        return self::validateBaseUrl($candidate) === null ? $candidate : '';
    }

    public static function validateTimezone(string $tz): ?string
    {
        $trimmed = trim($tz);
        if ($trimmed === '') {
            return 'منطقهٔ زمانی الزامی است.';
        }
        if (!in_array($trimmed, DateTimeZone::listIdentifiers(), true)) {
            return 'منطقهٔ زمانی انتخاب‌شده معتبر نیست.';
        }
        return null;
    }

    public static function validateRobotsTxt(string $content): ?string
    {
        if (str_contains($content, "\0")) {
            return 'محتوای robots.txt شامل کاراکتر غیرمجاز است.';
        }
        if (strlen($content) > 512 * 1024) {
            return 'حجم robots.txt نباید از ۵۱۲ کیلوبایت بیشتر شود.';
        }
        return null;
    }
}

// ============================================================================
// JalaliDate
// ============================================================================

/**
 * Pure PHP Gregorian-to-Jalali converter and Persian digit formatter.
 * All database timestamps remain UTC/Gregorian ISO-8601; UI displays Jalali.
 */
final class JalaliDate
{
    private const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
    private const ASCII_DIGITS = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    private const MONTHS = [
        1 => 'فروردین',
        2 => 'اردیبهشت',
        3 => 'خرداد',
        4 => 'تیر',
        5 => 'مرداد',
        6 => 'شهریور',
        7 => 'مهر',
        8 => 'آبان',
        9 => 'آذر',
        10 => 'دی',
        11 => 'بهمن',
        12 => 'اسفند',
    ];

    public static function toPersianDigits(string|int|float $value): string
    {
        return str_replace(self::ASCII_DIGITS, self::PERSIAN_DIGITS, (string) $value);
    }

    /**
     * @return array{year: int, month: int, day: int}
     */
    public static function gregorianToJalali(int $gy, int $gm, int $gd): array
    {
        $gDaysInMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = ($gm > 2) ? ($gy + 1) : $gy;
        $days = 355666
            + (365 * $gy)
            + intdiv($gy2 + 3, 4)
            - intdiv($gy2 + 99, 100)
            + intdiv($gy2 + 399, 400)
            + $gd
            + $gDaysInMonth[$gm - 1];

        $jy = -1595 + (33 * intdiv($days, 12053));
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;

        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }

        if ($days < 186) {
            $jm = 1 + intdiv($days, 31);
            $jd = 1 + ($days % 31);
        } else {
            $jm = 7 + intdiv($days - 186, 30);
            $jd = 1 + (($days - 186) % 30);
        }

        return ['year' => $jy, 'month' => $jm, 'day' => $jd];
    }

    /**
     * @return array{year: int, month: int, day: int}
     */
    public static function jalaliToGregorian(int $jy, int $jm, int $jd): array
    {
        $jy += 1595;
        $days = -355668
            + (365 * $jy)
            + (intdiv($jy, 33) * 8)
            + intdiv(($jy % 33) + 3, 4)
            + $jd
            + (($jm < 7) ? (($jm - 1) * 31) : ((($jm - 7) * 30) + 186));

        $gy = 400 * intdiv($days, 146097);
        $days %= 146097;

        if ($days > 36524) {
            $gy += 100 * intdiv(--$days, 36524);
            $days %= 36524;
            if ($days >= 365) {
                $days++;
            }
        }

        $gy += 4 * intdiv($days, 1461);
        $days %= 1461;

        if ($days > 365) {
            $gy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }

        $gd = $days + 1;
        $salA = [0, 31, (($gy % 4 === 0 && $gy % 100 !== 0) || ($gy % 400 === 0)) ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        $gm = 1;
        for ($gm = 1; $gm <= 12; $gm++) {
            $v = $salA[$gm];
            if ($gd <= $v) {
                break;
            }
            $gd -= $v;
        }

        return ['year' => $gy, 'month' => $gm, 'day' => $gd];
    }

    /**
     * Accept Persian or ASCII Jalali "YYYY/MM/DD" (or "YYYY-MM-DD") or Gregorian "YYYY-MM-DD" and return "YYYY-MM-DD".
     */
    public static function parseDateInputToGregorian(string $raw): ?string
    {
        $normalized = str_replace(self::PERSIAN_DIGITS, self::ASCII_DIGITS, trim($raw));
        $normalized = str_replace(['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'], $normalized);
        if (!preg_match('/^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/', $normalized, $m)) {
            return null;
        }
        $y = (int) $m[1];
        $mo = (int) $m[2];
        $d = (int) $m[3];
        if ($y >= 1300 && $y <= 1550) {
            if ($mo < 1 || $mo > 12 || $d < 1 || $d > 31) {
                return null;
            }
            $g = self::jalaliToGregorian($y, $mo, $d);
            if (!checkdate($g['month'], $g['day'], $g['year'])) {
                return null;
            }
            return sprintf('%04d-%02d-%02d', $g['year'], $g['month'], $g['day']);
        }
        if ($y >= 1990 && $y <= 2150 && checkdate($mo, $d, $y)) {
            return sprintf('%04d-%02d-%02d', $y, $mo, $d);
        }
        return null;
    }

    public static function formatDate(string|int|null $input, string $timezone = 'Asia/Tehran', bool $withMonthName = false): string
    {
        if ($input === null || $input === '') {
            return '—';
        }
        $dt = self::parseDateTime($input, $timezone);
        if (!$dt) {
            return self::toPersianDigits((string) $input);
        }
        $j = self::gregorianToJalali((int) $dt->format('Y'), (int) $dt->format('n'), (int) $dt->format('j'));
        if ($withMonthName) {
            $monthName = self::MONTHS[$j['month']] ?? '';
            return self::toPersianDigits($j['day'] . ' ' . $monthName . ' ' . $j['year']);
        }
        return self::toPersianDigits(sprintf('%04d/%02d/%02d', $j['year'], $j['month'], $j['day']));
    }

    public static function formatDateTime(string|int|null $input, string $timezone = 'Asia/Tehran', bool $withMonthName = true): string
    {
        if ($input === null || $input === '') {
            return '—';
        }
        $dt = self::parseDateTime($input, $timezone);
        if (!$dt) {
            return self::toPersianDigits((string) $input);
        }
        $j = self::gregorianToJalali((int) $dt->format('Y'), (int) $dt->format('n'), (int) $dt->format('j'));
        $time = $dt->format('H:i');
        if ($withMonthName) {
            $monthName = self::MONTHS[$j['month']] ?? '';
            return self::toPersianDigits($j['day'] . ' ' . $monthName . ' ' . $j['year'] . '، ساعت ' . $time);
        }
        return self::toPersianDigits(sprintf('%04d/%02d/%02d %s', $j['year'], $j['month'], $j['day'], $time));
    }

    /**
     * Format timestamp into human-friendly Persian relative time ("۲ ساعت پیش") with Jalali fallback.
     */
    public static function relativeTime(string|int|null $input, string $timezone = 'Asia/Tehran'): string
    {
        if ($input === null || $input === '') {
            return '—';
        }
        $dt = self::parseDateTime($input, $timezone);
        if (!$dt) {
            return self::toPersianDigits((string) $input);
        }
        $diff = time() - $dt->getTimestamp();
        if ($diff < 0) {
            return self::formatDate($input, $timezone, true);
        }
        if ($diff < 60) {
            return 'هم‌اکنون';
        }
        if ($diff < 3600) {
            $mins = (int) floor($diff / 60);
            return self::toPersianDigits($mins) . ' دقیقه پیش';
        }
        if ($diff < 86400) {
            $hours = (int) floor($diff / 3600);
            return self::toPersianDigits($hours) . ' ساعت پیش';
        }
        $days = (int) floor($diff / 86400);
        if ($days === 1) {
            return 'دیروز';
        }
        if ($days < 7) {
            return self::toPersianDigits($days) . ' روز پیش';
        }
        if ($days < 30) {
            $weeks = (int) floor($days / 7);
            return self::toPersianDigits($weeks) . ' هفته پیش';
        }
        return self::formatDate($input, $timezone, true);
    }

    private static function parseDateTime(string|int $input, string $timezone): ?DateTimeImmutable
    {
        try {
            $tz = new DateTimeZone($timezone);
        } catch (\Throwable) {
            $tz = new DateTimeZone('Asia/Tehran');
        }

        try {
            if (is_int($input) || ctype_digit((string) $input)) {
                return (new DateTimeImmutable('@' . (string) $input))->setTimezone($tz);
            }
            $str = trim((string) $input);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $str)) {
                return new DateTimeImmutable($str . ' 12:00:00', $tz);
            }
            $dt = new DateTimeImmutable($str, new DateTimeZone('UTC'));
            return $dt->setTimezone($tz);
        } catch (\Throwable) {
            return null;
        }
    }
}
