<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use PDO;

/**
 * Handles authentication, ARGON2ID/BCRYPT hashing, automatic rehash,
 * Google-style permanent sliding device tokens, progressive rate-limiting,
 * and file-token password reset without email.
 */
final class Auth
{
    /**
     * Publicly documented dummy bcrypt cost-12 hash from PHP manual used purely
     * to equalize timing when a submitted username does not exist.
     */
    private const DUMMY_TIMING_HASH = '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    private ?array $currentUser = null;
    private ?string $currentSelector = null;

    public function __construct(
        private readonly Config $config,
        private readonly Database $db,
        private readonly Logger $logger,
        private readonly AuditLog $audit
    ) {
    }

    public function initSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.use_only_cookies', '1');
        @ini_set('session.cookie_httponly', '1');

        session_name('ndt_admin_sess');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => $this->config->cookiePath(),
            'domain' => '',
            'secure' => $this->config->isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public function hasAnyUser(): bool
    {
        try {
            $count = (int) $this->db->pdo()->query('SELECT COUNT(*) FROM users')->fetchColumn();
            return $count > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function hashPassword(string $password): string
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_hash($password, PASSWORD_ARGON2ID, [
                'memory_cost' => 65536,
                'time_cost' => 4,
                'threads' => 1,
            ]);
        }
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    public static function needsRehash(string $hash): bool
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return password_needs_rehash($hash, PASSWORD_ARGON2ID, [
                'memory_cost' => 65536,
                'time_cost' => 4,
                'threads' => 1,
            ]);
        }
        return password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /**
     * Authenticate current request via PHP session + persistent device token cookie.
     * Performs sliding token rotation and refreshes the 400-day browser cookie on every visit.
     */
    public function authenticate(): ?array
    {
        if ($this->currentUser !== null) {
            return $this->currentUser;
        }

        $cookieData = $this->parseDeviceCookie();
        $sessionUserId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
        $sessionSelector = isset($_SESSION['device_selector']) ? (string) $_SESSION['device_selector'] : '';

        // Primary path: validate persistent device cookie (supports reopening browser indefinitely)
        if ($cookieData !== null) {
            $tokenRow = $this->findActiveDeviceToken($cookieData['selector']);
            if ($tokenRow !== null && $this->verifyDeviceValidator($tokenRow, $cookieData['validator'])) {
                $user = $this->findUserById((int) $tokenRow['user_id']);
                if ($user !== null) {
                    // Rotate validator if at least 2s elapsed (prevents multi-tab race), always refresh 400-day cookie
                    $this->rotateAndRefreshDeviceCookie($tokenRow, $cookieData['validator']);

                    if ($sessionUserId !== (int) $user['id'] || $sessionSelector !== $cookieData['selector']) {
                        session_regenerate_id(true);
                        $_SESSION['user_id'] = (int) $user['id'];
                        $_SESSION['device_selector'] = $cookieData['selector'];
                    }

                    $this->currentUser = $user;
                    $this->currentSelector = $cookieData['selector'];
                    return $this->currentUser;
                }
            }
            // Invalid or revoked cookie -> clear it & destroy session
            $this->clearDeviceCookie();
            $this->destroySessionOnly();
            return null;
        }

        // Fallback if cookie was stripped but session exists (verify device wasn't revoked)
        if ($sessionUserId > 0 && $sessionSelector !== '') {
            $tokenRow = $this->findActiveDeviceToken($sessionSelector);
            if ($tokenRow !== null && (int) $tokenRow['user_id'] === $sessionUserId) {
                $user = $this->findUserById($sessionUserId);
                if ($user !== null) {
                    $this->currentUser = $user;
                    $this->currentSelector = $sessionSelector;
                    return $this->currentUser;
                }
            }
            $this->destroySessionOnly();
        }

        return null;
    }

    public function currentUser(): ?array
    {
        return $this->currentUser;
    }

    public function currentSelector(): ?string
    {
        return $this->currentSelector;
    }

    /**
     * Check progressive rate limit for IP and username.
     *
     * @return array{blocked: bool, retry_after: int}
     */
    public function checkRateLimit(string $username): array
    {
        $ip = $this->config->clientIp();
        $normUser = mb_strtolower(trim($username), 'UTF-8');
        $now = time();
        $windowStart = $now - 1800; // 30-minute sliding window

        $stmt = $this->db->pdo()->prepare(
            'SELECT attempted_at FROM login_attempts
             WHERE success = 0 AND attempted_at >= :since AND (ip_address = :ip OR username = :user)
             ORDER BY attempted_at DESC'
        );
        $stmt->execute([
            ':since' => $windowStart,
            ':ip' => $ip,
            ':user' => $normUser,
        ]);
        $failures = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $count = count($failures);

        if ($count < 5) {
            return ['blocked' => false, 'retry_after' => 0];
        }

        $lockSeconds = match (true) {
            $count >= 12 => 900, // 15 min
            $count >= 8 => 300,  // 5 min
            default => 60,       // 1 min
        };

        $lastAttempt = (int) ($failures[0] ?? $now);
        $unlockAt = $lastAttempt + $lockSeconds;
        if ($now < $unlockAt) {
            return ['blocked' => true, 'retry_after' => $unlockAt - $now];
        }

        return ['blocked' => false, 'retry_after' => 0];
    }

