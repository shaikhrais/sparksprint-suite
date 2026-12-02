from pathlib import Path
import unittest

ROOT = Path(__file__).resolve().parents[1]
SOURCE = (ROOT / 'sparksprint-portal.php').read_text()
PORTAL_CSS = (ROOT / 'assets/portal.css').read_text()
APP_CSS = (ROOT / 'assets/app.css').read_text()
PORTAL_JS = (ROOT / 'assets/portal-ui.js').read_text()
TEMPLATE = (ROOT / 'templates/portal.php').read_text()
LOGIN_CSS = (ROOT / 'assets/native-login.css').read_text()
class PortalChecks(unittest.TestCase):
    def test_role_guided_actions(self):
        guide=(ROOT/'guided-actions.php').read_text()
        css=(ROOT/'assets/design-system.css').read_text()
        self.assertIn("require_once __DIR__.'/guided-actions.php'",SOURCE)
        self.assertIn("foreach(self::sidebar_sections() as $group=>$items)",SOURCE)
        self.assertIn("SparkSprint_Portal_Guided_Actions::render($role,$routes)",SOURCE)
        for role in ('administrator','sales_manager','sales_agent','account_manager','delivery_staff','customer'):
            self.assertIn("'"+role+"'=>",guide)
        self.assertIn("SparkSprint_Portal::role(wp_get_current_user())!==$role",guide)
        self.assertIn("esc_url($route['url'])",guide)
        self.assertIn('Workflow guide · not completion status',guide)
        self.assertIn('Priority follow-up queue',guide)
        self.assertIn('My contracts and offers',SOURCE)
        self.assertNotIn('wp_set_current_user(',guide)
        self.assertNotIn('<form',guide)
        self.assertIn('.ss-portal__guided-grid',css)
        self.assertIn('grid-template-columns:minmax(0,1fr)',css)

    def test_recovery(self):
        self.assertIn("user_can($user, 'manage_options') || is_super_admin", SOURCE)
        self.assertIn("admin_url()", SOURCE)
    def test_opt_in(self):
        self.assertIn("SPARKSPRINT_RESTRICT_WP_ADMIN !== true", SOURCE)
    def test_native_auth(self):
        for function in ('wp_login_form(', 'wp_lostpassword_url(', 'wp_logout_url('):
            self.assertIn(function, SOURCE)
    def test_scoped_workspace(self):
        self.assertIn("SparkSprint_Sales::screen()", SOURCE)
        self.assertIn("do_shortcode('[sparksprint_customer]')", SOURCE)
        self.assertIn("No workspace is assigned", SOURCE)
    def test_customer_artwork_gate(self):
        self.assertIn("self::role(wp_get_current_user()) === 'customer'", SOURCE)
        self.assertIn("is_callable(array('SparkSprint_Customers', 'current_business_id'))", SOURCE)
        self.assertIn("SparkSprint_Customers::current_business_id() > 0", SOURCE)
        self.assertIn("shortcode_exists('sparksprint_customer_content')", SOURCE)
        self.assertIn("if (self::customer_content_available())", SOURCE)
        self.assertIn("do_shortcode('[sparksprint_customer_content]')", SOURCE)
        self.assertIn("No linked business or content approval module", SOURCE)
        self.assertIn("Customer onboarding checklist", SOURCE)
    def test_customer_creative_cards(self):
        for selector in ('.ss-creatives', '.ss-creative-option', '.ss-creative-previews', '.ss-creative-format',
                         '.ss-creative-fingerprint', '.ss-creative-selection', '.ss-creative-option--choosing'):
            self.assertIn('#ss-portal-content-approval '+selector, APP_CSS)
        self.assertIn('grid-template-columns:minmax(0,1fr)', APP_CSS)
        self.assertIn('input[type=radio]:focus-visible', APP_CSS)
        self.assertIn('prefers-reduced-motion:reduce', APP_CSS)
        self.assertIn("const artwork = workspace.querySelector('#ss-portal-content-approval')", PORTAL_JS)
        self.assertIn("action?.value !== 'ss_customer_artwork_decision'", PORTAL_JS)
        self.assertIn("if (confirmation) confirmation.checked = false", PORTAL_JS)
    def test_private_route(self):
        self.assertIn('nocache_headers()', SOURCE)
        self.assertIn('noindex, nofollow', SOURCE)
        self.assertIn('is_user_logged_in()', SOURCE)
    def test_form_handlers(self):
        self.assertIn("wp_doing_ajax() || $pagenow === 'admin-post.php'", SOURCE)
        self.assertIn("array('response' => 403)", SOURCE)
    def test_theme_shell_and_scoped_styles(self):
        self.assertNotIn('get_header()', TEMPLATE)
        self.assertNotIn('get_footer()', TEMPLATE)
        self.assertIn('if (!self::is_portal_request()) return;', SOURCE)
        self.assertIn("wp_enqueue_style('sparksprint-portal'", SOURCE)
        self.assertIn('.ss-portal .ss-portal__login-grid', PORTAL_CSS)
        self.assertIn('@media (max-width: 720px)', PORTAL_CSS)
        self.assertIn(':focus-visible', PORTAL_CSS)
        self.assertIn('#4632da', PORTAL_CSS)
        self.assertIn('#06d9fa', PORTAL_CSS)
    def test_authenticated_app_shell(self):
        self.assertIn("body_class('ss-portal-app')", TEMPLATE)
        self.assertIn("is_user_logged_in()?'SparkSprint Dashboard':'SparkSprint Sign in'", TEMPLATE)
        self.assertIn('wp_head()', TEMPLATE)
        self.assertIn('wp_footer()', TEMPLATE)
        self.assertIn('.ssrd .ssrd-hero{display:none}', APP_CSS)
        self.assertIn("add_filter('template_include'", SOURCE)
        self.assertIn('assets/app.css', SOURCE)
        self.assertIn('grid-template-columns:248px minmax(0,1fr)', APP_CSS)
        self.assertIn('@media(max-width:800px)', APP_CSS)
        self.assertIn('ss-portal__app-brand', SOURCE)
        self.assertIn('ss-portal__app-account', SOURCE)
    def test_native_login_branding_scope(self):
        self.assertIn("in_array(wp_unslash($_REQUEST['redirect_to']),array(self::url(),self::admin_entrance()),true)", SOURCE)
        self.assertIn("get_theme_mod('custom_logo')", SOURCE)
        self.assertIn("wp_parse_url($logo, PHP_URL_HOST) === wp_parse_url(home_url('/'), PHP_URL_HOST)", SOURCE)
        self.assertIn("if (!self::is_native_portal_login()) return;", SOURCE)
        self.assertIn('.login form', LOGIN_CSS)
        self.assertIn("if (!$logo && strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST)) === 'sparksprint.ca')", SOURCE)
        self.assertIn('https://sparksprint.ca/wp-content/uploads/2023/12/logo-1-3.png', SOURCE)
        self.assertLess(TEMPLATE.index('wp_head()'), TEMPLATE.index('SparkSprint_Portal::render_view();'))
        self.assertLess(TEMPLATE.index('SparkSprint_Portal::render_view();'), TEMPLATE.index('wp_footer()'))
    def test_admin_preview_is_not_impersonation(self):
        self.assertIn("self::role(wp_get_current_user()) !== 'administrator') return null", SOURCE)
        self.assertIn("array('admin', 'staff', 'customer'), true", SOURCE)
        self.assertIn('Read-only administrator preview', SOURCE)
        self.assertIn("self::admin_module('Sales assignments','SparkSprint_Sales'", SOURCE)
        self.assertIn("self::admin_post_type('Customer businesses','SparkSprint_Customers'", SOURCE)
        self.assertNotIn('Open Sales administration', SOURCE)
        self.assertNotIn('Open Customers administration', SOURCE)
        self.assertNotIn('wp_set_current_user(', SOURCE)
        self.assertNotIn('wp_set_auth_cookie(', SOURCE)
        self.assertIn('aria-current="page"', SOURCE)
    def test_actual_role_badge(self):
        self.assertIn("$user = wp_get_current_user();", SOURCE)
        self.assertIn("self::role_label($user)", SOURCE)
        self.assertNotIn('<header class="ss-portal__workspace-header"', SOURCE)
        for label in ('Administrator', 'Sales Manager', 'Sales Staff', 'Customer', 'Unassigned'):
            self.assertIn("'"+label+"'", SOURCE)
        self.assertIn('Signed in as:', SOURCE)
        self.assertIn('Viewing:', SOURCE)
        self.assertIn('.ss-portal__role-badge', PORTAL_CSS)
        self.assertIn('.ss-portal__view-label', PORTAL_CSS)
    def test_role_aware_sidebar(self):
        for expected in ('sidebar_sections()', 'class_exists($class) && current_user_can($cap)',
                         'get_post_type_object($type)', 'current_user_can($object->cap->edit_posts)',
                         'Workspace navigation', '<summary>Workspace menu</summary>', 'Skip to workspace content',
                         'Staff access not yet implemented', 'No linked business or billing module',
                         'No linked business or project module', 'No linked business or request module'):
            self.assertIn(expected, SOURCE)
        self.assertIn("$linked = is_callable(array('SparkSprint_Customer_Projects','owner')) && (bool) SparkSprint_Customer_Projects::owner();", SOURCE)
        self.assertIn('SparkSprint_VoIP::render_call_preparation()', SOURCE)
        self.assertIn("is_callable(array('SparkSprint_VoIP','render_call_preparation'))", SOURCE)
        self.assertIn("current_user_can('sparksprint_sales_work') || current_user_can('sparksprint_sales_manage')", SOURCE)
        self.assertIn('.ss-portal__workspace-layout', PORTAL_CSS)
        self.assertIn('@media(max-width:800px)', PORTAL_CSS)
        self.assertIn('summary:focus-visible', PORTAL_CSS)
    def test_native_founder_and_workflow_directory(self):
        for expected in ("function founder_url()", "function owner_workspace()", "self::admin_request()", "current_user_can('manage_options')",
                         "is_callable(array('SparkSprint_Reporting','render_founder_workspace'))",
                         "SparkSprint_Reporting::render_founder_workspace()", "self::workflow_directory()",
                         "ss-portal-workflow-directory", "WordPress admin", "Workspace"):
            self.assertIn(expected, SOURCE)
        self.assertIn("if ($role==='administrator' && self::owner_workspace()==='founder')", SOURCE)
        self.assertNotIn('<iframe', SOURCE)
        for expected in ('.ss-portal__workflow-grid','.ss-founder-native','.ss-founder-fields','.ss-portal__hero','.ss-portal__nav-search'):
            self.assertIn(expected, APP_CSS)
        self.assertIn("search.addEventListener('input'", PORTAL_JS)
        self.assertIn("item.hidden = !show", PORTAL_JS)

    def test_soft_workspace_no_duplicate_hero(self):
        ui=(ROOT/'design-system.php').read_text()
        css=(ROOT/'assets/design-system.css').read_text()
        self.assertNotIn('Agency operations', SOURCE)
        self.assertNotIn('Run your agency from a single role-aware workspace', SOURCE)
        self.assertIn('ssui-page-anchor', SOURCE)
        self.assertIn('Role previews', SOURCE)
        self.assertIn('WordPress administration and recovery', SOURCE)
        self.assertIn('Screenshot & PDF', SOURCE)
        self.assertIn('All workflows', SOURCE)
        self.assertIn('class="ss-app-title"', ui)
        self.assertNotIn("self::badge('Private session'", ui)
        self.assertIn('.ss-founder-actions', css)
        self.assertIn('grid-template-columns:repeat(2,minmax(0,1fr))', css)

if __name__ == '__main__':
    unittest.main(verbosity=2)
