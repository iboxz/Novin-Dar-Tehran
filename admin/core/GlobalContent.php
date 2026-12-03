<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use NdtAdmin\Core\Contracts\ContentStoreInterface;
use RuntimeException;

/**
 * Single Source of Truth (SSOT) for Business Profile, Chrome, Navigation & Footer CTAs
 * (Phase 4: Layer A3). Implements ContentStoreInterface backed by SQLite `global_settings`.
 */
final class GlobalContent implements ContentStoreInterface
{
    public const KEY_BUSINESS_PROFILE = 'business_profile';
    public const KEY_NAV_FA = 'navigation_fa';
    public const KEY_NAV_EN = 'navigation_en';
    public const KEY_CHROME_FA = 'chrome_fa';
    public const KEY_CHROME_EN = 'chrome_en';
    public const KEY_PUBLISH_HASH = 'global_last_published_hash';

    public function __construct(
        private readonly Config $config,
        private readonly Database $db,
        private readonly SafeWriter $writer,
        private readonly AuditLog $audit,
        private readonly Logger $logger
    ) {
    }

    /**
     * Seed `global_settings` on first run from current site files without retaining [PLACEHOLDER_*].
     */
    public function ensureSeeded(): void
    {
        try {
            $existing = $this->getRawJson(self::KEY_BUSINESS_PROFILE);
            if ($existing !== null) {
                return;
            }
        } catch (\Throwable) {
            return;
        }

        $defaults = $this->defaultSeedsFromDisk();
        $pdo = $this->db->pdo();
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT OR IGNORE INTO global_settings (key, value_json, updated_at) VALUES (:k, :v, :u)'
            );
            foreach ($defaults as $k => $val) {
                $stmt->execute([
                    ':k' => $k,
                    ':v' => json_encode($val, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}',
                    ':u' => $now,
                ]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    // =========================================================================
    // ContentStoreInterface
    // =========================================================================

    public function all(string $entityType, ?string $lang = null): array
    {
        $this->ensureSeeded();
        return match ($entityType) {
            'business_profile' => [['key' => self::KEY_BUSINESS_PROFILE, 'data' => $this->getBusinessProfile()]],
            'navigation' => $lang === 'en'
                ? [['key' => self::KEY_NAV_EN, 'lang' => 'en', 'data' => $this->getNav('en')]]
                : ($lang === 'fa'
                    ? [['key' => self::KEY_NAV_FA, 'lang' => 'fa', 'data' => $this->getNav('fa')]]
                    : [
                        ['key' => self::KEY_NAV_FA, 'lang' => 'fa', 'data' => $this->getNav('fa')],
                        ['key' => self::KEY_NAV_EN, 'lang' => 'en', 'data' => $this->getNav('en')],
                    ]),
            'page_section' => [
                ['key' => self::KEY_CHROME_FA, 'lang' => 'fa', 'data' => $this->getChrome('fa')],
                ['key' => self::KEY_CHROME_EN, 'lang' => 'en', 'data' => $this->getChrome('en')],
            ],
            default => [],
        };
    }

    public function find(string $entityType, string $key, ?string $lang = null): ?array
    {
        $this->ensureSeeded();
        return match ($entityType) {
            'business_profile' => $this->getBusinessProfile(),
            'navigation' => ['items' => $this->getNav($lang === 'en' || str_ends_with($key, '_en') ? 'en' : 'fa')],
            'page_section' => $this->getChrome($lang === 'en' || str_ends_with($key, '_en') ? 'en' : 'fa'),
            default => null,
        };
    }

    public function save(string $entityType, string $key, array $payload, int $actorUserId): bool
    {
        $this->ensureSeeded();
        $res = match ($entityType) {
            'business_profile' => $this->saveBusinessProfile($payload, $actorUserId, 'admin'),
            'navigation' => $this->saveNav(str_ends_with($key, '_en') ? 'en' : 'fa', (array) ($payload['items'] ?? $payload), $actorUserId, 'admin'),
            'page_section' => $this->saveChrome(str_ends_with($key, '_en') ? 'en' : 'fa', $payload, $actorUserId, 'admin'),
            default => ['ok' => false],
        };
        return !empty($res['ok']);
    }

    public function delete(string $entityType, string $key, int $actorUserId): bool
    {
        // Global profile/navigation keys cannot be deleted, only reset via default seeds
        return false;
    }

    // =========================================================================
    // Typed Getters & Savers
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    public function getBusinessProfile(): array
    {
        $this->ensureSeeded();
        $row = $this->getRawJson(self::KEY_BUSINESS_PROFILE);
        $defaults = $this->defaultSeedsFromDisk()[self::KEY_BUSINESS_PROFILE];
        return is_array($row) ? array_replace_recursive($defaults, $row) : $defaults;
    }

    /**
     * @return array<int, array{id: string, title: string, href: string}>
     */
    public function getNav(string $lang = 'fa'): array
    {
        $this->ensureSeeded();
        $key = $lang === 'en' ? self::KEY_NAV_EN : self::KEY_NAV_FA;
        $row = $this->getRawJson($key);
        $items = (is_array($row) && isset($row['items']) && is_array($row['items']))
            ? $row['items']
            : $this->defaultSeedsFromDisk()[$key]['items'];
        foreach ($items as &$item) {
            if (is_array($item) && isset($item['href'])) {
                $item['href'] = $this->normalizePublicHref((string) $item['href']);
            }
        }
        unset($item);
        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    public function getChrome(string $lang = 'fa'): array
    {
        $this->ensureSeeded();
        $key = $lang === 'en' ? self::KEY_CHROME_EN : self::KEY_CHROME_FA;
        $row = $this->getRawJson($key);
        $defaults = $this->defaultSeedsFromDisk()[$key];
        $merged = is_array($row) ? array_replace_recursive($defaults, $row) : $defaults;
        foreach (['header_cta_href', 'footer_primary_href', 'footer_secondary_href'] as $hf) {
            if (isset($merged[$hf])) {
                $merged[$hf] = $this->normalizePublicHref((string) $merged[$hf]);
            }
        }
        return $merged;
    }

    /**
     * Validate and save Business Profile into `global_settings`.
     *
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors: array<int, string>}
     */
    public function saveBusinessProfile(array $input, int $userId, string $username): array
    {
        $errors = [];

        $nameFa = $this->cleanText($input['name_fa'] ?? '');
        $nameEn = $this->cleanText($input['name_en'] ?? '');
        if ($nameFa === '') {
            $errors[] = 'نام فارسی کسب‌وکار الزامی است.';
        }
        if ($nameEn === '') {
            $errors[] = 'نام انگلیسی کسب‌وکار الزامی است.';
        }

        // Phones
        $rawPhones = $input['phones'] ?? [];
        if (is_string($rawPhones)) {
            $rawPhones = preg_split('/[\r\n,،]+/', $rawPhones) ?: [];
        }
        $phones = [];
        foreach ((array) $rawPhones as $ph) {
            $p = $this->cleanText($ph);
            if ($p === '' || str_contains(strtoupper($p), 'PLACEHOLDER')) {
                continue;
            }
            $digits = $this->normalizePhoneDigits($p);
            if (!preg_match('/^(?:0|\+?98)(?:9\d{9}|[1-8]\d{7,10})$/', $digits)) {
                $errors[] = "فرمت شماره تماس نامعتبر است: {$p} (شماره ایران با ۰ یا ۹۸+ وارد کنید)";
            } else {
                $phones[] = $p;
            }
        }

        $messenger = trim((string) ($input['messenger'] ?? ''));
        if (str_contains(strtoupper($messenger), 'PLACEHOLDER')) {
            $messenger = '';
        }
        if ($messenger !== '') {
            if (!preg_match('/^https:\/\//i', $messenger) || !filter_var($messenger, FILTER_VALIDATE_URL)) {
                $errors[] = 'لینک پیام‌رسان باید با https:// و نشانی معتبر شروع شود.';
            }
        }

        $email = trim((string) ($input['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'فرمت ایمیل کسب‌وکار معتبر نیست.';
        }

        // Social URLs
        $rawSocials = $input['socials'] ?? [];
        if (is_string($rawSocials)) {
            $rawSocials = preg_split('/[\r\n]+/', $rawSocials) ?: [];
        }
        $socials = [];
        foreach ((array) $rawSocials as $soc) {
            $u = trim((string) $soc);
            if ($u === '') {
                continue;
            }
            if (!preg_match('/^https?:\/\//i', $u) || !filter_var($u, FILTER_VALIDATE_URL)) {
                $errors[] = "نشانی شبکهٔ اجتماعی نامعتبر است: {$u}";
            } else {
                $socials[] = $u;
            }
        }

        // Alt names
        $rawAlts = $input['alt_names'] ?? ['NDT', 'Novin Darb Tehran'];
        if (is_string($rawAlts)) {
            $rawAlts = array_map('trim', explode(',', $rawAlts));
        }
        $altNames = array_values(array_filter(array_map([$this, 'cleanText'], (array) $rawAlts), static fn (string $v): bool => $v !== ''));

        $opens = trim((string) ($input['opens'] ?? '08:00'));
        $closes = trim((string) ($input['closes'] ?? '18:00'));
        if (!preg_match('/^\d{2}:\d{2}$/', $opens) || !preg_match('/^\d{2}:\d{2}$/', $closes)) {
            $errors[] = 'ساعت شروع و پایان باید به فرمت HH:MM (مانند 08:00 و 18:00) باشد.';
        }

        $allowedDays = ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
        $days = array_values(array_intersect($allowedDays, (array) ($input['day_of_week'] ?? ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'])));

        foreach (['name_fa' => $nameFa, 'name_en' => $nameEn, 'hours_short_fa' => (string) ($input['hours_short_fa'] ?? ''), 'hours_detail_fa' => (string) ($input['hours_detail_fa'] ?? ''), 'hours_short_en' => (string) ($input['hours_short_en'] ?? ''), 'area_served_fa' => (string) ($input['area_served_fa'] ?? ''), 'area_served_en' => (string) ($input['area_served_en'] ?? '')] as $fld => $val) {
            if ($this->containsHtmlTag($val)) {
                $errors[] = "کد HTML خام در فیلد {$fld} مجاز نیست.";
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $prev = $this->getBusinessProfile();
        $addrIn = is_array($input['address'] ?? null) ? $input['address'] : [];
        $profile = [
            'name_fa' => $nameFa,
            'name_en' => $nameEn,
            'alt_names' => $altNames,
            'phones' => $phones,
            'messenger' => $messenger,
            'email' => $email,
            'address' => [
                'street' => $this->cleanText($addrIn['street'] ?? ($input['address_street'] ?? ($prev['address']['street'] ?? ''))),
                'street_en' => $this->cleanText($addrIn['street_en'] ?? ($input['address_street_en'] ?? ($prev['address']['street_en'] ?? ''))),
                'city' => $this->cleanText($addrIn['city'] ?? ($input['address_city'] ?? ($prev['address']['city'] ?? 'تهران'))),
                'province' => $this->cleanText($addrIn['province'] ?? ($input['address_province'] ?? ($prev['address']['province'] ?? 'تهران'))),
                'postal_code' => $this->cleanText($addrIn['postal_code'] ?? ($input['address_postal'] ?? ($prev['address']['postal_code'] ?? ''))),
            ],
            'hours_short_fa' => $this->cleanText($input['hours_short_fa'] ?? ($prev['hours_short_fa'] ?? '')),
            'hours_detail_fa' => $this->cleanText($input['hours_detail_fa'] ?? ($prev['hours_detail_fa'] ?? '')),
            'hours_short_en' => $this->cleanText($input['hours_short_en'] ?? ($prev['hours_short_en'] ?? '')),
            'hours_structured' => [
                'dayOfWeek' => $days,
                'opens' => $opens,
                'closes' => $closes,
            ],
            'area_served_fa' => $this->cleanText($input['area_served_fa'] ?? ($prev['area_served_fa'] ?? 'تهران')),
            'area_served_en' => $this->cleanText($input['area_served_en'] ?? ($prev['area_served_en'] ?? 'Tehran')),
            'socials' => $socials,
            'logo' => $this->cleanMediaPath((string) ($input['logo'] ?? ($prev['logo'] ?? 'assets/logo/NDT-logo-mark.svg'))),
            'favicon' => $this->cleanMediaPath((string) ($input['favicon'] ?? ($prev['favicon'] ?? 'assets/logo/NDT-logo-mark.svg'))),
        ];

        $this->putRawJson(self::KEY_BUSINESS_PROFILE, $profile);
        $this->audit->record($userId ?: null, $username, 'global_profile_saved', 'global_settings', self::KEY_BUSINESS_PROFILE, [
            'name_fa' => $nameFa,
            'phones_count' => count($phones),
        ]);

        return ['ok' => true, 'errors' => []];
    }

    /**
     * @param array<int, array<string, mixed>> $items
     * @return array{ok: bool, errors: array<int, string>}
     */
    public function saveNav(string $lang, array $items, int $userId, string $username): array
    {
        $lang = $lang === 'en' ? 'en' : 'fa';
        $errors = [];
        $clean = [];
        foreach ($items as $idx => $item) {
            $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($item['id'] ?? ('nav_' . ($idx + 1))));
            $title = $this->cleanText($item['title'] ?? '');
            $href = trim((string) ($item['href'] ?? ''));
            if ($title === '' || $href === '') {
                continue;
            }
            if ($this->containsHtmlTag($title) || preg_match('/^\s*(javascript|data|vbscript):/i', $href)) {
                $errors[] = 'مقادیر ناامن در منوی ناوبری شناسایی شد.';
                continue;
            }
            $clean[] = [
                'id' => $id !== '' ? $id : ('item_' . ($idx + 1)),
                'title' => $title,
                'href' => $this->normalizePublicHref($href),
            ];
        }
        if ($clean === []) {
            $errors[] = 'حداقل یک آیتم منو الزامی است.';
        }
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $key = $lang === 'en' ? self::KEY_NAV_EN : self::KEY_NAV_FA;
        $this->putRawJson($key, ['items' => $clean]);
        $this->audit->record($userId ?: null, $username, 'global_nav_saved', 'global_settings', $key, ['count' => count($clean)]);
        return ['ok' => true, 'errors' => []];
    }

    /**
     * @param array<string, mixed> $input
     * @return array{ok: bool, errors: array<int, string>}
     */
    public function saveChrome(string $lang, array $input, int $userId, string $username): array
    {
        $lang = $lang === 'en' ? 'en' : 'fa';
        $key = $lang === 'en' ? self::KEY_CHROME_EN : self::KEY_CHROME_FA;
        $prev = $this->getChrome($lang);
        $errors = [];

        $merged = [
            'home_aria' => $this->cleanText($input['home_aria'] ?? ($prev['home_aria'] ?? '')),
            'header_cta_label' => $this->cleanText($input['header_cta_label'] ?? ($prev['header_cta_label'] ?? '')),
            'header_cta_href' => $this->normalizePublicHref(trim((string) ($input['header_cta_href'] ?? ($prev['header_cta_href'] ?? '')))),
            'footer_eyebrow' => $this->cleanText($input['footer_eyebrow'] ?? ($prev['footer_eyebrow'] ?? '')),
            'footer_title_start' => $this->cleanText($input['footer_title_start'] ?? ($prev['footer_title_start'] ?? ''), false),
            'footer_title_accent' => $this->cleanText($input['footer_title_accent'] ?? ($prev['footer_title_accent'] ?? '')),
            'footer_description' => $this->cleanText($input['footer_description'] ?? ($prev['footer_description'] ?? '')),
            'footer_primary_label' => $this->cleanText($input['footer_primary_label'] ?? ($prev['footer_primary_label'] ?? '')),
            'footer_primary_href' => $this->normalizePublicHref(trim((string) ($input['footer_primary_href'] ?? ($prev['footer_primary_href'] ?? '')))),
            'footer_secondary_label' => $this->cleanText($input['footer_secondary_label'] ?? ($prev['footer_secondary_label'] ?? '')),
            'footer_secondary_href' => $this->normalizePublicHref(trim((string) ($input['footer_secondary_href'] ?? ($prev['footer_secondary_href'] ?? '')))),
            'services_heading' => $this->cleanText($input['services_heading'] ?? ($prev['services_heading'] ?? '')),
            'wordmark' => $this->cleanText($input['wordmark'] ?? ($prev['wordmark'] ?? '')),
            'legal' => $this->cleanText($input['legal'] ?? ($prev['legal'] ?? '')),
            'to_top_label' => $this->cleanText($input['to_top_label'] ?? ($prev['to_top_label'] ?? '')),
        ];

        foreach ($merged as $k => $v) {
            if ($this->containsHtmlTag($v)) {
                $errors[] = "کد HTML خام در فیلد {$k} مجاز نیست.";
            }
            if (str_ends_with($k, '_href') && preg_match('/^\s*(javascript|data|vbscript):/i', $v)) {
                $errors[] = "نشانی لینک نامعتبر در {$k}.";
            }
        }

        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        $this->putRawJson($key, $merged);
        $this->audit->record($userId ?: null, $username, 'global_chrome_saved', 'global_settings', $key, []);
        return ['ok' => true, 'errors' => []];
    }

    // =========================================================================
    // Unified Static Sync Builders (src/chrome.js, contact.html, llms*.txt)
    // =========================================================================

    /**
     * Compute deterministic SHA-256 fingerprint of all global settings in SQLite.
     */
    public function currentFingerprint(): string
    {
        $payload = [
            'profile' => $this->getBusinessProfile(),
            'nav_fa' => $this->getNav('fa'),
            'nav_en' => $this->getNav('en'),
            'chrome_fa' => $this->getChrome('fa'),
            'chrome_en' => $this->getChrome('en'),
        ];
        return hash('sha256', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '');
    }

    public function hasPendingChanges(): bool
    {
        $syncFiles = $this->buildSyncFiles();
        foreach ($syncFiles as $info) {
            if (!empty($info['changed'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Build updated in-memory contents for public files managed by GlobalContent
     * (`src/chrome.js`, `contact.html`, `src/contact.js`, `llms.txt`, `llms-full.txt`).
     *
     * @param array<string, string> $bufferOverrides
     * @return array<string, array{current: string, proposed: string, changed: bool, diff: array<int, array<string, mixed>>}>
     */
    public function buildSyncFiles(?string $baseUrlOverride = null, array $bufferOverrides = []): array
    {
        $profile = $this->getBusinessProfile();
        $navFa = $this->getNav('fa');
        $navEn = $this->getNav('en');
        $chromeFa = $this->getChrome('fa');
        $chromeEn = $this->getChrome('en');

        $out = [];

        // 1. src/chrome.js
        $chromeRaw = $bufferOverrides['src/chrome.js'] ?? $this->writer->readSiteFile('src/chrome.js');
        if ($chromeRaw !== null) {
            $updatedChrome = $this->applyToChromeJs($chromeRaw, $profile, $navFa, $navEn, $chromeFa, $chromeEn);
            $out['src/chrome.js'] = [
                'current' => $chromeRaw,
                'proposed' => $updatedChrome,
                'changed' => $updatedChrome !== $chromeRaw,
                'diff' => $updatedChrome !== $chromeRaw ? SafeWriter::computeDiff($chromeRaw, $updatedChrome) : [],
            ];
        }

        // 2. contact.html (hours/area region + noscript footer)
        $contactRaw = $bufferOverrides['contact.html'] ?? $this->writer->readSiteFile('contact.html');
        if ($contactRaw !== null) {
            $updatedContact = $this->applyToContactHtml($contactRaw, $profile);
            $out['contact.html'] = [
                'current' => $contactRaw,
                'proposed' => $updatedContact,
                'changed' => $updatedContact !== $contactRaw,
                'diff' => $updatedContact !== $contactRaw ? SafeWriter::computeDiff($contactRaw, $updatedContact) : [],
            ];
        }

        // 3. src/contact.js (request summary brand header)
        $contactJs = $bufferOverrides['src/contact.js'] ?? $this->writer->readSiteFile('src/contact.js');
        if ($contactJs !== null) {
            $header = 'درخواست مشاوره — ' . $profile['name_fa'];
            $updatedContactJs = preg_replace(
                '/("درخواست مشاوره — )[^"]*(")/u',
                json_encode($header, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                $contactJs,
                1
            ) ?? $contactJs;
            $out['src/contact.js'] = [
                'current' => $contactJs,
                'proposed' => $updatedContactJs,
                'changed' => $updatedContactJs !== $contactJs,
                'diff' => $updatedContactJs !== $contactJs ? SafeWriter::computeDiff($contactJs, $updatedContactJs) : [],
            ];
        }

        // 4. llms.txt & llms-full.txt business summary lines
        $baseUrl = Validator::normalizeBaseUrl($baseUrlOverride ?? (string) $this->db->getSetting('base_url', ''));
        if ($baseUrl === '' || Validator::validateBaseUrl($baseUrl) !== null) {
            $baseUrl = Validator::detectRequestBaseUrl();
        }
        $validBase = Validator::validateBaseUrl($baseUrl) === null ? $baseUrl : '';

        foreach (['llms.txt', 'llms-full.txt'] as $llmsFile) {
            $rawLlms = $bufferOverrides[$llmsFile] ?? $this->writer->readSiteFile($llmsFile);
            if ($rawLlms === null) {
                continue;
            }
            $updatedLlms = $this->applyToLlms($rawLlms, $profile, $validBase);
            $out[$llmsFile] = [
                'current' => $rawLlms,
                'proposed' => $updatedLlms,
                'changed' => $updatedLlms !== $rawLlms,
                'diff' => $updatedLlms !== $rawLlms ? SafeWriter::computeDiff($rawLlms, $updatedLlms) : [],
            ];
        }

        return $out;
    }

    public function markPublished(): void
    {
        $this->db->setSetting(self::KEY_PUBLISH_HASH, $this->currentFingerprint());
    }

    // =========================================================================
    // File Mutation Helpers
    // =========================================================================

    private function applyToChromeJs(
        string $raw,
        array $profile,
        array $navFa,
        array $navEn,
        array $chromeFa,
        array $chromeEn
    ): string {
        $phonesList = array_values(array_filter(
            array_map(static fn ($v): string => trim((string) $v), (array) ($profile['phones'] ?? [])),
            static fn (string $v): bool => $v !== '' && !str_contains(strtoupper($v), 'PLACEHOLDER')
        ));
        $phone = (string) ($phonesList[0] ?? '');
        $phonesJs = json_encode($phonesList, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
        $messenger = (string) ($profile['messenger'] ?? '');
        $streetFa = trim((string) ($profile['address']['street'] ?? ''));
        $streetEn = trim((string) ($profile['address']['street_en'] ?? ''));
        if ($streetEn === '' && $streetFa !== '') {
            $streetEn = 'Unit 4 South, No. 34, 2nd Alley, Shah Nazari St., MirDamad Blvd., Tehran, Iran';
        }
        $legalFa = $this->resolveYearTokens((string) ($chromeFa['legal'] ?? ''));
        $legalEn = $this->resolveYearTokens((string) ($chromeEn['legal'] ?? ''));

        $replacements = [
            'chrome_brand_fa' => implode("\n", [
                '    name: ' . $this->jsStr((string) $profile['name_fa']) . ',',
                '    homeAriaLabel: ' . $this->jsStr((string) ($chromeFa['home_aria'] ?? ($profile['name_fa'] . '، صفحهٔ اصلی'))) . ',',
                '    logoSrc: DEFAULT_LOGO_URL,',
            ]),
            'chrome_contact_fa' => implode("\n", [
                '    phone: ' . $this->jsStr($phone) . ',',
                '    phones: ' . $phonesJs . ',',
                '    messenger: ' . $this->jsStr($messenger) . ',',
                '    hoursShort: ' . $this->jsStr((string) $profile['hours_short_fa']) . ',',
                '    areaLabel: ' . $this->jsStr((string) $profile['area_served_fa']) . ',',
                '    address: ' . $this->jsStr($streetFa) . ',',
            ]),
            'chrome_nav_fa' => $this->buildNavLines($navFa),
            'chrome_header_cta_fa' => implode("\n", [
                '    label: ' . $this->jsStr((string) $chromeFa['header_cta_label']) . ',',
                '    href: ' . $this->jsStr((string) $chromeFa['header_cta_href']) . ',',
            ]),
            'chrome_footer_cta_fa' => implode("\n", [
                '      eyebrow: ' . $this->jsStr((string) $chromeFa['footer_eyebrow']) . ',',
                '      titleStart: ' . $this->jsStr((string) $chromeFa['footer_title_start']) . ',',
                '      titleAccent: ' . $this->jsStr((string) $chromeFa['footer_title_accent']) . ',',
                '      description:',
                '        ' . $this->jsStr((string) $chromeFa['footer_description']) . ',',
                '      primaryLabel: ' . $this->jsStr((string) $chromeFa['footer_primary_label']) . ',',
                '      primaryHref: ' . $this->jsStr((string) $chromeFa['footer_primary_href']) . ',',
                '      secondaryLabel: ' . $this->jsStr((string) $chromeFa['footer_secondary_label']) . ',',
                '      secondaryHref: ' . $this->jsStr((string) $chromeFa['footer_secondary_href']) . ',',
            ]),
            'chrome_footer_heading_fa' => '    servicesHeading: ' . $this->jsStr((string) $chromeFa['services_heading']) . ',',
            'chrome_footer_legal_fa' => implode("\n", [
                '    wordmark: ' . $this->jsStr((string) ($chromeFa['wordmark'] ?: $profile['name_fa'])) . ',',
                '    legal: ' . $this->jsStr($legalFa) . ',',
                '    toTopLabel: ' . $this->jsStr((string) $chromeFa['to_top_label']) . ',',
            ]),
            'chrome_brand_en' => implode("\n", [
                '    name: ' . $this->jsStr((string) $profile['name_en']) . ',',
                '    homeAriaLabel: ' . $this->jsStr((string) ($chromeEn['home_aria'] ?? ($profile['name_en'] . ', home'))) . ',',
                '    logoSrc: DEFAULT_LOGO_URL,',
            ]),
            'chrome_contact_en' => implode("\n", [
                '    phone: ' . $this->jsStr($phone) . ',',
                '    phones: ' . $phonesJs . ',',
                '    messenger: ' . $this->jsStr($messenger) . ',',
                '    hoursShort: ' . $this->jsStr((string) $profile['hours_short_en']) . ',',
                '    areaLabel: ' . $this->jsStr((string) $profile['area_served_en']) . ',',
                '    address: ' . $this->jsStr($streetEn) . ',',
            ]),
            'chrome_nav_en' => $this->buildNavLines($navEn),
            'chrome_header_cta_en' => implode("\n", [
                '    label: ' . $this->jsStr((string) $chromeEn['header_cta_label']) . ',',
                '    href: ' . $this->jsStr((string) $chromeEn['header_cta_href']) . ',',
            ]),
            'chrome_footer_cta_en' => implode("\n", [
                '      eyebrow: ' . $this->jsStr((string) $chromeEn['footer_eyebrow']) . ',',
                '      titleStart: ' . $this->jsStr((string) $chromeEn['footer_title_start']) . ',',
                '      titleAccent: ' . $this->jsStr((string) $chromeEn['footer_title_accent']) . ',',
                '      description:',
                '        ' . $this->jsStr((string) $chromeEn['footer_description']) . ',',
                '      primaryLabel: ' . $this->jsStr((string) $chromeEn['footer_primary_label']) . ',',
                '      primaryHref: ' . $this->jsStr((string) $chromeEn['footer_primary_href']) . ',',
                '      secondaryLabel: ' . $this->jsStr((string) $chromeEn['footer_secondary_label']) . ',',
                '      secondaryHref: ' . $this->jsStr((string) $chromeEn['footer_secondary_href']) . ',',
            ]),
            'chrome_footer_heading_en' => '    servicesHeading: ' . $this->jsStr((string) $chromeEn['services_heading']) . ',',
            'chrome_footer_legal_en' => implode("\n", [
                '    wordmark: ' . $this->jsStr((string) ($chromeEn['wordmark'] ?: $profile['name_en'])) . ',',
                '    legal: ' . $this->jsStr($legalEn) . ',',
                '    toTopLabel: ' . $this->jsStr((string) $chromeEn['to_top_label']) . ',',
            ]),
        ];

        $out = $raw;
        foreach ($replacements as $regionKey => $newInner) {
            $out = $this->replaceJsRegion($out, $regionKey, $newInner);
        }

        // Sync mobileContactHours inside chrome_ui_fa & chrome_ui_en cleanly
        $mobileHoursFa = $profile['hours_short_fa'] . ' — محدودهٔ خدمات: ' . $profile['area_served_fa'];
        $mobileHoursEn = $profile['hours_short_en'] . ' — Service Area: ' . $profile['area_served_en'];
        $out = preg_replace('/(mobileContactHours:\s*)"[^"]*"(.*?mobileContactHours:\s*)"[^"]*"/s', '$1' . $this->jsStr($mobileHoursEn) . '$2' . $this->jsStr($mobileHoursFa), $out, 1) ?? $out;

        return $out;
    }

    private function applyToContactHtml(string $raw, array $profile): string
    {
        $hoursHtml = '            <p><strong>ساعات کاری:</strong> ' . htmlspecialchars((string) $profile['hours_detail_fa'], ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</p>\n"
            . '            <p><strong>محدودهٔ خدمات:</strong> ' . htmlspecialchars((string) $profile['area_served_fa'], ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';

        $startM = '<!-- NDT:region:contact_hours:start -->';
        $endM = '<!-- NDT:region:contact_hours:end -->';
        $s = strpos($raw, $startM);
        $e = $s === false ? false : strpos($raw, $endM, $s + strlen($startM));
        $out = $raw;
        if ($s !== false && $e !== false) {
            $afterS = $s + strlen($startM);
            $nl = str_contains($raw, "\r\n") ? "\r\n" : "\n";
            $lineStart = strrpos(substr($raw, 0, $e), "\n");
            $indent = $lineStart === false ? '' : substr($raw, $lineStart + 1, $e - ($lineStart + 1));
            if (preg_match('/^[ \t]*$/', $indent) !== 1) {
                $indent = '';
            }
            $out = substr($raw, 0, $afterS) . $nl . $hoursHtml . $nl . $indent . substr($raw, $e);
        }

        // Also update noscript footer summary line if present
        $nsLine = htmlspecialchars((string) $profile['name_fa'], ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . ' — ساعات کاری: ' . htmlspecialchars((string) $profile['hours_short_fa'], ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . ' — محدودهٔ خدمات: ' . htmlspecialchars((string) $profile['area_served_fa'], ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8') . '.';
        $out = preg_replace('/(<noscript>\s*<footer>\s*<p>).*?(<\/p>)/su', '$1' . $nsLine . '$2', $out, 1) ?? $out;

        return $out;
    }

    private function applyToLlms(string $raw, array $profile, string $validBaseUrl): string
    {
        $out = $raw;
        $out = preg_replace(
            '/^- \*\*دامنهٔ فعالیت\*\*:.*$/mu',
            '- **دامنهٔ فعالیت**: شهر ' . $profile['area_served_fa'] . ' (' . $profile['area_served_en'] . ', Iran)',
            $out,
            1
        ) ?? $out;

        $phonesList = array_values(array_filter(
            array_map(static fn ($v): string => trim((string) $v), (array) ($profile['phones'] ?? [])),
            static fn (string $v): bool => $v !== '' && !str_contains(strtoupper($v), 'PLACEHOLDER')
        ));
        $hoursLine = '- **ساعات پاسخگویی و خدمات**: ' . $profile['hours_short_fa'] . ' (' . $profile['hours_short_en'] . ')';
        if ($phonesList !== []) {
            $hoursLine .= ' — تلفن: ' . implode('، ', $phonesList);
        }
        $out = preg_replace('/^- \*\*ساعات پاسخگویی و خدمات\*\*:.*$/mu', $hoursLine, $out, 1) ?? $out;

        if ($phonesList !== []) {
            $out = preg_replace(
                '/^- \*\*تلفن‌های تماس\*\*:.*$/mu',
                '- **تلفن‌های تماس**: ' . implode(' — ', $phonesList),
                $out,
                1
            ) ?? $out;
        }

        $streetFa = trim((string) ($profile['address']['street'] ?? ''));
        if ($streetFa !== '') {
            $out = preg_replace(
                '/^- \*\*نشانی دفتر مرکزی\*\*:.*$/mu',
                '- **نشانی دفتر مرکزی**: ' . $streetFa,
                $out,
                1
            ) ?? $out;
        }

        if ($validBaseUrl !== '') {
            $out = str_replace('https://YOUR-DOMAIN.com', $validBaseUrl, $out);
        }

        return $out;
    }

    private function buildNavLines(array $items): string
    {
        $lines = [];
        foreach ($items as $item) {
            $lines[] = '    { id: ' . $this->jsStr((string) $item['id'])
                . ', title: ' . $this->jsStr((string) $item['title'])
                . ', href: ' . $this->jsStr((string) $item['href']) . ' },';
        }
        return implode("\n", $lines);
    }

    private function replaceJsRegion(string $content, string $regionKey, string $newInner): string
    {
        $startM = "/* NDT:region:{$regionKey}:start */";
        $endM = "/* NDT:region:{$regionKey}:end */";
        $s = strpos($content, $startM);
        if ($s === false) {
            return $content;
        }
        $afterS = $s + strlen($startM);
        $e = strpos($content, $endM, $afterS);
        if ($e === false) {
            return $content;
        }
        $lineStart = strrpos(substr($content, 0, $e), "\n");
        $indent = $lineStart === false ? '' : substr($content, $lineStart + 1, $e - ($lineStart + 1));
        if (preg_match('/^[ \t]*$/', $indent) !== 1) {
            $indent = '';
        }
        $nl = str_contains($content, "\r\n") ? "\r\n" : "\n";
        $normInner = str_replace("\n", $nl, str_replace(["\r\n", "\r"], "\n", $newInner));
        return substr($content, 0, $afterS) . $nl . $normInner . $nl . $indent . substr($content, $e);
    }

    private function resolveYearTokens(string $text): string
    {
        $j = JalaliDate::gregorianToJalali((int) gmdate('Y'), (int) gmdate('n'), (int) gmdate('j'));
        $jalaliYearFa = JalaliDate::toPersianDigits((string) $j['year']);
        return str_replace(['{jalali_year}', '{year}'], [$jalaliYearFa, gmdate('Y')], $text);
    }

    // =========================================================================
    // Default Seed Extractor & Low-Level Storage
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    private function defaultSeedsFromDisk(): array
    {
        $chromeRaw = $this->writer->readSiteFile('src/chrome.js') ?? '';

        $extractVal = static function (string $region, string $prop) use ($chromeRaw): string {
            $startM = "/* NDT:region:{$region}:start */";
            $endM = "/* NDT:region:{$region}:end */";
            $s = strpos($chromeRaw, $startM);
            $e = $s === false ? false : strpos($chromeRaw, $endM, $s);
            if ($s === false || $e === false) {
                return '';
            }
            $block = substr($chromeRaw, $s, $e - $s);
            if (preg_match('/\b' . preg_quote($prop, '/') . ':\s*"([^"\\\\]*(?:\\\\.[^"\\\\]*)*)"/s', $block, $m)) {
                return (string) (json_decode('"' . $m[1] . '"', true) ?? $m[1]);
            }
            return '';
        };

        $extractArr = static function (string $region, string $prop) use ($chromeRaw): array {
            $startM = "/* NDT:region:{$region}:start */";
            $endM = "/* NDT:region:{$region}:end */";
            $s = strpos($chromeRaw, $startM);
            $e = $s === false ? false : strpos($chromeRaw, $endM, $s);
            if ($s === false || $e === false) {
                return [];
            }
            $block = substr($chromeRaw, $s, $e - $s);
            if (preg_match('/\b' . preg_quote($prop, '/') . ':\s*(\[[^\]]*\])/s', $block, $m)) {
                $decoded = json_decode($m[1], true);
                if (is_array($decoded)) {
                    return array_values(array_filter(array_map('strval', $decoded), static fn (string $v): bool => trim($v) !== '' && !str_contains(strtoupper($v), 'PLACEHOLDER')));
                }
            }
            return [];
        };

        $phones = $extractArr('chrome_contact_fa', 'phones');
        $phoneFa = $extractVal('chrome_contact_fa', 'phone');
        if ($phones === [] && $phoneFa !== '' && !str_contains(strtoupper($phoneFa), 'PLACEHOLDER')) {
            $phones = [$phoneFa];
        }
        if ($phones === []) {
            $phones = ['021 22223221', '09127758006', '09125226593'];
        }
        $messengerFa = $extractVal('chrome_contact_fa', 'messenger');
        $messenger = ($messengerFa !== '' && !str_contains(strtoupper($messengerFa), 'PLACEHOLDER')) ? $messengerFa : '';
        $streetFa = $extractVal('chrome_contact_fa', 'address') ?: 'تهران، بلوار میرداماد، خیابان شاه نظری، کوچه دوم، نرسیده به حصاری، پلاک ۳۴، طبقه چهارم جنوبی';
        $streetEn = $extractVal('chrome_contact_en', 'address') ?: 'Unit 4 South, No. 34, 2nd Alley, Shah Nazari St., MirDamad Blvd., Tehran, Iran';

        return [
            self::KEY_BUSINESS_PROFILE => [
                'name_fa' => $extractVal('chrome_brand_fa', 'name') ?: 'نوین درب تهران',
                'name_en' => $extractVal('chrome_brand_en', 'name') ?: 'NDT - Novin Darb Tehran',
                'alt_names' => ['NDT', 'Novin Darb Tehran'],
                'phones' => $phones,
                'messenger' => $messenger,
                'email' => '',
                'address' => [
                    'street' => $streetFa,
                    'street_en' => $streetEn,
                    'city' => 'تهران',
                    'province' => 'تهران',
                    'postal_code' => '',
                ],
                'hours_short_fa' => $extractVal('chrome_contact_fa', 'hoursShort') ?: 'شنبه تا پنج‌شنبه، ۸ تا ۱۸',
                'hours_detail_fa' => 'شنبه تا پنج‌شنبه، ۸ تا ۱۸ (به‌جز روزهای تعطیل)',
                'hours_short_en' => $extractVal('chrome_contact_en', 'hoursShort') ?: 'Sat–Thu, 8:00 AM – 6:00 PM',
                'hours_structured' => [
                    'dayOfWeek' => ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday'],
                    'opens' => '08:00',
                    'closes' => '18:00',
                ],
                'area_served_fa' => $extractVal('chrome_contact_fa', 'areaLabel') ?: 'تهران',
                'area_served_en' => $extractVal('chrome_contact_en', 'areaLabel') ?: 'Tehran',
                'socials' => [],
                'logo' => 'assets/logo/NDT-logo-mark.svg',
                'favicon' => 'assets/logo/NDT-logo-mark.svg',
            ],
            self::KEY_NAV_FA => [
                'items' => [
                    ['id' => 'home', 'title' => 'صفحه اصلی', 'href' => './'],
                    ['id' => 'services', 'title' => 'محصولات و خدمات', 'href' => 'products'],
                    ['id' => 'articles', 'title' => 'مقالات', 'href' => 'articles'],
                    ['id' => 'contact', 'title' => 'ارتباط با ما', 'href' => 'contact'],
                ],
            ],
            self::KEY_NAV_EN => [
                'items' => [
                    ['id' => 'home', 'title' => 'Home', 'href' => '#home'],
                    ['id' => 'services', 'title' => 'Products & Services', 'href' => '#services'],
                    ['id' => 'about', 'title' => 'About', 'href' => '#about'],
                    ['id' => 'contact', 'title' => 'Contact', 'href' => '#contact'],
                ],
            ],
            self::KEY_CHROME_FA => [
                'home_aria' => $extractVal('chrome_brand_fa', 'homeAriaLabel') ?: 'نوین درب تهران، صفحهٔ اصلی',
                'header_cta_label' => $extractVal('chrome_header_cta_fa', 'label') ?: 'تماس بگیرید',
                'header_cta_href' => $this->normalizePublicHref($extractVal('chrome_header_cta_fa', 'href') ?: 'contact'),
                'footer_eyebrow' => $extractVal('chrome_footer_cta_fa', 'eyebrow') ?: 'شروع همکاری',
                'footer_title_start' => $extractVal('chrome_footer_cta_fa', 'titleStart') ?: 'گفت‌وگو را ',
                'footer_title_accent' => $extractVal('chrome_footer_cta_fa', 'titleAccent') ?: 'شروع کنیم.',
                'footer_description' => $extractVal('chrome_footer_cta_fa', 'description') ?: 'برای انتخاب، نصب، تعمیر یا سرویس دوره‌ای درب، نیازتان را بگویید تا راهکار دقیق و هزینهٔ شفاف مشخص شود.',
                'footer_primary_label' => $extractVal('chrome_footer_cta_fa', 'primaryLabel') ?: 'تماس بگیرید',
                'footer_primary_href' => $this->normalizePublicHref($extractVal('chrome_footer_cta_fa', 'primaryHref') ?: 'contact'),
                'footer_secondary_label' => $extractVal('chrome_footer_cta_fa', 'secondaryLabel') ?: 'مشاهدهٔ محصولات',
                'footer_secondary_href' => $this->normalizePublicHref($extractVal('chrome_footer_cta_fa', 'secondaryHref') ?: 'products'),
                'services_heading' => $extractVal('chrome_footer_heading_fa', 'servicesHeading') ?: 'محصولات و خدمات',
                'wordmark' => $extractVal('chrome_footer_legal_fa', 'wordmark') ?: 'نوین درب تهران',
                'legal' => $extractVal('chrome_footer_legal_fa', 'legal') ?: '© ۱۴۰۵ نوین درب تهران؛ تمامی حقوق محفوظ است.',
                'to_top_label' => $extractVal('chrome_footer_legal_fa', 'toTopLabel') ?: 'بازگشت به بالا',
            ],
            self::KEY_CHROME_EN => [
                'home_aria' => $extractVal('chrome_brand_en', 'homeAriaLabel') ?: 'NDT - Novin Darb Tehran, home',
                'header_cta_label' => $extractVal('chrome_header_cta_en', 'label') ?: 'Contact Us',
                'header_cta_href' => $extractVal('chrome_header_cta_en', 'href') ?: '#contact',
                'footer_eyebrow' => $extractVal('chrome_footer_cta_en', 'eyebrow') ?: 'Get in Touch',
                'footer_title_start' => $extractVal('chrome_footer_cta_en', 'titleStart') ?: 'Start Your ',
                'footer_title_accent' => $extractVal('chrome_footer_cta_en', 'titleAccent') ?: 'Project.',
                'footer_description' => $extractVal('chrome_footer_cta_en', 'description') ?: 'Whether you need system selection, installation, troubleshooting, or preventive servicing, share your opening requirements for clear engineering guidance.',
                'footer_primary_label' => $extractVal('chrome_footer_cta_en', 'primaryLabel') ?: 'Contact Us',
                'footer_primary_href' => $extractVal('chrome_footer_cta_en', 'primaryHref') ?: '#contact',
                'footer_secondary_label' => $extractVal('chrome_footer_cta_en', 'secondaryLabel') ?: 'Explore Products',
                'footer_secondary_href' => $extractVal('chrome_footer_cta_en', 'secondaryHref') ?: '#services',
                'services_heading' => $extractVal('chrome_footer_heading_en', 'servicesHeading') ?: 'Products & Services',
                'wordmark' => $extractVal('chrome_footer_legal_en', 'wordmark') ?: 'NDT - Novin Darb Tehran',
                'legal' => $extractVal('chrome_footer_legal_en', 'legal') ?: '© 2026 NDT - Novin Darb Tehran. All rights reserved.',
                'to_top_label' => $extractVal('chrome_footer_legal_en', 'toTopLabel') ?: 'Back to top',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getRawJson(string $key): ?array
    {
        $stmt = $this->db->pdo()->prepare('SELECT value_json FROM global_settings WHERE key = :k LIMIT 1');
        $stmt->execute([':k' => $key]);
        $raw = $stmt->fetchColumn();
        if (!is_string($raw) || $raw === '') {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed> $value
     */
    private function putRawJson(string $key, array $value): void
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('خطا در کدگذاری JSON تنظیمات سراسری.');
        }
        $stmt = $this->db->pdo()->prepare(
            'INSERT INTO global_settings (key, value_json, updated_at) VALUES (:k, :v, :u)
             ON CONFLICT(key) DO UPDATE SET value_json = excluded.value_json, updated_at = excluded.updated_at'
        );
        $stmt->execute([':k' => $key, ':v' => $json, ':u' => $now]);
    }

    private function cleanText(mixed $v, bool $trim = true): string
    {
        $s = str_replace("\0", '', (string) $v);
        return $trim ? trim($s) : rtrim($s, "\r\n");
    }

    private function containsHtmlTag(string $v): bool
    {
        return preg_match('/<[a-zA-Z!\/?][^>]*>/', $v) === 1;
    }

    private function normalizePhoneDigits(string $raw): string
    {
        $persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
        $ascii = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $s = str_replace($persian, $ascii, $raw);
        return preg_replace('/[^\d+]/', '', $s) ?? '';
    }

    private function cleanMediaPath(string $path): string
    {
        $trimmed = trim(str_replace(["\0", '..'], '', $path));
        if ($trimmed === '' || preg_match('/^\s*(javascript|data|vbscript):/i', $trimmed)) {
            return 'assets/logo/NDT-logo-mark.svg';
        }
        return ltrim(str_replace(['./', '../'], '', $trimmed), '/');
    }

    private function jsStr(string $value): string
    {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $encoded !== false ? str_ireplace('</script>', '<\/script>', $encoded) : '""';
    }

    private function normalizePublicHref(string $href): string
    {
        $t = trim($href);
        if ($t === '' || preg_match('/^(https?:|mailto:|tel:|#)/i', $t)) {
            return $t;
        }
        $t = preg_replace('/(^|\/)index\.html(?=[?#]|$)/i', '$1', $t) ?? $t;
        $t = preg_replace('/\.html(?=[?#]|$)/i', '', $t) ?? $t;
        if ($t === '') {
            return './';
        }
        return $t;
    }
}
