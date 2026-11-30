"""Source-only checks; native WordPress runtime must verify preserved callback routes."""
from pathlib import Path
root = Path(__file__).resolve().parents[1]
s = (root / 'backend-menu.php').read_text()
assert "add_action('admin_menu'" in s and 'PHP_INT_MAX' in s
assert "current_user_can('manage_options')" in s and "'administrator'" in s
assert '$_registered_pages[$hook]' in s and 'get_plugin_page_hookname' in s
assert "self::allowed_row($row)" in s and 'get_post_type_object' in s
assert "if (self::all_children_linked($slug, $linked)) remove_menu_page($slug)" in s
assert all(x not in s for x in ("remove_submenu_page(", "remove_action(", "update_option(", "add_cap(", "remove_cap(", "wp_remote_", "iframe", "wp_redirect(", "unset("))
for slug in ("sparksprint-leads","sparksprint-sales","sparksprint-kanban","sparksprint-proposals","sparksprint-proposal-review","ss-agency-showcase","sparksprint-tenders","ss-customer-handover","ss-customer-brand","ss-customer-onboarding","ss-delivery-project","ss-project-acceptance","ss-support-conversations","ss-support-sla","sparksprint-content","sparksprint-creative-delivery","sparksprint-creative-handoffs","sparksprint-social-readiness","sparksprint-commerce","sparksprint-subscriptions","sparksprint-website-manager","sparksprint-seo","sparksprint-reporting","sparksprint-customer-reports","sparksprint-manager"):
    if slug == "ss-delivery-project": slug = "ss_delivery_project"
    assert slug in s, slug
print('PASS: Backend menu uses explicit first-party registrations, permission/child guard and native canonical page links')
