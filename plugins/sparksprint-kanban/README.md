# SparkSprint CRM Kanban 0.1.0

Independent WordPress plugin. It does not create a second CRM table, send email, call a provider, book appointments, start campaigns, or change contact permission. The existing SparkSprint Leads plugin is the single source of truth for stages and records. If Leads/storage is unavailable, the board stops with an explanatory message.

## Scope and security

- Admin menu **CRM Kanban**, route admin.php?page=sparksprint-kanban. The board and data operations require the same trusted manage_options authorization as Leads. Staff continue their existing assignment-scoped Sales workspace; no new staff capabilities are granted by this plugin. A future staff Kanban needs explicit authorization and assignment checks before exposing any lead records.
- Cards show only business name/reference, service, follow-up date and permission state. Detailed business contacts remain in Leads. Each stage is separately paginated at 20 cards. No public shortcode, REST endpoint or guest write hook.
- Native select + Move stage button works without JavaScript and from a keyboard. Pointer drag selects the target on the original card; it never submits automatically. The user confirms the move with the button.
- Authenticated POST, per-lead nonce, capability and stage allowlist checks. The update compares the expected existing stage using the existing Leads table and only changes status and updated_at. Stale stages are rejected. Consent, opt-out, notes, follow-up and identity are unchanged. Stage status is bookkeeping, not permission to contact or claim an actual sale.
- No new database migration, role/capability changes or custom storage. Removing this plugin does not delete any Leads records.

## Official WordPress API references reviewed

- [Authenticated admin_post action](https://developer.wordpress.org/reference/hooks/admin_post_action/)
- [Current-user capability](https://developer.wordpress.org/reference/functions/current_user_can/)
- [Nonces](https://developer.wordpress.org/apis/security/nonces/)
- [wpdb update with a WHERE clause and field formats](https://developer.wordpress.org/reference/classes/wpdb/update/)

## Test and deploy gates

Activate only on isolated staging with Leads installed and verified. Test desktop/mobile pointer drag and keyboard fallback, stage moves, stale-stage conflict, invalid nonce, ordinary account denial, and absence of outbound integrations; inspect actual Leads status and unchanged consent fields. The wp-smoke.php test creates and removes synthetic local fixtures, requires guarded local no-network CI, and validates the real WordPress controller and table. Full browser/staging validation remains necessary before a live release.

Local checks: PHP 8.4 syntax passed for plugin and WordPress smoke test; JavaScript syntax passed; 7 source-level tests and 19 in-memory PHP fixture assertions passed. A disposable MariaDB initialization succeeded, but the isolated executor denies UNIX socket creation (operation not permitted), so the real WP/MariaDB smoke test could not run locally. No live service was contacted. Run the supplied guarded WP smoke in the disposable CI WordPress environment before release.

## Fictional practice board (0.2.0)

Open **CRM Kanban → Open fictional practice board (demo)**. Nine clearly fictional cards illustrate each pipeline stage. Select another stage and press Move stage, or reset the board at any time. The practice board works even when the Leads register is unavailable. Its client-side state is discarded on reload, contains no customer records, and never writes to the real CRM or reports, sends a message, or calls a provider. It is restricted to logged-in administrators.
