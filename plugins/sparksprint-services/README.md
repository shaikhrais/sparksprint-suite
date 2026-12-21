# SparkSprint Services 0.1.0
Private prototype. Independent WordPress service catalog, no dependencies on other SparkSprint plugins. No checkout, subscription management, payment collection, external contact or automatic publication is implemented.

## Install in a private staging site
1. Zip the `sparksprint-services/` directory, including the main PHP file and assets; upload via **Plugins → Add New → Upload Plugin**, or copy the directory into `wp-content/plugins/`.
2. Activate **SparkSprint Services**. It creates no content on activation and makes no external requests. No custom database table is required.
3. An administrator (or role explicitly granted `manage_options`) can go to **Service packages → Catalog settings**.
4. Specify and save the actual consultation page URL (HTTPS absolute, or an HTTPS site-relative path such as `/contact/`). Leave it empty to hide consultation buttons. Verify the destination before use. An invalid URL retains the prior setting.
5. Optionally press **Create sample drafts**. This deliberately creates the proposed Starter, Growth and Premium tiers at CAD $299, $599 and $999 per month respectively, all as drafts. Repeating the button does not replace existing sample drafts or duplicate ordinary existing samples. Review the actual offer, scope, currency, tax disclosure, terms and price before any publication.
6. Edit or create packages through the native WordPress editor. Supply a title, plain-text description, positive CAD price (two decimal places maximum), billing cadence (monthly or one-time) and order. Publish only after explicit business approval. Missing or invalid pricing is omitted from the listing; invalid edits preserve prior valid pricing with an admin warning.
7. Add a shortcode block containing `[sparksprint_services]` to a private staging page. It lists only eligible published, non-password-protected packages and optionally includes a clear consultation CTA. It lists up to 100 packages sorted by menu order and title, and styles are scoped to the shortcode.

## Architecture and privacy
- Separate non-public custom post type `ss_service_package`; no public REST or standalone rewrite route.
- Native posts and protected pricing metadata store title/description, menu order, CAD integer cents (no floating-point storage) and billing cadence.
- Settings API stores the optional consultation URL (empty by default).
- Admin access uses `manage_options`, native WordPress publish/edit capability checks, POST forms and nonces. Price and URL inputs are validated server-side; the public shortcode escapes text, strips description HTML, and never executes shortcodes inside package descriptions. Non-published, incomplete and password-protected package records are excluded.
- No checkout, analytics, telecalling, applicant, lead or client personal information is stored. The consultation link is navigation only; no network request is sent by this plugin's code.
- Content is intentionally retained when deactivated or removed (for recovery). Delete packages or settings deliberately through authorized WordPress administration if required.

## Tests and verification
Run locally when PHP 7.4+ is available:
```sh
php -l sparksprint-services.php
php -l tests/smoke.php
php tests/smoke.php
```
The smoke harness exercises the real plugin functions under synthetic WordPress stubs. It is not a substitute for WordPress integration tests.

**Staging acceptance before any production installation**: test activation without content creation; authorized editor and non-admin capability restrictions; native admin save with real nonce; deliberate sample seeding twice; draft/unpublished/password-protected items absent; publish an approved test package and verify actual shortcode on desktop/tablet/mobile; change amount/cadence; reject invalid amounts and URLs; disable CTA by clearing setting; test actual consultation path; confirm deactivation restores normal pages without deleting data. Run on the intended WordPress and PHP versions and with the target theme, using synthetic entries only.

Current environment lacks a PHP executable and WordPress runtime, so no PHP lint, synthetic runtime test, actual plugin activation, shortcode rendering, or production test is claimed. Static review and package file checks are the only completed verification here.

## Version 0.1.1
`[sparksprint_social_landing]` renders a responsive industry-filterable original concept portfolio, proposal plan selector and optional consent-aware Leads form. Requires Leads 0.1.1 for storing selected plan notes. No automatic page creation, publication, pricing claim, checkout, email or social publishing. Use in an approved WordPress page; check full-width theme setting and actual mobile browser before publication. Images are synthetic concepts, not customer work.

### Private customer service request (0.2.0)
Published service offers can be requested by a currently mapped customer from the portal. Requests capture exact title, scope, amount in cents and billing cadence, and require acknowledgement of the current offer. A private manager review records customer-safe notes with version checks; it does not create a contract, invoice, charge, subscription or outbound message.
