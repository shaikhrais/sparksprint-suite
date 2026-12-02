<?php
// Pure offline fixture, all IDs and receipts are synthetic. No WordPress runtime.
define('ABSPATH', __DIR__ . '/');
require dirname(__DIR__) . '/includes/execution-planner.php';
$assert=static function($ok,$label) { if (!$ok) throw new RuntimeException('FAIL: '.$label); echo "PASS: $label\n"; };
$reject=static function($fn,$label) use ($assert) {
    try { $fn(); } catch (InvalidArgumentException $e) { $assert(true,$label); return; }
    throw new RuntimeException('FAIL: '.$label.' unexpectedly accepted');
};
$start=1700000000;
$actions=array(
    array('type'=>'wait','seconds'=>3600),
    array('type'=>'draft_email','content_digest'=>hash('sha256','fictional reviewed email')),
    array('type'=>'internal_task','content_digest'=>hash('sha256','fictional reviewed task')),
    array('type'=>'end'),
);
$approval=SparkSprint_Email_Execution_Planner::approval('campaign-test',1,SparkSprint_Email_Execution_Planner::content_digest($actions),array(42,7),3,$start-10);
$snapshot=array('campaign_id'=>'campaign-test','version'=>1,'actions'=>$actions,'audience_digest'=>$approval['audience_digest']);
$make=static function($event='evt1') use ($approval,$snapshot,$start) {
    return SparkSprint_Email_Execution_Planner::enqueue($approval,$snapshot,42,$event,$start);
};
$evidence=static function($now,$changes=array()) {
    return array_replace(array('verified'=>true,'contact_id'=>42,'purpose'=>'marketing','observed_at'=>$now,'consent'=>true,'opt_out'=>false,'converted'=>false),$changes);
};
$rate=static function($now,$used=0,$limit=10) {
    return array('verified'=>true,'window_start'=>$now,'used'=>$used,'limit'=>$limit);
};
$op=static function($job,$name,$now,$params=array(),$changes=array()) use ($evidence) {
    return SparkSprint_Email_Execution_Planner::transition($job,array_merge(array('op'=>$name,'expected_revision'=>$job['revision'],'lease'=>$job['lease']['token']??null),$params),$evidence($now,$changes),$now);
};
$claim=static function($job,$now,$used=0,$limit=10) use ($op,$rate) {
    return $op($job,'claim',$now,array('worker'=>'synthetic-worker','rate'=>$rate($now,$used,$limit)));
};
$assert($approval['audience_ids']===array(7,42),'Canonical sorted audience');
$assert($make()['job_id']===$make()['job_id'],'Deterministic unique event enrollment');
$assert($make()['job_id']!==$make('evt2')['job_id'],'Distinct event identifiers');
$new_approval=SparkSprint_Email_Execution_Planner::approval('campaign-test',1,SparkSprint_Email_Execution_Planner::content_digest($actions),array(7,42),4,$start);
$assert(SparkSprint_Email_Execution_Planner::enqueue($new_approval,$snapshot,42,'evt1',$start)['job_id']===$make()['job_id'],'Reapproval cannot create duplicate event identity');
$reject(static function()use($approval,$snapshot,$start) {SparkSprint_Email_Execution_Planner::enqueue($approval,$snapshot,8,'evt3',$start);},'Audience outside approval denied');
$reject(static function()use($approval,$snapshot,$start) {$changed=$snapshot;$changed['actions'][0]['seconds']=3601;SparkSprint_Email_Execution_Planner::enqueue($approval,$changed,42,'evt3',$start);},'Edited action content denied');
$reject(static function()use($approval,$snapshot,$start) {$changed=$snapshot;$changed['audience_digest']=str_repeat('a',64);SparkSprint_Email_Execution_Planner::enqueue($approval,$changed,42,'evt3',$start);},'Edited audience digest denied');
$reject(static function()use($approval,$snapshot,$start) {$edited=$approval;$edited['audience_ids'][]=99;SparkSprint_Email_Execution_Planner::enqueue($edited,$snapshot,99,'evt3',$start);},'Changed approval fields denied');
$reject(static function()use($actions,$start) {SparkSprint_Email_Execution_Planner::approval('campaign-test',1,SparkSprint_Email_Execution_Planner::content_digest($actions),array(42,42),3,$start);},'Duplicate contact rejected');
$reject(static function() {SparkSprint_Email_Execution_Planner::content_digest(array(array('type'=>'send_now'),array('type'=>'end')));},'Real send action unsupported');
$reject(static function() {SparkSprint_Email_Execution_Planner::content_digest(array(array('type'=>'end'),array('type'=>'wait','seconds'=>10)));},'Unreachable step rejected');

$j=$make();
$reject(static function()use($j,$op,$start) {$op($j,'claim',$start,array('worker'=>'w'),array('verified'=>false));},'Unverified evidence fails closed');
$reject(static function()use($j,$op,$start) {$op($j,'claim',$start,array('worker'=>'w'),array('observed_at'=>$start-301));},'Stale evidence fails closed');
$reject(static function()use($j,$op,$start) {$op($j,'claim',$start,array('worker'=>'w'),array('contact_id'=>7));},'Wrong contact evidence fails closed');
$stopped=$op($j,'observe',$start,array(),array('opt_out'=>true));
$assert($stopped['status']==='stopped'&&$stopped['log'][1]['detail']['reason']==='verified_opt_out','Opt-out stops queued job');
$stopped=$op($j,'observe',$start,array(),array('converted'=>true));
$assert($stopped['status']==='stopped'&&$stopped['log'][1]['detail']['reason']==='verified_conversion','Verified conversion stops job');
$stopped=$op($j,'claim',$start,array('worker'=>'w'),array('consent'=>false));
$assert($stopped['status']==='stopped','Verified missing consent stops job');

