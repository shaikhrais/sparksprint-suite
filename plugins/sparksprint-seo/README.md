# SparkSprint SEO & Local SEO 0.4.0

Independent WordPress plugin. No theme or other SparkSprint plugin is required. Requires WordPress 6.5+ and PHP 8.0+. Private staging prototype; do not install or activate on production without owner approval and a verified backup.

## Setup

1. Copy the `sparksprint-seo` folder into a staging installation's `wp-content/plugins`.
2. Activate SparkSprint SEO & Local SEO. Do not activate a second SEO output provider when testing.
3. Edit a public page or post. The SparkSprint SEO meta box stores its optional unique search description (maximum 320 characters) and optional absolute HTTP(S) canonical URL. A blank description falls back to an explicit excerpt only. An empty canonical preserves WordPress native canonical URL. Invalid non-empty canonical input leaves its previous value unchanged.
4. Set the optional independent search title (120 characters) and public social-image URL in the same metabox; blank uses WordPress title or featured image. The title does not rename the page or its URL. The plugin uses WordPress's native title filter and does not emit a second title.
5. Use Settings > SparkSprint Page Metadata for manual bulk edits of up to 20 published ordinary pages, posts, or products at a time. Existing metadata is prefilled; only checked rows save. Each selected row is validated and an optimistic snapshot hash rejects stale edits. Blank selected fields clear their overrides; other rows are untouched. Transactional cart, checkout, account and known portal pages are excluded. Only administrators with item edit permission may save. The URL, canonical and page body are unchanged.
6. `tests/draft-page-metadata.csv` documents 14 recommended title/description pairs and four URLs held for content review, based on the 2026-11-28 public audit. It is not an importer and is never applied automatically. Review business details, claims and social images, then explicitly enter and save approved rows. No image URL is invented; select licensed/public images before saving.
7. In Settings > SparkSprint SEO, manually enter verified public business information. LocalBusiness JSON-LD is disabled until both enabled and owner-confirmed, with a nonempty business name. A postal address is included only when all address fields are filled; do not enter a private home address or invent company details. Schema is emitted only on the first public homepage, not on every page. Geographic search ranking and rich results are not promised. Google-specific rich results may require a verified physical address.
8. WordPress provides the native XML sitemap at `/wp-sitemap.xml` when available. This plugin never rewrites sitemap routes or robots.txt.

## Compatibility and data

Known major SEO plugins suppress this plugin's public metadata and canonical override (Yoast, Rank Math, AIOSEO, SEOPress, The SEO Framework, Slim SEO, SmartCrawl, Squirrly). Jetpack and certain Open Graph plugins suppress Open Graph and X/Twitter output only. These are conservative known-plugin checks, not a universal conflict detector; verify HTML once after theme/plugin changes. Existing SEO fields in other plugins are not imported. No network calls, tracking scripts, or automated changes to post titles. Bulk edits preserve native WordPress canonical URLs and do not alter indexing or content. No external communication or paid services. Plugin uses protected post-meta keys and an administrator-only settings page. It keeps settings and post meta on deactivation to facilitate reversibility; no automatic deletion.

## Verification plan

The plugin includes source checks, pure PHP fixture tests and an isolated WordPress runtime smoke. Do not claim lint or runtime success before running them against the exact version.

Run `python tests/static_checks.py` from plugin root for source-level checks. Once PHP is available:

- `php -l sparksprint-seo.php`
- `php tests/smoke.php` (small stub tests; not a real WordPress runtime).
- On a disposable WordPress install: check activation, classic and block editor fields, role authorization, nonce failure, autosave preservation, invalid/empty input, description escaping, canonical default/override, pagination, password protection, draft/404/feed and private site behavior.
- Inspect the exact rendered HTML for a single description, native title, native canonical and expected Open Graph fields; validate schema in the Rich Results Test without unapproved production changes. Test Yoast/Rank Math and Jetpack separately to confirm suppression; test native sitemap and a deactivation rollback.

## Version 0.2.1
Native XML sitemap utility/password exclusion and author sitemap control are explicit opt-in settings. Place `[sparksprint_sitemap]` on an approved public directory page. No automatic content or robots changes.

## Version 0.3.0

