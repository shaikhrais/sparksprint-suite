"""Structural guards, not PHP or live WordPress tests."""
from pathlib import Path
p = Path(__file__).resolve().parents[1]
s = (p / 'sparksprint-commerce.php').read_text()
q = (p / 'includes/class-ledger.php').read_text()
checks = {
    'plugin metadata': 'Plugin Name: SparkSprint Commerce' in s,
    'standalone load': "require_once __DIR__ . '/includes/class-ledger.php';" in s,
    'private post type': all(f"'{k}' => false" in s for k in ['public', 'publicly_queryable', 'show_in_rest', 'show_ui', 'can_export', 'rewrite']),
    'admin authorization': s.count('self::require_admin();') == 2 and 'current_user_can(self::CAP)' in s,
    'POST and nonce': "check_admin_referer('ss_ledger_save')" in s and "!== 'POST'" in s,
    'no public actions': 'admin_post_nopriv' not in s,
    'private version writes': "'post_status' => 'private'" in s and 'wp_insert_post(wp_slash' in s,
    'stale edit and unique reference guards': "!== $base_id" in s and "document reference already exists" in s and 'delete_option($lock)' in s,
    'manual confirmation guards': 'Ledger::check_payment_change' in s and 'confirmed_by' in s and 'CONFIRMATION_REASONS' in q,
    'WooCommerce read-only indicator': "class_exists('WooCommerce')" in s and 'wc_get_' not in s and 'WC_Order' not in s,
    'no external calls': all(x not in s for x in ['wp_mail(', 'wp_remote_post(', 'wp_remote_get(', 'stripe.com']),
    'owner-only paid order handoff': all(k in s for k in ['function delivery_order(', 'function customer_business(', 'confirmed_at_gmt', 'current_user_can(self::CAP)', 'CUSTOMER-', 'Ledger::totals(']),
    'integer currency and validated amounts': 'intdiv(' in q and 'floatval(' not in q and '$paid > $total' in q,
}
for name, ok in checks.items():
    print(('PASS' if ok else 'FAIL') + ': ' + name)
assert all(checks.values())
