from pathlib import Path
plugins=Path(__file__).resolve().parents[2]
s=(plugins/'sparksprint-leads'/'sparksprint-leads.php').read_text()
a=(plugins/'sparksprint-analytics'/'includes'/'elementor-leads.php').read_text()
for marker in ['ss-audit-form','Website audit','sparksprint_shortcode_lead_notice','sparksprint_public_conversion_created']:
    assert marker in s,marker
for marker in ['ss_conversion_receipt_', 'random_bytes(16)', 'DONOTCACHEPAGE', 'nocache_headers()', "'httponly'=>true", "'secure'=>true", "'samesite'=>'Lax'", 'delete_transient($key)']:
    assert marker in a,marker
submit=s.split('public static function submit()',1)[1].split('private static function fields',1)[0]
assert submit.index('$result = self::create($_POST, true)') < submit.index("if ($result === 'created')") < submit.index("do_action('sparksprint_public_conversion_created'")
assert 'ss_audit_receipt_' not in s
redirect=s.split('private static function public_redirect(',1)[1].split('public static function submit(',1)[0]
assert redirect.index('nocache_headers()') < redirect.index('wp_safe_redirect(')
assert "remove_query_arg(['ss_lead','ss_audit_receipt']" in redirect
print('Audit notice and server-gated one-use conversion receipt source checks; URL token retired')