    /**
     * Attempt user login with constant-time verification and permanent device registration.
     *
     * @return array{ok: bool, error?: string, user?: array<string, mixed>}
     */
    public function login(string $username, string $password): array
    {
        $normUser = mb_strtolower(trim($username), 'UTF-8');
        $rate = $this->checkRateLimit($normUser);
        if ($rate['blocked']) {
            $mins = max(1, (int) ceil($rate['retry_after'] / 60));
            $this->logger->warning('auth', 'Login blocked due to rate limit', ['username' => $normUser]);
            return [
                'ok' => false,
                'error' => 'تعداد تلاش‌های ناموفق بیش از حد مجاز بوده است. لطفاً ' . JalaliDate::toPersianDigits($mins) . ' دقیقه دیگر تلاش کنید.',
            ];
        }

        $stmt = $this->db->pdo()->prepare('SELECT * FROM users WHERE lower(username) = :username LIMIT 1');
        $stmt->execute([':username' => $normUser]);
        $user = $stmt->fetch();

        $hashToCheck = $user ? (string) $user['password_hash'] : self::DUMMY_TIMING_HASH;
        $verified = password_verify($password, $hashToCheck);

        // Enforce minimum uniform response floor (150ms) against timing side-channels
        usleep(random_int(25000, 55000));

        if (!$user || !$verified) {
            $this->recordLoginAttempt($normUser, false);
            $this->logger->warning('auth', 'Failed login attempt', ['username' => $normUser]);
            $this->audit->record(null, $normUser ?: 'unknown', 'login_failed', 'auth', $normUser);
            return ['ok' => false, 'error' => 'نام کاربری یا رمز عبور نادرست است.'];
        }

        $this->recordLoginAttempt($normUser, true);
        $this->clearOldFailures($normUser);

        if (self::needsRehash((string) $user['password_hash'])) {
            $newHash = self::hashPassword($password);
            $up = $this->db->pdo()->prepare('UPDATE users SET password_hash = :h, updated_at = :u WHERE id = :id');
            $up->execute([
                ':h' => $newHash,
                ':u' => gmdate('Y-m-d\TH:i:s\Z'),
                ':id' => (int) $user['id'],
            ]);
            $user['password_hash'] = $newHash;
        }

        // Optional RFC 6238 2FA challenge (disabled by default)
        if (!empty($user['totp_enabled']) && !empty($user['totp_secret'])) {
            session_regenerate_id(true);
            Csrf::rotate();
            $_SESSION['pending_2fa_user_id'] = (int) $user['id'];
            $_SESSION['pending_2fa_expires'] = time() + 300;
            return ['ok' => false, 'requires_2fa' => true, 'user' => $user];
        }

        return $this->finalizeDeviceLogin($user);
    }

    /**
     * Complete 2FA verification during login (accepts 6-digit TOTP or one-time recovery code).
     *
     * @return array{ok: bool, error?: string, user?: array<string, mixed>}
     */
    public function completeTotpLogin(string $code): array
    {
        $uid = (int) ($_SESSION['pending_2fa_user_id'] ?? 0);
        $exp = (int) ($_SESSION['pending_2fa_expires'] ?? 0);
        if ($uid <= 0 || $exp < time()) {
            $this->clearPending2fa();
            return ['ok' => false, 'error' => 'مهلت تأیید دوعاملی منقضی شده است. لطفاً دوباره وارد شوید.'];
        }

        $user = $this->findUserById($uid);
        if ($user === null || empty($user['totp_enabled']) || empty($user['totp_secret'])) {
            $this->clearPending2fa();
            return ['ok' => false, 'error' => 'حساب کاربری معتبر نیست.'];
        }

        $normUser = mb_strtolower((string) $user['username'], 'UTF-8');
        $rate = $this->checkRateLimit($normUser);
        if ($rate['blocked']) {
            return ['ok' => false, 'error' => 'تعداد تلاش‌های ناموفق بیش از حد است. چند دقیقه بعد دوباره تلاش کنید.'];
        }

        $clean = strtoupper(preg_replace('/[\s-]+/', '', trim($code)) ?? '');
        $ok = false;
        $usedRecovery = false;

        if (preg_match('/^\d{6}$/', $clean) && self::verifyTotpCode((string) $user['totp_secret'], $clean)) {
            $ok = true;
        } elseif ($clean !== '' && $this->consumeRecoveryCode($user, $clean)) {
            $ok = true;
            $usedRecovery = true;
        }

        usleep(random_int(25000, 45000));
        if (!$ok) {
            $this->recordLoginAttempt($normUser, false);
            $this->audit->record($uid, (string) $user['username'], 'totp_failed', 'auth', (string) $uid);
            return ['ok' => false, 'error' => 'کد احراز هویت دوعاملی یا کد بازیابی نادرست است.'];
        }

        $this->clearPending2fa();
        $this->recordLoginAttempt($normUser, true);
        $this->clearOldFailures($normUser);

        $res = $this->finalizeDeviceLogin($user);
        if ($usedRecovery) {
            $this->audit->record($uid, (string) $user['username'], 'totp_recovery_used', 'auth', (string) $uid);
        }
        return $res;
    }

