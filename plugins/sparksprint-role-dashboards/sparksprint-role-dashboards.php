<?php
/**
 * Plugin Name: SparkSprint Role Dashboards
 * Description: Native HTML5 role-specific overview widgets for the SparkSprint Portal. Uses actual scoped module data.
 * Version: 0.2.4
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 */
defined('ABSPATH') || exit;
final class SparkSprint_Role_Dashboards {
    const VERSION='0.2.4';
    static function install() {
        add_role('sparksprint_delivery_staff','SparkSprint Service Delivery Staff',['read'=>true,'sparksprint_delivery_work'=>true]);
    }
    static function boot() {
        add_action('init',[__CLASS__,'install']);
        add_action('wp_enqueue_scripts',[__CLASS__,'styles']);
        add_action('sparksprint_portal_dashboard',[__CLASS__,'render'],10,1);
    }
    static function styles() {
        if (class_exists('SparkSprint_Portal') && SparkSprint_Portal::is_portal_request() && is_user_logged_in()) {
            wp_enqueue_style('sparksprint-role-dashboards',plugin_dir_url(__FILE__).'assets/dashboard.css',[],self::VERSION);
        }
    }
    static function renderer($role) {
        return ['administrator'=>'admin','sales_agent'=>'caller','sales_manager'=>'manager','customer'=>'customer','delivery_staff'=>'delivery'][$role]??null;
    }
    static function render($role) {
        // No role selection from query, POST or a supplied user ID. The actual authenticated identity controls access.
        if (!is_user_logged_in() || !class_exists('SparkSprint_Portal') || !SparkSprint_Portal::is_portal_request()) return;
        $actual=SparkSprint_Portal::role(wp_get_current_user());
        if ($role!==$actual || ($actual==='administrator' && SparkSprint_Portal::admin_view()!=='admin')) return;
        $name=self::renderer($actual); if (!$name) return;
        require_once __DIR__.'/views/'.$name.'.php';
        $render='sparksprint_dashboard_'.$name;
        if (!function_exists($render)) return;
        $html=$render(); if (!is_string($html) || $html==='') return;
        echo '<section class="ssrd" id="ssrd-overview" aria-label="Your actual dashboard">';
        // Local illustrations are static inline SVG assets, without tracking or external requests.
        echo '<header class="ssrd-hero"><div><p class="ssrd-eyebrow">SparkSprint · Private workspace</p><h2>Your dashboard</h2><p>Live business records, role-specific access and clearly marked unavailable metrics.</p></div><svg aria-hidden="true" viewBox="0 0 120 80" class="ssrd-hero-art"><rect x="6" y="15" width="98" height="56" rx="10" fill="#fff" opacity=".15"/><path d="M20 59V44h13v15m8 0V34h13v25m8 0V23h13v36m7 0V9h13v50" fill="none" stroke="#d4f8ff" stroke-width="5" stroke-linejoin="round"/><circle cx="107" cy="12" r="9" fill="#71efc8"/></svg></header>';
        echo $html; // Each fixed role renderer controls escaping and its own authorization.
        if ($actual==='administrator') { SparkSprint_Dashboard_Users::render(); SparkSprint_Customer_Billing::render_admin(); }
        if ($actual==='customer') { SparkSprint_Dashboard_Requests::render(); SparkSprint_Customer_Projects::render(); SparkSprint_Customer_Billing::render_customer(); }
        echo '</section>';
    }
}
require_once __DIR__.'/customer-requests.php';
require_once __DIR__.'/customer-projects.php';
require_once __DIR__.'/admin-users.php';
require_once __DIR__.'/customer-billing.php';
require_once __DIR__.'/views/delivery.php';
register_activation_hook(__FILE__,[SparkSprint_Role_Dashboards::class,'install']);
SparkSprint_Role_Dashboards::boot();
