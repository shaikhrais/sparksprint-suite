"""Structural checks; executable tests are mailboxes-synthetic.php and wp-smoke.php."""
from pathlib import Path
base = Path(__file__).resolve().parent.parent
registry = (base / 'includes' / 'mailboxes.php').read_text()
mail = (base / 'sparksprint-mail.php').read_text()
assert 'admin_post_ss_mailbox_admin' in registry and 'admin_post_ss_mailbox_request' in registry
assert 'SPARKSPRINT_MAIL_ASSIGNED_PASSWORDS[$assigned_address]' in mail
assert 'SPARKSPRINT_MAIL_ENABLE_ASSIGNED_INBOX === true' in registry
assert not any(call in registry for call in ('create_mailbox(', 'wp_remote_', 'curl_', 'wp_mail(', 'smtp('))
assert 'OP_READONLY' in mail and 'FT_PEEK' in mail and '/validate-cert}' in mail
assert "'state'=>'requested'" in registry and "'confirmed'" in registry
assert 'is_user_member_of_blog($uid,get_current_blog_id())' in registry
assert 'can_access_address(get_current_user_id(),$address)' in mail
assert 'mail-task-runtime/wp-smoke.php' in (base / 'tests' / 'wp-smoke.php').read_text()
assert 'https://hpanel.hostinger.com/email/sparksprint.ca/accounts?location=list' in registry
print('PASS: registry/role/assignment structure, server-only readiness, no provisioning/sending, existing fixed TLS read-only, real WP smoke integration')

api=(base/'includes'/'hostinger-api.php').read_text()
assert 'https://api.mail.hostinger.com/api/v1' in api and 'CURLOPT_HTTPGET=>true' in api
assert 'CURLOPT_FOLLOWLOCATION=>false' in api and 'CURLOPT_SSL_VERIFYHOST=>2' in api and 'CURLOPT_SSL_VERIFYPEER=>true' in api
assert 'CURLOPT_WRITEFUNCTION' in api and 'self::LIMIT' in api and 'CURLOPT_VERBOSE=>false' in api
assert "array_keys($data['mailboxes'])!==[0]" in api and "self::get($address,'/me')" in api
assert 'SparkSprint_Mailboxes::can_access_address' in api and 'SYSTEM_SENDER' in api and 'info@sparksprint.ca' in registry
assert 'SPARKSPRINT_MAIL_API_TOKENS' in api and 'self::record($address)===$r' in api
assert not any(x in api for x in ('CURLOPT_POST=>true','wp_mail(', 'smtp(', 'register_rest_route'))
assert "CURLOPT_CUSTOMREQUEST=>'POST'" in api and ".'/send'" in api and 'exact_connection($address,true)' in api and 'staff_send_enabled($address)' in api
assert 'hostinger-api-wp-smoke.php' in (base/'tests'/'wp-smoke.php').read_text()
print('PASS: fixed TLS GET and separately authorized single-mailbox send API, response bound, exact token identity, staff assignment, system sender reserved, real WP fixture integrated')
