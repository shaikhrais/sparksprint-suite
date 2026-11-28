<?php
/**
 * Plugin Name: SparkSprint Plugin Manager
 * Description: Administrator registry and explicit single-module installation from verified local bundles on configured HTTPS staging only.
 * Version: 0.2.3
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 * Text Domain: sparksprint-manager
 */
defined('ABSPATH') || exit;

final class SparkSprint_Manager {
    const CAP = 'manage_options';
    const SLUG = 'sparksprint-manager';

    const LOCK = 'sparksprint_manager_install_lock';
    const MAX_ARCHIVE = 2097152;
    const GUARD = "<?php exit; ?>\n";

    static function boot() {
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_post_ss_manager_install',array(__CLASS__,'install'));
    }
    static function menu() {
        add_management_page('SparkSprint Plugin Manager','SparkSprint Plugin Manager',self::CAP,self::SLUG,array(__CLASS__,'screen'));
    }

    static function catalog() {
        // Modules are independently installable. Related modules indicate optional integration,
        // not a declared hard requirement.
        return array(
            'analytics'=>array('Analytics',array()),
            'audit'=>array('Audit',array()),
            'backup'=>array('Backup',array()),
            'booking'=>array('Booking',array('leads')),
            'campaigns'=>array('Campaigns',array('content','analytics')),
            'commerce'=>array('Commerce',array('services','customers')),
            'content'=>array('Content approval',array('projects')),
            'customers'=>array('Customers',array()),
            'leads'=>array('Leads',array()),
            'mail'=>array('Hostinger Mail',array()),
            'manager'=>array('Plugin Manager',array()),
            'notifications'=>array('Notifications',array('customers','leads')),
            'partners'=>array('Partners',array('leads')),
            'portal'=>array('Portal',array('sales','customers')),
            'projects'=>array('Projects',array()),
            'proposals'=>array('Proposals',array('leads','services')),
            'reporting'=>array('Reporting',array('sales','commerce','analytics')),
            'sales'=>array('Sales',array('leads')),
            'seo'=>array('SEO',array()),
            'services'=>array('Services',array()),
            'subscriptions'=>array('Subscriptions',array('commerce','customers')),
            'support'=>array('Support',array('customers')),
            'team'=>array('Team',array()),
            'voip'=>array('VoIP',array('sales')),
            'workflows'=>array('Workflows',array('projects')),
            'kanban'=>array('CRM Kanban',array('leads','sales')),
            'email-automation'=>array('Email workflow automation',array('leads','mail')),
            'messaging'=>array('SMS and WhatsApp',array('leads','notifications')),
            'meta-leads'=>array('Meta lead connector',array('leads','integrations')),
        );
    }

    static function classify($installed,$active,$requires_wp,$requires_php,$wp_version,$php_version) {
        if (!$installed) return 'Not installed';
        if (($requires_wp !== '' && version_compare($wp_version,$requires_wp,'<')) ||
            ($requires_php !== '' && version_compare($php_version,$requires_php,'<'))) return 'Version mismatch';
        return $active ? 'Active (runtime not tested)' : 'Installed, inactive';
    }

    static function module_file($key) {
        return 'sparksprint-' . $key . '/sparksprint-' . $key . '.php';
    }

    static function staging_allowed() {
        if (is_multisite() || !is_ssl() || !function_exists('wp_get_environment_type')
            || !in_array(wp_get_environment_type(),array('staging','local'),true)
            || !defined('SPARKSPRINT_MANAGER_ALLOW_STAGING_INSTALL') || SPARKSPRINT_MANAGER_ALLOW_STAGING_INSTALL !== true
            || !defined('SPARKSPRINT_MANAGER_STAGING_HOST') || !is_string(SPARKSPRINT_MANAGER_STAGING_HOST)) return false;
        $expected = strtolower(SPARKSPRINT_MANAGER_STAGING_HOST);
        if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/D',$expected) || in_array($expected,array('sparksprint.ca','www.sparksprint.ca'),true)) return false;
        foreach (array(home_url('/'),site_url('/')) as $url) {
            $host = wp_parse_url($url,PHP_URL_HOST);
            if (!is_string($host) || strtolower($host) !== $expected || wp_parse_url($url,PHP_URL_SCHEME) !== 'https') return false;
        }
        return true;
    }

