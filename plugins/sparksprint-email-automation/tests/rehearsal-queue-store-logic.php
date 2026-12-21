<?php
// Standalone synthetic fixture test; fake wpdb records statements, no actual WordPress DB.
define('ABSPATH',__DIR__.'/');
define('ARRAY_A','ARRAY_A');
$GLOBALS['fixture_environment']='local';
function wp_get_environment_type() { return $GLOBALS['fixture_environment']; }
function dbDelta($sql) { $GLOBALS['fixture_schema'][]=$sql; }
require dirname(__DIR__).'/includes/rehearsal-queue-store.php';

class Rehearsal_Fake_Wpdb {
    public $prefix='wp_';
    public $last_error='';
    public $jobs=array();
    public $rates=array();
    public $race=false;
    public $rate_failure=false;
    public $engine='InnoDB';
    public $primary=true;
    private $transaction=null;
    function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4'; }
    function prepare($sql,...$args) { return array($sql,$args); }
    function get_row($prepared,$format) {
        list($sql,$args)=$prepared;
        if (strpos($sql,'SHOW TABLE STATUS')===0) return array('Engine'=>$this->engine);
        if (strpos($sql,'SELECT job_id')===0) return $this->jobs[$args[0]]??null;
        throw new RuntimeException('Unknown fixture read.');
    }
    function get_results($sql,$format) {
        return $this->primary ? array(array('Column_name'=>strpos($sql,'ss_email_rehearsal_jobs')!==false?'job_id':'window_start','Non_unique'=>'0')) : array();
    }
    function get_var($prepared) {
        list($sql,$args)=$prepared;
        if (strpos($sql,'SELECT used_count')===0) return (string)($this->rates[$args[0]]??0);
        throw new RuntimeException('Unknown fixture scalar read.');
    }
    function query($prepared) {
        if ($prepared==='START TRANSACTION') { $this->transaction=array($this->jobs,$this->rates); return 0; }
        if ($prepared==='COMMIT') { $this->transaction=null; return 0; }
        if ($prepared==='ROLLBACK') { list($this->jobs,$this->rates)=$this->transaction; $this->transaction=null; return 0; }
        list($sql,$args)=$prepared;
        if (strpos($sql,'INSERT INTO wp_ss_email_rehearsal_jobs')===0) {
            list($id,$revision,$payload,$digest)=$args;
            if (isset($this->jobs[$id])) return 0;
            $this->jobs[$id]=array('job_id'=>$id,'revision'=>$revision,'payload'=>$payload,'payload_digest'=>$digest); return 1;
        }
        if (strpos($sql,'INSERT INTO wp_ss_email_rehearsal_rates')===0) { $this->rates[$args[0]]=$this->rates[$args[0]]??0;return 1; }
        if (strpos($sql,'UPDATE wp_ss_email_rehearsal_jobs')===0) {
            list($revision,$payload,$digest,$id,$old,$old_digest)=$args;
            if ($this->race) return 0;
            $stored=$this->jobs[$id]??null;
            if (!$stored || $stored['revision']!==$old || $stored['payload_digest']!==$old_digest) return 0;
            $this->jobs[$id]=array('job_id'=>$id,'revision'=>$revision,'payload'=>$payload,'payload_digest'=>$digest); return 1;
        }
        if (strpos($sql,'UPDATE wp_ss_email_rehearsal_rates')===0) {
            if ($this->rate_failure || $this->rates[$args[0]] >= $args[1]) return 0;
            $this->rates[$args[0]]++; return 1;
        }
        throw new RuntimeException('Unknown fixture statement.');
    }
}
$assert=function($value,$label){if (!$value) throw new RuntimeException('FAIL: '.$label);echo "PASS: $label\n";};
$reject=function($fn,$label)use($assert){try{$fn();}catch(InvalidArgumentException|RuntimeException $e){$assert(true,$label);return;}throw new RuntimeException('FAIL: '.$label);};
$time=1700000000;
$f=SparkSprint_Email_Rehearsal_Queue_Store::synthetic_fixture($time);
$evidence=array('verified'=>true,'synthetic'=>true,'consent'=>true,'opt_out'=>false,'converted'=>false);
$consent=function($contact,$purpose,$now)use(&$evidence){return array_merge($evidence,array('contact_id'=>$contact,'purpose'=>$purpose,'observed_at'=>$now));};
$allow=function($op,$id){return true;};
$db=new Rehearsal_Fake_Wpdb();
$s=new SparkSprint_Email_Rehearsal_Queue_Store($db,$consent,$allow);
$s->install();
$assert(count($GLOBALS['fixture_schema'])===2 && strpos($GLOBALS['fixture_schema'][0],'PRIMARY KEY  (job_id)')!==false,'Explicit unique schema created');
$enroll=function($event='fixture-only')use($s,$f){return $s->enqueue($f['approval'],$f['snapshot'],$f['contact_id'],$event,$f['now']);};
$write=function($job,$op,$now,$extra=array())use($s){return $s->advance($job['job_id'],array_merge(array('op'=>$op,'expected_revision'=>$job['revision'],'lease'=>$job['lease']['token']??null),$extra),$now);};
$j=$enroll();
$assert($enroll()===$j && count($db->jobs)===1,'Duplicate enrollment preserves single stored record');
$assert($s->get($j['job_id'])===$j,'Readback matches canonical fixture');
$bad=$j;$bad['recipient']='bad@example.invalid';
$reject(function()use($bad){SparkSprint_Email_Rehearsal_Queue_Store::encode_job($bad);},'Extra recipient data rejected');
$reject(function()use($enroll){$enroll('external-event');},'Nonfixture event denied');
$evidence['synthetic']=false;
$reject(function()use($enroll){$enroll('fixture-new');},'Nonfixture consent source rejected');
$evidence['synthetic']=true;
$GLOBALS['fixture_environment']='production';
$reject(function()use($s,$j){$s->get($j['job_id']);},'Production environment denied');
$GLOBALS['fixture_environment']='local';
$denied=new SparkSprint_Email_Rehearsal_Queue_Store($db,$consent,function(){return false;});
$reject(function()use($denied,$j){$denied->get($j['job_id']);},'Missing explicit fixture authorization denied');

