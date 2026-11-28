# SparkSprint WordPress framework audit and remediation rules

## Non-negotiable implementation rules
- Extend with a separately versioned plugin using WordPress hooks and APIs; never edit or replace WordPress core or vendor theme/plugin files.
- Use capability checks for every admin action, a context-specific nonce and POST for changes. A nonce does not substitute for authorization. Validate IDs, paths and input, sanitize values and escape at output.
- Preserve existing settings and manually saved metadata. Prefer the native APIs (options, metadata, URL and sitemap functions). Avoid competing metadata providers.
- Run PHP and JavaScript checks, WordPress runtime integration tests, and before/after live rendered checks. Do not infer production deployment from a passing build. Do not apply security or account changes automatically.

## Evidence and audit classifications
| Rule | Expected evidence | Repair policy |
| --- | --- | --- |
| Public HTTP response | Intended public page returns HTTP 200; known protected routes intentionally excluded | Diagnose redirects and errors; do not publish private pages or follow unknown targets |
| Search title | Exactly one meaningful document title | Fix explicit page metadata after review; prefer native title filter |
| Description | One accurate unique description or reviewed excerpt | Fix using existing editorial content; no invented claims |
| Canonical | One intended canonical on indexable public content; singular via native canonical filter; known unfiltered public archives may supply a canonical where core does not | Review alternate and paginated targets; never blindly replace an intentional canonical |
| Sitemap | Native sitemap endpoint discoverable; only intended eligible public records; author pages conditional | Use WP sitemap filters; exclude only explicitly reviewed records |
| Viewport | Appropriate responsive viewport | Review theme rather than duplicating a tag |
| Social preview | Appropriate title, description and real image, with ownership verified | Add missing approved images only, avoid duplicate provider output |
| Heading structure | Meaningful heading order and descriptive headings, with principal title clearly distinguished | Review content; for SparkSprint use one H1 per public business page by convention, but do not label multiple H1 as a universal WordPress/WCAG failure |
| Language | HTML lang reflects content language | Review WordPress language and theme |
| Alt and link accessibility | Text alternatives appropriate to context, accessible names for meaningful controls; decorative images may intentionally be empty | Review rendered use, do not auto-populate from filenames or arbitrary marketing keywords |
| Structured data | Valid JSON-LD when warranted for content type | Do not invent entities, reviews, telephone, or other properties; absence is not a universal error |
| Speed | Measured response time; field and lab performance separately | Report measurement and method; do not call server fetch timing Lighthouse or Core Web Vitals |
| Tracking | Consent-aware runtime event delivery and provider logs | Initial HTML tag detection is a diagnostic, not proof of runtime delivery |
| Browser/security readiness | Native Site Health and authorized provider console evidence | Report Not Connected if unverified; no automated external account changes |

## Score semantics
Keep the existing eight-field metadata checklist as an explicitly local SparkSprint score so historical comparisons remain meaningful. It is not WordPress certification, full WCAG compliance, Lighthouse, indexing, Google ranking, or evidence of AI citation. Report warning categories separately. A completed audit may still have genuine unresolved warnings.

## Primary references
- [WordPress Plugin Handbook](https://developer.wordpress.org/plugins/intro/)
- [WordPress Security APIs](https://developer.wordpress.org/apis/security/)
- [WordPress Nonces](https://developer.wordpress.org/apis/security/nonces/)
- [WordPress PHP Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/)
- [WordPress Accessibility Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/accessibility/)
- [WordPress canonical API](https://developer.wordpress.org/reference/functions/wp_get_canonical_url/)
- [WordPress sitemap API](https://developer.wordpress.org/reference/functions/get_sitemap_url/)
