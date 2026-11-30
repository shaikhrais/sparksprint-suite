from pathlib import Path
root=Path(__file__).resolve().parents[1]
s=(root/'service-requests.php').read_text()
checks=['publicly_queryable\'=>false','show_in_rest\'=>false','can_export\'=>false','exact_assigned_user','current_business_id','sparksprint_customer','hash_equals','wp_verify_nonce','add_option($lock','delete_option($lock)','update_post_meta($id,self::META,wp_slash($new),$old)','post_status\'=>\'private','current_user_can(\'manage_options\')','esc_html','esc_attr','esc_url','wp_safe_redirect']
for test in checks:
    assert test in s,test
assert 'wp_remote_' not in s and 'wp_mail(' not in s
print(f'Service requests: {len(checks)+1} source checks passed; WordPress runtime pending.')
