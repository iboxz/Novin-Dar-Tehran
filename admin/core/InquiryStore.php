<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use InvalidArgumentException;
use PDO;
use RuntimeException;

final class InquiryRateLimitException extends RuntimeException
{
}

/**
 * Inquiry & Lead CRM Store backed by SQLite WAL.
 * Handles public consultation/visit submissions, rate limiting, status pipeline,
 * internal notes, timeline events, and spreadsheet-safe CSV export.
 */
final class InquiryStore
{
    public const STATUS_NEW = 'new';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_VISIT_SCHEDULED = 'visit_scheduled';
    public const STATUS_QUOTED = 'quoted';
    public const STATUS_DONE = 'done';
    public const STATUS_ARCHIVED = 'archived';

    public const PRIORITY_NORMAL = 'normal';
    public const PRIORITY_URGENT = 'urgent';

    private const RATE_SHORT_WINDOW_SEC = 600;   // 10 minutes
    private const RATE_SHORT_MAX = 5;
    private const RATE_DAILY_WINDOW_SEC = 86400; // 24 hours
    private const RATE_DAILY_MAX = 20;

    /**
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            self::STATUS_NEW             => 'جدید',
            self::STATUS_IN_REVIEW       => 'در حال بررسی',
            self::STATUS_VISIT_SCHEDULED => 'هماهنگی بازدید',
            self::STATUS_QUOTED          => 'اعلام قیمت',
            self::STATUS_DONE            => 'تکمیل‌شده',
            self::STATUS_ARCHIVED        => 'بایگانی',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function requestKinds(): array
    {
        return [
            ''            => 'مشخص‌نشده',
            'quote'       => 'استعلام قیمت و مشاوره',
            'visit'       => 'درخواست بازدید فنی',
            'install'     => 'نصب و راه‌اندازی',
            'repair'      => 'تعمیر و عیب‌یابی',
            'maintenance' => 'سرویس دوره‌ای',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function preferredTimes(): array
    {
        return [
            ''          => 'هر زمان در ساعات کاری',
            'morning'   => 'صبح (۸ تا ۱۲)',
            'afternoon' => 'ظهر تا عصر (۱۲ تا ۱۶)',
            'evening'   => 'عصر (۱۶ تا ۱۸)',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function defaultServiceLabelsFa(): array
    {
        return [
            'jack'      => 'جک‌های پارکینگی',
            'glass'     => 'درب‌های شیشه‌ای اتوماتیک',
            'shutter'   => 'درب‌های کرکره‌ای',
            'barrier'   => 'راهبندهای اتوماتیک',
            'balcony'   => 'شیشهٔ بالکنی',
            'folding'   => 'درب‌های فولدینگ',
            'sectional' => 'درب‌های سکشنال',
            'general'   => 'مشاوره برای انتخاب سیستم',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function defaultServiceLabelsEn(): array
    {
        return [
            'jack'      => 'Parking Gate Openers',
            'glass'     => 'Automatic Glass Doors',
            'shutter'   => 'Rolling Shutters',
            'barrier'   => 'Automatic Boom Barriers',
            'balcony'   => 'Balcony Glass Systems',
            'folding'   => 'Folding Doors',
            'sectional' => 'Sectional Doors',
            'general'   => 'Guidance to Choose System',
        ];
    }

    public function __construct(
        private readonly Config $config,
        private readonly Database $db,
        private readonly AuditLog $audit,
        private readonly Logger $logger
    ) {
    }

    public static function toAsciiDigits(string $value): string
    {
        return str_replace(
            ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            $value
        );
    }

    public static function normalizePhone(string $raw): string
    {
        $ascii = self::toAsciiDigits(trim($raw));
        $clean = preg_replace('/[^\d+]/', '', $ascii) ?? '';
        if (str_starts_with($clean, '0098')) {
            $clean = '0' . substr($clean, 4);
        } elseif (str_starts_with($clean, '+98')) {
            $clean = '0' . substr($clean, 3);
        } elseif (preg_match('/^98(?:9\d{9}|[1-8]\d{9})$/', $clean)) {
            $clean = '0' . substr($clean, 2);
        } elseif (preg_match('/^9\d{9}$/', $clean)) {
            $clean = '0' . $clean;
        }
        return $clean;
    }

    public static function isValidPhone(string $normalized, string $lang = 'fa'): bool
    {
        if (preg_match('/^09\d{9}$/', $normalized)) {
            return true;
        }
        if (preg_match('/^0[1-8]\d{7,9}$/', $normalized)) {
            return true;
        }
        if ($lang === 'en') {
            return (bool) preg_match('/^(?:\+|00)?[1-9]\d{6,14}$/', $normalized);
        }
        return false;
    }

    private function cleanText(string $value, int $maxLen): string
    {
        $clean = trim(str_replace("\0", '', $value));
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean) ?? $clean;
        return mb_substr($clean, 0, $maxLen, 'UTF-8');
    }

    private function checkRateLimit(string $ip): ?string
    {
        $pdo = $this->db->pdo();
        $now = time();

        try {
            $pdo->prepare('DELETE FROM inquiry_rate_limits WHERE created_at_ts < :cutoff')
                ->execute([':cutoff' => $now - self::RATE_DAILY_WINDOW_SEC]);

            $stmtShort = $pdo->prepare(
                'SELECT COUNT(*) FROM inquiry_rate_limits WHERE ip_address = :ip AND created_at_ts >= :since'
            );
            $stmtShort->execute([
                ':ip' => $ip,
                ':since' => $now - self::RATE_SHORT_WINDOW_SEC,
            ]);
            if ((int) $stmtShort->fetchColumn() >= self::RATE_SHORT_MAX) {
                return 'rate_limit_short';
            }

            $stmtDaily = $pdo->prepare(
                'SELECT COUNT(*) FROM inquiry_rate_limits WHERE ip_address = :ip AND created_at_ts >= :since'
            );
            $stmtDaily->execute([
                ':ip' => $ip,
                ':since' => $now - self::RATE_DAILY_WINDOW_SEC,
            ]);
            if ((int) $stmtDaily->fetchColumn() >= self::RATE_DAILY_MAX) {
                return 'rate_limit_daily';
            }
        } catch (\Throwable $e) {
            $this->logger->warning('inquiries', 'Rate limit check skipped', ['error' => $e->getMessage()]);
        }

        return null;
    }

    private function recordRateLimitHit(string $ip): void
    {
        try {
            $this->db->pdo()
                ->prepare('INSERT INTO inquiry_rate_limits (ip_address, created_at_ts) VALUES (:ip, :ts)')
                ->execute([
                    ':ip' => $ip,
                    ':ts' => time(),
                ]);
        } catch (\Throwable) {
            // Non-blocking
        }
    }

    private function resolveServiceLabel(string $serviceKey, string $lang, string $clientLabel): string
    {
        $defaults = $lang === 'en' ? self::defaultServiceLabelsEn() : self::defaultServiceLabelsFa();
        if (isset($defaults[$serviceKey])) {
            return $defaults[$serviceKey];
        }
        try {
            $stmt = $this->db->pdo()->prepare('SELECT title, data_json FROM products WHERE slug = :slug LIMIT 1');
            $stmt->execute([':slug' => $serviceKey]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                if ($lang === 'en') {
                    $data = json_decode((string) ($row['data_json'] ?? '{}'), true);
                    if (is_array($data) && !empty($data['en']['title'])) {
                        return $this->cleanText((string) $data['en']['title'], 120);
                    }
                }
                if (!empty($row['title'])) {
                    return $this->cleanText((string) $row['title'], 120);
                }
            }
        } catch (\Throwable) {
            // Fallback below
        }
        $fallback = $this->cleanText($clientLabel, 120);
        return $fallback !== '' ? $fallback : $serviceKey;
    }

    private function generateUniqueRefCode(PDO $pdo, string $timezone): string
    {
        $nowDt = new \DateTimeImmutable('now', new \DateTimeZone($timezone));
        $j = JalaliDate::gregorianToJalali((int) $nowDt->format('Y'), (int) $nowDt->format('n'), (int) $nowDt->format('j'));
        $prefix = sprintf('NDT-%02d%02d-', $j['year'] % 100, $j['month']);
        $check = $pdo->prepare('SELECT 1 FROM inquiries WHERE ref_code = :code LIMIT 1');

        for ($i = 0; $i < 12; $i++) {
            $candidate = $prefix . str_pad((string) random_int(1000, 9999), 4, '0', STR_PAD_LEFT);
            $check->execute([':code' => $candidate]);
            if (!$check->fetchColumn()) {
                return $candidate;
            }
        }

        return $prefix . strtoupper(bin2hex(random_bytes(3)));
    }

    /**
     * Validate and persist a public inquiry submission.
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createPublicInquiry(array $payload, string $ip, string $userAgent): array
    {
        $lang = strtolower($this->cleanText((string) ($payload['lang'] ?? 'fa'), 8)) === 'en' ? 'en' : 'fa';

        // Honeypot trap
        $honeypot = trim((string) ($payload['website'] ?? $payload['company_site'] ?? ''));
        if ($honeypot !== '') {
            throw new InvalidArgumentException(
                $lang === 'en' ? 'Unable to verify form submission.' : 'تایید امنیتی فرم انجام نشد.'
            );
        }

        // Minimum form fill time check (optional client timestamp in ms)
        $startedAtMs = isset($payload['started_at']) ? (int) $payload['started_at'] : 0;
        if ($startedAtMs > 0) {
            $nowMs = (int) round(microtime(true) * 1000);
            if ($nowMs - $startedAtMs < 900) {
                throw new InvalidArgumentException(
                    $lang === 'en'
                        ? 'Please take a moment to review your details before submitting.'
                        : 'لطفاً پیش از ارسال، اطلاعات فرم را با دقت تکمیل کنید.'
                );
            }
        }

        $rateError = $this->checkRateLimit($ip);
        if ($rateError !== null) {
            throw new InquiryRateLimitException(
                $lang === 'en'
                    ? 'Too many requests from your connection. Please wait a few minutes or call our office directly.'
                    : 'تعداد درخواست‌های ارسالی در بازهٔ کوتاه به سقف مجاز رسیده است. لطفاً چند دقیقه صبر کنید یا مستقیم تماس بگیرید.'
            );
        }

        $name = $this->cleanText((string) ($payload['name'] ?? ''), 80);
        if ($name === '' || mb_strlen($name, 'UTF-8') < 2) {
            throw new InvalidArgumentException(
                $lang === 'en'
                    ? 'Please enter your full name (at least 2 characters).'
                    : 'لطفاً نام و نام خانوادگی خود را وارد کنید.'
            );
        }

        $phoneRaw = $this->cleanText((string) ($payload['phone'] ?? ''), 32);
        $phoneNormalized = self::normalizePhone($phoneRaw);
        if (!self::isValidPhone($phoneNormalized, $lang)) {
            throw new InvalidArgumentException(
                $lang === 'en'
                    ? 'Please enter a valid phone number (e.g., +98 912 345 6789 or 09123456789).'
                    : 'شمارهٔ تماس معتبر نیست؛ شمارهٔ ایران را کامل و با ۰ یا ۹۸+ وارد کنید.'
            );
        }

        $serviceKey = strtolower($this->cleanText((string) ($payload['service'] ?? ''), 45));
        if ($serviceKey === '' || !preg_match('/^[a-z][a-z0-9-]{1,40}$/', $serviceKey)) {
            throw new InvalidArgumentException(
                $lang === 'en'
                    ? 'Please select a product system.'
                    : 'لطفاً نوع محصول یا سیستم مورد نظر را انتخاب کنید.'
            );
        }

        $clientServiceLabel = $this->cleanText((string) ($payload['service_label'] ?? ''), 120);
        $serviceLabel = $this->resolveServiceLabel($serviceKey, $lang, $clientServiceLabel);

        $requestKind = strtolower($this->cleanText((string) ($payload['kind'] ?? ''), 24));
        if (!array_key_exists($requestKind, self::requestKinds())) {
            $requestKind = '';
        }

        $preferredTime = strtolower($this->cleanText((string) ($payload['preferred_time'] ?? ''), 24));
        if (!array_key_exists($preferredTime, self::preferredTimes())) {
            $preferredTime = '';
        }

        $sourcePage = strtolower($this->cleanText((string) ($payload['source_page'] ?? ''), 32));
        if (!in_array($sourcePage, ['contact', 'index', 'en-index', 'products'], true)) {
            $sourcePage = $lang === 'en' ? 'en-index' : 'contact';
        }

        $district = $this->cleanText((string) ($payload['district'] ?? ''), 80);
        $dimensions = $this->cleanText((string) ($payload['dimensions'] ?? ''), 80);
        $description = $this->cleanText((string) ($payload['description'] ?? ''), 1000);

        $timezone = $this->db->getSetting('timezone', Config::DEFAULT_TIMEZONE) ?: Config::DEFAULT_TIMEZONE;
        $nowUtc = gmdate('Y-m-d\TH:i:s\Z');
        $pdo = $this->db->pdo();

        $pdo->beginTransaction();
        try {
            $refCode = $this->generateUniqueRefCode($pdo, $timezone);
            $stmt = $pdo->prepare(
                'INSERT INTO inquiries (
                    ref_code, lang, source_page, name, phone_raw, phone_normalized,
                    service_key, service_label, request_kind, district, preferred_time,
                    dimensions, description, status, priority, admin_notes, assigned_to,
                    ip_address, user_agent, created_at, updated_at, reviewed_at
                ) VALUES (
                    :ref_code, :lang, :source_page, :name, :phone_raw, :phone_normalized,
                    :service_key, :service_label, :request_kind, :district, :preferred_time,
                    :dimensions, :description, :status, :priority, :admin_notes, :assigned_to,
                    :ip_address, :user_agent, :created_at, :updated_at, NULL
                )'
            );
            $stmt->execute([
                ':ref_code'         => $refCode,
                ':lang'             => $lang,
                ':source_page'      => $sourcePage,
                ':name'             => $name,
                ':phone_raw'        => $phoneRaw,
                ':phone_normalized' => $phoneNormalized,
                ':service_key'      => $serviceKey,
                ':service_label'    => $serviceLabel,
                ':request_kind'     => $requestKind,
                ':district'         => $district,
                ':preferred_time'   => $preferredTime,
                ':dimensions'       => $dimensions,
                ':description'      => $description,
                ':status'           => self::STATUS_NEW,
                ':priority'         => self::PRIORITY_NORMAL,
                ':admin_notes'      => '',
                ':assigned_to'      => '',
                ':ip_address'       => $ip,
                ':user_agent'       => mb_substr($userAgent, 0, 500, 'UTF-8'),
                ':created_at'       => $nowUtc,
                ':updated_at'       => $nowUtc,
            ]);
            $id = (int) $pdo->lastInsertId();

            $ev = $pdo->prepare(
                'INSERT INTO inquiry_events (inquiry_id, event_type, old_status, new_status, note, actor_user_id, actor_username, created_at)
                 VALUES (:inquiry_id, :event_type, NULL, :new_status, :note, NULL, :actor_username, :created_at)'
            );
            $ev->execute([
                ':inquiry_id'     => $id,
                ':event_type'     => 'submitted',
                ':new_status'     => self::STATUS_NEW,
                ':note'           => $lang === 'en' ? 'Submitted via public website form' : 'ثبت خودکار از فرم سایت',
                ':actor_username' => 'website',
                ':created_at'     => $nowUtc,
            ]);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->logger->error('inquiries', 'Failed inserting public inquiry', ['error' => $e->getMessage()]);
            throw new RuntimeException(
                $lang === 'en'
                    ? 'Could not save your request right now. Please try again or call our office.'
                    : 'خطا در ذخیره‌سازی درخواست روی سرور؛ می‌توانید متن آماده را کپی کنید یا مستقیم تماس بگیرید.'
            );
        }

        $this->recordRateLimitHit($ip);

        return [
            'ok'                => true,
            'id'                => $id,
            'ref_code'          => $refCode,
            'service_label'     => $serviceLabel,
            'phone_normalized'  => $phoneNormalized,
            'created_at'        => $nowUtc,
            'created_at_jalali' => JalaliDate::formatDateTime($nowUtc, $timezone, true),
        ];
    }

    public function countNew(): int
    {
        try {
            $stmt = $this->db->pdo()->prepare('SELECT COUNT(*) FROM inquiries WHERE status = :st');
            $stmt->execute([':st' => self::STATUS_NEW]);
            return (int) $stmt->fetchColumn();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * @return array<string, int>
     */
    public function statusCounts(): array
    {
        $counts = [
            'all_active'            => 0,
            self::STATUS_NEW             => 0,
            self::STATUS_IN_REVIEW       => 0,
            self::STATUS_VISIT_SCHEDULED => 0,
            self::STATUS_QUOTED          => 0,
            self::STATUS_DONE            => 0,
            self::STATUS_ARCHIVED        => 0,
        ];

        try {
            $stmt = $this->db->pdo()->query('SELECT status, COUNT(*) AS cnt FROM inquiries GROUP BY status');
            $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($rows as $row) {
                $st = (string) ($row['status'] ?? '');
                $cnt = (int) ($row['cnt'] ?? 0);
                if (array_key_exists($st, $counts)) {
                    $counts[$st] = $cnt;
                }
                if ($st !== self::STATUS_ARCHIVED) {
                    $counts['all_active'] += $cnt;
                }
            }
        } catch (\Throwable) {
            // Return zeroed counts
        }

        return $counts;
    }

