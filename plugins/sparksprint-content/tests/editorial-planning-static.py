from pathlib import Path
base=Path(__file__).resolve().parents[1]
s=(base/'editorial-planning.php').read_text()
d=(base/'editorial-planning-data.php').read_text()
checks={
 'admin-only POST + nonce': all(x in s for x in ("current_user_can(self::CAP)","REQUEST_METHOD","check_admin_referer(self::ACTION)")),
 'private not REST/export': all(x in s for x in ("'public'=>false","'publicly_queryable'=>false","'show_in_rest'=>false","'can_export'=>false","'post_status'=>'private'")),
 'exact customer/content binding': all(x in s for x in ("SparkSprint_Customers::valid_status","(int)$p->post_parent!==$customer","($d['customer_id']??null)!==$customer")),
 'append-only immutable revision': "wp_insert_post(" in s and "wp_update_post(" not in s and "self::latest(" in s,
 'stale and duplicate form lock': all(x in s for x in ("add_option($candidate","delete_option($lock)","self::CREATE","A newer version exists")),
 'explicit saved readiness': all(x in s for x in ("$d['state']!=='draft'","::readiness(","'reviewed_version'=>$base_id","'review'=>$review")),
 'source format and credential rejection': all(x in d for x in ("FILTER_VALIDATE_URL","$u['user']","$u['pass']","checkdate(","Duplicate source evidence")),
 'no public or outbound handlers': all(x not in s+d for x in ('admin_post_nopriv','register_rest_route','wp_remote_','wp_mail(','curl_exec(','add_shortcode(','wp_schedule_event(')),
}
for k,ok in checks.items(): assert ok,k
print(len(checks),'editorial source checks passed (not runtime)')
