import re
import unittest
from pathlib import Path
src = (Path(__file__).resolve().parents[1] / "sparksprint-workflows.php").read_text()
class WorkflowsSourceTests(unittest.TestCase):
    def test_private_and_native_admin(self):
        for pair in ("'public' => false", "'publicly_queryable' => false", "'show_in_rest' => false", "'rewrite' => false", "'manage_options'"):
            self.assertIn(pair, src)
        self.assertIn("$data['post_status'] = 'private'", src)
    def test_meta_guard(self):
        save = src.split("static function save(",1)[1].split("static function notice(",1)[0]
        for guard in ("current_user_can(self::CAP)", "current_user_can('edit_post',$id)", "wp_verify_nonce", "wp_is_post_revision", "wp_is_post_autosave", "is_user_member_of_blog", "self::valid_date"):
            self.assertIn(guard, save)
            self.assertLess(save.index(guard), save.index("update_post_meta"))
    def test_dashboard_scoped_and_bounded(self):
        widget = src.split("static function widget(",1)[1]
        for string in ("current_user_can(self::CAP)", "'post_status'=>'private'", "'posts_per_page'=>25", "'open','in_progress','blocked'", "modify('+7 days')", "esc_html", "esc_url"):
            self.assertIn(string, widget)
    def test_no_external_actions(self):
        self.assertNotRegex(src, r'\b(wp_mail|wp_remote_[a-z]+|curl_exec|wp_schedule_event|register_rest_route|wp_ajax_nopriv)\s*\(')
    def test_reminder_logic(self):
        for label in ("'overdue'", "'today'", "'upcoming'", "'scheduled'", "'closed'", "'unscheduled'"):
            self.assertIn(label, src)
if __name__ == '__main__':
    unittest.main(verbosity=2)
