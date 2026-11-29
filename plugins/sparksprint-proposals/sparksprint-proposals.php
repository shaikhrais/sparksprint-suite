<?php
/**
 * Plugin Name: SparkSprint Proposals
 * Description: Private admin-only proposal and quotation drafts with CAD calculations, immutable versions and printable internal copies.
 * Version: 0.3.1
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 * Text Domain: sparksprint-proposals
 */
namespace SparkSprint\Proposals;

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/class-quote.php';

final class Plugin {
    private const POST_TYPE = 'ss_quote_version';
    private const META_KEY = '_ss_proposal';
    private const CAP = 'manage_options';
    private const PAGE = 'sparksprint-proposals';

    public static function boot(): void {
        add_action('init', [self::class, 'register_type']);
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_post_ss_proposal_save', [self::class, 'save']);
        add_action('admin_post_ss_proposal_print', [self::class, 'print_quote']);
    }

    public static function register_type(): void {
        // All post operations are restricted to administrators, including native APIs.
        $caps = array_fill_keys([
            'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts',
            'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts',
            'delete_published_posts', 'delete_others_posts', 'edit_private_posts',
            'edit_published_posts', 'create_posts', 'read',
        ], self::CAP);
        register_post_type(self::POST_TYPE, [
            'label' => 'SparkSprint quote versions',
            'public' => false,
            'publicly_queryable' => false,
            'show_ui' => false,
            'show_in_menu' => false,
            'show_in_rest' => false,
            'exclude_from_search' => true,
            'has_archive' => false,
            'rewrite' => false,
            'query_var' => false,
            'supports' => ['title'],
            'map_meta_cap' => false,
            'capabilities' => $caps,
            'can_export' => false,
        ]);
    }

    public static function menu(): void {
        add_menu_page('SparkSprint Proposals', 'Proposals', self::CAP, self::PAGE,
            [self::class, 'screen'], 'dashicons-media-document');
    }

    private static function require_admin(): void {
        if (!current_user_can(self::CAP)) {
            wp_die(esc_html__('Access denied.', 'sparksprint-proposals'), '', ['response' => 403]);
        }
    }

    private static function post_id($value): int {
        return is_scalar($value) ? absint($value) : 0;
    }

    private static function record(int $id): ?array {
        $post = get_post($id);
        if (!$post || $post->post_type !== self::POST_TYPE || $post->post_status !== 'private') {
            return null;
        }
        $data = get_post_meta($id, self::META_KEY, true);
        if (!is_array($data) || empty($data['version'])) {
            return null;
        }
        return ['post' => $post, 'data' => $data, 'root' => (int) ($post->post_parent ?: $post->ID)];
    }

    private static function latest(int $root): ?array {
        $root_record = self::record($root);
        if (!$root_record || $root_record['root'] !== $root) {
            return null;
        }
        $children = get_posts([
            'post_type' => self::POST_TYPE,
            'post_status' => 'private',
            'post_parent' => $root,
            'numberposts' => 1,
            'orderby' => 'ID',
            'order' => 'DESC',
            'suppress_filters' => true,
        ]);
        return $children ? self::record((int) $children[0]->ID) : $root_record;
    }

    private static function text_field(string $name, bool $long = false): string {
        $input = $_POST[$name] ?? '';
        if (!is_string($input)) {
            throw new \InvalidArgumentException('Invalid field.');
        }
        $input = wp_unslash($input);
        return trim($long ? sanitize_textarea_field($input) : sanitize_text_field($input));
    }

    private static function length(string $value): int {
        return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    }

    private static function validate(): array {
        $title = self::text_field('ss_title');
        $business = self::text_field('ss_business');
        $scope = self::text_field('ss_scope', true);
        if (self::length($title) < 1 || self::length($title) > 160 ||
            self::length($business) < 1 || self::length($business) > 160 ||
            self::length($scope) < 1 || self::length($scope) > 8000) {
            throw new \InvalidArgumentException('Title and business must contain 1–160 characters; scope must contain 1–8,000 characters.');
        }
        $subtotal = Quote::money_cents(self::text_field('ss_subtotal'));
        $item_text = self::text_field('ss_items', true);
        $itemized = Quote::items($item_text);
        if ($itemized['items']) {
            $subtotal = $itemized['subtotal_cents'];
        }
        $milestones = self::text_field('ss_milestones', true);
        $ongoing = self::text_field('ss_ongoing', true);
        $assumptions = self::text_field('ss_assumptions', true);
        foreach ([$milestones, $ongoing, $assumptions] as $section) {
            if (self::length($section) > 4000) {
                throw new \InvalidArgumentException('Additional sections must be at most 4,000 characters.');
            }
        }
        $rate = Quote::tax_bps(self::text_field('ss_tax'));
        $status = Quote::allowed_status(self::text_field('ss_status'));
        return array_merge([
            'title' => $title,
            'business' => $business,
            'scope' => $scope,
            'tax_bps' => $rate,
            'status' => $status,
            'items' => $itemized['items'],
            'item_text' => $item_text,
            'milestones' => $milestones,
            'ongoing' => $ongoing,
            'assumptions' => $assumptions,
        ], Quote::totals($subtotal, $rate));
    }

