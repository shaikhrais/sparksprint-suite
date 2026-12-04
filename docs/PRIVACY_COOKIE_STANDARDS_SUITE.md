# SparkSprint Privacy & Cookie Standards Suite
Version 1.0 • 2026-12-04 • owner: Spark Sprint Media Inc.
Status: engineering requirements and acceptance criteria, **not a legal certification**. A failed gate blocks the corresponding optional provider. No paid CMP required. Independent self-hosted WordPress implementation, no proprietary CMP code or remote consent service.

## 1. Cookie model
Cookies are name/value records maintained by the browser. A web server may issue Set-Cookie; permitted JavaScript may create cookies using document.cookie. A browser sends matching cookies on subsequent requests. Cookie scope is determined by name, domain and path; expiry, Secure, HttpOnly and SameSite govern lifetime and access. HttpOnly cookies cannot be read or deleted by frontend JavaScript. Third-party-domain cookies cannot be managed directly by our first-party code. Cookies are distinct from localStorage, tag requests, web pixels and fingerprinting. A third-party request may occur even when no tracking cookie exists. The previous 6 failures measured a Google loader request, not proof of a tracking cookie or personal data transmission.

Use RFC 6265 and browser cookie rules. For consent state use host-only first-party storage, HTTPS Secure, Path=/, SameSite=Lax, explicit Max-Age with consistent policy version, boolean category/service decisions, no account identity. Never use consent state as authentication. Authentication, session and cart cookies are outside optional cleanup. Expire a named optional cookie only for its verified domain/path; don't use Clear-Site-Data for optional withdrawal because it may destroy essential state. No automatic deletion of unknown cookies.

## 2. Architecture
1. WordPress CMP owns choice, category/service registry, first-party policy and receipt. Necessary always available; preferences, statistics, marketing deny by default. Unknown services disabled pending classification.
2. WP Consent API bridges only cooperating plugins; does not intercept arbitrary JavaScript or PHP cookies. Each registered provider must implement its own gate. Server-side consumers must reject malformed, expired, wrong-policy state, even if a cached page has stale scripts.
3. Provider adapters are separate, opt-in and disabled by default. Basic Google consent: no tag, preload, tracking iframe or measurement before statistics consent. After consent, initialize defaults/updates in documented order (analytics_storage, ad_storage, ad_user_data, ad_personalization), then load the one approved tag. Ads signals denied unless separately approved. On withdrawal disable provider immediately, prevent new optional initialization, expire known local optional cookies and verify future documents. Requests already in flight cannot be unsent. Never treat DOM removal as network prevention.
4. Site Kit remains a reporting connection, not a competing tag owner. GTM, Meta and Clarity require independent configuration, route, data minimization and consent tests. Do not claim they work while disabled. No CRM/admin/private account/checkout analytics unless an explicitly reviewed legitimate purpose requires it.
5. Scanner is read-only and local: public same-origin HTTP inventory plus independent anonymous browser execution reporting cookie **names, scopes, attributes and counts**, not values. No private pages, real leads, credentials or production customer data. Static source detection is not browser execution. Store review status and provenance.
6. Public pages: Privacy Policy, Cookie Policy/declaration and permanent Privacy Preferences control. Categories and purpose, provider, first/third party, domain/path, lifetime, optional/essential, and how to withdraw.
7. Consent receipts are bounded and local, containing pseudonymous receipt ID, timestamp, policy, selected flags and action only. Retention and CSV/export for authorized admin. No IP, UA, form values or identity. Receipts are declarations rather than identity or legal proof.
8. Cache: no optional tracker markup in generic cached HTML. Validate client consent before loading. Purge old cached HTML after changes and verify anonymous views.
9. Accessibility: readable and equal accept/reject choices, keyboard access, visible non-obscured focus, labels, usable narrow viewport, contrast and reduced-motion; no dark patterns. No blanket claim of WCAG conformance before manual and automated testing.
10. Release process: backup, explicit native tag ownership review, synthetics, PHP lint, WordPress activation, public anonymous browser tests, provider diagnostics, rollback recipe. Never run two banners. Preserve essential website operations.

