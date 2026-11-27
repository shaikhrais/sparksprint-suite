<?php
namespace SparkSprint\Subscriptions;
defined('ABSPATH') || exit;
final class Record {
    public const STATUSES = ['draft'=>'Draft','active'=>'Active','paused'=>'Paused','cancelled'=>'Cancelled'];
    public const CYCLES = ['monthly'=>'Monthly','quarterly'=>'Quarterly','annual'=>'Annual'];
    public static function reference(string $value): string {
        $value = strtoupper(trim($value));
        if (!preg_match('/\A[A-Z0-9][A-Z0-9._-]{0,63}\z/D', $value)) {
            throw new \InvalidArgumentException('A business reference must be 1–64 letters, digits, dots, dashes or underscores.');
        }
        return $value;
    }
    public static function cents(string $value): int {
        if (!preg_match('/\A([0-9]{1,6})(?:\.([0-9]{1,2}))?\z/D', trim($value), $parts)) {
            throw new \InvalidArgumentException('Enter an exact CAD amount with no more than two decimals.');
        }
        return (int)$parts[1]*100 + (int)str_pad($parts[2] ?? '', 2, '0');
    }
    public static function decimal(int $cents): string {
        return intdiv($cents,100).'.'.str_pad((string)($cents%100), 2, '0', STR_PAD_LEFT);
    }
    public static function date(string $value): string {
        if (!preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/D', $value, $parts)
            || (int)$parts[1] < 1900 || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
            throw new \InvalidArgumentException('Enter a valid review date (YYYY-MM-DD).');
        }
        return $value;
    }
    public static function can_transition(string $old, string $new): bool {
        return isset(self::STATUSES[$new]) && in_array($new, [
            'draft'=>['draft','active','cancelled'],
            'active'=>['active','paused','cancelled'],
            'paused'=>['paused','active','cancelled'],
            'cancelled'=>['cancelled'],
        ][$old] ?? [], true);
    }
}
