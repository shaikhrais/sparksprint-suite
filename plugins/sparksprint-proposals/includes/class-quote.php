<?php
/** Pure quote arithmetic and validation helpers. */
namespace SparkSprint\Proposals;

final class Quote {
    public const STATUSES = [
        'draft' => 'Draft',
        'review' => 'In review',
        'approved' => 'Internally approved',
        'closed' => 'Closed',
        'archived' => 'Archived',
    ];

    public static function money_cents(string $value, int $maximum = 100000000): int {
        $value = trim($value);
        if (!preg_match('/\A(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,2})?\z/D', $value)) {
            throw new \InvalidArgumentException('Enter a non-negative CAD amount with up to two decimal places.');
        }
        $parts = explode('.', $value, 2);
        $whole = (int) $parts[0];
        $fraction = isset($parts[1]) ? (int) str_pad($parts[1], 2, '0') : 0;
        $cents = $whole * 100 + $fraction;
        if ($cents > $maximum) {
            throw new \InvalidArgumentException('Amount exceeds the proposal limit.');
        }
        return $cents;
    }

    /** Parse bounded itemized one-time costs; recurring costs are intentionally separate. */
    public static function items(string $text): array {
        if (strlen($text) > 8000) {
            throw new \InvalidArgumentException('Item list is too long.');
        }
        $rows = preg_split('/\r\n|\r|\n/', trim($text));
        $items = [];
        $sum = 0;
        foreach ($rows as $row) {
            if (trim($row) === '') { continue; }
            if (count($items) >= 30 || substr_count($row, '|') !== 1) {
                throw new \InvalidArgumentException('Use up to 30 lines: description | CAD amount.');
            }
            [$label, $money] = array_map('trim', explode('|', $row, 2));
            if ($label === '' || strlen($label) > 240) {
                throw new \InvalidArgumentException('Each item must have a description of up to 240 bytes.');
            }
            $amount = self::money_cents($money);
            $sum += $amount;
            if ($sum > 100000000) {
                throw new \InvalidArgumentException('Combined items exceed the proposal limit.');
            }
            $items[] = ['label' => $label, 'amount_cents' => $amount];
        }
        return ['items' => $items, 'subtotal_cents' => $sum];
    }

    public static function tax_bps(string $value): int {
        return self::money_cents($value, 10000);
    }

    public static function totals(int $subtotal, int $rate): array {
        if ($subtotal < 0 || $subtotal > 100000000 || $rate < 0 || $rate > 10000) {
            throw new \InvalidArgumentException('Subtotal or tax rate is outside the supported range.');
        }
        // Integer half-up rounding to the nearest cent, without floating-point money arithmetic.
        // Split quotient and remainder so the intermediate calculation stays bounded on 32-bit PHP.
        $tax = intdiv($subtotal, 10000) * $rate + intdiv(($subtotal % 10000) * $rate + 5000, 10000);
        return ['subtotal_cents' => $subtotal, 'tax_cents' => $tax, 'total_cents' => $subtotal + $tax];
    }

    public static function decimal(int $cents): string {
        if ($cents < 0) {
            throw new \InvalidArgumentException('Negative amounts are unsupported.');
        }
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function allowed_status(string $status): string {
        if (!array_key_exists($status, self::STATUSES)) {
            throw new \InvalidArgumentException('Choose a valid proposal status.');
        }
        return $status;
    }
}
