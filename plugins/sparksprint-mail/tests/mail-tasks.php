<?php
// Synthetic isolated fixtures; no WordPress, mailbox or transport connection.
if (PHP_SAPI !== 'cli' || defined('ABSPATH')) throw new RuntimeException('Standalone fixture only');
define('ABSPATH', __DIR__ . '/');
define('SPARKSPRINT_MAIL_USER', 'owner@example.test');
final class MailTaskDenied extends RuntimeException {}
final class MailTaskRedirect extends RuntimeException {}
final class FixtureUser {
    public $ID; public $roles; public $display_name;
    public function __construct($id,$role) {$this->ID=$id;$this->roles=array($role);$this->display_name='Fixture '.$id;}
    public function exists() {return true;}
}
final class SparkSprint_Mail {const PAGE='ss-mail'; static function address($address) {return filter_var($address,FILTER_VALIDATE_EMAIL)?$address:'';}}
final class SparkSprint_Portal {static function role($user) {return array('administrator'=>'administrator','staff'=>'delivery_staff','sparksprint_customer'=>'customer')[$user->roles[0]]??'other';} static function url(){return 'https://example.test/?ss_portal=1';}}
final class SparkSprint_Mailboxes {static function can_access_mailbox_hash($id,$hash){return $GLOBALS['staff_access'] && $id===2 && $hash===hash('sha256','staff@example.test');}}
final class SparkSprint_Workflows {
    const TYPE='ss_workflow_task';const PREFIX='_ss_workflow_';const STATUSES=array('open','in_progress','blocked','done','cancelled');
    static function valid_date($value){if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)) return false;[$y,$m,$d]=array_map('intval',explode('-',$value));return checkdate($m,$d,$y);}
}
$GLOBALS['fixture_users']=array(1=>new FixtureUser(1,'administrator'),2=>new FixtureUser(2,'staff'),3=>new FixtureUser(3,'staff'),4=>new FixtureUser(4,'sparksprint_customer'),5=>new FixtureUser(5,'subscriber'));
$GLOBALS['actor']=1;$GLOBALS['staff_access']=true;$GLOBALS['posts']=array();$GLOBALS['meta']=array();$GLOBALS['transients']=array();$GLOBALS['options']=array();
function post_type_exists($type){return $type==='ss_workflow_task';}
function is_user_member_of_blog($id,$blog){return isset($GLOBALS['fixture_users'][$id]);}
function get_current_blog_id(){return 1;}
function get_user_by($field,$id){return $GLOBALS['fixture_users'][$id]??false;}
function user_can($user,$cap){return $user instanceof FixtureUser && $cap==='manage_options' && $user->roles===array('administrator');}
function current_user_can($cap){return user_can(get_user_by('id',get_current_user_id()),$cap);}
function get_current_user_id(){return $GLOBALS['actor'];}
function is_user_logged_in(){return get_current_user_id()!==0;}
function get_users($args){return array_values($GLOBALS['fixture_users']);}
function get_post($id){return $GLOBALS['posts'][$id]??null;}
function get_post_meta($id,$key,$single){$found=array_key_exists($key,$GLOBALS['meta'][$id]??array());$value=$GLOBALS['meta'][$id][$key]??'';return $single?$value:($found?array($value):array());}
function get_posts($args){$ids=array();foreach($GLOBALS['posts'] as $id=>$p){if($p->post_type!==$args['post_type']||$p->post_status!==$args['post_status'])continue;if(isset($args['meta_key'])&&get_post_meta($id,$args['meta_key'],true)!==$args['meta_value'])continue;$ids[]=$id;}return $ids;}
function wp_insert_post($post,$unused){$id=count($GLOBALS['posts'])+1;$GLOBALS['posts'][$id]=(object)array('post_type'=>$post['post_type'],'post_status'=>$post['post_status'],'post_password'=>'','post_title'=>$post['post_title'],'post_content'=>$post['post_content']);$GLOBALS['meta'][$id]=$post['meta_input'];return $id;}
function wp_delete_post($id,$force){unset($GLOBALS['posts'][$id],$GLOBALS['meta'][$id]);}
function is_wp_error($value){return false;}
function get_transient($key){return $GLOBALS['transients'][$key]??false;}
function set_transient($key,$value,$ttl){$GLOBALS['transients'][$key]=$value;return true;}
function delete_transient($key){unset($GLOBALS['transients'][$key]);return true;}
function add_option($key,$value,$deprecated,$autoload){if(isset($GLOBALS['options'][$key]))return false;$GLOBALS['options'][$key]=$value;return true;}
function delete_option($key){unset($GLOBALS['options'][$key]);return true;}
function wp_unslash($value){return $value;}
function wp_die($message,$title,$args){throw new MailTaskDenied($message);}
function check_admin_referer($action){if(($_POST['_wpnonce']??null)!==$action)wp_die('nonce','',array());}
function wp_nonce_field($action){echo '<input type="hidden" name="_wpnonce" value="'.$action.'">';}
function admin_url($path){return 'https://example.test/wp-admin/'.$path;}
function esc_url($value){return htmlspecialchars($value,ENT_QUOTES);}
function esc_attr($value){return htmlspecialchars($value,ENT_QUOTES);}
function esc_html($value){return htmlspecialchars($value,ENT_QUOTES);}
function current_datetime(){return new DateTimeImmutable('2026-11-30');}
function add_query_arg($key,$value,$url){return $url.(strpos($url,'?')===false?'?':'&').rawurlencode($key).'='.rawurlencode($value);}
function wp_safe_redirect($location,$status){throw new MailTaskRedirect($location);}
require_once dirname(__DIR__).'/includes/mail-tasks.php';
function assert_mail_task($condition,$label){if(!$condition)throw new RuntimeException('FAIL: '.$label);echo 'PASS: '.$label.PHP_EOL;}
function selection_form($folder,$uid,$validity,$address){ob_start();SparkSprint_Mail_Tasks::create_form($folder,$uid,$validity,$address);return ob_get_clean();}
function token_from($form){preg_match('/name="selection" value="([a-f0-9]{32})"/',$form,$m);return $m[1]??'';}
function create_task($token,$assignee,$due='2026-12-01',$nonce=null){$_SERVER['REQUEST_METHOD']='POST';$_POST=array('selection'=>$token,'assignee'=>(string)$assignee,'due'=>$due,'_wpnonce'=>$nonce??'ss_mail_task_create_'.$token);try{SparkSprint_Mail_Tasks::create();}catch(MailTaskDenied $e){return 'denied';}catch(MailTaskRedirect $e){parse_str(parse_url($e->getMessage(),PHP_URL_QUERY),$q);return $q['ss_mail_task_result']??'unexpected';}return 'unexpected';}
$owner=hash('sha256','owner@example.test');$staff=hash('sha256','staff@example.test');
$source=SparkSprint_Mail_Tasks::source('inbox',42,17000001,$owner);
assert_mail_task($source===array('mailbox_hash'=>$owner,'folder'=>'inbox','uid'=>'42','uidvalidity'=>'17000001'),'Bound mailbox and UID namespace');
assert_mail_task(SparkSprint_Mail_Tasks::source('inbox',1,0,$owner)===null,'Missing UIDVALIDITY rejected');
assert_mail_task(SparkSprint_Mail_Tasks::source('sent','4294967296',1,$owner)===null,'Invalid IMAP UID rejected');
assert_mail_task(SparkSprint_Mail_Tasks::source('../inbox',1,1,$owner)===null,'Unrecognized folder rejected');
assert_mail_task(SparkSprint_Mail_Tasks::fingerprint($source)!==SparkSprint_Mail_Tasks::fingerprint(SparkSprint_Mail_Tasks::source('inbox',42,17000002,$owner)),'UIDVALIDITY rotation changes identity');
assert_mail_task(SparkSprint_Mail_Tasks::fingerprint($source)!==SparkSprint_Mail_Tasks::fingerprint(SparkSprint_Mail_Tasks::source('inbox',42,17000001,$staff)),'Mailbox change changes identity');
assert_mail_task(SparkSprint_Mail_Tasks::fingerprint(array_merge($source,array('body'=>'must not persist')))==='','Unexpected copied message content rejected');
$form=selection_form('inbox',42,17000001,'owner@example.test');$token=token_from($form);
assert_mail_task($token!==''&&strpos($form,'owner@example.test')===false,'Admin form exposes only private selection token');
assert_mail_task(create_task($token,2,'2026-02-30')==='denied','Invalid due date denied');
assert_mail_task(create_task($token,2,'2026-12-01','bad')==='denied','Invalid nonce rejected');
assert_mail_task(create_task($token,4)==='denied','Customer assignment rejected');
assert_mail_task(create_task($token,2)==='created','Admin creates assigned task in existing Workflow store');
assert_mail_task(count($GLOBALS['posts'])===1&&$GLOBALS['posts'][1]->post_content===''&&$GLOBALS['meta'][1]['_ss_workflow_notes']==='','Only reference metadata stored');
assert_mail_task(SparkSprint_Mail_Tasks::record(1,1)['source']['uid']==='42','Admin oversight sees source reference');
assert_mail_task(SparkSprint_Mail_Tasks::record(1,2)['source']===null,'Assigned staff without owner mailbox permission cannot see source');
assert_mail_task(SparkSprint_Mail_Tasks::record(1,3)===null&&SparkSprint_Mail_Tasks::record(1,4)===null,'Other staff and customer cannot see task');
assert_mail_task(create_task($token,2)==='denied'&&token_from(selection_form('inbox',42,17000001,'owner@example.test'))==='','Consumed selection and duplicate message denied');
$GLOBALS['actor']=2;
assert_mail_task(token_from(selection_form('inbox',42,17000001,'owner@example.test'))==='','Staff cannot issue token for owner mailbox');
$token=token_from(selection_form('sent',43,17000002,'staff@example.test'));
assert_mail_task($token!=='','Authorized staff can select their own mailbox message');
$GLOBALS['actor']=3;assert_mail_task(create_task($token,3)==='denied','Selection is scoped to current user');$GLOBALS['actor']=2;
assert_mail_task(create_task($token,3)==='denied','Staff cannot assign another user');
$GLOBALS['staff_access']=false;assert_mail_task(create_task($token,2)==='denied','Revoked mailbox permission rejects held selection');$GLOBALS['staff_access']=true;
assert_mail_task(create_task($token,2)==='created','Authorized staff can create their own follow-up');
assert_mail_task(SparkSprint_Mail_Tasks::record(2,2)['source']['folder']==='sent','Authorized assignee sees only its own message reference');
assert_mail_task(SparkSprint_Mail_Tasks::can_transition('in_progress','done',false)&&!SparkSprint_Mail_Tasks::can_transition('done','open',false)&&!SparkSprint_Mail_Tasks::can_transition('open','cancelled',false)&&SparkSprint_Mail_Tasks::can_transition('done','open',true),'Only administrators reopen or cancel tasks');
$GLOBALS['staff_access']=false;assert_mail_task(SparkSprint_Mail_Tasks::record(2,2)['source']===null,'Revoked mailbox access hides historical source');
$GLOBALS['meta'][2][SparkSprint_Mail_Tasks::DIGEST]=str_repeat('a',64);assert_mail_task(SparkSprint_Mail_Tasks::record(2,2)===null,'Corrupt source reference fails closed');
$GLOBALS['actor']=4;assert_mail_task(token_from(selection_form('inbox',1,1,'staff@example.test'))==='','Customer cannot create task');
echo 'Mail task synthetic fixtures complete; no network or sending.' . PHP_EOL;
