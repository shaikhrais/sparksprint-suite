import pathlib
import unittest
SOURCE = (pathlib.Path(__file__).resolve().parents[1] / 'sparksprint-voip.php').read_text()
class Tests(unittest.TestCase):
    def test_private(self):
        for token in ["'public'=>false","'publicly_queryable'=>false","'show_in_rest'=>false","'can_export'=>false","'post_status'=>'private'"]:
            self.assertIn(token,SOURCE)
    def test_guard(self):
        for token in ["current_user_can('manage_options')","check_admin_referer($action)","!== 'POST'"]:
            self.assertIn(token,SOURCE)
        for action in ('log','settings','suppress'):
            self.assertIn("self::guard('ss_voip_"+action+"')",SOURCE)
    def test_suppression(self):
        self.assertIn("$outcome === 'opt_out'",SOURCE)
        self.assertIn("self::save_suppression($ref)",SOURCE)
        self.assertIn("self::blocked($ref) ? 'blocked'",SOURCE)
        self.assertIn("'unverified'",SOURCE)
    def test_reset(self):
        self.assertIn("!== $provider || $provider === 'none'",SOURCE)
        self.assertIn("array_fill_keys(array_keys($flags),false)",SOURCE)
    def test_limits(self):
        self.assertIn("(int)$duration > 86400",SOURCE)
    def test_no_outbound_requests(self):
        for token in ('wp_remote_', 'curl_', 'admin_post_nopriv_', 'register_rest_route(', 'wp_schedule_', 'tel:'):
            self.assertNotIn(token,SOURCE)
if __name__ == '__main__': unittest.main(verbosity=2)
