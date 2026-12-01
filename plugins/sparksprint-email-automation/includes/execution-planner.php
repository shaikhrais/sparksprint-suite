<?php
/**
 * Pure, deterministic campaign rehearsal planner. No WordPress calls, scheduling,
 * mail transport, task creation, tracking calls, or recipient addresses.
 *
 * Persistence adapter must enforce atomic unique job_id and compare-and-swap
 * revision/lease before storing results; an in-memory transition cannot supply
 * database locks. Rate evidence must be verified and reserved atomically by that
 * adapter. All receipts here are explicitly synthetic.
 */
defined('ABSPATH') || exit;

final class SparkSprint_Email_Execution_Planner {
    const MAX_ACTIONS = 32;
    const MAX_AUDIENCE = 500;
    const MAX_ATTEMPTS = 3;
    const LEASE_SECONDS = 120;
    const EVIDENCE_AGE_SECONDS = 300;
    const RATE_WINDOW = 3600;
    const MAX_RATE = 100;

    private static function require_true($ok, $message) {
        if (!$ok) throw new InvalidArgumentException($message);
    }
    private static function token($value, $name) {
        self::require_true(is_string($value) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,79}$/D', $value), 'Invalid '.$name.'.');
        return $value;
    }
    private static function digest_value($value) {
        $json = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        self::require_true(is_string($json), 'Cannot encode immutable data.');
        return hash('sha256', $json);
    }
    private static function digest($value) {
        self::require_true(is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value), 'Invalid content digest.');
        return $value;
    }
    private static function positive_int($value, $name) {
        self::require_true(is_int($value) && $value > 0, 'Invalid '.$name.'.');
        return $value;
    }
    private static function timestamp($value) {
        self::require_true(is_int($value) && $value >= 0 && $value <= 4102444800, 'Invalid UTC timestamp.');
        return $value;
    }
    private static function normalize_audience(array $ids) {
        self::require_true(count($ids) > 0 && count($ids) <= self::MAX_AUDIENCE, 'Audience is empty or exceeds rehearsal bounds.');
        $unique = array();
        foreach ($ids as $id) {
            self::positive_int($id, 'contact ID');
            self::require_true(!isset($unique[$id]), 'Duplicate contact ID.');
            $unique[$id] = $id;
        }
        sort($unique, SORT_NUMERIC);
        return array_values($unique);
    }

    /**
     * Approved plan is an already resolved rehearsal path, not dynamic graph
     * evaluation. The content digest of each draft refers to the exact reviewed
     * subject, body, sender, footer and plain/HTML pair in the caller.
     */
    public static function normalize_actions(array $actions) {
        self::require_true(count($actions) > 0 && count($actions) <= self::MAX_ACTIONS, 'Invalid rehearsal path size.');
        $out = array();
        $ended = false;
        $has_action = false;
        foreach (array_values($actions) as $a) {
            self::require_true(!$ended && is_array($a), 'Invalid or unreachable rehearsal action.');
            $type = $a['type'] ?? null;
            if ($type === 'wait') {
                $seconds = $a['seconds'] ?? null;
                self::require_true(is_int($seconds) && $seconds >= 1 && $seconds <= 30 * 86400, 'Wait must be bounded.');
                $out[] = array('type'=>'wait','seconds'=>$seconds);
            } elseif ($type === 'draft_email' || $type === 'internal_task') {
                self::require_true(!array_key_exists('recipient', $a) && !array_key_exists('email', $a), 'Recipient data is not accepted.');
                $out[] = array('type'=>$type,'content_digest'=>self::digest($a['content_digest'] ?? null));
                $has_action = true;
            } elseif ($type === 'end') {
                $ended = true;
                $out[] = array('type'=>'end');
            } else {
                throw new InvalidArgumentException('Unsupported rehearsal action.');
            }
        }
        self::require_true($ended && $has_action, 'A draft/task and an explicit end action are required.');
        return $out;
    }
    public static function content_digest(array $actions) {
        return self::digest_value(self::normalize_actions($actions));
    }

    public static function approval($campaign_id, $version, $content_digest, array $audience_ids, $approved_by, $approved_at) {
        $a = array(
            'campaign_id'=>self::token($campaign_id,'campaign'),
            'version'=>self::positive_int($version,'version'),
            'content_digest'=>self::digest($content_digest),
            'audience_ids'=>self::normalize_audience($audience_ids),
            'approved_by'=>self::positive_int($approved_by,'approver'),
            'approved_at'=>self::timestamp($approved_at),
            'purpose'=>'marketing',
            'rehearsal_only'=>true,
        );
        $a['audience_digest'] = self::digest_value($a['audience_ids']);
        $a['approval_digest'] = self::digest_value($a);
        return $a;
    }
    private static function check_approval(array $approval) {
        $expected = self::approval(
            $approval['campaign_id'] ?? null, $approval['version'] ?? null,
            $approval['content_digest'] ?? null, $approval['audience_ids'] ?? array(),
            $approval['approved_by'] ?? null, $approval['approved_at'] ?? null
        );
        self::require_true($approval === $expected, 'Approval snapshot does not match.');
        return $expected;
    }

    /**
     * One job per (approved campaign, version, contact, event). Persist using
     * job_id as UNIQUE key; replay returns the same job key. Event/source must
     * already be authenticated and eligible before enqueue by the caller.
     */
    public static function enqueue(array $approval, array $snapshot, $contact_id, $event_id, $now) {
        $a = self::check_approval($approval);
        $now = self::timestamp($now);
        self::require_true($a['approved_at'] <= $now, 'Approval is in the future.');
        self::positive_int($contact_id, 'contact ID');
        self::token($event_id, 'event ID');
        self::require_true(in_array($contact_id, $a['audience_ids'], true), 'Contact not in approved audience.');
        self::require_true(($snapshot['campaign_id'] ?? null) === $a['campaign_id'] && ($snapshot['version'] ?? null) === $a['version'], 'Campaign or version does not match.');
        $actions = self::normalize_actions($snapshot['actions'] ?? array());
        self::require_true(hash_equals($a['content_digest'], self::content_digest($actions)), 'Reviewed action content changed.');
        self::require_true(($snapshot['audience_digest'] ?? null) === $a['audience_digest'], 'Reviewed audience changed.');
        $id = self::digest_value(array('rehearsal-job-v1',$a['campaign_id'],$a['version'],$contact_id,$event_id));
        return array(
            'job_id'=>$id, 'campaign_id'=>$a['campaign_id'], 'version'=>$a['version'],
            'approval_digest'=>$a['approval_digest'], 'content_digest'=>$a['content_digest'],
            'audience_digest'=>$a['audience_digest'], 'contact_id'=>$contact_id, 'event_id'=>$event_id,
            'purpose'=>'marketing', 'rehearsal_only'=>true, 'actions'=>$actions,
            'status'=>'queued', 'step'=>0, 'revision'=>0, 'attempts'=>0, 'available_at'=>$now, 'updated_at'=>$now,
            'lease'=>null, 'paused_from'=>null, 'receipts'=>array(),
            'log'=>array(array('at'=>$now,'event'=>'enqueued_rehearsal','step'=>0,'revision'=>0)),
        );
    }

    public static function action_key(array $job) {
        return self::digest_value(array('rehearsal-action-v1',$job['job_id'],$job['step']));
    }

    private static function terminal($status) {
        return in_array($status,array('canceled','stopped','finished','failed'),true);
    }

    private static function verify_job(array $job) {
        self::require_true(($job['rehearsal_only'] ?? false) === true && ($job['purpose'] ?? '') === 'marketing', 'Not a rehearsal job.');
        self::require_true(isset($job['actions'], $job['content_digest'], $job['job_id'], $job['status'], $job['step'], $job['revision'], $job['attempts'], $job['available_at'], $job['updated_at'], $job['receipts'], $job['log']), 'Invalid job state.');
        self::require_true(hash_equals(self::digest($job['content_digest']), self::content_digest($job['actions'])), 'Immutable action plan changed.');
        self::require_true(is_int($job['revision']) && $job['revision'] >= 0 && is_int($job['step']) && $job['step'] >= 0 && $job['step'] < count($job['actions']), 'Invalid cursor or revision.');
        self::require_true(is_int($job['attempts']) && $job['attempts'] >= 0 && $job['attempts'] <= self::MAX_ATTEMPTS, 'Invalid attempt count.');
        self::require_true(in_array($job['status'],array('queued','waiting','claimed','draft_ready','paused','canceled','stopped','finished','failed'),true),'Unknown state.');
        self::require_true(is_array($job['receipts']) && is_array($job['log']), 'Invalid receipt history.');
        $campaign=self::token($job['campaign_id'] ?? null,'campaign');
        $version=self::positive_int($job['version'] ?? null,'version');
        $contact=self::positive_int($job['contact_id'] ?? null,'contact ID');
        $event=self::token($job['event_id'] ?? null,'event ID');
        self::digest($job['approval_digest'] ?? null);
        self::digest($job['audience_digest'] ?? null);
        self::timestamp($job['available_at']); self::timestamp($job['updated_at']);
        self::require_true(hash_equals(self::digest($job['job_id']),self::digest_value(array('rehearsal-job-v1',$campaign,$version,$contact,$event))), 'Job identity changed.');
        if (in_array($job['status'],array('claimed','draft_ready'),true)) {
            self::require_true(is_array($job['lease'] ?? null),'Active state without lease.');
            self::digest($job['lease']['token'] ?? null);
            self::token($job['lease']['worker'] ?? null,'worker');
            self::timestamp($job['lease']['until'] ?? null);
        } else self::require_true(($job['lease'] ?? null)===null,'Inactive state has a lease.');
        $known=array();
        for ($i=0; $i<$job['step']; $i++) {
            if (in_array($job['actions'][$i]['type'],array('draft_email','internal_task'),true))
                $known[self::digest_value(array('rehearsal-action-v1',$job['job_id'],$i))]=$job['actions'][$i]['content_digest'];
        }
        foreach ($job['receipts'] as $key=>$receipt) {
            self::require_true(isset($known[$key]) && is_array($receipt) && ($receipt['status']??null)==='accepted_mock'
                && ($receipt['synthetic']??null)===true && ($receipt['action_key']??null)===$key
                && ($receipt['content_digest']??null)===$known[$key], 'Unexpected or non-synthetic receipt.');
        }
        self::require_true(count($job['receipts'])===count($known),'Missing prior mock receipt.');
    }

    private static function append_event(array $job, $event, $now, array $detail=array()) {
        $job['revision']++;
        $job['updated_at'] = $now;
        $job['log'][] = array('at'=>$now,'event'=>$event,'step'=>$job['step'],'revision'=>$job['revision'],'detail'=>$detail);
        return $job;
    }
    private static function stop(array $job, $status, $reason, $now) {
        $job['status']=$status; $job['lease']=null; $job['paused_from']=null;
        return self::append_event($job,$status,$now,array('reason'=>$reason));
    }
    private static function verify_evidence(array $job, array $evidence, $now) {
        self::require_true(($evidence['verified'] ?? false) === true && ($evidence['contact_id'] ?? null) === $job['contact_id'] &&
            ($evidence['purpose'] ?? '') === $job['purpose'], 'Verified current consent evidence is required.');
        $at=self::timestamp($evidence['observed_at'] ?? null);
        self::require_true($at <= $now && $at >= $now-self::EVIDENCE_AGE_SECONDS, 'Consent evidence is stale or in the future.');
        foreach (array('consent','opt_out','converted') as $key) self::require_true(isset($evidence[$key]) && is_bool($evidence[$key]), 'Explicit evidence required for '.$key.'.');
        if ($evidence['opt_out']) return 'verified_opt_out';
        if ($evidence['converted']) return 'verified_conversion';
        if (!$evidence['consent']) return 'consent_missing_or_revoked';
        return null;
    }
    private static function verify_lease(array $job, array $command, $now) {
        self::require_true(in_array($job['status'],array('claimed','draft_ready'),true) && is_array($job['lease']), 'No active rehearsal claim.');
        self::require_true(($command['lease'] ?? null) === $job['lease']['token'] && $now < $job['lease']['until'], 'Lease mismatch or expiry.');
    }
    private static function next_step(array $job, $available_at) {
        $job['step']++;
        self::require_true($job['step'] < count($job['actions']), 'Plan cursor exceeded.');
        $job['attempts']=0; $job['lease']=null; $job['available_at']=$available_at; $job['status']='queued';
        return $job;
    }
    private static function rate_gate(array $rate, $now) {
        self::require_true(($rate['verified'] ?? false) === true, 'Verified rate evidence required.');
        $start=self::timestamp($rate['window_start'] ?? null);
        self::require_true($start <= $now && $now < $start+self::RATE_WINDOW, 'Rate window is stale.');
        $limit=self::positive_int($rate['limit'] ?? null,'rate limit');
        $used=$rate['used'] ?? null;
        self::require_true($limit <= self::MAX_RATE && is_int($used) && $used >= 0, 'Invalid rate evidence.');
        return $used >= $limit ? $start+self::RATE_WINDOW : null;
    }

    /**
     * Commands:
     * claim (worker, verified rate evidence); wait; draft; mock_accept
     * (synthetic=true, action_key); finish; fail (code); reap; pause; resume;
     * cancel; observe. expected_revision required. Active action commands
     * also require lease token. All execution checks fresh consent evidence.
     */
    public static function transition(array $job, array $command, array $evidence, $now) {
        self::verify_job($job);
        $now=self::timestamp($now);
        self::require_true($now >= $job['updated_at'], 'Clock moved backwards.');
        $op=$command['op'] ?? '';
        self::require_true(in_array($op,array('claim','wait','draft','mock_accept','finish','fail','reap','pause','resume','cancel','observe'),true), 'Unsupported command.');
        // Replaying an already recorded synthetic receipt is safe even after advancing.
        if ($op==='mock_accept' && ($command['synthetic'] ?? false)===true && is_string($command['action_key'] ?? null) && isset($job['receipts'][$command['action_key']])) {
            return $job;
        }
        self::require_true(($command['expected_revision'] ?? null) === $job['revision'],'Stale rehearsal revision.');
        if (self::terminal($job['status'])) return $job;
        if ($op==='cancel') return self::stop($job,'canceled','operator_cancel',$now);
        if ($op==='pause') {
            if ($job['status']==='paused') return $job;
            $job['paused_from']=$job['status']; $job['status']='paused'; $job['lease']=null;
            return self::append_event($job,'paused',$now);
        }
        $stop=self::verify_evidence($job,$evidence,$now);
        if ($stop!==null) return self::stop($job,'stopped',$stop,$now);
        if ($op==='observe') return $job;
        if ($op==='resume') {
            self::require_true($job['status']==='paused','Not paused.');
            $job['status']=$job['available_at'] > $now ? 'waiting' : 'queued';
            $job['paused_from']=null;
            return self::append_event($job,'resumed',$now);
        }
        if ($op==='reap') {
            self::require_true(in_array($job['status'],array('claimed','draft_ready'),true) && $now >= $job['lease']['until'],'Claim is not expired.');
            return self::retry_or_fail($job,'lease_expired',$now);
        }
        if ($op==='claim') {
            self::require_true(in_array($job['status'],array('queued','waiting'),true) && $now >= $job['available_at'],'Not runnable.');
            $worker=self::token($command['worker'] ?? null,'worker');
            $step=$job['actions'][$job['step']];
            // Rate limiting applies to draft-producing actions only; waits/end never consume it.
            if (in_array($step['type'],array('draft_email','internal_task'),true)) {
                $retry_at=self::rate_gate($command['rate'] ?? array(),$now);
                if ($retry_at!==null) {
                    $job['status']='waiting'; $job['available_at']=$retry_at;
                    return self::append_event($job,'rate_limited',$now,array('available_at'=>$retry_at));
                }
            }
            if ($job['attempts'] >= self::MAX_ATTEMPTS) return self::stop($job,'failed','attempt_limit',$now);
            $job['attempts']++;
            $job['status']='claimed';
            $job['lease']=array('token'=>self::digest_value(array('rehearsal-lease',$job['job_id'],$job['revision'],$worker,$now)),'worker'=>$worker,'until'=>$now+self::LEASE_SECONDS);
            return self::append_event($job,'claimed',$now,array('action_key'=>self::action_key($job),'attempt'=>$job['attempts']));
        }
        self::verify_lease($job,$command,$now);
        $step=$job['actions'][$job['step']];
        if ($op==='fail') {
            return self::retry_or_fail($job,self::token($command['code'] ?? null,'failure code'),$now);
        }
        if ($op==='wait') {
            self::require_true($step['type']==='wait' && $job['status']==='claimed','Not a wait action.');
            $job=self::append_event($job,'wait_planned',$now,array('seconds'=>$step['seconds']));
            $job=self::next_step($job,$now+$step['seconds']); $job['status']='waiting';
            return $job;
        }
        if ($op==='draft') {
            self::require_true(in_array($step['type'],array('draft_email','internal_task'),true),'Not a draft action.');
            if ($job['status']==='draft_ready') return $job;
            $job['status']='draft_ready';
            return self::append_event($job,'draft_prepared',$now,array('action_key'=>self::action_key($job),'content_digest'=>$step['content_digest']));
        }
        if ($op==='mock_accept') {
            self::require_true($job['status']==='draft_ready' && ($command['synthetic'] ?? false)===true && ($command['action_key'] ?? null)===self::action_key($job),'Only the prepared mock receipt can be accepted.');
            $key=self::action_key($job);
            $job['receipts'][$key]=array('status'=>'accepted_mock','action_key'=>$key,'content_digest'=>$step['content_digest'],'at'=>$now,'synthetic'=>true);
            $job=self::append_event($job,'accepted_mock',$now,array('action_key'=>$key));
            return self::next_step($job,$now);
        }
        if ($op==='finish') {
            self::require_true($step['type']==='end' && $job['status']==='claimed','Not an end action.');
            return self::stop($job,'finished','rehearsal_completed',$now);
        }
        throw new InvalidArgumentException('Command not valid in this state.');
    }

    private static function retry_or_fail(array $job, $code, $now) {
        $job['lease']=null;
        if ($job['attempts'] >= self::MAX_ATTEMPTS) {
            return self::stop($job,'failed',$code,$now);
        }
        $job['status']='waiting';
        $job['available_at']=$now+60*(2**max(0,$job['attempts']-1));
        return self::append_event($job,'retry_planned',$now,array('reason'=>$code,'available_at'=>$job['available_at']));
    }
}
