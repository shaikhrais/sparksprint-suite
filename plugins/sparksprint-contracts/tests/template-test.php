<?php
require_once dirname(__DIR__) . '/includes/templates.php';
use SparkSprint\Contracts\Templates;
function verify($condition, $message): void {
    if (!$condition) {
        fwrite(STDERR, $message . PHP_EOL);
        exit(1);
    }
}
$catalog = Templates::catalog();
verify(count($catalog) === 16, 'Expected eight service categories and two kinds per category');
foreach ($catalog as $key => $value) {
    verify((bool)preg_match('/^[a-z0-9-]+$/D', $key), 'Unstable catalog key');
    verify($value['status'] === 'draft_legal_review', 'Every seed must require review');
    verify(in_array($value['kind'], ['offer','agreement'], true), 'Unknown template kind');
    verify(in_array($value['billing'], ['one_time','recurring','custom'], true), 'Unknown billing kind');
    verify(strpos($value['body'], 'DRAFT') === 0, 'Every seed must be visibly a draft');
    verify(strpos($value['body'], 'Spark Sprint Media Inc.') !== false, 'Missing agency legal name');
    verify(in_array('CLIENT_LEGAL_NAME', Templates::placeholders($value['body']), true), 'Missing client placeholder');
    verify(in_array('FEES_AND_TAXES', Templates::placeholders($value['body']), true), 'Missing pricing placeholder');
    verify($value === Templates::get($key), 'Catalog lookup mismatch');
}
verify(Templates::get('missing') === null, 'Unknown seed must not be blindly selected');
verify(Templates::placeholders('{{FIRST_NAME}} / {{SECOND_NAME}} / {{FIRST_NAME}}') === ['FIRST_NAME','SECOND_NAME'], 'Placeholders must be unique and ordered');
verify(Templates::placeholders('No tokens') === [], 'Unexpected placeholder');
echo '16 draft templates passed.' . PHP_EOL;
