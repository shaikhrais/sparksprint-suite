<?php
/**
 * Plugin Name: SparkSprint Consultation Requests
 * Description: Consent-aware consultation requests with manual scheduling and a private administrative queue.
 * Version: 0.1.2
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 * Text Domain: sparksprint-booking
 */

if (!defined('ABSPATH')) {
    exit;
}

final class SparkSprint_Booking {
    private const TYPE = 'ss_consultation';
    private const ACTION = 'ss_consultation_request';
    private const STATUSES = ['new', 'reviewing', 'scheduled', 'closed', 'declined'];

    public static function init(): void {
        add_action('init', [self::class, 'register_type']);
        add_shortcode('sparksprint_consultation', [self::class, 'form']);
        add_action('admin_post_' . self::ACTION, [self::class, 'submit']);
        add_action('admin_post_nopriv_' . self::ACTION, [self::class, 'submit']);
        add_action('add_meta_boxes_' . self::TYPE, [self::class, 'register_box']);
        add_action('save_post_' . self::TYPE, [self::class, 'save'], 10, 2);
        add_filter('manage_' . self::TYPE . '_posts_columns', [self::class, 'columns']);
        add_action('manage_' . self::TYPE . '_posts_custom_column', [self::class, 'column'], 10, 2);
        add_filter('wp_privacy_personal_data_exporters', [self::class, 'exporter']);
        add_filter('wp_privacy_personal_data_erasers', [self::class, 'eraser']);
    }

    public static function register_type(): void {
        register_post_type(self::TYPE, [
            'labels' => [
                'name' => __('Consultations', 'sparksprint-booking'),
                'singular_name' => __('Consultation', 'sparksprint-booking'),
            ],
            'public' => false,
            'publicly_queryable' => false,
            'exclude_from_search' => true,
            'show_ui' => true,
            'show_in_menu' => true,
            'show_in_rest' => false,
            'rewrite' => false,
            'query_var' => false,
            'supports' => ['title'],
            'map_meta_cap' => false,
            'capabilities' => [
                'edit_post' => 'manage_options', 'read_post' => 'manage_options',
                'delete_post' => 'manage_options', 'edit_posts' => 'manage_options',
                'edit_others_posts' => 'manage_options', 'publish_posts' => 'manage_options',
                'read_private_posts' => 'manage_options', 'delete_posts' => 'manage_options',
                'delete_private_posts' => 'manage_options', 'delete_published_posts' => 'manage_options',
                'delete_others_posts' => 'manage_options', 'edit_private_posts' => 'manage_options',
                'edit_published_posts' => 'manage_options', 'create_posts' => 'do_not_allow',
            ],
        ]);
    }

