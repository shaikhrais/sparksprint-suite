<?php
// Isolated unit-style fixture. No network or WP installation; all data synthetic.
define('ABSPATH', __DIR__.'/');
define('SPARKSPRINT_META_APP_SECRET', str_repeat('s',32));
define('SPARKSPRINT_META_VERIFY_TOKEN', str_repeat('t',32));
define('SPARKSPRINT_META_PAGE_TOKEN','synthetic-page-token');
define('SPARKSPRINT_META_PAGE_ID','123');
define('SPARKSPRINT_META_GRAPH_VERSION','v27.0');
define('SPARKSPRINT_META_FORM_IDS','456');
function register_activation_hook(...$a) {} function register_deactivation_hook(...$a) {} function add_action(...$a) {} function add_filter(...$a) {} function current_time($a,$b) {return '2026-11-28 00:00:00';}
class WP_Error {public $code; function __construct($c,$m,$d){$this->code=$c;}}
class WP_REST_Response {private $data,$status; function __construct($d,$s){$this->data=$d;$this->status=$s;} function header($k,$v){} function get_status(){return $this->status;} function get_data(){return $this->data;}}
class MockRequest {private $body,$q,$sig;function __construct($body='',$q=[],$sig=''){$this->body=$body;$this->q=$q;$this->sig=$sig;} function get_query_params(){return $this->q;} function get_body(){return $this->body;} function get_header($h){return $this->sig;} function get_route(){return '/sparksprint-meta/v1/leads';} function get_method(){return 'GET';}}
class MockDB {public $prefix='test_',$rows=[];function prepare($q,...$args){return $args;}function query($a){$this->rows[$a[0]]=$a[1];return 1;}}
$wpdb=new MockDB();
require __DIR__.'/../sparksprint-meta-leads.php';
function check($v,$label){if(!$v){fwrite(STDERR,"FAIL $label\n");exit(1);}echo "PASS $label\n";}
check(SparkSprint_Meta_Leads::config()['PAGE_ID']==='123','configured synthetic Page');
$r=SparkSprint_Meta_Leads::verify(new MockRequest('', ['hub.mode'=>'subscribe','hub.verify_token'=>str_repeat('t',32),'hub.challenge'=>'42']));
check($r->get_status()===200 && $r->get_data()==='42','verification challenge');
ob_start();$served=SparkSprint_Meta_Leads::raw_challenge(false,$r,new MockRequest(),null);$body=ob_get_clean();check($served && $body==='42','exact plaintext challenge');
function fixture($id,$page,$form){return json_encode(['object'=>'page','entry'=>[['id'=>$page,'changes'=>[['field'=>'leadgen','value'=>['leadgen_id'=>$id,'page_id'=>$page,'form_id'=>$form]]]]]]);}
function receive_fixture($raw){$sig='sha256='.hash_hmac('sha256',$raw,str_repeat('s',32));return SparkSprint_Meta_Leads::receive(new MockRequest($raw,[],$sig));}
check(receive_fixture(fixture('789','123','456'))->get_status()===200 && count($wpdb->rows)===1,'authorized synthetic event queued');
check(receive_fixture(fixture('789','123','456'))->get_status()===200 && count($wpdb->rows)===1,'synthetic repeat idempotent in fixture');
check(receive_fixture(fixture('987','124','456'))->get_status()===200 && count($wpdb->rows)===1,'unrelated Page ignored');
check(receive_fixture(fixture('987','123','457'))->get_status()===200 && count($wpdb->rows)===1,'unapproved form ignored');
class SparkSprint_Leads {static function validate($input,$public){return ['email_key'=>hash('sha256',$input['email']),'email'=>$input['email'],'business'=>$input['business'],'reply_consent'=>0,'marketing_consent'=>0,'opted_out'=>0];}static function table(){return 'test_leads';}}
function wp_safe_remote_get($url,$args){return ['code'=>200,'body'=>json_encode(['id'=>'789','form_id'=>'456','field_data'=>[['name'=>'email','values'=>['example@example.test']],['name'=>'company_name','values'=>['Synthetic company']]]])];}
function is_wp_error($r){return $r instanceof WP_Error;}function wp_remote_retrieve_response_code($r){return $r['code'];}function wp_remote_retrieve_body($r){return $r['body'];}
class ImportDB { public $data=[];function prepare($q,...$args){return $args;}function get_var($a){return isset($this->data[$a[0]])?1:null;}function suppress_errors($v){return false;}function insert($table,$row){$this->data[$row['email_key']]=$row;return 1;}}
$wpdb=new ImportDB();$cfg=SparkSprint_Meta_Leads::config();$job=['lead_id'=>'789','form_id'=>'456'];
check(SparkSprint_Meta_Leads::fetch($cfg,$job)==='created','synthetic Graph data import');
$row=reset($wpdb->data);check($row['source']==='Meta lead form' && !$row['reply_consent'] && !$row['marketing_consent'],'Meta source and no inferred permission');
$wpdb->data[$row['email_key']]['opted_out']=1;
check(SparkSprint_Meta_Leads::fetch($cfg,$job)==='duplicate' && $wpdb->data[$row['email_key']]['opted_out']===1,'repeat preserves opt-out');
