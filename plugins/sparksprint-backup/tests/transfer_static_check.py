from pathlib import Path
import unittest
r=Path(__file__).resolve().parents[1]
entry=(r/'sparksprint-backup.php').read_text(); t=(r/'transfer-manager.php').read_text(); js=(r/'progress.js').read_text()
class TransferChecks(unittest.TestCase):
    def test_explicit_encrypted_retention(self):
        self.assertIn("$retain !== '1' || $public_only",entry)
        self.assertIn('if ($retain && !$public_only)',entry)
        self.assertIn("SparkSprint_Transfer_Manager::stage($dir . '/site.zip', $job)",entry)
        self.assertIn('Private retention failed. Direct download still initiated',entry)
        self.assertIn('ZipArchive::EM_AES_256',t)
        self.assertIn('SPARKSPRINT_TRANSFER_DIR',t)
        self.assertIn('($permissions & 0077) !== 0',t)
        self.assertIn('self::within($root, $web)',t)
        self.assertIn('MAX_TOTAL_BYTES',t)
        self.assertIn('disk_free_space',t)
        self.assertIn('retain.disabled = publicOnly',js)
    def test_admin_transport_security(self):
        h=t.split('public static function handle()',1)[1]
        for s in ("current_user_can('manage_options')",'is_multisite()',"!== 'POST'",'!is_ssl()',"check_admin_referer(self::ACTION . ':' . $id)"):
            self.assertIn(s.replace("!== 'POST'","!=='POST'"),h)
        self.assertNotIn('admin_post_nopriv',t)
        self.assertIn("apply_filters('sparksprint_transfer_provider', null)",t)
        self.assertNotIn('wp_remote_',t)
        self.assertIn('No remote provider connected.',t)
    def test_resumable_progress_and_backoff(self):
        for s in ('staged','uploading','retry_wait','uploaded_unverified','verified','stalled','cleanup_pending','cleaned'): self.assertIn("'"+s+"'",t)
        self.assertIn('LOCK_EX | LOCK_NB',t)
        self.assertIn("@rename($tmp, $file)",t)
        self.assertIn('min(self::CHUNK',t)
        self.assertIn("$reply['offset'] <= $m['offset']",t)
        self.assertIn("$reply['offset'] > $m['offset']+$expected",t)
        self.assertIn('30 * (2 **',t)
        self.assertIn('MAX_RETRIES',t)
        self.assertIn('Idempotent by job ID',t)
    def test_exact_remote_verification_and_cleanup_confirmation(self):
        verify=t.split('private static function remote_matches',1)[1].split('public static function advance',1)[0]
        self.assertIn("($remote['id'] ?? null) === $m['remote_id']",verify)
        self.assertIn("($remote['bytes'] ?? null) === $m['bytes']",verify)
        self.assertIn("hash_equals($m['sha256'], $remote['sha256'])",verify)
        cleanup=t.split('public static function cleanup',1)[1].split('private static function jobs()',1)[0]
        self.assertIn('$confirmed !== true',cleanup)
        self.assertIn('if (!$verified)',cleanup)
        self.assertLess(cleanup.index('self::remote_matches'),cleanup.index('@unlink($p)'))
        self.assertIn("'cleanup_pending'",cleanup)
        self.assertIn('Local ZIP kept.',cleanup)
        self.assertIn("($_POST['confirm_cleanup']??null)==='yes'",t)
        self.assertNotIn('delete_object(',t)
    def test_no_password_or_secrets_in_manifest(self):
        manifest=t.split("$m = array('version'=>1",1)[1].split('self::save(',1)[0]
        self.assertNotIn('password',manifest)
        self.assertNotIn('token',manifest)
        self.assertIn("'sha256'=>$hash",manifest)
        self.assertIn("'mode'=>'full_encrypted'",manifest)
if __name__=='__main__':unittest.main()
