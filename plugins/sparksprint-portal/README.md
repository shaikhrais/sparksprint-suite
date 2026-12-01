# SparkSprint Portal 0.8.6
Private staging prototype. WordPress retains its native login, password reset, session and authorization system. Portal URL: site root plus ?ss_portal=1. No alternate authentication database.

- Administrators: normal wp-admin access and recovery link.
- Sales managers: existing capability-checked assignment/work screen.
- Sales agents: existing screen restricted to their assigned sales records.
- SparkSprint Customer: own existing assigned business profile only.
- Other users: no portal workspace; existing WP routing remains unchanged.
- Service delivery, contractor, staff task and detailed customer workflows require further capability-scoped frontend screens.

By default no wp-admin restriction is enabled. On disposable staging ONLY, set SPARKSPRINT_RESTRICT_WP_ADMIN to true in wp-config.php after confirming sales/customer plugins and frontend are functional. Existing administrators are never restricted by this plugin. AJAX and admin-post remain reachable and must enforce permissions at each handler. URL routing is not an authorization substitute. Exclude the portal and authenticated pages from reverse proxy/page caching. Do not disable wp-login.php or admin recovery. Remove the constant or deactivate the plugin to undo restrictions.

Runtime acceptance checklist: verify guest login/reset, administrator recovery, sales manager assignment, agent own-record visibility, customer own-profile visibility, unrelated account denial, nonces, cross-account denial, form and pagination return, wp-admin restrictions, logout, cache isolation and WooCommerce account/checkout compatibility. Test each role with synthetic accounts before live activation. No runtime test has been run yet.

## 0.1.1 frontend update

Responsive portal cards use SparkSprint purple/cyan branding independently of the current site theme. The normal get_header/get_footer integration, native WordPress login form, password reset, recovery, role checks and restrictions are unchanged. The native login page is branded only when its return URL exactly matches the current site portal URL; a configured custom logo attachment is used only if its URL is a safe same-host HTTP(S) URL. If a custom logo is unset on the exact sparksprint.ca host, the verified existing first-party logo in site media is referenced (never copied or fetched by server-side PHP). Other sites use a text fallback. Other native login and reset screens keep their normal appearance. No new account creation, credential store, auth or role permissions.

Verify desktop/mobile appearance with the actual active site theme, login and invalid-credential fallback, reset and administrator recovery. Tests include render and scoping checks through an isolated WordPress harness; visual parity and real browser testing remain pending.

## 0.1.2 administrator view navigation

Administrators have Admin, Staff preview and Customer preview navigation. Query parameter ss_view selects only those presentation options for existing administrators; non-admin users ignore it and retain their real role-scoped workspace. Previews display explicitly labelled neutral cards with no actual account, assignment or service records, write forms or external actions. The Admin view links to the existing Sales and Customer administration modules only when available and permitted. Administrator identity and permissions never change.

## 0.1.3 identity badge

Every authenticated workspace displays a badge reflecting the current actual role: Administrator, Sales Manager, Sales Staff, Customer or Unassigned. Administrator view navigation separately identifies the selected view; preview badges remain Administrator. No username, email or cross-account data is displayed.

## 0.1.4 responsive workspace sidebar

All authenticated roles have a keyboard-operable native Workspace menu with a content skip link. Actual administrators get the existing, capability-checked module destinations grouped by function. The read-only staff/customer previews retain only neutral preview navigation. Staff get their existing assigned-sales and manual-activity route; unimplemented delivery/workflow access is explicitly unavailable. If the optional VoIP module exports its authorized call-preparation workspace, actual Sales Manager/Sales Staff accounts see the local section only after their existing capability checks. Admin links to VoIP setup/manual logs; provider dialing is not enabled by the Portal. Customer menu links to the existing own-account profile only and marks other account features unavailable. No new capabilities, user switching, customer/assignment exposure or external provider actions.

## 0.1.5 role dashboard integration
Optional role dashboard action integrates scoped KPI views while preserving existing workflows.

