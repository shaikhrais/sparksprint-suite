from pathlib import Path
s=(Path(__file__).resolve().parents[1]/"inbox-receipts.php").read_text()
checks={
 'existing canonical ticket only': all(x in s for x in ("SparkSprint_Support_Conversations::read($id)","self::owner_current","ticket_version","self::META")) and "wp_insert_post(" not in s,
 'exact provider/channel/opaque IDs': all(x in s for x in ("providers()","channels()","reference(","receipt_ref","received_utc","array_keys($in)")),
 'ownership and reassignment guard': all(x in s for x in ("exact_assigned_user","assigned_ids","owner_current","spark"+"sprint_customer","mapping_current")),
 'site-wide atomic duplicate prevention': all(x in s for x in ("dedupe_key","INDEX_PREFIX","INSERT IGNORE","self::reserve($index","self::index_value","receipt_digest")),
 'stale revisions and receipt history': all(x in s for x in ("$record['version']!==$ticket_version","count($prior)!==$receipt_revision","self::LIMIT","fingerprint","update_post_meta($id,self::META,wp_slash($next),$prior)")),
 'private administrator form and nonce': all(x in s for x in ("manage_options","admin_post_","wp_verify_nonce","wp_nonce_field","REQUEST_METHOD")),
 'no sending or imported message': not any(x in s for x in ("wp_remote_get(","wp_remote_post(","wp_mail(","curl_exec(","register_rest_route(","admin_post_nopriv","support_reply(","sparksprint_portal_dashboard")),
 'manual-only disclosure': all(x in s for x in ("does not connect any inbox","Do not paste addresses","not importing or sending a message")),
}
for key,ok in checks.items(): print(("PASS" if ok else "FAIL")+": "+key)
assert all(checks.values())
