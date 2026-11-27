"""Source assertions; not PHP runtime or WordPress acceptance tests."""
from pathlib import Path
p = Path(__file__).resolve().parent.parent
s = (p / (p.name + '.php')).read_text()
common = [
    "'public' => false", "'publicly_queryable' => false",
    "'show_in_rest' => false", "'show_ui' => false", "'can_export' => false",
    "'map_meta_cap' => false", "'manage_options'", "current_user_can(self::CAP)",
    "check_admin_referer(self::ACTION)", "wp_nonce_field(self::ACTION)",
    "'POST'", "array('response' => 403)", "array('response' => 405)",
    "'post_status' => 'private'", "wp_insert_post(wp_slash($postarr), true)",
    'esc_textarea(', 'esc_attr(', 'esc_html(', 'wp_safe_redirect(',
    'Invalid workflow transition.', 'This record changed; reload before saving.',
    'record could not be verified', 'get_current_user_id()', "current_time('mysql', true)",
]
specific = [
    'Responsible authorized clinician', 'Ontario RMT advertising review',
    "self::field('clinical') !== '1'", "self::field('rmt_review') !== '1'",
    "'review'=>array('draft','approved')", "$data['approval'] = null"
] if p.name.endswith('-content') else [
    'Proposed budget CAD (planning only)', "self::field('reviewed') !== '1'",
    'Approval reference is required.', 'Enter a valid calendar date.',
    'Budget must be a valid nonnegative CAD amount.', 'explicitly state no measured data.',
    "'approved'=>array('draft','tracking')"
]
for expected in common + specific:
    assert expected in s, expected
for forbidden in ('admin_post_nopriv', 'wp_mail(', 'wp_remote_', 'register_rest_route(', "'post_status' => 'publish'"):
    assert forbidden not in s, forbidden
print(f"{p.name}: {len(common)+len(specific)+5} source assertions passed, PHP/WP runtime pending.")
