<?php
/** Actual MariaDB-backed fixture; include from existing WordPress module smoke. */
if (!defined('ABSPATH')) {
    echo "SKIP: rehearsal queue requires disposable WordPress runtime\n";
    return;
}
if (PHP_SAPI!=='cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI!==true
    || !function_exists('wp_get_environment_type') || wp_get_environment_type()!=='local'
    || !defined('DISABLE_WP_CRON') || DISABLE_WP_CRON!==true
    || !defined('WP_HTTP_BLOCK_EXTERNAL') || WP_HTTP_BLOCK_EXTERNAL!==true
    || !defined('DB_NAME') || DB_NAME!=='sparksprint_ci') {
    throw new RuntimeException('Disposable local CI WordPress/MariaDB required.');
}
require_once dirname(__DIR__).'/includes/rehearsal-queue-store.php';

(static function() {
    global $wpdb;
    if (!isset($wpdb) || !current_user_can('manage_options')) throw new RuntimeException('Synthetic CI administrator required.');
    $assert=static function($ok,$label){if(!$ok)throw new RuntimeException('FAIL: '.$label);echo 'PASS: '.$label."\n";};
    $reject=static function($fn,$label)use($assert){try{$fn();}catch(InvalidArgumentException|RuntimeException $e){$assert(true,$label);return;}throw new RuntimeException('FAIL: '.$label);};
    $fixture='fixture-'.wp_generate_uuid4();
    $time=1700000000;
    $jobs=$wpdb->prefix.'ss_email_rehearsal_jobs';
    $rates=$wpdb->prefix.'ss_email_rehearsal_rates';
    $base=SparkSprint_Email_Rehearsal_Queue_Store::synthetic_fixture($time);
    $ids=array();$windows=array();
    $state=array('consent'=>true,'opt_out'=>false,'converted'=>false,'verified'=>true,'synthetic'=>true);
    $consent=static function($contact,$purpose,$now)use(&$state,$base){
        if ($contact!==$base['contact_id'] || $purpose!=='marketing') throw new InvalidArgumentException('Actual contact not allowed.');
        return array_merge($state,array('contact_id'=>$contact,'purpose'=>$purpose,'observed_at'=>$now));
    };
    $authorize=static function($operation,$id){
        return SPARKSPRINT_SYNTHETIC_CI===true && wp_get_environment_type()==='local'
            && current_user_can('manage_options');
    };
    $store=new SparkSprint_Email_Rehearsal_Queue_Store($wpdb,$consent,$authorize);
    $store->install();
    $store->install();
    $index=$wpdb->get_results("SHOW INDEX FROM `{$jobs}` WHERE Key_name='PRIMARY'",ARRAY_A);
    $assert(count($index)===1 && $index[0]['Column_name']==='job_id' && (int)$index[0]['Non_unique']===0,'Actual migration repeatable and unique job primary key');
    $index=$wpdb->get_results("SHOW INDEX FROM `{$rates}` WHERE Key_name='PRIMARY'",ARRAY_A);
    $assert(count($index)===1 && $index[0]['Column_name']==='window_start','Actual rate window primary key');
    // Use an unused historical fictional window; never mutate an existing rate window.
    $window=$time-$time%SparkSprint_Email_Execution_Planner::RATE_WINDOW;
    while ($wpdb->get_var($wpdb->prepare("SELECT window_start FROM `{$rates}` WHERE window_start=%d",$window))!==null) {
        $window-=SparkSprint_Email_Execution_Planner::RATE_WINDOW;
        if ($window<1600000000)throw new RuntimeException('No unused synthetic rate window.');
    }
    $windows[]=$window;
    $time=$window+10;
    $base=SparkSprint_Email_Rehearsal_Queue_Store::synthetic_fixture($time);
    $enroll=static function($suffix)use($store,$base,$fixture,$time,&$ids){
        $job=$store->enqueue($base['approval'],$base['snapshot'],$base['contact_id'],$fixture.$suffix,$time);
        $ids[$job['job_id']]=$job['job_id'];return $job;
    };
    $command=static function($job,$op,$params=array()){
        return array_merge(array('op'=>$op,'expected_revision'=>$job['revision'],'lease'=>$job['lease']['token']??null),$params);
    };
    $count=static function()use($wpdb,$rates,$window){
        return (int)$wpdb->get_var($wpdb->prepare("SELECT used_count FROM `{$rates}` WHERE window_start=%d",$window));
    };
    $second=null;
    try {
        $job=$enroll('-main');
        $assert($enroll('-main')===$job && (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$jobs}` WHERE job_id=%s",$job['job_id']))===1,'Actual SQL duplicate enrollment idempotent');
        $reopened=new SparkSprint_Email_Rehearsal_Queue_Store($wpdb,$consent,$authorize);
        $assert($reopened->get($job['job_id'])===$job,'Job recovered by independently created store');
        $old=$job;
        $job=$store->advance($job['job_id'],$command($job,'claim',array('worker'=>'fixture-worker')),$time);
        $assert($job['status']==='claimed' && $job['revision']===1 && $count()===1,'Actual transaction claimed and reserved rate once');
        $reject(static function()use($store,$old,$command,$time){$store->advance($old['job_id'],$command($old,'claim',array('worker'=>'fixture-stale')),$time);},'Actual stale revision rejected');
        $assert($count()===1,'Stale claim did not consume rate');
        $reject(static function()use($store,$job,$command,$time){$store->advance($job['job_id'],$command($job,'draft',array('lease'=>'wrong')),$time);},'Actual invalid lease rejected');
        $job=$store->advance($job['job_id'],$command($job,'draft'),$time);
        $key=SparkSprint_Email_Execution_Planner::action_key($job);
        $mock=$command($job,'mock_accept',array('synthetic'=>true,'action_key'=>$key));
        $job=$store->advance($job['job_id'],$mock,$time);
        $assert(count($job['receipts'])===1 && $job['receipts'][$key]['status']==='accepted_mock','Actual synthetic receipt stored');
        $assert($store->advance($job['job_id'],$mock,$time)===$job,'Actual duplicate mock receipt replay idempotent');
        $job=$store->advance($job['job_id'],$command($job,'claim',array('worker'=>'fixture-end')),$time);
        $job=$store->advance($job['job_id'],$command($job,'finish'),$time);
        $assert($job['status']==='finished' && $count()===1,'Actual finished state, end consumes no rate');

        // Deterministic two-connection interleaving: first reads revision 0,
        // second connection pauses before first CAS, then first attempts claim.
        // This tests real durable CAS and transaction rollback, not simultaneous process scheduling.
        $race=$enroll('-race');
        $second=new wpdb(DB_USER,DB_PASSWORD,DB_NAME,DB_HOST);
        $second->set_prefix($wpdb->prefix);
        $other=new SparkSprint_Email_Rehearsal_Queue_Store($second,$consent,$authorize);
        $once=false;
        $race_consent=static function($contact,$purpose,$now)use(&$once,$other,$race,$command,$consent){
            if (!$once) {
                $once=true;
                $other->advance($race['job_id'],$command($race,'pause'),$now);
            }
            return $consent($contact,$purpose,$now);
        };
        $racing_store=new SparkSprint_Email_Rehearsal_Queue_Store($wpdb,$race_consent,$authorize);
        $reject(static function()use($racing_store,$race,$command,$time){$racing_store->advance($race['job_id'],$command($race,'claim',array('worker'=>'fixture-racer')),$time);},'Actual two-connection stale CAS rejected');
        $persisted=$store->get($race['job_id']);
        $assert($persisted['status']==='paused' && $persisted['revision']===1 && $count()===1,'Actual racing winner preserved and losing rate reservation rolled back');

        $limited=$enroll('-limited');
        $assert($wpdb->update($rates,array('used_count'=>100),array('window_start'=>$window),array('%d'),array('%d'))===1,'Synthetic rate fixture set to full');
        $limited=$store->advance($limited['job_id'],$command($limited,'claim',array('worker'=>'fixture-limited')),$time);
        $assert($limited['status']==='waiting' && $limited['available_at']===$window+3600 && $count()===100,'Actual full hourly rate deferred without consumption');
        $state['opt_out']=true;
        $limited=$store->advance($limited['job_id'],$command($limited,'observe'),$time);
        $assert($limited['status']==='stopped' && $limited['log'][2]['detail']['reason']==='verified_opt_out','Actual verified opt-out persisted');
        $state['opt_out']=false;

        $corrupt=$enroll('-corrupt');
        $assert($wpdb->update($jobs,array('payload_digest'=>str_repeat('0',64)),array('job_id'=>$corrupt['job_id']),array('%s'),array('%s'))===1,'Synthetic corruption injected in isolated row');
        $reject(static function()use($store,$corrupt){$store->get($corrupt['job_id']);},'Actual corrupted stored payload fails closed');
        $denied=new SparkSprint_Email_Rehearsal_Queue_Store($wpdb,$consent,static function(){return false;});
        $reject(static function()use($denied,$job){$denied->get($job['job_id']);},'Actual fixture permission denied');
    } finally {
        foreach ($ids as $id) $wpdb->delete($jobs,array('job_id'=>$id),array('%s'));
        foreach ($windows as $start) $wpdb->delete($rates,array('window_start'=>$start),array('%d'));
        if ($second!==null) $second->close();
    }
    $assert((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$rates}` WHERE window_start=%d",$window))===0,'Only fixture rate row cleaned');
    foreach($ids as $id) $assert((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM `{$jobs}` WHERE job_id=%s",$id))===0,'Fixture job cleaned');
    echo "PASS: actual local WordPress rehearsal queue smoke complete\n";
})();
