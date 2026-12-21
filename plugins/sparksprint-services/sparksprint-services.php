<?php
/**
 * Plugin Name: SparkSprint Services
 * Description: Independent service-package catalog with administrator-managed pricing, public listing, and consultation links.
 * Version: 0.2.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: SparkSprint Media Inc.
 * Text Domain: sparksprint-services
 */

defined('ABSPATH') || exit;

final class SparkSprint_Services {
    const VERSION = '0.2.0';
    const POST_TYPE = 'ss_service_package';
    const PRICE_META = '_ss_services_price_cents';
    const CADENCE_META = '_ss_services_billing_cadence';
    const SEED_META = '_ss_services_sample_key';
    const URL_OPTION = 'sparksprint_services_consultation_url';
    const MAX_CENTS = 99999999;

    public static function boot() {
        add_action('init', array(__CLASS__, 'register_post_type'));
        add_action('add_meta_boxes', array(__CLASS__, 'add_package_box'));
        add_action('save_post_' . self::POST_TYPE, array(__CLASS__, 'save_package'), 10, 2);
        add_action('admin_menu', array(__CLASS__, 'admin_menu'));
        add_action('admin_init', array(__CLASS__, 'register_settings'));
        add_action('admin_post_sparksprint_services_seed', array(__CLASS__, 'seed_samples'));
        add_action('admin_notices', array(__CLASS__, 'admin_notice'));
        add_filter('manage_' . self::POST_TYPE . '_posts_columns', array(__CLASS__, 'columns'));
        add_action('manage_' . self::POST_TYPE . '_posts_custom_column', array(__CLASS__, 'column_content'), 10, 2);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'public_style'));
        add_shortcode('sparksprint_services', array(__CLASS__, 'shortcode'));
        add_shortcode('sparksprint_social_landing', array(__CLASS__, 'social_landing'));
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
                'name' => __('Service packages', 'sparksprint-services'),
                'singular_name' => __('Service package', 'sparksprint-services'),
                'add_new_item' => __('Add service package', 'sparksprint-services'),
                'edit_item' => __('Edit service package', 'sparksprint-services'),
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
            'map_meta_cap' => false,
            'capabilities' => $caps,
            'supports' => array('title', 'editor', 'page-attributes'),
            'menu_icon' => 'dashicons-portfolio',
            'has_archive' => false,
        ));
    }

    /** Convert a plain positive decimal dollar amount to integer cents, without floating point. */
    public static function parse_amount($value) {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if (!preg_match('/\A([0-9]{1,6})(?:\.([0-9]{1,2}))?\z/', $value, $matches)) {
            return null;
        }
        $fraction = isset($matches[2]) ? str_pad($matches[2], 2, '0') : '00';
        $cents = (int) $matches[1] * 100 + (int) $fraction;
        return $cents > 0 && $cents <= self::MAX_CENTS ? $cents : null;
    }

    public static function valid_stored_cents($value) {
        if (is_int($value)) {
            return $value > 0 && $value <= self::MAX_CENTS ? $value : null;
        }
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]{0,7}\z/', $value)) {
            return null;
        }
        $cents = (int) $value;
        return $cents <= self::MAX_CENTS ? $cents : null;
    }

    public static function valid_cadence($value) {
        return is_string($value) && in_array($value, array('monthly', 'one-time'), true);
    }

    public static function dollar_amount($cents) {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    public static function price_text($cents, $cadence) {
        $amount = number_format_i18n(intdiv($cents, 100), 0) . '.' . sprintf('%02d', $cents % 100);
        return '$' . $amount . ' CAD ' . ($cadence === 'monthly'
            ? __('per month', 'sparksprint-services')
            : __('one-time', 'sparksprint-services'));
    }

    public static function add_package_box() {
        add_meta_box(
            'ss_services_pricing',
            __('Package pricing', 'sparksprint-services'),
            array(__CLASS__, 'package_box'),
            self::POST_TYPE,
            'normal',
            'high'
        );
    }

    public static function package_box($post) {
        $cents = self::valid_stored_cents(get_post_meta($post->ID, self::PRICE_META, true));
        $cadence = get_post_meta($post->ID, self::CADENCE_META, true);
        wp_nonce_field('ss_services_save_' . $post->ID, 'ss_services_nonce');
        ?>
        <p><label for="ss-services-price"><?php esc_html_e('Price (CAD dollars)', 'sparksprint-services'); ?></label><br>
        <input id="ss-services-price" name="ss_services_price" type="text" inputmode="decimal" required pattern="[0-9]{1,6}(\.[0-9]{1,2})?" value="<?php echo esc_attr($cents === null ? '' : self::dollar_amount($cents)); ?>" placeholder="299.00"></p>
        <p><label for="ss-services-cadence"><?php esc_html_e('Billing period', 'sparksprint-services'); ?></label><br>
        <select id="ss-services-cadence" name="ss_services_cadence">
            <option value="monthly" <?php selected($cadence, 'monthly'); ?>><?php esc_html_e('Monthly', 'sparksprint-services'); ?></option>
            <option value="one-time" <?php selected($cadence, 'one-time'); ?>><?php esc_html_e('One-time', 'sparksprint-services'); ?></option>
        </select></p>
        <p><?php esc_html_e('Only published packages with a valid price and period appear in the public catalog. The description is displayed as plain text. Set page order to control the listing.', 'sparksprint-services'); ?></p>
        <?php
    }

    public static function save_package($post_id, $post) {
        if ($post->post_type !== self::POST_TYPE
            || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)
            || !current_user_can('manage_options') || !current_user_can('edit_post', $post_id)) {
            return;
        }
        if (!isset($_POST['ss_services_nonce']) || !is_string($_POST['ss_services_nonce'])
            || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ss_services_nonce'])), 'ss_services_save_' . $post_id)) {
            return;
        }
        $price = isset($_POST['ss_services_price']) && is_string($_POST['ss_services_price'])
            ? self::parse_amount(wp_unslash($_POST['ss_services_price'])) : null;
        $cadence = isset($_POST['ss_services_cadence']) && is_string($_POST['ss_services_cadence'])
            ? wp_unslash($_POST['ss_services_cadence']) : '';
        if ($price === null || !self::valid_cadence($cadence)) {
            add_filter('redirect_post_location', array(__CLASS__, 'invalid_price_redirect'));
            return; // Preserve prior valid pricing; invalid/missing pricing is never rendered.
        }
        update_post_meta($post_id, self::PRICE_META, $price);
        update_post_meta($post_id, self::CADENCE_META, $cadence);
    }

    public static function invalid_price_redirect($location) {
        return add_query_arg('ss_services_notice', 'invalid-price', $location);
    }

    public static function admin_notice() {
        if (!current_user_can('manage_options') || !isset($_GET['ss_services_notice'])
            || !is_string($_GET['ss_services_notice'])) {
            return;
        }
        $notice = sanitize_key(wp_unslash($_GET['ss_services_notice']));
        $messages = array(
            'invalid-price' => __('Pricing was not saved. Enter a positive CAD amount (up to 999999.99) and choose a supported billing period. The previous valid price, if any, remains unchanged.', 'sparksprint-services'),
            'samples-created' => __('Sample drafts created or already present. Review their scope and pricing before publishing.', 'sparksprint-services'),
            'samples-partial' => __('One or more sample drafts could not be created. Review existing drafts and retry if needed.', 'sparksprint-services'),
        );
        if (isset($messages[$notice])) {
            $class = $notice === 'samples-created' ? 'notice notice-success' : 'notice notice-warning';
            echo '<div class="' . esc_attr($class) . '"><p>' . esc_html($messages[$notice]) . '</p></div>';
        }
    }

    public static function columns($columns) {
        $columns['ss_services_pricing'] = __('Pricing', 'sparksprint-services');
        return $columns;
    }

    public static function column_content($column, $post_id) {
        if ($column !== 'ss_services_pricing') {
            return;
        }
        $cents = self::valid_stored_cents(get_post_meta($post_id, self::PRICE_META, true));
        $cadence = get_post_meta($post_id, self::CADENCE_META, true);
        echo $cents === null || !self::valid_cadence($cadence)
            ? esc_html__('Missing or invalid pricing', 'sparksprint-services')
            : esc_html(self::price_text($cents, $cadence));
    }

    public static function admin_menu() {
        add_submenu_page(
            'edit.php?post_type=' . self::POST_TYPE,
            __('Service catalog settings', 'sparksprint-services'),
            __('Catalog settings', 'sparksprint-services'),
            'manage_options',
            'sparksprint-services-settings',
            array(__CLASS__, 'settings_page')
        );
    }

    public static function register_settings() {
        register_setting('sparksprint_services_settings', self::URL_OPTION, array(
            'type' => 'string',
            'sanitize_callback' => array(__CLASS__, 'sanitize_consultation_url'),
            'default' => '',
            'show_in_rest' => false,
        ));
    }

    /** Accept same-site paths or HTTPS URLs; reject credentials, whitespace and malformed values. */
    public static function normalize_consultation_url($value) {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $value)) {
            return null;
        }
        if ($value[0] === '/' && substr($value, 0, 2) !== '//') {
            $value = home_url($value);
        }
        $parts = wp_parse_url($value);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])
            || strtolower($parts['scheme']) !== 'https'
            || isset($parts['user']) || isset($parts['pass'])
            || !filter_var($value, FILTER_VALIDATE_URL)) {
            return null;
        }
        $safe = esc_url_raw($value, array('https'));
        return $safe !== '' ? $safe : null;
    }

    public static function sanitize_consultation_url($value) {
        $safe = self::normalize_consultation_url($value);
        if ($safe === null) {
            add_settings_error(self::URL_OPTION, 'ss_services_invalid_url', __('Enter a valid HTTPS consultation link or an HTTPS site-relative path (for example, /contact/). Existing settings were not changed.', 'sparksprint-services'));
            return get_option(self::URL_OPTION, '');
        }
        return $safe;
    }

    public static function settings_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'sparksprint-services'));
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Service catalog settings', 'sparksprint-services'); ?></h1>
            <?php settings_errors(self::URL_OPTION); ?>
            <form method="post" action="options.php">
                <?php settings_fields('sparksprint_services_settings'); ?>
                <p><label for="ss-services-consultation-url"><?php esc_html_e('Consultation URL (optional)', 'sparksprint-services'); ?></label></p>
                <input class="regular-text" id="ss-services-consultation-url" name="<?php echo esc_attr(self::URL_OPTION); ?>" type="text" value="<?php echo esc_attr(get_option(self::URL_OPTION, '')); ?>" placeholder="/contact/">
                <p class="description"><?php esc_html_e('Enter an HTTPS link or a path on this HTTPS site. An empty field hides the consultation buttons until you configure a real destination.', 'sparksprint-services'); ?></p>
                <?php submit_button(); ?>
            </form>
            <h2><?php esc_html_e('Public catalog', 'sparksprint-services'); ?></h2>
            <p><?php esc_html_e('Add a shortcode block to a page:', 'sparksprint-services'); ?> <code>[sparksprint_services]</code></p>
            <h2><?php esc_html_e('Proposed sample packages', 'sparksprint-services'); ?></h2>
            <p><?php esc_html_e('Optional: create Starter ($299/month), Growth ($599/month), and Premium ($999/month) as drafts only. They are not customer-facing until you explicitly publish them.', 'sparksprint-services'); ?></p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="sparksprint_services_seed">
                <?php wp_nonce_field('ss_services_seed_samples'); ?>
                <?php submit_button(__('Create sample drafts', 'sparksprint-services'), 'secondary'); ?>
            </form>
        </div>
        <?php
    }

    public static function sample_definitions() {
        return array(
            'starter' => array('title' => 'Starter', 'cents' => 29900, 'description' => '4 branded posts per month on one social channel. One revision round and a basic monthly summary.', 'order' => 10),
            'growth' => array('title' => 'Growth', 'cents' => 59900, 'description' => '8 posts on two channels (adapted assets), monthly content calendar, one blog or local SEO task, one revision per item, and monthly report.', 'order' => 20),
            'premium' => array('title' => 'Premium', 'cents' => 99900, 'description' => '12 posts on two channels, two short edits from client footage, two SEO or content tasks, monthly meeting and report.', 'order' => 30),
        );
    }

    public static function seed_samples() {
        if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            wp_die(esc_html__('POST required.', 'sparksprint-services'), '', array('response' => 405));
        }
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Access denied.', 'sparksprint-services'));
        }
        check_admin_referer('ss_services_seed_samples');
        $partial = !self::create_sample_drafts();
        wp_safe_redirect(add_query_arg(
            array('post_type' => self::POST_TYPE, 'ss_services_notice' => $partial ? 'samples-partial' : 'samples-created'),
            admin_url('edit.php')
        ));
        exit;
    }

    /** Called only after a deliberate, authorized sample request. Returns completion status. */
    public static function create_sample_drafts() {
        if (!current_user_can('manage_options')) {
            return false;
        }
        $partial = false;
        foreach (self::sample_definitions() as $key => $sample) {
            $existing = get_posts(array(
                'post_type' => self::POST_TYPE,
                'post_status' => array_values(get_post_stati()),
                'posts_per_page' => 1,
                'fields' => 'ids',
                'meta_key' => self::SEED_META,
                'meta_value' => $key,
            ));
            if ($existing) {
                continue; // Repeated clicks never replace edited or trashed samples.
            }
            $id = wp_insert_post(array(
                'post_type' => self::POST_TYPE,
                'post_status' => 'draft',
                'post_title' => $sample['title'],
                'post_content' => $sample['description'],
                'menu_order' => $sample['order'],
                'meta_input' => array(
                    self::PRICE_META => $sample['cents'],
                    self::CADENCE_META => 'monthly',
                    self::SEED_META => $key,
                ),
            ), true);
            if (is_wp_error($id) || !$id) {
                $partial = true;
            }
        }
        return !$partial;
    }

    public static function public_style() {
        wp_enqueue_style('sparksprint-services', plugin_dir_url(__FILE__) . 'assets/catalog.css', array(), self::VERSION);
        $page=get_queried_object();
        if(is_object($page) && isset($page->post_content) && has_shortcode($page->post_content,'sparksprint_social_landing')) self::social_assets();
    }

    private static function social_assets() {
        wp_enqueue_style('sparksprint-social-landing',plugin_dir_url(__FILE__).'assets/social-landing.css',array(),self::VERSION);
        wp_enqueue_script('sparksprint-social-landing',plugin_dir_url(__FILE__).'assets/social-landing.js',array(),self::VERSION,true);
    }
    public static function social_landing($atts=array(),$content=null) {
        static $rendered=false;
        if($rendered)return '';
        $rendered=true;
        self::social_assets();
        $template=require __DIR__.'/social-landing.php';
        $assets=esc_url(trailingslashit(plugin_dir_url(__FILE__).'assets/social'));
        $form=shortcode_exists('sparksprint_lead_form')?do_shortcode('[sparksprint_lead_form social_plan="1"]'):'<p>Online inquiries are temporarily unavailable. Contact SparkSprint directly.</p>';
        return str_replace(array('{{asset}}','{{lead_form}}'),array($assets,$form),$template);
    }
    public static function shortcode($atts = array(), $content = null) {
        $posts = get_posts(array(
            'post_type' => self::POST_TYPE,
            'post_status' => 'publish',
            'posts_per_page' => 100,
            'orderby' => array('menu_order' => 'ASC', 'title' => 'ASC'),
            'no_found_rows' => true,
            'suppress_filters' => true,
        ));
        $url = self::normalize_consultation_url(get_option(self::URL_OPTION, ''));
        $cards = array();
        foreach ($posts as $post) {
            if ($post->post_status !== 'publish' || $post->post_password !== '') {
                continue;
            }
            $cents = self::valid_stored_cents(get_post_meta($post->ID, self::PRICE_META, true));
            $cadence = get_post_meta($post->ID, self::CADENCE_META, true);
            if ($cents === null || !self::valid_cadence($cadence)) {
                continue;
            }
            $description = trim(wp_strip_all_tags($post->post_content));
            $card = '<article class="ss-services-card"><h2 class="ss-services-title">' . esc_html(get_the_title($post)) . '</h2>'
                . '<p class="ss-services-price">' . esc_html(self::price_text($cents, $cadence)) . '</p>';
            if ($description !== '') {
                $card .= '<p class="ss-services-description">' . nl2br(esc_html($description)) . '</p>';
            }
            if ($url) {
                $card .= '<p><a class="ss-services-cta" href="' . esc_url($url, array('https')) . '">' . esc_html__('Book a consultation', 'sparksprint-services') . '</a></p>';
            }
            $cards[] = $card . '</article>';
        }
        if (!$cards) {
            return '<p>' . esc_html__('Service packages are being updated.', 'sparksprint-services') . '</p>';
        }
        return '<div class="ss-services-grid">' . implode('', $cards) . '</div>';
    }
}

SparkSprint_Services::boot();
require_once __DIR__.'/service-requests.php';
SparkSprint_Service_Requests::boot();
