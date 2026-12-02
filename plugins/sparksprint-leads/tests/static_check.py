"""Local source-level guard checks. Not a substitute for PHP lint or WordPress execution."""
from pathlib import Path
import re
import unittest

ROOT = Path(__file__).resolve().parents[1]
SOURCE = (ROOT / "sparksprint-leads.php").read_text()

def method(name, following):
    start = re.search(r"function\s+" + name + r"\(", SOURCE)
    end = re.search(r"function\s+" + following + r"\(", SOURCE[start.end():])
    return SOURCE[start.start():start.end() + end.start()]

class SourceChecks(unittest.TestCase):
    def test_entry_points(self):
        self.assertIn("Plugin Name: SparkSprint Leads", SOURCE)
        self.assertIn("register_activation_hook(", SOURCE)
        self.assertIn("add_shortcode('sparksprint_lead_form'", SOURCE)
        self.assertIn("admin_post_nopriv_sparksprint_lead_submit", SOURCE)
        self.assertNotIn("admin_post_nopriv_sparksprint_lead_update", SOURCE)
        self.assertNotIn("admin_post_nopriv_sparksprint_lead_create", SOURCE)
        self.assertNotIn("register_rest_route(", SOURCE)

    def test_authorization_order(self):
        guard = method("admin_guard", "admin_redirect")
        self.assertIn("current_user_can(self::CAP)", guard)
        self.assertIn("check_admin_referer($action)", guard)
        self.assertIn("!== 'POST'", guard)
        update = method("admin_update", "menu")
        create = method("admin_create", "valid_followup")
        self.assertLess(update.index("self::admin_guard"), update.index("$wpdb->update"))
        self.assertLess(create.index("self::admin_guard"), create.index("self::create"))
        self.assertIn("current_user_can(self::CAP)", SOURCE[SOURCE.index("function screen("):])

    def test_capture_checks(self):
        submit = method("submit", "fields")
        self.assertLess(submit.index("wp_verify_nonce("), submit.index("self::create("))
        self.assertIn("!== 'POST'", submit)
        self.assertIn("get_transient(", submit)
        validate = method("validate", "create")
        self.assertIn("is_email($email)", validate)
        self.assertIn("reply_consent') !== '1'", validate)
        self.assertIn("'reply_consent' => $public ? 1 : 0", validate)
        self.assertIn("'marketing_consent' => $public &&", validate)
        self.assertIn("sanitize_text_field", validate)

    def test_deduplication_and_opt_out(self):
        self.assertIn("UNIQUE KEY email_key (email_key)", SOURCE)
        self.assertIn("strtolower(sanitize_email", SOURCE)
        create = method("create", "public_redirect")
        self.assertIn("$wpdb->prepare(", create)
        self.assertIn("return 'duplicate'", create)
        self.assertNotIn("$wpdb->replace", create)
        update = method("admin_update", "menu")
        self.assertNotIn("['opted_out'] = 0", update)
        self.assertIn("['opted_out'] = 1", update)
        self.assertIn("esc_textarea($row->notes", SOURCE)

    def test_conversion_signal_only_after_new_public_record(self):
        submit = method("submit", "fields")
        signal = "do_action('sparksprint_public_lead_saved', 'website_inquiry');"
        self.assertEqual(SOURCE.count(signal), 1)
        self.assertIn("if ($result === 'created') {\n            " + signal, submit)
        self.assertLess(submit.index("self::create($_POST, true)"), submit.index(signal))

    def test_owner_website_correction_is_bounded(self):
        update = method("admin_update", "menu")
        self.assertIn("isset($_POST['website'])", update)
        self.assertIn("self::normalize_website(", update)
        self.assertIn("$data['website']=$website", update)
        self.assertNotIn("$data['reply_consent']", update)
        self.assertNotIn("$data['marketing_consent']", update)
        self.assertIn("name=\"website\"", SOURCE)

    def test_no_external_communications(self):
        forbidden = r"\b(wp_mail|mail|wp_remote_get|wp_remote_post|curl_exec|curl_init|fsockopen)\s*\("
        self.assertIsNone(re.search(forbidden, SOURCE))

if __name__ == "__main__":
    unittest.main(verbosity=2)
