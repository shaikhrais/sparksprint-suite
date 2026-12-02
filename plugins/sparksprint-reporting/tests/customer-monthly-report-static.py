"""Source checks only; runtime/actual browser print and CSV are verified separately."""
from pathlib import Path
p=Path(__file__).resolve().parent.parent
s=(p/'customer-monthly-reports.php').read_text()
entry=(p/'sparksprint-reporting.php').read_text()
required=[
    "'public'=>false","'publicly_queryable'=>false","'show_ui'=>false","'show_in_rest'=>false","'can_export'=>false",
    "current_user_can('manage_options')","SparkSprint_Customers::current_business_id()","SparkSprint_Customers::exact_assigned_user($business)",
    "array('sparksprint_customer')","SparkSprint_Customers::assigned_ids","customer_calendar_posts($business,$month,$page,true)",
    "SparkSprint_Support_Conversations::read","response_evidence($v)","SparkSprint_Dashboard_Requests::exact","SparkSprint_Customer_Projects::valid",
    "Not measured here","Administrator-entered source evidence","Manually recorded published","Partial bounded observation","not monthly totals",
    "hash_equals(self::digest($r['payload'])","self::owner($r['payload']['business'])!==$r['payload']['owner']",
    "$r['state']==='shared'","$r['payload']['owner']===$context['owner']","$r['payload']['business']===$context['business']",
    "$r['version']!==$version","hash_equals($r['digest'],self::field('digest'))","check_admin_referer(self::ACTION)",
    "check_admin_referer(self::EXPORT.'_'.$id)","self::read_report($id)","private, no-store","Content-Disposition: attachment",
    "Print / Save as PDF","@media print","csv_literal","fputcsv","No verified provider dataset imported","no message is sent",
    "sparksprint_customer_monthly_reports","ss_monthly_service_report",
    "monthly_summary($business,$owner,$month)","Delivery milestones accepted","Exact local review history","Partial local review history",
    "account_summary_owner","SparkSprint_Account_Management::owns($business)","get_post_meta($business,SparkSprint_Account_Management::OWNER,false)",
    "if($out['partial'])$out['latest']='unknown'","self::account_summary_owner($business)===$owner?$out:null",
]
for v in required:assert v in s,v
for v in ('wp_remote_','wp_mail(','admin_post_nopriv','register_rest_route(','shell_exec(','move_uploaded_file('):
    assert v not in s,v
assert "require_once __DIR__.'/customer-monthly-reports.php';" in entry
print(f"Customer monthly report: {len(required)+7} source assertions passed.")