    static function can_install() {
        return self::staging_allowed() && current_user_can(self::CAP) && current_user_can('install_plugins')
            && function_exists('wp_is_file_mod_allowed') && wp_is_file_mod_allowed('capability_install_plugins');
    }

    // Read data without executing any bundled wrapper, which denies ordinary direct HTTP requests.
    private static function guarded_data($name,$limit) {
        if (!preg_match('/^[a-z0-9.-]+$/D',$name) || strpos($name,'..') !== false) return false;
        $dir = __DIR__ . '/bundles';
        $file = $dir . '/' . $name;
        if (is_link($dir) || is_link($file) || !is_file($file) || !is_readable($file)) return false;
        $size = filesize($file);
        if ($size === false || $size > ($limit * 2 + 128)) return false;
        $raw = file_get_contents($file);
        if (!is_string($raw) || strpos($raw,self::GUARD) !== 0) return false;
        $data = base64_decode(trim(substr($raw,strlen(self::GUARD))),true);
        return is_string($data) && strlen($data) <= $limit ? $data : false;
    }

    // Manifest digest is anchored to the package-specific build index.
    static function manifest() {
        $index = __DIR__ . '/bundle-sha.php';
        if (is_link($index) || !is_file($index)) return array();
        $expected = require $index;
        $json = self::guarded_data('manifest.json.php',65536);
        if (!is_string($expected) || !preg_match('/^[a-f0-9]{64}$/D',$expected) || $json === false
            || !hash_equals($expected,hash('sha256',$json))) return array();
        $manifest = json_decode($json,true);
        if (!is_array($manifest) || ($manifest['schema']??null) !== 1 || !isset($manifest['modules']) || !is_array($manifest['modules'])) return array();
        $rows = $manifest['modules']; $expected_keys = array_diff(array_keys(self::catalog()),array('manager'));
        if (count($rows) !== count($expected_keys) || array_diff($expected_keys,array_keys($rows))) return array();
        foreach ($rows as $key=>$entry) {
            if (!is_array($entry) || !isset($entry['version'],$entry['sha256'],$entry['bytes'],$entry['requires_wp'],$entry['requires_php'])
                || !is_string($entry['version']) || !preg_match('/^\d+\.\d+\.\d+$/D',$entry['version'])
                || !is_string($entry['sha256']) || !preg_match('/^[a-f0-9]{64}$/D',$entry['sha256'])
                || !is_int($entry['bytes']) || $entry['bytes'] < 1 || $entry['bytes'] > self::MAX_ARCHIVE
                || !is_string($entry['requires_wp']) || !is_string($entry['requires_php'])
                || !preg_match('/^\d+\.\d+(?:\.\d+)?$/D',$entry['requires_wp'])
                || !preg_match('/^\d+\.\d+(?:\.\d+)?$/D',$entry['requires_php'])) return array();
        }
        return $rows;
    }

    static function verified_archive($key,$manifest) {
        if ($key === 'manager' || !isset(self::catalog()[$key],$manifest[$key])) return false;
        $entry = $manifest[$key];
        $raw = self::guarded_data('sparksprint-' . $key . '.zip.php',self::MAX_ARCHIVE);
        if ($raw === false || strlen($raw) !== $entry['bytes'] || !hash_equals($entry['sha256'],hash('sha256',$raw))) return false;
        return $raw;
    }

    static function blocked($key,$entry,$plugins) {
        if ($key === 'manager') return 'Manager itself is never installed or replaced by this screen.';
        if (!isset(self::catalog()[$key])) return 'Unknown module.';
        if (isset($plugins[self::module_file($key)])) return 'Already installed; activate separately in Plugins.';
        $path = WP_PLUGIN_DIR . '/sparksprint-' . $key;
        if (file_exists($path) || is_link($path)) return 'Destination already exists; inspect manually.';
        if (!self::can_install()) return 'Installation is locked; staging prerequisites are not satisfied.';
        if (get_option(self::LOCK,false) !== false) return 'An installation lock is present; review before retrying.';
        if (!$entry) return 'No trusted local bundle manifest.';
        if (version_compare(get_bloginfo('version'),$entry['requires_wp'],'<') || version_compare(PHP_VERSION,$entry['requires_php'],'<')) return 'Bundled version requires a newer WordPress or PHP runtime.';
        return '';
    }

