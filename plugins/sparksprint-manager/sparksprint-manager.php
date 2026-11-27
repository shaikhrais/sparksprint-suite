<?php
/**
 * Plugin Name: SparkSprint Plugin Manager
 * Description: Read-only administrator inventory for SparkSprint modules, versions, activation and compatibility.
 * Version: 0.1.0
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

    static function boot() { add_action('admin_menu',array(__CLASS__,'menu')); }
    static function menu() {
        add_management_page('SparkSprint Plugin Manager','SparkSprint Plugin Manager',self::CAP,self::SLUG,array(__CLASS__,'screen'));
    }

    static function catalog() {
        // Modules are independently installable. Related modules indicate optional integration,
        // not a declared hard requirement. No install, activation or update occurs here.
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
        );
    }

    static function classify($installed,$active,$requires_wp,$requires_php,$wp_version,$php_version) {
        if (!$installed) return 'Not installed';
        if (($requires_wp !== '' && version_compare($wp_version,$requires_wp,'<')) ||
            ($requires_php !== '' && version_compare($php_version,$requires_php,'<'))) return 'Version mismatch';
        return $active ? 'Active (runtime not tested)' : 'Installed, inactive';
    }

    static function screen() {
        if (!current_user_can(self::CAP)) wp_die('Access denied.','',array('response'=>403));
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $all = get_plugins();
        $catalog = self::catalog();
        $rows = array();
        $active = 0; $installed = 0;
        foreach ($catalog as $key=>$definition) {
            $slug = 'sparksprint-' . $key;
            $file = $slug . '/' . $slug . '.php';
            $present = isset($all[$file]);
            $entry = $present ? $all[$file] : array();
            $enabled = $present && (is_plugin_active($file) || (is_multisite() && is_plugin_active_for_network($file)));
            if ($present) ++$installed;
            if ($enabled) ++$active;
            $rows[$key] = array('name'=>$definition[0],'present'=>$present,'active'=>$enabled,'entry'=>$entry,'related'=>$definition[1]);
        }
        echo '<div class="wrap"><h1>SparkSprint Plugin Manager</h1><p>Read-only inventory. Active means WordPress reports activation, not proof of runtime health. Optional related modules are implementation planning references, not hard dependencies. This screen cannot install, update, activate, deactivate, delete or send data.</p>';
        printf('<p><strong>%d of %d expected modules installed; %d active.</strong> WordPress %s / PHP %s.</p>', $installed,count($catalog),$active,esc_html(get_bloginfo('version')),esc_html(PHP_VERSION));
        echo '<table class="widefat striped"><thead><tr><th>Module</th><th>Version</th><th>Activation / minimum runtime</th><th>Optional related module activation</th></tr></thead><tbody>';
        foreach ($rows as $key=>$record) {
            $entry = $record['entry'];
            $state = self::classify($record['present'],$record['active'],(string)($entry['RequiresWP']??''),(string)($entry['RequiresPHP']??''),get_bloginfo('version'),PHP_VERSION);
            $related = array();
            foreach ($record['related'] as $peer) $related[] = $rows[$peer]['name'] . ': ' . ($rows[$peer]['active'] ? 'active' : ($rows[$peer]['present'] ? 'inactive' : 'not installed'));
            printf('<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',esc_html($record['name']),esc_html($entry['Version']??'—'),esc_html($state),esc_html($related ? implode('; ',$related) : 'None'));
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
