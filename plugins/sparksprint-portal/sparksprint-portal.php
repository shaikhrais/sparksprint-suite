<?php
/**
 * Plugin Name: SparkSprint Portal
 * Description: WordPress-authenticated role-based workspace and opt-in dashboard navigation restriction.
 * Version: 0.1.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 */
defined('ABSPATH') || exit;

final class SparkSprint_Portal {
    const CUSTOMER_ROLE = 'sparksprint_customer';

    public static function boot() {
        add_action('template_redirect', array(__CLASS__, 'serve'), 0);
        add_action('admin_init', array(__CLASS__, 'restrict_admin'), 1);
        add_filter('login_redirect', array(__CLASS__, 'login_redirect'), 20, 3);
        add_filter('show_admin_bar', array(__CLASS__, 'admin_bar'));
        add_filter('sparksprint_sales_workspace_url', array(__CLASS__, 'sales_url'));
    }

    public static function install($network_wide = false) {
        if ($network_wide && is_multisite()) {
            wp_die('Activate SparkSprint Portal individually on each site.');
        }
        add_role(self::CUSTOMER_ROLE, 'SparkSprint Customer', array('read' => true));
    }

    public static function url() {
        return add_query_arg('ss_portal', '1', home_url('/'));
    }

    public static function role($user) {
        if (!$user instanceof WP_User || !$user->exists()) return 'guest';
        if (user_can($user, 'manage_options') || is_super_admin($user->ID)) return 'administrator';
        if (user_can($user, 'sparksprint_sales_manage')) return 'sales_manager';
        if (user_can($user, 'sparksprint_sales_work')) return 'sales_agent';
        if (in_array(self::CUSTOMER_ROLE, $user->roles, true)) return 'customer';
        return 'other';
    }

    public static function restricted($user) {
        // Explicit deployment opt-in. Keep other WordPress roles and administrators unchanged.
        if (!defined('SPARKSPRINT_RESTRICT_WP_ADMIN') || SPARKSPRINT_RESTRICT_WP_ADMIN !== true) return false;
        $role = self::role($user);
        if (in_array($role, array('sales_agent', 'sales_manager'), true)) return class_exists('SparkSprint_Sales');
        return $role === 'customer' && class_exists('SparkSprint_Customers');
    }

    public static function login_redirect($redirect, $requested, $user) {
        return self::restricted($user) ? self::url() : $redirect;
    }

    public static function restrict_admin() {
        if (!is_user_logged_in() || !self::restricted(wp_get_current_user())) return;
        // Core form and AJAX handlers retain their own capability and nonce checks.
        global $pagenow;
        if (wp_doing_ajax() || $pagenow === 'admin-post.php') return;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            wp_die('Use your assigned workspace.', '', array('response' => 403));
        }
        wp_safe_redirect(self::url(), 302);
        exit;
    }

    public static function admin_bar($show) {
        return self::restricted(wp_get_current_user()) ? false : $show;
    }

    public static function sales_url($url) {
        $role = self::role(wp_get_current_user());
        return in_array($role, array('sales_agent', 'sales_manager'), true) ? self::url() : $url;
    }

    public static function serve() {
        if (!isset($_GET['ss_portal']) || $_GET['ss_portal'] !== '1') return;
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow', true);
        if (!is_user_logged_in()) {
            get_header();
            echo '<main class="ss-portal"><h1>SparkSprint sign in</h1>';
            wp_login_form(array('redirect' => self::url()));
            echo '<p><a href="' . esc_url(wp_lostpassword_url(self::url())) . '">Reset password</a></p></main>';
            get_footer();
            exit;
        }
        $role = self::role(wp_get_current_user());
        get_header();
        echo '<main class="ss-portal"><h1>SparkSprint workspace</h1><p><a href="' . esc_url(wp_logout_url(self::url())) . '">Sign out</a></p>';
        if ($role === 'administrator') {
            echo '<h2>Administration</h2><p><a href="' . esc_url(admin_url()) . '">WordPress administration and recovery</a></p>';
        } elseif (in_array($role, array('sales_agent', 'sales_manager'), true) && class_exists('SparkSprint_Sales')) {
            SparkSprint_Sales::screen();
        } elseif ($role === 'customer' && shortcode_exists('sparksprint_customer')) {
            echo do_shortcode('[sparksprint_customer]');
        } else {
            echo '<p>No workspace is assigned to this account. Contact your administrator.</p>';
        }
        echo '</main>';
        get_footer();
        exit;
    }
}
register_activation_hook(__FILE__, array('SparkSprint_Portal', 'install'));
SparkSprint_Portal::boot();
