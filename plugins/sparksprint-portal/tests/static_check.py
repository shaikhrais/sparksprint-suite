from pathlib import Path
import unittest

SOURCE = (Path(__file__).resolve().parents[1] / 'sparksprint-portal.php').read_text()
class PortalChecks(unittest.TestCase):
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
    def test_private_route(self):
        self.assertIn('nocache_headers()', SOURCE)
        self.assertIn('noindex, nofollow', SOURCE)
        self.assertIn('is_user_logged_in()', SOURCE)
    def test_form_handlers(self):
        self.assertIn("wp_doing_ajax() || $pagenow === 'admin-post.php'", SOURCE)
        self.assertIn("array('response' => 403)", SOURCE)
if __name__ == '__main__':
    unittest.main(verbosity=2)
