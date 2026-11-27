<?php
require_once __DIR__ . '/../includes/class-ledger.php';

use SparkSprint\Commerce\Ledger;

function eq($expected, $actual): void {
    if ($expected !== $actual) {
        fwrite(STDERR, 'FAIL: ' . var_export([$expected, $actual], true) . PHP_EOL);
        exit(1);
    }
}
function reject(callable $fn): void {
    try { $fn(); } catch (InvalidArgumentException $error) { return; }
    fwrite(STDERR, 'FAIL: invalid value accepted' . PHP_EOL);
    exit(1);
}
eq('INV-1001', Ledger::reference(' inv-1001 '));
eq('CUSTOMER.001', Ledger::reference('customer.001'));
reject(fn() => Ledger::reference('name@email.test'));
reject(fn() => Ledger::reference(str_repeat('A', 81)));
eq(59900, Ledger::cents('599'));
eq(59901, Ledger::cents('599.01'));
eq('599.01', Ledger::decimal(59901));
eq(1300, Ledger::cents('13', 10000));
foreach (['-1', '1e2', '1.000', 'NaN', '1,000', '', '0.', '1000000.01'] as $bad) {
    reject(fn() => Ledger::cents($bad));
}
eq(1, Ledger::totals(1, 5000, 0, 'open')['tax_cents']);
eq(0, Ledger::totals(1, 4999, 0, 'open')['tax_cents']);
eq(200000000, Ledger::totals(100000000, 10000, 0, 'open')['total_cents']);
$partial = Ledger::totals(59900, 1300, 20000, 'open');
eq(7787, $partial['tax_cents']);
eq(67687, $partial['total_cents']);
eq(47687, $partial['balance_cents']);
eq('Partially recorded', $partial['payment_state']);
eq('No payment recorded', Ledger::totals(59900, 0, 0, 'open')['payment_state']);
eq('Fully recorded', Ledger::totals(59900, 0, 59900, 'closed')['payment_state']);
eq('No amount due', Ledger::totals(0, 0, 0, 'closed')['payment_state']);
eq('Void', Ledger::totals(59900, 0, 0, 'void')['payment_state']);
eq(0, Ledger::totals(59900, 0, 0, 'void')['balance_cents']);
reject(fn() => Ledger::totals(59900, 0, 59901, 'open'));
reject(fn() => Ledger::totals(59900, 0, 1, 'draft'));
reject(fn() => Ledger::totals(59900, 0, 1, 'void'));
reject(fn() => Ledger::totals(59900, 0, 100, 'closed'));
reject(fn() => Ledger::totals(59900, 0, 100, 'paid'));
reject(fn() => Ledger::check_payment_change(0, 100, false, 'reconciled'));
reject(fn() => Ledger::check_payment_change(0, 100, true, ''));
reject(fn() => Ledger::check_payment_change(100, 0, true, 'invalid'));
Ledger::check_payment_change(0, 100, true, 'reconciled');
Ledger::check_payment_change(100, 0, true, 'refund');
Ledger::check_payment_change(100, 100, false, '');
echo "PASS: ledger arithmetic and invariants\n";
