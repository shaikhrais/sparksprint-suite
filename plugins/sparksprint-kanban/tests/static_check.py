from pathlib import Path
import unittest
ROOT=Path(__file__).resolve().parents[1]
SOURCE=(ROOT/'sparksprint-kanban.php').read_text()
JS=(ROOT/'assets/kanban.js').read_text()
CSS=(ROOT/'assets/kanban.css').read_text()
class KanbanTests(unittest.TestCase):
    def test_canonical_table(self):
        self.assertIn('SparkSprint_Leads::table()',SOURCE)
        self.assertIn('SparkSprint_Leads::statuses()',SOURCE)
        self.assertNotIn('CREATE TABLE',SOURCE)
        self.assertNotIn('dbDelta',SOURCE)
    def test_capability_nonce_and_method(self):
        self.assertIn('current_user_can(SparkSprint_Leads::CAP)',SOURCE)
        self.assertIn("['REQUEST_METHOD'] ?? '') !== 'POST'",SOURCE)
        self.assertIn("wp_verify_nonce(self::field($_POST,'ss_kanban_nonce'), self::ACTION . '_' . $id)",SOURCE)
        self.assertNotIn('admin_post_nopriv_',SOURCE)
        self.assertIn("if (!self::permitted()) return 'denied'",SOURCE)
    def test_atomic_stage_update_only(self):
        self.assertIn("array('status'=>$to, 'updated_at'=>current_time('mysql', true))",SOURCE)
        self.assertIn("array('id'=>$id, 'status'=>$from)",SOURCE)
        self.assertIn("'conflict'",SOURCE)
        self.assertIn("array('%s','%s'), array('%d','%s')",SOURCE)
    def test_minimum_data_and_permission(self):
        self.assertIn('SELECT id, business, service, status, followup, opted_out, reply_consent, marketing_consent',SOURCE)
        self.assertNotIn('SELECT *',SOURCE)
        self.assertIn('Do not contact',SOURCE)
        self.assertIn('do not grant contact permission',SOURCE)
    def test_confirmed_drag_and_keyboard(self):
        self.assertIn('draggable="true"',SOURCE)
        self.assertIn('name="to_status"',SOURCE)
        self.assertIn('Move stage',SOURCE)
        self.assertIn('A drop alone does not save',SOURCE)
        self.assertIn('selector.value = target',JS)
        self.assertNotIn('.submit(',JS)
        self.assertNotIn('fetch(',JS)
        self.assertIn('focus-visible',CSS)
        self.assertIn('@media(max-width:782px)',CSS)
    def test_no_outbound_actions(self):
        for term in ('wp_mail(','wp_remote_','curl_','register_rest_route','add_role(','add_cap('):
            self.assertNotIn(term,SOURCE)
        self.assertNotIn('XMLHttpRequest',JS)
    def test_bounded_query(self):
        self.assertIn('const PER_STAGE = 20',SOURCE)
        self.assertIn('LIMIT %d OFFSET %d',SOURCE)
    def test_demo_isolation(self):
        demo=SOURCE.split('private static function demo_screen()',1)[1].split('public static function screen()',1)[0]
        for term in ('wpdb','SparkSprint_Leads::','admin-post.php','wp_nonce_field','<form'):
            self.assertNotIn(term,demo)
        self.assertIn('DEMO ONLY',demo)
        self.assertEqual(demo.count('DEMO · Fictional'),9)
        self.assertIn('if (self::demo_requested()) { self::demo_screen(); return; }',SOURCE)
        js=(ROOT/'assets/demo.js').read_text()
        for term in ('fetch(', 'XMLHttpRequest', 'localStorage', 'sessionStorage', '.submit('):
            self.assertNotIn(term,js)
if __name__=='__main__': unittest.main(verbosity=2)
