<?php
/** Pure CLI tests, no WordPress DB, no email transport. */
define('ABSPATH', __DIR__);
require __DIR__ . '/../includes/communications.php';
use SparkSprint\Contracts\Communications;
function check(bool $condition, string $name): void {
    if (!$condition) { fwrite(STDERR, "FAIL: $name\n"); exit(1); }
    echo "PASS: $name\n";
}
check(count(Communications::events()) === 8, 'eight draft events');
foreach (Communications::events() as $key => $label) {
    $draft=Communications::draft($key);
    check($draft !== null && $draft['status'] === 'draft_only' && strpos($draft['body'], "\n") !== false, 'draft ' . $key);
    check(!str_contains($draft['body'], '@') && !str_contains($draft['body'], '?token='), 'no recipient or token ' . $key);
}
check(Communications::draft('unknown') === null, 'reject unknown event');
$input = ['event'=>'signature_request','channel'=>'email','outcome'=>'sent_reported','basis'=>'contract_related','evidence_ref'=>'fixture-1','actor'=>1,'recorded_at'=>1];
$log = Communications::manual_log($input);
check($log !== null && $log['verification']==='manual_report_unverified', 'valid manual report not certified');
check(Communications::manual_log(array_replace($input,['event'=>'marketing_offer'])) === null, 'reject marketing without opt-in');
check(Communications::manual_log(array_replace($input,['event'=>'marketing_offer','basis'=>'explicit_opt_in'])) !== null, 'accept marketing manual report with stated opt-in basis');
check(Communications::manual_log(array_replace($input,['event'=>'offer'])) === null, 'reject offer without customer request basis');
check(Communications::manual_log(array_replace($input,['event'=>'offer','basis'=>'requested_by_customer'])) !== null, 'requested offer classification');
check(Communications::manual_log(array_replace($input,['evidence_ref'=>'https://example.invalid'])) === null, 'reject evidence URLs');
check(Communications::manual_log(array_replace($input,['recipient'=>'not permitted'])) === null, 'reject recipient fields');
check(Communications::manual_log(array_replace($input,['outcome'=>'verified_delivery'])) === null, 'reject delivery claims');
check(Communications::manual_log(array_replace($input,['actor'=>'1'])) === null, 'reject noninteger actor');
check(Communications::manual_log(array_replace($input,['channel'=>'whatsapp'])) === null, 'reject unknown channel');
check(Communications::manual_log(array_diff_key($input,['evidence_ref'=>true])) === null, 'reject missing evidence reference');
