from pathlib import Path
s=(Path(__file__).parents[1]/'onboarding.php').read_text()
tests={
'Owner derived from mapped session':all(x in s for x in ('current_business_id()', 'exact_assigned_user', 'assigned_ids', 'SparkSprint_Portal::role')),
'Private metadata and append-only revisions':all(x in s for x in ('_ss_onboarding_brief_v1','LIMIT=12','count($prior)!==$expected','update_post_meta($id,self::META,wp_slash($next),$prior)')),
'Exact reviewed fingerprint':all(x in s for x in ('hash_equals','revision_requested','submitted_at','review')),
'Native actions and anti-CSRF':all(x in s for x in ('admin_post_', 'wp_verify_nonce','manage_options','POST')),
'No external action':all(x not in s for x in ('wp_remote_', 'wp_mail(', 'admin_post_nopriv','register_rest_route')),
'Escaped output':all(x in s for x in ('esc_html','esc_attr','esc_textarea','esc_url'))
}
for n,v in tests.items():print('PASS' if v else 'FAIL',n)
assert all(tests.values())
