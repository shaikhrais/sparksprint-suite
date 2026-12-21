from pathlib import Path
import re
src=Path(__file__).resolve().parents[1].joinpath('sparksprint-projects.php').read_text()
review=Path(__file__).resolve().parents[1].joinpath("acceptance.php").read_text()
handoff=Path(__file__).resolve().parents[1].joinpath("order-handoff.php").read_text()
checks={
 'project and task records': all(x in src for x in ["'ss_delivery_project'", "'ss_delivery_task'"]),
 'private and no public query': " 'public' => false" in src and "'publicly_queryable' => false" in src,
 'no REST exposure': "'show_in_rest' => false" in src,
 'private storage hook': "add_filter('wp_insert_post_data'" in src and "$data['post_status'] = 'private'" in src,
 'admin capability mapping': "array_fill_keys([" in src and "], 'manage_options')" in src,
 'save permission and nonce': "current_user_can('manage_options')" in src and "current_user_can('edit_post', $id)" in src and "wp_verify_nonce(self::input('ss_delivery_nonce')" in src,
 'site member check': "is_user_member_of_blog($assignee, get_current_blog_id())" in src,
 'verified parent type': "$project->post_type !== self::PROJECT" in src and "current_user_can('edit_post', $project->ID)" in src,
 'validation of scope and due dates': "sanitize_textarea_field(" in src and "self::valid_date($due)" in src,
 'status allow-list': "in_array($status, self::statuses(" in src,
 'output escaping': all(x in src for x in ['esc_textarea(', 'esc_html(', 'esc_attr(', 'esc_url(']),
 'private customer-safe review type': all(x in review for x in ("'ss_delivery_review'","'show_ui'=>false","'show_in_rest'=>false","'can_export'=>false","private_storage")),
 'dedicated customer mapping and immutable project binding': all(x in review for x in ("current_business_id","exact_assigned_user","assigned_ids","self::mapping","add_option($lock","self::owned")),
 'exact version and fingerprint decision': all(x in review for x in ("hash_equals","$last['sequence']!==$expected","update_post_meta($id,self::META,wp_slash($next),$r)","$confirm!==true","review_open")),
 'explicit onboarding and delivery review': all(x in review for x in ("brief","brand","access","delivery","self::ready","Submit exact revision","not a contract signature")),
 'native role and nonce forms': all(x in review for x in ("admin_post_","wp_verify_nonce","REQUEST_METHOD","sparksprint_portal_dashboard","wp_nonce_field")),
 'canonical order source and exact customer binding': all(x in handoff for x in ('delivery_order($root)','hash_equals','bind_order_project','current_owner','eligible_assignee','add_option($lock')),
 'staff task assigned and replay guarded': all(x in handoff for x in ("'_ss_delivery_status'=>'todo'","'_ss_delivery_project'","'_ss_delivery_assignee'","$rows!==[$source]","'replay'=>true","array_reverse($created)")),
 'review summary owner and bounded UTC evidence': all(x in review for x in ('monthly_summary',"numberposts'=>101","$r['business']!==$business","substr($e['at'],0,7)!==$month","'partial'=>count($ids)>100")),
 'assigned manager exact role and mapping': all(x in review for x in ('account_summary_owner','SparkSprint_Account_Management::owns($business)','get_post_meta($business,SparkSprint_Account_Management::OWNER,false)','maybe_serialize($expected)','self::mapping($id)!==$expected')),
 'status-only fixed counts': all(x in review for x in ("'projects'=>array_fill_keys","'reviews'=>array_fill_keys","self::account_summary_owner($business)===$owner?$out:null")),
 'no automatic actions or frontend': not re.search(r'\b(?:wp_mail|wp_remote_post|wp_remote_get|curl_exec|add_shortcode|register_rest_route)\s*\(', src+review+handoff),
}
for key,value in checks.items(): print(f"{'PASS' if value else 'FAIL'}: {key}")
assert all(checks.values())
print(f"{len(checks)} static checks passed. Runtime untested.")