    public function hasPending2fa(): bool
    {
        return ((int) ($_SESSION['pending_2fa_user_id'] ?? 0)) > 0
            && ((int) ($_SESSION['pending_2fa_expires'] ?? 0)) >= time();
    }

    public function clearPending2fa(): void
    {
        unset($_SESSION['pending_2fa_user_id'], $_SESSION['pending_2fa_expires']);
    }

    /**
     * @param array<string, mixed> $user
     * @return array{ok: bool, user: array<string, mixed>}
     */
    private function finalizeDeviceLogin(array $user): array
    {
        $selector = $this->registerDeviceToken((int) $user['id']);

        session_regenerate_id(true);
        Csrf::rotate();
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['device_selector'] = $selector;

        $this->currentUser = $user;
        $this->currentSelector = $selector;

        $this->logger->info('auth', 'User logged in', ['username' => $user['username']]);
        $this->audit->record((int) $user['id'], (string) $user['username'], 'login_success', 'device', $selector);

        return ['ok' => true, 'user' => $user];
    }

    public function logout(): void
    {
        $user = $this->currentUser;
        $selector = $this->currentSelector ?? ($_SESSION['device_selector'] ?? null);

        if (is_string($selector) && $selector !== '') {
            $stmt = $this->db->pdo()->prepare('UPDATE device_tokens SET revoked_at = :rev WHERE selector = :sel AND revoked_at IS NULL');
            $stmt->execute([
                ':rev' => gmdate('Y-m-d\TH:i:s\Z'),
                ':sel' => $selector,
            ]);
            if ($user !== null) {
                $this->audit->record((int) $user['id'], (string) $user['username'], 'logout', 'device', $selector);
            }
        }

        $this->clearDeviceCookie();
        $this->destroySessionOnly();
        $this->currentUser = null;
        $this->currentSelector = null;
    }

    /**
     * List all active (non-revoked) devices for a user.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listActiveDevices(int $userId): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT id, selector, device_name, browser, os, ip_address, created_at, last_seen_at
             FROM device_tokens
             WHERE user_id = :uid AND revoked_at IS NULL
             ORDER BY last_seen_at DESC'
        );
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll();
    }

    public function revokeDevice(int $userId, int $deviceId): bool
    {
        $stmt = $this->db->pdo()->prepare('SELECT selector FROM device_tokens WHERE id = :id AND user_id = :uid AND revoked_at IS NULL LIMIT 1');
        $stmt->execute([':id' => $deviceId, ':uid' => $userId]);
        $row = $stmt->fetch();
        if (!$row) {
            return false;
        }

        $up = $this->db->pdo()->prepare('UPDATE device_tokens SET revoked_at = :rev WHERE id = :id AND user_id = :uid');
        $up->execute([
            ':rev' => gmdate('Y-m-d\TH:i:s\Z'),
            ':id' => $deviceId,
            ':uid' => $userId,
        ]);

        if ($this->currentSelector === $row['selector']) {
            $this->clearDeviceCookie();
            $this->destroySessionOnly();
        }

        if ($this->currentUser) {
            $this->audit->record($userId, (string) $this->currentUser['username'], 'device_revoked', 'device', (string) $row['selector']);
        }
        return true;
    }

    public function revokeAllDevices(int $userId, bool $keepCurrent = true): int
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        if ($keepCurrent && $this->currentSelector !== null) {
            $stmt = $this->db->pdo()->prepare(
                'UPDATE device_tokens SET revoked_at = :rev WHERE user_id = :uid AND selector != :sel AND revoked_at IS NULL'
            );
            $stmt->execute([':rev' => $now, ':uid' => $userId, ':sel' => $this->currentSelector]);
        } else {
            $stmt = $this->db->pdo()->prepare(
                'UPDATE device_tokens SET revoked_at = :rev WHERE user_id = :uid AND revoked_at IS NULL'
            );
            $stmt->execute([':rev' => $now, ':uid' => $userId]);
            $this->clearDeviceCookie();
            $this->destroySessionOnly();
        }

        $count = $stmt->rowCount();
        if ($this->currentUser) {
            $this->audit->record($userId, (string) $this->currentUser['username'], 'devices_revoked_bulk', 'user', (string) $userId, [
                'keep_current' => $keepCurrent,
                'count' => $count,
            ]);
        }
        return $count;
    }

    /**
     * Change password and revoke all other devices automatically.
     *
     * @return array{ok: bool, error?: string}
     */
    public function changePassword(int $userId, string $currentPassword, string $newPassword): array
    {
        $user = $this->findUserById($userId);
        if (!$user || !password_verify($currentPassword, (string) $user['password_hash'])) {
            return ['ok' => false, 'error' => 'رمز عبور فعلی نادرست است.'];
        }

        $pwError = Validator::validateStrongPassword($newPassword);
        if ($pwError !== null) {
            return ['ok' => false, 'error' => $pwError];
        }

        $now = gmdate('Y-m-d\TH:i:s\Z');
        $newHash = self::hashPassword($newPassword);

        $stmt = $this->db->pdo()->prepare(
            'UPDATE users SET password_hash = :h, password_changed_at = :pca, updated_at = :u WHERE id = :id'
        );
        $stmt->execute([
            ':h' => $newHash,
            ':pca' => $now,
            ':u' => $now,
            ':id' => $userId,
        ]);

        // Revoke all other devices except current
        $revoked = $this->revokeAllDevices($userId, true);
        session_regenerate_id(true);
        $this->audit->record($userId, (string) $user['username'], 'password_changed', 'user', (string) $userId, [
            'other_devices_revoked' => $revoked,
        ]);
        $this->logger->info('auth', 'Password changed; other devices revoked', ['username' => $user['username'], 'revoked' => $revoked]);

        return ['ok' => true];
    }

