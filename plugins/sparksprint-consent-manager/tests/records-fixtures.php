<?php
/** Synthetic-only receipt fixtures; no network, WordPress installation, or real records. */
define('ABSPATH',__DIR__.'/');
define('DAY_IN_SECONDS',86400);
define('ARRAY_A','ARRAY_A');
class Fixture_Response extends RuntimeException {
    public $payload;
    public function __construct($status,$payload){parent::__construct('Fixture response',$status);$this->payload=$payload;}
}
class SSCM_Local {
    public static $config=array('days'=>180,'records'=>1,'policy_version'=>'1');
    public static $on=true;
    static function enabled(){return self::$on;}
    static function settings(){return self::$config;}
}
function get_option($name){return $name==='sscm_records_schema'?'1':null;}
function home_url($path){return 'https://example.test'.$path;}
function wp_parse_url($url){return parse_url($url);}
function wp_unslash($value){return stripslashes($value);}
function current_user_can($cap){return $cap==='manage_options'&&!empty($GLOBALS['authorized']);}
function check_ajax_referer($action,$name,$die){return !empty($GLOBALS['ajax_nonce']);}
function check_admin_referer($action){if(empty($GLOBALS['admin_nonce']))wp_die('Invalid nonce');}
function wp_die($message){throw new Fixture_Response(403,array('message'=>$message));}
function wp_send_json_success($payload){throw new Fixture_Response(200,$payload);}
function wp_send_json_error($payload,$status){throw new Fixture_Response($status,$payload);}
class Fixture_DB {
    public $prefix='wp_', $last_error='', $rows=array(), $locked=false, $available=true, $fail_insert=false, $fail_count=false;
    public $releases=0, $queries=0;
    function prepare($sql,$arg){return str_replace('%s',"'".addslashes($arg)."'",$sql);}
    function get_var($sql){
        $this->last_error='';$this->queries++;
        if(strpos($sql,'GET_LOCK(')!==false){$this->locked=$this->available;return $this->locked?'1':'0';}
        if(strpos($sql,'RELEASE_LOCK(')!==false){$this->locked=false;$this->releases++;return '1';}
        if(!$this->locked)throw new RuntimeException('Count/dedupe without lock');
        if(strpos($sql,'SELECT receipt')===0){preg_match("/receipt='([^']+)'/",$sql,$m);return isset($this->rows[$m[1]])?$m[1]:null;}
        if(strpos($sql,'SELECT COUNT(*)')===0){
            if($this->fail_count){$this->last_error='synthetic error';return null;}
            if(preg_match("/recorded_at >= '([^']+)'/",$sql,$m))return (string)count(array_filter($this->rows,static function($row)use($m){return $row['recorded_at']>=$m[1];}));
            return (string)count($this->rows);
        }
        throw new RuntimeException('Unexpected synthetic query');
    }
    function query($sql){
        $this->last_error='';preg_match("/recorded_at < '([^']+)'/",$sql,$m);if(!$m)throw new RuntimeException('Unexpected synthetic query');
        $before=count($this->rows);$this->rows=array_filter($this->rows,static function($row)use($m){return $row['recorded_at']>=$m[1];});return $before-count($this->rows);
    }
    function insert($table,$entry,$format){
        if(!$this->locked)throw new RuntimeException('Insert without lock');
        if($this->fail_insert){$this->last_error='synthetic insert error';return false;}
        $this->rows[$entry['receipt']]=$entry;return 1;
    }
}
require __DIR__.'/../includes/records.php';
$checks=0;
function verify($condition,$description){global $checks;if(!$condition)throw new RuntimeException('FAIL '.$description);$checks++;}
function response($callback){try{$callback();throw new RuntimeException('Expected response');}catch(Fixture_Response $r){return $r->getCode();}}
function fresh_post($action='reject',$flags=array('0','0','0')){return array('receipt'=>str_repeat('a',32),'policy'=>'1','choice_action'=>$action,'preferences'=>$flags[0],'statistics'=>$flags[1],'marketing'=>$flags[2],'email'=>'synthetic@example.test','ip'=>'192.0.2.1');}
$now=time();
$post=fresh_post();$entry=SSCM_Records::validated_entry($post,$now);
verify($entry!==null,'valid declaration');verify($entry['receipt']===hash('sha256',$post['receipt']),'hashed receipt only');verify(!isset($entry['email'],$entry['ip']),'ignores identifying extras');
foreach(array(array('receipt'=>'invalid'),array('policy'=>'old'),array('choice_action'=>'unknown'),array('preferences'=>'true'),array('statistics'=>array('1')),array('marketing'=>'1')) as $bad)verify(SSCM_Records::validated_entry(array_replace($post,$bad))===null,'invalid receipt rejected');
verify(SSCM_Records::validated_entry(fresh_post('accept',array('1','1','0')))!==null,'accept with GPC marketing deny valid');
verify(SSCM_Records::validated_entry(fresh_post('accept',array('0','1','1')))===null,'inconsistent accept denied');
verify(SSCM_Records::same_origin('https://example.test'),'same origin');verify(!SSCM_Records::same_origin('https://other.test'),'other origin denied');verify(!SSCM_Records::same_origin('https://example.test/path'),'path not an origin');verify(!SSCM_Records::same_origin('http://example.test'),'different scheme denied');
$wpdb=new Fixture_DB();$authorized=true;$ajax_nonce=true;$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTP_ORIGIN']='https://example.test';$_SERVER['CONTENT_LENGTH']='200';$_POST=$post;
verify(response(array('SSCM_Records','record'))===200,'valid request stores');verify(count($wpdb->rows)===1,'one stored');
verify(response(array('SSCM_Records','record'))===200&&count($wpdb->rows)===1,'duplicate idempotent');verify($wpdb->releases===2&&!$wpdb->locked,'lock released after success and duplicate');
foreach(array('GET','POST') as $method){$_SERVER['REQUEST_METHOD']=$method;$ajax_nonce=false;verify(response(array('SSCM_Records','record'))===403,'unavailable/nonce denied');}
$ajax_nonce=true;$_SERVER['REQUEST_METHOD']='POST';$_SERVER['HTTP_ORIGIN']='https://other.test';verify(response(array('SSCM_Records','record'))===403,'request origin denied');$_SERVER['HTTP_ORIGIN']='https://example.test';
$_POST=array_replace($post,array('policy'=>'wrong'));verify(response(array('SSCM_Records','record'))===400,'invalid body denied');$_POST=$post;
$_SERVER['CONTENT_LENGTH']='2049';verify(response(array('SSCM_Records','record'))===403,'oversized request denied');$_SERVER['CONTENT_LENGTH']='200';
$wpdb=new Fixture_DB();$wpdb->available=false;verify(SSCM_Records::store($entry)===503,'lock busy fails closed');
$wpdb=new Fixture_DB();$wpdb->fail_count=true;verify(SSCM_Records::store($entry)===503&&!$wpdb->locked&&$wpdb->releases===1,'DB count error with release');
$wpdb=new Fixture_DB();$wpdb->fail_insert=true;verify(SSCM_Records::store($entry)===503&&!$wpdb->locked&&$wpdb->releases===1,'DB insert error with release');
$wpdb=new Fixture_DB();for($i=0;$i<SSCM_Records::DAILY_LIMIT;$i++)$wpdb->rows['d'.$i]=$entry;verify(SSCM_Records::store($entry)===429&&!$wpdb->locked,'daily capacity');
$wpdb=new Fixture_DB();for($i=0;$i<SSCM_Records::LIMIT;$i++)$wpdb->rows['t'.$i]=array_replace($entry,array('recorded_at'=>gmdate('Y-m-d H:i:s',$now-DAY_IN_SECONDS)));verify(SSCM_Records::store($entry)===429&&!$wpdb->locked,'total capacity');
$wpdb=new Fixture_DB();$wpdb->rows['old']=array_replace($entry,array('recorded_at'=>gmdate('Y-m-d H:i:s',$now-181*DAY_IN_SECONDS)));$wpdb->rows['new']=$entry;
verify(SSCM_Records::prune()===1&&isset($wpdb->rows['new'])&&!isset($wpdb->rows['old']),'retention pruning');
$authorized=false;$before=$wpdb->queries;verify(response(array('SSCM_Records','export'))===403,'CSV authorization denied');verify(response(array('SSCM_Records','admin'))===403,'admin authorization denied');verify(SSCM_Records::summary()===array()&&$wpdb->queries===$before,'unauthorized no DB reads');
$authorized=true;$admin_nonce=false;verify(response(array('SSCM_Records','export'))===403,'CSV nonce denied');
$fp=fopen('php://temp','w+');SSCM_Records::write_csv($fp,array(array_replace($entry,array('policy'=>'=synthetic','email'=>'excluded@example.test'))));rewind($fp);$header=fgetcsv($fp);$row=fgetcsv($fp);fclose($fp);
verify(count($header)===7&&count($row)===7,'CSV fixed fields');verify($header[0]==='receipt_sha256'&&$row[0]===$entry['receipt'],'CSV hash');verify($row[2]==="'=synthetic",'CSV formula guard');verify(!in_array('excluded@example.test',$row,true),'CSV excludes extras');
echo 'PASS: '.$checks." synthetic receipt validation, quota, retention, authorization and CSV checks.\n";
