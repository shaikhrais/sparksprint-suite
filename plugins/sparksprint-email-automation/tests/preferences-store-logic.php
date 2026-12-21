<?php
// Pure synthetic test suite; no WordPress database, identities, recipients or mail.
define('ABSPATH',__DIR__.'/');
class WP_Error {
    public $code;
    public function __construct($code,$message='') {$this->code=$code;}
}
function is_wp_error($v){return $v instanceof WP_Error;}
require dirname(__DIR__).'/includes/preferences-store.php';
require dirname(__DIR__).'/includes/audience.php';
$assert=static function($ok,$label){if(!$ok)throw new RuntimeException($label);echo 'PASS: '.$label."\n";};
$version='synthetic-v1'; $now=1764547200;
$crm=array('id'=>1,'marketing'=>1,'reply_consent'=>1,'consent_version'=>$version,'consent_at'=>'2025-01-01 00:00:00','optout'=>0);
$grant=static function($purpose,$crm,$event_id) use($version,$now){
    $e=SparkSprint_Email_Preferences_Store::crm_evidence($crm['id'],$crm,$purpose,$version,$now);
    if(is_wp_error($e))throw new RuntimeException('Invalid fixture.');
    return array('id'=>$event_id,'lead_id'=>$crm['id'],'purpose'=>$purpose,'decision'=>'grant','evidence_kind'=>'crm_explicit',
        'consent_version'=>$version,'evidence_at'=>$e['evidence_at'],'recorded_at'=>'2025-11-01 00:00:00','actor_id'=>1,'evidence_digest'=>$e['evidence_digest']);
};
$revoke=static function($purpose,$event_id,$at='2025-06-01 00:00:00'){
    return array('id'=>$event_id,'lead_id'=>1,'purpose'=>$purpose,'decision'=>'revoke','evidence_kind'=>'withdrawal',
        'consent_version'=>'','evidence_at'=>$at,'recorded_at'=>$at,'actor_id'=>1,
        'evidence_digest'=>hash('sha256',json_encode(array(1,$purpose,'revoke','withdrawal','',$at,1,$at))));
};
$marketing=$grant('marketing',$crm,1);$reply=$grant('inquiry_reply',$crm,2);
$resolve=static function($events,$purpose='marketing',$suppression=false,$data=null) use($crm,$version,$now){
    return SparkSprint_Email_Preferences_Store::reconcile(1,$events,$data??$crm,$suppression,$purpose,$version,$now);
};
$eligible=static function($snapshot,$purpose='marketing') use($version,$now) {
    return !is_wp_error($snapshot)&&SparkSprint_Email_Audience::eligible($snapshot,$purpose,$version,$now);
};
$assert(is_wp_error(SparkSprint_Email_Preferences_Store::crm_evidence(1,$crm,'marketing:audit',$version,$now)),'No inference of topic grants');
$assert(!$eligible($resolve(array())),'Missing ledger grants refuse preview');
$assert($eligible($resolve(array($marketing))),'Exact CRM affirmative evidence plus ledger grant');
$assert(!$eligible($resolve(array($reply))),'Inquiry evidence never authorizes marketing');
$assert($eligible($resolve(array($reply),'inquiry_reply'),'inquiry_reply'),'Separate inquiry evidence authorized');
$assert(!$eligible($resolve(array($marketing),'inquiry_reply'),'inquiry_reply'),'Marketing does not authorize inquiry reply');
$assert(!$eligible($resolve(array($marketing),'marketing:audit'),'marketing:audit'),'Topic remains denied pending explicit topic evidence adapter');
$assert(!$eligible($resolve(array($marketing),'marketing',null)),'Unknown external suppression denies');
$assert(!$eligible($resolve(array($marketing),'marketing',true)),'External suppression denies');
$assert(!$eligible($resolve(array($marketing,$revoke('marketing',3)))),'Purpose withdrawal denies prior grant');
$assert($eligible($resolve(array($marketing,$reply,$revoke('marketing',3)),'inquiry_reply'),'inquiry_reply'),'Purpose withdrawal leaves inquiry independent');
$assert(!$eligible($resolve(array($marketing,$reply,$revoke('global',3)),'inquiry_reply'),'inquiry_reply'),'Global withdrawal blocks inquiry also');
$assert(!$eligible($resolve(array($revoke('marketing',3),$marketing))),'Replaying an older grant after revocation cannot restore permission');
$assert(!$eligible($resolve(array($marketing,$revoke('marketing',3,'2025-01-01 00:00:00')))),'Withdrawal wins timestamp ties');
$new=$crm;$new['consent_at']='2025-09-01 00:00:00';$newgrant=$grant('marketing',$new,4);
$assert($eligible($resolve(array($marketing,$revoke('marketing',3),$newgrant),'marketing',false,$new)),'Only newer affirmative CRM evidence may restore purpose permission');
$assert(!$eligible($resolve(array($marketing,$revoke('global',3),$newgrant),'marketing',false,$new)),'Even renewed evidence cannot clear sticky global withdrawal');
$bad=$crm;$bad['optout']=1;
$assert(!$eligible($resolve(array($marketing),'marketing',false,$bad)),'CRM opt-out is authoritative');
$bad=$crm;$bad['marketing']=0;
$assert(!$eligible($resolve(array($marketing),'marketing',false,$bad)),'CRM consent withdrawal is authoritative');
$assert(!$eligible($resolve(array($marketing),'marketing',false,$new)),'Stale ledger evidence refused when CRM evidence changes');
$bad=$marketing;$bad['evidence_at']='2025-02-01 00:00:00';
$assert(is_wp_error($resolve(array($bad))),'Tampered evidence rejected');
$assert(is_wp_error($resolve(array($marketing,$marketing))),'Duplicate event identity rejected');
$bad=$marketing;$bad['actor_id']=0;
$assert(is_wp_error($resolve(array($bad))),'Anonymous actor rejected');
$assert(is_wp_error($resolve(array_fill(0,1001,$marketing))),'Oversize ledger fails closed');
$bad=$crm;$bad['consent_at']='2025-02-30 00:00:00';
$assert(is_wp_error(SparkSprint_Email_Preferences_Store::crm_evidence(1,$bad,'marketing',$version,$now)),'Invalid calendar date fails closed');
$assert(is_wp_error(SparkSprint_Email_Preferences_Store::crm_evidence(2,$crm,'marketing',$version,$now)),'Evidence cannot cross CRM identities');
