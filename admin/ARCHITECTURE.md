# Novin Darb Tehran — Admin Panel Architecture (`/admin/`)

> **Status:** Phase 5 of 5 Implemented (Complete CMS: Auth & TOTP 2FA, Products, Articles, Global Text Slots, Unified Publish & Tokens, SEO & Quality Center, Full Zip Backup/Restore, Cron & Launch Dashboard — v5.0.0)
> **Runtime Target:** cPanel / Apache / LiteSpeed — PHP 8.1+ (No Composer, No `shell_exec`, No external CDNs)

---

## 1. Site Codebase Discovery & Fragmentation Audit

An inspection of the public static website revealed that product, article, navigation, and SEO metadata were duplicated across multiple JavaScript modules and static HTML pages:

| Data Domain | Locations in Public Site | Phase 2 Resolution |
| :--- | :--- | :--- |
| **Product Catalog & Keys** | `src/products.js` (`PRODUCTS_CATALOG`), `src/ui.js` (`PRODUCT_DETAILS_EN`, `SITE_CONFIG.servicePages`), `src/chrome.js` (`CHROME_CONFIG_FA.footer.services`, `CHROME_CONFIG_EN.footer.services`), `src/models.js` (`MODEL_FACTORIES`), `src/gallery.js` (`GALLERY_IMAGES`, `GALLERY_IMAGES_EN`) | Product data is now unified in SQLite (`contents` table via `ProductStore`). `Generator` updates every `NDT:region:*` block atomically without altering `src/models.js`. |
| **Overview & Listing HTML** | `products.html` (ItemList JSON-LD, filters, cards, noscript), `index.html` (JSON-LD, catalog nav, service showcase, quote options), `en/index.html`, `contact.html` | Updated exclusively inside `<!-- NDT:region:*:start/end -->` comment markers via `SafeWriter`. |
| **Dedicated Product Pages** | `products/*.html` (hero, 3D or photo stage, `specs` or `showcase` layout, services scope, FAQ, related products, JSON-LD `@graph`) | Rendered from `views/product-page.template.php`; signed Draft Preview served directly from PHP without touching disk. |
| **Articles & Technical Blog** | `articles.html`, `articles/*.html`, `llms.txt`, `llms-full.txt`, optional `index.html:home_articles` | **[Phase 3]** Structured JSON blocks in SQLite (`articles`, `article_revisions`, `categories.type='article'`) via `ArticleStore`, rendered to `views/article-page.template.php` + `NDT:region:*` markers without raw HTML input. |
| **Global Copy** | Global home/about/contact narrative copy outside managed regions | Untouched in Phases 2–3 (reserved for Phases 4 & 5). |

---

### 2. Modular Directory Structure (56 Files Total)

