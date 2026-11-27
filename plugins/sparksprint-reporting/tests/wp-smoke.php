<?php
// Actual WordPress runtime; disposable synthetic CI only.
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true || wp_get_environment_type() !== 'local') {
    throw new RuntimeException('Disposable local WordPress required.');
}
if (!class_exists('SparkSprint_Reporting')) throw new RuntimeException('Activate Reporting in disposable WordPress first.');
require_once ABSPATH.'wp-admin/includes/admin.php';
$assert=static function($ok,$label){if(!$ok) throw new RuntimeException('FAIL: '.$label); echo 'PASS: '.$label."\n";};
$render=static function($cb){ob_start();try{$cb();return ob_get_contents();}finally{ob_end_clean();}};
$admin=get_current_user_id();
$old=get_option(SparkSprint_Reporting::OPTION,null);
$old_post=$_POST; $old_request=$_REQUEST; $old_method=$_SERVER['REQUEST_METHOD']??null;
$go=static function($location){throw new LogicException('SS_REPORT_REDIRECT:'.$location);};
$die=static function(){return static function($message){throw new RuntimeException('SS_REPORT_DENIED');};};
$submit=static function($payload,$nonce) use($go,$die){
    $_POST=wp_slash(array_merge($payload,array('_wpnonce'=>$nonce)));
    $_REQUEST=$_POST; $_SERVER['REQUEST_METHOD']='POST';
    add_filter('wp_redirect',$go,PHP_INT_MAX);
    add_filter('wp_die_handler',$die,PHP_INT_MAX);
    try {
        do_action('admin_post_sparksprint_save_kpis');
        throw new RuntimeException('Request did not redirect or reject.');
    } catch (LogicException $e) {
        if(strpos($e->getMessage(),'SS_REPORT_REDIRECT:')!==0) throw $e;
        return strpos($e->getMessage(),'saved=1')!==false?'saved':'redirect';
    } catch(RuntimeException $e) {
        if($e->getMessage()!=='SS_REPORT_DENIED') throw $e;
        return 'denied';
    } finally {
        remove_filter('wp_redirect',$go,PHP_INT_MAX);
        remove_filter('wp_die_handler',$die,PHP_INT_MAX);
    }
};
$payload=array(
    'period'=>'2026-11','source'=>'Synthetic KPI fixture',
    'kpi'=>array('leads'=>'10','wins'=>'5','opening_customers'=>'8','retained'=>'6','mrr'=>'321.09',
        'receipts'=>'1500.00','expenses'=>'400.25','commissions'=>'100.50','acquisition'=>'50.25')
);
try {
    $assert(current_user_can('manage_options'),'Local administrator fixture available for reporting screen');
    $numbers=SparkSprint_Reporting::numbers($payload['kpi']);
    $assert($numbers['mrr']===32109 && $numbers['calls']===null,'Exact cents and blank unknown values are distinct');
    $metrics=SparkSprint_Reporting::metrics($numbers);
    $assert($metrics['Lead-to-customer ratio (same reporting period)']===0.5 && $metrics['Retention ratio']===0.75,'Actual same-period lead and retention calculations');
    $assert(abs($metrics['Acquisition spend per new paying customer (CAD)']-1005)<0.001 && $metrics['Net cash contribution before tax (CAD)']===94900,'Actual acquisition and cash contribution calculations');
    $assert(SparkSprint_Reporting::numbers(array('mrr'=>'-1'))===false && SparkSprint_Reporting::numbers(array('opening_customers'=>'3','retained'=>'4'))===false,'Reject negative amounts and impossible retention counts');
    $zero=SparkSprint_Reporting::metrics(SparkSprint_Reporting::numbers(array('leads'=>'0','wins'=>'0')));
    $assert($zero['Lead-to-customer ratio (same reporting period)']===null,'Zero denominator remains unavailable instead of misleading percentage');
    $nonce=wp_create_nonce('sparksprint_save_kpis');
    $assert($submit($payload,$nonce)==='saved','Actual reporting admin POST saves synthetic snapshot');
    $saved=get_option(SparkSprint_Reporting::OPTION);
    $assert($saved['period']==='2026-11' && $saved['source']==='Synthetic KPI fixture' && $saved['values']['mrr']===32109 && $saved['values']['calls']===null,'Database-backed KPI option preserves synthetic values');
    $screen=$render(array('SparkSprint_Reporting','screen'));
    $assert(strpos($screen,'_wpnonce')!==false && strpos($screen,'Synthetic KPI fixture')!==false,'Actual administrator snapshot form and nonce render');
    $assert(strpos($screen,'50.0%')!==false && strpos($screen,'75.0%')!==false && strpos($screen,'$949.00')!==false,'Actual rendered report shows expected calculations');
    $bad=$payload; $bad['period']='2026-13';
    $assert($submit($bad,$nonce)==='denied' && get_option(SparkSprint_Reporting::OPTION)===$saved,'Invalid period cannot modify saved snapshot');
    $assert($submit($payload,'invalid')==='denied' && get_option(SparkSprint_Reporting::OPTION)===$saved,'Invalid nonce cannot modify saved snapshot');
    wp_set_current_user(0);
    $assert($submit($payload,wp_create_nonce('sparksprint_save_kpis'))==='denied' && get_option(SparkSprint_Reporting::OPTION)===$saved,'Unauthenticated caller cannot save KPI snapshot');
} finally {
    wp_set_current_user($admin);
    $_POST=$old_post; $_REQUEST=$old_request;
    if($old_method===null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD']=$old_method;
    if($old===null) delete_option(SparkSprint_Reporting::OPTION); else update_option(SparkSprint_Reporting::OPTION,$old,false);
}
