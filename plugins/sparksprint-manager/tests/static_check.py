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
        keys = re.findall(r"^\s+'([a-z]+)'=>array\(", section, re.M)
        self.assertEqual(set(keys), set("analytics audit backup booking campaigns commerce content customers leads manager notifications partners portal projects proposals reporting sales seo services subscriptions support team voip workflows".split()))
        self.assertEqual(len(keys),24)
    def test_actual_inventory(self):
        for token in ("get_plugins()", "is_plugin_active(", "is_plugin_active_for_network(", "RequiresWP", "RequiresPHP", "version_compare", "PHP_VERSION", "esc_html"):
            self.assertIn(token,src)
        self.assertIn("runtime not tested",src)
    def test_no_write_or_external_actions(self):
        self.assertNotRegex(src,r"\b(activate_plugin|deactivate_plugins|delete_plugins|wp_remote_[a-z]+|wp_mail|update_option|update_site_option|register_rest_route)\s*\(")
if __name__ == '__main__':
    unittest.main(verbosity=2)
