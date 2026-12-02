from pathlib import Path
root=Path(__file__).resolve().parents[1]
src=(root/(root.name+".php")).read_text()
checks = {
    "private admin capability": "manage_options" in src and "current_user_can" in src,
    "POST and nonce": "REQUEST_METHOD" in src and "check_admin_referer" in src and "wp_nonce_field" in src,
    "safe prepared queries": "$wpdb->prepare(" in src and "$wpdb->update(" in src and "$wpdb->insert(" in src,
    "unique reference": "UNIQUE KEY reference" in src,
    "optimistic concurrency": "revision" in src and "['%d','%d']" in src,
    "native escaping and redirects": "esc_html(" in src and "esc_attr(" in src and "wp_safe_redirect" in src,
    "activation schema": "register_activation_hook" in src and "dbDelta(" in src,
    "additive migration and version": "SCHEMA_VERSION='2'" in src and "SHOW COLUMNS" in src and "admin_init" in src,
    "owner and due gate": "user_can($user,self::CAP)" in src and "followup_due" in src and "next_action" in src,
    "onboarding/source gates": "Record::onboarding" in src and "Record::source" in src,
    "due filter excludes terminal": "status NOT IN" in src and "followup_due<=%s" in src,
    "no anonymous or REST handlers": all(x not in src for x in ("admin_post_nopriv", "register_rest_route", "wp_ajax_nopriv")),
    "no sending or payment logic": all(x not in src for x in ("wp_mail(", "wp_remote_post(", "curl_exec(", "wp_schedule_event(")),
}
for label, passed in checks.items():
    assert passed, label
print(root.name, len(checks), "source checks passed (not runtime)")
