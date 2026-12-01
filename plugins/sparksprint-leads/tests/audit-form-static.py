from pathlib import Path
s=(Path(__file__).resolve().parents[1]/'sparksprint-leads.php').read_text()
for marker in ['ss-audit-form','Website audit','ss_audit_receipt_','random_bytes(16)','sparksprint_shortcode_lead_notice','audit_nocache','DONOTCACHEPAGE']:
    assert marker in s,marker
assert s.index('$result = self::create($_POST, true)') < s.index("do_action('sparksprint_shortcode_lead_notice'")
print('Audit notice and receipt only after new saved lead')

redirect=s.split('private static function public_redirect(',1)[1].split('public static function submit(',1)[0]
assert redirect.index('nocache_headers()') < redirect.index('wp_safe_redirect(')
