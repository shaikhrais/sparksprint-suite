# SparkSprint Consent Manager — feature parity backlog (research only)

Date: 2026-12-04. Goal: an independent, self-hosted WordPress consent solution with no recurring CMP subscription, using documented WordPress and provider APIs. This is a requirements inventory, not implemented software or certification.

## What the public Cookiebot 4.8.2 source actually does

Reviewed the official GPLv2-or-later WordPress distribution, including its bootstrap, consent API helper, script filtering, settings/account service, declaration shortcode, widgets and administrative tools. The downloadable WordPress adapter does not contain the entire hosted CMP or scanner. It connects a domain/settings identifier and loads the vendor's remote banner and auto-blocker. Its declaration shortcode loads a vendor-generated script, and its account service manages cloud connection and scan metadata. The WordPress part handles settings, integrations, mapping, hooks, language/region selection, and setup/health checks. We will implement our own behavior, use no proprietary service or vendor ID, and will not remove license checks or reuse branded assets.

## Feature inventory (80 requirements)

Priority: P0 = required before replacing existing banner; P1 = useful next release; P2 = advanced or separate project. Feasibility: Local = achievable using our own WordPress code; QA = needs real browser/site validation; External = depends on external provider, certification, licensed data or additional infrastructure.

| ID | Feature | Priority | Feasibility |
|---:|---|---|---|
| 1 | First-visit banner with explicit opt-in worldwide | P0 | Local |
| 2 | Accept all optional categories | P0 | Local |
| 3 | Reject all optional categories equally prominent | P0 | Local |
| 4 | Granular preferences, statistics and marketing controls | P0 | Local |
| 5 | Essential services stay available independently | P0 | Local |
| 6 | Save selected categories | P0 | Local |
| 7 | No preselected optional switches | P0 | Local |
| 8 | Persistent privacy preferences trigger | P0 | Local |
| 9 | Withdraw or change consent at any time | P0 | Local/QA |
| 10 | Re-prompt on expiry or material policy change | P0 | Local |
| 11 | Consent expiration configurable within reviewed limits | P1 | Local |
| 12 | Restore choices after navigation and reload | P0 | Local/QA |
| 13 | Synchronize changes across tabs | P1 | Local/QA |
| 14 | Fail closed when storage or API is unavailable | P0 | Local/QA |
| 15 | Same-origin consent storage with cookie flags | P0 | Local |
| 16 | No tracking identifiers generated solely to measure consent | P0 | Local |
| 17 | Accessibility: labeled controls and keyboard focus | P0 | Local/QA |
| 18 | Screen reader announcements and landmarks | P0 | Local/QA |
| 19 | Mobile responsive layout | P0 | Local/QA |
| 20 | Equal visual treatment for acceptance and rejection | P0 | Local/QA |
| 21 | Bottom/top bar layout | P1 | Local |
| 22 | Centered dialog layout | P1 | Local |
| 23 | Compact floating layout | P1 | Local |
| 24 | Configurable colors and fonts | P1 | Local |
| 25 | Custom brand logo | P1 | Local |
| 26 | Editable banner and category wording | P1 | Local |
| 27 | Preview before publication | P1 | Local |
| 28 | Configurable privacy-policy link | P0 | Local |
| 29 | Local multilingual strings | P1 | Local |
| 30 | Language detection based on site locale and visitor choice | P1 | Local |
| 31 | Right-to-left display | P1 | Local/QA |
| 32 | Region-specific rules with globally safe default | P2 | Local/External |
| 33 | GPC signal honored according to reviewed policy | P1 | Local/QA |
| 34 | Cookie declaration shortcode and Gutenberg block | P0/P1 | Local |
| 35 | Cookie names, domains, provider and purpose inventory | P0 | Local |
| 36 | Cookie category and expiry declaration | P0 | Local |
| 37 | Editable cookie descriptions and service metadata | P1 | Local |
| 38 | Automatic inventory import from WordPress Consent API | P1 | Local/QA |
| 39 | Manual cookie declaration correction workflow | P1 | Local |
| 40 | Unknown/unclassified cookies flagged for review | P0 | Local |
| 41 | Review public routes from existing sitemap | P1 | Local/QA |
| 42 | Browser-based observation of owned-site public pages | P1 | Local/QA |
| 43 | Compare fresh, denied, accepted and withdrawn states | P0 | QA |
| 44 | Inventory scripts, iframe, image/pixel and storage providers | P1 | Local/QA |
| 45 | Scheduled rescan of approved public routes | P2 | Local/External |
| 46 | On-demand rescan / changed dependency detection | P1 | Local/QA |
| 47 | Historical scan reports and changes | P1 | Local |
| 48 | Categorization using reviewed local rules | P1 | Local |
| 49 | Proprietary global cookie database parity | P2 | External |
| 50 | Manual tag classification/allowlist | P0 | Local |
| 51 | Explicit consent gating of known optional trackers | P0 | Local/QA |
| 52 | Respect consent on supported WordPress-enqueued scripts | P0 | Local/QA |
| 53 | Consent-gated embeds with explanatory placeholder | P1 | Local/QA |
| 54 | Consent-gated external media/scripts on reviewed routes | P0 | Local/QA |
| 55 | Optional provider loads only after relevant affirmative choice | P0 | QA |
| 56 | No optional provider requests after withdrawal on new document | P0 | QA |
| 57 | Stop future optional event dispatch after withdrawal | P0 | QA |
| 58 | Clear known first-party optional cookies where appropriate | P1 | Local/QA |
| 59 | Preserve login, security, WooCommerce cart and forms | P0 | QA |
| 60 | WP Consent API registration and category mapping | P0 | Local/QA |
| 61 | Google Basic Consent Mode v2 documented integration | P0 | Local/QA |
| 62 | Site Kit-compatible consent mapping, one owner per tag | P0 | QA |
| 63 | GTM consent settings and tag-level trigger verification | P0 | Local/QA |
| 64 | GA4 analytics category and successful Lead event gate | P0 | QA |
| 65 | Meta marketing category and verified Lead event | P0 | QA |
| 66 | Clarity consent and explicit public-only route exclusion | P1 | QA |
| 67 | WooCommerce consent compatibility | P0 | QA |
| 68 | Prevent optional collection on private, account, admin and checkout routes | P0 | QA |
| 69 | Microsoft and Amazon provider consent adapters | P2 | QA |
| 70 | Local consent receipt with policy version, choices and timestamp | P0 | Local |
| 71 | Privacy-minimized administrator consent history | P1 | Local/QA |
| 72 | Time-limited record retention and automatic pruning | P1 | Local |
| 73 | Administrator CSV export with safe fields | P1 | Local |
| 74 | Aggregate acceptance/rejection/category dashboard | P1 | Local |
| 75 | Consent configuration health checklist | P0 | Local/QA |
| 76 | Cache/CDN and optimization compatibility verification | P0 | QA |
| 77 | Multisite and separate website configuration | P2 | Local/QA |
| 78 | Cross-domain consent sharing without third-party tracking | P2 | External/QA |
| 79 | IAB TCF support / Google CMP certification claims | P2 | External; no claim until independently approved |
| 80 | Support, setup documentation, rollback and audit evidence | P0 | Local |

