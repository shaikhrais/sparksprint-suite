<?php
require_once __DIR__ . '/../includes/class-quote.php';
use SparkSprint\Proposals\Quote;

function eq($expected, $actual): void {
    if ($expected !== $actual) {
        fwrite(STDERR, 'FAIL: ' . var_export([$expected, $actual], true) . PHP_EOL);
        exit(1);
    }
}
function reject(callable $fn): void {
    try {
        $fn();
    } catch (InvalidArgumentException $error) {
        return;
    }
    fwrite(STDERR, 'FAIL: invalid value accepted' . PHP_EOL);
    exit(1);
}

eq(29900, Quote::money_cents('299'));
eq(29901, Quote::money_cents('299.01'));
eq(29910, Quote::money_cents('299.1'));
eq('299.01', Quote::decimal(29901));
eq('0.00', Quote::decimal(0));
eq(1300, Quote::tax_bps('13'));
eq(10000, Quote::tax_bps('100'));
eq(['subtotal_cents' => 29900, 'tax_cents' => 3887, 'total_cents' => 33787], Quote::totals(29900, 1300));
eq(1, Quote::totals(1, 5000)['tax_cents']);
eq(0, Quote::totals(1, 4999)['tax_cents']);
eq(200000000, Quote::totals(100000000, 10000)['total_cents']);
foreach (['-1', '1.001', '1e2', '1,000.00', 'NaN', '', '1000000.01', '00.01', '0.', '1 2'] as $bad) {
    reject(fn() => Quote::money_cents($bad));
}
reject(fn() => Quote::tax_bps('100.01'));
reject(fn() => Quote::totals(-1, 1300));
reject(fn() => Quote::allowed_status('sent'));
eq('review', Quote::allowed_status('review'));
eq(['items'=>[['label'=>'Discovery','amount_cents'=>600000],['label'=>'Development','amount_cents'=>1700000]],'subtotal_cents'=>2300000], Quote::items("Discovery | 6000\nDevelopment | 17000"));
eq(['items'=>[],'subtotal_cents'=>0], Quote::items(''));
foreach (['No separator',' | 10','Design | -1','One | 1000000'.PHP_EOL.'Two | 1','Design | 100 | 20',str_repeat("Item | 1\n",31)] as $bad) { reject(fn()=>Quote::items($bad)); }
echo "PASS: quote arithmetic and validation\n";
