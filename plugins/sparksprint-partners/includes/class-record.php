<?php
namespace SparkSprint\Partners;
defined('ABSPATH') || exit;

final class Record {
    public const PARTNER_STATES = ['prospective'=>'Prospective','active'=>'Active','inactive'=>'Inactive'];
    public const ONBOARDING_STATES = ['not-started'=>'Not started','in-review'=>'In review','ready'=>'Ready','blocked'=>'Blocked'];
    public const REFERRAL_STATES = ['received'=>'Received','qualified'=>'Qualified','converted'=>'Converted','closed'=>'Closed'];
    public static function reference(string $value): string {
        $value=strtoupper(trim($value));
        if (!preg_match('/\A[A-Z0-9][A-Z0-9._-]{0,63}\z/D',$value)) {
            throw new \InvalidArgumentException('Use a 1–64 character business reference, with letters, digits, dots, underscores or dashes.');
        }
        return $value;
    }
    public static function due_date(string $value): string {
        if ($value==='') {return '';}
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$m) || !checkdate((int)$m[2],(int)$m[3],(int)$m[1])) {
            throw new \InvalidArgumentException('Enter a valid follow-up date or leave it blank.');
        }
        return $value;
    }
    public static function onboarding(string $status,string $state,string $scope,string $agreement,string $privacy): void {
        if (!isset(self::ONBOARDING_STATES[$state])) {throw new \InvalidArgumentException('Invalid onboarding state.');}
        if (($state==='ready' || $status==='active') && ($state!=='ready' || $scope==='' || $agreement==='' || $privacy==='')) {
            throw new \InvalidArgumentException('Ready / active partner requires reviewed scope, agreement/referral terms and privacy evidence.');
        }
    }
    public static function source(string $status,string $evidence,bool $is_new): void {
        if (($is_new || in_array($status,['qualified','converted'],true)) && $evidence==='') {
            throw new \InvalidArgumentException('Record referral source evidence before receiving a new or qualifying a referral.');
        }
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
