# SparkSprint Plugin Manager 0.2.3

The registry lists 29 catalogued independent WordPress plugin modules with installed/active state, installed and bundled versions, declared minimum WordPress/PHP compatibility and optional related modules. It also lists third-party installed plugins. Active means WordPress reports activation; it does not certify functionality or security.

The Manager contains exactly 28 companion ZIPs (catalogued modules except Manager itself) with a manifest digest pinned in its own build code and SHA-256 plus exact byte length for each archive. A build uses the current local source files, PHP syntax linting, safe archive member names, ZIP CRC testing and deterministic ZIP entries. This is a reviewed local package snapshot, not a signed distribution channel or security certification; the operator must obtain it from the approved source. Guarded payload files return no archive data when PHP executes them directly. Manager never fetches packages from external sites or accepts arbitrary archive paths or uploads. The custom theme is still separately installed and reviewed.

## Staging-only install

1. Verify the isolated staging host and a successfully restored backup. Manager installation is locked by default. A qualified maintainer configures the following constants for the **verified HTTPS staging site only** (replace the example host with the exact hostname; do not copy these to production):

   ```php
   define('WP_ENVIRONMENT_TYPE', 'staging'); // only if not already defined correctly
   define('SPARKSPRINT_MANAGER_ALLOW_STAGING_INSTALL', true);
   define('SPARKSPRINT_MANAGER_STAGING_HOST', 'staging.example.test');
   ```

   The request must use HTTPS, and both WordPress home and site URLs must be HTTPS and match the configured exact host. Environment type must be staging or local; multisite, production hostnames sparksprint.ca and www.sparksprint.ca, HTTP, missing opt-in, denied file mods or missing admin/install capabilities block installation. This configuration is an additional safety gate, not proof the site is truly isolated. Do not enable on the live domain.

2. On staging open **Tools > SparkSprint Plugin Manager**. Review inventory, integrity, minimum versions, optional related modules and existing paths. Each eligible missing module has one explicit **Install inactive** POST action, protected by a module-specific nonce. Manager verifies the bundled bytes against the pinned manifest and uses the WordPress native Plugin Upgrader with overwrite disabled. It installs exactly one missing module only; it never enables a plugin, automatically updates, replaces or removes one. Existing plugin folders (even partial folders) block installation. Direct WordPress filesystem access is required; no credentials or filesystem-mode changes are attempted. No live action was executed during development.

3. If direct filesystem staging install is unavailable, use the matching independent plugin archive from the approved source bundle (check archive version/hash) and install through the standard WordPress Plugins > Add New > Upload Plugin flow on **staging only**. Do not overwrite or activate in that step. Existing plugin identity is preserved; to update an installed module, follow a separately approved/manual WordPress upgrade with verified backup, outside Manager.

4. Review the installed plugin and activate it separately on staging only after approval. Run the module-specific functional tests, verify theme and existing plugins, and record results. If the native upgrader fails to confirm expected inactive status, independently inspect existing files/state before attempting again; no auto-delete or repair occurs. An installation interruption may leave a lock; an administrator should verify no install process is active, inspect the file state, and clear only the Manager lock option through a trusted maintenance procedure. Never blindly retry or delete existing plugin files. WordPress third-party plugin hooks can affect upgrader behavior; test on isolated staging. Remove the staging opt-in after testing.

## Build and tests

From the manager folder, use `python tools/build_bundle.py --php /path/to/php --output /path/to/sparksprint-manager-0.2.3.zip`. This regenerates the guarded companion ZIP snapshot in the manager source folder, lints all packaged PHP files, verifies ZIP CRC and safe member paths, anchors the manifest, and emits the installable Manager ZIP. No website access required. Add `--companions-output /path/to/fresh-directory` to export the exact independent ZIP bytes and manifest for the separate review/upload path; generic suite archives may differ in ZIP metadata.

Local tests:
- `python tests/static_check.py`
- `php -n tests/local-logic.php` (local synthetic WordPress stubs; no install or website connection)
- `python tests/bundle_check.py /path/to/sparksprint-manager-0.2.3.zip`

Actual WordPress staging testing remains required: test admin and unauthorized requests, nonce rejection, exact staged host/HTTPS/explicit opt-in rejection, production lock, manifest or archive hash mismatch, existing directory block, a missing single module installs inactive, existing module reinstallation blocked, filesystem error fails closed, and activation separately via standard Plugins screen. Check no unexpected third-party hooks execute outbound actions; confirm no live production changes.

The Manager permits the exact named non-executable email design JSON fixtures shipped by Email Automation (one campaign blueprint catalog and twelve template specifications). The build validates their bounded UTF-8 JSON structure and rejects unknown JSON files, duplicate keys, malformed JSON, missing required assets and unexpected paths. The Email Automation PHP fixture suite separately validates detailed template/catalog semantics. This does not make arbitrary JSON or uploads installable.
