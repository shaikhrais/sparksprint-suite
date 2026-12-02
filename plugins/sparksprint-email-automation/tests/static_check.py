import re, unittest
from pathlib import Path
root=Path(__file__).resolve().parents[1]
src=(root/'sparksprint-email-automation.php').read_text()
class Checks(unittest.TestCase):
 def test_no_transport_or_background(self):
  self.assertNotRegex(src,r'\b(wp_mail|wp_remote_[a-z]+|curl_exec|imap_open|wp_schedule_event|wp_schedule_single_event|register_rest_route|wp_ajax_nopriv)\s*\(')
  self.assertNotIn('admin_post_nopriv_',src)
  self.assertNotIn('SparkSprint_Mail::',src)
 def test_admin_and_nonce(self):
  guard=src.split('private static function guard(',1)[1].split('private static function input',1)[0]
  for token in ("current_user_can(self::CAP)", "'POST'", 'check_admin_referer'): self.assertIn(token,guard)
  self.assertIn("self::guard('ss_ea_approve_'.$id)",src)
 def test_minimal_consent_context(self):
  ledger=(root/'includes/preferences-store.php').read_text()
  self.assertIn('SELECT id,status FROM %i WHERE id=%d',src)
  self.assertIn('SparkSprint_Email_Preferences_Store::read_snapshot',src)
  self.assertIn('SELECT id,marketing_consent,reply_consent,consent_version,consent_at,opted_out',ledger)
  self.assertNotRegex(src+ledger,r'(?i)SELECT[^\n]*\bemail(?:_key)?\b[^\n]*FROM')
  self.assertIn('SparkSprint_Notifications::SUPPRESS',ledger)
  self.assertIn("$suppression!==false",ledger)
  self.assertIn('SparkSprint_Leads::CONSENT_VERSION',src)
 def test_approval_guard_and_atomic_state(self):
  approve=src.split('public static function approve()',1)[1].split('public static function menu()',1)[0]
  for token in ("permission_review","review_pending","approved_rehearsal","self::TTL","self::read_context","self::simulate","self::digest","get_current_user_id()","hash_equals","$wpdb->update"):
   self.assertIn(token,approve)
 def test_ui_no_recipient(self):
  self.assertIn('CRM lead ID (0 = synthetic sample)',src)
  self.assertIn('Approve this rehearsal only. No message will be sent.',src)
  self.assertNotIn('name="to"',src)
if __name__=='__main__': unittest.main(verbosity=2)
