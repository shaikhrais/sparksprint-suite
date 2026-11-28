<?php
/**
 * Customer account overview, using the installed Customers module's
 * authenticated account mapping. Never infer ownership from free-text labels.
 */
defined('ABSPATH') || exit;

function sparksprint_dashboard_customer(): string {
    // Check the real signed-in role, not a preview selection or URL parameter.
    if (!is_user_logged_in()) {
        return '<section class="ssrd-card"><h2>Customer dashboard</h2><p>Sign in to your assigned customer account.</p></section>';
    }
    $user = wp_get_current_user();
    if (!$user instanceof WP_User || !$user->exists()
        || !in_array('sparksprint_customer', (array) $user->roles, true)
        || user_can($user, 'manage_options') || is_super_admin($user->ID)
        || user_can($user, 'sparksprint_sales_manage') || user_can($user, 'sparksprint_sales_work')) {
        return '<section class="ssrd-card"><h2>Customer dashboard</h2><p>Not available for this account.</p></section>';
    }

    // The same account may have an overriding workspace role. When the Portal
    // is installed, respect its authoritative role selection as well.
    if (class_exists('SparkSprint_Portal') && SparkSprint_Portal::role($user) !== 'customer') {
        return '<section class="ssrd-card"><h2>Customer dashboard</h2><p>Not available for this account.</p></section>';
    }
    if (!class_exists('SparkSprint_Customers') || !is_callable(['SparkSprint_Customers', 'current_business'])) {
        return '<section class="ssrd-card"><h2>Customer dashboard</h2><p>Customer business profiles are unavailable. Contact SparkSprint support for account assistance.</p></section>';
    }

    // current_business() resolves the authenticated user's explicit profile
    // link and fails closed on missing, malformed, conflicting or ambiguous data.
    $profile = SparkSprint_Customers::current_business();
    if (!is_array($profile) || !isset($profile['business'], $profile['status'], $profile['service'])
        || !is_string($profile['business']) || trim($profile['business']) === ''
        || !is_string($profile['status']) || trim($profile['status']) === ''
        || !is_string($profile['service'])) {
        return '<section class="ssrd-card"><h2>Customer dashboard</h2><p>Your business profile is not available for this account. Contact SparkSprint support to confirm your assignment.</p></section>';
    }

    // Only the explicit business profile is read here. Module-specific panels
    // independently enforce their own ownership checks before showing records.
    $business = esc_html($profile['business']);
    $status = esc_html($profile['status']);
    $service = $profile['service'] !== '' ? esc_html($profile['service']) : 'Not specified';
    $html = '<section class="ssrd-card" aria-labelledby="ssrd-customer-title">'
        . '<header><p>Customer workspace · Your assigned business</p><h2 id="ssrd-customer-title">' . $business . '</h2>'
        . '<p>Review your service information in one place. Your profile details are read-only.</p></header>'
        . '<div class="ssrd-grid">'
        . '<article class="ssrd-kpi"><h3>Business profile</h3><p>Linked to this account</p></article>'
        . '<article class="ssrd-kpi"><h3>Service status</h3><p><span class="ssrd-badge">' . $status . '</span></p></article>'
        . '<article class="ssrd-kpi"><h3>Current service</h3><p>' . $service . '</p></article>'
        . '</div></section>'
        . '<section class="ssrd-card" aria-labelledby="ssrd-customer-account-title">'
        . '<h2 id="ssrd-customer-account-title">My service details</h2>'
        . '<dl><dt>Business</dt><dd>' . $business . '</dd><dt>Service status</dt><dd>' . $status . '</dd>'
        . '<dt>Current service</dt><dd>' . $service . '</dd></dl>'
        . '<p>Use the request form below to request a business profile correction. Your assigned profile cannot be edited directly.</p></section>'
        . '<section class="ssrd-card" aria-labelledby="ssrd-customer-availability-title">'
        . '<h2 id="ssrd-customer-availability-title">Billing, delivery and support</h2>'
        . '<p>Only explicitly shared records and requests created through your portal are available in the corresponding panels. The following unshared resources remain private. No account-specific totals or progress are fabricated.</p>'
        . '<table class="ssrd-table"><caption>Customer feature availability</caption><thead><tr><th scope="col">Area</th><th scope="col">Availability</th></tr></thead><tbody>';
    foreach (['Internal delivery tasks and unshared projects', 'Unshared subscriptions and renewal records', 'Unshared invoices and payments', 'Content approvals', 'Previously entered support tickets'] as $label) {
        $html .= '<tr><th scope="row">' . esc_html($label) . '</th><td><span class="ssrd-badge">Not available</span></td></tr>';
    }
    return $html . '</tbody></table></section>';
}
