<?php
// Isolated view logic/authorization checks; no WordPress DB, network, calls or sends.
if(PHP_SAPI!=='cli' || defined('ABSPATH')) exit(2);
define('ABSPATH',__DIR__);
$GLOBALS['caller_role']=array('sparksprint_sales_agent');
$GLOBALS['caller_caps']=array('sparksprint_sales_work');
$GLOBALS['caller_logged']=true;
function is_user_logged_in(){return $GLOBALS['caller_logged'];}
function wp_get_current_user(){return (object)array('ID'=>11,'roles'=>$GLOBALS['caller_role']);}
function get_current_user_id(){return 11;}
function current_user_can($cap){return in_array($cap,$GLOBALS['caller_caps'],true);}
function esc_html($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}
function esc_attr($value){return esc_html($value);}
function current_time($format){return gmdate($format);}
function number_format_i18n($value,$decimals=0){return number_format($value,$decimals);}
class SparkSprint_Sales {
    const WORK_CAP='sparksprint_sales_work';
    const MANAGE_CAP='sparksprint_sales_manage';
    public static function table(){return 'wp_synthetic_sales';}
    public static function logs(){return 'wp_synthetic_logs';}
    public static function outcomes(){return array('Conversation','No answer');}
    public static function can_view($row,$actor,$manager){return (int)$row->assigned_user===$actor;}
    public static function linked_lead($source,$reference){return $source==='leads'?(object)array('business'=>'Owned <fixture>'):null;}
    public static function call_permission($row){return $row->permission_state==='approved';}
}
class SparkSprint_VoIP {
    public static function call_context($id){return $id===1?array('number'=>'+12025550123'):null;}
    public static function render_call_preparation(){throw new RuntimeException('Duplicated external component');}
}
class Caller_Test_DB {
    public $last_error='';
    public $queries=array();
    public $fail=false;
    public function prepare($sql,...$values){$this->queries[]=array($sql,$values);return $sql;}
    public function get_row($sql){
        if($this->fail){$this->last_error='synthetic database error';return null;}
        if(strpos($sql,'due_count')!==false) return (object)array('total'=>2,'open_count'=>2,'due_count'=>1);
        return (object)array('total'=>4,'seconds'=>300);
    }
    public function get_results($sql){
        if(strpos($sql,'GROUP BY')!==false) return array((object)array('outcome'=>'Conversation','total'=>2),(object)array('outcome'=>'No answer','total'=>2));
        if(strpos($sql,'FROM wp_synthetic_logs')!==false) return array(
            (object)array('assignment_id'=>1,'assigned_user'=>11,'actor_user'=>11,'occurred_at'=>'2026-11-28 01:00:00','direction'=>'inbound','duration_seconds'=>30,'outcome'=>'Conversation'),
            (object)array('assignment_id'=>1,'assigned_user'=>11,'actor_user'=>22,'occurred_at'=>'OTHER-ACTOR','direction'=>'inbound','duration_seconds'=>60,'outcome'=>'Other actor private outcome'),
            (object)array('assignment_id'=>65,'assigned_user'=>22,'actor_user'=>11,'occurred_at'=>'OTHER-OWNER','direction'=>'inbound','duration_seconds'=>60,'outcome'=>'Other assignee private outcome')
        );
        return array(
            (object)array('id'=>1,'source'=>'leads','lead_reference'=>'1','assigned_user'=>11,'status'=>'Assigned','permission_state'=>'approved','permission_evidence'=>'synthetic','permission_reviewed_at'=>'2026-11-28 00:00:00','next_followup'=>'2020-01-01'),
            (object)array('id'=>2,'source'=>'manual','lead_reference'=>'own-manual','assigned_user'=>11,'status'=>'Assigned','permission_state'=>'approved','permission_evidence'=>'synthetic','permission_reviewed_at'=>'2026-11-28 00:00:00','next_followup'=>null),
            (object)array('id'=>64,'source'=>'manual','lead_reference'=>'FOREIGN-REFERENCE','assigned_user'=>22,'status'=>'Assigned','permission_state'=>'approved','permission_evidence'=>'hidden','permission_reviewed_at'=>'2026-11-28 00:00:00','next_followup'=>null)
        );
    }
}
$wpdb=new Caller_Test_DB();
require dirname(__DIR__).'/views/caller.php';
function caller_test_assert($ok,$label){if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
foreach(array(
    array(false,array('sparksprint_sales_agent'),array('sparksprint_sales_work')),
    array(true,array('administrator'),array('manage_options','sparksprint_sales_work','sparksprint_sales_manage')),
    array(true,array('sparksprint_sales_agent','administrator'),array('manage_options','sparksprint_sales_work')),
    array(true,array('sparksprint_sales_agent','sparksprint_sales_manager'),array('sparksprint_sales_work','sparksprint_sales_manage')),
    array(true,array('subscriber'),array('sparksprint_sales_work')),
    array(true,array('sparksprint_sales_agent'),array()),
) as $case){
    list($GLOBALS['caller_logged'],$GLOBALS['caller_role'],$GLOBALS['caller_caps'])=$case;
    $html=sparksprint_dashboard_caller();
    caller_test_assert(!$wpdb->queries && strpos($html,'authorized caller account')!==false,'Non-caller or preview scope denied before database read');
}
$GLOBALS['caller_logged']=true;$GLOBALS['caller_role']=array('sparksprint_sales_agent');$GLOBALS['caller_caps']=array('sparksprint_sales_work');
$html=sparksprint_dashboard_caller();
caller_test_assert(count($wpdb->queries)===5,'Five bounded, scoped queries executed');
caller_test_assert(strpos($html,'id="ssrd-caller-today"')!==false && strpos($html,'Start with your due follow-up queue')!==false,'Caller focus is derived from scoped due count without extra query');
foreach($wpdb->queries as $index=>$query){
    caller_test_assert(strpos($query[0],'assigned_user=%d')!==false,'Assignment ownership in SQL');
    if(in_array($index,array(1,3,4),true)) caller_test_assert(strpos($query[0],'l.actor_user=%d')!==false && $query[1][0]===11 && $query[1][1]===11,'Log queries scoped to actor and current assignment owner');
    else caller_test_assert(in_array(11,$query[1],true),'Assignment queries use actual caller id');
}
caller_test_assert(strpos($html,'Owned &lt;fixture&gt;')!==false && strpos($html,'Owned <fixture>')===false,'Linked business safely escaped');
caller_test_assert(strpos($html,'own-manual')!==false && strpos($html,'FOREIGN-REFERENCE')===false,'Defensive assignment ownership check');
caller_test_assert(strpos($html,'OTHER-ACTOR')===false && strpos($html,'OTHER-OWNER')===false,'Foreign activity records excluded');
caller_test_assert(strpos($html,'ssrd-badge--green')!==false && strpos($html,'ssrd-badge--red')!==false && strpos($html,'additional CRM / opt-out checks needed')!==false,'Permission labels reflect VoIP context');
caller_test_assert(strpos($html,'+12025550123')===false,'No contact number rendered');
caller_test_assert(strpos($html,'#ss-portal-sales')!==false && strpos($html,'#ss-portal-calling')!==false && strpos($html,'<form')===false,'Link existing scoped workflows without duplicates');
caller_test_assert(strpos($html,'<progress')!==false && strpos($html,'My logged calls')!==false,'KPI and chart present');
$wpdb->fail=true;$html=sparksprint_dashboard_caller();
caller_test_assert(strpos($html,'Assigned work data unavailable')!==false && strpos($html,'synthetic database error')===false,'Database failure safely reported');
