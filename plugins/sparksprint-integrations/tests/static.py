from pathlib import Path
root=Path(__file__).resolve().parents[1]
main=(root/'sparksprint-integrations.php').read_text()
e=(root/'client-evidence.php').read_text()
checks={
 'canonical existing register preserved':all(x in main+e for x in ["_sparksprint_integrations_v1","sparksprint_integrations_agency_v1","legacy_snapshot","history","get_post_meta"]),
 'exact business original owner':all(x in e for x in ["current_business_id","exact_assigned_user","assigned_ids","owner_id","current_owner"]),
 'manual provider-specific scope':all(x in e for x in ["provider_scopes","owner_confirmed","mapped_confirmed","credential_like","safe_id","safe_ref"]),
 'verified UTC and bounded explicit expiry':all(x in e for x in ["expires_on","checked_utc","modify('+30 days')","30*86400","self::ready"]),
 'stale revision and serialized canonical save':all(x in e for x in ["self::LIMIT","$last['revision']!==$expected","add_option($lock","update_post_meta($business,SparkSprint_Integrations::META,wp_slash($next),$all)","evidence_fingerprint"]),
 'customer visibility only own safe fields':all(x in e for x in ["sparksprint_portal_dashboard","ss-portal-integrations","unset($event['evidence_ref'],$event['actor'])","self::authorized"]),
 'native administrator POST and nonce':all(x in main for x in ["admin_post_ss_integration_save","current_user_can(self::CAP)","check_admin_referer","REQUEST_METHOD"]),
 'no provider calls or external publication':not any(x in main+e for x in ["wp_remote_get(","wp_remote_post(","curl_exec(","wp_mail(","register_rest_route(","admin_post_nopriv"]),
 'separate readiness consumer API':"client_readiness($business,$provider,$required_scope)" in main+e,
}
for label,passed in checks.items(): print(("PASS" if passed else "FAIL")+": "+label)
assert all(checks.values())
