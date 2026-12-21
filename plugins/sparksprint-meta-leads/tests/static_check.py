from pathlib import Path
s=(Path(__file__).parent.parent/'sparksprint-meta-leads.php').read_text()
for check in ['hash_equals','hash_hmac','ON DUPLICATE KEY UPDATE','wp_safe_remote_get',"'redirection'=>0",'SPARKSPRINT_META_','SparkSprint_Leads::validate','Meta lead form','rest_pre_serve_request','JSON_BIGINT_AS_STRING','suppress_errors(true)']:
    assert check in s, check
print('11 source assertions passed; not a runtime test.')
