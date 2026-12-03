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
