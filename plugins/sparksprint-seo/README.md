# SparkSprint SEO & Local SEO 0.1.0

Independent WordPress plugin. No theme or other SparkSprint plugin is required. Requires WordPress 6.5+ and PHP 8.0+. Private staging prototype; do not install or activate on production without owner approval and a verified backup.

## Setup

1. Copy the `sparksprint-seo` folder into a staging installation's `wp-content/plugins`.
2. Activate SparkSprint SEO & Local SEO. Do not activate a second SEO output provider when testing.
3. Edit a public page or post. The SparkSprint SEO meta box stores its optional unique search description (maximum 320 characters) and optional absolute HTTP(S) canonical URL. A blank description falls back to an explicit excerpt only. An empty canonical preserves WordPress native canonical URL. Invalid non-empty canonical input leaves its previous value unchanged.
4. Set the page title in WordPress as usual. This plugin uses the document title declared by the site and does not emit its own `<title>`.
5. In Settings > SparkSprint SEO, manually enter verified public business information. LocalBusiness JSON-LD is disabled until both enabled and owner-confirmed, with a nonempty business name. A postal address is included only when all address fields are filled; do not enter a private home address or invent company details. Schema is emitted only on the first public homepage, not on every page. Geographic search ranking and rich results are not promised. Google-specific rich results may require a verified physical address.
6. WordPress provides the native XML sitemap at `/wp-sitemap.xml` when available. This plugin never rewrites sitemap routes or robots.txt.

## Compatibility and data

Known major SEO plugins suppress this plugin's public metadata and canonical override (Yoast, Rank Math, AIOSEO, SEOPress, The SEO Framework, Slim SEO, SmartCrawl, Squirrly). Jetpack and certain Open Graph plugins suppress Open Graph output only. These are conservative known-plugin checks, not a universal conflict detector; verify HTML once after theme/plugin changes. Existing SEO fields in other plugins are not imported. No network calls, tracking scripts, or automated changes to post titles. No external communication or paid services. Plugin uses protected post-meta keys and an administrator-only settings page. It keeps settings and post meta on deactivation to facilitate reversibility; no automatic deletion.

## Verification plan

PHP CLI and a WordPress runtime are absent in this workspace. Static source checks and documented PHP smoke tests are provided. Do not claim lint or runtime success before running them.

Run `python tests/static_checks.py` from plugin root for source-level checks. Once PHP is available:

- `php -l sparksprint-seo.php`
- `php tests/smoke.php` (small stub tests; not a real WordPress runtime).
- On a disposable WordPress install: check activation, classic and block editor fields, role authorization, nonce failure, autosave preservation, invalid/empty input, description escaping, canonical default/override, pagination, password protection, draft/404/feed and private site behavior.
- Inspect the exact rendered HTML for a single description, native title, native canonical and expected Open Graph fields; validate schema in the Rich Results Test without unapproved production changes. Test Yoast/Rank Math and Jetpack separately to confirm suppression; test native sitemap and a deactivation rollback.