```text
/admin/
├── .htaccess                     # HTTPS redirect, Indexes off, internal dir block, strict CSP, X-Robots-Tag: noindex
├── index.php                     # Authenticated front controller (?p=<route>, 18 routes registered)
├── setup.php                     # Minimal compatibility stub delegating /admin/setup.php -> index.php?p=setup
├── cron.php                      # [Phase 5] CLI & timing-safe HTTP ?token= scheduled backup/integrity/sitemap job
├── ARCHITECTURE.md               # This document (extension .md blocked by .htaccess)
├── core/
│   ├── Bootstrap.php             # Class-map autoloader (CLASS_MAP), headers, DB/timezone boot, DI container
│   ├── Config.php                # Config (v5.0.0) + StorageResolver + SafeWriter path allowlist (HTML/JS/XML/Hex.txt)
│   ├── Database.php              # Database (PDO SQLite WAL, foreign_keys=ON) + Migrator (001..006 schema & UX migrations)
│   ├── Logger.php                # Logger (monthly rotating JSON logs) + AuditLog (SQLite audit_logs + CSV export)
│   ├── Support.php               # Csrf + Flash + Validator + JalaliDate
│   ├── Http.php                  # Router + View (escaped-by-default PHP renderer + View::highlightEm)
│   ├── Auth.php                  # Argon2id/Bcrypt, permanent device tokens, rate limiting, file-token reset, RFC 6238 TOTP
│   ├── SafeWriter.php            # flock + atomic temp+rename + deleteSiteFile() + 20-version backup rotation + root confinement
│   ├── Registry.php              # Read-only DOMDocument scanner indexing public HTML into page_registry
│   ├── Sitemap.php               # Sitemap::rebuild() with hreflang, xmlns:image, noindex/404 exclusion, XML validation
│   ├── Contracts.php             # ContentStoreInterface + GeneratorInterface
│   ├── ProductStore.php          # [Phase 2+6] SQLite SSOT CRUD, auto-derived card summaries, validation, plain-text sanitization
│   ├── ArticleStore.php          # [Phase 3+6] Articles SSOT CRUD, BlockRegistry inline runs parser, 20-rev history, legacy conversion
│   ├── BlockRegistry.php         # [Phase 6] Unified 26-block module loader & CSP-safe renderer (core/blocks/*.php)
│   ├── Media.php                 # [Phase 2+3] Safe uploads to assets/projects-images/, usage tracking across products & articles
│   ├── Generator.php             # [Phase 2+3] Scoped/unified reference-map updater, broken link scan, Round-Trip check, snapshots
│   ├── TextSlots.php             # [Phase 4] Non-destructive byte-exact HTML/JS text slot scanner, base_hash lock & meta head sync
│   ├── GlobalContent.php         # [Phase 4] Business Profile, FA/EN Navbar, Footer & Legal SSOT sync across JS/HTML/llms
│   ├── Publisher.php             # [Phase 5] Dependency-ordered unified site publish, rollback snapshots & 18 dynamic {{tokens}}
│   ├── Seo.php                   # [Phase 5] Unified @graph JSON-LD, canonical/hreflang/OG, 301 redirects, IndexNow, Audit & GD optimizer
│   └── Backup.php                # [Phase 5] Full-site + VACUUM INTO SQLite Zip archive, SHA-256 manifest, 14-rotation & verified restore
├── modules/
│   ├── AuthController.php        # setup(), login() (+ optional 2FA challenge), logout(), resetPassword()
│   ├── DashboardController.php   # [Phase 5] Unified pending/SEO/backup KPIs, Launch Readiness Checklist, rescan/sitemap actions
│   ├── ProductsController.php    # [Phase 2+6] Clean single-row list, slug-suggest, live canvas edit, autosave, reorder, delete+301, preview
│   ├── ArticlesController.php    # [Phase 3+6] Clean single-row list, bulk ops, categories, Notion-canvas edit, revision diff/restore, preview
│   ├── MediaController.php       # [Phase 6] Dedicated unified media manager (?p=media) with drag-and-drop multi-upload & safe delete
│   ├── ContentController.php     # [Phase 4] Page slot editor, repeatable list editing, live iframe preview, find/replace, Global SSOT
│   ├── PublishController.php     # [Phase 5] Unified Publish Center (?p=publish), Quality & SEO (?p=quality), Backup & Cron (?p=backup)
│   ├── SitemapController.php     # Sitemap preview/diff/rebuild, robots.txt editor, GSC guide
│   └── SettingsController.php    # settings(), security() (2FA + checklist + username), system() (self-test), audit() (+ BOM CSV)
├── views/
│   ├── layout.php                # Shared RTL admin shell (5-item primary nav + collapsible Tools, quick search, theme, modals)
│   ├── auth.php                  # Unified setup (+ locked state), login (+ optional TOTP prompt), and file-token reset view
│   ├── error.php                 # Unified branded 403 / 404 / 500 error view
│   ├── dashboard.php             # [Phase 5] Pending publish alert, KPI grid, Launch Readiness Checklist, security & recent logs
│   ├── products.php              # [Phase 6] Sortable products list with Trash filter, ... menu & 301 delete confirm
│   ├── product-edit.php          # [Phase 6] Live WYSIWYG inline product canvas matching /src/products.css + 5-accordion drawer
│   ├── product-page.template.php # [Phase 2] Dedicated product HTML renderer & CSP-clean signed Draft Preview
│   ├── articles.php              # [Phase 6] Articles list with Trash filter, bulk actions & dynamic context bar
│   ├── article-edit.php          # [Phase 6] Notion-style inline article canvas, searchable / menu, Jalali popover & drawer
│   ├── article-page.template.php # [Phase 3] Dedicated article HTML renderer (BlogPosting + BreadcrumbList JSON-LD) & Draft Preview
│   ├── media.php                 # [Phase 6] Unified media library page (?p=media)
│   ├── content.php               # [Phase 4] Dual-pane HTML/JS text slot editor, live iframe preview, repeatables, diff & rollback
│   ├── global.php                # [Phase 4] Business Profile, FA/EN Navigation, Footer CTA & Copyright SSOT editor
│   ├── publish.php               # [Phase 5] Unified site publish queue, scope selector, pre-flight gates, token reference, history
│   ├── quality.php               # [Phase 5] Quality audit score, critical/warning tables, 301 redirect manager, IndexNow, GD optimizer
│   ├── backup.php                # [Phase 5] Zip backup creator, one-time token downloads, verified restore, cPanel cron commands
│   ├── sitemap.php               # Sitemap XML diff, Registry table, robots.txt editor, Search Console guide
│   ├── settings.php              # Tabbed Settings & Devices/Security (username change, 2FA QR + recovery codes, live checklist)
│   └── system.php                # Tabbed System Health check & Audit Log (+ UTF-8 BOM CSV export)
├── assets/
│   ├── css/admin.css             # Local Vazirmatn font + clean admin, Notion article canvas & WYSIWYG product canvas styles
│   ├── js/admin.js               # Pure Vanilla JS (theme, nav, drag reorder, media library, live counters, shared confirmations)
│   ├── js/inline-engine.js       # [Phase 6] Shared inline runs engine, floating selection toolbar, link modal & paste sanitizer
│   ├── js/editor.js              # [Phase 6] Visual canvas article editor, / palette, inspector, Jalali calendar & Ctrl+S
│   ├── js/product-editor.js      # [Phase 6] WYSIWYG inline product canvas, gallery slider/drag-drop, CTA popover & settings drawer
│   └── js/content-editor.js      # [Phase 4+6] Text slot editor filters, inline-engine formatting, live iframe highlight & bulk preview
└── storage/
    └── .htaccess                 # Deny all HTTP access to fallback SQLite/logs/backups/locks/tokens
```

