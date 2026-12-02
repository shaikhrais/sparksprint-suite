from pathlib import Path
base=Path(__file__).resolve().parents[1]
main=(base/'sparksprint-leads.php').read_text()
action=(base/'includes/elementor-inquiry.php').read_text()
for marker in ['ss_business','ss_reply_consent',"$out['reply_consent']='1'","'marketing_consent'=>'0'",'self::create($input,true)','website_inquiry','sslead_elementor_','wp_slash($out)']:
    assert marker in main,marker
assert 'ss_crm_inquiry' in action and "$record->get('fields')" in action
assert 'add_error_message' in action
print('Elementor CRM action is explicit and consent-gated')
