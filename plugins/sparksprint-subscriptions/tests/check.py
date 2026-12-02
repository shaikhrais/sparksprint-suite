from pathlib import Path
root=Path(__file__).resolve().parents[1]
src=(root/(root.name+".php")).read_text()
renewal=(root/"includes/class-renewal.php").read_text()
checks = {
    "private admin capability": "manage_options" in src and "current_user_can" in src,
    "POST and nonce": "REQUEST_METHOD" in src and "check_admin_referer" in src and "wp_nonce_field" in src,
    "safe prepared queries": "$wpdb->prepare(" in src and "$wpdb->update(" in src and "$wpdb->insert(" in src,
    "unique reference": "UNIQUE KEY reference" in src,
    "optimistic concurrency": "revision" in src and "['%d','%d']" in src,
    "native escaping and redirects": "esc_html(" in src and "esc_attr(" in src and "wp_safe_redirect" in src,
    "activation schema": "register_activation_hook" in src and "dbDelta(" in src,
    "canonical row additive schema and owner index": all(x in src for x in ("business_id bigint","owner_id bigint","renewal_data longtext","KEY customer_owner","self::SCHEMA,'2'","upgrade")),
    "exact mapped role and immutable binding": all(x in renewal for x in ("current_business_id","exact_assigned_user","assigned_ids","owner_id'=>0","self::owned")),
    "native admin/customer explicit review": all(x in renewal for x in ("admin_post_","wp_verify_nonce","REQUEST_METHOD","Wish to continue","Record next service period","self::finalize")),
    "exact canonical snapshot and CAS": all(x in renewal for x in ("hash_equals","$last['service']!==self::service($row)","renewal_data'=>$json","revision'=>(int)$row->revision","LIMIT","self::service")),
    "private portal and no automatic payment": all(x in renewal for x in ("sparksprint_portal_dashboard","ss-portal-subscription-review","No contract signature","preference, not a payment authorization")),
    "assigned status-only bounded scoped query": all(x in renewal for x in ("account_summary_owner", "SparkSprint_Account_Management::owns", "WHERE business_id=%d AND owner_id=%d", "LIMIT 101", "current_time('Y-m-d')", "next_review", "due_today", "historical")),
    "no anonymous or REST handlers": all(x not in src+renewal for x in ("admin_post_nopriv", "register_rest_route", "wp_ajax_nopriv")),
    "no sending or payment logic": all(x not in src+renewal for x in ("wp_mail(", "wp_remote_post(", "curl_exec(", "wp_schedule_event(")),
}
for label, passed in checks.items():
    assert passed, label
print(root.name, len(checks), "source checks passed (not runtime)")
