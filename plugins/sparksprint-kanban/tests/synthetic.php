<?php
/** Fast in-memory PHP logic test. Does not connect to WordPress or a database. */
define('ABSPATH',__DIR__);
$GLOBALS['fixture_user_admin']=true;
function add_action($hook,$callback){}
function is_user_logged_in(){return true;}
function current_user_can($cap){return $GLOBALS['fixture_user_admin'] && $cap==='manage_options';}
function current_time($type,$gmt=false){return '2027-01-01 00:00:00';}
final class SparkSprint_Leads {
    const CAP='manage_options';
    static function table(){return 'fixture_sparksprint_leads';}
    static function statuses(){return array('New','Qualified','Contacted','Interested','Appointment Booked','Proposal Sent','Negotiation','Won','Lost');}
}
final class KanbanFixtureDB {
    public $last_error='';
    public $row;
    public $simulate_conflict=false;
    public $writes=0;
    function __construct(){
        $this->row=array('id'=>1,'status'=>'New','updated_at'=>'2026-12-01 00:00:00','opted_out'=>1,'reply_consent'=>1,'marketing_consent'=>0,'notes'=>'Fixture','followup'=>'2027-01-01');
    }
    function esc_like($table){return $table;}
    function prepare($query,...$values){return array($query,$values);}
    function get_var($query){return SparkSprint_Leads::table();}
    function get_row($query){
        if ($query[1][0]!==$this->row['id']) return null;
        return (object)array('id'=>$this->row['id'],'status'=>$this->row['status']);
    }
    function update($table,$data,$where,$formats,$where_formats){
        if($this->simulate_conflict){$this->row['status']='Interested';$this->simulate_conflict=false;}
        if($table!==SparkSprint_Leads::table() || $where['id']!==$this->row['id'] || $where['status']!==$this->row['status']) return 0;
        if(array_keys($data)!==array('status','updated_at')) throw new RuntimeException('Unexpected update fields');
        $this->row=array_merge($this->row,$data);
        $this->writes++;
        return 1;
    }
}
$GLOBALS['wpdb']=new KanbanFixtureDB();
require dirname(__DIR__).'/sparksprint-kanban.php';
$count=0;
$assert=static function($yes,$message) use (&$count){if(!$yes)throw new RuntimeException('FAIL: '.$message);$count++;};
$assert(SparkSprint_Kanban::ready(),'mock canonical storage ready');
$assert(SparkSprint_Kanban::stages()===SparkSprint_Leads::statuses(),'canonical stage list');
$assert(SparkSprint_Kanban::parse_id('10')===10 && SparkSprint_Kanban::parse_id('-1')===0 && SparkSprint_Kanban::parse_id('001')===0,'positive ID validation');
$assert(SparkSprint_Kanban::move_stage(1,'New','Unknown')==='invalid','invalid status rejected');
$assert(SparkSprint_Kanban::move_stage(99,'New','Qualified')==='invalid','missing record rejected');
$assert(SparkSprint_Kanban::move_stage(1,'Qualified','Won')==='conflict','stale expected stage rejected');
$assert($GLOBALS['wpdb']->writes===0,'invalid requests do not write');
$before=$GLOBALS['wpdb']->row;
$assert(SparkSprint_Kanban::move_stage(1,'New','Qualified')==='moved','valid stage move');
$after=$GLOBALS['wpdb']->row;
$assert($after['status']==='Qualified','same row stage changed');
foreach(array('id','opted_out','reply_consent','marketing_consent','notes','followup') as $key)
    $assert($before[$key]===$after[$key],$key.' unchanged');
$assert(SparkSprint_Kanban::move_stage(1,'Qualified','Qualified')==='unchanged','same stage no write');
$GLOBALS['wpdb']->simulate_conflict=true;
$assert(SparkSprint_Kanban::move_stage(1,'Qualified','Won')==='conflict' && $GLOBALS['wpdb']->row['status']==='Interested','atomic comparator blocks concurrent move');
$GLOBALS['fixture_user_admin']=false;
$assert(!SparkSprint_Kanban::permitted() && SparkSprint_Kanban::move_stage(1,'Interested','Won')==='denied','ordinary user cannot mutate');
$assert($GLOBALS['wpdb']->writes===1,'no extra writes');
echo "PASS: $count in-memory PHP assertions; not a WordPress/MariaDB runtime.\n";
