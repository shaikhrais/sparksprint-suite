<?php
/**
 * Plugin Name: SparkSprint Customers
 * Description: Private business profiles and service status linked to existing WordPress accounts.
 * Version: 0.4.6
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: SparkSprint Media Inc.
 * Text Domain: sparksprint-customers
 */

defined('ABSPATH') || exit;
require_once __DIR__.'/brand.php';

final class SparkSprint_Customers {
    const VERSION = '0.4.6';
    const POST_TYPE = 'ss_customer_business';
    const USER_META = '_ss_customer_user_id';
    const STATUS_META = '_ss_customer_service_status';
    const SERVICE_META = '_ss_customer_current_service';

    public static function boot() {
        SparkSprint_Customer_Brand::boot();
        add_action('init', array(__CLASS__, 'register_post_type'));
        add_action('add_meta_boxes', array(__CLASS__, 'add_box'));
        add_action('save_post_' . self::POST_TYPE, array(__CLASS__, 'save'), 10, 2);
        add_action('admin_notices', array(__CLASS__, 'notice'));
        add_filter('manage_' . self::POST_TYPE . '_posts_columns', array(__CLASS__, 'columns'));
        add_action('manage_' . self::POST_TYPE . '_posts_custom_column', array(__CLASS__, 'column_content'), 10, 2);
        add_action('template_redirect', array(__CLASS__, 'private_response'), 0);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'public_style'));
        add_shortcode('sparksprint_customer', array(__CLASS__, 'shortcode'));
    }

    public static function register_post_type() {
        $caps = array_fill_keys(array(
            'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts',
            'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts',
            'delete_published_posts', 'delete_others_posts', 'edit_private_posts',
            'edit_published_posts', 'create_posts'
        ), 'manage_options');
        register_post_type(self::POST_TYPE, array(
            'labels' => array(
                'name' => __('Customer businesses', 'sparksprint-customers'),
                'singular_name' => __('Customer business', 'sparksprint-customers'),
                'add_new_item' => __('Add customer business', 'sparksprint-customers'),
                'edit_item' => __('Edit customer business', 'sparksprint-customers'),
            ),
            'public' => false,
            'publicly_queryable' => false,
            'exclude_from_search' => true,
            'show_ui' => true,
            'show_in_menu' => true,
            'show_in_rest' => false,
            'show_in_nav_menus' => false,
            'query_var' => false,
            'rewrite' => false,
            'has_archive' => false,
            'map_meta_cap' => false,
            'capabilities' => $caps,
            'supports' => array('title'),
            'menu_icon' => 'dashicons-businessperson',
        ));
    }

    public static function statuses() {
        return array(
            'onboarding' => __('Onboarding', 'sparksprint-customers'),
            'active' => __('Active', 'sparksprint-customers'),
            'paused' => __('Paused', 'sparksprint-customers'),
            'completed' => __('Completed', 'sparksprint-customers'),
        );
    }

    /** Return zero for unassigned, positive existing-safe integer, or null for invalid. */
    public static function parse_user_id($value) {
        if (is_int($value)) {
            return $value >= 0 ? $value : null;
        }
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if ($value === '' || $value === '0') {
            return 0;
        }
        if (!preg_match('/\A[1-9][0-9]*\z/', $value)) {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
        return $id === false ? null : $id;
    }

    public static function valid_status($value) {
        return is_string($value) && array_key_exists($value, self::statuses());
    }

    public static function normalize_service($value) {
        if (!is_string($value)) {
            return null;
        }
        $clean = sanitize_text_field($value);
        // Bound storage and rendering even if a client bypasses the HTML maxlength.
        return strlen($clean) <= 240 ? $clean : null;
    }

    /** Only the admin can see draft/private business records in WordPress. */
    public static function add_box() {
        add_meta_box(
            'ss_customer_business_profile',
            __('Customer profile', 'sparksprint-customers'),
            array(__CLASS__, 'render_box'),
            self::POST_TYPE, 'normal', 'high'
        );
    }

    public static function render_box($post) {
        $user_id = self::parse_user_id(get_post_meta($post->ID, self::USER_META, true));
        $status = get_post_meta($post->ID, self::STATUS_META, true);
        $service = self::normalize_service(get_post_meta($post->ID, self::SERVICE_META, true));
        if($post->ID) printf('<p><a href="%s">Review private brand preferences</a></p>',esc_url(admin_url('admin.php?page=ss-customer-brand&business='.(int)$post->ID)));
        wp_nonce_field('ss_customer_save_' . $post->ID, 'ss_customer_nonce');
        ?>
        <p><?php esc_html_e('Use the title as the business name. Enter only a short business service label and overall status. Do not enter contact, health, identity, or billing information.', 'sparksprint-customers'); ?></p>
        <p><label for="ss-customer-user"><?php esc_html_e('Existing WordPress user ID (optional)', 'sparksprint-customers'); ?></label><br>
        <input id="ss-customer-user" name="ss_customer_user_id" type="text" inputmode="numeric" pattern="[0-9]*" value="<?php echo esc_attr($user_id ? (string) $user_id : ''); ?>">
        <span class="description"><?php esc_html_e('Confirm the exact customer account in Users before assigning. To access the dedicated portal, use the SparkSprint Customer role. Leave blank to remove access. One account can be linked to one business profile.', 'sparksprint-customers'); ?></span></p>
        <p><label for="ss-customer-status"><?php esc_html_e('Current service status', 'sparksprint-customers'); ?></label><br>
        <select id="ss-customer-status" name="ss_customer_status">
            <?php foreach (self::statuses() as $key => $label) : ?>
                <option value="<?php echo esc_attr($key); ?>" <?php selected($status, $key); ?>><?php echo esc_html($label); ?></option>
            <?php endforeach; ?>
        </select></p>
        <p><label for="ss-customer-service"><?php esc_html_e('Current service (optional; business label only)', 'sparksprint-customers'); ?></label><br>
        <input class="regular-text" id="ss-customer-service" name="ss_customer_service" type="text" maxlength="120" value="<?php echo esc_attr($service ?? ''); ?>"></p>
        <p><?php esc_html_e('An assigned account can see a published or private profile. Draft, trashed or password-protected profiles are not shown. A profile never has a standalone public page.', 'sparksprint-customers'); ?></p>
        <?php
    }

    /**
     * Find exact assignments using native metadata. A final exact comparison of
     * normalized IDs is also used before returning a profile to its owner.
     */
    public static function assigned_ids($user_id, $statuses, $limit = 3) {
        if (!is_int($user_id) || $user_id <= 0) {
            return array();
        }
        return get_posts(array(
            'post_type' => self::POST_TYPE,
            'post_status' => $statuses,
            'posts_per_page' => $limit,
            'fields' => 'ids',
            'meta_key' => self::USER_META,
            'meta_value' => (string) $user_id,
            'no_found_rows' => true,
            'suppress_filters' => true,
        ));
    }

    public static function eligible_user($user_id) {
        return $user_id > 0 && get_user_by('id', $user_id)
            && (!is_multisite() || is_user_member_of_blog($user_id));
    }

    public static function exact_assigned_user($post_id) {
        // Malformed or ambiguous repeated metadata must never grant access.
        $values = get_post_meta($post_id, self::USER_META, false);
        return is_array($values) && count($values) === 1
            ? self::parse_user_id($values[0]) : null;
    }

    public static function assignment_conflict($user_id, $post_id) {
        // Check drafts/trash as well, retaining deliberate account ownership until unassigned.
        foreach (self::assigned_ids($user_id, array_values(get_post_stati()), 2) as $id) {
            if ((int) $id !== (int) $post_id) {
                return true;
            }
        }
        return false;
    }

    public static function save($post_id, $post) {
        if ($post->post_type !== self::POST_TYPE
            || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)
            || !current_user_can('manage_options') || !current_user_can('edit_post', $post_id)) {
            return;
        }
        if (!isset($_POST['ss_customer_nonce']) || !is_string($_POST['ss_customer_nonce'])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ss_customer_nonce'])), 'ss_customer_save_' . $post_id)) {
            return;
        }
        $user_id = isset($_POST['ss_customer_user_id']) && is_string($_POST['ss_customer_user_id'])
            ? self::parse_user_id(wp_unslash($_POST['ss_customer_user_id'])) : null;
        $status = isset($_POST['ss_customer_status']) && is_string($_POST['ss_customer_status'])
            ? wp_unslash($_POST['ss_customer_status']) : '';
        $service = isset($_POST['ss_customer_service']) && is_string($_POST['ss_customer_service'])
            ? self::normalize_service(wp_unslash($_POST['ss_customer_service'])) : null;
        if ($user_id === null || !self::valid_status($status) || $service === null
            || ($user_id > 0 && (!self::eligible_user($user_id) || self::assignment_conflict($user_id, $post_id)))) {
            add_filter('redirect_post_location', array(__CLASS__, 'invalid_redirect'));
            return;
        }
        // All inputs are checked first. Explicit blank removes the association.
        if ($user_id === 0) {
            delete_post_meta($post_id, self::USER_META);
        } else {
            update_post_meta($post_id, self::USER_META, $user_id);
        }
        update_post_meta($post_id, self::STATUS_META, $status);
        update_post_meta($post_id, self::SERVICE_META, $service);
    }

    public static function invalid_redirect($location) {
        return add_query_arg('ss_customer_notice', 'invalid-profile', $location);
    }

    public static function notice() {
        if (current_user_can('manage_options') && isset($_GET['ss_customer_notice'])
            && is_string($_GET['ss_customer_notice'])
            && sanitize_key(wp_unslash($_GET['ss_customer_notice'])) === 'invalid-profile') {
            echo '<div class="notice notice-warning"><p>' .
                esc_html__('Customer fields were not saved. Enter a valid existing, unassigned user ID (or blank), choose a status, and shorten the service label if necessary. The previous customer fields remain unchanged.', 'sparksprint-customers')
                . '</p></div>';
        }
    }

    public static function columns($columns) {
        $columns['ss_customer_user'] = __('Assigned user ID', 'sparksprint-customers');
        $columns['ss_customer_status'] = __('Service status', 'sparksprint-customers');
        return $columns;
    }

    public static function column_content($column, $post_id) {
        if ($column === 'ss_customer_user') {
            $id = self::parse_user_id(get_post_meta($post_id, self::USER_META, true));
            echo $id ? esc_html((string) $id) : esc_html__('Unassigned', 'sparksprint-customers');
        } elseif ($column === 'ss_customer_status') {
            $status = get_post_meta($post_id, self::STATUS_META, true);
            echo self::valid_status($status)
                ? esc_html(self::statuses()[$status])
                : esc_html__('Not configured', 'sparksprint-customers');
        }
    }

    /**
     * Logged-in front-end responses may contain account-specific material.
     * Signal compatible WordPress page caches and discourage intermediary caches.
     * Host/CDN caches must additionally be configured to exclude the portal.
     */
    public static function private_response() {
        if (is_user_logged_in()) {
            if (!defined('DONOTCACHEPAGE')) {
                define('DONOTCACHEPAGE', true);
            }
            nocache_headers();
        }
    }

    public static function public_style() {
        wp_enqueue_style('sparksprint-customers', plugin_dir_url(__FILE__) . 'assets/customer.css', array(), self::VERSION);
    }

    /** Resolve from authenticated identity only. Never use shortcode or URL IDs. */
    private static function current_business_post() {
        if (!is_user_logged_in()) {
            return null;
        }
        $user_id = (int) get_current_user_id();
        if (!self::eligible_user($user_id)) {
            return null;
        }
        $ids = self::assigned_ids($user_id, array('publish', 'private'), 2);
        if (count($ids) !== 1) {
            return null; // Ambiguous or absent assignment must fail closed.
        }
        $post = get_post((int) $ids[0]);
        if (!$post || $post->post_type !== self::POST_TYPE
            || !in_array($post->post_status, array('publish', 'private'), true)
            || $post->post_password !== ''
            || self::exact_assigned_user($post->ID) !== $user_id) {
            return null;
        }
        $status = get_post_meta($post->ID, self::STATUS_META, true);
        if (!self::valid_status($status)) {
            return null;
        }
        return $post;
    }

    /**
     * Canonical business ID for the authenticated account, or zero if unresolved.
     * Callers must separately enforce their purpose-specific roles and actions.
     */
    public static function current_business_id() {
        $post = self::current_business_post();
        return $post ? (int) $post->ID : 0;
    }

    public static function brand_state($business_id) {return SparkSprint_Customer_Brand::state($business_id);}
    public static function approved_brand_fingerprint($business_id) {return SparkSprint_Customer_Brand::approved_fingerprint($business_id);}

    public static function current_business() {
        $post = self::current_business_post();
        if (!$post) {
            return null;
        }
        $status = get_post_meta($post->ID, self::STATUS_META, true);
        if (!self::valid_status($status)) {
            return null;
        }
        return array(
            'business' => $post->post_title,
            'status' => self::statuses()[$status],
            'service' => self::normalize_service(get_post_meta($post->ID, self::SERVICE_META, true)) ?? '',
        );
    }

    public static function shortcode($atts = array(), $content = null) {
        if (!is_user_logged_in()) {
            return '<p>' . esc_html__('Please sign in to your existing customer account.', 'sparksprint-customers') . '</p>';
        }
        $profile = self::current_business();
        if ($profile === null) {
            return '<p>' . esc_html__('Your business profile is not available. Please contact SparkSprint support.', 'sparksprint-customers') . '</p>';
        }
        return '<section class="ss-customer-profile"><h2>' . esc_html(__('Your business', 'sparksprint-customers')) . '</h2>'
            . '<dl><dt>' . esc_html(__('Business name', 'sparksprint-customers')) . '</dt><dd>' . esc_html($profile['business']) . '</dd>'
            . '<dt>' . esc_html(__('Service status', 'sparksprint-customers')) . '</dt><dd>' . esc_html($profile['status']) . '</dd>'
            . '<dt>' . esc_html(__('Current service', 'sparksprint-customers')) . '</dt><dd>'
            . esc_html($profile['service'] !== '' ? $profile['service'] : __('Not specified', 'sparksprint-customers'))
            . '</dd></dl></section>';
    }
}

SparkSprint_Customers::boot();
require_once __DIR__.'/onboarding.php';
SparkSprint_Customer_Onboarding::boot();

require_once __DIR__.'/handover.php';
SparkSprint_Customer_Handover::boot();

require_once __DIR__.'/account-management.php';
