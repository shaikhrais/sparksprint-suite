<?php
/** Standalone contract and mocked entry-point tests (no WordPress or external calls). */
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(2);
define('ABSPATH',__DIR__);
$GLOBALS['meta']=[];$GLOBALS['post_map']=[];$GLOBALS['uid']=7;$GLOBALS['role']='delivery_staff';$GLOBALS['options']=[];$GLOBALS['db_write']=1;
class SparkSprint_Portal { static function role($u){return $GLOBALS['role'];} static function url(){return '/?ss_portal=1';} }
class SparkSprint_Delivery_Projects {}
class SparkSprint_Support {
    const FIELDS=['status'=>'status'];
    static function status_options(){return ['new'=>'New','closed'=>'Closed'];}
}
class OperationDB {
    public $postmeta='wp_postmeta'; public $posts='wp_posts'; public $args=[]; public $sql='';
    function prepare($q,...$args){$this->sql=$q;$this->args=$args;return $q;}
    function query($q){if($GLOBALS['db_write']!==1)return 0;[$key,$str,$id,$owner]=$this->args;$GLOBALS['meta'][$id][$key][]=unserialize($str);return 1;}
}
$wpdb=new OperationDB;
function add_action(...$args){}
function is_user_logged_in(){return (bool)$GLOBALS['uid'];}
function wp_get_current_user(){return (object)['ID'=>$GLOBALS['uid']];}
function user_can($u,$cap){return $cap==='sparksprint_delivery_work'&&$GLOBALS['role']==='delivery_staff';}
function get_post($id){return $GLOBALS['post_map'][$id]??null;}
function get_post_meta($id,$k,$single=false){$v=$GLOBALS['meta'][$id][$k]??[];return $single?($v[0]??''):$v;}
function sanitize_textarea_field($v){return trim(strip_tags($v));}
function wp_unslash($v){return $v;}
function wp_die($message,$title='',$opts=[]){throw new RuntimeException('deny:'.$message);}
function check_admin_referer($action){if(($_POST['_wpnonce']??'')!==$action)throw new RuntimeException('nonce rejected');}
function add_option($k,$v,...$rest){if(isset($GLOBALS['options'][$k]))return false;$GLOBALS['options'][$k]=$v;return true;}
function delete_option($k){unset($GLOBALS['options'][$k]);}
function maybe_serialize($v){return serialize($v);}
function wp_cache_delete(...$args){}
function add_query_arg($k,$v,$url){return $url.'&'.$k.'='.$v;}
function wp_safe_redirect($url,$status=302){throw new RuntimeException($url);}
require dirname(__DIR__).'/views/delivery.php';
require dirname(__DIR__).'/customer-requests.php';
require dirname(__DIR__).'/customer-projects.php';
$n=0;
function check($ok,$msg){global $n;if(!$ok)throw new RuntimeException('FAIL '.$msg);$n++;echo "PASS: $msg\n";}
function submit(){try {ssrd_delivery_log_submit();}catch(RuntimeException $e){return $e->getMessage();}throw new RuntimeException('Missing redirect');}
check(ssrd_delivery_log_fields('45','<b>Updated page</b>')===['minutes'=>45,'notes'=>'Updated page'],'Validated text and minutes');
foreach(['0','721','-5','1.5','01',[]] as $bad)check(ssrd_delivery_log_fields($bad,'Note')===null,'Rejected invalid minute input');
check(ssrd_delivery_log_fields('10','')===null,'Blank work note rejected');
check(ssrd_delivery_log_fields('10',str_repeat('x',1201))===null,'Oversize note rejected');
$GLOBALS['post_map'][10]=(object)['post_type'=>'ss_delivery_task','post_status'=>'private','post_password'=>''];
$GLOBALS['meta'][10]=['_ss_delivery_assignee'=>['7'],'_ss_delivery_status'=>['in_progress']];
$_SERVER['REQUEST_METHOD']='POST';$_POST=['task_id'=>'10','minutes'=>'35','notes'=>'Page revisions done','submission'=>'12345678-1234-1234-1234-123456789012','_wpnonce'=>'ssrd_delivery_log_10'];
check(strpos(submit(),'ssrd_delivery_result=saved')!==false,'Assigned staff work-log entry point persists');
$rows=ssrd_delivery_log_records(10,7);
check(count($rows)===1&&$rows[0]['minutes']===35&&$rows[0]['notes']==='Page revisions done','Persisted attributed work log');
check(ssrd_delivery_log_records(10,8)===[],'Other staff work log not returned');
check(strpos(submit(),'ssrd_delivery_result=duplicate')!==false&&count(ssrd_delivery_log_records(10,7))===1,'Repeat token deduplicated');
$GLOBALS['meta'][10]['_ss_delivery_assignee']=['8'];
check(submit()==='deny:Task unavailable','Other assignment write denied');
$GLOBALS['meta'][10]['_ss_delivery_assignee']=['7','7'];
check(submit()==='deny:Task unavailable','Ambiguous assignment denied');
$GLOBALS['meta'][10]['_ss_delivery_assignee']=['7'];
$GLOBALS['role']='customer';
check(submit()==='deny:Task unavailable','Wrong workspace role denied');
$GLOBALS['role']='delivery_staff';$_POST['submission']='22345678-1234-1234-1234-123456789012';$_POST['_wpnonce']='bad';
check(submit()==='nonce rejected','Nonce verified before entry');
$_POST['_wpnonce']='ssrd_delivery_log_10';$GLOBALS['meta'][10]['_ss_delivery_status']=['completed'];
check(strpos(submit(),'ssrd_delivery_result=unavailable')!==false,'Closed work rejects log updates');
$GLOBALS['meta'][10]['_ss_delivery_status']=['in_progress'];$GLOBALS['db_write']=0;
check(strpos(submit(),'ssrd_delivery_result=failed')!==false&&count(ssrd_delivery_log_records(10,7))===1,'Failed persistence not reported successful');
check(isset(SparkSprint_Dashboard_Requests::categories()['revision'],SparkSprint_Dashboard_Requests::categories()['new_service']),'Functional request category contract');
$GLOBALS['meta'][11]=[SparkSprint_Dashboard_Requests::CATEGORY=>['revision'],'status'=>['new']];
$GLOBALS['meta'][12]=['status'=>['closed']];
$a=(object)['ID'=>11,'post_title'=>'Website copy'];$b=(object)['ID'=>12,'post_title'=>'General question'];
check(SparkSprint_Dashboard_Requests::filter_records([$a,$b],'new','revision')===[$a],'Category, status and subject filtering work together');
check(SparkSprint_Dashboard_Requests::category(12)==='General support','Legacy support history still visible');
check(SparkSprint_Customer_Projects::progress('0')===0&&SparkSprint_Customer_Projects::progress('100')===100&&SparkSprint_Customer_Projects::progress('101')===null&&SparkSprint_Customer_Projects::progress('-1')===null,'Explicit project progress validation');
check(!SparkSprint_Customer_Projects::valid(['user'=>8,'business'=>2,'title'=>'Other','summary'=>'No'],['user'=>7,'business'=>2]),'Customer project mapping remains owner-specific');
// Daily projection uses the existing assigned tasks, and never trusts caller-supplied owner IDs.
$fixtures=[
    20=>['todo',['2026-11-28'],'7'],
    21=>['in_progress',['2026-11-30'],'7'],
    22=>['blocked',['2026-12-05'],'7'],
    23=>['review',['2026-12-06'],'7'],
    24=>['todo',[],'7'],
    25=>['completed',['2026-11-01'],'7'],
    26=>['todo',['2026-11-01'],'8'],
    27=>['todo',['2026-02-30'],'7'],
];
$tasks=[];
foreach($fixtures as $id=>$f){
    $GLOBALS['post_map'][$id]=(object)['post_type'=>'ss_delivery_task','post_status'=>'private','post_password'=>''];
    $GLOBALS['meta'][$id]=['_ss_delivery_assignee'=>[$f[2]],'_ss_delivery_status'=>[$f[0]],'_ss_delivery_due'=>$f[1]];
    $tasks[]=(object)['ID'=>$id];
}
$q=ssrd_delivery_daily_queue(array_reverse($tasks),7,'2026-11-30');
check($q['summary']===['overdue'=>1,'today'=>1,'blocked'=>1,'review'=>1,'unscheduled'=>1,'unknown'=>1],'Only open assigned exact task due dates enter daily focus');
check(array_map(static function($r){return $r['post']->ID;},$q['records'])===[20,21,22,23,24,27,25],'Priority task ordering and closed tasks last');
check(ssrd_delivery_daily_queue($tasks,8,'2026-11-30')===null,'Foreign user cannot request a delivery projection');
check(ssrd_delivery_daily_queue($tasks,7,'2026-02-30')===null,'Invalid site-date parameter rejected');
$GLOBALS['meta'][20]['_ss_delivery_assignee']=['8'];
$q=ssrd_delivery_daily_queue($tasks,7,'2026-11-30');
check($q['summary']['overdue']===0,'Transferred task removed from current staff daily counts');
echo "Operations logic: $n assertions passed.\n";