## 0.1.6
Dedicated service delivery workspace for explicitly assigned delivery staff.

## 0.1.7
Administrator portal links to native WordPress create/edit user management, gated by core capabilities. No default credentials are embedded.

## 0.1.8
Dedicated administrator entrance (?ss_portal=admin); staff and customers use ?ss_portal=1. Authentication and permissions remain native.

## 0.1.9
Dedicated SparkSprint customer role always redirects to its portal and cannot navigate the native backend. Staff restriction remains opt-in; administrator recovery remains unchanged. Other WordPress / WooCommerce roles are unchanged.

## 0.2.0
Approved responsive homepage-aligned login and sidebar design.

## 0.2.1
Subtle shadow below the existing theme header only on portal routes.

## 0.2.2
Brand-gradient top navigation on portal routes only; retains shadow and existing role logic.

## 0.2.3
Standalone authenticated app shell with compact header, gradient sidebar, no public navigation or oversized hero. Login pages retain original theme shell.

## 0.2.4
Removed the signed-in top bar entirely; branding, account identity and logout are in the responsive gradient sidebar. Public sign-in is unchanged.

## 0.3.0
Dedicated WordPress template_include route, independently authored signed-in stylesheet and full-height sidebar. Preserves native login and role restrictions.

## 0.3.3
Known portal data-entry forms preserve their native WordPress POST requests and show a Saving indicator while preventing duplicate submits of that same form. A one-time short-lived server receipt is emitted only on the matching action handler's actual HTTP 303 result, and is tied to the authenticated account. Results produce a dismissible success, error or informational toast without inferring success from clicks or editable result URLs. Existing inline messages remain as the no-JavaScript fallback. Other form handlers (including native wp-admin screens, search/filter forms and the calling-preparation dialog) are not intercepted. Subtle KPI hover/indicator transitions and saved-section highlighting respect reduced-motion settings. No live data polling, simulated KPI changes, provider calls or external activity.

## 0.3.4 - Customer onboarding and monthly artwork

The actual Admin workspace provides a native customer-onboarding checklist with core permission-checked user and business creation routes. It is absent from both administrator previews and other roles. Start by confirming the existing customer account; create a dedicated SparkSprint Customer account only if appropriate. The portal does not create accounts or send invites automatically.

In the actual customer workspace, an optional Monthly artwork and approvals section is visible only if the dedicated customer role, canonical private business mapping, and `[sparksprint_customer_content]` shortcode are all present. The fixed shortcode receives no business ID or user input from the portal. Its own workflow must enforce ownership and approval checks. Missing module/ownership results in a disabled navigation entry, not a link to an empty or privileged surface. The separately rendered administrator customer preview is read-only and does not execute this shortcode.

No live artwork publishing, external API transport, messaging, ad spend or account creation is enabled by this portal change. Verify the actual available content module using mapped and unmapped synthetic customer accounts and ensure all authenticated portal responses bypass page/CDN caches.

## 0.3.5 — Customer creative comparison UI

The optional monthly artwork section uses a responsive three-option comparison grid, private preview cards, format/fingerprint details, native numbered radio group and selected-option emphasis. On narrow screens it uses a single-column layout, and keyboard/focus and reduced-motion behavior remain available. A changed native radio choice resets the exact approval checkbox so the customer explicitly reviews the new choice again. This JavaScript is only a presentation enhancement; it does not approve an option or send a form. The content module remains authoritative for authorization, variant/revision matching and all workflow state transitions.

Images/ordered slides or storyboard previews are rendered by the content module using its own private-media controls. Storyboards must be clearly labelled and are not final playable video or animation review. No external media endpoint, publishing or ad action is added by the portal.

## 0.3.6
Mapped dedicated customer workspaces now show their private brand preferences section when the Customers 0.2.0 module is active. Native logo upload and revision save do not change global SparkSprint portal branding and require separate admin review before creative use. Administrator previews do not impersonate customer accounts.

