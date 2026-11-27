"""Source guard checks. Does not substitute for PHP lint or WordPress integration tests."""
from pathlib import Path
p = Path(__file__).resolve().parents[1]
s = (p / 'sparksprint-proposals.php').read_text()
q = (p / 'includes/class-quote.php').read_text()
checks = {
    'plugin metadata': 'Plugin Name: SparkSprint Proposals' in s,
    'standalone load': "require_once __DIR__ . '/includes/class-quote.php';" in s,
    'private post type': all(f"'{k}' => false" in s for k in ['public', 'publicly_queryable', 'show_in_rest', 'show_ui', 'can_export', 'rewrite']),
    'admin authorization': s.count('self::require_admin();') == 3 and 'current_user_can(self::CAP)' in s,
    'both action nonces': "check_admin_referer('ss_proposal_save')" in s and "check_admin_referer('ss_proposal_print_' . $id)" in s,
    'no public actions': 'admin_post_nopriv' not in s,
    'private version writes': "'post_status' => 'private'" in s and 'wp_insert_post(wp_slash' in s,
    'stale edit guard': "!== $base_id" in s and 'finally' in s and 'delete_option($lock)' in s,
    'print headers': 'nocache_headers();' in s and 'noindex, nofollow, noarchive' in s,
    'no email/payments': all(x not in s for x in ['wp_mail(', 'wp_remote_post(', 'wp_remote_get(', 'stripe.com']),
    'integer currency': 'intdiv(' in q and 'floatval(' not in q,
}
for name, ok in checks.items():
    print(('PASS' if ok else 'FAIL') + ': ' + name)
assert all(checks.values())
