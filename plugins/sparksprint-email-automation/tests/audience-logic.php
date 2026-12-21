<?php
// Pure audience tests: synthetic IDs/labels only, no WordPress/database, no network.
define('ABSPATH',__DIR__.'/');
class WP_Error {
    public $code;
    public function __construct($code,$message=''){ $this->code=$code; }
}
function is_wp_error($v){return $v instanceof WP_Error;}
require dirname(__DIR__).'/includes/audience.php';
$assert=static function($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS: '.$label."\n";};
$version='2026-11-27-v1';
$now=1764547200;
$rec=array('id'=>1,'stage'=>'New','source'=>'Website request','tags'=>array('audit'),
    'marketing'=>1,'reply_consent'=>1,'consent_version'=>$version,'consent_at'=>'2025-01-01 00:00:00','optout'=>0,'suppressed'=>false);
$all=array('purpose'=>'marketing','rules'=>array('op'=>'all','rules'=>array()));
$rule=array('field'=>'stage','operator'=>'is','value'=>'New');
$any=array('purpose'=>'marketing','rules'=>array('op'=>'all','rules'=>array(
    array('op'=>'any','rules'=>array($rule,array('field'=>'source','operator'=>'is','value'=>'Meta lead form'))),
    array('field'=>'tag','operator'=>'is_not','value'=>'excluded')
)));
$assert(SparkSprint_Email_Audience::normalize_segment($any)===$any,'Normalize nested AND/OR deterministically');
$assert(SparkSprint_Email_Audience::eligible($rec,'marketing',$version,$now),'Current express marketing evidence eligible for preview');
$assert(SparkSprint_Email_Audience::eligible($rec,'inquiry_reply',$version,$now),'Explicit inquiry reply evidence is separate');
foreach (array('marketing'=>0,'optout'=>1,'suppressed'=>true,'consent_version'=>'old','consent_at'=>'2099-01-01 00:00:00') as $key=>$value) {
    $blocked=$rec;$blocked[$key]=$value;
    $assert(!SparkSprint_Email_Audience::eligible($blocked,'marketing',$version,$now),'Refuse missing or withdrawn marketing evidence: '.$key);
}
$blocked=$rec;unset($blocked['suppressed']);
$assert(!SparkSprint_Email_Audience::eligible($blocked,'marketing',$version,$now),'Unknown suppression is denied');
$blocked=$rec;$blocked['marketing']=0;
$assert(!SparkSprint_Email_Audience::eligible($blocked,'marketing',$version,$now)&&SparkSprint_Email_Audience::eligible($blocked,'inquiry_reply',$version,$now),'Reply consent never authorizes marketing');
$assert(!SparkSprint_Email_Audience::eligible($rec,'marketing:audit',$version,$now),'Generic opt-in does not infer topic opt-in');
$topic=$rec;$topic['purposes']=array('marketing:audit'=>array('granted'=>1,'consent_version'=>$version,'consent_at'=>'2025-01-01 00:00:00'));
$assert(SparkSprint_Email_Audience::eligible($topic,'marketing:audit',$version,$now),'Verified topic opt-in eligible only for that topic');
$assert(!SparkSprint_Email_Audience::eligible($topic,'marketing:newsletter',$version,$now),'Topic scope isolated');
$topic['purposes']['marketing:audit']['granted']=0;
$assert(!SparkSprint_Email_Audience::eligible($topic,'marketing:audit',$version,$now),'Topic-level withdrawal enforced');
$r2=$rec;$r2['id']=2;$r2['stage']='Won';$r2['source']='Meta lead form';
$r3=$rec;$r3['id']=3;$r3['tags']=array('excluded');
$r4=$rec;$r4['id']=4;$r4['optout']=1;
$r5=$rec;$r5['id']=5;unset($r5['tags']);
$preview=SparkSprint_Email_Audience::preview(array($r5,$r4,$r3,$r2,$rec),$any,$version,$now,1);
$assert($preview['matched_ids']===array(1)&&$preview['matched']===2&&$preview['truncated']===true
    &&$preview['eligible']===3&&$preview['blocked']===1&&$preview['invalid']===1,'Canonical bounded preview excludes opted out, invalid and rule mismatch');
$assert(is_wp_error(SparkSprint_Email_Audience::preview(array($rec,$rec),$all,$version,$now)),'Duplicate internal ID rejected');
$assert(is_wp_error(SparkSprint_Email_Audience::preview(array_fill(0,1001,$rec),$all,$version,$now)),'Oversized snapshot refused');
$assert(is_wp_error(SparkSprint_Email_Audience::preview(array($rec),$all,$version,$now,201)),'Output preview bound enforced');
$bad=$all;$bad['rules']['rules']=array(array('field'=>'email','operator'=>'is','value'=>'should-not-be-read'));
$assert(is_wp_error(SparkSprint_Email_Audience::normalize_segment($bad)),'Address-based targeting not accepted');
$bad=$all;$bad['rules']['rules']=array_fill(0,31,$rule);
$assert(is_wp_error(SparkSprint_Email_Audience::normalize_segment($bad)),'Segment rule budget enforced');
$bad=$all;$bad['rules']['rules']=array(array('op'=>'any','rules'=>array()));
$assert(is_wp_error(SparkSprint_Email_Audience::normalize_segment($bad)),'Empty nested OR denied');
$bad=$all;$bad['rules']['rules']=array(array('field'=>'stage','operator'=>'contains','value'=>'New'));
$assert(is_wp_error(SparkSprint_Email_Audience::normalize_segment($bad)),'Unknown operators rejected');
$negative=array('purpose'=>'marketing','rules'=>array('op'=>'all','rules'=>array(array('field'=>'tag','operator'=>'is_not','value'=>'excluded'))));
$assert(SparkSprint_Email_Audience::preview(array($r5,$r4),$negative,$version,$now)['matched_ids']===array(),'Negative rules cannot bypass unknown tags or withdrawn consent');
$assert(SparkSprint_Email_Audience::preview(array($r2,$rec),$all,$version,$now)['matched_ids']===array(1,2),'All eligible preview sorted deterministically');

$extra=$rec;$extra['email']='not-a-recipient';
$assert(SparkSprint_Email_Audience::preview(array($extra),$all,$version,$now)['invalid']===1,'Unexpected contact data cannot enter the preview');
$nested=array('op'=>'all','rules'=>array($rule));
for($i=0;$i<4;$i++) $nested=array('op'=>'all','rules'=>array($nested));
$assert(is_wp_error(SparkSprint_Email_Audience::normalize_segment(array('purpose'=>'marketing','rules'=>$nested))),'Excessive group depth rejected');
$bad_date=$rec;$bad_date['consent_at']='2025-02-31 00:00:00';
$assert(!SparkSprint_Email_Audience::eligible($bad_date,'marketing',$version,$now),'Invalid calendar timestamp denied');