    public static function form(): string {
        // No external scripts, callbacks, or consent for marketing.
        $messages = [
            'received' => __('Thank you. Your request has been received for review. No appointment is confirmed yet.', 'sparksprint-booking'),
            'invalid' => __('Please refresh this page and enter a valid business name, email and time preference.', 'sparksprint-booking'),
            'retry' => __('Please wait before trying again.', 'sparksprint-booking'),
        ];
        $result = isset($_GET['ss_booking_result']) && is_string($_GET['ss_booking_result'])
            ? sanitize_key(wp_unslash($_GET['ss_booking_result'])) : '';
        $id = wp_unique_id('ss-booking-');
        $privacy = get_privacy_policy_url();
        ob_start();
        if (isset($messages[$result])) {
            echo '<p role="status">' . esc_html($messages[$result]) . '</p>';
        }
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="<?php echo esc_attr(self::ACTION); ?>">
            <?php wp_nonce_field(self::ACTION, 'ss_booking_nonce'); ?>
            <p><label for="<?php echo esc_attr($id . 'business'); ?>"><?php esc_html_e('Business name', 'sparksprint-booking'); ?></label><br>
              <input id="<?php echo esc_attr($id . 'business'); ?>" name="business" type="text" maxlength="100" required autocomplete="organization"></p>
            <p><label for="<?php echo esc_attr($id . 'email'); ?>"><?php esc_html_e('Business email', 'sparksprint-booking'); ?></label><br>
              <input id="<?php echo esc_attr($id . 'email'); ?>" name="email" type="email" maxlength="254" required autocomplete="email"></p>
            <p><label for="<?php echo esc_attr($id . 'phone'); ?>"><?php esc_html_e('Business phone (optional)', 'sparksprint-booking'); ?></label><br>
              <input id="<?php echo esc_attr($id . 'phone'); ?>" name="phone" type="tel" maxlength="30" autocomplete="tel"></p>
            <p><label for="<?php echo esc_attr($id . 'date'); ?>"><?php esc_html_e('Preferred date (optional)', 'sparksprint-booking'); ?></label><br>
              <input id="<?php echo esc_attr($id . 'date'); ?>" name="preferred_date" type="date"></p>
            <p><label for="<?php echo esc_attr($id . 'time'); ?>"><?php esc_html_e('Preferred time (site time zone)', 'sparksprint-booking'); ?></label><br>
              <select id="<?php echo esc_attr($id . 'time'); ?>" name="preferred_time">
                <option value="any"><?php esc_html_e('Any time', 'sparksprint-booking'); ?></option>
                <option value="morning"><?php esc_html_e('Morning', 'sparksprint-booking'); ?></option>
                <option value="afternoon"><?php esc_html_e('Afternoon', 'sparksprint-booking'); ?></option>
                <option value="evening"><?php esc_html_e('Evening', 'sparksprint-booking'); ?></option>
              </select></p>
            <div hidden aria-hidden="true"><label>Leave blank<input name="website_confirm" type="text" tabindex="-1" autocomplete="off"></label></div>
            <p><?php esc_html_e('We collect your business contact details and time preferences to review and respond to this request. Do not enter medical, patient, financial or other sensitive information. Submitting does not subscribe you to marketing.', 'sparksprint-booking'); ?>
              <?php if ($privacy) : ?><a href="<?php echo esc_url($privacy); ?>"><?php esc_html_e('Privacy policy', 'sparksprint-booking'); ?></a><?php endif; ?></p>
            <p><label><input type="checkbox" name="contact_consent" value="1" required> <?php esc_html_e('I agree to be contacted about this consultation request.', 'sparksprint-booking'); ?></label></p>
            <p><button type="submit"><?php esc_html_e('Request consultation', 'sparksprint-booking'); ?></button></p>
        </form>
        <?php
        return (string) ob_get_clean();
    }

    private static function input(string $field): string {
        return isset($_POST[$field]) && is_string($_POST[$field]) ? trim(wp_unslash($_POST[$field])) : '';
    }

    // Accept only valid calendar dates in canonical form.
    public static function valid_date(string $date): bool {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
            return false;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        return checkdate($month, $day, $year);
    }

    private static function redirect(string $result): void {
        $target = wp_validate_redirect(wp_get_referer() ?: '', home_url('/'));
        $target = remove_query_arg('ss_booking_result', $target);
        nocache_headers();
        wp_safe_redirect(add_query_arg('ss_booking_result', $result, $target), 303);
        exit;
    }

