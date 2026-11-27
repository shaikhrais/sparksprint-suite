<?php
/**
 * Plugin Name: SparkSprint Portal
 * Description: WordPress-authenticated role-based workspace and opt-in dashboard navigation restriction.
 * Version: 0.1.3
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 */
defined('ABSPATH') || exit;

final class SparkSprint_Portal {
    const CUSTOMER_ROLE = 'sparksprint_customer';
    const VERSION = '0.1.3';

    public static function boot() {
        add_action('template_redirect', array(__CLASS__, 'serve'), 0);
        add_action('admin_init', array(__CLASS__, 'restrict_admin'), 1);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_portal_styles'));
        add_action('login_enqueue_scripts', array(__CLASS__, 'enqueue_native_login_styles'));
        add_filter('login_headerurl', array(__CLASS__, 'login_header_url'));
        add_filter('login_headertext', array(__CLASS__, 'login_header_text'));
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

    public static function role_label($user) {
        $labels = array(
            'administrator' => 'Administrator',
            'sales_manager' => 'Sales Manager',
            'sales_agent' => 'Sales Staff',
            'customer' => 'Customer',
            'other' => 'Unassigned',
            'guest' => 'Guest',
        );
        return $labels[self::role($user)] ?? 'Unassigned';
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

    public static function is_portal_request() {
        return isset($_GET['ss_portal']) && $_GET['ss_portal'] === '1';
    }

    public static function enqueue_portal_styles() {
        if (!self::is_portal_request()) return;
        wp_enqueue_style('sparksprint-portal', plugin_dir_url(__FILE__) . 'assets/portal.css', array(), self::VERSION);
    }

    // Scope wp-login.php styling to the portal's exact, same-site return URL.
    // Regular administrator login/recovery routes remain untouched.
    public static function is_native_portal_login() {
        return isset($_REQUEST['redirect_to']) && is_string($_REQUEST['redirect_to']) &&
            wp_unslash($_REQUEST['redirect_to']) === self::url();
    }

    public static function login_header_url($url) {
        return self::is_native_portal_login() ? self::url() : $url;
    }

    public static function login_header_text($text) {
        return self::is_native_portal_login() ? 'SparkSprint sign in' : $text;
    }

    public static function enqueue_native_login_styles() {
        if (!self::is_native_portal_login()) return;
        wp_enqueue_style('sparksprint-portal-native-login', plugin_dir_url(__FILE__) . 'assets/native-login.css', array('login'), self::VERSION);
        $logo_id = absint(get_theme_mod('custom_logo'));
        $logo = $logo_id ? wp_get_attachment_image_url($logo_id, 'full') : false;
        // Verified existing first-party brand media; do not copy or fetch it from PHP.
        if (!$logo && strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST)) === 'sparksprint.ca') {
            $logo = 'https://sparksprint.ca/wp-content/uploads/2023/12/logo-1-3.png';
        }
        // Existing local site logo only. Conservative URL characters keep inline CSS inert.
        // Native login retains its accessible text fallback when no logo is configured.
        if (is_string($logo) && preg_match('#\Ahttps?://[A-Za-z0-9._~:/%?=&+-]+\z#D', $logo) &&
            wp_parse_url($logo, PHP_URL_HOST) === wp_parse_url(home_url('/'), PHP_URL_HOST)) {
            wp_add_inline_style('sparksprint-portal-native-login', '.login h1 a{background-image:url("' . $logo . '");background-size:contain;width:220px;max-width:100%;height:84px;overflow:hidden;text-indent:-9999px;}');
        }
    }

    // Admin preview is a presentation choice only, never a role switch.
    public static function admin_view() {
        if (!is_user_logged_in() || self::role(wp_get_current_user()) !== 'administrator') return null;
        $requested = isset($_GET['ss_view']) && is_string($_GET['ss_view']) ? wp_unslash($_GET['ss_view']) : '';
        return in_array($requested, array('admin', 'staff', 'customer'), true) ? $requested : 'admin';
    }

    private static function admin_navigation($view) {
        echo '<nav aria-label="Administrator workspace views" class="ss-portal__view-nav">';
        foreach (array('admin'=>'Admin', 'staff'=>'Staff preview', 'customer'=>'Customer preview') as $key=>$label) {
            printf('<a href="%s"%s>%s</a>', esc_url(add_query_arg('ss_view', $key, self::url())),
                $view === $key ? ' aria-current="page"' : '', esc_html($label));
        }
        $view_labels = array('admin'=>'Admin', 'staff'=>'Staff preview', 'customer'=>'Customer preview');
        echo '</nav><p class="ss-portal__identity"><span class="ss-portal__view-label">Viewing: ' . esc_html($view_labels[$view]) . '</span> Preview changes the displayed layout, not your account or permissions.</p>';
    }