    /**
     * @param array<string, string> $filters
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listInquiries(array $filters = [], int $limit = 80, int $offset = 0): array
    {
        $where = [];
        $params = [];

        $status = trim((string) ($filters['status'] ?? 'active'));
        $validStatuses = array_keys(self::statuses());
        if ($status === 'active') {
            $where[] = 'status != :arch_status';
            $params[':arch_status'] = self::STATUS_ARCHIVED;
        } elseif ($status !== '' && $status !== 'all' && in_array($status, $validStatuses, true)) {
            $where[] = 'status = :status';
            $params[':status'] = $status;
        }

        $service = trim((string) ($filters['service'] ?? ''));
        if ($service !== '') {
            $where[] = 'service_key = :service';
            $params[':service'] = $service;
        }

        $lang = trim((string) ($filters['lang'] ?? ''));
        if (in_array($lang, ['fa', 'en'], true)) {
            $where[] = 'lang = :lang';
            $params[':lang'] = $lang;
        }

        $kind = trim((string) ($filters['kind'] ?? ''));
        if ($kind !== '' && array_key_exists($kind, self::requestKinds())) {
            $where[] = 'request_kind = :kind';
            $params[':kind'] = $kind;
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $qNorm = self::toAsciiDigits($q);
            $where[] = '(name LIKE :q OR phone_raw LIKE :q OR phone_normalized LIKE :q_norm OR ref_code LIKE :q_norm OR district LIKE :q OR service_label LIKE :q OR description LIKE :q)';
            $params[':q'] = '%' . $q . '%';
            $params[':q_norm'] = '%' . $qNorm . '%';
        }

        $whereSql = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';
        $pdo = $this->db->pdo();

        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM inquiries {$whereSql}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $limit = max(1, min(500, $limit));
        $offset = max(0, $offset);

        $sql = "SELECT * FROM inquiries {$whereSql}
                ORDER BY
                  CASE status WHEN 'new' THEN 0 WHEN 'in_review' THEN 1 WHEN 'visit_scheduled' THEN 2 WHEN 'quoted' THEN 3 WHEN 'done' THEN 4 ELSE 5 END ASC,
                  CASE priority WHEN 'urgent' THEN 0 ELSE 1 END ASC,
                  id DESC
                LIMIT {$limit} OFFSET {$offset}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'items' => is_array($items) ? $items : [],
            'total' => $total,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $pdo = $this->db->pdo();
        $stmt = $pdo->prepare('SELECT * FROM inquiries WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        $evStmt = $pdo->prepare('SELECT * FROM inquiry_events WHERE inquiry_id = :id ORDER BY id DESC LIMIT 100');
        $evStmt->execute([':id' => $id]);
        $events = $evStmt->fetchAll(PDO::FETCH_ASSOC);
        $row['events'] = is_array($events) ? $events : [];
        return $row;
    }

    public function updateInquiry(
        int $id,
        string $newStatus,
        string $priority,
        string $adminNotes,
        string $eventNote,
        int $userId,
        string $username
    ): bool {
        $existing = $this->findById($id);
        if ($existing === null) {
            return false;
        }

        $validStatuses = array_keys(self::statuses());
        if (!in_array($newStatus, $validStatuses, true)) {
            throw new InvalidArgumentException('وضعیت انتخاب‌شده معتبر نیست.');
        }

        if (!in_array($priority, [self::PRIORITY_NORMAL, self::PRIORITY_URGENT], true)) {
            $priority = self::PRIORITY_NORMAL;
        }

        $cleanAdminNotes = $this->cleanText($adminNotes, 2000);
        $cleanEventNote = $this->cleanText($eventNote, 500);
        $oldStatus = (string) ($existing['status'] ?? self::STATUS_NEW);
        $nowUtc = gmdate('Y-m-d\TH:i:s\Z');
        $reviewedAt = $existing['reviewed_at'] ?? null;
        if (($reviewedAt === null || $reviewedAt === '') && $newStatus !== self::STATUS_NEW) {
            $reviewedAt = $nowUtc;
        }

        $pdo = $this->db->pdo();
        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare(
                'UPDATE inquiries
                 SET status = :status, priority = :priority, admin_notes = :admin_notes, updated_at = :updated_at, reviewed_at = :reviewed_at
                 WHERE id = :id'
            );
            $upd->execute([
                ':status'      => $newStatus,
                ':priority'    => $priority,
                ':admin_notes' => $cleanAdminNotes,
                ':updated_at'  => $nowUtc,
                ':reviewed_at' => $reviewedAt,
                ':id'          => $id,
            ]);

            $statusChanged = $oldStatus !== $newStatus;
            $noteChanged = $cleanEventNote !== '';
            if ($statusChanged || $noteChanged) {
                $ev = $pdo->prepare(
                    'INSERT INTO inquiry_events (inquiry_id, event_type, old_status, new_status, note, actor_user_id, actor_username, created_at)
                     VALUES (:inquiry_id, :event_type, :old_status, :new_status, :note, :actor_user_id, :actor_username, :created_at)'
                );
                $ev->execute([
                    ':inquiry_id'     => $id,
                    ':event_type'     => $statusChanged ? 'status_change' : 'note_added',
                    ':old_status'     => $statusChanged ? $oldStatus : null,
                    ':new_status'     => $statusChanged ? $newStatus : null,
                    ':note'           => $cleanEventNote !== '' ? $cleanEventNote : 'به‌روزرسانی پروندهٔ درخواست',
                    ':actor_user_id'  => $userId,
                    ':actor_username' => $username,
                    ':created_at'     => $nowUtc,
                ]);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        $this->audit->record($userId, $username, 'inquiry_update', 'inquiry', (string) $existing['ref_code'], [
            'old_status' => $oldStatus,
            'new_status' => $newStatus,
            'priority'   => $priority,
        ]);

        return true;
    }

    public function quickTransition(int $id, string $newStatus, int $userId, string $username): bool
    {
        $existing = $this->findById($id);
        if ($existing === null) {
            return false;
        }
        return $this->updateInquiry(
            $id,
            $newStatus,
            (string) ($existing['priority'] ?? self::PRIORITY_NORMAL),
            (string) ($existing['admin_notes'] ?? ''),
            '',
            $userId,
            $username
        );
    }

    /**
     * @param array<int, int> $ids
     */
    public function bulkSetStatus(array $ids, string $newStatus, int $userId, string $username): int
    {
        if (!in_array($newStatus, array_keys(self::statuses()), true)) {
            throw new InvalidArgumentException('وضعیت گروهی نامعتبر است.');
        }

        $updated = 0;
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id > 0 && $this->quickTransition($id, $newStatus, $userId, $username)) {
                $updated++;
            }
        }
        return $updated;
    }

    public function deleteArchived(int $id, int $userId, string $username): bool
    {
        $existing = $this->findById($id);
        if ($existing === null) {
            return false;
        }
        if ((string) ($existing['status'] ?? '') !== self::STATUS_ARCHIVED) {
            throw new InvalidArgumentException('فقط درخواست‌های منتقل‌شده به بایگانی قابل حذف دائم هستند.');
        }

        $stmt = $this->db->pdo()->prepare('DELETE FROM inquiries WHERE id = :id');
        $stmt->execute([':id' => $id]);

        $this->audit->record($userId, $username, 'inquiry_delete', 'inquiry', (string) ($existing['ref_code'] ?? $id), [
            'name' => (string) ($existing['name'] ?? ''),
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Sanitize cell value to prevent CSV spreadsheet formula injection.
     */
    public static function safeCsvCell(string $value): string
    {
        $clean = str_replace(["\r\n", "\r"], "\n", $value);
        if ($clean !== '' && preg_match('/^[=+\-@\t]/', $clean)) {
            return "'" . $clean;
        }
        return $clean;
    }

    /**
     * @param array<string, string> $filters
     * @return array<int, array<string, mixed>>
     */
    public function exportRows(array $filters = []): array
    {
        $res = $this->listInquiries($filters, 2000, 0);
        return $res['items'];
    }
}
