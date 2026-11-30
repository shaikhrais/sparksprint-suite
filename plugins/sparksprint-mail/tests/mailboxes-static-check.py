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