> **Note on Vite Build Compatibility:** `vite.config.js` recursively scans the repository for `.html` files outside its exclusion list. Therefore `/admin/` uses `.php` templates exclusively and contains **zero `.html` files**.

---

## 3. Class-Map Autoloader (`Bootstrap::CLASS_MAP`)

`Bootstrap::registerAutoloader()` resolves every class via an explicit `CLASS_MAP` array:

| Namespace / Class | File |
| :--- | :--- |
| `NdtAdmin\Core\Bootstrap` | `core/Bootstrap.php` |
| `NdtAdmin\Core\Config`, `NdtAdmin\Core\StorageResolver` | `core/Config.php` |
| `NdtAdmin\Core\Database`, `NdtAdmin\Core\Migrator` | `core/Database.php` |
| `NdtAdmin\Core\Logger`, `NdtAdmin\Core\AuditLog` | `core/Logger.php` |
| `NdtAdmin\Core\Csrf`, `Flash`, `Validator`, `JalaliDate` | `core/Support.php` |
| `NdtAdmin\Core\Router`, `NdtAdmin\Core\View` | `core/Http.php` |
| `NdtAdmin\Core\Auth` | `core/Auth.php` |
| `NdtAdmin\Core\SafeWriter` | `core/SafeWriter.php` |
| `NdtAdmin\Core\Registry` | `core/Registry.php` |
| `NdtAdmin\Core\Sitemap` | `core/Sitemap.php` |
| `NdtAdmin\Core\Contracts\ContentStoreInterface`, `GeneratorInterface` | `core/Contracts.php` |
| `NdtAdmin\Core\ProductStore` | `core/ProductStore.php` |
| `NdtAdmin\Core\ArticleStore` | `core/ArticleStore.php` |
| `NdtAdmin\Core\Media` | `core/Media.php` |
| `NdtAdmin\Core\Generator` | `core/Generator.php` |
| `NdtAdmin\Core\TextSlots` | `core/TextSlots.php` |
| `NdtAdmin\Core\GlobalContent` | `core/GlobalContent.php` |
| `NdtAdmin\Core\Publisher` | `core/Publisher.php` |
| `NdtAdmin\Core\Seo` | `core/Seo.php` |
| `NdtAdmin\Core\Backup` | `core/Backup.php` |
| `NdtAdmin\Modules\AuthController`, `DashboardController`, `ProductsController`, `ArticlesController`, `ContentController`, `PublishController`, `SitemapController`, `SettingsController` | `modules/<Class>.php` |

---

## 4. Phase 2 Reference Map (`NDT:region:*` Managed Markers)

`Generator::buildInMemoryPlan()` updates **only** designated `NDT:region:<key>:start/end` blocks or panel-owned files, leaving surrounding HTML/JS and animations untouched:

| Target File | Managed Regions / Ownership | Content Updated on Publish |
| :--- | :--- | :--- |
| `products/{slug}.html` | Full panel-owned template (`product-page.template.php`) | Full product page, meta tags, JSON-LD `@graph` (`BreadcrumbList`, `Service`, `FAQPage`), `<noscript>` fallbacks |
| `products.html` | `products_jsonld`, `products_filters`, `catalog_cards`, `products_noscript_nav` | `ItemList` JSON-LD, category filter pills, `.catalog-card` grid, noscript product links |
| `index.html` | `home_jsonld`, `home_catalog_nav`, `home_services`, `home_quote_options` | Home `OfferCatalog` + `ItemList`, subnav quicklinks, 2-column sections (3D or photo slide), quote `<option>` list |
| `en/index.html` | `en_jsonld`, `en_catalog_nav`, `en_services`, `en_quote_options`, `en_noscript_nav` | English `OfferCatalog`, subnav pills, sections for `en.enabled` products, quote `<option>` list, noscript nav |
| `contact.html` | `contact_quote_options` | Consultation form `<select name="service">` options |
| `src/chrome.js` | `chrome_services_fa`, `chrome_services_en` | Sticky navbar services dropdown & footer product links (FA & EN) |
| `src/products.js` | `products_catalog_js` | Interactive product dossier catalog & relative page routes (`products/{slug}.html`) |
| `src/gallery.js` | `gallery_images_fa`, `gallery_images_en` | Dynamic slide image arrays (`GALLERY_IMAGES`, `GALLERY_IMAGES_EN`) |
| `src/ui.js` | `ui_product_details_en` | English product modal dossier & EN route map (`PRODUCT_DETAILS_EN`) |
| `.htaccess` (root) | `# NDT:region:product_redirects:start/end` | `Redirect 301 /products/{deleted}.html {target}` rules on permanent product delete |
| `sitemap*.xml`, `robots.txt` | Managed by `Sitemap::rebuild()` | Auto-rebuilt after every publish and rollback following `Registry::scan()` |