## 3. Acceptance suite (every applicable row must pass)
Legend: **P** demonstrated by evidence, **PARTIAL** some evidence only, **TBD** not yet verified, **OFF** intentionally disabled, **FAIL** confirmed defect or unresolved live observation. Baseline is local 0.1.3; signed-in UI is separate from anonymous network evidence. Update status only with run URL or reproducible evidence.

|ID|Acceptance test|Evidence expected|Initial status|
|---|---|---|---|
| C01 | Fresh browser defaults all optional categories denied | cookie/JS state, no provider traffic | PARTIAL |
| C02 | Reject all stores explicit deny | cookie and UI | P local UI |
| C03 | Accept all stores explicit categories | cookie and UI | PARTIAL |
| C04 | Statistics-only grants statistics, denies marketing | UI cookie flags | P local UI |
| C05 | Marketing-only excludes analytics | UI & network | PARTIAL |
| C06 | Preference-only excludes statistics/marketing | UI & network | TBD |
| C07 | Reload retains every choice | independent browser | P local UI |
| C08 | Reopen and change permission without login | keyboard and pointer | P local UI |
| C09 | Expired state fails closed | unit and anonymous browser | PARTIAL |
| C10 | Wrong policy version prompts anew | unit and anonymous browser | PARTIAL |
| C11 | Malformed, truncated, invalid category, future timestamp fail closed | unit and browser | PARTIAL |
| C12 | Storage unavailable denies trackers and explains failure | unit and browser | PARTIAL |
| C13 | GPC honors marketing denial | unit and supported browser | PARTIAL |
| C14 | Consent cookie host-only, Secure, SameSite, Path=/, expiry | browser cookie metadata | TBD |
| C15 | Receipt log respects retention and capacity | database fixtures and admin | PARTIAL |
| C16 | Receipt records/CSV do not contain identity or cookie values | schema and export | PARTIAL |
| C17 | Unauthorized user cannot read receipts/export | WordPress roles | TBD |
| C18 | Consent receipt failure cannot grant tracking | unit and live | PARTIAL |
| C19 | One active banner; competing CMP guard | plugin status and HTML | P |
| C20 | All optional provider tags absent from fresh HTML | anonymous network & raw HTML | PARTIAL |
| C21 | No Google network before choice | desktop/mobile | PARTIAL |
| C22 | No Google network after reject | desktop/mobile | PARTIAL |
| C23 | GA4 stats-only one loader, one expected measurement | desktop/mobile; stream ID/event name | PARTIAL |
| C24 | Marketing-only never loads GA4 | desktop/mobile | PARTIAL |
| C25 | Accept all loads one GA4 tag and actual expected event | desktop/mobile | FAIL mobile run observed no event within window |
| C26 | Withdrawal disables GA4 in current document; no new optional requests after completed transition | record request initiation phase & subsequent documents | FAIL mobile transition contained measurement request; origin timing unresolved |
| C27 | Known GA4 local cookies deleted using exact domain/path after withdrawal | cookie metadata only | TBD |
| C28 | Necessary login/cart/CF7 state preserved after withdrawal | synthetic operations | TBD |
| C29 | No optional cookie before choice or after reject | browser cookie metadata | TBD |
| C30 | GA4 cookie identity and expiration match documented configuration | browser metadata | TBD |
| C31 | Google signals/ad_personalization/ad_user_data/ad_storage denied in GA-only mode | Tag Assistant | TBD |
| C32 | GA4 expected stream and sanitized page location/referrer | network metadata / DebugView with synthetic values | TBD |
| C33 | No private account/admin/checkout or search tracking | public-safe routes and provider network | TBD |
| C34 | No duplicate GA4 page_view across key public routes | 4 routes × desktop/mobile | TBD after cutover |
| C35 | Meta not loaded without advertising consent | browser network | OFF |
| C36 | Meta Lead receipt only after verified qualifying submission + consent | synthetic test fixture | OFF |
| C37 | Clarity no private route capture and no pre-consent requests | browser network | OFF |
| C38 | GTM consent initialization precedes every tag; no bypass | GTM preview and network | OFF |
| C39 | Third-party embedded resources follow registered consent category | browser QA | TBD |
| C40 | Server-side optional cookies only after validated consent | Set-Cookie response metadata | TBD |
| C41 | Public inventory scanner visits owned public routes only | route audit & static scan | PARTIAL (28/28 HTTP 200) |
| C42 | JavaScript browser inventory captures actual cookie scopes/expiry and unknowns | anonymous test cases | TBD |
| C43 | No scanner transmits cookie values or visitor identity | inspection and tests | PARTIAL |
| C44 | Verified Cookie Policy lists current services, cookies and how to withdraw | published page review | TBD |
| C45 | Accept/reject same prominence and equally easy | visual review | TBD |
| C46 | Keyboard accessible and visible focus | keyboard/manual | TBD |
| C47 | Mobile viewport, wrapping, scroll and no overlap | desktop/mobile screenshots | TBD |
| C48 | Text/control contrast, zoom and reduced motion | WCAG-oriented accessibility test | TBD |
| C49 | Live cache does not serve old overlapping banner/tag | cold navigation multiple public routes | PARTIAL |
| C50 | Rollback preserves WordPress login, forms and consent defaults | reviewed documented procedure | PARTIAL |
| C51 | All versioned code builds on main, no secrets | CI + source review | P CI 296 |
| C52 | Audit output separates cookie creation, requests, measurement receipts; tests don't stop at first failure | per-state data with timestamp/phase | PARTIAL |

