from pathlib import Path
import unittest
root=Path(__file__).resolve().parents[1]
php=(root/'sparksprint-backup.php').read_text()
restore=(root/'restore-preflight.php').read_text()
js=(root/'progress.js').read_text()
css=(root/'admin.css').read_text()
class UI(unittest.TestCase):
    def test_scoped_assets(self):
        self.assertIn("$hook !== 'tools_page_sparksprint-backup'",php)
        self.assertIn("wp_enqueue_style('sparksprint-backup-admin'",php)
        self.assertIn('Version: 0.1.6',php)
    def test_real_metrics(self):
        for metric in ('tables','files','rows','bytes'):
            self.assertIn(f'id="ss-count-{metric}"',php)
            self.assertIn(f"getElementById('ss-count-{metric}')",js)
        self.assertIn('of current stage',js)
        self.assertIn('Archive created ≠ download or restore verified',php)
        self.assertIn('Verification is not restoration',restore)
        self.assertIn('Production upload locked',restore)
    def test_responsive_semantics(self):
        self.assertIn('<main class="wrap ss-backup"',php)
        self.assertIn('<progress id="ss-backup-percent"',php)
        self.assertIn('aria-label="Current backup stage progress"',php)
        self.assertIn('role="status" aria-live="polite"',php)
        self.assertIn('for="ss-archive-password"',php)
        self.assertIn('for="ss-restore-file"',restore)
        self.assertIn('scope="col"',php)
        self.assertIn('@media(max-width:600px)',css)
        self.assertIn('@media(prefers-reduced-motion:reduce)',css)
        self.assertIn(':focus-visible',css)
if __name__=='__main__':unittest.main()