## 0.3.8 navigation
Adds optional native links for verified Creative Studio, assigned Handoffs, private proposal/tender/showroom, support queue, response targets and internal knowledge base. Customer proposal review is exposed for precisely mapped customers. Modules remain independently installable.

## 0.4.0
Adds optional native admin and mapped customer links for onboarding briefs, project delivery reviews and monthly evidence reports. Each module retains its own authentication and exact-record visibility gates.

0.5.0: role-scoped native links to private service interests, subscription renewal preferences, and exact approved raster delivery. The modules continue to enforce their own access and review gates.

## Organized native workspace (v0.8.2)

Every actual signed-in role keeps its existing private workspace and permissions. The owner overview now presents a branded HTML5 role landing panel, searchable grouped sidebar and responsive workflow directory. Native workspace destinations and existing protected WP admin screens are visibly distinct; unavailable modules remain clearly unavailable. Long workflow lists expand without JavaScript. No legacy administrator screen is embedded or bypassed.

The owner-only Founder plan & KPI reporting route is `?ss_portal=admin&ss_workspace=founder`. It renders the installed Reporting plugin's single native workflow and stored KPI/checklist source, not copied records or an iframe. Existing Reporting administration remains available. The founder route is gated by the actual authenticated owner capability, canonical admin entrance and callable Reporting renderer; preview parameters and malformed routes do not grant access. It does not render the owner overview again. All other roles retain their existing signed-in record scoping and same protected form handlers.

The disposable dashboard browser fixture now captures administrator, sales manager, account manager, telecaller, delivery staff and customer desktop/mobile workspaces, plus founder reporting desktop/mobile. Account-manager fixtures cover assigned-only data and a persisted manual follow-up; the second private tenant is not visible. Each real non-owner is also denied the founder route. These are fictional CI records and screenshots, not production verification.

## Original native design system (v0.8.3)

The SparkSprint private workspace uses an original design-system layer inspired by the PrimeCare Fuse skeleton's architecture, not a copy of its source, assets, React components or theme. The licensed reference inventory contains 389 source entries; these are reference metadata, not a claim of 389 implemented components. The original native registry identifies 11 implemented families, two existing-system families and three not-ported vendor families.

- Shared token asset: `assets/ui-tokens.css`, available to opt-in private renderers through the `.ssui-theme` scope and trusted `SparkSprint_Portal_UI::tokens_css()`. The navy sidebar, white toolbar, light neutral surfaces, compact original icons, status, buttons, cards, tables, forms and keyboard focus use a coherent palette.
- `design-system.php`, `assets/design-system.css` and `assets/design-system.js` implement original reusable HTML5 primitives and real role-safe navigation. Existing customer approval action semantics, record forms and access gates are unchanged. The private Portal shell is styled for every actual role, not just visual previews.
- Owner-only catalogue: `?ss_portal=admin&ss_workspace=components`. The catalogue has local-only button feedback, labeled native control examples, keyboard-operable tabs, native dialog with Escape close and restored focus, disclosure, responsive tables, progress/state previews, identity and empty-state components, plus the implemented/not-ported family inventory. It never submits a form, modifies records, impersonates users or contacts providers.
- Existing workflow-specific screens still retain their actual server permissions, business data and actions. Native portal surfaces use the original design system; legacy administration screens continue to use their real protected routes and are visibly marked as such. Vendor React runtime, theme/layout variants and advanced vendor-specific infrastructure are not included.

Local source tests and JavaScript syntax checks verify implementation boundaries. The disposable WordPress runtime and actual browser workflow exercise owner-only access, navigation toggle, navy visual token, two viewport sizes, catalogue interactions, Escape/keyboard behavior, no POST from previews and role isolation. Production publication is separate.

## Soft native workspace presentation (v0.8.6)