- Settings > SparkSprint Page Metadata has a responsive HTML5 admin view and pages/posts/products selectors. Missing fields and available fallbacks are labelled. Nothing is auto-filled or inferred from filenames.
- Explicit saved titles, descriptions and social-image fields on the WooCommerce Shop page and a configured static blog index now appear on the corresponding first archive page; paginated archives are deliberately unchanged. Unmapped category/tag/date/search archives and their canonical tags remain WordPress/theme responsibilities. Singular canonical behavior is unchanged.
- Major known SEO/social-plugin conflict guards remain; X/Twitter card fields are emitted with the same reviewed description/title/image when SparkSprint owns social output. A featured-image alt is used for social image alt only when it is the actual selected image and non-empty. Manual social image URLs are never fetched or given invented alt text. Check for duplicate tags on live HTML if another output provider or theme adds them.
- Settings > SparkSprint Image Alt Review provides a paginated thumbnail and native WordPress attachment-alt review card. Edit only explicitly selected images; informative images require meaningful text, and images marked decorative everywhere require empty text. Existing values remain untouched unless selected, stale records reject, and an outside edit invalidates a saved review. This is not an audit of all rendered uses; Elementor/custom blocks may emit different alt text, and shared images can need different alternatives in different contexts. Use [W3C guidance](https://www.w3.org/WAI/tutorials/images/decision-tree/) and verify actual page HTML after publishing.
- Settings includes links to official Google, Bing, OpenAI and W3C references. No ranking guarantee, auto-publishing, remote fetches, crawler-policy changes, or third-party account access is added.

## Version 0.4.0 — Evidence-based SEO benchmarks

Settings > SparkSprint SEO Benchmarks measures up to 100 eligible published, unprotected records per selected post type (pages, posts or products), and reports the sample limit. Choose the content type, then Run and save latest snapshot. The timestamped snapshot is stored as a non-autoloaded option, replacing only the previous benchmark snapshot. Export the same saved evidence as summary CSV or full snapshot JSON. Administrators alone can run, view and export it. Optional focus phrases are manual editorial inputs, not public meta-keyword tags.

Locally measurable checks cover stored title/description and fallback coverage, exact normalized duplicates within the sample, canonical/social image selection, native sitemap/search visibility settings, explicitly owner-confirmed schema configuration, and literal focus phrase coverage. Static saved HTML is inventoried for headings, links, paragraphs and images with missing, empty or populated alt attributes. Empty alt is not automatically wrong; decorative intent and meaningful alternatives require human review. Editorial counts, including approximate sentence length and paragraph length, are advisory and are not ranking scores. Stored content is not rendered HTML: generated archives, Elementor documents, possible shortcodes, unsupported or oversized source, and unavailable DOM parsing are explicitly not measured. No browser, crawler, provider API, link or image fetch is invoked.

The external comparison rows intentionally report **Not Connected**, meaning no verified provider dataset is integrated into this benchmark module (not a conclusion about the user's actual accounts). Rank Math and Yoast have separate proprietary scoring models; Lighthouse lab category scores, PageSpeed/CrUX field measurements, Search Console performance/indexing and Google Ads Quality Score are not simulated by this plugin. No SEO score or ranking probability is inferred from these observations. For field Core Web Vitals the good thresholds are LCP ≤ 2.5 seconds, INP ≤ 200 ms, CLS ≤ 0.1 at the 75th percentile, not a measured result here. Search Console data require a verified property, date range and actual provider data. Google Ads Quality Score is a keyword-level diagnostic, not a business KPI. A site-level checklist cannot guarantee rankings or rich results.

Website Manager integration: admin-only, read-only `SparkSprint_SEO_Benchmarks::report_rows()` returns a header and scalar six-column rows (Category, Check, Status, Evidence, Next action, Reference) for a freshly captured bounded page sample, or an empty array for unauthorized users. No write or remote call occurs. The SEO admin export instead uses the previously saved snapshot. Neither interface changes metadata, publishes anything or performs automatic fixes.

Official references:
- [Rank Math content tests](https://rankmath.com/kb/score-100-in-tests/) and [site analysis](https://rankmath.com/kb/seo-analysis/)
- [Yoast SEO analysis](https://yoast.com/features/seo-analysis/) and [readability customization](https://yoast.com/help/customize-your-yoast-seo-experience/)
- [Google SEO Starter Guide](https://developers.google.com/search/docs/fundamentals/seo-starter-guide), [third-party SEO advice](https://developers.google.com/search/docs/fundamentals/third-party-seo), [structured data policies](https://developers.google.com/search/docs/appearance/structured-data/sd-policies)
- [Lighthouse](https://developer.chrome.com/docs/lighthouse), [PageSpeed Insights lab and field data](https://developers.google.com/speed/docs/insights/v5/about), [Core Web Vitals](https://developers.google.com/search/docs/appearance/core-web-vitals), [thresholds and percentile](https://web.dev/articles/defining-core-web-vitals-thresholds)
- [Search Console performance metrics](https://developers.google.com/search/blog/2022/10/performance-data-deep-dive), [Google Ads Quality Score](https://support.google.com/google-ads/answer/6167118)
- [W3C alternative text decision tree](https://www.w3.org/WAI/tutorials/images/decision-tree/)

Verification: run `python tests/static_checks.py`, `php -l benchmarks.php`, `php tests/benchmarks-fixture.php` and the repository disposable WordPress smoke suite. Verify that benchmark options, form submissions, data scope and export remain restricted to authorized administrators.

## Version 0.4.3 — AI search visibility guidance

The existing SEO settings, WordPress editor checklist, and read-only Elementor Page Settings section explain search discovery separately from training and user-directed fetchers. They link to official ChatGPT, Claude, Perplexity, Google Search/Gemini and Brave documentation and existing Website Audit. No new public metadata, API request, crawl trigger, robots rule, or persisted setting is added. Saved Website Manager sitemap status is shown only to authorized administrators with its timestamp, not claimed as current or proof of indexing; per-page metadata and eligibility remain the existing editorial checks. Brave does not advertise a separate crawler token, and Google-Extended controls non-Search grounding and specified training, not Google Search ranking. Nothing predicts AI citation, crawl, indexing or rank.
