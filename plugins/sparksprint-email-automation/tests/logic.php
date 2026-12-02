<?php
// Local pure logic checks; no WordPress runtime or network.
define('ABSPATH',__DIR__.'/');
class WP_Error { public $code; public function __construct($code,$message=''){ $this->code=$code; } }
function is_wp_error($v){return $v instanceof WP_Error;}
function add_action(...$args){}
function register_activation_hook(...$args){}
function sanitize_text_field($v){return trim(strip_tags($v));}
function sanitize_textarea_field($v){return trim(strip_tags($v));}
function wp_json_encode($v){return json_encode($v);}
class SparkSprint_Leads { const CONSENT_VERSION='2026-11-27-v1'; }
require dirname(__DIR__).'/sparksprint-email-automation.php';
$assert=static function($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS: '.$label."\n";};
$draft=array('type'=>'draft_email','subject'=>'Synthetic draft','body'=>'Synthetic body','sender'=>'Example Sender','contact'=>'Example contact info','unsubscribe'=>'Example opt-out instruction');
$steps=array(array('type'=>'condition','stage'=>'New'),array('type'=>'wait','hours'=>'48'),$draft,array('type'=>'internal_task','task'=>'Review draft'));
$canonical=SparkSprint_Email_Automation::normalize($steps);
$assert(is_array($canonical)&&$canonical[1]['hours']===48,'Normalized ordered flow');
$assert(is_wp_error(SparkSprint_Email_Automation::normalize(array(array('type'=>'wait','hours'=>'1')))),'Action required');
$assert(is_wp_error(SparkSprint_Email_Automation::normalize(array(array('type'=>'send_now')))),'Unsupported real send action refused');
$assert(is_wp_error(SparkSprint_Email_Automation::normalize(array(array('type'=>'wait','hours'=>'721'),$draft))),'Individual wait bound enforced');
$assert(is_wp_error(SparkSprint_Email_Automation::normalize(array_merge(array_fill(0,4,array('type'=>'wait','hours'=>'720')),array($draft)))),'Combined wait bound enforced');
$bad=$draft;unset($bad['unsubscribe']);$assert(is_wp_error(SparkSprint_Email_Automation::normalize(array($bad))),'Unsubscribe instruction mandatory');
$bad=$draft;$bad['subject']="test\r\nAdditional header";$assert(is_wp_error(SparkSprint_Email_Automation::normalize(array($bad))),'Control characters rejected');
$sample=SparkSprint_Email_Automation::sample_context();
$run=SparkSprint_Email_Automation::simulate('manual',$canonical,'manual',$sample);
$assert($run['status']==='sample_only'&&count($run['timeline'])===4&&$run['timeline'][2]['after_hours']===48,'Synthetic sample shows wait offsets and draft path');
$assert(SparkSprint_Email_Automation::simulate('manual',$canonical,'lead_created',$sample)['status']==='blocked','Mismatched trigger blocked');
$sample['stage']='Won';$assert(SparkSprint_Email_Automation::simulate('manual',$canonical,'manual',$sample)['status']==='blocked','Condition mismatch stops flow');
$sample['stage']='New';$sample['sample']=false;$sample['id']=1;$sample['consent_version']=SparkSprint_Leads::CONSENT_VERSION;
$assert(SparkSprint_Email_Automation::simulate('manual',$canonical,'manual',$sample)['status']==='review_pending','Explicit consent context eligible for review only');
foreach(array('marketing'=>0,'optout'=>1,'suppressed'=>true,'consent_version'=>'','consent_at'=>'2099-01-01 00:00:00') as $key=>$value){
 $blocked=$sample;$blocked[$key]=$value;
 $assert(SparkSprint_Email_Automation::simulate('manual',$canonical,'manual',$blocked)['status']==='blocked','Missing or denied consent: '.$key);
}
$assert(SparkSprint_Email_Automation::digest($canonical)===SparkSprint_Email_Automation::digest($canonical),'Deterministic canonical digest');

$graph=array(array('type'=>'branch','stage'=>'New','yes'=>2,'no'=>4),$draft,array('type'=>'jump','target'=>5),array('type'=>'internal_task','task'=>'Alternate'),array('type'=>'end'));
$canonical_graph=SparkSprint_Email_Automation::normalize($graph);
$assert(is_array($canonical_graph)&&$canonical_graph===SparkSprint_Email_Automation::normalize($canonical_graph),'Branch graph normalizes deterministically');
$yes=SparkSprint_Email_Automation::simulate('manual',$graph,'manual',SparkSprint_Email_Automation::sample_context('New'));
$no=SparkSprint_Email_Automation::simulate('manual',$graph,'manual',SparkSprint_Email_Automation::sample_context('Won'));
$assert(array_column($yes['timeline'],'step')===array(1,2,3,5)&&$yes['status']==='sample_only','Yes branch follows only its draft and jump');
$assert(array_column($no['timeline'],'step')===array(1,4,5)&&$no['status']==='sample_only','No branch follows alternate draft only');
foreach(array(1,6,0,4) as $target){
 $bad=$graph;$bad[0]['yes']=$target;
 if($target===0) { $bad[0]['no']=4; } // nodes 2 and 3 would be unreachable.
 $assert(is_wp_error(SparkSprint_Email_Automation::normalize($bad)),'Invalid or unreachable branch target refused: '.$target);
}
$bad=$graph;$bad[2]['target']=2;
$assert(is_wp_error(SparkSprint_Email_Automation::normalize($bad)),'Backward jump refused');
$blocked=SparkSprint_Email_Automation::sample_context('New');$blocked['optout']=1;
$assert(SparkSprint_Email_Automation::simulate('manual',$graph,'manual',$blocked)['timeline']===array(),'Opt-out blocks both graph paths before a draft');
