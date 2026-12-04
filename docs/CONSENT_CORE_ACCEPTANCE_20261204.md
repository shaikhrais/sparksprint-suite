# SparkSprint core cookie acceptance evidence — 2026-12-04 19:48 UTC
Scope: 34 core contracts C01–C19, C28–C29, C40–C52. The 18 other provider contracts remain deferred by owner instruction. This is a functional evidence register, **not** a strict 34/34 production acceptance certificate.

Deployed: 0.1.9, exact candidate `fa7560f79b2e101ebccbf3dc0dbe712deacb80e4`, installable ZIP SHA256 `d29cb4b0e628890118784898f58dfb152913d04ddfdbb64b277022fd15bebeb5`. Version verified on public Cookie Policy and anonymous smoke. No provider settings or advertising changed. Previous 0.1.8 ZIP retained for plugin-only rollback, no repeated full backup for CSS-only change.

Evidence keys:
- **LIVE**: observed on actual site, cumulative across recent releases (specific date/version indicated, not all re-executed on 0.1.9).
- **CONTROLLED**: exact deployed candidate in test/CI or reviewed release procedure; not a production stress, failure or identity test.
- **MIXED**: live and controlled evidence combined; residual live limitations stated.
- **PARTIAL**: required evidence not established.

| ID | Requirement | Result / phase | Evidence |
|---|---|---|---|
| C01 | Fresh state denies optional tracking | LIVE | 0.1.9 anonymous [run 8](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47411433707), no recognized optional cookies or requests. |
| C02 | Reject stores explicit deny | LIVE | 0.1.7 live reload [scope log](CONSENT_COOKIE_SCOPE.md), 0.1.9 anonymous withdrawal. |
| C03 | Accept stores explicit categories | LIVE | 0.1.7 signed-in non-tracking Cookie Policy, all three flags persisted after reload; provider delivery deferred. |
| C04 | Statistics-only flags | LIVE | 0.1.7 signed-in non-tracking route persisted false/true/false. |
| C05 | Marketing-only excludes analytics | LIVE | 0.1.9 anonymous approved audit route: flags false/false/true, no GA cookies or requests. |
| C06 | Preferences-only excludes tracking | LIVE | 0.1.9 anonymous Cookie Policy and independent smoke. |
| C07 | Reload retains choices | LIVE | 0.1.7 live all five category vectors restored; 0.1.8 preference-only retest. |
| C08 | Reopen/change without login | LIVE | 0.1.9 anonymous preference and withdrawal smoke. |
| C09 | Expired state fails closed | CONTROLLED | Exact [Chromium CI 16](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47406399877), no malformed-state injection on live site. |
| C10 | Wrong policy prompts again | CONTROLLED | Same exact Chromium and unit suites. |
| C11 | Malformed state fails closed | CONTROLLED | Same exact Chromium/PHP schema fixtures. |
| C12 | Unavailable storage denies and explains | CONTROLLED | Exact Chromium emulated blocked browser storage and unit tests. |
| C13 | GPC denies marketing | LIVE | 0.1.9 [native Firefox run 7](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47410244779), native browser property/header and denied flags. |
| C14 | Host-only Secure Lax path and expiry | LIVE | 0.1.8 expiry correction verified; 0.1.9 anonymous browser metadata pass. |
| C15 | Receipt retention and capacity | CONTROLLED | Exact [integration CI 368](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47406400081) includes database and retention fixtures, live admin configured logging. |
| C16 | Receipt records/CSV minimized | CONTROLLED | Exact disposable WordPress schema and synthetic CSV verification, no real receipt export. |
| C17 | Authorized-only records/export | CONTROLLED | Exact disposable WordPress role checks; no production unauthorized probing. |
| C18 | Receipt failure cannot grant tracking | LIVE | 0.1.9 [bounded receipt-outage run 1](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47416944269): HTTP200, native browser offline while saving, no optional grant or known tracking; local error explanation. |
| C19 | One banner and competing guard | LIVE | Current route one root; exact fixture repeated footer and competing owner guard. |
| C28 | Preserve essential state | CONTROLLED | Seeded login/cart/form cookie preservation; actual admin session remained available, no real customer transaction/submission. |
| C29 | Known optional cookies absent before/reject | LIVE | 0.1.9 anonymous Cookie Policy and audit route smoke; wider unknown inventory separate. |
| C40 | Validated server-side optional consent | MIXED | Public response metadata on tested routes had no optional Set-Cookie. [Integration CI 404](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47421060288): actual loopback disposable WordPress HTTP with official WP Consent API; fresh/reject/expired none, statistics-only and marketing-only each emitted only matching synthetic optional cookie with Secure/HttpOnly/Lax/Path attributes. No production provider positive control. |
| C41 | Bounded public-only static inventory | LIVE | 0.1.7 scanner five owned routes HTTP200, safe metadata classification; prior complete static scan. |
| C42 | Anonymous browser metadata inventory | MIXED | [Bounded inventory run 3](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47420376506) HTTP200/PASS: fresh five WP Consent API cookies and six after reject incl local choice, scope, expiry, flags only; exact candidate unknown-name classification fixture. Public scanner excludes protected/cart/checkout by design; conditional inventory separate C44. |
| C43 | Scanner never records values/identity | LIVE | 0.1.7 scan output metadata only + exact candidate inspection/fixtures. |
| C44 | Current published declaration and withdrawal | LIVE | [Cookie Policy](https://sparksprint.ca/cookie-policy/) verified 17 rows: original ten retained plus seven owner-approved vendor-documented conditional WordPress/WooCommerce families, clearly not independently observed; withdrawal instructions preserved. |
| C45 | Equal accept/reject prominence | LIVE | 0.1.7 live dimensions/colors; 0.1.9 screenshots and exact four-layout fixture. |
| C46 | Keyboard and visible focus | LIVE | 0.1.7 live full keyboard traversal/focus return; exact four-layout fixture. |
| C47 | Mobile wrap/scroll/no overlap | LIVE | 0.1.9 [run 4](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47406774826) eight cases, four screenshots manually reviewed. |
| C48 | Contrast, reduced motion and zoom/reflow | MIXED | 0.1.9 [run 6](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47409791037), contrast/motion/320px reflow, exact 200% text fixture; actual 200% browser zoom production not claimed. |
| C49 | Cold cache serves current banner/tag | LIVE | 0.1.9 [bounded cold-cache run 2](https://github.com/shaikhrais/sparksprint-suite/actions/runs/47418609670): three independent anonymous public pages HTTP200, exactly one current asset and root each; no recognized tracking. Cache status headers absent; actual warm cache lifecycle not established. |
| C50 | Safe rollback, login/forms/defaults | CONTROLLED | Exact disposable rollback rehearsal plus reviewed previous-ZIP procedure; not intentionally rolled back live. |
| C51 | Build and source hygiene | CONTROLLED | Exact CI integration/package success; scoped five-file runtime source secret-pattern scan (not repository-wide history). |
| C52 | Separate cookie/request/receipt evidence | MIXED | This register and dated independent evidence runs separate cookie storage and request observations from consent receipts and provider measurement; independent fixtures continue on individual failures, live testing stops on rate limits. No full strict 52 or 34 gate claimed. |

## Evidence separation (current live smoke, 0.1.9)
- **Cookie creation/storage:** browser-observed first-party cookie names, scope, expiry, Secure/SameSite attributes and test-choice flags. Raw cookie values/receipt identifiers are not emitted.
- **Network requests:** known resource hosts/classification, observed on ordinary anonymous public routes. Zero external resource hosts in Cookie Policy run; marketing-only approved audit route no known Analytics requests. These are not guarantees for every route.
- **Local consent receipts:** administrative aggregate totals rose during prior normal tests; exact controlled MariaDB/CSV/roles passed. This is not visitor identity or provider measurement evidence.
- **Provider measurement receipts:** explicitly deferred; no GA4/Meta/Ads ingestion or account setting test was performed in this core phase. No ads enabled.
- **Failure handling:** controlled individual cases run independently; live site returned HTTP 429 in run 8 on 2026-12-04 19:45 UTC. Further live requests stopped for cooldown. Missing evidence stays partial, never marked pass.

Summary: 20 LIVE (cumulative), 10 CONTROLLED, 4 MIXED = **34/34 functional evidence-qualified**; 0 PARTIAL. The strict current-artifact, all-live production gate is not certified; provider integration remains separate. This differs from the strict release gate, which requires every production evidence row bound to the current deployed artifact.

20:18 UTC update: cooldown completed and one bounded receipt-outage test returned HTTP200/PASS, no tracking. Further scenarios remain separate; do not trigger automatic live runs on code edits.

20:27 UTC update: cold-cache bounded scenario succeeded for home, privacy-policy and about routes; no recognized optional tracking, no response Set-Cookie names, and no cache status headers returned. Scope is cold visitor observation, not proof of every cache variant.

20:38 UTC: bounded public inventory run 3 passed, no optional tracking or server Set-Cookie headers observed; negative evidence only for C40. Conditional declaration additions approved by owner and pending publication.

20:39 UTC: owner-approved conditional declaration saved through normal WordPress inventory UI and public Cookie Policy reload confirmed all 17 rows, one consent banner, current 0.1.9. Seven additions explicitly vendor documented/not independently observed. No provider settings changed.

20:43 UTC final functional result: CI 404 both standalone and WordPress integration succeeded. Actual loopback HTTP positive/negative controls passed all five C40 cases; no provider or production traffic. Production v0.1.9 remains verified with the 17-row public declaration. The 34 core contracts are evidence-qualified using their specified live/controlled/mixed evidence types, not a claim that all 34 were independently rerun on current live production or a compliance certificate. Deferred 18 provider integration contracts remain unchanged.