    private static function render_admin_workspace() {
        // Recheck authenticated identity so this renderer cannot be used as a separate access path.
        $view = self::admin_view();
        if ($view === null) return;
        self::admin_navigation($view);
        if ($view === 'staff') {
            echo '<section class="ss-portal__card" aria-labelledby="ss-portal-preview-title"><p class="ss-portal__eyebrow">Read-only administrator preview</p><h2 id="ss-portal-preview-title">Staff workspace preview</h2><p>Staff see only work assigned to their account. This preview contains no actual assignments or staff records and cannot save or send anything.</p><div class="ss-portal__preview-grid"><article class="ss-portal__preview-card"><h3>Assigned work</h3><p>No assignments displayed in preview.</p></article><article class="ss-portal__preview-card"><h3>Follow-up and activity</h3><p>No account activity displayed in preview.</p></article></div></section>';
        } elseif ($view === 'customer') {
            echo '<section class="ss-portal__card" aria-labelledby="ss-portal-preview-title"><p class="ss-portal__eyebrow">Read-only administrator preview</p><h2 id="ss-portal-preview-title">Customer workspace preview</h2><p>Customers see their own assigned business profile. This preview contains no actual customer information and cannot change records.</p><div class="ss-portal__preview-grid"><article class="ss-portal__preview-card"><h3>Your business</h3><p>No customer selected or displayed in preview.</p></article><article class="ss-portal__preview-card"><h3>Current service and status</h3><p>No service records displayed in preview.</p></article></div></section>';
        } else {
            echo '<section class="ss-portal__card" aria-labelledby="ss-portal-admin-title"><h2 id="ss-portal-admin-title">Administration</h2><p>Manage your WordPress site and recovery options, and open the actual management modules with your existing administrator permissions.</p><p><a class="ss-portal__button" href="' . esc_url(admin_url()) . '">WordPress administration and recovery</a></p><div class="ss-portal__preview-grid">';
            echo '<article class="ss-portal__preview-card"><h3>Sales and staff management</h3>';
            if (class_exists('SparkSprint_Sales') && current_user_can(SparkSprint_Sales::WORK_CAP)) {
                echo '<p><a class="ss-portal__button ss-portal__button--outline" href="' . esc_url(add_query_arg('page', SparkSprint_Sales::PAGE, admin_url('admin.php'))) . '">Open Sales administration</a></p>';
            } else {
                echo '<p>Sales module unavailable or not assigned to this account.</p>';
            }
            echo '</article><article class="ss-portal__preview-card"><h3>Customer management</h3>';
            if (class_exists('SparkSprint_Customers') && post_type_exists(SparkSprint_Customers::POST_TYPE) && current_user_can('manage_options')) {
                echo '<p><a class="ss-portal__button ss-portal__button--outline" href="' . esc_url(add_query_arg('post_type', SparkSprint_Customers::POST_TYPE, admin_url('edit.php'))) . '">Open Customers administration</a></p>';
            } else {
                echo '<p>Customers module unavailable or not assigned to this account.</p>';
            }
            echo '</article></div></section>';
        }
    }

    public static function render_view() {
        echo '<main class="ss-portal" id="ss-portal-main"><div class="ss-portal__container">';
        if (!is_user_logged_in()) {
            echo '<div class="ss-portal__login-grid"><section class="ss-portal__intro" aria-labelledby="ss-portal-title">';
            echo '<p class="ss-portal__eyebrow">SparkSprint Media · Client and team access</p><h1 id="ss-portal-title">Welcome to SparkSprint</h1><p>Sign in to your assigned workspace to view your business or manage your work.</p>';
            echo '<p>Your account is assigned by the SparkSprint team. If you need access, contact your administrator.</p></section>';
            echo '<section class="ss-portal__card ss-portal__login-card" aria-labelledby="ss-portal-login-title"><h2 id="ss-portal-login-title">Sign in</h2>';
            wp_login_form(array(
                'redirect' => self::url(),
                'form_id' => 'ss-portal-loginform',
                'label_username' => 'Username or email address',
                'label_password' => 'Password',
                'label_log_in' => 'Sign in',
                'id_username' => 'ss-portal-user-login',
                'id_password' => 'ss-portal-user-pass',
                'id_remember' => 'ss-portal-remember',
                'id_submit' => 'ss-portal-submit'
            ));
            echo '<p class="ss-portal__recovery"><a href="' . esc_url(wp_lostpassword_url(self::url())) . '">Forgot your password? Reset password</a></p></section></div></div></main>';
            return;
        }
        $role = self::role(wp_get_current_user());
        echo '<div class="ss-portal__workspace-header"><div><p class="ss-portal__eyebrow">SparkSprint Media · Assigned workspace</p><h1>SparkSprint workspace</h1><p><span class="ss-portal__role-badge">Signed in as: ' . esc_html(self::role_label(wp_get_current_user())) . '</span></p><p>Access the tools available to your account.</p></div><p><a class="ss-portal__button ss-portal__button--outline" href="' . esc_url(wp_logout_url(self::url())) . '">Sign out</a></p></div>';
        if ($role === 'administrator') {
            self::render_admin_workspace();
        } elseif (in_array($role, array('sales_agent', 'sales_manager'), true) && class_exists('SparkSprint_Sales')) {
            echo '<section class="ss-portal__card ss-portal__workspace-card" aria-label="Sales workspace">';
            SparkSprint_Sales::screen();
            echo '</section>';
        } elseif ($role === 'customer' && shortcode_exists('sparksprint_customer')) {
            echo '<section class="ss-portal__card ss-portal__workspace-card" aria-label="Customer workspace">' . do_shortcode('[sparksprint_customer]') . '</section>';
        } else {
            echo '<section class="ss-portal__card"><h2>Workspace access</h2><p>No workspace is assigned to this account. Contact your administrator.</p></section>';
        }
        echo '</div></main>';
    }

    public static function serve() {
        if (!self::is_portal_request()) return;
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow', true);
        get_header();
        self::render_view();
        get_footer();
        exit;
    }
}
register_activation_hook(__FILE__, array('SparkSprint_Portal', 'install'));
SparkSprint_Portal::boot();
