import pathlib, re, unittest
SOURCE=(pathlib.Path(__file__).resolve().parents[1]/'sparksprint-messaging.php').read_text()
class Tests(unittest.TestCase):
    def test_private_wordpress_types(self):
        keys=re.findall(r"const (?:CONSENT|OPTOUT|TEMPLATE|QUEUE)='([^']+)'",SOURCE)
        self.assertEqual(len(keys),4)
        self.assertTrue(all(len(k)<=20 for k in keys))
        for token in ("'publicly_queryable'=>false","'show_in_rest'=>false","'can_export'=>false","'post_status'=>'private'","'show_ui'=>false"):
            self.assertIn(token,SOURCE)
    def test_auth(self):
        for token in ("current_user_can('manage_options')","check_admin_referer('ss_msg_'.$action)","!=='POST'"):
            self.assertIn(token,SOURCE)
        for action in ('consent','optout','template','template_review','queue','queue_approve','dry_run','settings'):
            self.assertIn("self::guard('"+action+"')",SOURCE)
    def test_optout_and_consent(self):
        for token in ("array($channel,'all')","self::blocked($key,$channel,$reference)","self::crm_allows($reference,$key,$purpose)","self::meta($id,'basis')==='express'","SparkSprint_Notifications::blocked"):
            self.assertIn(token,SOURCE)
    def test_local_dry_run_only(self):
        for token in ('wp_remote_', 'curl_', 'admin_post_nopriv_', 'wp_ajax_nopriv_', 'register_rest_route(', 'wp_schedule_', 'api.twilio.com', 'TWILIO_AUTH_TOKEN'):
            self.assertNotIn(token,SOURCE)
        self.assertIn('new SparkSprint_Messaging_Dry_Run()',SOURCE)
        self.assertIn("'dry_run_passed'",SOURCE)
    def test_review_and_state(self):
        for token in ('self::template_hash', 'hash_equals', "self::meta($template_id,'state')!=='approved'", "self::input('confirm')!=='1'", "self::meta($id,'state')!=='approved'", "self::readiness"):
            self.assertIn(token,SOURCE)
if __name__=='__main__': unittest.main(verbosity=2)
