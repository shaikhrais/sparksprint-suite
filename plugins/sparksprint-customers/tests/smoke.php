<?php
/**
 * PHP-only smoke tests with minimal WordPress stubs. Not an integration test.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
define('ABSPATH', __DIR__ . '/');
$GLOBALS['posts'] = array();
$GLOBALS['meta'] = array();
$GLOBALS['viewer'] = 0;
$GLOBALS['admin'] = true;
$GLOBALS['nonce_ok'] = true;
$GLOBALS['registered'] = array();
$GLOBALS['headers'] = 0;
$GLOBALS['hooks'] = array();
$GLOBALS['users'] = array(10, 20, 30);

function add_action($name, $cb, $priority = 10, $accepted = 1) { $GLOBALS['hooks'][$name] = $cb; }
function add_filter($name, $cb) { $GLOBALS['hooks'][$name] = $cb; }
function add_shortcode($name, $cb) { $GLOBALS['hooks']['shortcode:' . $name] = $cb; }
function register_post_type($type, $args) { $GLOBALS['registered'][$type] = $args; }
function __($v, $domain = '') { return $v; }
function esc_html($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function esc_html__($v, $domain = '') { return esc_html($v); }
function is_user_logged_in() { return $GLOBALS['viewer'] > 0; }
function get_current_user_id() { return $GLOBALS['viewer']; }
function get_user_by($field, $id) { return in_array($id, $GLOBALS['users'], true) ? (object) array('ID' => $id) : false; }
function is_multisite() { return false; }
function is_user_member_of_blog($id) { return true; }
function nocache_headers() { $GLOBALS['headers']++; }
function sanitize_text_field($v) { return trim(strip_tags($v)); }
function wp_unslash($v) { return stripslashes($v); }
function wp_is_post_revision($id) { return false; }
function wp_is_post_autosave($id) { return false; }
function current_user_can($cap, $id = null) { return $GLOBALS['admin']; }
function wp_verify_nonce($v, $action) { return $GLOBALS['nonce_ok']; }
function get_post_stati() { return array('draft', 'publish', 'private', 'trash'); }
function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function get_post_meta($id, $key, $single = false) {
    $vals = $GLOBALS['meta'][$id][$key] ?? array();
    return $single ? ($vals[0] ?? '') : $vals;
}
function update_post_meta($id, $key, $v) { $GLOBALS['meta'][$id][$key] = array($v); }
function delete_post_meta($id, $key) { unset($GLOBALS['meta'][$id][$key]); }
function get_posts($args) {
    $ids = array();
    foreach ($GLOBALS['posts'] as $p) {
        if ($p->post_type !== $args['post_type'] || !in_array($p->post_status, $args['post_status'], true)) {
            continue;
        }
        foreach (get_post_meta($p->ID, $args['meta_key']) as $v) {
            if ((string) $v === (string) $args['meta_value']) {
                $ids[] = $p->ID;
                break;
            }
        }
    }
    return array_slice($ids, 0, $args['posts_per_page']);
}

require dirname(__DIR__) . '/sparksprint-customers.php';
$checks = 0;
function check($ok, $description) {
    $GLOBALS['checks']++;
    if (!$ok) {
        throw new RuntimeException('FAIL: ' . $description);
    }
}
function add_profile($id, $title, $user, $status = 'active', $post_status = 'private') {
    $GLOBALS['posts'][$id] = (object) array(
        'ID' => $id,
        'post_type' => SparkSprint_Customers::POST_TYPE,
        'post_title' => $title,
        'post_status' => $post_status,
        'post_password' => '',
    );
    $GLOBALS['meta'][$id] = array(
        SparkSprint_Customers::USER_META => array($user),
        SparkSprint_Customers::STATUS_META => array($status),
        SparkSprint_Customers::SERVICE_META => array('Website support'),
    );
}
function request_data($account, $state = 'active', $service = 'Web support') {
    $_POST = array('ss_customer_nonce' => 'test', 'ss_customer_user_id' => $account,
        'ss_customer_status' => $state, 'ss_customer_service' => $service);
}

foreach (array('', '0', '10', 20) as $value) {
    check(SparkSprint_Customers::parse_user_id($value) === (int) $value, 'Valid ID including blank: ' . $value);
}
foreach (array('-1', '5.5', '1e3', '05', '999999999999999999999', array(1)) as $value) {
    check(SparkSprint_Customers::parse_user_id($value) === null, 'Invalid ID rejected');
}
check(SparkSprint_Customers::valid_status('active'), 'Valid service status');
check(!SparkSprint_Customers::valid_status('unknown'), 'Unknown service status rejected');
check(SparkSprint_Customers::normalize_service(str_repeat('x', 241)) === null, 'Oversized service label rejected');
SparkSprint_Customers::register_post_type();
$args = $GLOBALS['registered'][SparkSprint_Customers::POST_TYPE];
check(!$args['public'] && !$args['show_in_rest'] && !$args['publicly_queryable'], 'No public record routes');
check($args['capabilities']['publish_posts'] === 'manage_options', 'Native admin-only publish capability');
check(count($GLOBALS['posts']) === 0, 'Plugin creates no records automatically');
add_profile(1, 'Alpha & Company', 10);
add_profile(2, 'Beta Company', 20);
check(strpos(SparkSprint_Customers::shortcode(), 'Alpha') === false, 'Anonymous sees no profile');
check(SparkSprint_Customers::current_business_id() === 0, 'Anonymous resolves no business ID');
$GLOBALS['viewer'] = 10;
$html = SparkSprint_Customers::shortcode(array('user_id' => 20));
check(strpos($html, 'Alpha &amp; Company') !== false, 'Own business and escaped title');
check(strpos($html, 'Beta Company') === false, 'Other business never returned even with shortcode attributes');
check(SparkSprint_Customers::current_business_id() === 1, 'Mapped account resolves its unique business ID');
check(strpos($html, 'Active') !== false, 'Own current status displayed');
$GLOBALS['viewer'] = 20;
$html = SparkSprint_Customers::shortcode(array('id' => 1));
check(strpos($html, 'Beta Company') !== false && strpos($html, 'Alpha') === false, 'Second account isolated');
check(SparkSprint_Customers::current_business_id() === 2, 'Second account resolves its own business ID');
$GLOBALS['viewer'] = 30;
check(SparkSprint_Customers::current_business() === null, 'Unassigned signed-in account sees no profile');
check(SparkSprint_Customers::current_business_id() === 0, 'Unassigned account resolves no business ID');
$GLOBALS['viewer'] = 10;
$GLOBALS['posts'][1]->post_status = 'draft';
check(SparkSprint_Customers::current_business() === null, 'Draft hidden');
check(SparkSprint_Customers::current_business_id() === 0, 'Draft does not provide business ID');
$GLOBALS['posts'][1]->post_status = 'private';
$GLOBALS['posts'][1]->post_password = 'set';
check(SparkSprint_Customers::current_business() === null, 'Password-protected hidden');
check(SparkSprint_Customers::current_business_id() === 0, 'Password-protected record does not provide business ID');
$GLOBALS['posts'][1]->post_password = '';
add_profile(3, 'Duplicate profile', 10);
check(SparkSprint_Customers::current_business() === null, 'Ambiguous ownership fails closed');
check(SparkSprint_Customers::current_business_id() === 0, 'Ambiguous ownership resolves no business ID');
unset($GLOBALS['posts'][3], $GLOBALS['meta'][3]);
$GLOBALS['meta'][1][SparkSprint_Customers::USER_META] = array(10, 20);
check(SparkSprint_Customers::current_business() === null, 'Repeated owner metadata fails closed');
check(SparkSprint_Customers::current_business_id() === 0, 'Repeated owner metadata resolves no business ID');
$GLOBALS['meta'][1][SparkSprint_Customers::USER_META] = array(10);
request_data('30');
$GLOBALS['admin'] = false;
SparkSprint_Customers::save(1, $GLOBALS['posts'][1]);
check(get_post_meta(1, SparkSprint_Customers::USER_META, true) === 10, 'Non-admin save cannot reassign');
$GLOBALS['admin'] = true;
$GLOBALS['nonce_ok'] = false;
SparkSprint_Customers::save(1, $GLOBALS['posts'][1]);
check(get_post_meta(1, SparkSprint_Customers::USER_META, true) === 10, 'Invalid nonce cannot reassign');
$GLOBALS['nonce_ok'] = true;
request_data('20');
SparkSprint_Customers::save(1, $GLOBALS['posts'][1]);
check(get_post_meta(1, SparkSprint_Customers::USER_META, true) === 10, 'Existing assignment conflict rejected');
request_data('999');
SparkSprint_Customers::save(1, $GLOBALS['posts'][1]);
check(get_post_meta(1, SparkSprint_Customers::USER_META, true) === 10, 'Nonexistent user rejected');
request_data('30', 'paused', 'Social & web');
SparkSprint_Customers::save(1, $GLOBALS['posts'][1]);
check(get_post_meta(1, SparkSprint_Customers::USER_META, true) === 30, 'Explicit authorized reassignment');
check(SparkSprint_Customers::current_business() === null, 'Former owner immediately loses access');
check(SparkSprint_Customers::current_business_id() === 0, 'Former owner cannot resolve business ID');
$GLOBALS['viewer'] = 30;
check(strpos(SparkSprint_Customers::shortcode(), 'Paused') !== false, 'New owner sees updated service status');
check(SparkSprint_Customers::current_business_id() === 1, 'Reassigned customer resolves the business ID');
request_data('');
SparkSprint_Customers::save(1, $GLOBALS['posts'][1]);
check(SparkSprint_Customers::current_business() === null, 'Clearing assignment revokes access');
check(SparkSprint_Customers::current_business_id() === 0, 'Clearing assignment removes mapped business ID');
SparkSprint_Customers::private_response();
check(defined('DONOTCACHEPAGE') && DONOTCACHEPAGE && $GLOBALS['headers'] === 1, 'Signed-in cache prevention signals emitted');
echo 'PASS: ' . $checks . " checks\n";
