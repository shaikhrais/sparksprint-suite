"""Structural source assertions; actual role/review behavior verified in runtime fixture."""
from pathlib import Path
s=(Path(__file__).resolve().parent.parent/'includes/hosting-privacy-evidence.php').read_text()
required=[
    "'public'=>false","'publicly_queryable'=>false","'show_ui'=>false","'show_in_rest'=>false","'can_export'=>false",
    "SparkSprint_Customers::exact_assigned_user","SparkSprint_Customers::current_business_id()","SparkSprint_Customers::assigned_ids",
    "array('sparksprint_customer')","current_user_can('manage_options')","'provider'","'region'","'backup_policy'","'backup_last'",
    "'restore'","'retention'","'subprocessors'","'privacy_terms'","'exit_process'","'unknown'","'reported'","'evidenced'","'concern'",
    "event>$observed","state==='evidenced'&&trim($reference)===''","valid_due","Review overdue","review_digest",
    "hash_equals(self::stamp($v),$d['digest'])","$d['version']!==self::id(self::field('version'))","check_admin_referer(self::ACTION)",
    "add_option($key,'locked'","$d['payload']['owner']","self::latest_reviewed($c['business'])","unset($v['reference'])",
    "No current administrator-reviewed evidence register","No live provider check, legal compliance certification","'withdrawn'",
    "not a compliance certification","sparksprint_customer_hosting_evidence","Internal source references are not displayed",
]
for x in required:assert x in s,x
for x in ('wp_remote_','wp_mail(','register_rest_route(','admin_post_nopriv','move_uploaded_file(','wp_handle_upload(','file_get_contents(','shell_exec(','exec('):
    assert x not in s,x
print(f"Hosting evidence: {len(required)+9} source assertions passed.")