## 4. Evidence and corrective order
- Previous CookieYes baseline [run 4](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47374869929): desktop four failed denied states, mobile two; Google tag loader request before valid analytics choice. This was not evidence of GA cookies being set or consented conversion delivery.
- Current local v0.1.3 [run 5](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47376541607): mobile fresh/reject/analytics-only/marketing-only succeeded, accept-all did not observe measurement within its time window, withdrawal saw a measurement request. Distinguish old-document delayed events from new-document requests before asserting causality. Desktop result pending at document creation.
- First correct QA timing and separate transition phase from new-page state; require provider measurement within a meaningful bounded window. Do not silently drop transition data. Then implement selective GA cookie cleanup, audited metadata, service controls, accessibility and provider-specific integrations. If uncertain, keep optional provider off. Do not start ads.

## 5. Official sources
- IETF RFC 6265: https://datatracker.ietf.org/doc/html/rfc6265
- Browser HTTP cookie documentation: https://developer.mozilla.org/en-US/docs/Web/HTTP/Guides/Cookies and https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Set-Cookie
- WP Consent API: https://wordpress.org/plugins/wp-consent-api/
- Google Basic Consent Mode: https://developers.google.com/tag-platform/security/guides/consent?consentmode=basic
- Google cookie configuration: https://developers.google.com/tag-platform/security/guides/customize-cookies
- Google privacy controls: https://developers.google.com/tag-platform/security/guides/privacy
- Google Tag Assistant: https://developers.google.com/tag-platform/security/guides/consent-debugging
- Site Kit placed code: https://sitekit.withgoogle.com/documentation/advanced/manage-site-kit-placed-code/
- Canadian privacy regulator, meaningful consent: https://www.priv.gc.ca/en/privacy-topics/privacy-for-businesses/appropriate-handling-of-personal-information/collecting-personal-information-and-consent/consent/gl_omc_201805/
- W3C WCAG 2.2: https://www.w3.org/TR/WCAG22/
