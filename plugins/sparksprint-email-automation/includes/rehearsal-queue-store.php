<?php
/**
 * Explicit local rehearsal storage. No hooks, scheduling, real recipient details or dispatch.
 * Callers must authorize operator and derive consent from trusted records, not request fields.
 * Requires the InnoDB tables installed by install(); do not call inside another transaction.
 */
defined('ABSPATH') || exit;
require_once __DIR__ . '/execution-planner.php';

final class SparkSprint_Email_Rehearsal_Queue_Store {
    const MAX_PAYLOAD = 131072;
    const MAX_LOG = 512;
    const RATE_LIMIT = 100;
    private $db;
    private $jobs;
    private $rates;
    private $consent;
    private $authorize;
    private $schema_ready = false;

    public function __construct($db, callable $verified_consent, callable $authorize_fixture) {
        $prefix = $db->prefix ?? '';
        if (!is_string($prefix) || !preg_match('/^[A-Za-z0-9_]{1,40}$/D', $prefix)) {
            throw new InvalidArgumentException('Invalid local database prefix.');
        }
        $this->db = $db;
        $this->jobs = $prefix . 'ss_email_rehearsal_jobs';
        $this->rates = $prefix . 'ss_email_rehearsal_rates';
        $this->consent = $verified_consent;
        $this->authorize = $authorize_fixture;
    }

    private function authorize($operation, $id=null) {
        // Never enable fixture state in a default/production WordPress runtime.
        if (!function_exists('wp_get_environment_type')
            || !in_array(wp_get_environment_type(),array('local','development','staging'),true)
            || call_user_func($this->authorize,$operation,$id)!==true) {
            throw new RuntimeException('Local fixture authorization is required.');
        }
    }

    /** Explicit schema installation only; no migration hook is registered here. */
    public function install() {
        $this->authorize('install');
        if (!function_exists('dbDelta')) require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $collation = $this->db->get_charset_collate();
        dbDelta("CREATE TABLE {$this->jobs} (
job_id char(64) NOT NULL,
revision bigint unsigned NOT NULL,
payload longtext NOT NULL,
payload_digest char(64) NOT NULL,
PRIMARY KEY  (job_id)
) ENGINE=InnoDB {$collation};");
        dbDelta("CREATE TABLE {$this->rates} (
window_start bigint unsigned NOT NULL,
used_count int unsigned NOT NULL,
PRIMARY KEY  (window_start)
) ENGINE=InnoDB {$collation};");
        $this->schema_ready=false;
        $this->verify_schema();
    }

    private function verify_schema() {
        if ($this->schema_ready) return;
        foreach (array($this->jobs=>'job_id', $this->rates=>'window_start') as $table=>$primary) {
            $row = $this->db->get_row($this->db->prepare('SHOW TABLE STATUS WHERE Name = %s', $table), ARRAY_A);
            if (!is_array($row) || strtolower($row['Engine'] ?? '') !== 'innodb') {
                throw new RuntimeException('Transactional rehearsal schema unavailable.');
            }
            $index=$this->db->get_results("SHOW INDEX FROM `{$table}` WHERE Key_name='PRIMARY'",ARRAY_A);
            if (!is_array($index) || count($index)!==1 || ($index[0]['Column_name']??null)!==$primary || (string)($index[0]['Non_unique']??null)!=='0') {
                throw new RuntimeException('Unique rehearsal primary key unavailable.');
            }
        }
        $this->schema_ready=true;
    }

    private static function valid_id($id) {
        if (!is_string($id) || !preg_match('/^[a-f0-9]{64}$/D', $id)) throw new InvalidArgumentException('Invalid job identifier.');
        return $id;
    }

    private static function only_keys(array $object, array $keys) {
        if (array_diff(array_keys($object), $keys) || array_diff($keys, array_keys($object))) {
            throw new InvalidArgumentException('Unexpected rehearsal state fields.');
        }
    }

