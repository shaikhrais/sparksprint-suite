from pathlib import Path
p=Path(__file__).resolve().parents[1]
main=(p/'sparksprint-role-dashboards.php').read_text()
admin=(p/'views/admin.php').read_text()
manager=(p/'views/manager.php').read_text()
caller=(p/'views/caller.php').read_text()
customer=(p/'views/customer.php').read_text()
delivery=(p/'views/delivery.php').read_text()
css=(p/'assets/dashboard.css').read_text()
checks={
'Actual role gate': "if ($role!==$actual" in main,
'No duplicate dashboard hero': "echo '<header class=\"ssrd-hero\"" not in main,
'Owner capability': "current_user_can('manage_options')" in admin,
'Missing and zero distinct': "if ($value === null || !is_numeric($value)) return 'Not available'" in admin,
'No repeated recorded-data badge': 'Recorded data' not in admin and 'Open records</a>' not in admin,
'Financial caveats preserved': 'Not verified payments' in admin and 'not collected cash' in admin and 'not live bank/payment data' in admin,
'Existing founder link': 'SparkSprint_Portal::founder_url()' in admin,
'No invalid grid display on pipeline table': 'ssrd-table ssrd-pipeline-table' in admin and 'ssrd-table ssrd-bars' not in admin,
'Manager operational permissions': 'Assignment stages are not revenue or outreach permission' in manager and 'Do not contact' in manager,
'Caller scope preserved': 'assigned_user=%d' in caller and 'consent and provider checks' in caller and '#ss-portal-sales' in caller,
'Customer unshared records disclosure': '<details class="ssrd-card ssrd-privacy">' in customer and 'No account-specific totals or progress are fabricated' in customer,
'Delivery completion and privacy warnings': 'Admins approve completion' in delivery and 'No credentials, payment card or health information' in delivery,
'Existing forms unchanged': 'ssrd_delivery_update' in delivery and 'wp_nonce_field' in delivery,
'Soft card tokens and responsive layout': 'border-radius:18px' in css and 'var(--ssui-shadow' in css and '@media(max-width:800px)' in css,
}
failed=[k for k,v in checks.items() if not v]
assert not failed,failed
print(f"Soft role dashboard: {len(checks)} source assertions passed.")
