import unittest
from pathlib import Path
root=Path(__file__).resolve().parents[1]
php=(root/'sparksprint-backup.php').read_text()
js=(root/'progress.js').read_text()
class ProgressChecks(unittest.TestCase):
 def test_auth(self):
  self.assertIn("check_ajax_referer('sparksprint_backup_progress', 'nonce')",php)
  self.assertIn("get_current_user_id() . '_' . $job",php)
  self.assertNotIn("wp_ajax_nopriv",php)
 def test_counts(self):
  for name in ('tables_done','tables_total','files_done','files_total','rows','bytes'):
   self.assertIn(name,php);self.assertIn(name,js)
 def test_finalization(self):
  self.assertLess(php.index("if (!$zip->close())"),php.index("$last['percent'] = 100"))
  self.assertIn("Compressing and encrypting archive",php)
 def test_protected_progress(self):
  self.assertIn("self::private_dir()",php)
  self.assertIn("LOCK_EX",php)
  self.assertIn("EM_AES_256",php)
 def test_no_fake_total(self):
  self.assertIn("of current stage",js)
  self.assertIn("removeAttribute('value')",js)
if __name__=='__main__': unittest.main()