    /** Strict shape with no address, free text, customer body, or unserialized objects. */
    public static function encode_job(array $job) {
        self::only_keys($job,array('job_id','campaign_id','version','approval_digest','content_digest','audience_digest','contact_id','event_id','purpose','rehearsal_only','actions','status','step','revision','attempts','available_at','updated_at','lease','paused_from','receipts','log'));
        if (!is_string($job['campaign_id']) || strpos($job['campaign_id'],'synthetic-')!==0 || !is_string($job['event_id']) || strpos($job['event_id'],'fixture-')!==0) throw new InvalidArgumentException('Nonfixture state rejected.');
        if ($job['actions'] !== SparkSprint_Email_Execution_Planner::normalize_actions($job['actions'])
            || !is_array($job['log']) || count($job['log']) > self::MAX_LOG || count($job['log']) !== $job['revision']+1) {
            throw new InvalidArgumentException('Rehearsal state exceeds canonical bounds.');
        }
        if ($job['lease'] !== null) self::only_keys($job['lease'], array('token','worker','until'));
        if ($job['paused_from'] !== null && !in_array($job['paused_from'], array('queued','waiting','claimed','draft_ready'),true)) {
            throw new InvalidArgumentException('Invalid paused state.');
        }
        foreach ($job['receipts'] as $receipt) {
            self::only_keys($receipt,array('status','action_key','content_digest','at','synthetic'));
            if (!is_int($receipt['at'])) throw new InvalidArgumentException('Invalid receipt time.');
        }
        $events = array('enqueued_rehearsal','paused','resumed','claimed','rate_limited','wait_planned','draft_prepared','accepted_mock','retry_planned','canceled','stopped','finished','failed');
        foreach ($job['log'] as $index=>$event) {
            if (!is_int($index) || $event['revision'] !== $index || !is_int($event['at']) || !is_int($event['step'])
                || !in_array($event['event'], $events, true)) throw new InvalidArgumentException('Invalid rehearsal log.');
            self::only_keys($event, $index === 0 ? array('at','event','step','revision') : array('at','event','step','revision','detail'));
            if ($index === 0) {
                if ($event['event'] !== 'enqueued_rehearsal') throw new InvalidArgumentException('Missing enrollment event.');
                continue;
            }
            $detail = $event['detail'];
            if (!is_array($detail)) throw new InvalidArgumentException('Invalid log details.');
            foreach ($detail as $key=>$value) {
                if (in_array($key,array('action_key','content_digest'),true)) self::valid_id($value);
                elseif (in_array($key,array('attempt','seconds','available_at'),true) && is_int($value)) continue;
                elseif ($key==='reason' && is_string($value) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,79}$/D',$value)) continue;
                else throw new InvalidArgumentException('Unexpected log details.');
            }
        }
        // Reuse planner canonical validation without mutating the stored record.
        SparkSprint_Email_Execution_Planner::transition($job,array('op'=>'observe','expected_revision'=>$job['revision']),
            array('verified'=>true,'contact_id'=>$job['contact_id'],'purpose'=>'marketing','observed_at'=>$job['updated_at'],'consent'=>true,'opt_out'=>false,'converted'=>false),$job['updated_at']);
        $payload=json_encode($job,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
        if (!is_string($payload) || strlen($payload)>self::MAX_PAYLOAD) throw new InvalidArgumentException('Job payload exceeds bounds.');
        return array('job_id'=>$job['job_id'],'revision'=>$job['revision'],'payload'=>$payload,'payload_digest'=>hash('sha256',$payload));
    }

    /** Fail closed on corrupted/truncated bytes, wrong identity, or malformed state. */
    public static function decode_row(array $row) {
        self::valid_id($row['job_id'] ?? null);
        $payload=$row['payload'] ?? null;
        if (!is_string($payload) || strlen($payload)>self::MAX_PAYLOAD || !hash_equals(self::valid_id($row['payload_digest'] ?? null),hash('sha256',$payload))) {
            throw new RuntimeException('Local rehearsal payload integrity failure.');
        }
        $job=json_decode($payload,true,32);
        if (!is_array($job) || $job['job_id']!==$row['job_id'] || (string)$job['revision']!==(string)($row['revision'] ?? null)
            || self::encode_job($job)['payload']!==$payload) throw new RuntimeException('Local rehearsal state mismatch.');
        return $job;
    }

    private function read_row($id) {
        $row=$this->db->get_row($this->db->prepare("SELECT job_id, revision, payload, payload_digest FROM {$this->jobs} WHERE job_id = %s AND OCTET_LENGTH(payload)<=%d",self::valid_id($id),self::MAX_PAYLOAD),ARRAY_A);
        if ($row===null && !empty($this->db->last_error)) throw new RuntimeException('Local rehearsal read failed.');
        return $row;
    }

    public function get($id) {
        $this->authorize('read',self::valid_id($id));
        $this->verify_schema();
        $row=$this->read_row($id);
        return $row===null ? null : self::decode_row($row);
    }

    private function evidence(array $job,$now) {
        $e=call_user_func($this->consent,$job['contact_id'],$job['purpose'],$now);
        if (!is_array($e) || ($e['verified']??null)!==true || ($e['synthetic']??null)!==true || ($e['contact_id']??null)!==$job['contact_id']
            || ($e['purpose']??null)!=='marketing' || !is_int($e['observed_at']??null)
            || $e['observed_at']>$now || $e['observed_at']<$now-SparkSprint_Email_Execution_Planner::EVIDENCE_AGE_SECONDS) {
            throw new InvalidArgumentException('Trusted current consent evidence unavailable.');
        }
        foreach (array('consent','opt_out','converted') as $key) {
            if (!is_bool($e[$key]??null)) throw new InvalidArgumentException('Incomplete trusted consent evidence.');
        }
        return $e;
    }

    /** Insertion is unique by deterministic job id, duplicate enqueue never overwrites state. */
    public function enqueue(array $approval,array $snapshot,$contact_id,$event_id,$now) {
        $job=SparkSprint_Email_Execution_Planner::enqueue($approval,$snapshot,$contact_id,$event_id,$now);
        $this->authorize('enqueue',$job['job_id']);
        $this->verify_schema();
        if (strpos($job['campaign_id'],'synthetic-')!==0 || strpos($job['event_id'],'fixture-')!==0) throw new InvalidArgumentException('Only synthetic fixture enrollment is accepted.');
        $e=$this->evidence($job,$now);
        if (!$e['consent'] || $e['opt_out'] || $e['converted']) throw new InvalidArgumentException('Contact ineligible for rehearsal.');
        $record=self::encode_job($job);
        $result=$this->db->query($this->db->prepare("INSERT INTO {$this->jobs} (job_id, revision, payload, payload_digest) VALUES (%s,%d,%s,%s) ON DUPLICATE KEY UPDATE job_id=job_id",
            $record['job_id'],$record['revision'],$record['payload'],$record['payload_digest']));
        if ($result===false) throw new RuntimeException('Rehearsal enrollment failed.');
        $stored_row=$this->read_row($job['job_id']);
        $stored=$stored_row===null ? null : self::decode_row($stored_row);
        if ($stored===null || $stored['approval_digest']!==$job['approval_digest']) throw new RuntimeException('Conflicting existing rehearsal enrollment.');
        return $stored;
    }

    private function checked_query($sql) {
        $n=$this->db->query($sql);
        if ($n===false) throw new RuntimeException('Local rehearsal transaction failed.');
        return $n;
    }

    /** Atomic CAS on original revision and payload digest. Rate is a global local
     * hourly *claim* budget; retries consume budget conservatively. */
    public function advance($id,array $command,$now) {
        $this->authorize('advance',self::valid_id($id));
        $this->verify_schema();
        if (!is_int($now) || $now<0 || $now>4102444800) throw new InvalidArgumentException('Invalid UTC timestamp.');
        $row=$this->read_row($id);
        if ($row===null) throw new InvalidArgumentException('Unknown rehearsal job.');
        $job=self::decode_row($row);
        if (strpos($job['campaign_id'],'synthetic-')!==0 || strpos($job['event_id'],'fixture-')!==0) throw new RuntimeException('Nonfixture state rejected.');
        $op=$command['op']??null;
        // An explicit pause/cancel must remain possible when consent lookup is down.
        $e=in_array($op,array('pause','cancel'),true) ? array() : $this->evidence($job,$now);
        // Never trust caller-supplied rate observations.
        unset($command['rate']);
        $claim=($op==='claim' && in_array($job['actions'][$job['step']]['type'],array('draft_email','internal_task'),true));
        $transaction=false;
        try {
            if ($claim) {
                $this->checked_query('START TRANSACTION');
                $transaction=true;
                $start=$now-$now%SparkSprint_Email_Execution_Planner::RATE_WINDOW;
                $this->checked_query($this->db->prepare("INSERT INTO {$this->rates} (window_start,used_count) VALUES (%d,0) ON DUPLICATE KEY UPDATE window_start=window_start",$start));
                $raw=$this->db->get_var($this->db->prepare("SELECT used_count FROM {$this->rates} WHERE window_start=%d FOR UPDATE",$start));
                if ($raw===null || !ctype_digit((string)$raw) || (int)$raw>self::RATE_LIMIT) throw new RuntimeException('Local rehearsal rate counter invalid.');
                $command['rate']=array('verified'=>true,'window_start'=>$start,'used'=>(int)$raw,'limit'=>self::RATE_LIMIT);
            }
            $next=SparkSprint_Email_Execution_Planner::transition($job,$command,$e,$now);
            if ($next!==$job) {
                $record=self::encode_job($next);
                $n=$this->checked_query($this->db->prepare("UPDATE {$this->jobs} SET revision=%d,payload=%s,payload_digest=%s WHERE job_id=%s AND revision=%d AND payload_digest=%s",
                    $record['revision'],$record['payload'],$record['payload_digest'],$job['job_id'],$job['revision'],$row['payload_digest']));
                if ($n!==1) throw new RuntimeException('Concurrent rehearsal update; reload before retrying.');
                if ($claim && $next['status']==='claimed') {
                    $n=$this->checked_query($this->db->prepare("UPDATE {$this->rates} SET used_count=used_count+1 WHERE window_start=%d AND used_count<%d",$start,self::RATE_LIMIT));
                    if ($n!==1) throw new RuntimeException('Local rehearsal rate reservation failed.');
                }
            }
            if ($transaction) { $this->checked_query('COMMIT'); $transaction=false; }
            $stored=$this->read_row($id);
            if ($stored===null) throw new RuntimeException('Rehearsal post-write readback missing.');
            return self::decode_row($stored);
        } catch (Throwable $error) {
            if ($transaction) $this->db->query('ROLLBACK');
            throw $error;
        }
    }

    /** Disposable, deterministic synthetic fixture; never inserts anything. */
    public static function synthetic_fixture($now=1700000000) {
        $actions=array(array('type'=>'draft_email','content_digest'=>hash('sha256','fixture-only reviewed message')),array('type'=>'end'));
        $approval=SparkSprint_Email_Execution_Planner::approval('synthetic-rehearsal',1,SparkSprint_Email_Execution_Planner::content_digest($actions),array(987654321),987654320,$now);
        return array('approval'=>$approval,'snapshot'=>array('campaign_id'=>'synthetic-rehearsal','version'=>1,'actions'=>$actions,'audience_digest'=>$approval['audience_digest']),
            'contact_id'=>987654321,'event_id'=>'fixture-only','now'=>$now);
    }
}