$j=$claim($j,$start);
$assert($j['status']==='claimed'&&$j['attempts']===1,'Worker claim records bounded lease');
$reject(static function()use($j,$op,$start) {$op($j,'wait',$start,array('lease'=>'wrong'));},'Wrong claim lease denied');
$reject(static function()use($j,$op,$start) {$op($j,'wait',$start,array('expected_revision'=>0));},'Stale revision denied');
$j=$op($j,'wait',$start);
$assert($j['status']==='waiting'&&$j['available_at']===$start+3600&&$j['step']===1,'Wait advances cursor and sets durable due time');
$reject(static function()use($j,$claim,$start) {$claim($j,$start+3599);},'No claim before due time');
$t=$start+3600;
$limited=$claim($j,$t,10,10);
$assert($limited['status']==='waiting'&&$limited['available_at']===$t+3600&&$limited['attempts']===0,'Rate limit defers without consuming attempts');
$reject(static function()use($j,$op,$t) {$op($j,'claim',$t,array('worker'=>'w','rate'=>array('verified'=>false)));},'Unverified rate evidence denied');
$j=$claim($j,$t);
$key=SparkSprint_Email_Execution_Planner::action_key($j);
$j=$op($j,'draft',$t+1);
$assert($j['status']==='draft_ready'&&count($j['receipts'])===0,'Prepared draft is not a delivery receipt');
$reject(static function()use($j,$op,$t,$key) {$op($j,'mock_accept',$t+2,array('synthetic'=>false,'action_key'=>$key));},'Nonmock receipt denied');
$before=$j;
$j=$op($j,'mock_accept',$t+2,array('synthetic'=>true,'action_key'=>$key));
$assert($j['receipts'][$key]['synthetic']===true&&$j['receipts'][$key]['status']==='accepted_mock'&&$j['step']===2,'Mock receipt only advances once');
$replay=$op($j,'mock_accept',$t+2,array('synthetic'=>true,'action_key'=>$key,'expected_revision'=>$before['revision']));
$assert($replay===$j,'Duplicate receipt replay is idempotent');

$paused=$op($j,'pause',$t+2);
$assert($paused['status']==='paused'&&$paused['lease']===null,'Pause revokes claim');
$reject(static function()use($paused,$claim,$t) {$claim($paused,$t+2);},'Paused job cannot claim');
$resumed=$op($paused,'resume',$t+3);
$assert($resumed['status']==='queued'&&$resumed['step']===2,'Resume preserved next action');
$stopped=$op($paused,'resume',$t+3,array(),array('opt_out'=>true));
$assert($stopped['status']==='stopped','Opt-out on resume stops paused job');
$canceled=$op($paused,'cancel',$t+3);
$assert($canceled['status']==='canceled','Cancellation while paused terminal');
$assert($op($canceled,'resume',$t+4)===$canceled,'Terminal cancellation cannot resume');

$j=$claim($resumed,$t+3);
$taskkey=SparkSprint_Email_Execution_Planner::action_key($j);
$j=$op($j,'draft',$t+4);
$j=$op($j,'mock_accept',$t+5,array('synthetic'=>true,'action_key'=>$taskkey));
$j=$claim($j,$t+5);
$j=$op($j,'finish',$t+6);
$assert($j['status']==='finished'&&count($j['receipts'])===2,'Finished with synthetic receipts only');

$retry=$claim($make('retry'),$start);
$retry=$op($retry,'fail',$start+1,array('code'=>'mock_timeout'));
$assert($retry['status']==='waiting'&&$retry['available_at']===$start+61,'First retry uses bounded backoff');
$retry=$claim($retry,$start+61);
$retry=$op($retry,'reap',$start+181);
$assert($retry['status']==='waiting'&&$retry['available_at']===$start+301,'Expired lease reaped with second backoff');
$retry=$claim($retry,$start+301);
$retry=$op($retry,'fail',$start+302,array('code'=>'mock_timeout'));
$assert($retry['status']==='failed'&&$retry['attempts']===3,'Third attempt stops retry');
$tampered=$make('tamper');$tampered['actions'][0]['seconds']=10;
$reject(static function()use($tampered,$op,$start) {$op($tampered,'claim',$start,array('worker'=>'w'));},'Job content digest revalidated each transition');
$tampered=$make('tamper2');$tampered['contact_id']=7;
$reject(static function()use($tampered,$op,$start) {$op($tampered,'claim',$start,array('worker'=>'w'));},'Job identity revalidated each transition');
$tampered=$j;unset($tampered['receipts'][$key]);
$reject(static function()use($tampered,$op,$t) {$op($tampered,'observe',$t+7);},'Prior mock receipt cannot disappear');
echo "PASS: execution planner offline logic complete\n";
