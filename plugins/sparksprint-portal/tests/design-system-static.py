from pathlib import Path
ROOT=Path(__file__).resolve().parents[1]
main=(ROOT/'sparksprint-portal.php').read_text()
ui=(ROOT/'design-system.php').read_text()
css=(ROOT/'assets/design-system.css').read_text()
tokens=(ROOT/'assets/ui-tokens.css').read_text()
js=(ROOT/'assets/design-system.js').read_text()
checks={
    'existing portal component library loaded': "require_once __DIR__.'/design-system.php'" in main,
    'scope styles to signed-in portal': "wp_enqueue_style('sparksprint-ui-tokens'" in main and "if (is_user_logged_in()) {" in main,
    'fixed owner route': "add_query_arg('ss_workspace','components',self::admin_entrance())" in main,
    'owner role and cap checks': "self::admin_view()!=='admin' || !current_user_can('manage_options')" in main and "SparkSprint_Portal::owner_workspace()!=='components'" in ui,
    'catalog no persistence or external provider': all(word not in ui for word in ["wp_remote_", "wp_mail(", "update_option(", "wp_insert_post(", "admin_post_", "<form", "<iframe"]),
    'original reusable icons': "static function icon(" in ui and 'focusable="false"' in ui,
    'escapes icon and badge labels': "esc_attr($path)" in ui and "esc_html($label)" in ui,
    'trusted token asset': "static function tokens_css()" in ui and "__DIR__.'/assets/ui-tokens.css'" in ui,
    'dark navy token': '--ssui-navy:#172336' in tokens and '.ssui-theme,.ss-portal' in tokens,
    'shared private surfaces': 'var(--ssui-bg)' in css and 'var(--ssui-surface)' in css and 'var(--ssui-brand)' in css,
    'real toolbar integrated': "SparkSprint_Portal_UI::toolbar($role,self::owner_workspace())" in main and 'data-ssui-menu-toggle' in ui,
    'actual sidebar control': "aria-controls=\"ss-portal-nav-details\"" in ui and 'id="ss-portal-nav-details"' in main,
    'native dialog and tabs': '<dialog' in ui and 'role="tablist"' in ui and 'aria-controls="ssui-panel-details"' in ui,
    'keyboard navigation': all(key in js for key in ["ArrowRight", "ArrowLeft", "Home", "End"]),
    'modal focus restored': "openers.get(dialog)?.focus()" in js and "showModal" in js,
    'no external JS or URL submission': all(word not in js for word in ["fetch(", "XMLHttpRequest", "sendBeacon", "innerHTML", "localStorage"]),
    'responsive layout and scroll': '@media(max-width:800px)' in css and '.ssui-table{max-width:100%;overflow:auto' in css,
    'focus visible and reduced motion': ':focus-visible' in css and 'prefers-reduced-motion:reduce' in css,
    'vendor reference distinguished': '389 separate source entries' in ui and 'not a claim' in ui and 'Not ported' in ui and 'static function families()' in ui,
}
failed=[label for label,ok in checks.items() if not ok]
assert not failed,failed
print(f"Original Portal design system: {len(checks)} source assertions passed.")
