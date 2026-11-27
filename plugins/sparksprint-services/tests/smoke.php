<?php
/**
 * PHP-only unit/smoke tests with minimal WordPress function stubs.
 * Never run against a live site. This is not a WordPress integration test.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__ . '/');
$GLOBALS['hooks'] = array();
$GLOBALS['posts'] = array();
$GLOBALS['meta'] = array();
$GLOBALS['can_manage'] = true;
$GLOBALS['nonce_ok'] = true;
$GLOBALS['option'] = '';
$GLOBALS['registered'] = array();
$GLOBALS['settings_errors'] = array();

function add_action($name, $callback, $priority = 10, $accepted = 1) { $GLOBALS['hooks'][$name] = $callback; }
function add_filter($name, $callback) { $GLOBALS['hooks'][$name] = $callback; }
function add_shortcode($name, $callback) { $GLOBALS['hooks']['shortcode:' . $name] = $callback; }
function register_post_type($name, $args) { $GLOBALS['registered'][$name] = $args; }
function __($v, $domain = '') { return $v; }
function esc_html($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function esc_html__($v, $domain = '') { return esc_html($v); }
function wp_strip_all_tags($v) { return strip_tags($v); }
function number_format_i18n($v, $precision) { return number_format($v, $precision, '.', ','); }
function get_the_title($p) { return $p->post_title; }
function home_url($v = '') { return 'https://example.test' . $v; }
function wp_parse_url($v) { return parse_url($v); }
function esc_url_raw($v, $schemes = array()) { return $v; }
function esc_url($v, $schemes = array()) { return esc_html($v); }
function get_option($key, $default = '') { return $GLOBALS['option']; }
function add_settings_error($key, $code, $message) { $GLOBALS['settings_errors'][] = $code; }
function get_post_meta($id, $key, $single = false) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function update_post_meta($id, $key, $value) { $GLOBALS['meta'][$id][$key] = $value; }
function wp_is_post_revision($id) { return false; }
function wp_is_post_autosave($id) { return false; }
function current_user_can($cap, $id = null) { return $GLOBALS['can_manage']; }
function wp_verify_nonce($v, $action) { return $GLOBALS['nonce_ok']; }
function sanitize_text_field($v) { return trim(strip_tags($v)); }
function wp_unslash($v) { return stripslashes($v); }
function is_wp_error($v) { return false; }
function get_post_stati() { return array('draft', 'publish', 'private', 'trash'); }
function get_posts($args) {
    $result = array();
    foreach ($GLOBALS['posts'] as $p) {
        $statuses = (array) $args['post_status'];
        if ($p->post_type !== $args['post_type'] || !in_array($p->post_status, $statuses, true)) {
            continue;
        }
        if (isset($args['meta_key']) && get_post_meta($p->ID, $args['meta_key'], true) !== $args['meta_value']) {
            continue;
        }
        $result[] = ($args['fields'] ?? '') === 'ids' ? $p->ID : $p;
    }
    return array_slice($result, 0, $args['posts_per_page']);
}
function wp_insert_post($args, $wp_error = false) {
    $id = count($GLOBALS['posts']) + 1;
    $GLOBALS['posts'][] = (object) array(
        'ID' => $id, 'post_type' => $args['post_type'], 'post_status' => $args['post_status'],
        'post_title' => $args['post_title'], 'post_content' => $args['post_content'],
        'post_password' => $args['post_password'] ?? ''
    );
    $GLOBALS['meta'][$id] = $args['meta_input'];
    return $id;
}
require dirname(__DIR__) . '/sparksprint-services.php';

$checks = 0;
function check($condition, $description) {
    $GLOBALS['checks']++;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $description);
    }
}
foreach (array('299' => 29900, '599.1' => 59910, '0.01' => 1, '999999.99' => 99999999) as $amount => $cents) {
    check(SparkSprint_Services::parse_amount((string) $amount) === $cents, 'Valid amount ' . $amount);
}
foreach (array('', '0', '0.00', '-1', '1.001', '1e2', '1,000', '1000000', array('5')) as $amount) {
    check(SparkSprint_Services::parse_amount($amount) === null, 'Reject invalid amount');
}
check(SparkSprint_Services::valid_stored_cents('29900') === 29900, 'Stored numeric string');
check(SparkSprint_Services::valid_stored_cents('0') === null, 'Stored zero rejected');
check(SparkSprint_Services::valid_stored_cents('100000000') === null, 'Stored oversized value rejected');
check(SparkSprint_Services::price_text(29900, 'monthly') === '$299.00 CAD per month', 'Displayed price and cadence');
check(SparkSprint_Services::normalize_consultation_url('/contact/') === 'https://example.test/contact/', 'Relative CTA path');
check(SparkSprint_Services::normalize_consultation_url('https://booking.example.test/consultation') === 'https://booking.example.test/consultation', 'Valid HTTPS CTA');
check(SparkSprint_Services::normalize_consultation_url('') === '', 'Empty CTA permitted');
foreach (array('//other.example.test', 'http://example.test', 'javascript:void(0)', 'https://user@other.example.test', 'https://bad example.test') as $url) {
    check(SparkSprint_Services::normalize_consultation_url($url) === null, 'Reject unsupported CTA URL');
}
$GLOBALS['option'] = 'https://example.test/contact/';
check(SparkSprint_Services::sanitize_consultation_url('http://other.example.test') === $GLOBALS['option'], 'Invalid CTA preserves last valid setting');
check(count($GLOBALS['settings_errors']) === 1, 'Invalid URL reports settings error');
SparkSprint_Services::register_post_type();
$args = $GLOBALS['registered'][SparkSprint_Services::POST_TYPE];
check(!$args['publicly_queryable'] && !$args['show_in_rest'] && !$args['public'], 'Native package routes disabled');
check($args['capabilities']['publish_posts'] === 'manage_options' && $args['capabilities']['edit_posts'] === 'manage_options', 'Admin capability required');
check(count($GLOBALS['posts']) === 0, 'Activation and registration never create packages');
$GLOBALS['can_manage'] = false;
check(!SparkSprint_Services::create_sample_drafts() && count($GLOBALS['posts']) === 0, 'Unauthorized sample request does not write');
$GLOBALS['can_manage'] = true;
check(SparkSprint_Services::create_sample_drafts() && count($GLOBALS['posts']) === 3, 'Explicit sample operation inserts three packages');
check(SparkSprint_Services::create_sample_drafts() && count($GLOBALS['posts']) === 3, 'Repeat sample operation avoids duplicate packages');
foreach ($GLOBALS['posts'] as $p) {
    check($p->post_status === 'draft', 'All sample posts are drafts');
}
check(strpos(SparkSprint_Services::shortcode(), 'Starter') === false, 'Drafts are not public');
$p = $GLOBALS['posts'][0];
$p->post_status = 'publish';
$p->post_title = 'Starter & More';
$html = SparkSprint_Services::shortcode();
check(strpos($html, 'Starter &amp; More') !== false, 'Escaped catalog title');
check(strpos($html, '$299.00 CAD per month') !== false, 'Published package price');
check(strpos($html, 'Growth') === false, 'Draft growth invisible');
check(strpos($html, 'https://example.test/contact/') !== false, 'Configured consultation destination');
$p->post_password = 'protected';
check(strpos(SparkSprint_Services::shortcode(), 'Starter') === false, 'Password-protected entries invisible');
$p->post_password = '';
$_POST = array('ss_services_nonce' => 'test', 'ss_services_price' => '320.50', 'ss_services_cadence' => 'one-time');
$GLOBALS['nonce_ok'] = false;
SparkSprint_Services::save_package($p->ID, $p);
check(get_post_meta($p->ID, SparkSprint_Services::PRICE_META, true) === 29900, 'Invalid nonce cannot update price');
$GLOBALS['nonce_ok'] = true;
$GLOBALS['can_manage'] = false;
SparkSprint_Services::save_package($p->ID, $p);
check(get_post_meta($p->ID, SparkSprint_Services::PRICE_META, true) === 29900, 'Unauthorized user cannot update price');
$GLOBALS['can_manage'] = true;
SparkSprint_Services::save_package($p->ID, $p);
check(get_post_meta($p->ID, SparkSprint_Services::PRICE_META, true) === 32050, 'Authorized valid price saved');
check(strpos(SparkSprint_Services::shortcode(), '$320.50 CAD one-time') !== false, 'Updated pricing rendered');
$_POST['ss_services_price'] = 'invalid';
SparkSprint_Services::save_package($p->ID, $p);
check(get_post_meta($p->ID, SparkSprint_Services::PRICE_META, true) === 32050, 'Invalid price preserves prior value');
$GLOBALS['meta'][$p->ID][SparkSprint_Services::PRICE_META] = 'broken';
check(strpos(SparkSprint_Services::shortcode(), 'Starter') === false, 'Malformed stored pricing omitted');
echo 'PASS: ' . $checks . " checks\n";
