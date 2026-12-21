<?php
// Isolated redirect/receipt tests. Real WordPress form/browser coverage is separate.
define('ABSPATH',__DIR__);
$GLOBALS['receipt_store']=array();$GLOBALS['uid']=9;$GLOBALS['serial']=0;
$GLOBALS['storage_ok']=true;$pagenow='admin-post.php';
class SparkSprint_Portal {
    static function is_portal_request(){return ($_GET['ss_portal']??null)==='1';}
}
function home_url($path){return 'https://portal.test'.$path;}
function wp_parse_url($url){return parse_url($url);}
function is_user_logged_in(){return $GLOBALS['uid']>0;}
function get_current_user_id(){return $GLOBALS['uid'];}
function wp_unslash($v){return $v;}
function wp_generate_uuid4(){return sprintf('12345678-1234-1234-1234-%012d',++$GLOBALS['serial']);}
function set_transient($k,$v,$ttl){if(!$GLOBALS['storage_ok'])return false; $GLOBALS['receipt_store'][$k]=$v;return $ttl===300;}
function get_transient($k){return $GLOBALS['receipt_store'][$k]??false;}
function delete_transient($k){if(!isset($GLOBALS['receipt_store'][$k]))return false;unset($GLOBALS['receipt_store'][$k]);return true;}
function add_query_arg($k,$v,$url){$parts=explode('#',$url,2);return $parts[0].'&'.rawurlencode($k).'='.rawurlencode($v).(isset($parts[1])?'#'.$parts[1]:'');}
require dirname(__DIR__).'/feedback.php';
$checks=0;
function check($condition,$message){if(!$condition)throw new RuntimeException('FAIL '.$message);$GLOBALS['checks']++;}
function follow($url){parse_str(parse_url($url,PHP_URL_QUERY)??'',$_GET);$_SERVER['REQUEST_METHOD']='GET';}
function submit($action,$destination,$status=303,$flag='1') {
    $_SERVER['REQUEST_METHOD']='POST';$_POST=array('action'=>$action,'ss_portal_feedback'=>$flag);
    return SparkSprint_Portal_Feedback::capture($destination,$status);
}
$url='https://portal.test/?ss_portal=1&ssrd_request=saved#ssrd-support';
follow($url);check(SparkSprint_Portal_Feedback::consume()===null,'Bare result URL never creates a toast');
$redirect=submit('ssrd_submit_request',$url);
check(strpos($redirect,'ss_portal_feedback=')!==false&&substr($redirect,-13)==='#ssrd-support','Known POST/303 returns receipt with original anchor');
follow($redirect);$GLOBALS['uid']=10;
check(SparkSprint_Portal_Feedback::consume()===null,'Receipt scoped to submitting account');
$GLOBALS['uid']=9;$_GET['ssrd_request']='failed';
check(SparkSprint_Portal_Feedback::consume()===null,'Receipt must match fixed outcome');
$_GET['ssrd_request']='saved';$event=SparkSprint_Portal_Feedback::consume();
check($event===array('success','Request saved for the SparkSprint team. No message has been sent.'),'Consume verified server success');
check(SparkSprint_Portal_Feedback::consume()===null,'Receipt consumed once');
$failure='https://portal.test/?ss_portal=1&ss_sales_result=invalid#ss-portal-sales';
follow(submit('ss_sales_update',$failure));
check(SparkSprint_Portal_Feedback::consume()===array('error','Invalid request or storage error.'),'Actual failure mapped to error, not success');
$duplicate='https://portal.test/?ss_portal=1&ssrd_request=duplicate#ssrd-support';
follow(submit('ssrd_submit_request',$duplicate));
check(SparkSprint_Portal_Feedback::consume()===array('info','This form was already processed.'),'Duplicate is informational');
check(submit('ssrd_submit_request',$url,302)===$url,'Unrecognized status does not create proof');
check(submit('ssrd_submit_request',$url,303,'0')===$url,'Nonportal submission unchanged');
check(submit('ssrd_create_user',$url)===$url,'Unrelated outcome cannot create receipt');
check(submit('unknown',$url)===$url,'Unknown action unchanged');
$foreign=str_replace('portal.test','different.test',$url);
check(submit('ssrd_submit_request',$foreign)===$foreign,'Foreign redirect unchanged');
$GLOBALS['storage_ok']=false;
check(submit('ssrd_submit_request',$url)===$url,'Receipt storage failure preserves native redirect');
$GLOBALS['storage_ok']=true;
follow('https://portal.test/?ss_portal=1&ss_portal_feedback%5B%5D=x&ssrd_request=saved');
check(SparkSprint_Portal_Feedback::consume()===null,'Nonstring query ignored');
$successes=array(
    'ss_sales_assign'=>array('ss_sales_result','created','Assignment created. Permission defaults to blocked.'),
    'ss_sales_update'=>array('ss_sales_result','saved','Assignment saved.'),
    'ss_sales_log'=>array('ss_sales_result','logged','Manual activity log saved.'),
    'ssrd_create_user'=>array('ssrd_user_result','created','Account created.'),
    'ssrd_billing_share'=>array('ssrd_bill_result','saved','Billing permission saved.'),
    'ssrd_delivery_log'=>array('ssrd_delivery_result','saved','Work log saved.'),
    'ssrd_delivery_update'=>array('ssrd_delivery_result','status-saved','Task status saved.')
);
foreach($successes as $action=>$spec){
    follow(submit($action,'https://portal.test/?ss_portal=1&'.$spec[0].'='.$spec[1]));
    check(SparkSprint_Portal_Feedback::consume()===array('success',$spec[2]),'Matching server result for '.$action);
}
$GLOBALS['uid']=0;
check(submit('ssrd_submit_request',$url)===$url,'Guest never receives receipt');
echo "Portal feedback logic: {$checks} checks passed.\n";
