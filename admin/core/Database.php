<?php
declare(strict_types=1);

namespace NdtAdmin\Core;

use PDO;
use RuntimeException;

// ============================================================================
// Database
// ============================================================================

/**
 * PDO SQLite connection wrapper enforcing prepared statements, WAL mode, and foreign keys.
 */
final class Database
{
    private ?PDO $pdo = null;

    public function __construct(private readonly Config $config)
    {
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function pdo(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        if (!extension_loaded('pdo_sqlite')) {
            throw new RuntimeException('افزونهٔ pdo_sqlite روی سرور فعال نیست.');
        }

        $dsn = 'sqlite:' . $this->config->dbPath;
        $pdo = new PDO($dsn, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        $pdo->exec('PRAGMA journal_mode = WAL;');
        $pdo->exec('PRAGMA foreign_keys = ON;');
        $pdo->exec('PRAGMA busy_timeout = 5000;');

        if (is_file($this->config->dbPath)) {
            @chmod($this->config->dbPath, 0640);
        }

        $this->pdo = $pdo;
        return $this->pdo;
    }

    /**
     * Fetch a single setting value from settings table.
     */
    public function getSetting(string $key, ?string $default = null): ?string
    {
        try {
            $stmt = $this->pdo()->prepare('SELECT value FROM settings WHERE key = :key LIMIT 1');
            $stmt->execute([':key' => $key]);
            $row = $stmt->fetch();
            return $row ? (string) $row['value'] : $default;
        } catch (\Throwable) {
            return $default;
        }
    }

    /**
     * Upsert a setting value.
     */
    public function setSetting(string $key, string $value): void
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $stmt = $this->pdo()->prepare(
            'INSERT INTO settings (key, value, updated_at) VALUES (:key, :value, :updated_at)
             ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = excluded.updated_at'
        );
        $stmt->execute([
            ':key' => $key,
            ':value' => $value,
            ':updated_at' => $now,
        ]);
    }

    /**
     * Fetch all settings as associative array.
     *
     * @return array<string, string>
     */
    public function allSettings(): array
    {
        $stmt = $this->pdo()->query('SELECT key, value FROM settings');
        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[(string) $row['key']] = (string) $row['value'];
        }
        return $result;
    }
}

// ============================================================================
// Migrator
// ============================================================================

/**
 * Versioned SQLite schema & data migrator.
 * Appends migrations without altering earlier phase schemas destructively.
 */
final class Migrator
{
    public function __construct(private readonly Database $db)
    {
    }

    public function migrate(): void
    {
        $pdo = $this->db->pdo();

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS migrations (
                version INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                applied_at TEXT NOT NULL
            )'
        );