    public static function submit(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
            || !wp_verify_nonce(self::input('ss_booking_nonce'), self::ACTION)) {
            self::redirect('invalid');
        }
        if (!empty($_POST['website_confirm'])) {
            self::redirect('received');
        }
        $business = sanitize_text_field(self::input('business'));
        $email = sanitize_email(self::input('email'));
        $phone = sanitize_text_field(self::input('phone'));
        $date = self::input('preferred_date');
        $time = self::input('preferred_time');
        if ($business === '' || strlen($business) > 100 || strlen($email) > 254 || !is_email($email)
            || ($phone !== '' && (strlen($phone) > 30 || !preg_match('/^[+0-9() .-]+$/D', $phone)))
            || ($date !== '' && (!self::valid_date($date) || $date < wp_date('Y-m-d')))
            || !in_array($time, ['any', 'morning', 'afternoon', 'evening'], true)
            || self::input('contact_consent') !== '1') {
            self::redirect('invalid');
        }
        // Keyed digests avoid storing the raw IP or email in the transient keys.
        // This simple rate limit is intentionally not a full anti-bot solution.
        $remote = isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
        $ip_key = 'ss_book_ip_' . substr(hash_hmac('sha256', $remote, wp_salt('nonce')), 0, 40);
        $email_key = 'ss_book_em_' . substr(hash_hmac('sha256', strtolower($email), wp_salt('nonce')), 0, 40);
        $ip_count = (int) get_transient($ip_key);
        if (($remote !== '' && $ip_count >= 5) || get_transient($email_key)) {
            self::redirect('retry');
        }