Original HTML5 presentation refined against the licensed Fuse skeleton's visual reference metadata only (no vendor component source or assets copied). The authenticated shell has one concise actual-role/page heading, quiet icon toolbar, compact role identity, collapsed role previews, subdued navigation, soft gray surfaces and spacious white cards. The redundant marketing hero, duplicated administration cards and repeated destination badges were removed; all existing workflow links, WordPress recovery, owner Screenshot & PDF route and native Reporting/Component Library routes remain. The role cards use the same private design tokens; desktop three-column KPI layout adapts to two or one columns on smaller screens. Existing permission labels, private-data warnings, financial evidence caveats and actual form handlers remain authoritative.

The sign-in view uses one soft card with native WordPress login and reset links. The public theme header/footer and existing authentication routes remain unchanged. No new role, endpoint, business record or external action is introduced by this presentation update.

### 0.8.7 — full-demo family catalogue
Owner-only kitchen sink contains 53 original native family examples, nine card patterns, six chart samples and 31 dashboard widget reference patterns. Some advanced framework-specific features use simpler native equivalents; trading actions are excluded. This is a local demo, not the 510 original vendor source files, and not a business data endpoint. No form submission or external transport.

### 0.8.8 — complex local UI examples
Search, filtering, numeric/text sorting and pagination; three-step intake preview; formatted text controls and plain-text paste; keyboard-operable Kanban movement; chart period updates; milestone checklist progress. These are original, local-only examples with no submission, persistence or provider connection.

### 0.8.9
Original record table enhancement is opt-in on existing source tables. It filters and sorts loaded rows only, without network, server-side pagination changes, or rewriting record forms.

### 0.8.11 — partial workspace navigation
Owner overview, founder reporting and component library use authenticated same-origin GET navigation that replaces content, preserves the sidebar and browser history, and reinitializes local controls. Native POST forms, WP admin module routes, staff/customer access, role preview and login remain unchanged; invalid or changed session responses fall back to full navigation. Unsaved form input triggers a leave confirmation.

## ERP directory and modern partial navigation (candidate 0.8.13)

The first-party administrative directory is named **ERP**; existing registered capabilities and native destinations remain authoritative. Contracts and offers, mailbox administration and email follow-up tasks are part of their respective ERP categories. Actual authorized staff have their own mailbox/follow-up anchors in their front-end workspace. Core WordPress and recovery entries remain separate.

Progressive modern browser Fetch is opt-in for exact owner-authorized, read-only workspace and registered ERP GET routes. A fresh response must preserve the current session marker, destination and required assets. Only the content panel is swapped, never newly received scripts; incompatible plugin pages, forms/mutations, upload/download, authentication, checkout and signature workflows retain ordinary navigation. This is not a claim that every plugin is a single-page app. Test the documented scope and fallback before any production activation.

### Guided role actions (0.8.16)

The overview now includes compact, collapsible role-specific workflow cards for the actual signed-in owner, sales manager, sales staff, account manager, delivery staff and customer. Each link is derived from the same permission-filtered sidebar route inventory, never independently generated from a user ID or requested role. A customer with no mapped business receives profile guidance only; optional missing modules are omitted. Read-only administrator role previews, guests and unassigned users receive no actionable role guide. The owner cards explain pipeline → agreement/invoice → delivery → retention; staff and customer cards provide the relevant assigned-task and private-service flows. A guide is recommended navigation, never an asserted completion or automatic action.

The account-manager priority link opens the actual existing scoped queue filter. Mapped customers now have a direct link to the existing private contracts-and-offers panel. Email follow-up navigation checks the Workflow Tasks storage dependency; customer support and subscription links check their actual context/storage readiness. The responsive guide uses the existing design tokens, local icons, native details and real links, with a single-column layout on narrow screens. No new business record, provider call, permission, form or transport is created.

Disposable WordPress tests verify role-specific guide rendering for every actual role, exact sidebar-derived destinations and rendered fragments, absence in read-only previews, missing optional artwork, unmapped customer guidance and unauthorized route isolation. Runtime verification is separate from the static checks.

### 0.8.18
The sign-in and signed-in routes use the isolated portal template instead of marketing header/footer; workspace sidebar uses a readable independent surface.