## Recommended implementation architecture

1. Consent engine and accessible first-party UI; documented WP Consent API. Use one consent owner. Do not let two banners write state.
2. Cookie/service registry with local declaration, known-provider classification and administrator review. Browser observations supplement, not replace, evidence.
3. Explicit tracker gating. Site Kit reporting may remain connected, but strict Basic Consent Mode requires optional tag loaders to be blocked before opt-in. Select one documented integration. Do not rely on removing already-loaded tags or declaring denied consent alone. No provider secret or automatic personal-data matching.
4. Local consent proof and reporting with limited retention; server records must be bounded and avoid unnecessary personal information.
5. Separate integration tests for desktop and mobile. Test initial visit, reject, categories, accept, reload, withdrawal, missing/expired consent, caching, private routes, successful and failed submissions, duplicate prevention and real provider receipts. Keep ads off until verified.
6. Rollback to the existing banner if the new candidate fails. Use a verified backup; no broad plugin deletions.

## References reviewed

- [Official public Cookiebot WordPress plugin and source links](https://wordpress.org/plugins/cookiebot/)
- [Cookiebot plan and feature comparison](https://www.cookiebot.com/en/pricing/)
- [Cookiebot automatic blocking architecture](https://support.cookiebot.com/hc/en-us/articles/360009074960-Automatic-cookie-blocking)
- [Cookiebot free plan constraints](https://support.cookiebot.com/hc/en-us/articles/360003807613-How-can-I-get-a-Free-subscription)
- [WordPress Consent API documentation](https://wordpress.org/plugins/wp-consent-api/)
- [Google's Basic Consent Mode documentation](https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic)
- [Site Kit consent mode](https://sitekit.withgoogle.com/documentation/features/consent-mode/)
- [Microsoft Clarity page exclusion guidance](https://learn.microsoft.com/en-us/clarity/faq)

No paid plan, user account registration, website changes or ad activation are part of this research deliverable.
