<?php
/**
 * Plugin Name: SparkSprint Backup
 * Description: Administrator-only encrypted site content and WordPress database backup, with plugin inventory.
 * Version: 0.1.6
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 */
defined('ABSPATH') || exit;
require_once __DIR__ . '/restore-preflight.php';
require_once __DIR__ . '/public-assets.php';
require_once __DIR__ . '/transfer-manager.php';

final class SparkSprint_Backup {
    const MAX_BYTES = 2147483648;
    const MAX_FILES = 100000;
    const MAX_ROWS = 500000;
    const ACTION = 'sparksprint_backup_create';

    public static function boot() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('admin_post_' . self::ACTION, array(__CLASS__, 'download'));
        add_action('admin_post_' . SparkSprint_Public_Assets::SETUP_ACTION, array('SparkSprint_Public_Assets', 'setup_handler'));
        add_action('wp_ajax_sparksprint_backup_progress', array(__CLASS__, 'status'));
    }

    public static function menu() {
        add_management_page('SparkSprint Backup', 'SparkSprint Backup', 'manage_options', 'sparksprint-backup', array(__CLASS__, 'screen'));
    }

    public static function assets($hook) {
        if ($hook !== 'tools_page_sparksprint-backup') return;
        wp_enqueue_style('sparksprint-backup-admin', plugins_url('admin.css', __FILE__), array(), '0.1.6');
        wp_enqueue_script('sparksprint-backup-progress', plugins_url('progress.js', __FILE__), array(), '0.1.6', true);
    }

    public static function screen() {
        if (!current_user_can('manage_options')) wp_die('Access denied.', '', array('response' => 403));
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $plugins = get_plugins();
        $public_state = SparkSprint_Public_Assets::status();
        $setup_key = 'ss_public_setup_result_' . get_current_user_id();
        $setup_result = get_transient($setup_key);
        if ($setup_result !== false) delete_transient($setup_key);
        $active = 0;
        foreach ($plugins as $path => $plugin) if (is_plugin_active($path)) ++$active;
        ?>
        <main class="wrap ss-backup" aria-labelledby="ss-backup-title">
            <header class="ss-hero">
                <div><span class="ss-eyebrow">SPARKSPRINT MEDIA INC.</span><h1 id="ss-backup-title">Backup &amp; recovery</h1><p>Protect your WordPress database and content with a private, password-encrypted archive.</p></div>
                <span class="ss-pill ss-pill-hero">AES-256 FULL ZIP</span>
            </header>
            <section class="ss-overview" aria-label="Backup overview">
                <article class="ss-stat"><span>Full archive scope</span><strong>Database + files</strong><small>WordPress tables and wp-content</small></article>
                <article class="ss-stat"><span>Backup input limit</span><strong>2 GiB</strong><small>100,000 files · 500,000 rows</small></article>
                <article class="ss-stat"><span>Installed plugins</span><strong><?php echo esc_html(number_format_i18n(count($plugins))); ?></strong><small><?php echo esc_html(number_format_i18n($active)); ?> active · <?php echo esc_html(number_format_i18n(count($plugins) - $active)); ?> inactive</small></article>
            </section>
            <div class="ss-layout">
                <section class="ss-panel" aria-labelledby="ss-create-title">
                    <header class="ss-panel-heading"><span class="ss-step" aria-hidden="true">01</span><div><h2 id="ss-create-title">Create a backup</h2><p>Full backup is encrypted by default.</p></div></header>
                    <section class="ss-public-setup" aria-labelledby="ss-public-setup-title">
                        <h3 id="ss-public-setup-title">Public image export setup</h3>
                        <?php if ($setup_result === 'created') { ?><p role="status" class="ss-note">Empty curated folder created. No files were copied or exported.</p><?php } elseif ($setup_result === 'existing') { ?><p role="status" class="ss-note">Curated folder already exists. No files were changed.</p><?php } elseif ($setup_result === 'failed') { ?><p role="alert" class="ss-note ss-note-warning">Could not create the curated folder. Check the configured uploads path and filesystem permissions; do not change other directories.</p><?php } ?>
                        <?php if ($public_state['state'] === 'missing') { ?>
                            <p id="ss-public-readiness"><strong>Setup required.</strong> Create an empty curated directory first. Export stays disabled until a public image is deliberately added.</p>
                            <form id="ss-public-setup-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <input type="hidden" name="action" value="<?php echo esc_attr(SparkSprint_Public_Assets::SETUP_ACTION); ?>">
                                <?php wp_nonce_field(SparkSprint_Public_Assets::SETUP_ACTION); ?>
                                <button type="submit" class="button ss-setup-button">Create empty public image folder</button>
                            </form>
                        <?php } elseif ($public_state['state'] === 'empty') { ?>
                            <p id="ss-public-readiness"><strong>Folder ready · 0 eligible images.</strong> No archive can be created yet. Use the hosting File Manager to add only explicitly public images to <code>uploads/sparksprint-public-backup/</code>, then refresh this page. Do not copy the general uploads directory.</p>
                        <?php } elseif ($public_state['state'] === 'ready') { ?>
                            <p id="ss-public-readiness"><strong><?php echo esc_html(number_format_i18n($public_state['count'])); ?> candidate public image(s).</strong> The passwordless option is available. Files are revalidated during export; only use curated, non-sensitive images.</p>
                        <?php } else { ?>
                            <p id="ss-public-readiness"><strong>Public image export unavailable.</strong> Check that the configured uploads base is inside wp-content, the curated folder is a readable real directory, and its candidate files meet the stated rules. Full encrypted backup remains available.</p>
                        <?php } ?>
                    </section>
                    <form id="ss-backup-form" class="ss-form" method="post" target="ss-backup-download" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
                        <?php wp_nonce_field(self::ACTION); ?>
                        <input type="hidden" name="job" id="ss-backup-job">
                        <input type="hidden" id="ss-backup-status-nonce" value="<?php echo esc_attr(wp_create_nonce('sparksprint_backup_progress')); ?>">
                        <fieldset class="ss-backup-mode"><legend>Backup scope</legend><p><strong>Full site backup</strong> — database and wp-content (AES-256 required).</p>
                            <label class="ss-checkbox" for="ss-public-assets-only"><input type="checkbox" id="ss-public-assets-only" name="public_assets_only" value="1" aria-describedby="ss-public-assets-warning ss-public-readiness" <?php disabled($public_state['state'] !== 'ready'); ?>> Passwordless public assets only</label>
                            <p id="ss-public-assets-warning" class="ss-note ss-note-warning"><strong>Unencrypted. Not a site restore copy.</strong> Includes only explicitly curated public JPG/PNG/GIF/WebP/AVIF images from the flat <code>uploads/sparksprint-public-backup/</code> directory (64 MiB total; 8 MiB per file). Place only public images there, including public-safe filenames and metadata. No database, private uploads, WordPress code, plugins, themes, configuration, or inventory are included.</p>
                        </fieldset>
                        <label for="ss-archive-password">Archive password</label>
                        <input type="password" id="ss-archive-password" name="archive_password" minlength="16" maxlength="128" required autocomplete="new-password" aria-describedby="ss-archive-password-help">
                        <small id="ss-archive-password-help">Full backup: 16–128 characters. Keep the password separately in your password manager.</small>
                        <?php if (SparkSprint_Transfer_Manager::available()) { ?>
                            <label class="ss-checkbox" for="ss-retain-transfer"><input type="checkbox" id="ss-retain-transfer" name="retain_for_transfer" value="1"> Keep private encrypted copy for transport</label><small>Optional. The ZIP remains in dedicated private storage until an administrator confirms cleanup after exact remote verification. Public-only archives cannot be retained here.</small>
                        <?php } ?>
                        <button class="button button-primary ss-primary" type="submit">Create encrypted backup and download</button>
                    </form>
                    <iframe name="ss-backup-download" title="Backup download" hidden></iframe>
                    <aside class="ss-note"><strong>Scope and timing</strong><p>Use a maintenance window. File changes cannot be made atomic with the database. Use Hostinger full backups for server configuration, larger sites, and files outside wp-content. The plugin does not upload backups to third parties.</p></aside>
                </section>
                <section class="ss-panel ss-progress-panel" id="ss-backup-progress" aria-labelledby="ss-progress-title" data-state="idle">
                    <header class="ss-panel-heading"><span class="ss-step" aria-hidden="true">02</span><div><h2 id="ss-progress-title">Backup progress</h2><p>Live status from this backup job.</p></div></header>
                    <div class="ss-stage"><span class="ss-pill" id="ss-backup-status" aria-hidden="true">Ready</span><strong id="ss-backup-label" role="status" aria-live="polite">Ready</strong></div>
                    <progress id="ss-backup-percent" max="100" value="0" aria-label="Current backup stage progress"></progress>
                    <p class="ss-caption">Percentages measure the current stage, not elapsed time or the entire backup.</p>
                    <div class="ss-counts" aria-label="Live backup counts">
                        <article class="ss-count"><span>Database tables</span><strong id="ss-count-tables">—</strong></article>
                        <article class="ss-count"><span>Content files</span><strong id="ss-count-files">—</strong></article>
                        <article class="ss-count"><span>Database rows</span><strong id="ss-count-rows">—</strong></article>
                        <article class="ss-count"><span>Input size</span><strong id="ss-count-bytes">—</strong></article>
                    </div>
                    <p id="ss-backup-detail" class="ss-summary">No backup started.</p><p id="ss-backup-mode-status" class="ss-caption"></p>
                    <aside class="ss-note ss-note-info"><strong>Archive created ≠ download or restore verified</strong><p>Keep this page open during backup. Once the download finishes, confirm your file exists and retain it securely. Verify it in isolated staging before recovery.</p></aside>
                </section>
                <?php SparkSprint_Restore_Preflight::screen(); ?>
                <section class="ss-panel ss-inventory" aria-labelledby="ss-inventory-title">
                    <header class="ss-panel-heading"><span class="ss-step" aria-hidden="true">04</span><div><h2 id="ss-inventory-title">Installed plugins</h2><p>Current WordPress plugin inventory and activation status.</p></div></header>
                    <div class="ss-table-wrap" tabindex="0" role="region" aria-label="Installed plugin inventory, scrollable"><table class="widefat striped ss-table"><caption class="screen-reader-text">Installed plugins, their versions and activation status</caption><thead><tr><th scope="col">Plugin</th><th scope="col">Version</th><th scope="col">Status</th></tr></thead><tbody>
                    <?php foreach ($plugins as $path => $plugin) { $is_active = is_plugin_active($path); ?>
                        <tr><th scope="row"><?php echo esc_html($plugin['Name']); ?></th><td><?php echo esc_html($plugin['Version']); ?></td><td><span class="ss-pill <?php echo $is_active ? 'ss-pill-active' : 'ss-pill-inactive'; ?>"><?php echo $is_active ? 'Active' : 'Inactive'; ?></span></td></tr>
                    <?php } ?>
                    </tbody></table></div>
                </section>
                <?php SparkSprint_Transfer_Manager::screen(); ?>
            </div>
            <footer class="ss-footer">SparkSprint Backup v0.1.6 · Administrator-only recovery tools</footer>
        </main>
        <?php
    }

    private static function within($path, $root) {
        return $path === $root || strpos($path, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) === 0;
    }

    private static function private_dir() {
        $base = realpath(sys_get_temp_dir());
        $root = realpath(ABSPATH);
        $web = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
        if (!$base || !$root || !$web || self::within($base, $root) || self::within($base, $web) || !is_writable($base)) {
            throw new RuntimeException('Private temporary storage unavailable.');
        }
        $dir = $base . DIRECTORY_SEPARATOR . 'ss-backup-' . bin2hex(random_bytes(16));
        if (!mkdir($dir, 0700)) throw new RuntimeException('Cannot create private temporary storage.');
        return $dir;
    }

    private static function write($handle, $data, &$bytes) {
        $bytes += strlen($data);
        if ($bytes > self::MAX_BYTES || fwrite($handle, $data) !== strlen($data)) throw new RuntimeException('Database export exceeds limits or write failed.');
    }

    private static function identifier($name) {
        if (!is_string($name) || !preg_match('/^[A-Za-z0-9_]+$/D', $name)) throw new RuntimeException('Unsupported database identifier.');
        return '`' . $name . '`';
    }

    private static function dump($file, &$bytes, $report) {
        global $wpdb;
        $h = fopen($file, 'xb');
        if (!$h) throw new RuntimeException('Cannot create database export.');
        $started = false;
        try {
            // Scope to this installation, not other databases or applications.
            $tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix) . '%'));
            if (!$tables || $wpdb->last_error) throw new RuntimeException('Cannot list WordPress tables.');
            // Consistent snapshot for transactional tables; reject non-InnoDB rather than claiming consistency.
            foreach ($tables as $table) {
                $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($table)), ARRAY_A);
                if (!$status || strcasecmp($status['Engine'] ?? '', 'InnoDB') !== 0) throw new RuntimeException('Unsupported nontransactional table.');
            }
            if ($wpdb->query('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ') === false ||
                $wpdb->query('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY') === false) throw new RuntimeException('Cannot start consistent read.');
            $started = true;
            $finished = 0;
            $report('Database export', $finished, count($tables), 0, null, 0, $bytes);
            self::write($h, "-- SparkSprint database export; restore only to an empty isolated database.\nSET FOREIGN_KEY_CHECKS=0;\n", $bytes);
            $total = 0;
            foreach ($tables as $table) {
                $q = self::identifier($table);
                $schema = $wpdb->get_row("SHOW CREATE TABLE {$q}", ARRAY_N);
                if (!$schema || !$schema[1] || $wpdb->last_error) throw new RuntimeException('Cannot export schema.');
                self::write($h, $schema[1] . ";\n", $bytes);
                $columns = $wpdb->get_results("SHOW FULL COLUMNS FROM {$q}", ARRAY_A);
                if (!$columns || $wpdb->last_error) throw new RuntimeException('Cannot read schema.');
                $names = array();
                foreach ($columns as $column) {
                    if (stripos($column['Extra'] ?? '', 'GENERATED') === false) $names[] = $column['Field'];
                }
                if (!$names) throw new RuntimeException('Unsupported table columns.');
                $list = implode(',', array_map(array(__CLASS__, 'identifier'), $names));
                // Explicit full-row ordering ensures stable pagination, even without primary keys.
                $order = implode(',', array_map(array(__CLASS__, 'identifier'), $names));
                for ($offset = 0; ; $offset += 250) {
                    $rows = $wpdb->get_results($wpdb->prepare("SELECT {$list} FROM {$q} ORDER BY {$order} LIMIT %d OFFSET %d", 250, $offset), ARRAY_N);
                    if ($wpdb->last_error || !is_array($rows)) throw new RuntimeException('Database read failed.');
                    foreach ($rows as $row) {
                        if (++$total > self::MAX_ROWS) throw new RuntimeException('Database row limit exceeded.');
                        $values = array_map(static function($value) { return $value === null ? 'NULL' : "X'" . bin2hex((string)$value) . "'"; }, $row);
                        self::write($h, "INSERT INTO {$q} ({$list}) VALUES (" . implode(',', $values) . ");\n", $bytes);
                    }
                    $report('Database export', $finished, count($tables), 0, null, $total, $bytes);
                    if (count($rows) < 250) break;
                }
                ++$finished;
                $report('Database export', $finished, count($tables), 0, null, $total, $bytes);
            }
            self::write($h, "SET FOREIGN_KEY_CHECKS=1;\n", $bytes);
        } finally {
            if ($started) $wpdb->query('ROLLBACK');
            fclose($h);
        }
        return array(count($tables), $total);
    }

    private static function encrypted_add($zip, $source, $name) {
        if (!$zip->addFile($source, $name) || !$zip->setEncryptionName($name, ZipArchive::EM_AES_256)) throw new RuntimeException('Unable to encrypt backup entry.');
    }

    private static function inventory() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $plugins = array();
        foreach (get_plugins() as $path => $data) $plugins[] = array('path' => $path, 'name' => $data['Name'], 'version' => $data['Version'], 'active' => is_plugin_active($path));
        $themes = array();
        foreach (wp_get_themes() as $slug => $theme) $themes[] = array('slug' => $slug, 'name' => $theme->get('Name'), 'version' => $theme->get('Version'), 'active' => $slug === get_stylesheet());
        return array('created_utc' => gmdate('c'), 'wordpress_version' => get_bloginfo('version'), 'plugins' => $plugins, 'themes' => $themes, 'excluded' => array('wp-config.php', 'WordPress core', 'outside wp-content', 'top-level cache', 'symlinks (fail closed)'));
    }

    private static function job_key($job) {
        return 'ss_bk_' . get_current_user_id() . '_' . $job;
    }

    private static function valid_job($job) {
        return is_string($job) && preg_match('/^[a-f0-9]{32}$/D', $job);
    }

    public static function status() {
        if (!current_user_can('manage_options')) wp_send_json_error('Access denied.', 403);
        check_ajax_referer('sparksprint_backup_progress', 'nonce');
        $job = isset($_POST['job']) && is_string($_POST['job']) ? wp_unslash($_POST['job']) : '';
        if (!self::valid_job($job)) wp_send_json_error('Invalid job.', 400);
        $record = get_transient(self::job_key($job));
        if (!is_array($record)) wp_send_json_success(array('stage' => 'Waiting for backup request', 'percent' => null));
        if (isset($record['file'])) {
            $path = $record['file'];
            $state = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
            wp_send_json_success(is_array($state) ? $state : array('stage' => 'Preparing backup', 'percent' => null));
        }
        wp_send_json_success($record);
    }

    public static function download() {
        if (!current_user_can('manage_options') || is_multisite()) wp_die('Single-site administrators only.', '', array('response' => 403));
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('POST required.', '', array('response' => 405));
        check_admin_referer(self::ACTION);
        $scope = $_POST['public_assets_only'] ?? null;
        if ($scope !== null && $scope !== '1') wp_die('Invalid backup scope.', '', array('response' => 400));
        $public_only = $scope === '1';
        $retain = $_POST['retain_for_transfer'] ?? null;
        if ($retain !== null && ($retain !== '1' || $public_only || !SparkSprint_Transfer_Manager::available())) wp_die('Private retention unavailable for this backup.', '', array('response'=>400));
        $retain = $retain === '1';
        $password = isset($_POST['archive_password']) && is_string($_POST['archive_password']) ? wp_unslash($_POST['archive_password']) : '';
        if (!is_ssl()) wp_die('HTTPS required.', '', array('response' => 400));
        if (!$public_only && (strlen($password) < 16 || strlen($password) > 128)) wp_die('A 16–128 character password is required for full backup.', '', array('response' => 400));
        if (!class_exists('ZipArchive') || (!$public_only && (!method_exists('ZipArchive', 'setEncryptionName') || !defined('ZipArchive::EM_AES_256')))) wp_die('Required ZIP support unavailable.', '', array('response' => 503));
        $job = isset($_POST['job']) && is_string($_POST['job']) ? wp_unslash($_POST['job']) : '';
        if (!self::valid_job($job) || get_transient(self::job_key($job))) wp_die('Invalid or duplicate backup job.', '', array('response' => 400));
        $key = self::job_key($job);
        $dir = null; $zip = null; $last = array('stage' => 'Preparing', 'percent' => null, 'public_only' => $public_only);
        $completed = false;
        register_shutdown_function(static function() use ($key, &$last, &$completed) {
            if (!$completed) {
                $last['stage'] = 'Failed or interrupted';
                $last['percent'] = null;
            }
            set_transient($key, $last, HOUR_IN_SECONDS);
        });
        try {
            $dir = self::private_dir();
            register_shutdown_function(static function() use ($dir) {
                foreach (array('data.sql','inventory.json','site.zip','progress.json','progress.json.tmp') as $name) { $p = $dir . DIRECTORY_SEPARATOR . $name; if (is_file($p)) @unlink($p); }
                @rmdir($dir);
            });
            $progress = $dir . '/progress.json';
            set_transient($key, array('file' => $progress), HOUR_IN_SECONDS);
            $report = static function($stage, $tables_done, $tables_total, $files_done, $files_total, $rows, $bytes) use ($progress, &$last, $public_only) {
                $percent = null;
                // Percentage represents table/file counts in the current stage, not elapsed time.
                if ($stage === 'Database export' && $tables_total > 0) $percent = (int) floor(100 * $tables_done / $tables_total);
                if ($stage === 'Adding archive entries' && $files_total > 0) $percent = (int) floor(100 * $files_done / $files_total);
                $last = array('stage' => $stage, 'percent' => $percent, 'tables_done' => $tables_done, 'tables_total' => $tables_total, 'files_done' => $files_done, 'files_total' => $files_total, 'rows' => $rows, 'bytes' => $bytes, 'public_only' => $public_only);
                if (file_put_contents($progress . '.tmp', wp_json_encode($last), LOCK_EX) === false || !rename($progress . '.tmp', $progress)) throw new RuntimeException('Progress tracking unavailable.');
            };
            $bytes = 0; $count = 0;
            if (function_exists('set_time_limit')) @set_time_limit(300);
            $available = disk_free_space($dir);
            if ($available === false || $available < 268435456) throw new RuntimeException('Insufficient temporary disk space.');
            if ($public_only) {
                // Separate implementation cannot call database dump, inventory, or content-tree traversal.
                list($tables, $rows, $count, $bytes) = SparkSprint_Public_Assets::create($dir . '/site.zip', $report);
            } else {
                $report('Preparing database', 0, null, 0, null, 0, 0);
                list($tables, $rows) = self::dump($dir . '/data.sql', $bytes, $report);
                $inventory = self::inventory();
                $inventory['table_count'] = $tables;
                $zip = new ZipArchive();
                if ($zip->open($dir . '/site.zip', ZipArchive::CREATE | ZipArchive::EXCL) !== true || !$zip->setPassword($password)) throw new RuntimeException('Cannot initialize encrypted ZIP.');
                self::encrypted_add($zip, $dir . '/data.sql', 'database.sql');
                $root = realpath(WP_CONTENT_DIR);
                if (!$root) throw new RuntimeException('Content directory unavailable.');
                $iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), static function($file) use ($root) {
                    if ($file->isLink()) throw new RuntimeException('Symbolic link requires host-level backup.');
                    return !($file->isDir() && $file->getPath() === $root && $file->getFilename() === 'cache');
                }));
                $report('Counting assets', $tables, $tables, 0, null, $rows, $bytes);
                $files = array();
                foreach ($iterator as $file) {
                    if (!$file->isFile() || !$file->isReadable() || !self::within($file->getRealPath(), $root)) throw new RuntimeException('Unreadable or unsupported content file.');
                    $bytes += $file->getSize();
                    if (++$count > self::MAX_FILES || $bytes > self::MAX_BYTES) throw new RuntimeException('Content exceeds backup limits.');
                    $files[] = array($file->getRealPath(), 'wp-content/' . str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1)), $file->getSize());
                    if ($count % 100 === 0) $report('Counting assets', $tables, $tables, $count, null, $rows, $bytes);
                }
                $remaining = disk_free_space($dir);
                if ($remaining === false || $remaining < $bytes + 134217728) throw new RuntimeException('Insufficient temporary disk space.');
                $added = 0;
                $report('Adding archive entries', $tables, $tables, $added, $count, $rows, $bytes);
                foreach ($files as $item) {
                    clearstatcache(true, $item[0]);
                    if (is_link($item[0]) || !is_file($item[0]) || filesize($item[0]) !== $item[2] || !self::within(realpath($item[0]), $root)) throw new RuntimeException('Content changed during backup.');
                    self::encrypted_add($zip, $item[0], $item[1]);
                    ++$added;
                    if ($added % 25 === 0 || $added === $count) $report('Adding archive entries', $tables, $tables, $added, $count, $rows, $bytes);
                }
                $inventory['content_files'] = $count;
                $json = wp_json_encode($inventory, JSON_PRETTY_PRINT);
                if (!$json || file_put_contents($dir . '/inventory.json', $json) !== strlen($json)) throw new RuntimeException('Cannot write inventory.');
                self::encrypted_add($zip, $dir . '/inventory.json', 'inventory.json');
                $report('Compressing and encrypting archive', $tables, $tables, $count, $count, $rows, $bytes);
                if (!$zip->close()) throw new RuntimeException('Cannot finalize archive.');
                $zip = null;
            }
            $transfer_status = '';
            if ($retain && !$public_only) {
                $report('Retaining encrypted archive privately', $tables, $tables, $count, $count, $rows, $bytes);
                try { SparkSprint_Transfer_Manager::stage($dir . '/site.zip', $job); $transfer_status = 'Encrypted copy retained locally; no remote transfer yet.'; }
                catch (Throwable $e) { $transfer_status = 'Private retention failed. Direct download still initiated; verify receipt.'; }
            }
            if (headers_sent()) throw new RuntimeException('Cannot send private download.');
            nocache_headers();
            header('Content-Type: application/zip');
            $prefix = $public_only ? 'sparksprint-PUBLIC-ASSETS-ONLY-' : 'sparksprint-backup-';
            header('Content-Disposition: attachment; filename="' . $prefix . gmdate('Ymd-His') . '.zip"');
            header('Content-Length: ' . filesize($dir . '/site.zip'));
            $report('Archive ready; downloading', $tables, $tables, $count, $count, $rows, $bytes);
            $last['percent'] = 100;
            if ($transfer_status !== '') $last['transfer_status'] = $transfer_status;
            $last['stage'] = $public_only ? 'Archive created (public assets only; download initiated)' : 'Archive created (download initiated)';
            $completed = true;
            set_transient($key, $last, HOUR_IN_SECONDS);
            readfile($dir . '/site.zip');
            exit;
        } catch (Throwable $e) {
            // Report only recognized, fixed diagnostic messages, never paths or SQL.
            $known = array('Public asset folder unavailable.' => 'Curated public image folder unavailable', 'No curated public images found.' => 'No curated public images found', 'Unsafe or unsupported public asset.' => 'Unsafe or unsupported public image', 'Public asset limits exceeded.' => 'Public asset export limit exceeded', 'Content exceeds backup limits.' => 'Input size or file-count limit exceeded', 'Database row limit exceeded.' => 'Database row limit exceeded', 'Insufficient temporary disk space.' => 'Insufficient temporary disk space', 'Cannot finalize archive.' => 'Archive finalization failed', 'Unsupported nontransactional table.' => 'Nontransactional database table', 'Content changed during backup.' => 'Content changed during backup');
            $last['reason'] = $known[$e->getMessage()] ?? 'Backup operation failed; inspect hosting limits and logs.';
            // Do not expose file paths, SQL, or credentials in the response.
            wp_die('Backup could not be completed. No archive was intentionally delivered. Check storage, database compatibility, PHP ZIP support and site size; use hosting backups if needed.', '', array('response' => 500));
        }
    }
}
SparkSprint_Backup::boot();
SparkSprint_Restore_Preflight::boot();
SparkSprint_Transfer_Manager::boot();
