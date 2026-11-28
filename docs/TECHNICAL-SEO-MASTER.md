# SparkSprint.ca full technical SEO plan

Baseline 2026-11-28 (public sitemap crawl, not Lighthouse): 21/21 HTTP 200; 18 indexable; 76/144 (52.8%) eight-field metadata checklist. 0/18 descriptions and social preview descriptions/images; 17/18 canonicals and OG titles; 6/18 single H1; 18/18 title/viewport. 102/158 image instances with blank/missing alt among indexable pages (decorative images can intentionally have empty alt). Median TTFB 2.91 seconds, median HTML request 3.40 seconds. Store raw baseline in live-seo-baseline-2026-11-28.json.

## Ownership and routes
SEO plugin writes approved metadata only. Website Manager reads same-origin public published pages in resumable two-page batches and reports baseline, progress, per-page results, source and timestamp; no remote target input or live edits as part of the audit. Visitor tracking and Search Console remain separate provider connections. Owner approval is required for publishing major changes; canonical/redirect/noindex changes require page-by-page review. Keep original public theme.

## Page inventory and intended action
- Home, About, Services, Contact, Social Media, SEO, PPC, Web Design, Content Marketing, Graphic Design, Marketing Research: distinct title, accurate unique description, relevant public social image, one meaningful primary heading, internal links and prominent free audit/consult CTA.
- Strategy and Strategy-2: determine authoritative page from intent, content, existing links and Search Console performance. Review before permanent redirect; do not redirect blindly.
- Clients: replace unsupported testimonials/names/metrics with actual portfolio evidence or use honest descriptions. Confirm content before metadata.
- Sample Page: review removal/noindex and sitemap exclusion; avoid deleting without permission.
- Shop: verify catalogue and ordering path, metadata/archive canonical. Cart, checkout, account: preserve noindex; exclude from indexable scoring and sitemap where appropriate.
- Privacy and Terms: accurate metadata; verify placeholders, applicable jurisdiction, and tracking disclosure; owner/professional review.
- All industry landing pages and audit/consultation drafts: metadata, primary CTA and consent-aware forms, index only after approved publication. Separate genuine case studies from client claims.

## Technical checks
- HTTPS and preferred domain consistency, redirect chain, HTTP 200 public pages, 404 behavior, no crucial broken internal links. Use verified native canonical and avoid duplicate tags.
- Robots.txt: allow public content; avoid blocking necessary resources; preserve admin exclusions. Sitemap index plus child maps, only canonical eligible URLs, submit to Search Console; verify discovered/indexed separately.
- Unique searchable title and description, useful headings, HTML language/viewport, image alt review, Open Graph and Twitter card metadata. Thumb/image selection must use authorized images, no fabricated claims.
- Structured data: valid JSON-LD, organization/local business only with owner-verified identity/address; use relevant service/breadcrumb/product schema when applicable, never fake reviews or ratings. Rich Results Test and schema validation before publication.
- Mobile/desktop lab PageSpeed, LCP/INP/CLS from available field data. Server fetch time is not full browser or field metric. Optimize measured bottlenecks (responsive image sizing/WebP or AVIF where appropriate, fonts, caching, critical resources, JS/CSS and third-party overhead) without damaging forms/navigation.
- Tracking: one verified GTM container and GA4 property, consent before nonessential tracking, Clarity and Meta events where enabled, no duplicate tags, private portal excluded from marketing capture, test audit submit/booking/contact conversion and deduplication; validate accepted/rejected consent and real-time event delivery.
- Search Console: verify property/owner account, submitted sitemap, coverage, URL inspection, clicks/impressions/queries; do not equate sitemap inclusion with indexation.
- Report: checks passed/eligible, per-page title/description/canonical/viewport/OG title/description/image/H1, timing medians, distinct issues, unavailable checks excluded from denominator, audit time and action backlog. Separate real Google field/lab metrics from internal checklist scores. Compare before/after exact URL list and timestamps.

## Release gates
1. No changes on activation; only explicit metadata saves.
2. Review actual public content (unverified testimonials, FAQ placeholders, duplicate strategy, template text) and brand images before changes.
3. Test SEO plugin and Website Manager with fixture HTML, duplicate/missing fields, schema validation, permission boundaries, URL scope and unchanged noindex/consent.
4. Verify staging and actual public HTML after approved publication; rerun audit and compare baseline. Record real Google indexing/analytics status separately.

## Sitemap and AI discovery
Use one canonical native XML index at https://sparksprint.ca/wp-sitemap.xml; current robots.txt advertises it. Keep page/post/product/category maps only when publicly useful; review author archives, and opt in to remove known transaction/account/password-protected pages from the native page sitemap. Add a human-readable Sitemap page using the public directory shortcode. Do not indiscriminately generate news/video/image maps without corresponding substantive content or duplicate XML index paths. Document discovery separately from actual indexing: Google Search Console, Bing Webmaster Tools, current public robots rules. The existing robots file uses User-agent: * and does not disallow OAI-SearchBot for ordinary public routes; verify CDN access by legitimate logs. Do not weaken firewall or permit private routes or alter GPTBot training preferences. ChatGPT Search does not require a separate special sitemap.
Sources:
- https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap
- https://developer.wordpress.org/reference/hooks/wp_sitemaps_posts_query_args/
- https://developer.wordpress.org/reference/hooks/wp_sitemaps_add_provider/
- https://help.openai.com/en/articles/12627856-publishers-and-developers-faq

## Performance baseline
The homepage contained 25 external-script references, 39 stylesheet links, 20 inline scripts, 17 image elements (1 marked lazy; 10 without both width and height), and 180 KiB uncompressed HTML. One later compressed HTML request returned HTTP 200, 49,433 transferred bytes, 10.35s TTFB and 10.69s total; the sample was substantially slower than the initial median. This is evidence of variability, not proof of a hosting defect. Brotli compression was observed; no cache HIT evidence in the returned public headers. Google PageSpeed API gave HTTP 429 quota errors on both requested strategies, so no Lighthouse or CWV scores available. Slowest original HTML fetches: Graphic Design 4.72s, Strategy 4.71s, Web Design 4.60s, Home 4.59s. Prioritize cache review, measured asset optimization, appropriate image dimensions and below-fold lazy loading; retest actual browser. No active site changes made.
