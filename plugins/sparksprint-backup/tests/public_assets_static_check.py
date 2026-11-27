from pathlib import Path
import unittest

r=Path(__file__).resolve().parents[1]
entry=(r/'sparksprint-backup.php').read_text()
public=(r/'public-assets.php').read_text()
js=(r/'progress.js').read_text()
restore=(r/'restore-preflight.php').read_text()

class PublicAssetsChecks(unittest.TestCase):
    def test_encrypted_is_default_and_server_enforced(self):
        self.assertIn('type="checkbox" id="ss-public-assets-only" name="public_assets_only" value="1"',entry)
        self.assertNotIn('name="public_assets_only" value="1" checked',entry)
        self.assertIn("$public_only = $scope === '1';",entry)
        self.assertIn("if (!$public_only && (strlen($password) < 16 || strlen($password) > 128))",entry)
        self.assertIn("check_admin_referer(self::ACTION)",entry)
        self.assertIn("if (!is_ssl())",entry)
        self.assertIn("current_user_can('manage_options')",entry)
        self.assertIn("$zip->setPassword($password)",entry)
        self.assertIn('ZipArchive::EM_AES_256',entry)
    def test_public_branch_cannot_dump_database_or_private_files(self):
        branch=entry.split('if ($public_only) {',1)[1].split('} else {',1)[0]
        self.assertIn('SparkSprint_Public_Assets::create',branch)
        self.assertNotIn('self::dump(',branch)
        self.assertNotIn('self::inventory(',branch)
        for forbidden in ('$wpdb','database.sql','inventory.json','RecursiveDirectoryIterator','get_plugins(', '->addFile('):
            self.assertNotIn(forbidden,public)
        self.assertIn("const FOLDER = 'sparksprint-public-backup'",public)
        self.assertIn('realpath($path) !== $path',public)
        self.assertIn('is_link($item[0])',public)
        self.assertIn("$opened['nlink'] !== 1",public)
        self.assertIn('getimagesizefromstring',public)
        self.assertIn('new DirectoryIterator($root)',public)
        self.assertIn('MAX_FILE_BYTES',public)
        self.assertIn('MAX_FILES',public)
        self.assertIn('MAX_BYTES',public)
    def test_setup_requires_explicit_admin_post_and_nonce(self):
        setup=public.split('public static function setup_handler()',1)[1].split('private static function scan',1)[0]
        self.assertIn("current_user_can('manage_options')",setup)
        self.assertIn('is_multisite()',setup)
        self.assertIn("($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'",setup)
        self.assertIn('check_admin_referer(self::SETUP_ACTION)',setup)
        self.assertIn('if (!is_ssl())',setup)
        self.assertIn('self::provision()',setup)
        self.assertIn('wp_safe_redirect',setup)
        self.assertIn("add_action('admin_post_' . SparkSprint_Public_Assets::SETUP_ACTION",entry)
        self.assertNotIn('admin_post_nopriv',entry)
    def test_setup_creates_empty_directory_only_and_dashboard_readiness(self):
        provision=public.split('public static function provision()',1)[1].split('public static function setup_handler()',1)[0]
        self.assertIn('@mkdir($expected, 0700, false)',provision)
        self.assertIn('self::expected_folder()',provision)
        self.assertIn('self::existing_folder($expected)',provision)
        for forbidden in ('copy(', 'file_put_contents(', 'RecursiveDirectoryIterator', 'wp_handle_upload', 'unlink(', 'chmod('):
            self.assertNotIn(forbidden,provision)
        status=public.split('public static function status()',1)[1].split('public static function provision()',1)[0]
        self.assertNotIn('mkdir(',status)
        self.assertNotIn('self::provision()',status)
        self.assertIn("'empty'",status)
        self.assertIn("'missing'",status)
        self.assertIn("disabled($public_state['state'] !== 'ready')",entry)
        self.assertIn('Folder ready · 0 eligible images.',entry)
        self.assertIn('Create empty public image folder',entry)
        self.assertIn('No files were copied or exported.',entry)
        self.assertIn("if (!$count) throw new RuntimeException('No curated public images found.');",public)
        self.assertIn('mode && mode.disabled',js)
    def test_clear_non_restore_labels(self):
        self.assertIn('Unencrypted. Not a site restore copy.',entry)
        self.assertIn('NOT A SITE RESTORE COPY.',public)
        self.assertIn('PUBLIC-ASSETS-ONLY-',entry)
        self.assertIn('Public-assets-only ZIPs are not supported.',restore)
        self.assertIn("publicOnly ? 'Not included'",js)
        self.assertIn("password.required = !publicOnly;",js)
        self.assertIn('not a restore copy',js)
if __name__=='__main__': unittest.main()
