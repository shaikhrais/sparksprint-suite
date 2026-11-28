import pathlib
import unittest
ROOT = pathlib.Path(__file__).resolve().parents[1]
SOURCE = (ROOT / 'sparksprint-voip.php').read_text()
PROVIDER = (ROOT / 'class-call-provider.php').read_text()
JS = (ROOT / 'assets/call.js').read_text()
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
        for token in ('wp_remote_', 'curl_', 'admin_post_nopriv_', 'wp_ajax_nopriv_', 'register_rest_route(', 'wp_schedule_'):
            self.assertNotIn(token,SOURCE+PROVIDER)
        for token in ('window.open(', 'location.href', '.click()', 'Device.connect('):
            self.assertNotIn(token, JS)
        self.assertIn("'tel:' . $number", PROVIDER)
    def test_call_permission(self):
        for token in ('SparkSprint_Sales::can_view', 'SparkSprint_Sales::call_permission', 'self::blocked($ref)', 'SparkSprint_Notifications::blocked', "if (!$lead || (int)$lead->opted_out", "strcmp((string)$lead->updated_at", "self::input('permission')!=='1'", "self::input('confirm')!=='1'", 'hash_equals', 'check_ajax_referer'):
            self.assertIn(token,SOURCE)
        self.assertIn("SPARKSPRINT_VOIP_ENABLE_NATIVE_HANDOFF===true",SOURCE)
    def test_popup(self):
        for token in ('<dialog', 'aria-labelledby', 'aria-live="polite"', 'data-handoff', 'wp_unique_id'):
            self.assertIn(token,SOURCE)
        for token in ('textContent', 'showModal', 'handoffExpiry', "credentials: 'same-origin'"):
            self.assertIn(token,JS)

if __name__ == '__main__': unittest.main(verbosity=2)
