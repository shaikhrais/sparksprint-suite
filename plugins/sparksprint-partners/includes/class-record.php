<?php
namespace SparkSprint\Partners;
defined('ABSPATH') || exit;

final class Record {
    public const PARTNER_STATES = ['prospective'=>'Prospective','active'=>'Active','inactive'=>'Inactive'];
    public const REFERRAL_STATES = ['received'=>'Received','qualified'=>'Qualified','converted'=>'Converted','closed'=>'Closed'];
    public static function reference(string $value): string {
        $value=strtoupper(trim($value));
        if (!preg_match('/\A[A-Z0-9][A-Z0-9._-]{0,63}\z/D',$value)) {
            throw new \InvalidArgumentException('Use a 1–64 character business reference, with letters, digits, dots, underscores or dashes.');
        }
        return $value;
    }
    public static function can_transition(string $old,string $next): bool {
        return in_array($next,[
            'received'=>['received','qualified','closed'],
            'qualified'=>['qualified','converted','closed'],
            'converted'=>['converted'],
            'closed'=>['closed']
        ][$old] ?? [],true);
    }
}
