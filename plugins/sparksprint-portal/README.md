# SparkSprint Portal 0.1.0
Private staging prototype. WordPress retains its native login, password reset, session and authorization system. Portal URL: site root plus ?ss_portal=1. No alternate authentication database.

- Administrators: normal wp-admin access and recovery link.
- Sales managers: existing capability-checked assignment/work screen.
- Sales agents: existing screen restricted to their assigned sales records.
- SparkSprint Customer: own existing assigned business profile only.
- Other users: no portal workspace; existing WP routing remains unchanged.
- Service delivery, contractor, staff task and detailed customer workflows require further capability-scoped frontend screens.

By default no wp-admin restriction is enabled. On disposable staging ONLY, set SPARKSPRINT_RESTRICT_WP_ADMIN to true in wp-config.php after confirming sales/customer plugins and frontend are functional. Existing administrators are never restricted by this plugin. AJAX and admin-post remain reachable and must enforce permissions at each handler. URL routing is not an authorization substitute. Exclude the portal and authenticated pages from reverse proxy/page caching. Do not disable wp-login.php or admin recovery. Remove the constant or deactivate the plugin to undo restrictions.

Runtime acceptance checklist: verify guest login/reset, administrator recovery, sales manager assignment, agent own-record visibility, customer own-profile visibility, unrelated account denial, nonces, cross-account denial, form and pagination return, wp-admin restrictions, logout, cache isolation and WooCommerce account/checkout compatibility. Test each role with synthetic accounts before live activation. No runtime test has been run yet.