    /**
     * Change admin username after verifying current password.
     *
     * @return array{ok: bool, error?: string}
     */
    public function changeUsername(int $userId, string $newUsername, string $currentPassword): array
    {
        $user = $this->findUserById($userId);
        if (!$user || !password_verify($currentPassword, (string) $user['password_hash'])) {
            return ['ok' => false, 'error' => 'رمز عبور فعلی نادرست است.'];
        }

        $clean = trim($newUsername);
        if ($err = Validator::validateUsername($clean)) {
            return ['ok' => false, 'error' => $err];
        }

        $chk = $this->db->pdo()->prepare('SELECT id FROM users WHERE lower(username) = :u AND id != :id LIMIT 1');
        $chk->execute([':u' => mb_strtolower($clean, 'UTF-8'), ':id' => $userId]);
        if ($chk->fetch()) {
            return ['ok' => false, 'error' => 'این نام کاربری قبلاً ثبت شده است.'];
        }

        $oldName = (string) $user['username'];
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $up = $this->db->pdo()->prepare('UPDATE users SET username = :u, updated_at = :ts WHERE id = :id');
        $up->execute([':u' => $clean, ':ts' => $now, ':id' => $userId]);

        $this->currentUser = $this->findUserById($userId);
        $this->audit->record($userId, $clean, 'username_changed', 'user', (string) $userId, ['from' => $oldName, 'to' => $clean]);
        return ['ok' => true];
    }

    // =========================================================================
    // Pure-PHP RFC 6238 TOTP 2FA + Recovery Codes + QR SVG Data-URI
    // =========================================================================

    /**
     * @return array{secret: string, otpauth_uri: string, qr_data_uri: string}
     */
    public function beginTotpEnrollment(string $username): array
    {
        $secret = (string) ($_SESSION['pending_totp_secret'] ?? '');
        if (!preg_match('/^[A-Z2-7]{16,64}$/', $secret)) {
            $secret = self::base32Encode(random_bytes(20));
            $_SESSION['pending_totp_secret'] = $secret;
        }
        $uri = self::buildOtpAuthUri($username, $secret, 'Novin Darb Tehran');
        return [
            'secret' => $secret,
            'otpauth_uri' => $uri,
            'qr_data_uri' => self::buildQrSvgDataUri($uri),
        ];
    }

    public function hasPendingTotpEnrollment(): bool
    {
        return preg_match('/^[A-Z2-7]{16,64}$/', (string) ($_SESSION['pending_totp_secret'] ?? '')) === 1;
    }

    public function cancelTotpEnrollment(): void
    {
        unset($_SESSION['pending_totp_secret']);
    }

