# SparkSprint Agency 0.3.0

Independent native WordPress block theme; no plugin required. Uses the verified public SparkSprint purple, cyan and slate brand colours in place of the original teal draft, with accessible restrained accents, responsive layout, global typography, accessible focus indicators, a site-title/logo header and native responsive WordPress Navigation, refreshed page/archive/search/404 templates, and a clear audit CTA. The homepage layout is available as the **Agency homepage** block pattern; the **Free audit hero** pattern can also be inserted. Patterns are editorial starting points, not published content.

**Not yet a visual replacement:** this independent candidate is not an exact replica of the existing Elementor site. The installed Visual Parity child remains the lower-risk transition; its Customizer preview currently did not render, so activation is blocked until a real staging comparison. Do not change production.

## Non-destructive theme installation

- Theme activation does not overwrite pages, import menus, modify homepage settings, delete plugins, create accounts or publish content. All front-page, normal page and single templates preserve native `post-content`. Existing Elementor layouts may require manual conversion; do not replace them before comparing on staging. Existing classic menus are preserved as records, but may need to be selected/imported through the native Navigation block in Site Editor. No automatic menu migration.
- The header and footer draw the native site logo/title and editable Navigation blocks. On staging set the desired navigation, inspect the logo and choose the intended homepage only after explicit review.
- The theme-owned `[sparksprint_agency_audit_cta]` shortcode resolves an existing published, unprotected page at canonical slug `free-audit` (or an explicitly supported historical alternate slug). If no matching public page exists, it renders nothing. Header, footer and opt-in homepage pattern use this shortcode. It does not process a form, connect CRM, publish the audit or send any data. Test the actual form submission and consent separately.
- WooCommerce support is declared, but theme does not override product, cart, account, checkout or order templates, disable extensions or alter payment logic. Native content/block templates and active WooCommerce templates remain in control.
- No hardcoded prices, fake reviews, client logos, guarantees or analytics tags. Real content and pricing require editorial and business approval.

## Staging acceptance

1. Confirm verified backup and staging access protection; install this independent ZIP on staging only. Preview current site content and existing theme first.
2. Activate in staging only after approved; verify existing pages/content, links, logo, native menus, desktop/tablet/mobile navigation, headings, keyboard focus, contrast, search/404 and browser zoom. Reconfigure the native menu and front page manually if required; do not alter live content.
3. Seed or insert reviewed draft page copy. Verify draft/private audit pages do not produce a public CTA; published synthetic free-audit page does. Verify target CTA/form, CRM, customer portal and service catalogue separately.
4. Test WooCommerce product, cart, checkout and customer account with test data and test payment mode; compare existing Elementor and other active plugin behavior. Check for PHP/JS errors and plugin compatibility.
5. Document exact tested version, rollback plan and verified result before any live approval. Do not infer successful publication from installation.

Local verification covers PHP syntax, synthetic CTA logic, block-template structure, theme JSON, color contrast and the standalone visual preview. The local preview is not a WordPress render; actual WordPress/staging runtime and checkout tests remain outstanding.