    private static function finish($code) {
        wp_safe_redirect(add_query_arg(array('page'=>self::SLUG,'ss_manager_result'=>$code),admin_url('tools.php')),303);
        exit;
    }

    static function install() {
        if (!current_user_can(self::CAP) || !current_user_can('install_plugins')) wp_die('Access denied.','',array('response'=>403));
        if (($_SERVER['REQUEST_METHOD']??'') !== 'POST' || !self::can_install()) wp_die('Staging installation is not enabled.','',array('response'=>403));
        $key = isset($_POST['module']) && is_string($_POST['module']) ? wp_unslash($_POST['module']) : '';
        if ($key === 'manager' || !isset(self::catalog()[$key])) wp_die('Unknown module.','',array('response'=>400));
        check_admin_referer('ss_manager_install_' . $key);
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        $manifest = self::manifest();
        if (self::blocked($key,$manifest[$key]??null,get_plugins()) !== '') self::finish('blocked');
        $raw = self::verified_archive($key,$manifest);
        if ($raw === false) self::finish('integrity');
        // No FTP or SSH credentials, no filesystem-method change, no remote acquisition.
        if (get_filesystem_method(array(),WP_PLUGIN_DIR,false) !== 'direct' || !WP_Filesystem()) self::finish('filesystem');
        global $wp_filesystem;
        if (!is_object($wp_filesystem) || $wp_filesystem->method !== 'direct') self::finish('filesystem');
        if (!add_option(self::LOCK,array('module'=>$key,'utc'=>gmdate('c')),'',false)) self::finish('blocked');
        $result = 'failed'; $temp = null;
        try {
            // Inspect again after acquiring the lock. Do not replace existing destinations.
            $path = WP_PLUGIN_DIR . '/sparksprint-' . $key;
            wp_clean_plugins_cache(false);
            if (isset(get_plugins()[self::module_file($key)]) || file_exists($path) || is_link($path)) {
                $result = 'blocked';
            } else {
                $temp = wp_tempnam('sparksprint-' . $key . '.zip');
                if (is_string($temp) && is_file($temp) && !is_link($temp)) {
                    @chmod($temp,0600);
                    $written = file_put_contents($temp,$raw,LOCK_EX);
                    if ($written === strlen($raw) && hash_equals($manifest[$key]['sha256'],hash_file('sha256',$temp))) {
                        // Only the native WordPress upgrader, with overwrite explicitly disabled.
                        $skin = new WP_Ajax_Upgrader_Skin();
                        $upgrade = new Plugin_Upgrader($skin);
                        $ok = $upgrade->install($temp,array('overwrite_package'=>false,'clear_update_cache'=>false));
                        wp_clean_plugins_cache(false);
                        $plugins = get_plugins();
                        $entry = $plugins[self::module_file($key)]??null;
                        if ($ok === true && is_array($entry)
                            && ($entry['Version']??'') === $manifest[$key]['version']
                            && !is_plugin_active(self::module_file($key))) $result = 'installed';
                        else $result = 'inspect';
                    }
                }
            }
        } catch (Throwable $e) {
            $result = 'inspect';
        } finally {
            if (is_string($temp) && is_file($temp) && !is_link($temp)) wp_delete_file($temp);
            delete_option(self::LOCK);
        }
        self::finish($result);
    }