    /**
     * Confirm TOTP enrollment with current password + valid 6-digit code.
     *
     * @return array{ok: bool, recovery_codes?: array<int, string>, error?: string}
     */
    public function confirmTotpEnrollment(int $userId, string $code, string $currentPassword): array
    {
        $secret = (string) ($_SESSION['pending_totp_secret'] ?? '');
        if (!preg_match('/^[A-Z2-7]{16,64}$/', $secret)) {
            return ['ok' => false, 'error' => 'نشست فعال‌سازی ۲FA یافت نشد. دوباره شروع کنید.'];
        }
        $user = $this->findUserById($userId);
        if (!$user || !password_verify($currentPassword, (string) $user['password_hash'])) {
            return ['ok' => false, 'error' => 'رمز عبور فعلی نادرست است.'];
        }
        if (!self::verifyTotpCode($secret, trim($code))) {
            return ['ok' => false, 'error' => 'کد ۶ رقمی واردشده مطابقت ندارد. ساعت گوشی و سرور را بررسی کنید.'];
        }

        $plainCodes = [];
        $hashedCodes = [];
        for ($i = 0; $i < 8; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(4)));
            $formatted = substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
            $plainCodes[] = $formatted;
            $hashedCodes[] = hash('sha256', $raw);
        }

        $up = $this->db->pdo()->prepare(
            'UPDATE users SET totp_secret = :s, totp_enabled = 1, recovery_codes_json = :rc, updated_at = :ts WHERE id = :id'
        );
        $up->execute([
            ':s' => $secret,
            ':rc' => json_encode($hashedCodes) ?: '[]',
            ':ts' => gmdate('Y-m-d\TH:i:s\Z'),
            ':id' => $userId,
        ]);

        $this->cancelTotpEnrollment();
        $this->currentUser = $this->findUserById($userId);
        $this->audit->record($userId, (string) $user['username'], 'totp_enabled', 'security', (string) $userId);
        return ['ok' => true, 'recovery_codes' => $plainCodes];
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function disableTotp(int $userId, string $currentPassword, string $code): array
    {
        $user = $this->findUserById($userId);
        if (!$user || !password_verify($currentPassword, (string) $user['password_hash'])) {
            return ['ok' => false, 'error' => 'رمز عبور فعلی نادرست است.'];
        }
        $secret = (string) ($user['totp_secret'] ?? '');
        $clean = strtoupper(preg_replace('/[\s-]+/', '', trim($code)) ?? '');
        $valid = ($secret !== '' && self::verifyTotpCode($secret, $clean)) || $this->consumeRecoveryCode($user, $clean);
        if (!$valid) {
            return ['ok' => false, 'error' => 'کد تأیید ۲FA یا کد بازیابی نامعتبر است.'];
        }

        $up = $this->db->pdo()->prepare(
            'UPDATE users SET totp_secret = NULL, totp_enabled = 0, recovery_codes_json = NULL, updated_at = :ts WHERE id = :id'
        );
        $up->execute([':ts' => gmdate('Y-m-d\TH:i:s\Z'), ':id' => $userId]);

        $this->currentUser = $this->findUserById($userId);
        $this->audit->record($userId, (string) $user['username'], 'totp_disabled', 'security', (string) $userId);
        return ['ok' => true];
    }

    public static function verifyTotpCode(string $base32Secret, string $code, int $window = 1): bool
    {
        $cleanCode = preg_replace('/\s+/', '', $code) ?? '';
        if (!preg_match('/^\d{6}$/', $cleanCode)) {
            return false;
        }
        $key = self::base32Decode($base32Secret);
        if ($key === '') {
            return false;
        }
        $timeSlice = (int) floor(time() / 30);
        for ($offset = -$window; $offset <= $window; $offset++) {
            $counter = $timeSlice + $offset;
            $binCounter = pack('N*', 0, $counter);
            $hmac = hash_hmac('sha1', $binCounter, $key, true);
            $offsetByte = ord($hmac[19]) & 0x0F;
            $value = (
                ((ord($hmac[$offsetByte]) & 0x7F) << 24) |
                ((ord($hmac[$offsetByte + 1]) & 0xFF) << 16) |
                ((ord($hmac[$offsetByte + 2]) & 0xFF) << 8) |
                (ord($hmac[$offsetByte + 3]) & 0xFF)
            ) % 1000000;
            $candidate = str_pad((string) $value, 6, '0', STR_PAD_LEFT);
            if (hash_equals($candidate, $cleanCode)) {
                return true;
            }
        }
        return false;
    }

    public static function buildOtpAuthUri(string $username, string $secret, string $issuer = 'NDT Admin'): string
    {
        $label = rawurlencode($issuer . ':' . $username);
        return 'otpauth://totp/' . $label
            . '?secret=' . rawurlencode($secret)
            . '&issuer=' . rawurlencode($issuer)
            . '&algorithm=SHA1&digits=6&period=30';
    }

    public static function base32Encode(string $data): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            if (strlen($chunk) < 5) {
                $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            }
            $out .= $alphabet[bindec($chunk)];
        }
        return $out;
    }

    public static function base32Decode(string $base32): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $clean = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $base32) ?? '');
        $bits = '';
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos($alphabet, $clean[$i]);
            if ($pos === false) {
                continue;
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr((int) bindec($byte));
            }
        }
        return $out;
    }

    /**
     * Pure-PHP Version 4-L (33x33) Byte-mode QR code SVG data-URI (CSP `img-src data:` safe, zero external CDN).
     */
    public static function buildQrSvgDataUri(string $text): string
    {
        // Version 4-L: 33x33 matrix, 80 data codewords + 20 EC codewords (1 block), Byte mode up to 78 chars
        $bytes = substr($text, 0, 78);
        $bits = '0100' . str_pad(decbin(strlen($bytes)), 8, '0', STR_PAD_LEFT);
        for ($i = 0; $i < strlen($bytes); $i++) {
            $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
        }
        $maxDataBits = 80 * 8;
        $bits .= str_repeat('0', min(4, $maxDataBits - strlen($bits)));
        if (strlen($bits) % 8 !== 0) {
            $bits .= str_repeat('0', 8 - (strlen($bits) % 8));
        }
        $padBytes = ['11101100', '00010001'];
        $pi = 0;
        while (strlen($bits) < $maxDataBits) {
            $bits .= $padBytes[$pi % 2];
            $pi++;
        }

        $dataCw = [];
        for ($i = 0; $i < 80; $i++) {
            $dataCw[] = (int) bindec(substr($bits, $i * 8, 8));
        }
        $ecCw = self::qrReedSolomon($dataCw, 20);
        $allCw = array_merge($dataCw, $ecCw);
        $bitStream = '';
        foreach ($allCw as $cw) {
            $bitStream .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
        }
        $bitStream .= str_repeat('0', 7); // Version 4 remainder bits

        $size = 33;
        $mat = array_fill(0, $size, array_fill(0, $size, -1)); // -1 unset, 0 light, 1 dark
        $reserved = array_fill(0, $size, array_fill(0, $size, false));

        $placeFinder = static function (int $r0, int $c0) use (&$mat, &$reserved, $size): void {
            for ($r = -1; $r <= 7; $r++) {
                for ($c = -1; $c <= 7; $c++) {
                    $rr = $r0 + $r;
                    $cc = $c0 + $c;
                    if ($rr < 0 || $rr >= $size || $cc < 0 || $cc >= $size) {
                        continue;
                    }
                    $dark = ($r >= 0 && $r <= 6 && $c >= 0 && $c <= 6) && (
                        $r === 0 || $r === 6 || $c === 0 || $c === 6 || ($r >= 2 && $r <= 4 && $c >= 2 && $c <= 4)
                    );
                    $mat[$rr][$cc] = $dark ? 1 : 0;
                    $reserved[$rr][$cc] = true;
                }
            }
        };
        $placeFinder(0, 0);
        $placeFinder(0, $size - 7);
        $placeFinder($size - 7, 0);

        // Alignment pattern at (26, 26) for Version 4
        for ($r = -2; $r <= 2; $r++) {
            for ($c = -2; $c <= 2; $c++) {
                $dark = (abs($r) === 2 || abs($c) === 2 || ($r === 0 && $c === 0));
                $mat[26 + $r][26 + $c] = $dark ? 1 : 0;
                $reserved[26 + $r][26 + $c] = true;
            }
        }

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $bit = ($i % 2 === 0) ? 1 : 0;
            $mat[6][$i] = $bit;
            $reserved[6][$i] = true;
            $mat[$i][6] = $bit;
            $reserved[$i][6] = true;
        }
        // Dark module & reserved format info cells
        $mat[25][8] = 1;
        $reserved[25][8] = true;
        for ($i = 0; $i < 9; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }
        for ($i = $size - 8; $i < $size; $i++) {
            $reserved[8][$i] = true;
            $reserved[$i][8] = true;
        }

        // Zig-zag bit placement with Mask 0 ((r + c) % 2 === 0)
        $bitIdx = 0;
        $bitLen = strlen($bitStream);
        $dir = -1;
        for ($col = $size - 1; $col > 0; $col -= 2) {
            if ($col === 6) {
                $col--;
            }
            for ($step = 0; $step < $size; $step++) {
                $row = ($dir === -1) ? ($size - 1 - $step) : $step;
                for ($dc = 0; $dc < 2; $dc++) {
                    $c = $col - $dc;
                    if ($reserved[$row][$c]) {
                        continue;
                    }
                    $b = ($bitIdx < $bitLen && $bitStream[$bitIdx] === '1') ? 1 : 0;
                    $bitIdx++;
                    if ((($row + $c) % 2) === 0) {
                        $b ^= 1;
                    }
                    $mat[$row][$c] = $b;
                }
            }
            $dir = -$dir;
        }

        // Format info for EC level L (01) + Mask 0 (000) => 01000 => precomputed BCH+XOR(0x5412) = 0x77C4 (111011111000100)
        $fmtBits = '111011111000100';
        for ($i = 0; $i < 6; $i++) {
            $val = (int) $fmtBits[$i];
            $mat[8][$i] = $val;
            $mat[$size - 1 - $i][8] = $val;
        }
        $mat[8][7] = (int) $fmtBits[6];
        $mat[8][8] = (int) $fmtBits[7];
        $mat[7][8] = (int) $fmtBits[8];
        for ($i = 9; $i < 15; $i++) {
            $val = (int) $fmtBits[$i];
            $mat[14 - $i][8] = $val;
            $mat[8][$size - 15 + $i] = $val;
        }
        $mat[$size - 8][8] = 1;
        $mat[8][$size - 8] = (int) $fmtBits[7];

        $paths = '';
        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($mat[$r][$c] === 1) {
                    $x = $c + 2;
                    $y = $r + 2;
                    $paths .= "M{$x},{$y}h1v1h-1z";
                }
            }
        }
        $vb = $size + 4;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $vb . ' ' . $vb . '" shape-rendering="crispEdges"><rect width="' . $vb . '" height="' . $vb . '" fill="#ffffff"/><path d="' . $paths . '" fill="#111111"/></svg>';
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * @param array<int, int> $data
     * @return array<int, int>
     */
    private static function qrReedSolomon(array $data, int $ecCount): array
    {
        $exp = array_fill(0, 512, 0);
        $log = array_fill(0, 256, 0);
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $log[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $exp[$i] = $exp[$i - 255];
        }

        $gen = [1];
        for ($i = 0; $i < $ecCount; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            $factor = $exp[$i];
            for ($j = 0; $j < count($gen); $j++) {
                $next[$j] ^= $gen[$j];
                $next[$j + 1] ^= ($gen[$j] === 0) ? 0 : $exp[$log[$gen[$j]] + $log[$factor]];
            }
            $gen = $next;
        }

        $res = array_merge($data, array_fill(0, $ecCount, 0));
        for ($i = 0; $i < count($data); $i++) {
            $coef = $res[$i];
            if ($coef !== 0) {
                $logCoef = $log[$coef];
                for ($j = 0; $j < count($gen); $j++) {
                    if ($gen[$j] !== 0) {
                        $res[$i + $j] ^= $exp[$logCoef + $log[$gen[$j]]];
                    }
                }
            }
        }
        return array_slice($res, count($data));
    }

    /**
     * @param array<string, mixed> $user
     */
    private function consumeRecoveryCode(array $user, string $normalizedCode): bool
    {
        if ($normalizedCode === '') {
            return false;
        }
        $codes = json_decode((string) ($user['recovery_codes_json'] ?? '[]'), true);
        if (!is_array($codes) || $codes === []) {
            return false;
        }
        $candidateHash = hash('sha256', $normalizedCode);
        foreach ($codes as $idx => $storedHash) {
            if (is_string($storedHash) && hash_equals($storedHash, $candidateHash)) {
                unset($codes[$idx]);
                $up = $this->db->pdo()->prepare('UPDATE users SET recovery_codes_json = :rc, updated_at = :ts WHERE id = :id');
                $up->execute([
                    ':rc' => json_encode(array_values($codes)) ?: '[]',
                    ':ts' => gmdate('Y-m-d\TH:i:s\Z'),
                    ':id' => (int) $user['id'],
                ]);
                return true;
            }
        }
        return false;
    }

    /**
     * Emergency password reset using a token file uploaded via FTP/cPanel File Manager.
     *
     * @return array{ok: bool, error?: string}
     */
    public function resetWithFileToken(string $username, string $submittedToken, string $newPassword): array
    {
        $tokenFile = $this->config->resetTokenPath;
        if (!is_file($tokenFile) || is_link($tokenFile)) {
            return ['ok' => false, 'error' => 'فایل توکن بازیابی روی سرور یافت نشد. ابتدا فایل reset-password.token را در مسیر ذخیره‌سازی قرار دهید.'];
        }

        $mtime = (int) @filemtime($tokenFile);
        if ($mtime <= 0 || (time() - $mtime) > Config::RESET_TOKEN_MAX_AGE) {
            return ['ok' => false, 'error' => 'فایل توکن منقضی شده است (حداکثر اعتبار ۱ ساعت). فایل جدیدی بسازید.'];
        }

        $expected = trim((string) @file_get_contents($tokenFile));
        if (strlen($expected) < 24) {
            return ['ok' => false, 'error' => 'محتوای فایل توکن باید حداقل ۲۴ کاراکتر تصادفی معتبر باشد.'];
        }

        usleep(random_int(25000, 50000));

        if (!hash_equals($expected, trim($submittedToken))) {
            $this->logger->warning('auth', 'Invalid file-token password reset attempt', ['username' => $username]);
            return ['ok' => false, 'error' => 'توکن واردشده با فایل روی سرور مطابقت ندارد.'];
        }

        $normUser = mb_strtolower(trim($username), 'UTF-8');
        $stmt = $this->db->pdo()->prepare('SELECT * FROM users WHERE lower(username) = :u LIMIT 1');
        $stmt->execute([':u' => $normUser]);
        $user = $stmt->fetch();
        if (!$user) {
            return ['ok' => false, 'error' => 'نام کاربری یافت نشد.'];
        }

        $pwError = Validator::validateStrongPassword($newPassword);
        if ($pwError !== null) {
            return ['ok' => false, 'error' => $pwError];
        }

        $now = gmdate('Y-m-d\TH:i:s\Z');
        $up = $this->db->pdo()->prepare('UPDATE users SET password_hash = :h, password_changed_at = :pca, updated_at = :u WHERE id = :id');
        $up->execute([
            ':h' => self::hashPassword($newPassword),
            ':pca' => $now,
            ':u' => $now,
            ':id' => (int) $user['id'],
        ]);

        // Revoke ALL active devices and consume token file immediately
        $this->revokeAllDevices((int) $user['id'], false);
        @unlink($tokenFile);

        $this->audit->record((int) $user['id'], (string) $user['username'], 'password_reset_file_token', 'user', (string) $user['id']);
        $this->logger->info('auth', 'Password reset completed via file token', ['username' => $user['username']]);

        return ['ok' => true];
    }

    /**
     * @return array{selector: string, validator: string}|null
     */
    private function parseDeviceCookie(): ?array
    {
        $raw = $_COOKIE[Config::COOKIE_NAME] ?? '';
        if (!is_string($raw) || !preg_match('/^([a-f0-9]{32}):([a-f0-9]{64})$/', $raw, $m)) {
            return null;
        }
        return ['selector' => $m[1], 'validator' => $m[2]];
    }

    private function findActiveDeviceToken(string $selector): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT * FROM device_tokens WHERE selector = :sel AND revoked_at IS NULL LIMIT 1'
        );
        $stmt->execute([':sel' => $selector]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function verifyDeviceValidator(array $tokenRow, string $validator): bool
    {
        $hash = hash('sha256', $validator);
        if (hash_equals((string) $tokenRow['validator_hash'], $hash)) {
            return true;
        }
        // Grace window (10s) for parallel tab loads right after rotation
        $prevHash = (string) ($tokenRow['prev_validator_hash'] ?? '');
        $rotatedAt = (int) ($tokenRow['rotated_at'] ?? 0);
        if ($prevHash !== '' && (time() - $rotatedAt) <= 10 && hash_equals($prevHash, $hash)) {
            return true;
        }
        return false;
    }

    private function rotateAndRefreshDeviceCookie(array $tokenRow, string $currentValidator): void
    {
        $selector = (string) $tokenRow['selector'];
        $nowTs = time();
        $nowIso = gmdate('Y-m-d\TH:i:s\Z');
        $lastRotated = (int) ($tokenRow['rotated_at'] ?? 0);

        $cookieValidator = $currentValidator;
        if (($nowTs - $lastRotated) >= 2) {
            $cookieValidator = bin2hex(random_bytes(32));
            $newHash = hash('sha256', $cookieValidator);
            $stmt = $this->db->pdo()->prepare(
                'UPDATE device_tokens
                 SET prev_validator_hash = validator_hash,
                     validator_hash = :new_hash,
                     rotated_at = :rotated_at,
                     last_seen_at = :last_seen,
                     ip_address = :ip
                 WHERE id = :id'
            );
            $stmt->execute([
                ':new_hash' => $newHash,
                ':rotated_at' => $nowTs,
                ':last_seen' => $nowIso,
                ':ip' => $this->config->clientIp(),
                ':id' => (int) $tokenRow['id'],
            ]);
        } else {
            $stmt = $this->db->pdo()->prepare('UPDATE device_tokens SET last_seen_at = :last_seen WHERE id = :id');
            $stmt->execute([':last_seen' => $nowIso, ':id' => (int) $tokenRow['id']]);
        }

        $this->issueDeviceCookie($selector, $cookieValidator);
    }

    private function registerDeviceToken(int $userId): string
    {
        $selector = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));
        $validatorHash = hash('sha256', $validator);
        $nowIso = gmdate('Y-m-d\TH:i:s\Z');
        $ua = $this->config->userAgent();
        $parsed = self::parseUserAgent($ua);

        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO device_tokens (user_id, selector, validator_hash, prev_validator_hash, rotated_at, device_name, browser, os, user_agent, ip_address, created_at, last_seen_at)
             VALUES (:uid, :sel, :vh, NULL, :rot, :dname, :browser, :os, :ua, :ip, :cat, :seen)'
        );
        $stmt->execute([
            ':uid' => $userId,
            ':sel' => $selector,
            ':vh' => $validatorHash,
            ':rot' => time(),
            ':dname' => $parsed['device_name'],
            ':browser' => $parsed['browser'],
            ':os' => $parsed['os'],
            ':ua' => $ua,
            ':ip' => $this->config->clientIp(),
            ':cat' => $nowIso,
            ':seen' => $nowIso,
        ]);

        $this->issueDeviceCookie($selector, $validator);
        return $selector;
    }

    private function issueDeviceCookie(string $selector, string $validator): void
    {
        setcookie(Config::COOKIE_NAME, $selector . ':' . $validator, [
            'expires' => time() + Config::COOKIE_MAX_AGE_SECONDS,
            'path' => $this->config->cookiePath(),
            'domain' => '',
            'secure' => $this->config->isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function clearDeviceCookie(): void
    {
        setcookie(Config::COOKIE_NAME, '', [
            'expires' => time() - 3600,
            'path' => $this->config->cookiePath(),
            'domain' => '',
            'secure' => $this->config->isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        unset($_COOKIE[Config::COOKIE_NAME]);
    }

    private function destroySessionOnly(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 3600,
                'path' => $params['path'] ?: '/',
                'domain' => $params['domain'] ?: '',
                'secure' => (bool) $params['secure'],
                'httponly' => (bool) $params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
            session_start();
        }
    }

    private function findUserById(int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    private function recordLoginAttempt(string $username, bool $success): void
    {
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO login_attempts (ip_address, username, attempted_at, success) VALUES (:ip, :u, :ts, :ok)'
        );
        $stmt->execute([
            ':ip' => $this->config->clientIp(),
            ':u' => $username,
            ':ts' => time(),
            ':ok' => $success ? 1 : 0,
        ]);
    }

    private function clearOldFailures(string $username): void
    {
        $cutoff = time() - 86400;
        $stmt = $this->db->pdo()->prepare(
            'DELETE FROM login_attempts WHERE (ip_address = :ip AND username = :u) OR attempted_at < :cutoff'
        );
        $stmt->execute([
            ':ip' => $this->config->clientIp(),
            ':u' => $username,
            ':cutoff' => $cutoff,
        ]);
    }

    /**
     * @return array{device_name: string, browser: string, os: string}
     */
    public static function parseUserAgent(string $ua): array
    {
        $browser = 'مرورگر ناشناس';
        if (str_contains($ua, 'Edg/')) {
            $browser = 'Microsoft Edge';
        } elseif (str_contains($ua, 'OPR/') || str_contains($ua, 'Opera')) {
            $browser = 'Opera';
        } elseif (str_contains($ua, 'Firefox/')) {
            $browser = 'Firefox';
        } elseif (str_contains($ua, 'Chrome/') && !str_contains($ua, 'Chromium')) {
            $browser = 'Google Chrome';
        } elseif (str_contains($ua, 'Safari/') && !str_contains($ua, 'Chrome/')) {
            $browser = 'Safari';
        }

        $os = 'سیستم ناشناس';
        if (str_contains($ua, 'iPhone')) {
            $os = 'iPhone (iOS)';
        } elseif (str_contains($ua, 'iPad')) {
            $os = 'iPadOS';
        } elseif (str_contains($ua, 'Android')) {
            $os = 'Android';
        } elseif (str_contains($ua, 'Windows NT')) {
            $os = 'Windows';
        } elseif (str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS X')) {
            $os = 'macOS';
        } elseif (str_contains($ua, 'Linux')) {
            $os = 'Linux';
        }

        return [
            'device_name' => $browser . ' روی ' . $os,
            'browser' => $browser,
            'os' => $os,
        ];
    }
}
