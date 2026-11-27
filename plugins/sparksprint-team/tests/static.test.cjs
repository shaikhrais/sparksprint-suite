const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../sparksprint-team.php'), 'utf8');
const body = (name, next) => source.slice(source.indexOf('function ' + name + '('), source.indexOf('function ' + next + '('));

test('WordPress entry points are admin-only and never create users or assign privileges', () => {
  assert.match(source,/const CAP = 'manage_options'/);
  assert.doesNotMatch(source,/admin_post_nopriv|register_rest_route\s*\(|wp_ajax_nopriv/);
  assert.doesNotMatch(source,/\b(set_role|add_role|remove_role|add_cap|remove_cap|wp_insert_user|wp_update_user|wp_create_user|wp_delete_user)\s*\(/);
  const postGuards = body('authorization','field');
  assert.match(postGuards,/current_user_can\( self::CAP \)/);
  assert.match(postGuards,/REQUEST_METHOD/);
  assert.match(postGuards,/check_admin_referer\( \$action \)/);
  for (const [fn, next] of [['save_staff','create_commission'],['create_commission','advance_commission'],['advance_commission','menu']]) {
    assert.match(body(fn,next),/self::authorization\(/);
  }
});

test('roster uses bounded labels/status and validates existing site user', () => {
  const save = body('save_staff','create_commission');
  assert.match(save,/get_userdata\( \$user_id \)/);
  assert.match(save,/is_user_member_of_blog\(/);
  assert.match(save,/array_key_exists\( \$role, self::roles\(\) \)/);
  assert.match(save,/in_array\( \$status, self::staff_states\(\), true \)/);
  assert.match(source,/UNIQUE KEY user_id \(user_id\)/);
});

test('manual ledger has exact cent parser, unique references, and fixed initial currency/state', () => {
  const create = body('create_commission','advance_commission');
  assert.match(source,/UNIQUE KEY staff_reference \(staff_id,reference\)/);
  assert.match(source,/function amount_cents/);
  assert.match(create,/self::amount_cents\(/);
  assert.match(create,/self::reference\(/);
  assert.match(create,/'currency' => 'CAD', 'status' => 'earned'/);
  assert.match(create,/get_userdata/);
  assert.match(create,/active/);
  assert.match(create,/sanitize_text_field/);
});

test('transitions enforce expected prior state and manual paid confirmation', () => {
  const next = body('next_state','amount_cents');
  const advance = body('advance_commission','menu');
  assert.match(next,/'earned' === \$current.*'approved'/);
  assert.match(next,/'approved' === \$current.*'paid'/);
  assert.match(next,/return null/);
  assert.match(advance,/array\( 'id' => \$id, 'status' => \$current \)/);
  assert.match(advance,/confirmed_paid/);
  assert.match(advance,/approved_by|paid_by/);
  assert.match(source,/wp_nonce_field\( 'sparksprint_team_advance_commission_' /);
});

test('no payroll, payment automation, contact or network primitives', () => {
  assert.doesNotMatch(source,/\b(wp_mail|wp_remote_get|wp_remote_post|wp_remote_request|curl_exec|fsockopen|stream_socket_client|file_get_contents|wp_schedule_event)\s*\(/);
  assert.doesNotMatch(source,/wp_ajax|add_shortcode|wp_enqueue_scripts/);
});

test('bounded admin listings and escaped dynamic output', () => {
  assert.match(source,/LIMIT 200/);
  assert.match(source,/esc_html\( \$row->notes \)/);
  assert.match(source,/esc_html\( self::user_label/);
  assert.match(source,/esc_attr\( \$row->id \)/);
  assert.match(source,/wp_safe_redirect\(/);
});
