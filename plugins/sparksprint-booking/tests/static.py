from pathlib import Path
import re
source=Path(__file__).resolve().parents[1].joinpath('sparksprint-booking.php').read_text()
checks = {
'private post type': "'public' => false" in source and "'publicly_queryable' => false" in source,
'REST disabled': "'show_in_rest' => false" in source,
'admin permissions': "'edit_post' => 'manage_options'" in source and "'create_posts' => 'do_not_allow'" in source,
'public nonce': 'wp_verify_nonce(self::input(\'ss_booking_nonce\')' in source,
'edit nonce': 'wp_verify_nonce(self::input(\'ss_booking_edit_nonce\')' in source,
'consent gate': "self::input('contact_consent') !== '1'" in source,
'email validation': '!is_email($email)' in source,
'local redirect': 'wp_safe_redirect(' in source and 'wp_validate_redirect(' in source,
'no outbound actions': not re.search(r'\b(?:wp_mail|wp_remote_get|wp_remote_post|curl_exec)\s*\(', source),
'digest throttling': 'hash_hmac(' in source and 'set_transient(' in source,
'privacy integration': 'wp_privacy_personal_data_exporters' in source and 'wp_privacy_personal_data_erasers' in source,
'manual scheduling gate': "($status === 'scheduled' && $appointment === '')" in source,
}
for name, passed in checks.items():
    print(f'{ "PASS" if passed else "FAIL" }: {name}')
assert all(checks.values())
print(f'{len(checks)} static checks passed. PHP/WordPress runtime not tested.')
