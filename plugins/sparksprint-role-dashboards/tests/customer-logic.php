<?php
/** Isolated PHP CLI role/HTML contract tests, with a minimal WP API adapter. */
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) exit(2);
define('ABSPATH', __DIR__);
$GLOBALS['signed_in'] = false;
$GLOBALS['viewer'] = null;
$GLOBALS['profile'] = null;
$GLOBALS['profile_reads'] = 0;
$GLOBALS['super_admin'] = false;

class WP_User {
    public $ID = 7;
    public $roles = [];
    public $caps = [];
    public $valid = true;
    public function exists() { return $this->valid; }
}
function is_user_logged_in() { return $GLOBALS['signed_in']; }
function wp_get_current_user() { return $GLOBALS['viewer']; }
function is_super_admin($id) { return $GLOBALS['super_admin']; }
function user_can($user, $cap) { return in_array($cap, $user->caps, true); }
function esc_html($text) { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }

require dirname(__DIR__) . '/views/customer.php';
$checks=0;
$check = static function ($condition, $label) use (&$checks) {
    if (!$condition) throw new RuntimeException('FAIL: ' . $label);
    ++$checks;
    echo "PASS: $label\n";
};
$viewer = new WP_User();
$GLOBALS['viewer'] = $viewer;
$contains = static function ($needle) { return strpos(sparksprint_dashboard_customer(), $needle) !== false; };

$check($contains('Sign in'), 'Anonymous user gets sign-in notice');
$GLOBALS['signed_in'] = true;
$viewer->roles = ['subscriber'];
$check($contains('Not available for this account'), 'Subscriber is not an actual customer');
$viewer->roles = ['sparksprint_customer'];
$viewer->caps = ['manage_options'];
$check($contains('Not available for this account'), 'Administrator with customer role does not gain customer view');
$viewer->caps = ['sparksprint_sales_work'];
$check($contains('Not available for this account'), 'Staff role takes precedence');
$viewer->caps = [];
$GLOBALS['super_admin'] = true;
$check($contains('Not available for this account'), 'Superadministrator denied');
$GLOBALS['super_admin'] = false;
$viewer->valid = false;
$check($contains('Not available for this account'), 'Invalid current user denied');
$viewer->valid = true;

$check($contains('business profiles are unavailable'), 'Customers module missing fails closed');
if (true) {
    class SparkSprint_Customers {
        public static function current_business() {
            ++$GLOBALS['profile_reads'];
            return $GLOBALS['profile'];
        }
    }
}
$check($contains('Your business profile is not available'), 'Missing explicit ownership fails closed');
$GLOBALS['profile'] = ['business' => ['bad'], 'status' => 'Active', 'service' => 'Website'];
$check($contains('Your business profile is not available'), 'Malformed profile fails closed');
$GLOBALS['profile'] = ['business' => 'Alpha <script>test</script>', 'status' => 'Active & verified', 'service' => 'Website <support>'];
$_GET = ['ss_view' => 'customer', 'user_id'=> 99, 'customer_ref'=>'OTHER'];
$html = sparksprint_dashboard_customer();
$check(strpos($html, 'Alpha &lt;script&gt;test&lt;/script&gt;') !== false && strpos($html,'<script>') === false, 'Business title escaped');
$check(strpos($html, 'Active &amp; verified') !== false && strpos($html, 'Website &lt;support&gt;') !== false, 'Status and service escaped');
$check(strpos($html, 'OTHER') === false && strpos($html, 'ssrd-table') !== false, 'No injected ownership or preview selection used');
$check(strpos($html, 'Unshared subscriptions and renewal records') !== false && strpos($html, 'Not available') !== false
    && strpos($html, 'No account-specific totals or progress are fabricated') !== false, 'Unscoped modules explicitly unavailable');
$check(strpos($html, '<a ') === false && strpos($html, '<form') === false, 'No fabricated customer write actions or admin links');
$GLOBALS['profile']['service'] = '';
$check($contains('Not specified'), 'Blank service shown honestly');

$reads = $GLOBALS['profile_reads'];
$viewer->caps = ['manage_options'];
$check($contains('Not available for this account') && $GLOBALS['profile_reads'] === $reads, 'Administrator preview never reads customer profile');
$viewer->caps = [];
if (true) {
    class SparkSprint_Portal {
        public static function role($user) { return 'other'; }
    }
}
$check($contains('Not available for this account') && $GLOBALS['profile_reads'] === $reads, 'Authoritative portal role override fails closed');
echo 'Customer logic: ' . $checks . " assertions passed.\n";
