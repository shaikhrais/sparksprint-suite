<?php
/** In-memory fixtures only; no WordPress installation/database/remote service. */
define('ABSPATH',__DIR__);
define('DAY_IN_SECONDS',86400);
$GLOBALS['fixture_role']='manager';
function is_user_logged_in(){return $GLOBALS['fixture_role']!=='guest';}
function current_user_can($cap){return $GLOBALS['fixture_role']==='manager' && $cap==='sparksprint_sales_manage';}
function get_current_user_id(){return 100;}
function wp_date($format){return '2027-01-15';}
function get_userdata($id){return (object)array('display_name'=>$id===12?'Fixture <Staff>':'Fixture worker');}
function esc_html($input){return htmlspecialchars((string)$input,ENT_QUOTES);}
function esc_attr($input){return htmlspecialchars((string)$input,ENT_QUOTES);}
function esc_url($input){return htmlspecialchars((string)$input,ENT_QUOTES);}
function admin_url($path){return 'https://fixture.invalid/wp-admin/'.$path;}
function add_query_arg($key,$val,$url){return $url.'?'.urlencode($key).'='.urlencode($val);}
function apply_filters($tag,$value){return $tag==='sparksprint_sales_workspace_url'?SparkSprint_Portal::url():$value;}
final class SparkSprint_Portal{static function url(){return 'https://fixture.invalid/?ss_portal=1';}}
final class SparkSprint_Sales{
    const MANAGE_CAP='sparksprint_sales_manage';
    const PAGE='sparksprint-sales';
    static function table(){return 'fixture_sales_assignments';}
    static function logs(){return 'fixture_sales_logs';}
    static function statuses(){return array('Assigned','In progress','Follow-up','Closed');}
    static function can_view($row,$uid,$manager){return $manager && $uid===100;}
    static function call_permission($row){return $row->permission_state==='approved' && $row->status!=='Closed';}
}
final class ManagerFixtureDB{
    public $last_error='';
    public $calls=0;
    public $ready=true;
    public $empty=false;
    public $suppress=false;
    public $queries=array();
    function suppress_errors($new){$old=$this->suppress;$this->suppress=$new;return $old;}
    function esc_like($table){return $table;}
    function prepare($query,...$args){return array($query,$args);}
    function get_var($query){$this->calls++;$this->queries[]=$query[0];return $this->ready?$query[1][0]:'missing';}
    function get_results($query){
        $this->calls++;$this->queries[]=$query;
        if($this->empty)return array();
        if(strpos($query,'GROUP BY status')!==false)return array(
            (object)array('status'=>'Assigned','total'=>'3'),
            (object)array('status'=>'In progress','total'=>'2'),
            (object)array('status'=>'Follow-up','total'=>'1'),
            (object)array('status'=>'Closed','total'=>'2')
        );
        return array(
            (object)array('id'=>1,'source'=>'manual','lead_reference'=>'Fixture <script>','assigned_user'=>12,'status'=>'Follow-up','next_followup'=>'2027-01-01','permission_state'=>'opted_out','permission_evidence'=>'Never display evidence','permission_reviewed_at'=>'2027-01-01'),
            (object)array('id'=>2,'source'=>'manual','lead_reference'=>'Fixture B','assigned_user'=>13,'status'=>'Assigned','next_followup'=>'2027-01-15','permission_state'=>'approved','permission_evidence'=>'Never display evidence','permission_reviewed_at'=>'2027-01-01'),
        );
    }
    function get_row($query){
        $this->calls++;$this->queries[]=$query[0];
        if(strpos($query[0],' AS overdue')!==false)return (object)array('overdue'=>$this->empty?null:'2','today'=>$this->empty?null:'1');
        return (object)array('total'=>$this->empty?'0':'4','seconds'=>$this->empty?'0':'120');
    }
}
$GLOBALS['wpdb']=new ManagerFixtureDB();
require dirname(__DIR__).'/views/manager.php';
$count=0;
$assert=static function($ok,$message)use(&$count){if(!$ok)throw new RuntimeException('FAIL: '.$message);$count++;};
$d=ssrd_manager_data('2027-01-15','2027-01-08 00:00:00');
$assert($d['total']===8 && $d['open']===6,'actual aggregate totals');
$assert($d['overdue']===2 && $d['today']===1,'actual due dates');
$assert($d['activity_count']===4 && $d['activity_seconds']===120,'actual activity counts and duration');
$assert(count($d['recent'])===2 && !isset($d['recent'][0]['permission_evidence']),'only bounded display record data');
$html=sparksprint_dashboard_manager();
$assert(strpos($html,'<meter')!==false && strpos($html,'<table')!==false,'chart and table rendered');
$assert(strpos($html,'id="ssrd-manager-today"')!==false && strpos($html,'Start with overdue follow-ups')!==false && strpos($html,'0 need permission review · 1 opted out')!==false,'Daily sales focus uses actual due and recent permission status counts');
$assert(strpos($html,'Do not contact')!==false && strpos($html,'ssrd-badge--red')!==false && strpos($html,'ssrd-badge--green')!==false,'permission and warning statuses with textual meaning');
$assert(strpos($html,'Never display evidence')===false,'evidence never disclosed');
$assert(strpos($html,'Fixture &lt;script&gt;')!==false && strpos($html,'Fixture <script>')===false && strpos($html,'Fixture &lt;Staff&gt;')!==false,'fixture text escaped');
$assert(strpos($html,'#ss-portal-sales')!==false && strpos($html,'<form')===false,'existing authorized work entry only');
$all=implode("\n",$GLOBALS['wpdb']->queries);
$assert(strpos($all,'sparksprint_leads')===false && strpos($all,'SELECT *')===false,'no admin CRM fields or broad record read');
$assert($GLOBALS['wpdb']->suppress===false,'database error visibility restored');
$GLOBALS['fixture_role']='staff';
$previous=$GLOBALS['wpdb']->calls;
$assert(ssrd_manager_data('2027-01-15','2027-01-08 00:00:00')===null && strpos(sparksprint_dashboard_manager(),'unavailable to your account')!==false,'non-manager access denied');
$assert($GLOBALS['wpdb']->calls===$previous,'no data query for unauthorized role');
$GLOBALS['fixture_role']='manager';
$GLOBALS['wpdb']->ready=false;
$assert(strpos(sparksprint_dashboard_manager(),'Sales data is unavailable')!==false,'missing source is not presented as zero');
$GLOBALS['wpdb']->ready=true;
$GLOBALS['wpdb']->empty=true;
$html=sparksprint_dashboard_manager();
$assert(strpos($html,'No assignments recorded yet')!==false && strpos($html,'None overdue')!==false,'real empty state and no fabricated records');
echo "Manager dashboard: $count synthetic PHP assertions passed.\n";