    static function screen() {
        if (!current_user_can(self::CAP)) wp_die('Access denied.','',array('response'=>403));
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $all = get_plugins();
        $catalog = self::catalog();
        $manifest = self::manifest();
        $rows = array();
        $active = 0; $installed = 0;
        foreach ($catalog as $key=>$definition) {
            $file = self::module_file($key);
            $present = isset($all[$file]);
            $entry = $present ? $all[$file] : array();
            $enabled = $present && (is_plugin_active($file) || (is_multisite() && is_plugin_active_for_network($file)));
            if ($present) ++$installed;
            if ($enabled) ++$active;
            $rows[$key] = array('name'=>$definition[0],'present'=>$present,'active'=>$enabled,'entry'=>$entry,'related'=>$definition[1]);
        }
        echo '<div class="wrap"><h1>SparkSprint Plugin Manager</h1><p>Inventory and explicit staged installation. Active means WordPress reports activation, not proof of runtime health. Optional related modules describe planned integrations; they are not hard dependencies.</p>';
        printf('<p><strong>%d of %d expected modules installed; %d active.</strong> WordPress %s / PHP %s.</p>', $installed,count($catalog),$active,esc_html(get_bloginfo('version')),esc_html(PHP_VERSION));
        echo '<ol><li>Verify a restored staging backup and configure explicit staging opt-in.</li><li>Install a missing module from the vetted local bundle, one at a time. No automatic activation, replacement, or deletion.</li><li>Review and activate the installed module separately in WordPress Plugins after approval.</li><li>Run its functional staging tests before considering publication.</li></ol>';
        if (!self::can_install()) echo '<p><strong>Installation is locked.</strong> Review the README staging prerequisites. The inventory is still available.</p>';
        $messages = array('installed'=>'Module installed but not activated. Review it in Plugins, test on staging and activate separately only when approved.',
            'blocked'=>'Installation blocked. Inspect environment, destination and lock status; no automatic recovery.',
            'integrity'=>'Bundle did not match its trusted manifest. No installation attempted.',
            'filesystem'=>'Direct WordPress filesystem access is not available. Follow the native manual review/install path in README.',
            'failed'=>'Installation did not complete. Inspect staging before another attempt.',
            'inspect'=>'Native upgrader did not confirm the expected inactive module. Inspect staging and do not retry automatically.');
        $code = isset($_GET['ss_manager_result']) && is_string($_GET['ss_manager_result']) ? wp_unslash($_GET['ss_manager_result']) : '';
        if (isset($messages[$code])) printf('<div class="notice notice-info"><p>%s</p></div>',esc_html($messages[$code]));
        echo '<table class="widefat striped"><thead><tr><th>Module</th><th>Installed / bundled version</th><th>Activation / minimum runtime</th><th>Optional related module activation</th><th>Next step</th></tr></thead><tbody>';
        foreach ($rows as $key=>$record) {
            $entry = $record['entry'];
            $bundle = $manifest[$key]??null;
            $state = self::classify($record['present'],$record['active'],(string)($entry['RequiresWP']??''),(string)($entry['RequiresPHP']??''),get_bloginfo('version'),PHP_VERSION);
            $related = array();
            foreach ($record['related'] as $peer) $related[] = $rows[$peer]['name'] . ': ' . ($rows[$peer]['active'] ? 'active' : ($rows[$peer]['present'] ? 'inactive' : 'not installed'));
            printf('<tr><td>%s</td><td>%s / %s</td><td>%s</td><td>%s</td><td>',esc_html($record['name']),esc_html($entry['Version']??'—'),esc_html($bundle['version']??'—'),esc_html($state),esc_html($related ? implode('; ',$related) : 'None'));
            if ($record['present']) {
                echo $record['active'] ? 'Active; runtime validation is separate.' : 'Installed; review and activate separately.';
            } else {
                $reason = self::blocked($key,$bundle,$all);
                if ($reason === '' && self::verified_archive($key,$manifest) === false) $reason = 'Local bundle failed integrity check.';
                if ($reason !== '') echo esc_html($reason);
                else {
                    printf('<form method="post" action="%s"><input type="hidden" name="action" value="ss_manager_install"><input type="hidden" name="module" value="%s">',esc_url(admin_url('admin-post.php')),esc_attr($key));
                    wp_nonce_field('ss_manager_install_' . $key);
                    submit_button('Install inactive','secondary','submit',false);
                    echo '</form>';
                }
            }
            echo '</td></tr>';
        }
        echo '</tbody></table><h2>All installed WordPress plugins</h2><table class="widefat striped"><thead><tr><th>Plugin</th><th>Version</th><th>Status</th></tr></thead><tbody>';
        foreach ($all as $file=>$entry) {
            $enabled = is_plugin_active($file) || (is_multisite() && is_plugin_active_for_network($file));
            printf('<tr><td>%s</td><td>%s</td><td>%s</td></tr>',esc_html($entry['Name']??$file),esc_html($entry['Version']??''),esc_html($enabled?'Active':'Inactive'));
        }
        echo '</tbody></table></div>';
    }
}
SparkSprint_Manager::boot();