### Photo-Only Gallery Fallback & Scroll Safety
- Products imported from legacy HTML keep `rendering.has_3d = true` and locked slugs so `src/models.js` 3D factories continue operating identically.
- New products use `rendering.has_3d = false` (**Photo Gallery Mode**): `src/gallery.js` preserves server-rendered `<figure class="gallery-slide gallery-slide--photo">` elements even during Draft Preview (before `GALLERY_IMAGES` is published) and renders clean photography slides with zero Three.js dependency. `src/scroll.js` guards missing `[data-hero-stage]` / chapter controls defensively.

### Count Warnings & Unmodified Static Text
- Changing the number of published products does **not** auto-rewrite narrative copy outside product regions (e.g., «هفت سامانهٔ تخصصی» or `7 architectural...` in `index.html`, `en/index.html`, `products.html`, `llms.txt`, `llms-full.txt`). `Generator::scanCountWarnings()` inspects public pages against current published count and surfaces line-referenced **Count Warnings** in the Publish Center.

---

## 5. Transactional Publish, Round-Trip & Security Rules

1. **Round-Trip Verification:** Before publishing, `Generator::verifyRoundTrip()` parses each product's `products/{slug}.html` on disk and compares core markers against the last `published_data` snapshot in SQLite; publish aborts if structural integrity fails.
2. **External Edit Conflict Detection:** SHA-256 hashes of every `NDT:region:*` inner payload (`publish_region_baselines`) detect manual edits made via FTP/cPanel outside the admin panel and prompt per-region resolution (`overwrite` / `keep` / `abort`).
3. **30 Publish Snapshots & One-Click Rollback:** Prior disk contents + `redirects` table state are stored before writes; partial failures auto-rollback, and any of the latest 30 snapshots can be restored atomically from `?p=products&tab=publish`.
4. **Media Security & Safe Deletion:** `Media` validates real image bytes (`finfo` + `getimagesize`), blocks SVG/scripts, resizes oversized images cleanly when GD is enabled, generates optional WebP companions, and requires exact Persian title match + `.html` 301 target before deleting a product.
5. **Strict CSP & Signed Draft Preview:** Admin views contain zero inline `<style>`, `<script>`, `style="..."`, or `on*=` attributes. Signed draft preview (`?p=products&action=preview&id=...&token=...`) uses HMAC-SHA256 tokens (`preview_secret` in SQLite `settings`) and strips inline runtime scripts during preview rendering.

---

## 6. cPanel Deployment & Upgrade Guide (Phase 1 → Phase 2)

1. Back up your existing `ndt-data/` (or `admin/storage/`) SQLite file via cPanel File Manager before uploading.
2. Upload updated files into `public_html/admin/` **plus** the marked public files (`index.html`, `en/index.html`, `products.html`, `contact.html`, `src/chrome.js`, `src/products.js`, `src/gallery.js`, `src/ui.js`, `src/scroll.js`, `products/*.html`) or `dist/` build output containing the `NDT:region:*` markers.
3. Log in to `/admin/?p=products` once in your browser:
   - `Migrator` automatically applies migration `002` (preserving all existing admin users, device tokens, settings, and audit logs).
   - `ProductStore::ensureSeeded()` imports all 7 existing products from disk into SQLite and records initial region SHA-256 baselines cleanly.
4. No manual PHP CLI step is required. For future Phases 3–5, implement `ArticleStore` (migration `003`), Global Page Section Editor (migration `004`), and unified cross-module regeneration.

---

## 7. Diagnostics, Debug Mode & Phase 2 Hardening Notes

