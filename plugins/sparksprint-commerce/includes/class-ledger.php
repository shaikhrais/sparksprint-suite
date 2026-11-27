<?php
/** Money arithmetic and ledger invariants, independent of WordPress. */
namespace SparkSprint\Commerce;

final class Ledger {
    public const KINDS = ['order' => 'Order', 'invoice' => 'Invoice'];
    public const CONFIRMATION_REASONS = [
        'reconciled' => 'Reconciled against external accounting record',
        'correction' => 'Confirmed accounting correction',
        'refund' => 'Refund confirmed in external accounting record',
    ];
    public const STATUSES = ['draft' => 'Draft', 'open' => 'Open', 'closed' => 'Closed', 'void' => 'Void'];

    public static function reference(string $value): string {
        $value = strtoupper(trim($value));
        if (!preg_match('/\A[A-Z0-9][A-Z0-9._-]{0,79}\z/D', $value)) {
            throw new \InvalidArgumentException('Enter a reference of 1–80 letters, digits, dots, dashes or underscores.');
        }
        return $value;
    }

    public static function cents(string $value, int $max = 100000000): int {
        if (!preg_match('/\A(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?\z/D', trim($value))) {
            throw new \InvalidArgumentException('Enter a non-negative decimal amount with up to two decimal places.');
        }
        $parts = explode('.', trim($value), 2);
        $cents = (int) $parts[0] * 100 + (isset($parts[1]) ? (int) str_pad($parts[1], 2, '0') : 0);
        if ($cents > $max) {
            throw new \InvalidArgumentException('Amount is above the supported limit.');
        }
        return $cents;
    }

    public static function decimal(int $cents): string {
        if ($cents < 0) {
            throw new \InvalidArgumentException('Negative amounts are unsupported.');
        }
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function totals(int $subtotal, int $rate, int $paid, string $status): array {
        if ($subtotal < 0 || $subtotal > 100000000 || $rate < 0 || $rate > 10000 ||
            $paid < 0 || !isset(self::STATUSES[$status])) {
            throw new \InvalidArgumentException('Invalid subtotal, tax rate, payment or status.');
        }
        $tax = intdiv($subtotal, 10000) * $rate + intdiv(($subtotal % 10000) * $rate + 5000, 10000);
        $total = $subtotal + $tax;
        if ($paid > $total) {
            throw new \InvalidArgumentException('Recorded payment cannot exceed the invoice/order total.');
        }
        if (in_array($status, ['draft', 'void'], true) && $paid > 0) {
            throw new \InvalidArgumentException('A draft or void record cannot contain a positive recorded payment.');
        }
        if ($status === 'closed' && $paid !== $total) {
            throw new \InvalidArgumentException('Close the record only when the full amount is confirmed or no payment is due.');
        }
        $state = $total === 0 ? 'No amount due' : ($paid === 0 ? 'No payment recorded' : ($paid === $total ? 'Fully recorded' : 'Partially recorded'));
        return ['subtotal_cents' => $subtotal, 'tax_cents' => $tax, 'total_cents' => $total,
            'paid_cents' => $paid, 'balance_cents' => $status === 'void' ? 0 : $total - $paid,
            'payment_state' => $status === 'void' ? 'Void' : $state];
    }

    public static function check_payment_change(int $previous, int $next, bool $confirmed, string $reason): void {
        if ($previous !== $next && (!$confirmed || !isset(self::CONFIRMATION_REASONS[$reason]))) {
            throw new \InvalidArgumentException('Confirm the manual payment change and select a reconciliation reason.');
        }
    }
}
