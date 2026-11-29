"""Structural source checks, not evidence of a server seeing a file or an actual publishing connection."""
from pathlib import Path
import re
s=(Path(__file__).resolve().parent.parent/'creative-handoff.php').read_text()
required=[
    "'public'=>false","'publicly_queryable'=>false","'show_ui'=>false","'show_in_rest'=>false","'can_export'=>false",
    "'map_meta_cap'=>false","SparkSprint_Content::selected_variant_current($d)","SparkSprint_Content::brand_review_current($d)",
    "self::user_assigned($d['customer_id']","self::approved_source($snapshot['content_id'])===$snapshot",
    "self::staff_account(wp_get_current_user())","$d['assignee']===(int)get_current_user_id()",
    "hash_equals($source['fingerprint'],self::field('source_fingerprint'))","self::source_key($data['source'])",
    "add_option($key,'locked'","$current[1]['version']!==$expected","$saved[1]!==$data",
    "check_admin_referer(self::ADMIN_ACTION)","check_admin_referer(self::SUBMIT_ACTION.'_'.$id)",
    "self::normalize_submission","hash_equals($expected['sha256']","$actual['width']!==$expected['width']",
    "$actual['bytes']!==$expected['bytes']","'duration_ms'","'review_mode'","'submission_sha256'",
    "No server file inspection","private, no-store","form-action 'self'","post_only",
    "self::source_current($data['source'])","'cancelled'","'submitted'","'accepted'",
]
for x in required:assert x in s,x
for x in ('wp_remote_','wp_mail(','shell_exec(','exec(','proc_open(','move_uploaded_file(','wp_handle_upload(','register_rest_route(','admin_post_nopriv'):
    assert x not in s,x
print(f"Creative handoff: {len(required)+9} source assertions passed; actual file verification remains manual.")