$window=$time-$time%3600;
$old=$j;
$j=$write($j,'claim',$time,array('worker'=>'fixture-worker','rate'=>array('verified'=>true,'used'=>100000)));
$assert($j['status']==='claimed' && $db->rates[$window]===1,'Trusted database rate counter used and reserved');
$reject(function()use($old,$write,$time){$write($old,'claim',$time,array('worker'=>'fixture-worker'));},'Stale revision cannot claim');
$reject(function()use($j,$write,$time){$write($j,'draft',$time,array('lease'=>'wrong'));},'Wrong lease rejected');
$assert($s->get($j['job_id'])===$j,'Rejected command did not mutate payload');
$j=$write($j,'draft',$time);
$key=SparkSprint_Email_Execution_Planner::action_key($j);
$j=$write($j,'mock_accept',$time,array('synthetic'=>true,'action_key'=>$key));
$assert($j['receipts'][$key]['synthetic']===true && $j['step']===1,'Only synthetic acceptance persisted');
$j=$write($j,'claim',$time,array('worker'=>'fixture-worker'));
$j=$write($j,'finish',$time);
$assert($j['status']==='finished' && $db->rates[$window]===1,'End action consumes no rate budget');

$race=$enroll('fixture-race');$db->race=true;
$reject(function()use($race,$write,$time){$write($race,'claim',$time,array('worker'=>'fixture-worker'));},'Failed CAS rejected');
$db->race=false;
$assert($s->get($race['job_id'])===$race && $db->rates[$window]===1,'CAS failure rolled back rate transaction');
$db->rate_failure=true;
$reject(function()use($race,$write,$time){$write($race,'claim',$time,array('worker'=>'fixture-worker'));},'Rate reservation failure rejected');
$db->rate_failure=false;
$assert($s->get($race['job_id'])===$race,'Rate failure rolled back claimed state');
$db->rates[$window]=100;
$limited=$write($race,'claim',$time,array('worker'=>'fixture-worker'));
$assert($limited['status']==='waiting'&&$limited['available_at']===$window+3600,'Full rate budget defers job');
$evidence['opt_out']=true;
$stopped=$write($limited,'observe',$time);
$assert($stopped['status']==='stopped','Fresh opt-out persisted as terminal stop');

$record=SparkSprint_Email_Rehearsal_Queue_Store::encode_job($j);
$record['payload'].=' ';
$reject(function()use($record){SparkSprint_Email_Rehearsal_Queue_Store::decode_row($record);},'Tampered payload digest rejected');
$record=SparkSprint_Email_Rehearsal_Queue_Store::encode_job($j);$record['revision']++;
$reject(function()use($record){SparkSprint_Email_Rehearsal_Queue_Store::decode_row($record);},'Row revision drift rejected');
$db_bad=new Rehearsal_Fake_Wpdb();$db_bad->engine='MyISAM';
$s_bad=new SparkSprint_Email_Rehearsal_Queue_Store($db_bad,$consent,$allow);
$reject(function()use($s_bad){$s_bad->install();},'Nontransactional schema rejected');
$db_bad=new Rehearsal_Fake_Wpdb();$db_bad->primary=false;
$s_bad=new SparkSprint_Email_Rehearsal_Queue_Store($db_bad,$consent,$allow);
$reject(function()use($s_bad){$s_bad->install();},'Missing unique primary key rejected');
echo "PASS: rehearsal queue adapter fixture complete\n";
