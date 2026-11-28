# SparkSprint SEO & Local SEO 0.2.0

Independent WordPress plugin. No theme or other SparkSprint plugin is required. Requires WordPress 6.5+ and PHP 8.0+. Private staging prototype; do not install or activate on production without owner approval and a verified backup.

## Setup

1. Copy the `sparksprint-seo` folder into a staging installation's `wp-content/plugins`.
2. Activate SparkSprint SEO & Local SEO. Do not activate a second SEO output provider when testing.
3. Edit a public page or post. The SparkSprint SEO meta box stores its optional unique search description (maximum 320 characters) and optional absolute HTTP(S) canonical URL. A blank description falls back to an explicit excerpt only. An empty canonical preserves WordPress native canonical URL. Invalid non-empty canonical input leaves its previous value unchanged.
4. Set the optional independent search title (120 characters) and public social-image URL in the same metabox; blank uses WordPress title or featured image. The title does not rename the page or its URL. The plugin uses WordPress's native title filter and does not emit a second title.
5. Use Settings > SparkSprint Page Metadata for manual bulk edits of up to 20 published ordinary pages at a time. Existing metadata is prefilled; only checked rows save. Each selected row is validated and an optimistic snapshot hash rejects stale edits. Blank selected fields clear their overrides; other rows are untouched. Transactional cart, checkout, account and known portal pages are excluded. Only administrators with page edit permission may save. The URL, canonical and page body are unchanged.
6. `tests/draft-page-metadata.csv` documents 14 recommended title/description pairs and four URLs held for content review, based on the 2026-11-28 public audit. It is not an importer and is never applied automatically. Review business details, claims and social images, then explicitly enter and save approved rows. No image URL is invented; select licensed/public images before saving.
7. In Settings > SparkSprint SEO, manually enter verified public business information. LocalBusiness JSON-LD is disabled until both enabled and owner-confirmed, with a nonempty business name. A postal address is included only when all address fields are filled; do not enter a private home address or invent company details. Schema is emitted only on the first public homepage, not on every page. Geographic search ranking and rich results are not promised. Google-specific rich results may require a verified physical address.
8. WordPress provides the native XML sitemap at `/wp-sitemap.xml` when available. This plugin never rewrites sitemap routes or robots.txt.

## Compatibility and data

Known major SEO plugins suppress this plugin's public metadata and canonical override (Yoast, Rank Math, AIOSEO, SEOPress, The SEO Framework, Slim SEO, SmartCrawl, Squirrly). Jetpack and certain Open Graph plugins suppress Open Graph output only. These are conservative known-plugin checks, not a universal conflict detector; verify HTML once after theme/plugin changes. Existing SEO fields in other plugins are not imported. No network calls, tracking scripts, or automated changes to post titles. Bulk edits preserve native WordPress canonical URLs and do not alter indexing or content. No external communication or paid services. Plugin uses protected post-meta keys and an administrator-only settings page. It keeps settings and post meta on deactivation to facilitate reversibility; no automatic deletion.

## Verification plan

PHP CLI and a WordPress runtime are absent in this workspace. Static source checks and documented PHP smoke tests are provided. Do not claim lint or runtime success before running them.

Run `python tests/static_checks.py` from plugin root for source-level checks. Once PHP is available:

- `php -l sparksprint-seo.php`
- `php tests/smoke.php` (small stub tests; not a real WordPress runtime).
- On a disposable WordPress install: check activation, classic and block editor fields, role authorization, nonce failure, autosave preservation, invalid/empty input, description escaping, canonical default/override, pagination, password protection, draft/404/feed and private site behavior.
- Inspect the exact rendered HTML for a single description, native title, native canonical and expected Open Graph fields; validate schema in the Rich Results Test without unapproved production changes. Test Yoast/Rank Math and Jetpack separately to confirm suppression; test native sitemap and a deactivation rollback.

## Version 0.2.1
Native XML sitemap utility/password exclusion and author sitemap control are explicit opt-in settings. Place `[sparksprint_sitemap]` on an approved public directory page. No automatic content or robots changes.
