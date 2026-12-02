"""Source-level guard assertions, not PHP lint or WordPress integration."""
from pathlib import Path
import re
import unittest

SRC = (Path(__file__).resolve().parents[1] / "sparksprint-sales.php").read_text()
def function(name, next_name):
    start = SRC.index("function " + name + "(")
    return SRC[start:SRC.index("function " + next_name + "(", start)]

class SalesSourceTests(unittest.TestCase):
    def test_no_public_write_routes_or_communications(self):
        self.assertNotIn("admin_post_nopriv_", SRC)
        self.assertNotIn("register_rest_route(", SRC)
        self.assertFalse(re.search(r"\b(wp_mail|mail|wp_remote_get|wp_remote_post|curl_exec|curl_init|fsockopen)\s*\(", SRC))
        self.assertIn("register_activation_hook(", SRC)

    def test_roles_and_guards(self):
        guard = function("guard", "redirect")
        self.assertIn("current_user_can(self::MANAGE_CAP)", guard)
        self.assertIn("current_user_can(self::WORK_CAP)", guard)
        self.assertIn("check_admin_referer($action)", guard)
        self.assertIn("!== 'POST'", guard)
        self.assertIn("self::guard('ss_sales_assign', true)", function("assign", "update"))
        self.assertIn("self::guard('ss_sales_update')", function("update", "log"))
        self.assertIn("self::guard('ss_sales_log')", function("log", "menu"))

    def test_row_scope(self):
        for part in (function("update", "log"), function("log", "menu")):
            self.assertIn("self::can_view($row, $actor, $manager)", part)
            self.assertIn("assigned_user", part)
        self.assertIn("WHERE assigned_user = %d", SRC)
        self.assertIn("AND assigned_user = %d", function("log", "menu"))

    def test_default_block_and_sticky_optout(self):
        self.assertIn("DEFAULT 'blocked'", SRC)
        self.assertIn("'permission_state' => 'blocked'", function("create_assignment", "assign"))
        gate = function("call_permission", "guard")
        self.assertIn("permission_state !== 'approved'", gate)
        self.assertIn("empty($assignment->permission_evidence)", gate)
        self.assertIn("$assignment->status === 'Closed'", gate)
        self.assertIn("!(int) $lead->opted_out", gate)
        update = function("update", "log")
        self.assertIn("$row->permission_state !== 'opted_out'", update)
        self.assertIn("'permission_state' => $row->permission_state", update)
        self.assertIn("!self::call_permission($row)", function("log", "menu"))
        self.assertIn("'permission_state' => 'opted_out'", function("log", "menu"))

    def test_work_entry_and_summary(self):
        save = function("save_work", "log")
        for token in ("qualification", "requirements", "appointment_status", "appointment_utc", "self::schema_ready()", "self::can_view($row, $actor, $manager)"):
            self.assertIn(token, save)
        self.assertIn("return 'forbidden'", save)
        self.assertIn("wp_timezone()", function("appointment_utc", "statuses"))
        summary = function("summary", "render_summary")
        self.assertIn("current_user_can(self::MANAGE_CAP)", summary)
        self.assertIn("WHERE assigned_user = %d", summary)
        self.assertIn("AND a.assigned_user = %d AND l.actor_user = %d", summary)
        self.assertIn("qualification='Qualified'", summary)
        self.assertIn("appointment_status='Scheduled'", summary)

    def test_private_revenue_pipeline(self):
        lifecycle = (Path(__file__).resolve().parents[1] / "includes" / "lifecycle.php").read_text()
        self.assertIn("current_user_can('manage_options')", lifecycle)
        self.assertIn("lifecycle_revision", lifecycle)
        self.assertIn("sales_review(", lifecycle)
        self.assertIn("sales_agreement(", lifecycle)
        self.assertIn("delivery_order(", lifecycle)
        self.assertIn('order_reviewed_version', lifecycle)
        self.assertIn('confirm_order_terms', lifecycle)
        self.assertIn("self::guard('ss_sales_lifecycle', true)", SRC)
        self.assertNotRegex(lifecycle, r"\b(wp_mail|wp_remote_post|wp_remote_get|curl_exec)\s*\(")

    def test_private_manual_audit_report(self):
        report = (Path(__file__).resolve().parents[1] / "includes" / "audit-report.php").read_text()
        lifecycle = (Path(__file__).resolve().parents[1] / "includes" / "lifecycle.php").read_text()
        for key in ["public", "publicly_queryable", "show_in_rest", "show_ui", "can_export"]:
            self.assertIn("'" + key + "'=>false", report)
        for token in ["current_user_can('manage_options')", "check_admin_referer(", "source_digest", "hash_equals(",
                      "not_measured", "lcp_ms", "ttfb_ms", "X-Robots-Tag: noindex", "nocache_headers()", "esc_html("]:
            self.assertIn(token, report)
        self.assertIn("SparkSprint_Sales_Audit_Report::eligible", lifecycle)
        self.assertIn("bind_audit_report(", lifecycle)
        self.assertIn("lifecycle_revision", lifecycle)
        self.assertNotIn("admin_post_nopriv_", report)
        self.assertNotRegex(report, r"\b(wp_remote_get|wp_remote_post|wp_mail|curl_exec|file_get_contents|fsockopen|gethostbyname)\s*\(")

    def test_optional_readonly_reference(self):
        adapter = function("linked_lead", "call_permission")
        self.assertIn("class_exists('SparkSprint_Leads')", adapter)
        self.assertIn("SparkSprint_Leads::table()", adapter)
        self.assertIn("$wpdb->prepare(", adapter)
        self.assertNotIn("phone", adapter)
        self.assertNotIn("email", adapter)
        self.assertNotIn("$wpdb->update", adapter)
        self.assertIn("UNIQUE KEY source_ref (source,lead_reference)", SRC)

if __name__ == "__main__":
    unittest.main(verbosity=2)