- **Enriched 500 Logging (`Router::dispatch()` → `Logger::write()`):** Uncaught `\Throwable` errors log `exception_class`, `exception`, `file`, `line`, `route`, `method`, and sanitized `request_uri` (with `token`/`csrf`/`_csrf` parameters redacted) to `{storagePath}/logs/app-YYYY-MM-DD.log`.
- **Log Viewer & Read-Only Self-Test (`?p=system`):** Displays the exact active log path and safely escapes the last 50 log lines (`Logger::tailCurrentLog(50)`), along with non-mutating checks for SQLite tables/migrations, `Config::$viewsPath`, `Bootstrap::classMap()`, registered routes (`Router::registeredRoutes()`), view templates, PHP extensions (including optional `gd`), and writable paths.
- **Admin-Only Debug Mode (`?p=settings` → `debug_mode`):** Disabled (`'0'`) by default. When enabled, HTTP 500 responses rendered via `views/error.php` show exception class, `basename(file):line`, and path-sanitized message **exclusively to authenticated admin users** (never to anonymous requests), alongside a reminder to disable it after troubleshooting.
- **Phase 2 Bugfixes Applied:**
  1. Defined `Config::$viewsPath` (`core/Config.php`) for `View` and `Generator`.
  2. Aligned `Generator::syncRegionBaselines()`, `publish()`, and `rollback()` with SQLite schema (`region_state` PK `region_key`, `publish_log` columns `user_id`/`username`/`action`/`files_json`/`hashes_before_json`/`hashes_after_json`/`snapshot_path`) and `views/products.php` history rendering.
  3. Added non-empty fallback defaults and `is_array()` guards across `ProductsController`, `views/product-edit.php`, `views/product-page.template.php`, and `Generator` renderers so newly created, incomplete, and legacy-imported products edit, save, and preview safely.

---

## 8. Phase 3: Full Articles & Technical Blog Management

- **Hosting / Output Target Clarification:** The live cPanel site deploys the static root directory directly (`index.html`, `products.html`, `articles.html`, `products/*.html`, `articles/*.html`, `src/*`, `assets/*`, `llms*.txt`, `sitemap.xml`) with **no `dist/` build pipeline**. *Workspace Note:* In this development container, root `/index.html` is a placeholder Vite starter (`<div id="root"></div>`) without NDT markers; `Generator` updates `index.html:home_articles` when markers exist and surfaces a non-blocking warning otherwise, while `scope='articles'` publishes cleanly.
- **Manual cPanel Article Changes:** Use **«همگام‌سازی از سایت»** on the Articles page after updating public files. It imports new article pages and card-only entries, refreshes published records only when no admin draft is pending, and leaves conflicting drafts untouched. The sync requires PHP DOM/XML, available through the cPanel PHP Extensions selector.
- **Database Migration `003`:**
  - Adds `categories.type TEXT NOT NULL DEFAULT 'product'` (isolating `'product'` and `'article'` categories cleanly in `ProductStore` and `ArticleStore`).
  - Adds `articles` table (`slug`, `title`, `category`, `related_product_key`, `cover_media_id`, `status`, `featured`, `is_sample`, `published_at`, `version`, `data_json`, `published_data_json`, `published_hash`) and `article_revisions` table (`ON DELETE CASCADE`, retaining up to the latest 20 revisions per article).
- **Zero Raw HTML Policy & Safe Block Model:**
  - Articles store structured JSON blocks (`h2`, `h3`, `paragraph`, `list`, `quote`, `callout`, `table`, `image`, `cta`, and read-only `raw_locked`). Raw `<script>`/`<tag>` HTML input is rejected.
  - Inline whitelist parser supports only `**bold**`, `*emphasis*`, and `[label](url)` (adding `target="_blank" rel="noopener noreferrer nofollow"` to external `https?://` URLs).
- **Phase 3 Managed Regions (`NDT:region:*`):**
  - `articles/{slug}.html`: Full panel-owned template (`views/article-page.template.php`) with `BlogPosting` + `BreadcrumbList` JSON-LD `@graph`, Auto-TOC, Sidebar Spec Card, Aside CTA, End CTA, and `NDT:region:article_related:start/end`.
  - `articles.html`: `articles_jsonld` (`CollectionPage` + `ItemList`), `articles_filters`, `articles_list` (including `legacy_card` items marked without `.html` page until converted).
  - `llms.txt`: `# NDT:region:llms_articles:start/end`.
  - `llms-full.txt`: `# NDT:region:llms_full_products:start/end` & `# NDT:region:llms_full_articles:start/end`.
  - `.htaccess` (root): Shared `# NDT:region:product_redirects:start/end` managing 301 redirects on slug change or permanent deletion of both products and articles.
- **Cross-Module Safety:**
  - `Media` checks image references across **both** products and articles before allowing deletion or orphan pruning.
  - Deleting or archiving a product displays referencing articles (`ArticleStore::findReferencingArticles()`).
  - `Generator::scanBrokenLinks()` blocks publish when target published articles contain broken internal links (while non-blocking warnings report `legacy_card` links).

