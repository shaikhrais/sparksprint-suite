# SparkSprint Website Manager 0.1.0
Admin-only Tools > SS Website Manager. Start a published-page audit, scan next two pages per batch or run all remaining pages in a sequential browser-controlled loop; pause or reload to resume, and see progress and findings. Checks HTTP status, bounded server fetch duration, HTML size, title/description, H1, canonical, noindex, viewport, language, alt attribute, Open Graph, JSON-LD and static Google tag IDs. Excludes password-protected, account/cart/checkout/portal routes. Checks standard sitemap endpoints and robots.txt independently. No external or arbitrary URL crawling, no automatic SEO edits or tracking.
Actual Google indexing, rendered tag delivery, consent, conversion counts and Lighthouse/Core Web Vitals remain separate verifications. HTML may be truncated at 1 MB; audit cap 1000 pages. Results are not a guarantee of SEO ranking or site health. Sitemap index counts child maps, not indexed pages.

## Version 0.2.0
Adds eight-field index-eligible metadata checklist, Open Graph description/image, blank alt review, JSON-LD syntax findings, duplicate title/description groups, median fetch duration and audit timestamp. Old results must be rerun for scores. No change to published pages.

## Version 0.2.1
Dedicated performance report with same-origin audit timing, raw HTML resource references, lazy/dimension review, and prioritized optimization backlog. Accessible in Tools and the SparkSprint admin workspace when paired with the portal update.
