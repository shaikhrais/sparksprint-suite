import re
import unittest
from pathlib import Path
src = (Path(__file__).resolve().parents[1] / "sparksprint-manager.php").read_text()
class ManagerSourceTests(unittest.TestCase):
    def test_admin_only(self):
        self.assertIn("const CAP = 'manage_options'", src)
        self.assertIn("if (!current_user_can(self::CAP)) wp_die", src)
        self.assertIn("'response'=>403", src)
    def test_full_catalog(self):
        section = src.split("static function catalog()",1)[1].split("static function classify",1)[0]
        keys = re.findall(r"^\s+'([a-z-]+)'=>array\(", section, re.M)
        self.assertEqual(set(keys), set("analytics audit backup booking campaigns commerce content customers leads mail manager notifications partners portal projects proposals reporting sales seo services subscriptions support team voip workflows kanban email-automation messaging meta-leads".split()))
        self.assertEqual(len(keys),29)
    def test_actual_inventory(self):
        for token in ("get_plugins()", "is_plugin_active(", "is_plugin_active_for_network(", "RequiresWP", "RequiresPHP", "version_compare", "PHP_VERSION", "esc_html"):
            self.assertIn(token,src)
        self.assertIn("runtime not tested",src)
    def test_no_plugin_activation_deletion_or_external_action(self):
        self.assertNotRegex(src,r"\b(activate_plugin|deactivate_plugins|delete_plugins|wp_remote_[a-z]+|wp_mail|download_url|register_rest_route)\s*\(")
    def test_staging_fail_closed(self):
        for token in ("!is_ssl()", "'staging','local'", "SPARKSPRINT_MANAGER_ALLOW_STAGING_INSTALL !== true", "SPARKSPRINT_MANAGER_STAGING_HOST", "is_multisite()", "'sparksprint.ca','www.sparksprint.ca'", "home_url('/')", "site_url('/')"):
            self.assertIn(token,src)
    def test_request_and_guard_order(self):
        install = src.split("static function install()",1)[1].split("static function screen()",1)[0]
        for token in ("'POST'", "current_user_can('install_plugins')", "check_admin_referer('ss_manager_install_' . $key)", "self::verified_archive", "WP_Filesystem()", "add_option(self::LOCK", "file_exists($path) || is_link($path)", "'overwrite_package'=>false", "hash_file('sha256',$temp)"):
            self.assertIn(token,install)
            self.assertLess(install.index(token),install.index("$upgrade->install(") + 100)
    def test_no_arbitrary_package_input(self):
        self.assertIn("self::guarded_data('sparksprint-' . $key . '.zip.php'",src)
        self.assertIn("hash_equals($expected,hash('sha256',$json))",src)
        self.assertIn("hash_equals($entry['sha256'],hash('sha256',$raw))",src)
        self.assertIn("base64_decode(",src)
if __name__ == '__main__':
    unittest.main(verbosity=2)