### وضعیت فازها و پیشرفت فاز ۴ و ۵
- **فاز ۱ (لاگین دائمی، داشبورد، Registry، Sitemap):** تکمیل شده
- **فاز ۲ (مدیریت کامل محصولات و انتشار یکپارچه):** تکمیل شده
- **فاز ۳ (مدیریت کامل مقالات، ویرایشگر بلوکی، تاریخ شمسی، نسخه‌ها و انتشار):** تکمیل شده
- **فاز ۴ و ۵:** در حال پیاده‌سازی لایه‌به‌لایه (محدودیت سقف ۱۴ فایل جدید از ۴۴ فایل پایه تا حداکثر ۵۸ فایل)

#### فهرست کامل صفحات و تنظیمات JS قابل ویرایش در فاز ۴
- **صفحات HTML عمومی:**
  - `index.html` (در محیط توسعه استاب Vite است؛ در استقرار cPanel صفحهٔ واقعی با مارکرهای `home_*` و اسلات‌های متنی)
  - `en/index.html` (`about`, `about-stats`, `contact`, `credentials`, متادیتای `head`، به جز نواحی قفل‌شدهٔ `en_jsonld`, `en_catalog_nav`, `en_services`, `en_quote_options`, `en_noscript_nav`)
  - `products.html` (معرفی صفحه، `head` متادیتا؛ به جز `products_jsonld`, `products_filters`, `catalog_cards`, `products_noscript_nav`)
  - `articles.html` (معرفی صفحه، جستجو، `head` متادیتا؛ به جز `articles_jsonld`, `articles_filters`, `articles_list`)
  - `contact.html` (فرم، روند ۳مرحله‌ای، ساعات کاری `contact_hours`، سوالات متداول، `head` متادیتا؛ به جز `contact_quote_options`, `contact_jsonld`)
  - `404.html` (تیتر، پیام، دکمه‌ها و `head` با حفظ `noindex,follow`)
  - `products/*.html` و `articles/*.html` (فقط‌خواندنی در ویرایشگر صفحات با لینک مستقیم به ماژول محصولات/مقالات)
- **تنظیمات و پیام‌های JS (با مارکر `/* NDT:region:* */`):**
  - `src/chrome.js`: `chrome_brand_fa/en`, `chrome_contact_fa/en`, `chrome_nav_fa/en`, `chrome_header_cta_fa/en`, `chrome_footer_cta_fa/en`, `chrome_footer_heading_fa/en`, `chrome_footer_legal_fa/en`, `chrome_ui_fa/en` (و مناطق قفل‌شدهٔ `chrome_services_fa/en`)
  - `src/ui.js`: `ui_msg_fa`, `ui_msg_en` (و منطقهٔ قفل‌شدهٔ `ui_product_details_en`)
  - `src/contact.js`: `contact_channels`, `contact_validation`, `contact_status`
  - `src/splash.js`: `splash_wordmark`, `splash_stream_fa`, `splash_stream_en`, `splash_loading`
  - `src/hero-arc.js`: `hero_arc_images`

#### پیشرفت فاز ۴ و ۵
- [x] **A0** — ممیزی و تکمیل allowlist در `Config`/`SafeWriter`، مارکرگذاری غیرمخرب در JS/HTML و سازوکار تست Round-Trip بدون تغییر (`TextSlots::auditMarkers` و `verifyNoOpRoundTrip`)
- [x] **A1** — موتور `core/TextSlots.php` (اسکنر بایتی HTML و رشته‌های ایستا در JS، قفل مناطق ماژول‌ها، جایگزینی معکوس با چک `base_hash`، همگام‌سازی متادیتای `head`)
- [x] **A2** — Migration `004` (`slot_edits`, `page_meta`, `global_settings`) + بذر اولیه پروفایل کسب‌وکار
- [x] **A3** — `core/GlobalContent.php` پیاده‌ساز `ContentStoreInterface` + همگام‌سازی یکپارچه `src/chrome.js` / `contact.html` / `llms*.txt`
- [x] **A4** — رابط کاربری ویرایشگر صفحات (`ContentController`, `views/content.php`, `views/global.php`, `content-editor.js`, پیش‌نمایش زنده iframe، جستجو و جایگزینی)
- [x] **A5** — ویرایش امن ساختارهای تکرارشوندهٔ همگن (افزودن/حذف/مرتب‌سازی بدون دست‌کاری کد و CSS)
- [x] **A6** — پیش‌نمایش، Diff، بررسی ایمنی Round-Trip و انتشار هر صفحه با بازگشت از اسنپ‌شات
- [x] **B0** — `core/Publisher.php` + `modules/PublishController.php` + `views/publish.php` (انتشار یکپارچهٔ کل سایت با ترتیب وابستگی و Rollback)
- [x] **B1** — توکن‌های پویا (`{{products_count}}`, `{{jalali_year}}`, `{{phone}}` و ...) در پیش‌نمایش و انتشار
- [x] **B2** — `core/Seo.php` (JSON-LD `@graph` یکپارچه، `canonical`/`hreflang`/OG، ریدایرکت ۳۰۱، `robots.txt`/`llms*.txt`/`404.html`، Sitemap تصویری و IndexNow اختیاری)
- [x] **B3** — مرکز کیفیت کل سایت (`views/quality.php`) + بهینه‌ساز تصویر GD
- [x] **B4** — بکاپ و بازیابی کامل Zip (`core/Backup.php`, `views/backup.php`, `cron.php`)
- [x] **B5** — سخت‌افزارسازی امنیت (2FA اختیاری TOTP RFC 6238، تغییر نام کاربری، خروجی CSV ممیزی، بررسی سطح دسترسی)
- [x] **B6** — داشبورد نهایی و چک‌لیست آماده‌سازی برای انتشار (Launch Checklist)
- [x] **B7** — پاک‌سازی کدهای منسوخ، بررسی نهایی `CLASS_MAP`/مسیرها/امنیت و تکمیل `ARCHITECTURE.md`

