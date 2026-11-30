"""Structural guards, not PHP or live WordPress tests."""
from pathlib import Path
p = Path(__file__).resolve().parents[1]
s = (p / 'sparksprint-commerce.php').read_text()
q = (p / 'includes/class-ledger.php').read_text()
w = (p / 'includes/class-woo-reconciliation.php').read_text()
checks = {
    'plugin metadata': 'Plugin Name: SparkSprint Commerce' in s,
    'standalone load': "require_once __DIR__ . '/includes/class-ledger.php';" in s,
    'private post type': all(f"'{k}' => false" in s for k in ['public', 'publicly_queryable', 'show_in_rest', 'show_ui', 'can_export', 'rewrite']),
    'admin authorization': s.count('self::require_admin();') == 3 and 'current_user_can(self::CAP)' in s,
    'POST and nonce': "check_admin_referer('ss_ledger_save')" in s and "!== 'POST'" in s,
    'no public actions': 'admin_post_nopriv' not in s,
    'private version writes': "'post_status' => 'private'" in s and 'wp_insert_post(wp_slash' in s,
    'stale edit and unique reference guards': "!== $base_id" in s and "document reference already exists" in s and 'delete_option($lock)' in s,
    'manual confirmation guards': 'Ledger::check_payment_change' in s and 'confirmed_by' in s and 'CONFIRMATION_REASONS' in q,
    'optional WooCommerce CRUD read only': all(x in w for x in ["class_exists('WooCommerce')", "function_exists('wc_get_order')", 'wc_get_order($order_id)', "get_date_paid('edit')", 'get_transaction_id', 'get_total_refunded']) and not any(x in w for x in ['->save(', '->payment_complete(', '->set_', '->delete(']),
    'owner import reviewed exact source and duplicate gates': all(x in s for x in ["check_admin_referer('ss_wc_reconcile')", "self::field('ss_wc_confirm')", 'WooReconciliation::preview(', 'WooReconciliation::still_matches(', 'ss_wc_transaction_lock_', 'WC_TX', 'woocommerce_owner_reconciled']),
    'no external calls': all(x not in s+w for x in ['wp_mail(', 'wp_remote_post(', 'wp_remote_get(', 'stripe.com', 'curl_exec(']),
    'owner-only paid order handoff': all(k in s for k in ['function delivery_order(', 'function customer_business(', 'confirmed_at_gmt', 'current_user_can(self::CAP)', 'CUSTOMER-', 'Ledger::totals(']),
    'integer currency and validated amounts': 'intdiv(' in q and 'floatval(' not in q and '$paid > $total' in q,
}
for name, ok in checks.items():
    print(('PASS' if ok else 'FAIL') + ': ' + name)
assert all(checks.values())
