from pathlib import Path
s=(Path(__file__).resolve().parents[1]/'handover.php').read_text()
for expected in ['private static function history','current_business_id','SparkSprint_Customer_Onboarding::owner','hash_equals','wp_verify_nonce','current_user_can','update_post_meta','esc_textarea','nocache_headers','fputcsv','Content-Disposition','X-Content-Type-Options']:
    assert expected in s,expected
assert 'wp_remote_' not in s
print('Handover: 13 source assertions passed; runtime pending.')
