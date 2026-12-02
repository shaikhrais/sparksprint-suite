# SparkSprint native back-end module menu

An administrator-only presentation layer in the existing Portal plugin. Native wp-admin sidebar shows **SparkSprint** → **All modules** and seven grouped sections (Growth & sales, Clients & delivery, Finance & team, Marketing & creative, Communications, Website/SEO/analytics, Reports & system) when the corresponding modules are actually registered and permitted.

Entry: `/wp-admin/admin.php?page=sparksprint-backend`. Links open the existing native WordPress page, not a proxy, iframe, duplicate callback or alternate settings form. Canonical Tools/Settings URLs, nested custom post type pages and supported native create/list destinations preserve the original WordPress capability. No plugin handler, hook suffix, action, form nonce, permission, registered submenu, role, data record, external service, WordPress recovery screen or third-party page is changed.

Only the explicit allowlist of existing first-party top-level entries is eligible for menu-UI removal after every registered nested destination has a directory link. An unknown/unauthorized child keeps its original parent visible rather than losing access. Disabled or unregistered modules aren't fabricated; unrelated labels and arbitrary slug prefixes don't qualify. Native Tools and Settings and unrelated child entries stay intact. No consolidation is applied to staff or customers; existing role/portal permissions and direct routes remain unchanged. The directory routes require native Administrator role plus manage_options (or authorized multisite super admin). Deactivating Portal restores the original menu presentation.

Integrate once in Portal boot:
```php
require_once __DIR__.'/backend-menu.php';
SparkSprint_Backend_Menu::boot();
```

## Verification

- `python3 plugins/sparksprint-portal/tests/backend-menu-static.py`: source checks.
- `php -l plugins/sparksprint-portal/backend-menu.php`; `php plugins/sparksprint-portal/tests/backend-menu-fixture.php`: mock registration/menu callback, canonical URL, role denial, unknown submenu, collision and registration preservation tests. No external services.
- Disposable GitHub WordPress browser test: after existing dashboard-fixtures and local WordPress server start, run `node plugins/sparksprint-portal/tests/backend-menu-browser.cjs` under the already-configured `GITHUB_ACTIONS=true`, `SS_SCREENSHOT_CONTEXT=disposable`, `SS_SCREENSHOT_PASSWORD`, `SS_PLAYWRIGHT_MODULE` and `SS_SCREENSHOT_DIR` environment. It uses fictional fixture identities, blocks non-local traffic; verifies native directory and group route, all non-create authorized canonical links remain readable (native create links are checked without navigation to avoid auto-drafts), duplicate top menus only, native recovery, staff legitimate route and direct directory denial. Captures desktop and mobile screenshots. No forms submitted or native auto-drafts intentionally created, no provider or live account access.
- Production release remains separate from test completion. Verify the exact tested artifact on isolated staging; check site-specific unknown submenu behavior before authorized installation. No production state change by this module test.


## Scoped back-office visual system

`assets/backend-ui.css` provides original navy/light components and SparkSprint accent tokens. The administration directory uses a responsive header, native links, group navigation and count cards. Registered first-party module screens share accessible form/button/card/table styles. Native CPT screens are matched by real registered CPT list route, exact screen ID/base, correct capability and, on edit, the actual loaded post's type and edit permission. Plugin pages match their actual WordPress registered page hook and exact plugin-page slug; similarly named unknown routes do not qualify. This applies presentation to authorized staff native business pages where applicable, while the unified directory remains administrator-only.

The stylesheet uses a narrow `body.ss-backend-ui #wpbody-content` scope; the marker is added only after the enqueue scope check. Native WordPress dashboard, Settings/Tools landing pages, Posts, Pages, Users, Plugins, login and public theme remain untouched. Existing notices, form HTML/names, buttons, table semantics, screen callbacks, admin chrome and permissions remain in place. Wide native tables can scroll within content on mobile; the directory uses a single-column layout at small screen widths. No vendor CSS, JS or external assets.

The existing disposable browser test also checks registered screen body marker and actual computed navy/light tokens, keyboard-focusable anchors, core pages remaining unstyled, mobile single-column directory/no overflow, and captures native Leads and customer CPT screenshots. Pure fixture checks wrong slug, unregistered route, core post type, native edit record and capability scope. Full actual browser verification remains required for the exact integrated candidate.

## Compact soft visual refinement

The directory uses a single Administration heading, compact light toolbar, short Agency dashboard link, categorized soft active tabs, and accessible numeric module counts. The redundant introduction/eyebrow/footer are removed from the directory markup, not hidden by CSS. Existing native business modules keep their original titles, labels, warnings, forms, notices and actions; shared scoped styles refine spacing, controls, table readability and light surfaces without suppressing important text or altering native mobile list-table handling. Existing title-preservation and screenshot allowlist behavior remains unchanged.
