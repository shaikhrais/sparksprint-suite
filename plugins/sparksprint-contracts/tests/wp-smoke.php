<?php
if(PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||!SPARKSPRINT_SYNTHETIC_CI||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable CI only.');
(function(){
  $assert=static function($ok,$label){if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS: $label\n";};
  $admin=get_current_user_id();
  \SparkSprint\Contracts\Plugin::register();
  $type=get_post_type_object('ss_contract_record');
  $assert($type&&!$type->public&&!$type->show_in_rest&&$type->cap->read_post==='manage_options','Private contract record');
  $invoke=static function(array $f,bool $nonce=true){
    $saved=[$_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']??'GET'];$result=null;
    $redirect=static function($location)use(&$result){$result='redirect';throw new UnexpectedValueException('terminal');};
    $die=static function()use(&$result){return static function()use(&$result){$result='die';throw new UnexpectedValueException('terminal');};};
    add_filter('wp_redirect',$redirect,PHP_INT_MAX);add_filter('wp_die_handler',$die,PHP_INT_MAX);
    $_SERVER['REQUEST_METHOD']='POST';$_POST=wp_slash($f+['_wpnonce'=>$nonce?wp_create_nonce('ss_contract_'.($f['contract']??'0')):'invalid']);$_REQUEST=$_POST;
    try{do_action('admin_post_ss_contract_action');}catch(UnexpectedValueException $e){if($e->getMessage()!=='terminal')throw $e;}
    finally{remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);[$_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']]=$saved;}
    return $result;
  };
  $suffix=substr(str_replace('-','',wp_generate_uuid4()),0,12);
  $users=[];$posts=[];
  require_once ABSPATH.'wp-admin/includes/user.php';
  try{
    foreach(['one','two'] as $x){
      $u=wp_insert_user(['user_login'=>'contract-'.$x.'-'.$suffix,'user_pass'=>wp_generate_password(),'user_email'=>'contract-'.$x.'-'.$suffix.'@example.invalid','role'=>'sparksprint_customer']);
      $assert(!is_wp_error($u)&&$u,'Synthetic mapped customer created');$users[]=(int)$u;
      $p=wp_insert_post(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Fixture '.$x],true);
      $assert(!is_wp_error($p)&&$p,'Synthetic business created');$posts[]=(int)$p;
      add_post_meta($p,SparkSprint_Customers::USER_META,(string)$u,true);
      add_post_meta($p,SparkSprint_Customers::STATUS_META,'active',true);
    }
    $f=['operation'=>'create','contract'=>'0','business'=>(string)$posts[0],'template'=>'website-agreement','title'=>'Synthetic exact agreement','body'=>'Fictional completed B2B scope, no real obligation.'];
    $assert($invoke($f,false)==='die','Invalid nonce denied');
    $assert($invoke($f)==='redirect','Draft saved through actual owner action');
    $ids=get_posts(['post_type'=>'ss_contract_record','post_status'=>'private','numberposts'=>1,'fields'=>'ids','orderby'=>'ID','order'=>'DESC']);$id=(int)$ids[0];$posts[]=$id;
    $r=get_post_meta($id,'_ss_contract_record',true);$d=$r['digest'];$document=$r['document'];
    $assert($r['state']==='draft'&&count($document['legal_references'])===9,'Immutable legal reference snapshot');
    $base=['contract'=>(string)$id,'digest'=>$d];
    $assert($invoke($base+['operation'=>'issue','days'=>'14','confirm'=>'1'])==='redirect','Owner issues exact document');
    $sign=$base+['operation'=>'sign','name'=>'Fictional Client','confirm'=>'1','authority'=>'1','econsent'=>'1'];
    wp_set_current_user($users[1]);$assert($invoke($sign)==='die','Other customer cannot sign');
    wp_set_current_user($users[0]);$assert($invoke(array_replace($sign,['digest'=>str_repeat('0',64)]))==='die','Mismatch denied');
    $assert($invoke($sign)==='redirect','Mapped customer personally signs');
    $assert($invoke($sign)==='die','Duplicate signature rejected');
    wp_set_current_user($admin);$assert($invoke($base+['operation'=>'counter','name'=>'Fictional Owner','confirm'=>'1','authority'=>'1','econsent'=>'1'])==='redirect','Owner separately countersigns');
    $r=get_post_meta($id,'_ss_contract_record',true);
    $assert($r['state']==='executed'&&$r['document']===$document&&$r['digest']===$d&&count($r['events'])===4,'Original text and two signatures retained');
    $assert($invoke($base+['operation'=>'revoke'])==='die','Executed agreement cannot be revoked as unsigned');
  }finally{wp_set_current_user($admin);foreach(array_reverse($posts)as $p)wp_delete_post($p,true);foreach($users as $u)wp_delete_user($u);}
})();
