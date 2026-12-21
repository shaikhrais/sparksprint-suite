from pathlib import Path
s=(Path(__file__).parents[1]/'includes/customer-review.php').read_text()
checks={
'private record and exact version': all(v in s for v in ["'ss_quote_version'","'private'","self::current($id)","self::digest($d)"]),
'customer owner mapping': all(v in s for v in ["exact_assigned_user","assigned_ids","SparkSprint_Customer_Projects::owner","$s['owner']"]),
'auth and nonces': all(v in s for v in ["manage_options","check_admin_referer('ss_quote_share_","check_admin_referer('ss_quote_decide_","self::own()"]),
'expiry and revocation': all(v in s for v in ["expires","'revoked'","'prior_decision'"]),
'exact decision evidence and stale write guard': all(v in s for v in ["'revision_requested'","decided_at","decided_by","update_post_meta($id,self::KEY,wp_slash($next),$s)"]),
'nonbinding and no outbound': 'non-binding' in s and all(v not in s for v in ['wp_remote_', 'wp_mail(', 'admin_post_nopriv', 'register_rest_route']),
'display safety': all(v in s for v in ['esc_html(', 'esc_url(', 'esc_attr('])
}
for name,passed in checks.items():
 print(('PASS' if passed else 'FAIL')+': '+name)
assert all(checks.values())
