<?php
namespace SparkSprint\Proposals\Tenders;
final class TenderData {
    public const DECISIONS = ['review', 'go', 'no-go', 'hold', 'archived'];
    public const BUDGET_TYPES = ['unknown', 'published-fixed', 'published-range', 'published-ceiling'];
    public const FEE_TYPES = ['unknown', 'free', 'paid'];
    public const CHANNELS = ['unknown', 'portal', 'email', 'physical', 'other'];
    public const ZONES = ['America/Toronto','America/Vancouver','America/Edmonton','America/Winnipeg','America/Halifax','America/St_Johns','UTC'];
    public static function text(string $name, array $input, int $max, bool $required = false): string {
        $s = $input[$name] ?? '';
        if (!is_string($s)) { throw new \InvalidArgumentException('Invalid ' . $name . '.'); }
        $s = trim($s);
        if (($required && $s === '') || (function_exists('mb_strlen') ? mb_strlen($s) : strlen($s)) > $max) {
            throw new \InvalidArgumentException('Missing or oversized field: ' . $name . '.');
        }
        return $s;
    }
    public static function amount(string $value): ?int {
        if ($value === '') { return null; }
        if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $value)) {
            throw new \InvalidArgumentException('Use a nonnegative CAD amount with no commas and at most two decimals.');
        }
        [$whole, $decimal] = array_pad(explode('.', $value, 2), 2, '');
        return (int)$whole * 100 + (int)str_pad($decimal, 2, '0');
    }
    public static function deadline(string $date, string $zone): ?string {
        if ($date === '' && $zone === '') { return null; }
        if ($date === '' || !in_array($zone, self::ZONES, true)) {
            throw new \InvalidArgumentException('Enter deadline and supported source timezone, or leave both blank.');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $date)) {
            throw new \InvalidArgumentException('Invalid deadline format.');
        }
        $tz = new \DateTimeZone($zone);
        $local = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $date, $tz);
        $errors = \DateTimeImmutable::getLastErrors();
        if (!$local || ($errors && ($errors['warning_count'] || $errors['error_count'])) || $local->format('Y-m-d\TH:i') !== $date) {
            throw new \InvalidArgumentException('Invalid or nonexistent local deadline.');
        }
        // Determine whether this local wall-clock minute maps to multiple UTC instants.
        $wall = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $date, new \DateTimeZone('UTC'))->getTimestamp();
        $matches = [];
        foreach ($tz->getTransitions($wall - 172800, $wall + 172800) ?: [['offset' => 0]] as $transition) {
            $stamp = $wall - $transition['offset'];
            if ((new \DateTimeImmutable('@' . $stamp))->setTimezone($tz)->format('Y-m-d\TH:i') === $date) {
                $matches[$stamp] = true;
            }
        }
        if (count($matches) !== 1) {
            throw new \InvalidArgumentException('Ambiguous daylight-saving deadline; enter the source-confirmed equivalent in UTC.');
        }
        return $local->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
    public static function normalize(array $input): array {
        $data = [];
        foreach (['title'=>160,'issuer'=>160,'solicitation_id'=>100,'source_url'=>2048,'scope'=>8000,
            'budget_source'=>500,'qualifications'=>4000,'references'=>4000,'decision_reason'=>2000,'next_action'=>2000,
            'proposal_reference'=>160, 'source_checked'=>10,'addenda_evidence'=>4000,'fee_evidence'=>1000,'insurance_evidence'=>4000,'submission_details'=>2000] as $name=>$max) {
            $data[$name] = self::text($name, $input, $max, in_array($name, ['title','issuer','source_url','scope','next_action'], true));
        }
        $parts = parse_url($data['source_url']);
        if (!filter_var($data['source_url'], FILTER_VALIDATE_URL) || !$parts || !isset($parts['host'], $parts['scheme']) ||
            !in_array(strtolower($parts['scheme']), ['http','https'], true) || isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('Use a valid public source HTTP(S) URL without credentials.');
        }
        $data['deadline_local'] = self::text('deadline_local', $input, 16);
        $data['deadline_zone'] = self::text('deadline_zone', $input, 64);
        $data['deadline_utc'] = self::deadline($data['deadline_local'], $data['deadline_zone']);
        $data['questions_deadline_local'] = self::text('questions_deadline_local', $input, 16);
        $data['questions_deadline_zone'] = self::text('questions_deadline_zone', $input, 64);
        $data['questions_deadline_utc'] = self::deadline($data['questions_deadline_local'], $data['questions_deadline_zone']);
        if ($data['questions_deadline_utc'] && $data['deadline_utc'] && $data['questions_deadline_utc'] > $data['deadline_utc']) {
            throw new \InvalidArgumentException('Buyer questions deadline must not be after bid closing.');
        }
        $data['access_fee_type'] = self::text('access_fee_type', $input, 16) ?: 'unknown';
        if (!in_array($data['access_fee_type'], self::FEE_TYPES, true)) { throw new \InvalidArgumentException('Invalid access fee type.'); }
        $data['access_fee_cents'] = self::amount(self::text('access_fee', $input, 16));
        if (($data['access_fee_type']==='unknown' && $data['access_fee_cents']!==null) ||
            ($data['access_fee_type']==='free' && $data['access_fee_cents']!==null) ||
            ($data['access_fee_type']==='paid' && ($data['access_fee_cents']===null || $data['access_fee_cents']<=0)) ||
            ($data['access_fee_type']!=='unknown' && $data['fee_evidence']==='')) {
            throw new \InvalidArgumentException('Access fee needs source evidence and a positive amount only when paid; unknown/free leave amount blank.');
        }
        $data['submission_channel'] = self::text('submission_channel', $input, 32) ?: 'unknown';
        if (!in_array($data['submission_channel'], self::CHANNELS, true)) { throw new \InvalidArgumentException('Invalid submission channel.'); }
        if ($data['submission_channel']!=='unknown' && $data['submission_details']==='') {
            throw new \InvalidArgumentException('Record the documented submission instructions for a known channel.');
        }

        $data['budget_type'] = self::text('budget_type', $input, 32, true);
        if (!in_array($data['budget_type'], self::BUDGET_TYPES, true)) { throw new \InvalidArgumentException('Invalid budget type.'); }
        $data['published_min_cents'] = self::amount(self::text('published_min', $input, 16));
        $data['published_max_cents'] = self::amount(self::text('published_max', $input, 16));
        $data['estimate_cents'] = self::amount(self::text('estimate', $input, 16));
        $min=$data['published_min_cents']; $max=$data['published_max_cents']; $type=$data['budget_type'];
        $valid = ($type==='unknown' && $min===null && $max===null) ||
            (in_array($type,['published-fixed','published-ceiling'],true) && $min===null && $max!==null) ||
            ($type==='published-range' && $min!==null && $max!==null && $min<=$max);
        if (!$valid || ($type!=='unknown' && $data['budget_source']==='')) {
            throw new \InvalidArgumentException('Published budget needs matching CAD fields and source evidence; unknown budget has no amounts.');
        }
        $data['decision'] = self::text('decision', $input, 16, true);
        if (!in_array($data['decision'], self::DECISIONS,true)) { throw new \InvalidArgumentException('Invalid decision.'); }
        if ($data['decision'] !== 'review' && $data['decision_reason'] === '') {
            throw new \InvalidArgumentException('Record the reason for go/no-go/hold/archive.');
        }
        if ($data['source_checked'] !== '') {
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$data['source_checked'],$m) || !checkdate((int)$m[2],(int)$m[3],(int)$m[1])) {
                throw new \InvalidArgumentException('Invalid source review date.');
            }
        }
        if ($data['decision']==='go' && (!$data['deadline_utc'] || !$data['source_checked'] || !$data['qualifications'] || !$data['references'] || !$data['addenda_evidence'] || !$data['insurance_evidence'] || $data['access_fee_type']==='unknown' || $data['submission_channel']==='unknown')) {
            throw new \InvalidArgumentException('Internal go requires verified source review date, closing deadline, qualification/reference notes, addenda and insurance evidence, fee status and documented submission channel. It does not authorize submission.');
        }
        return $data;
    }
}