        // Never place personal contact data in the post title or public content.
        $post_id = wp_insert_post([
            'post_type' => self::TYPE,
            'post_status' => 'private',
            'post_title' => sprintf('Request %s', wp_generate_uuid4()),
        ], true);
        if (is_wp_error($post_id) || !$post_id) {
            self::redirect('retry');
        }
        $values = [
            'business' => $business, 'email' => $email, 'phone' => $phone,
            'preferred_date' => $date, 'preferred_time' => $time, 'status' => 'new',
            'consent' => '1', 'consent_time' => gmdate('c'), 'notice_version' => '0.1.0',
        ];
        foreach ($values as $key => $value) {
            if (!add_post_meta((int) $post_id, '_ss_book_' . $key, $value, true)) {
                wp_delete_post((int) $post_id, true);
                self::redirect('retry');
            }
        }
        if ($remote !== '') {
            set_transient($ip_key, $ip_count + 1, HOUR_IN_SECONDS);
        }
        set_transient($email_key, 1, 10 * MINUTE_IN_SECONDS);
        // Internal signal after a complete private record is persisted. No PII.
        do_action('sparksprint_public_lead_saved', 'consultation_request');
        do_action('sparksprint_public_conversion_created','consultation_request','');
        self::redirect('received');
    }

    public static function register_box(): void {
        add_meta_box('ss-book-details', __('Consultation details', 'sparksprint-booking'), [self::class, 'box'], self::TYPE);
    }

    private static function meta(int $id, string $key): string {
        return (string) get_post_meta($id, '_ss_book_' . $key, true);
    }

    public static function box(WP_Post $post): void {
        if (!current_user_can('manage_options')) {
            return;
        }
        wp_nonce_field('ss_booking_edit_' . $post->ID, 'ss_booking_edit_nonce');
        foreach (['business', 'email', 'phone', 'preferred_date', 'preferred_time', 'consent', 'consent_time', 'notice_version'] as $key) {
            printf('<p><strong>%s:</strong> %s</p>', esc_html(ucwords(str_replace('_', ' ', $key))), esc_html(self::meta($post->ID, $key)));
        }
        ?>
        <p><label for="ss_book_status"><?php esc_html_e('Status', 'sparksprint-booking'); ?></label><br>
            <select id="ss_book_status" name="ss_book_status">
                <?php foreach (self::STATUSES as $status) : ?>
                    <option value="<?php echo esc_attr($status); ?>" <?php selected(self::meta($post->ID, 'status'), $status); ?>><?php echo esc_html(ucfirst($status)); ?></option>
                <?php endforeach; ?>
            </select></p>
        <p><label for="ss_book_appointment"><?php esc_html_e('Manually agreed appointment time (site time zone)', 'sparksprint-booking'); ?></label><br>
            <input id="ss_book_appointment" name="ss_book_appointment" type="datetime-local" value="<?php echo esc_attr(self::meta($post->ID, 'appointment')); ?>"></p>
        <p><?php esc_html_e('Changes update this private record only. No message or calendar event is sent.', 'sparksprint-booking'); ?></p>
        <?php
    }

    public static function save(int $id, WP_Post $post): void {
        if ($post->post_type !== self::TYPE || wp_is_post_revision($id) || wp_is_post_autosave($id)
            || !current_user_can('manage_options')
            || !wp_verify_nonce(self::input('ss_booking_edit_nonce'), 'ss_booking_edit_' . $id)) {
            return;
        }
        $status = self::input('ss_book_status');
        $appointment = self::input('ss_book_appointment');
        // Invalid input leaves previous data unchanged; never mark scheduled without a time.
        if (!in_array($status, self::STATUSES, true) ||
            ($appointment !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}T(?:[01]\d|2[0-3]):[0-5]\d$/D', $appointment) ||
                !self::valid_date(substr($appointment, 0, 10)))) ||
            ($status === 'scheduled' && $appointment === '')) {
            return;
        }
        update_post_meta($id, '_ss_book_status', $status);
        update_post_meta($id, '_ss_book_appointment', $appointment);
    }

    public static function columns(array $columns): array {
        $columns['ss_business'] = __('Business', 'sparksprint-booking');
        $columns['ss_status'] = __('Status', 'sparksprint-booking');
        $columns['ss_appointment'] = __('Agreed time', 'sparksprint-booking');
        return $columns;
    }

    public static function column(string $column, int $id): void {
        if (!current_user_can('manage_options')) {
            return;
        }
        $map = ['ss_business' => 'business', 'ss_status' => 'status', 'ss_appointment' => 'appointment'];
        if (isset($map[$column])) {
            echo esc_html(self::meta($id, $map[$column]));
        }
    }

    private static function privacy_records(string $email, int $page): array {
        return get_posts([
            'post_type' => self::TYPE, 'post_status' => ['private', 'draft', 'publish', 'pending', 'future', 'trash'],
            'posts_per_page' => 50, 'paged' => $page, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC',
            'meta_key' => '_ss_book_email', 'meta_value' => sanitize_email($email),
        ]);
    }

    public static function exporter(array $items): array {
        $items['sparksprint-booking'] = [
            'exporter_friendly_name' => __('SparkSprint consultation requests', 'sparksprint-booking'),
            'callback' => [self::class, 'export_data'],
        ];
        return $items;
    }

    public static function export_data(string $email, int $page = 1): array {
        $records = self::privacy_records($email, max(1, $page));
        $data = [];
        foreach ($records as $id) {
            $fields = [];
            foreach (['business', 'email', 'phone', 'preferred_date', 'preferred_time', 'status', 'appointment', 'consent', 'consent_time', 'notice_version'] as $field) {
                $fields[] = ['name' => ucwords(str_replace('_', ' ', $field)), 'value' => self::meta((int) $id, $field)];
            }
            $data[] = ['group_id' => self::TYPE, 'group_label' => __('Consultations', 'sparksprint-booking'),
                'item_id' => 'ss-consultation-' . $id, 'data' => $fields];
        }
        return ['data' => $data, 'done' => count($records) < 50];
    }

    public static function eraser(array $items): array {
        $items['sparksprint-booking'] = [
            'eraser_friendly_name' => __('SparkSprint consultation requests', 'sparksprint-booking'),
            'callback' => [self::class, 'erase_data'],
        ];
        return $items;
    }

    public static function erase_data(string $email, int $page = 1): array {
        // Always query the first page because successful deletions shrink the result set.
        $records = self::privacy_records($email, 1);
        $removed = false;
        $retained = false;
        foreach ($records as $id) {
            if (wp_delete_post((int) $id, true)) {
                $removed = true;
            } else {
                $retained = true;
            }
        }
        // Stop on failure to avoid a loop on undeletable records.
        return ['items_removed' => $removed, 'items_retained' => $retained,
            'messages' => $retained ? [__('Some consultation records could not be removed. Review manually.', 'sparksprint-booking')] : [],
            'done' => $retained || count($records) < 50];
    }
}

SparkSprint_Booking::init();

