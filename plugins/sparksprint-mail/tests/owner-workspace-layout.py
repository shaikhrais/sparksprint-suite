"""Static presentation contract; real WP runtime checks remain in wp-smoke.php."""
from pathlib import Path
import re
import unittest
root=Path(__file__).resolve().parents[1]
src=(root/'sparksprint-mail.php').read_text()
screen=src.split('public static function screen() {',1)[1]
class MailOwnerLayout(unittest.TestCase):
    def test_workflow(self):
        self.assertEqual(re.findall(r"self::workspace_section\('([^']+)'",screen),[
            'ss-mail-configuration','ss-mail-connections','ss-mail-assignment',
            'ss-mail-folders','ss-mail-followup','ss-mail-compose'])
        for label in ['Mailbox workflow','Mailbox requests &amp; assignments','Mail follow-ups','Compose','Review exact message']:
            self.assertIn(label,screen)
        for marker in ['aria-labelledby','ss-mail-section:target','@media(max-width:650px)']:
            self.assertIn(marker,screen)
    def test_status_and_actions(self):
        for marker in ['Previously verified exact addresses','does not test current provider connectivity','Not configured','Staff API sending is separately enabled per mailbox','Provider verification alone grants no staff access','API message task references are not supported','Provider acceptance is not delivery']:
            self.assertIn(marker,screen)
        for marker in ["SparkSprint_Hostinger_Mail_API::owner_panel()","self::read_form('inbox','list','Inbox')","self::read_form('sent','list','Sent')","self::guard('ss_mail_read')","self::send_enabled() && !self::blocked","wp_nonce_field('ss_mail_send_'.","name=\"permission\"","name=\"confirm\"","Confirm & send one message","Discard preview","self::composer("]:
            self.assertIn(marker,screen)
        self.assertNotRegex(screen,r'\b(?:wp_mail|wp_remote_get|curl_exec|imap_open|wp_schedule_event)\s*\(')
    def test_version(self):
        self.assertIn('Version: 0.2.9',src)
        self.assertIn('Mail Suite 0.2.9',(root/'README.md').read_text())
if __name__=='__main__': unittest.main(verbosity=2)