---

## 9. Phase 4 & Phase 5 Unified Architecture (`v5.0.0`)

- **Database Migrations `004` & `005`:**
  - `004_phase4_global_content_slots`: Adds `slot_edits` (`UNIQUE(page_path, slot_id)` with `base_hash`, `value`, `token_value`, `status`), `page_meta` (`title`, `description`, `og_*`, `twitter_*`, `robots`), and `global_settings` (`value_json` for business profile, FA/EN nav, footer).
  - `005_phase5_security_totp`: Adds `users.totp_secret`, `users.totp_enabled`, `users.recovery_codes_json`, and `device_tokens.trusted` (2FA remains optional and disabled by default).
- **Non-Destructive Slot Editing (`core/TextSlots.php` & `core/GlobalContent.php`):**
  - Scans static HTML text/attributes and `/* NDT:region:* */` blocks across `src/chrome.js`, `src/ui.js`, `src/contact.js`, `src/splash.js`, and `src/hero-arc.js`, automatically locking module-owned `NDT:region:*` blocks (`products`, `articles`, `seo`).
  - Supports homogeneous repeatable lists, live highlighted iframe preview, bulk plain-text Find & Replace, Round-Trip check before writing, and atomic rollback.
- **Unified Dependency-Ordered Publish & 18 Dynamic Tokens (`core/Publisher.php`):**
  - Orchestrates whole-site or scoped publication (`global` → `products` → `articles` → `content` → `seo`) inside a single `pub_unified_*` Snapshot + Rollback transaction, followed by `Registry::scan()`, `Sitemap::rebuild()` (with `xmlns:image`), and optional `Seo::pingIndexNowIfEnabled()`.
  - Resolves 18 dynamic tokens (`{{products_count}}`, `{{products_count_fa}}`, `{{products_count_fa_words}}`, `{{articles_count*}}`, `{{jalali_year*}}`, `{{year}}`, `{{phone}}`, `{{messenger}}`, `{{email}}`, `{{hours_fa/en}}`, `{{area_fa/en}}`, `{{business_name_fa/en}}`).
- **Technical SEO, Quality Audit & GD Optimizer (`core/Seo.php`):**
  - Syncs unified `@graph` JSON-LD (`LocalBusiness`/`WebSite`), canonical/hreflang/OG tags, `404.html` `noindex,follow`, `robots.txt` AI crawler rules + `Disallow: /admin/`, `llms*.txt`, `# NDT:region:seo_redirects:start/end` custom 301 redirects (with loop/chain detection), and opt-in IndexNow (`32-hex.txt`).
  - `Seo::auditSite()` scores public pages, detects missing/duplicate SEO metadata, heading skips, broken links, residual placeholders, images `> 300KB` (with lossless-safe GD downscaling/recompression in `optimizeLargeImage()`), and orphan media.
- **Full Zip Backup, Verified Restore, Cron & Security Hardening (`core/Backup.php`, `cron.php`, `core/Auth.php`):**
  - `Backup` creates self-contained Zip archives combining WAL-safe SQLite (`VACUUM INTO` + checkpoint/copy fallback) and all public site files with per-entry SHA-256 `manifest.json`, 14-archive rotation, one-time download tokens, verified pre-restore safety backup, and `cron.php` CLI / `hash_equals` `?token=` entrypoint.
  - Security additions include pure-PHP RFC 6238 TOTP with GF(256) SVG QR generation and 8 hashed recovery codes, username change, spreadsheet-safe UTF-8 BOM CSV audit export (`?p=audit&export=csv`), and live Launch Readiness + Security Checklists.
