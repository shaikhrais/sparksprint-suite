from pathlib import Path
root=Path(__file__).resolve().parents[1]
s=(root/'manual-social-readiness.php').read_text()
d=(root/'manual-social-readiness-data.php').read_text()
checks={
 'exact existing creative source': "SparkSprint_Creative_Handoff::approved_source(" in s and "'content_version'=>" in s and "'content_status'=>" in s,
 'exact registered client content scope': "SparkSprint_Integrations::client_readiness($source['customer_id'],$source['platform'],'content')" in s and "'owner_confirmed'" in s and "'evidence_fingerprint'" in s,
 'future evidence validity': "time_valid(" in s and "$at-$check<=30*86400" in d and "gmdate('Y-m-d',$at)<=$expires" in d,
 'existing schedule exactness': "$s['at_utc']" in s and "$s['asset_id']" in s and "$s['connection_checked_utc']" in s,
 'admin POST nonce and nonpublic storage': all(x in s for x in ("current_user_can(self::CAP)","REQUEST_METHOD","check_admin_referer(self::ACTION)","'public'=>false","'show_in_rest'=>false","'can_export'=>false")),
 'immutable current tuple + dedupe': all(x in s for x in ("wp_insert_post(","hash_equals(self::digest","add_option($candidate","delete_option($lock)","$now===$s","$existing")),
 'review confirmations': all(x in s for x in ("format_confirm","permission_confirm","plan_confirm","manual-readiness-only")),
 'no external actions or mutation': all(x not in s+d for x in ('admin_post_nopriv','register_rest_route','wp_remote_','wp_mail(','curl_exec(','add_shortcode(','wp_schedule_event(','wp_update_post(','update_post_meta(')),
}
for k,v in checks.items():assert v,k
print(len(checks),'manual social readiness source checks passed (not runtime)')