        $applied = $pdo->query('SELECT version FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
        $appliedSet = array_flip(array_map('intval', $applied));

        foreach ($this->migrations() as $version => $migration) {
            if (isset($appliedSet[$version])) {
                continue;
            }
            if ($version === 6) {
                $this->snapshotDatabasePreMigration($version, $pdo);
            }
            $pdo->beginTransaction();
            try {
                foreach ($migration['sql'] as $statement) {
                    $pdo->exec($statement);
                }
                if ($version === 6) {
                    $this->runMigration6UxInlineRuns($pdo);
                } elseif ($version === 7) {
                    $this->runMigration7PurgeLegacyAndResetBaselines($pdo);
                }
                $stmt = $pdo->prepare('INSERT INTO migrations (version, name, applied_at) VALUES (:version, :name, :applied_at)');
                $stmt->execute([
                    ':version' => $version,
                    ':name' => $migration['name'],
                    ':applied_at' => gmdate('Y-m-d\TH:i:s\Z'),
                ]);
                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        }
    }

    private function snapshotDatabasePreMigration(int $version, PDO $pdo): void
    {
        $dbPath = $this->db->config()->dbPath;
        if (!is_file($dbPath) || (@filesize($dbPath) ?: 0) <= 0) {
            return;
        }

        $baseSnaps = $this->db->config()->snapshotsPath;
        $snapDir = $baseSnaps . DIRECTORY_SEPARATOR . 'pre_ux_migration_' . gmdate('Ymd_His');
        if (!is_dir($snapDir) && !@mkdir($snapDir, 0750, true) && !is_dir($snapDir)) {
            throw new RuntimeException('امکان ساخت پوشهٔ بکاپ پیش از مهاجرت وجود ندارد.');
        }

        $destPath = $snapDir . DIRECTORY_SEPARATOR . sprintf('ndt_pre_%03d.sqlite', $version);
        if (is_file($destPath)) {
            @unlink($destPath);
        }

        try {
            $quoted = $pdo->quote($destPath);
            $pdo->exec("VACUUM INTO {$quoted}");
            if (is_file($destPath) && (@filesize($destPath) ?: 0) > 0) {
                @chmod($destPath, 0640);
                return;
            }
        } catch (\Throwable) {
        }

        $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
        if (!@copy($dbPath, $destPath)) {
            throw new RuntimeException('تهیهٔ بکاپ خودکار SQLite پیش از مهاجرت ناموفق بود.');
        }
        @chmod($destPath, 0640);
    }

    private function runMigration6UxInlineRuns(PDO $pdo): void
    {
        $stmt = $pdo->query('SELECT id, data_json, published_data_json, published_hash FROM articles');
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        if ($rows === []) {
            return;
        }

        $upd = $pdo->prepare('UPDATE articles SET data_json = :dj, published_data_json = :pdj, published_hash = :ph WHERE id = :id');
        foreach ($rows as $row) {
            $oldDraftJson = (string) ($row['data_json'] ?? '{}');
            $oldPubHash = (string) ($row['published_hash'] ?? '');
            $oldDraftHash = hash('sha256', $oldDraftJson);
            $wasSynced = ($oldPubHash !== '' && hash_equals($oldPubHash, $oldDraftHash));

            $draftArr = json_decode($oldDraftJson, true);
            $newDraftJson = $oldDraftJson;
            if (is_array($draftArr)) {
                $migratedDraft = ArticleStore::migrateArticleToRuns($draftArr);
                $encodedDraft = json_encode($migratedDraft, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if (is_string($encodedDraft)) {
                    $newDraftJson = $encodedDraft;
                }
            }

            $oldPubJson = $row['published_data_json'] ?? null;
            $newPubJson = $oldPubJson;
            if (is_string($oldPubJson) && $oldPubJson !== '') {
                $pubArr = json_decode($oldPubJson, true);
                if (is_array($pubArr)) {
                    $migratedPub = ArticleStore::migrateArticleToRuns($pubArr);
                    $encodedPub = json_encode($migratedPub, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if (is_string($encodedPub)) {
                        $newPubJson = $encodedPub;
                    }
                }
            }

            $newPubHash = $wasSynced ? hash('sha256', $newDraftJson) : $oldPubHash;
            if ($newDraftJson !== $oldDraftJson || $newPubJson !== $oldPubJson || $newPubHash !== $oldPubHash) {
                $upd->execute([
                    ':dj' => $newDraftJson,
                    ':pdj' => $newPubJson,
                    ':ph' => $newPubHash,
                    ':id' => (int) $row['id'],
                ]);
            }
        }
    }

    private function runMigration7PurgeLegacyAndResetBaselines(PDO $pdo): void
    {
        $pdo->exec("DELETE FROM articles WHERE status = 'legacy_card' AND is_sample = 1");
        $pdo->exec("DELETE FROM region_state");

        try {
            $stmt = $pdo->prepare('SELECT value_json FROM global_settings WHERE key = :k LIMIT 1');
            $stmt->execute([':k' => 'business_profile']);
            $rawJson = $stmt->fetchColumn();
            if (is_string($rawJson) && $rawJson !== '' && str_contains(strtoupper($rawJson), 'PLACEHOLDER')) {
                $profile = json_decode($rawJson, true);
                if (is_array($profile)) {
                    if (isset($profile['phones']) && is_array($profile['phones'])) {
                        $profile['phones'] = array_values(array_filter(
                            $profile['phones'],
                            static fn ($p): bool => !str_contains(strtoupper((string) $p), 'PLACEHOLDER')
                        ));
                    }
                    if (isset($profile['messenger']) && str_contains(strtoupper((string) $profile['messenger']), 'PLACEHOLDER')) {
                        $profile['messenger'] = '';
                    }
                    $encoded = json_encode($profile, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    if (is_string($encoded)) {
                        $upd = $pdo->prepare('UPDATE global_settings SET value_json = :v, updated_at = :u WHERE key = :k');
                        $upd->execute([
                            ':v' => $encoded,
                            ':u' => gmdate('Y-m-d\TH:i:s\Z'),
                            ':k' => 'business_profile',
                        ]);
                    }
                }
            }
        } catch (\Throwable) {
            // Safe fallback if global_settings is empty
        }
    }

    /**
     * @return array<int, array{name: string, sql: array<int, string>}>
     */
    private function migrations(): array
    {
        return [
            1 => [
                'name' => '001_initial_phase1_schema',
                'sql' => [
                    'CREATE TABLE IF NOT EXISTS users (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        username TEXT NOT NULL UNIQUE,
                        password_hash TEXT NOT NULL,
                        role TEXT NOT NULL DEFAULT \'admin\',
                        password_changed_at TEXT NOT NULL,
                        created_at TEXT NOT NULL,
                        updated_at TEXT NOT NULL
                    )',
                    'CREATE TABLE IF NOT EXISTS device_tokens (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        user_id INTEGER NOT NULL,
                        selector TEXT NOT NULL UNIQUE,
                        validator_hash TEXT NOT NULL,
                        prev_validator_hash TEXT NULL,
                        rotated_at INTEGER NOT NULL DEFAULT 0,
                        device_name TEXT NOT NULL,
                        browser TEXT NOT NULL,
                        os TEXT NOT NULL,
                        user_agent TEXT NOT NULL,
                        ip_address TEXT NOT NULL,
                        created_at TEXT NOT NULL,
                        last_seen_at TEXT NOT NULL,
                        revoked_at TEXT NULL,
                        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
                    )',
                    'CREATE INDEX IF NOT EXISTS idx_device_tokens_user ON device_tokens(user_id, revoked_at)',
                    'CREATE TABLE IF NOT EXISTS login_attempts (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        ip_address TEXT NOT NULL,
                        username TEXT NOT NULL,
                        attempted_at INTEGER NOT NULL,
                        success INTEGER NOT NULL DEFAULT 0
                    )',
                    'CREATE INDEX IF NOT EXISTS idx_login_attempts_ip ON login_attempts(ip_address, attempted_at)',
                    'CREATE INDEX IF NOT EXISTS idx_login_attempts_user ON login_attempts(username, attempted_at)',
                    'CREATE TABLE IF NOT EXISTS settings (
                        key TEXT PRIMARY KEY,
                        value TEXT NOT NULL,
                        updated_at TEXT NOT NULL
                    )',
                    'CREATE TABLE IF NOT EXISTS audit_logs (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        user_id INTEGER NULL,
                        username TEXT NOT NULL,
                        action TEXT NOT NULL,
                        target_type TEXT NOT NULL,
                        target_id TEXT NOT NULL,
                        details_json TEXT NOT NULL DEFAULT \'{}\',
                        ip_address TEXT NOT NULL,
                        user_agent TEXT NOT NULL,
                        created_at TEXT NOT NULL
                    )',
                    'CREATE INDEX IF NOT EXISTS idx_audit_logs_created ON audit_logs(created_at DESC)',
                    'CREATE INDEX IF NOT EXISTS idx_audit_logs_action ON audit_logs(action)',
                    'CREATE TABLE IF NOT EXISTS page_registry (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        path TEXT NOT NULL UNIQUE,
                        url_path TEXT NOT NULL,
                        type TEXT NOT NULL,
                        lang TEXT NOT NULL,
                        title TEXT NOT NULL,
                        meta_description TEXT NOT NULL DEFAULT \'\',
                        noindex INTEGER NOT NULL DEFAULT 0,
                        canonical TEXT NOT NULL DEFAULT \'\',
                        hreflang_group TEXT NOT NULL DEFAULT \'\',
                        hreflang_json TEXT NOT NULL DEFAULT \'[]\',
                        last_modified TEXT NOT NULL,
                        file_mtime INTEGER NOT NULL DEFAULT 0,
                        file_hash TEXT NOT NULL DEFAULT \'\',
                        scanned_at TEXT NOT NULL
                    )',
                    'CREATE INDEX IF NOT EXISTS idx_page_registry_type ON page_registry(type, lang)',
                    'CREATE INDEX IF NOT EXISTS idx_page_registry_noindex ON page_registry(noindex)',
                ],
            ],
            2 => [
                'name' => '002_phase2_products_media_publish',
                'sql' => [
                    'CREATE TABLE IF NOT EXISTS categories (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        key TEXT NOT NULL UNIQUE,
                        title_fa TEXT NOT NULL,
                        title_en TEXT NOT NULL DEFAULT \'\',
                        meta_label_fa TEXT NOT NULL DEFAULT \'\',
                        sort_order INTEGER NOT NULL DEFAULT 0
                    )',
                    'CREATE TABLE IF NOT EXISTS products (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        slug TEXT NOT NULL UNIQUE,
                        status TEXT NOT NULL DEFAULT \'draft\',
                        title TEXT NOT NULL,
                        category_key TEXT NOT NULL DEFAULT \'vehicle\',
                        sort_order INTEGER NOT NULL DEFAULT 0,
                        version INTEGER NOT NULL DEFAULT 1,
                        has_3d INTEGER NOT NULL DEFAULT 0,
                        data_json TEXT NOT NULL,
                        published_data_json TEXT NULL,
                        published_hash TEXT NOT NULL DEFAULT \'\',
                        created_at TEXT NOT NULL,
                        updated_at TEXT NOT NULL,
                        published_at TEXT NULL
                    )',
                    'CREATE INDEX IF NOT EXISTS idx_products_status_order ON products(status, sort_order, id)',
                    'CREATE TABLE IF NOT EXISTS media (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        filename TEXT NOT NULL UNIQUE,
                        rel_path TEXT NOT NULL,
                        mime TEXT NOT NULL,
                        size_bytes INTEGER NOT NULL DEFAULT 0,
                        width INTEGER NOT NULL DEFAULT 0,
                        height INTEGER NOT NULL DEFAULT 0,
                        webp_filename TEXT NULL,
                        default_alt TEXT NOT NULL DEFAULT \'\',
                        created_at TEXT NOT NULL
                    )',
                    'CREATE TABLE IF NOT EXISTS region_state (
                        region_key TEXT PRIMARY KEY,
                        file_path TEXT NOT NULL,
                        last_published_hash TEXT NOT NULL,
                        updated_at TEXT NOT NULL
                    )',
                    'CREATE TABLE IF NOT EXISTS publish_log (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        snapshot_id TEXT NOT NULL UNIQUE,
                        user_id INTEGER NULL,
                        username TEXT NOT NULL,
                        action TEXT NOT NULL,
                        summary TEXT NOT NULL,
                        files_json TEXT NOT NULL DEFAULT \'[]\',
                        hashes_before_json TEXT NOT NULL DEFAULT \'{}\',
                        hashes_after_json TEXT NOT NULL DEFAULT \'{}\',
                        snapshot_path TEXT NOT NULL DEFAULT \'\',
                        created_at TEXT NOT NULL
                    )',
                    'CREATE INDEX IF NOT EXISTS idx_publish_log_created ON publish_log(created_at DESC)',
                    'CREATE TABLE IF NOT EXISTS redirects (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        source_path TEXT NOT NULL UNIQUE,
                        target_path TEXT NOT NULL,
                        status_code INTEGER NOT NULL DEFAULT 301,
                        reason TEXT NOT NULL DEFAULT \'\',
                        created_at TEXT NOT NULL
                    )',
                ],
            ],
            3 => [
                'name' => '003_phase3_articles_revisions_categories',
                'sql' => [
                    'ALTER TABLE categories ADD COLUMN type TEXT NOT NULL DEFAULT \'product\'',
                    'CREATE INDEX IF NOT EXISTS idx_categories_type_order ON categories(type, sort_order, id)',
                    'CREATE TABLE IF NOT EXISTS articles (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        slug TEXT NOT NULL UNIQUE,
                        status TEXT NOT NULL DEFAULT \'draft\',
                        title TEXT NOT NULL,
                        lead TEXT NOT NULL DEFAULT \'\',
                        category TEXT NOT NULL DEFAULT \'guide\',
                        cover_media_id INTEGER NULL,
                        author TEXT NOT NULL DEFAULT \'تیم فنی نوین درب تهران\',
                        published_at TEXT NULL,
                        created_at TEXT NOT NULL,
                        updated_at TEXT NOT NULL,
                        related_product_key TEXT NOT NULL DEFAULT \'\',
                        featured INTEGER NOT NULL DEFAULT 0,
                        is_sample INTEGER NOT NULL DEFAULT 0,
                        version INTEGER NOT NULL DEFAULT 1,
                        data_json TEXT NOT NULL,
                        published_data_json TEXT NULL,
                        published_hash TEXT NOT NULL DEFAULT \'\',
                        FOREIGN KEY (cover_media_id) REFERENCES media(id) ON DELETE SET NULL
                    )',
                    'CREATE INDEX IF NOT EXISTS idx_articles_status_pub ON articles(status, featured DESC, published_at DESC, id DESC)',
                    'CREATE INDEX IF NOT EXISTS idx_articles_category ON articles(category)',
                    'CREATE TABLE IF NOT EXISTS article_revisions (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        article_id INTEGER NOT NULL,
                        version INTEGER NOT NULL,
                        title TEXT NOT NULL,
                        slug TEXT NOT NULL,
                        status TEXT NOT NULL,
                        data_json TEXT NOT NULL,
                        user_id INTEGER NULL,
                        username TEXT NOT NULL DEFAULT \'system\',
                        note TEXT NOT NULL DEFAULT \'\',
                        created_at TEXT NOT NULL,
                        FOREIGN KEY (article_id) REFERENCES articles(id) ON DELETE CASCADE
                    )',
                    'CREATE INDEX IF NOT EXISTS idx_article_revisions_art ON article_revisions(article_id, id DESC)',
                ],
            ],
            4 => [
                'name' => '004_phase4_global_content_slots',
                'sql' => [
                    'CREATE TABLE IF NOT EXISTS slot_edits (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        page_path TEXT NOT NULL,
                        slot_id TEXT NOT NULL,
                        base_hash TEXT NOT NULL DEFAULT \'\',
                        value TEXT NOT NULL,
                        token_value TEXT NULL,
                        status TEXT NOT NULL DEFAULT \'pending\',
                        user_id INTEGER NULL,
                        username TEXT NOT NULL DEFAULT \'admin\',
                        updated_at TEXT NOT NULL,
                        UNIQUE(page_path, slot_id)
                    )',
                    'CREATE INDEX IF NOT EXISTS idx_slot_edits_status ON slot_edits(status, page_path)',
                    'CREATE TABLE IF NOT EXISTS page_meta (
                        page_path TEXT PRIMARY KEY,
                        title TEXT NOT NULL DEFAULT \'\',
                        description TEXT NOT NULL DEFAULT \'\',
                        og_title TEXT NOT NULL DEFAULT \'\',
                        og_description TEXT NOT NULL DEFAULT \'\',
                        og_image TEXT NOT NULL DEFAULT \'\',
                        og_image_alt TEXT NOT NULL DEFAULT \'\',
                        twitter_title TEXT NOT NULL DEFAULT \'\',
                        twitter_description TEXT NOT NULL DEFAULT \'\',
                        robots TEXT NOT NULL DEFAULT \'\',
                        updated_at TEXT NOT NULL
                    )',
                    'CREATE TABLE IF NOT EXISTS global_settings (
                        key TEXT PRIMARY KEY,
                        value_json TEXT NOT NULL,
                        updated_at TEXT NOT NULL
                    )',
                ],
            ],
            5 => [
                'name' => '005_phase5_security_totp',
                'sql' => [
                    'ALTER TABLE users ADD COLUMN totp_secret TEXT NULL',
                    'ALTER TABLE users ADD COLUMN totp_enabled INTEGER NOT NULL DEFAULT 0',
                    'ALTER TABLE users ADD COLUMN recovery_codes_json TEXT NULL',
                    'ALTER TABLE device_tokens ADD COLUMN trusted INTEGER NOT NULL DEFAULT 1',
                ],
            ],
            6 => [
                'name' => '006_phase6_ux_inline_runs',
                'sql' => [],
            ],
            7 => [
                'name' => '007_purge_sample_legacy_articles_and_sync_regions',
                'sql' => [],
            ],
            8 => [
                'name' => '008_inquiries_crm',
                'sql' => [
                    'CREATE TABLE IF NOT EXISTS inquiries (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        ref_code TEXT NOT NULL UNIQUE,
                        lang TEXT NOT NULL DEFAULT \'fa\',
                        source_page TEXT NOT NULL DEFAULT \'contact\',
                        name TEXT NOT NULL,
                        phone_raw TEXT NOT NULL,
                        phone_normalized TEXT NOT NULL,
                        service_key TEXT NOT NULL,
                        service_label TEXT NOT NULL DEFAULT \'\',
                        request_kind TEXT NOT NULL DEFAULT \'\',
                        district TEXT NOT NULL DEFAULT \'\',
                        preferred_time TEXT NOT NULL DEFAULT \'\',
                        dimensions TEXT NOT NULL DEFAULT \'\',
                        description TEXT NOT NULL DEFAULT \'\',
                        status TEXT NOT NULL DEFAULT \'new\',
                        priority TEXT NOT NULL DEFAULT \'normal\',
                        admin_notes TEXT NOT NULL DEFAULT \'\',
                        assigned_to TEXT NOT NULL DEFAULT \'\',
                        ip_address TEXT NOT NULL DEFAULT \'\',
                        user_agent TEXT NOT NULL DEFAULT \'\',
                        created_at TEXT NOT NULL,
                        updated_at TEXT NOT NULL,
                        reviewed_at TEXT NULL
                    )',
                    'CREATE INDEX IF NOT EXISTS idx_inquiries_status_created ON inquiries(status, created_at DESC, id DESC)',
                    'CREATE INDEX IF NOT EXISTS idx_inquiries_phone ON inquiries(phone_normalized)',
                    'CREATE INDEX IF NOT EXISTS idx_inquiries_service ON inquiries(service_key, status)',
                    'CREATE TABLE IF NOT EXISTS inquiry_events (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        inquiry_id INTEGER NOT NULL,
                        event_type TEXT NOT NULL,
                        old_status TEXT NULL,
                        new_status TEXT NULL,
                        note TEXT NOT NULL DEFAULT \'\',
                        actor_user_id INTEGER NULL,
                        actor_username TEXT NOT NULL DEFAULT \'system\',
                        created_at TEXT NOT NULL,
                        FOREIGN KEY (inquiry_id) REFERENCES inquiries(id) ON DELETE CASCADE
                    )',
                    'CREATE INDEX IF NOT EXISTS idx_inquiry_events_inq ON inquiry_events(inquiry_id, id DESC)',
                    'CREATE TABLE IF NOT EXISTS inquiry_rate_limits (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        ip_address TEXT NOT NULL,
                        created_at_ts INTEGER NOT NULL
                    )',
                    'CREATE INDEX IF NOT EXISTS idx_inquiry_rl_ip_ts ON inquiry_rate_limits(ip_address, created_at_ts)',
                ],
            ],
        ];
    }
}