- **Public Inquiry Submission (`/inquiry.php`):**
  - The root JSON endpoint accepts same-site `POST` requests from `src/contact.js` and `src/ui.js`, boots with `Bootstrap::bootPublic()` (no admin session), and stores submissions in the same SQLite CRM through `InquiryStore::createPublicInquiry()`.
  - It validates JSON shape and body size, returns JSON with an HTTP status for validation, rate-limit, and storage errors, and relies on the CRM's honeypot and per-IP rate limits. Deploy the root `inquiry.php` file alongside the public pages for the cPanel form to reach the admin CRM.

---

## 10. بازطراحی ساده و درجای ویرایشگرهای پنل (مرحلهٔ ۶ — ممیزی و چک‌لیست اجرا)

### ممیزی فایل‌ها و بخش‌های تغییریافته
- **منوی اصلی (`views/layout.php`)**: دسترسی اصلی به ۵ کار پرتکرار (`پیشخوان`، `درخواست‌ها`، `محصولات`، `مقالات`، `انتشار روی سایت`) و انتقال ویرایش متن، تماس، رسانه و ابزارهای کم‌مصرف به گروه تاشوی `بخش‌های دیگر و تنظیمات`؛ مسیرهای قبلی (`?p=...`) حفظ شده‌اند.
- **رسانهٔ یکپارچه (`modules/MediaController.php` + `views/media.php`)**: حذف تب‌های تکراری «کتابخانهٔ رسانه» از بالای صفحات `products.php` و `articles.php` و تمرکز مدیریت تصاویر (آپلود چندتایی با کشیدن و رها کردن، فیلتر استفاده، پاکسازی ایمن) در مسیر مستقل `?p=media`.
- **فهرست محصولات و مقالات (`views/products.php` و `views/articles.php`)**: حذف ستون‌های فنی (`اسلاگ`، `نمایش سه‌بعدی/قفل اسلاگ`، فلش‌های ↑/↓ در سطر)، افزودن فیلتر وضعیتی ساده با «زباله‌دان» (`archived`)، منوی `⋯`، مرتب‌سازی تک‌حالتهٔ درگ‌انداپ، نوار عملیات گروهی پویا فقط هنگام انتخاب، و محدودسازی «حذف دائم» (+ ریدایرکت ۳۰۱) به داخل «زباله‌دان».
- **موتور ویرایش درجای مشترک (`assets/js/inline-engine.js`)**: موتور مشترک نرمال‌سازی متن، تبدیل ساختاریافتهٔ `runs`، نوار شناور انتخاب متن، پنجرهٔ واحد درج لینک (صفحات، محصولات، مقالات، لنگرها، لینک بیرونی، تلفن/واتساپ)، پاک‌سازی Paste از Word/Docs، کلیدهای Undo/Redo و اتصال به ویرایشگر متن صفحات (`content-editor.js`).
- **رجیستری بلوک‌های مقاله (`core/BlockRegistry.php` + `core/blocks/*.php`)**: ۲۶ نوع بلوک مستقل و قابل‌افزودن با یک فایل در `core/blocks/`، استایل‌دهی کلاسی منطبق بر CSP سخت‌گیرانه (بدون `style="..."` درون‌خطی) و حفظ کامل برابری DOM در `Generator::compareArticleDocuments()`.
- **ویرایشگر مقاله (`views/article-edit.php` + `assets/js/editor.js`) و محصول (`views/product-edit.php` + `assets/js/product-editor.js`)**: بوم پیوستهٔ منطبق با ظاهر واقعی سایت (`/src/articles.css` و `/src/products.css`)، منوی `/`، میانبرهای مارک‌داون، Inspector زمینه، و کشوی تاشوی «تنظیمات مقاله / محصول» با اشتقاق خودکار فیلدهای تکراری.
- **مهاجرت دادهٔ بدون افت (`Migrator` نسخهٔ 006)**: بکاپ خودکار SQLite پیش از مهاجرت و تبدیل متن‌های قدیمی (`**`، `*`، `[متن](لینک)`) در مقالات به ساختار `runs`.

### چک‌لیست پیشرفت بازطراحی UX
- [x] **الف** — فهرست و ناوبری (`layout.php`، `MediaController`، `views/media.php`، `views/products.php`، `views/articles.php`، زمان نسبی فارسی)
- [x] **ب** — موتور ویرایش درجا + `BlockRegistry` (۲۶ بلوک) + ویرایشگر مقاله + اتصال به ویرایشگر متن صفحات (`content-editor.js`)
- [x] **پ** — ویرایشگر درجای صفحهٔ محصول (`product-edit.php`، `product-editor.js`، اشتقاق خودکار فیلدها)
- [x] **ت** — مهاجرت داده (بکاپ خودکار + تبدیل به `runs`)، پاک‌سازی کدها/CSS اضافه و راستی‌آزمایی ایستای کامل




