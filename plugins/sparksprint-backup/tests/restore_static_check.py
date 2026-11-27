from pathlib import Path
import unittest

root=Path(__file__).resolve().parents[1]
entry=(root/'sparksprint-backup.php').read_text()
restore=(root/'restore-preflight.php').read_text()

class RestoreChecks(unittest.TestCase):
    def test_registered_and_isolated(self):
        self.assertIn("require_once __DIR__ . '/restore-preflight.php'", entry)
        self.assertIn('SparkSprint_Restore_Preflight::boot();',entry)
        self.assertIn("add_action('admin_post_' . self::ACTION",restore)
        self.assertNotIn('admin_post_nopriv',restore)
        self.assertIn("current_user_can('manage_options')",restore)
        self.assertIn('check_admin_referer(self::ACTION)',restore)
        self.assertIn("in_array(wp_get_environment_type(), array('staging', 'local'), true)",restore)
        self.assertIn('is_uploaded_file',restore)
        self.assertIn('is_ssl()',restore)
    def test_no_restore_writes(self):
        for forbidden in ('extractTo(', 'file_put_contents(', 'move_uploaded_file(', 'eval(', 'exec(', 'shell_exec(', '$wpdb', 'wp_insert_', 'unlink($path'):
            self.assertNotIn(forbidden,restore)
        self.assertIn('No data was restored.',restore)
    def test_bound_integrity(self):
        self.assertIn('ZipArchive::CHECKCONS',restore)
        self.assertIn('ZipArchive::EM_AES_256',restore)
        self.assertIn('MAX_ARCHIVE_BYTES',restore)
        self.assertIn('MAX_INVENTORY_BYTES',restore)
        self.assertIn('SparkSprint_Backup::MAX_FILES',restore)
        self.assertIn('SparkSprint_Backup::MAX_BYTES - $total',restore)
        self.assertIn('getExternalAttributesIndex',restore)
        self.assertIn('self::valid_name',restore)
        self.assertIn('getStream',restore)
        self.assertIn("hash_init('crc32b')",restore)
        self.assertIn("$bytes !== $stat['size']",restore)
        self.assertIn("$inventory['content_files'] !== $files",restore)
    def test_temp_cleanup(self):
        self.assertIn('realpath($upload[\'tmp_name\'])',restore)
        self.assertIn("realpath($_SERVER['DOCUMENT_ROOT']",restore)
        self.assertIn('finally {\n            @unlink($temp);',restore)

if __name__=='__main__': unittest.main()
