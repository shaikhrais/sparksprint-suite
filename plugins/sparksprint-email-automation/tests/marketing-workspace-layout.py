"""Source-level contract checks for guided workspace, runnable without WordPress."""
import re
from pathlib import Path
import unittest
root = Path(__file__).resolve().parents[1]
src = (root/'includes/marketing-workspace.php').read_text()
css = (root/'assets/admin.css').read_text()
class WorkspaceLayout(unittest.TestCase):
    def test_step_order(self):
        starts = re.findall(r"self::section_start\('([^']+)','([^']+)'", src)
        self.assertEqual(starts[:5], [
            ('ss-ea-template','1'), ('ss-ea-audience','2'),
            ('ss-ea-flow','3'), ('ss-ea-campaign','4'), ('ss-ea-review','5')])
        self.assertEqual(len(starts), len(set(starts)))
        self.assertEqual(len(starts), len(re.findall(r'self::section_end\(',src)))
    def test_navigation_and_forms(self):
        for token in ['Campaign preparation steps','Optional marketing tools','Not yet saved','Review required','Open visual automation editor','aria-labelledby','method="post"','ss_ea_asset_save','ss_ea_asset_preview','name="spec"','Edit as new revision','Preview only']:
            self.assertIn(token,src)
        self.assertIn("ss-ea-marketing",src)
        self.assertIn("ss-ea-workspace-section:target",css)
        self.assertIn("@media(max-width:600px)",css)
        self.assertIn(":focus-visible",css)
    def test_limits(self):
        for token in ['No contacts are enrolled','no delivery provider is connected','no mail is sent','does not authorize delivery','No provider connection','fictional activity']:
            self.assertIn(token,src)
        self.assertNotRegex(src,r'\b(?:wp_mail|wp_schedule_event|register_rest_route)\s*\(')
if __name__ == '__main__': unittest.main(verbosity=2)
