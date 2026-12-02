"""Source-only layout/guide checks. PHP master-tree-fixture verifies actual menu output."""
from pathlib import Path
import re
root = Path(__file__).resolve().parents[1]
source = (root / 'backend-menu.php').read_text()
css = (root / 'assets/backend-ui.css').read_text()
js = (root / 'assets/admin-shell.js').read_text()
# Every guided route corresponds to the explicitly defined existing catalog.
catalog = source.split('public static function catalog()', 1)[1].split('private static function guided_catalog()', 1)[0]
known = {(parent, slug) for _, parent, slug in re.findall(r"array\('([^']+)', '([^']*)', '([^']+)'\)", catalog)}
steps = source.split('private static function guided_catalog()', 1)[1].split('private static function authorized_links', 1)[0]
refs = re.findall(r"array\('([^']+)', '([^']*)', '([^']+)', '([^']+)'\)", steps)
assert len(refs) >= 25
assert all((parent, slug) in known for _, parent, slug, _ in refs), [(parent, slug) for _, parent, slug, _ in refs if (parent, slug) not in known]
assert "current_user_can($target['cap'])" in source
assert "$target=$targets[$step[1].'|'.$step[2]]??null;$url=self::guided_url($target);" in source
assert "if ($url) echo '<a data-ss-guide-native=\"1\" href=\"'" in source
assert 'Page not available' in source and 'not a record of completion' in source
assert "($parts['path']??'')!==rtrim" in source and "($parts['query']??'')!==($relative['query']??'')" in source
assert 'ss-erp-category-grid' in source and 'ss-erp-overview-grid' in source and 'ss-erp-child-details' in source
assert 'ss-erp-active-context' in source and 'data-ss-erp-current-group' in js and 'ERP / ' in js
assert 'add_submenu_page' in source and 'self::all_children_linked' in source and 'wp_die' in source
assert 'wp_remote_' not in source and 'update_option(' not in source
for selector in re.findall(r'([^{}]+)\{',re.sub(r'/\*.*?\*/','',css,flags=re.S)):
    if not selector.strip().startswith('@'):
        assert selector.strip().startswith('body.ss-backend-ui #wpbody-content'), selector
assert 'ss-erp-guide-grid' in css and 'ss-erp-category-grid' in css and '@media(max-width:782px)' in css
assert 'display: none' not in css and '!important' not in css
print(f'ERP guided layout: {len(refs)} references tied to the existing catalog; permission-sensitive guides, responsive scoped layout and active breadcrumbs verified.')