    private static function page(array $args = []): string {
        return add_query_arg(array_merge(['page' => self::PAGE], $args), admin_url('admin.php'));
    }

    public static function save(): void {
        self::require_admin();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die('POST required.', '', ['response' => 405]);
        }
        check_admin_referer('ss_proposal_save');
        $base_id = self::post_id($_POST['ss_base'] ?? 0);
        $lock = '';
        $error_message = '';
        $new_id = 0;
        try {
            $quote = self::validate();
            $root = 0;
            $version = 1;
            if ($base_id) {
                $base = self::record($base_id);
                if (!$base) {
                    throw new \InvalidArgumentException('Base version not found.');
                }
                $root = (int) $base['root'];
                // add_option uses a unique option name: concurrent revision writers cannot both acquire it.
                $candidate = 'ss_proposal_lock_' . $root;
                if (!add_option($candidate, time(), '', false)) {
                    throw new \InvalidArgumentException('This proposal is being revised. Reload before trying again.');
                }
                $lock = $candidate;
                $latest = self::latest($root);
                if (!$latest || (int) $latest['post']->ID !== $base_id) {
                    throw new \InvalidArgumentException('A newer version exists. Use the latest version.');
                }
                $version = (int) $latest['data']['version'] + 1;
            }
            $quote['version'] = $version;
            $quote['saved_by'] = get_current_user_id();
            $quote['saved_at_gmt'] = current_time('mysql', true);
            $new_id = wp_insert_post(wp_slash([
                'post_type' => self::POST_TYPE,
                'post_status' => 'private',
                'post_title' => $quote['title'],
                'post_parent' => $root,
                'post_author' => get_current_user_id(),
                'meta_input' => [self::META_KEY => $quote],
            ]), true);
            if (is_wp_error($new_id) || !$new_id) {
                throw new \RuntimeException('The proposal was not saved.');
            }
            // Verify the private custom record is populated before reporting success.
            if (!self::record((int) $new_id)) {
                wp_delete_post($new_id, true);
                throw new \RuntimeException('The proposal could not be verified.');
            }
        } catch (\InvalidArgumentException | \RuntimeException $error) {
            $error_message = $error->getMessage();
        } finally {
            if ($lock !== '') {
                delete_option($lock);
            }
        }
        if ($error_message !== '') {
            wp_die(esc_html($error_message), 'Proposal not saved', ['response' => 400, 'back_link' => true]);
        }
        wp_safe_redirect(self::page(['saved' => 1, 'base' => (int) $new_id]));
        exit;
    }

    private static function print_url(int $id): string {
        return wp_nonce_url(add_query_arg(['action' => 'ss_proposal_print', 'quote' => $id],
            admin_url('admin-post.php')), 'ss_proposal_print_' . $id);
    }

    public static function screen(): void {
        self::require_admin();
        $base_id = self::post_id($_GET['base'] ?? 0);
        $base = $base_id ? self::record($base_id) : null;
        $latest = $base ? self::latest((int) $base['root']) : null;
        $can_edit = !$base_id || ($latest && (int) $latest['post']->ID === $base_id);
        $defaults = [
            'title' => '', 'business' => '', 'scope' => '', 'subtotal_cents' => 0,
            'tax_bps' => 0, 'status' => 'draft', 'item_text' => '', 'milestones' => '', 'ongoing' => '', 'assumptions' => '',
        ];
        $data = $base ? array_merge($defaults, $base['data']) : $defaults;
        echo '<div class="wrap"><h1>SparkSprint Proposals</h1>';
        if (!empty($_GET['saved']) && $base) {
            echo '<div class="notice notice-success"><p>Private proposal version saved.</p></div>';
        }
        echo '<p>Internal quotations only. Saving a record does not send it, charge anyone, establish a contract, or confirm customer acceptance. Verify tax treatment independently.</p>';
        echo '<p><a href="' . esc_url(self::page()) . '">Create new proposal</a></p>';
        if ($can_edit) {
            echo '<h2>' . esc_html($base ? 'Create next version' : 'New proposal') . '</h2>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('ss_proposal_save');
            echo '<input type="hidden" name="action" value="ss_proposal_save"><input type="hidden" name="ss_base" value="' . esc_attr($base_id) . '">';
            self::input('ss_title', 'Proposal title', (string) $data['title'], 'text', 160);
            self::input('ss_business', 'Customer business name', (string) $data['business'], 'text', 160);
            echo '<p><label for="ss_scope">Scope and deliverables</label><br><textarea id="ss_scope" name="ss_scope" rows="8" cols="80" maxlength="8000" required>' . esc_textarea((string) $data['scope']) . '</textarea></p>';
            self::textarea('ss_items', 'Itemized one-time fees (one description | CAD amount per line; overrides subtotal)', (string) $data['item_text'], 8000);
            self::textarea('ss_milestones', 'Milestones and acceptance criteria', (string) $data['milestones'], 4000);
            self::textarea('ss_ongoing', 'Optional ongoing support and recurring fees (not in total)', (string) $data['ongoing'], 4000);
            self::textarea('ss_assumptions', 'Assumptions, exclusions and dependencies', (string) $data['assumptions'], 4000);
            self::input('ss_subtotal', 'Subtotal (CAD; used when no itemized fees)', Quote::decimal((int) $data['subtotal_cents']), 'text', 12);
            self::input('ss_tax', 'Tax rate (%)', Quote::decimal((int) $data['tax_bps']), 'text', 6);
            echo '<p><label for="ss_status">Status</label><br><select id="ss_status" name="ss_status">';
            foreach (Quote::STATUSES as $status => $label) {
                echo '<option value="' . esc_attr($status) . '"' . selected($data['status'], $status, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select></p>';
            submit_button($base ? 'Save as new version' : 'Save private draft');
            echo '</form>';
        } elseif ($latest) {
            echo '<p>This is a historical version. <a href="' . esc_url(self::page(['base' => $latest['post']->ID])) . '">Open latest version</a>.</p>';
        } else {
            echo '<p>The requested proposal version does not exist.</p>';
        }
        $page_no = max(1, self::post_id($_GET['paged'] ?? 1));
        $query = new \WP_Query([
            'post_type' => self::POST_TYPE, 'post_status' => 'private', 'posts_per_page' => 30,
            'paged' => $page_no, 'order' => 'DESC', 'orderby' => 'ID',
        ]);
        echo '<h2>Proposal history</h2><table class="widefat striped"><thead><tr><th>Reference</th><th>Title</th><th>Business</th><th>Version</th><th>Total (CAD)</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
        foreach ($query->posts as $post) {
            $r = self::record((int) $post->ID);
            if (!$r) {
                continue;
            }
            $d = $r['data'];
            echo '<tr><td>' . esc_html('SS-' . $r['root']) . '</td><td>' . esc_html($d['title']) . '</td><td>' . esc_html($d['business']) . '</td><td>' . esc_html((string) $d['version']) . '</td><td>' . esc_html(Quote::decimal((int) $d['total_cents'])) . '</td><td>' . esc_html(Quote::STATUSES[$d['status']] ?? 'Unknown') . '</td><td><a href="' . esc_url(self::page(['base' => $post->ID])) . '">Open</a> | <a href="' . esc_url(self::print_url((int) $post->ID)) . '">Printable view</a></td></tr>';
        }
        if (!$query->have_posts()) {
            echo '<tr><td colspan="7">No proposals yet.</td></tr>';
        }
        echo '</tbody></table>';
        if ($page_no > 1) {
            echo '<p><a href="' . esc_url(self::page(['paged' => $page_no - 1])) . '">Previous page</a></p>';
        }
        if ($page_no < $query->max_num_pages) {
            echo '<p><a href="' . esc_url(self::page(['paged' => $page_no + 1])) . '">Next page</a></p>';
        }
        echo '</div>';
    }

    private static function input(string $name, string $label, string $value, string $type, int $max): void {
        echo '<p><label for="' . esc_attr($name) . '">' . esc_html($label) . '</label><br><input class="regular-text" id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" type="' . esc_attr($type) . '" maxlength="' . esc_attr($max) . '" value="' . esc_attr($value) . '" required></p>';
    }

    private static function textarea(string $name, string $label, string $value, int $max): void {
        echo '<p><label for="' . esc_attr($name) . '">' . esc_html($label) . '</label><br><textarea class="large-text" id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" rows="4" maxlength="' . esc_attr($max) . '">' . esc_textarea($value) . '</textarea></p>';
    }

    public static function print_quote(): void {
        self::require_admin();
        $id = self::post_id($_GET['quote'] ?? 0);
        check_admin_referer('ss_proposal_print_' . $id);
        $r = self::record($id);
        if (!$r) {
            wp_die('Proposal not found.', '', ['response' => 404]);
        }
        $d = $r['data'];
        nocache_headers();
        header('Content-Type: text/html; charset=' . get_bloginfo('charset'));
        header('X-Robots-Tag: noindex, nofollow, noarchive', true);
        echo '<!doctype html><html lang="en-CA"><head><meta charset="' . esc_attr(get_bloginfo('charset')) . '"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Private proposal</title><style>body{font:16px/1.55 system-ui,sans-serif;color:#183243;max-width:760px;margin:2rem auto;padding:1rem}h1{line-height:1.2}table{border-collapse:collapse;width:100%}th,td{text-align:left;padding:.7rem;border-bottom:1px solid #bbb}td{text-align:right}.scope{white-space:pre-wrap;overflow-wrap:anywhere}.note{color:#444}@media print{.no-print{display:none}body{margin:0}}</style></head><body>';
        echo '<p class="no-print"><a href="' . esc_url(self::page(['base' => $id])) . '">Back to proposals</a> | Use your browser’s Print command to print or save PDF.</p>';
        echo '<h1>' . esc_html($d['title']) . '</h1><p>' . esc_html('Reference: SS-' . $r['root'] . ' / version ' . $d['version']) . '</p><p>For: ' . esc_html($d['business']) . '</p><p>Status: ' . esc_html(Quote::STATUSES[$d['status']] ?? 'Unknown') . '</p><h2>Scope and deliverables</h2><div class="scope">' . esc_html($d['scope']) . '</div>';
        foreach (['milestones' => 'Milestones and acceptance', 'assumptions' => 'Assumptions and exclusions'] as $key => $heading) {
            if (!empty($d[$key])) {
                echo '<h2>' . esc_html($heading) . '</h2><div class="scope">' . esc_html($d[$key]) . '</div>';
            }
        }
        if (!empty($d['items']) && is_array($d['items'])) {
            echo '<h2>One-time fees (CAD)</h2><table><thead><tr><th scope="col">Deliverable</th><th scope="col">Amount</th></tr></thead><tbody>';
            foreach ($d['items'] as $item) {
                echo '<tr><th scope="row">' . esc_html($item['label']) . '</th><td>' . esc_html(Quote::decimal((int) $item['amount_cents'])) . '</td></tr>';
            }
            echo '</tbody></table>';
        }
        echo '<h2>Quotation (CAD)</h2><table><tbody><tr><th scope="row">Subtotal</th><td>' . esc_html(Quote::decimal((int) $d['subtotal_cents'])) . '</td></tr><tr><th scope="row">Tax (' . esc_html(Quote::decimal((int) $d['tax_bps'])) . '%)</th><td>' . esc_html(Quote::decimal((int) $d['tax_cents'])) . '</td></tr><tr><th scope="row">Total</th><td><strong>' . esc_html(Quote::decimal((int) $d['total_cents'])) . '</strong></td></tr></tbody></table>';
        if (!empty($d['ongoing'])) {
            echo '<h2>Optional ongoing services (excluded from total)</h2><div class="scope">' . esc_html($d['ongoing']) . '</div>';
        }
        echo '<p class="note">Private working copy. No customer delivery or acceptance has been established.</p></body></html>';
        exit;
    }
}
Plugin::boot();

require_once __DIR__ . '/includes/customer-review.php';
CustomerReview::boot();

require_once __DIR__ . '/tenders/class-tender-tracker.php';
\SparkSprint\Proposals\Tenders\TenderTracker::boot();

require_once __DIR__ . '/includes/showcase.php';
Showcase::boot();
