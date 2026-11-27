import pathlib
import re
import unittest
SOURCE = (pathlib.Path(__file__).resolve().parents[1] / 'sparksprint-notifications.php').read_text()
class Tests(unittest.TestCase):
    def test_private(self):
        for token in ["'public' => false", "'publicly_queryable' => false", "'show_in_rest' => false", "'can_export' => false", "'post_status'=>'private'"]:
            self.assertIn(token,SOURCE)
    def test_post_type_key_length(self):
        keys = re.findall(r"const (?:TYPE|SUPPRESS) = '([^']+)'", SOURCE)
        self.assertEqual(len(keys), 2)
        self.assertTrue(all(1 <= len(k) <= 20 for k in keys))
        self.assertIn("if (!post_type_exists(self::SUPPRESS)) return true;", SOURCE)
    def test_guard(self):
        self.assertIn("current_user_can('manage_options')",SOURCE)
        self.assertIn("check_admin_referer($action)",SOURCE)
        self.assertIn("!== 'POST'",SOURCE)
        for action in ('create','review','suppress'):
            self.assertIn("self::guard('ss_notification_"+action+"')",SOURCE)
    def test_suppression_and_evidence(self):
        self.assertIn("self::blocked($ref,$channel) || $evidence === ''",SOURCE)
        self.assertIn("'value'=>array($channel,'all')",SOURCE)
        self.assertIn("BLOCKED - opt-out",SOURCE)
    def test_no_delivery(self):
        for token in ('wp_mail(', 'wp_remote_', 'curl_', 'admin_post_nopriv_', 'wp_schedule_', 'register_rest_route('):
            self.assertNotIn(token,SOURCE)
    def test_escaped(self):
        self.assertIn("esc_html(get_post_meta",SOURCE)
        self.assertIn("esc_attr(get_post_meta",SOURCE)
if __name__ == '__main__': unittest.main(verbosity=2)
