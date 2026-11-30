"""Source-only checks; native WordPress runtime must verify preserved callback routes."""
from pathlib import Path
root = Path(__file__).resolve().parents[1]
s = (root / 'backend-menu.php').read_text()
assert "add_action('admin_menu'" in s and 'PHP_INT_MAX' in s
assert "current_user_can('manage_options')" in s and "'administrator'" in s
assert '$_registered_pages[$hook]' in s and 'get_plugin_page_hookname' in s
assert "self::allowed_row($row)" in s and 'get_post_type_object' in s
assert "if (!self::all_children_linked($slug, $linked)) continue;" in s and "if (remove_menu_page($slug))" in s
assert all(x not in s for x in ("remove_submenu_page(", "remove_action(", "update_option(", "add_cap(", "remove_cap(", "wp_remote_", "iframe", "wp_redirect(", "unset("))
for slug in ("sparksprint-leads","sparksprint-sales","sparksprint-kanban","sparksprint-proposals","sparksprint-proposal-review","ss-agency-showcase","sparksprint-tenders","ss-customer-handover","ss-customer-brand","ss-customer-onboarding","ss-delivery-project","ss-project-acceptance","ss-support-conversations","ss-support-sla","sparksprint-content","sparksprint-creative-delivery","sparksprint-creative-handoffs","sparksprint-social-readiness","sparksprint-commerce","sparksprint-subscriptions","sparksprint-website-manager","sparksprint-seo","sparksprint-reporting","sparksprint-customer-reports","sparksprint-manager"):
    if slug == "ss-delivery-project": slug = "ss_delivery_project"
    assert slug in s, slug
print('PASS: Backend menu uses explicit first-party registrations, permission/child guard and native canonical page links')

css=(root/'assets'/'backend-ui.css').read_text()
assert 'admin_enqueue_scripts' in s and 'admin_body_class' in s and 'scope_matches' in s
assert "self::$style_hooks[$hook]" in s and "$match['slug'] === $plugin" in s
assert "($screen->id ?? '') === 'edit-' . $type_name" in s and "current_user_can('edit_post'" in s
assert '--ssb-navy' in css and '--ssb-accent' in css and '--ssb-line' in css and 'grid-template-columns' in css
assert ':focus-visible' in css and 'prefers-reduced-motion' in css and 'max-width: 782px' in css
# All CSS selectors are constrained to the exact body marker and admin content, not global WP chrome.
import re
for selector in re.findall(r'([^{}]+)\{',re.sub(r'/\*.*?\*/','',css,flags=re.S)):
    selector=selector.strip()
    if selector.startswith('@'): continue
    assert selector.startswith('body.ss-backend-ui #wpbody-content'), selector
assert '!important' not in css and 'display: none' not in css and 'visibility: hidden' not in css
print('PASS: Native admin style scope, exact registration, original tokens and no hidden controls')

assert "add_action('load-' . $hook" in s and "'page_title'=>is_string($row[3] ?? null)" in s
assert "if (!is_string($title ?? null) || trim($title) === '') $title = $original;" in s
assert 'screenshot_routes()' in s and 'safe_screenshot_route' in s
allow=s[s.index('$allow = array('):s.index('$result = array();',s.index('$allow = array('))]
for blocked in ('post-new.php','sparksprint-seo','ss-voip','sparksprint-commerce','sparksprint-subscriptions','ss-support-conversations','ss-support-inbox-receipts','sparksprint-screenshot-pdf'):
    assert blocked not in allow, blocked
assert 'error_reporting(' not in s and 'set_error_handler(' not in s and 'ini_set(' not in s
print('PASS: Preserve original canonical title and narrow owner-only screenshot inventory without suppressing warnings')

assert '<h1>Administration</h1>' in s and 'ss-backend-toolbar' in s
assert 'Open the original module pages' not in s and 'ss-backend-eyebrow' not in s and 'ss-backend-help' not in s
assert '.ss-backend-toolbar' in css and '--ssb-brand-soft' in css and '.widefat:not(.wp-list-table)' in css
assert 'min-height: 36px' in css and 'padding: 10px 12px' in css
assert 'display: none' not in css and 'visibility: hidden' not in css
print('PASS: Soft compact toolbar, lighter category navigation and readable native controls without hiding notices')
