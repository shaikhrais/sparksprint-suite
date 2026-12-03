<?php
if (PHP_SAPI !== 'cli') exit;
define('ABSPATH', __DIR__);
function is_email($v) { return filter_var($v, FILTER_VALIDATE_EMAIL); }
function wp_parse_url($v, $part) { return parse_url($v, $part); }
function sanitize_text_field($v) { return trim(strip_tags($v)); }
function sanitize_textarea_field($v) { return trim(strip_tags($v)); }
require __DIR__ . '/../includes/class-form-schema.php';
function check($condition, $label) {
    if (!$condition) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
$fields = [
    ['id'=>'email','type'=>'email','label'=>'Email','required'=>true],
    ['id'=>'date','type'=>'date','label'=>'Date'],
    ['id'=>'service','type'=>'select','label'=>'Service','choices'=>['SEO','Design']],
    ['id'=>'consent','type'=>'checkbox','label'=>'Consent','required'=>true],
    ['id'=>'notes','type'=>'textarea','label'=>'Notes']
];
$schema = SparkSprint_Form_Schema::normalize($fields);
check(count($schema) === 5, 'schema accepted');
$r = SparkSprint_Form_Schema::validate($schema,['email'=>'qa@example.invalid','date'=>'2026-12-03','service'=>'SEO','consent'=>'1','notes'=>'Hello']);
check(!$r['errors'] && $r['values']['service'] === 'SEO', 'valid submission accepted');
$r = SparkSprint_Form_Schema::validate($schema,['email'=>'','date'=>'2026-02-30','service'=>'Unknown','consent'=>'']);
check(count($r['errors']) === 4, 'validation errors collected together on submit');
check($r['values']['notes'] === '', 'optional field can remain blank');
try { SparkSprint_Form_Schema::normalize([$fields[0],$fields[0]]); throw new RuntimeException('duplicate field accepted'); }
catch (InvalidArgumentException $e) { echo "PASS: duplicate schema identifier rejected\n"; }

function esc_attr($v) { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }
function esc_html($v) { return esc_attr($v); }
function esc_textarea($v) { return esc_attr($v); }
function checked($v, $other, $echo = false) { return $v === $other ? ' checked="checked"' : ''; }
function selected($v, $other, $echo = false) { return $v === $other ? ' selected="selected"' : ''; }
require __DIR__ . '/../includes/class-form-renderer.php';
$html = SparkSprint_Form_Renderer::fields($schema, 'fixture', ['service'=>'SEO','notes'=>'Hello & goodbye'], ['email'=>'Required']);
check(strpos($html, 'name="ss_fields[email]"') !== false, 'field names bound to schema');
check(strpos($html, 'for="fixture-email"') !== false && strpos($html, 'aria-describedby="fixture-email-error"') !== false, 'accessible label and error binding');
check(strpos($html, 'selected="selected"') !== false, 'selected field value retained');
check(strpos($html, 'Hello &amp; goodbye') !== false, 'text safely escaped for display');

function get_option($key, $default = false) { return $GLOBALS['fixture_options'][$key] ?? ($key === 'sparksprint_forms_draft_schema' ? ($GLOBALS['fixture_option'] ?? $default) : $default); }
require __DIR__ . '/../includes/class-form-builder.php';
check(count(SparkSprint_Form_Builder::draft()) === 5, 'default builder schema available');
$GLOBALS['fixture_option'] = [['id'=>'customer','label'=>'Customer','type'=>'text','required'=>true]];
check(isset(SparkSprint_Form_Builder::draft()['customer']), 'stored draft schema read back');
$GLOBALS['fixture_option'] = [['id'=>'invalid id','label'=>'Invalid','type'=>'text']];
check(count(SparkSprint_Form_Builder::draft()) === 5, 'invalid draft falls back to defaults');

$GLOBALS['fixture_options'] = [
    SparkSprint_Form_Builder::CATALOG => ['form_a'=>'Audit','form_b'=>'Booking'],
    SparkSprint_Form_Builder::OPTION . '_form_a' => [['id'=>'website','type'=>'url','label'=>'Website']],
    SparkSprint_Form_Builder::OPTION . '_form_b' => [['id'=>'date','type'=>'date','label'=>'Appointment']]
];
check(count(SparkSprint_Form_Builder::catalog()) === 3, 'multiple named drafts listed');
check(isset(SparkSprint_Form_Builder::draft('form_a')['website']), 'audit draft schema isolated');
check(isset(SparkSprint_Form_Builder::draft('form_b')['date']), 'booking draft schema isolated');

require __DIR__ . '/../includes/class-form-revisions.php';
$snapshot = SparkSprint_Form_Revisions::snapshot('Audit', array_values(SparkSprint_Form_Builder::draft('form_a')), str_repeat('a',32));
$GLOBALS['fixture_options'][SparkSprint_Form_Revisions::PREFIX . 'form_a'] = $snapshot;
$GLOBALS['fixture_options'][SparkSprint_Form_Builder::OPTION . '_form_a'] = [['id'=>'changed','type'=>'text','label'=>'Changed']];
check(isset(SparkSprint_Form_Revisions::current('form_a')['fields']['website']), 'published schema remains separate from edited draft');
check(SparkSprint_Form_Revisions::current('form_b') === null, 'unpublished forms have no public revision');
