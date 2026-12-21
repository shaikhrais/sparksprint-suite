from pathlib import Path
base=Path(__file__).resolve().parents[1]
php=(base/'includes/mailboxes.php').read_text()
js=(base/'assets/mail-workspace.js').read_text()
css=(base/'assets/mail-workspace.css').read_text()
api=(base/'includes/hostinger-api.php').read_text()
assert 'wp_ajax_ss_mail_workspace_read' in php and 'wp_ajax_nopriv_ss_mail_workspace_read' not in php
assert "check_ajax_referer('ss_mail_workspace_read','nonce',false)" in php
assert 'self::can_access_address($uid,$address)?$result:false' in php
assert 'role="tablist"' in php and 'data-mail-reply' in php and 'data-mail-forward' in php
assert 'textContent=' in js and 'innerHTML' not in js
assert 'endpoint.origin!==location.origin' in js and "credentials:'same-origin'" in js
assert 'AbortController' in js and 'current!==sequence' in js and 'showModal()' in js
assert 'hash_equals($source' in api and 'threaded_source($address,$draft' in api
assert '@media(max-width:650px)' in css
print('Staff mail workspace: private same-origin read, inert text, modal actions and responsive tabs.')