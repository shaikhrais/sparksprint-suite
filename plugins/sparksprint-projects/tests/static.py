from pathlib import Path
import re
src=Path(__file__).resolve().parents[1].joinpath('sparksprint-projects.php').read_text()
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
 'no automatic actions or frontend': not re.search(r'\b(?:wp_mail|wp_remote_post|wp_remote_get|curl_exec|add_shortcode|register_rest_route)\s*\(', src),
}
for key,value in checks.items(): print(f"{'PASS' if value else 'FAIL'}: {key}")
assert all(checks.values())
print(f"{len(checks)} static checks passed. Runtime untested.")
