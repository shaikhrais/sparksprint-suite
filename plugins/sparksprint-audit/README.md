# SparkSprint Audit 0.1.0

Independent administrator-only, bounded WordPress activity history for single-site WordPress 6.5+ and PHP 8.0+. Does not rely on another SparkSprint module. Private staging prototype; no production installation without approval and verified backups.

## Features

- Records WordPress successful login hook events, plugin activation/deactivation, theme changes. Timestamp UTC and numeric WordPress actor ID only; no credentials, login names, passwords, request payloads, IP addresses, device/user-agent strings, cookies or visitor tracking. Component identifiers are allowlisted-format plugin/theme slugs; no absolute paths or free text.
- **Tools > SparkSprint Audit** for administrators with `manage_options`. Shows newest 100 events; older retained data is not available through this minimal UI.
- Manual administrator records for a backup or restore check: choose Passed, Failed or Not tested. This stores the administrator's statement only. It never performs a backup, restoration or test, and is not actual evidence that the corresponding work succeeded.
- Dedicated local WordPress database table, insert-only operation until retention deletion. Events pruned after every successful insert and daily WordPress cron; also on activation. Maximum 90 days or 2,000 rows while active, subject to normal WordPress scheduled-job execution. With no traffic WP-Cron may be delayed; configure regular execution when needed. Deactivation clears the cron and retains records; reactivation prunes. Explicit plugin deletion invokes uninstall, which irreversibly drops only this plugin's table and schema option. Backups may retain copies separately.
- No external requests, logs sent offsite, exports, emails, remote backup/storage or changes to WordPress credentials. Multisite activation unsupported.

## Limitations

This is not an immutable or compliance-certified audit trail. It records standard hooks going forward only; alternative authentication mechanisms, direct database/CLI changes, silent plugin changes, other sites, or actions while inactive may not generate records. Failures are not logged, and database outages can lose events. Administrators/database users can change stored records. It is not an intrusion-detection or activity-surveillance tool.

Numeric actor IDs identify a WP account and should be treated as personal data where applicable. Keep admin access restricted and evaluate retention/access requirements before deploying. Do not collect unnecessary identifiers or sensitive data. No audit records are currently present or verified in production.

## Verification

PHP CLI and WordPress runtime are unavailable locally. Static source assertions and pure-function PHP tests are included. Run:

- `python tests/static_checks.py`
- `php -l sparksprint-audit.php` and `php -l uninstall.php`
- `php tests/smoke.php`

Staging checks: activate in standalone single-site WP; verify table and daily schedule; use synthetic user and test plugins/themes to create hook events. Verify no sensitive fields and UTC timestamps. Open Tools page as administrator and record each manual result; test invalid result and authorization/nonce. Confirm non-admin cannot view or submit. Create synthetic aged/excess records and verify deletion cutoff/count cap. Deactivate/reactivate and confirm retention; test uninstall in disposable staging only. Do not make or restore backups through this module; verify actual backups separately.
