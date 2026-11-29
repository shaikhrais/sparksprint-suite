<?php
defined('ABSPATH') || exit;
if(PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||SPARKSPRINT_SYNTHETIC_CI!==true||wp_get_environment_type()!=='local'||!current_user_can('manage_options'))throw new RuntimeException('Disposable local administrator fixture required.');
$in=array('provider'=>'facebook','status'=>'manual_verified','asset_id'=>'Page Test 123','scope'=>'content','confirmed'=>'1');
$base=SparkSprint_Integrations::normalize($in);
$checks=array(
 class_exists('SparkSprint_Integrations'),count(SparkSprint_Integrations::providers())===21,
 SparkSprint_Integrations::normalize(array_replace($in,array('provider'=>'bing_webmaster','asset_id'=>'example.com','scope'=>'read_only')))['status']==='manual_verified',
 SparkSprint_Integrations::target('0')===0,
 SparkSprint_Integrations::target('-1')===false,
 SparkSprint_Integrations::target('99999999999')===false,
 $base['status']==='manual_verified' && $base['manually_verified'],
 SparkSprint_Integrations::normalize(array_replace($in,array('confirmed'=>'0')))===false,
 SparkSprint_Integrations::normalize(array_replace($in,array('asset_id'=>'https://example.invalid')))===false,
 SparkSprint_Integrations::normalize(array_replace($in,array('scope'=>'not_allowed')))===false,
 SparkSprint_Integrations::normalize(array_replace($in,array('provider'=>'x','asset_id'=>'Synthetic X profile')))['provider']==='x',
 SparkSprint_Integrations::normalize(array_replace($in,array('provider'=>'threads','asset_id'=>'Synthetic Threads profile')))['provider']==='threads',
 SparkSprint_Integrations::normalize(array_replace($in,array('provider'=>'threads','confirmed'=>'0')))===false,
 SparkSprint_Integrations::normalize(array_replace($in,array('provider'=>'fake')))===false,
 SparkSprint_Integrations::normalize(array_replace($in,array('status'=>'revoked')))['asset_id']==='',
 SparkSprint_Integrations::state_label(array('status'=>'manual_verified','checked_utc'=>'2020-01-01'))==='Needs reverification (older than 30 days)',
 SparkSprint_Integrations::state_label($base)==='Access manually verified',
);
foreach($checks as $i=>$ok)if(!$ok)throw new RuntimeException('Integrations assertion '.($i+1).' failed');
$customer=wp_insert_post(array('post_type'=>'ss_customer_business','post_status'=>'private','post_title'=>'Synthetic integration customer'),true);
if(is_wp_error($customer)||SparkSprint_Integrations::target((string)$customer)!==$customer)throw new RuntimeException('Customer target validation failed');
update_post_meta($customer,SparkSprint_Integrations::META,array('facebook'=>$base));
if(SparkSprint_Integrations::records(0)!==array()||SparkSprint_Integrations::records($customer)['facebook']['asset_id']!=='Page Test 123')throw new RuntimeException('Agency/customer separation failed');
wp_delete_post($customer,true);
ob_start();SparkSprint_Integrations::screen();$html=ob_get_clean();
if(strpos($html,'Agency accounts')===false||strpos($html,'Meta Lead Forms')===false||strpos($html,'YouTube Studio')===false||strpos($html,'Bing Webmaster Tools')===false||strpos($html,'No credentials, OAuth tokens')===false)throw new RuntimeException('Integration manager rendering failed');
echo count($checks)." integration assertions passed.\n";

(function(){
    $assert=static function($ok,$label){if(!$ok)throw new RuntimeException('Client integration evidence: '.$label);echo "PASS: ".$label."\n";};
    $admin=(int)get_current_user_id();$users=[];$posts=[];require_once ABSPATH.'wp-admin/includes/user.php';
    SparkSprint_Customers::register_post_type();
    if(!get_role('sparksprint_customer'))add_role('sparksprint_customer','SparkSprint Customer',['read'=>true]);
    // Exercise the real native admin-post handler; intercept only terminal transport.
    $invoke=static function($target,$in,$valid=true){
        $previous=[$_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']??'GET'];$terminal=null;
        $redirect=static function($location)use(&$terminal){$terminal='redirect';throw new UnexpectedValueException('ss-integration-terminal');};
        $die=static function()use(&$terminal){return static function($msg,$title='',$args=[])use(&$terminal){$terminal='die';throw new UnexpectedValueException('ss-integration-terminal');};};
        add_filter('wp_redirect',$redirect,PHP_INT_MAX);add_filter('wp_die_handler',$die,PHP_INT_MAX);
        $_SERVER['REQUEST_METHOD']='POST';$_POST=wp_slash(['action'=>'ss_integration_save','target'=>(string)$target,'connection'=>$in,'_wpnonce'=>$valid?wp_create_nonce('ss_integration_save'):'invalid']);$_REQUEST=$_POST;
        try{do_action('admin_post_ss_integration_save');}
        catch(UnexpectedValueException $e){if($e->getMessage()!=='ss-integration-terminal'||$terminal===null)throw $e;}
        finally{remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);[$_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']]=$previous;}
        if($terminal===null)throw new RuntimeException('No terminal response');return $terminal;
    };
    try{
        for($i=0;$i<2;$i++){
            $login='ss-evidence-'.wp_generate_uuid4();$uid=wp_insert_user(['user_login'=>$login,'user_email'=>$login.'@example.invalid','user_pass'=>wp_generate_password(),'role'=>'sparksprint_customer']);
            $assert(!is_wp_error($uid)&&$uid,'Create synthetic dedicated customer');$users[]=(int)$uid;
            $bid=wp_insert_post(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Fictional integrations business'],true);
            $assert(!is_wp_error($bid)&&$bid,'Create synthetic mapped business');$posts[]=(int)$bid;
            add_post_meta($bid,SparkSprint_Customers::USER_META,(string)$uid,true);add_post_meta($bid,SparkSprint_Customers::STATUS_META,'active',true);
        }
        $a=$posts[0];$b=$posts[1];
        $legacy=SparkSprint_Integrations::normalize(['provider'=>'facebook','status'=>'manual_verified','asset_id'=>'Fictional Legacy Label','scope'=>'content','confirmed'=>'1']);
        add_post_meta($a,SparkSprint_Integrations::META,['facebook'=>$legacy],true);
        $assert(SparkSprint_Integrations::client_readiness($a,'facebook','content')===null,'Legacy manual status never auto-promotes to exact client readiness');
        $record=['provider'=>'facebook','status'=>'manual_verified','asset_id'=>'FictionalPage123','scope'=>'content','confirmed'=>'1',
            'mapped_confirmed'=>'1','owner_confirmed'=>'1','evidence_ref'=>'Fictional internal record A','expires_on'=>gmdate('Y-m-d'),'revision'=>'0'];
        $assert($invoke($a,$record,false)==='die','Native client evidence nonce required');
        foreach([
            ['owner_confirmed'=>'0'],['mapped_confirmed'=>'0'],['confirmed'=>'0'],['asset_id'=>'Friendly account label'],['asset_id'=>'ya29.invalid'],
            ['evidence_ref'=>''],['evidence_ref'=>'https://example.invalid'],['evidence_ref'=>'access token'],
            ['scope'=>'ads_management'],['expires_on'=>'2020-01-01'],['expires_on'=>gmdate('Y-m-d',time()+31*86400)]
        ] as $bad)$assert($invoke($a,array_replace($record,$bad))==='die','Invalid exact evidence rejected');
        $assert(SparkSprint_Integrations::records($a)['facebook']===$legacy,'Rejected saves preserve original legacy row');
        $assert($invoke($a,$record)==='redirect','Real admin-post saves exact current client evidence');
        $row=SparkSprint_Integrations::records($a)['facebook'];
        $assert($row['legacy_snapshot']===$legacy&&$row['revision']===1&&count($row['history'])===1,'Legacy row retained and immutable revision captured');
        $ready=SparkSprint_Integrations::client_readiness($a,'facebook','content');
        $assert($ready&&$ready['asset_id']==='FictionalPage123'&&$ready['owner_id']===$users[0]&&$ready['evidence_ref']==='Fictional internal record A','Exact current provider/account/scope and owner evidence available to administrator');
        $assert(SparkSprint_Integrations::client_readiness($a,'facebook','read_only')===null,'Different scope not inferred from content permission');
        $assert(!SparkSprint_Integration_Evidence::ready($ready,time()+86400),'Explicit expiry prevents readiness after verified UTC date');
        $assert($invoke($a,$record)==='die','Stale revision cannot overwrite current evidence');
        $second=array_replace($record,['asset_id'=>'OtherFictionalPage456','evidence_ref'=>'Fictional internal record B']);
        $assert($invoke($b,$second)==='redirect','Second mapped business has separate account evidence');
        wp_set_current_user($users[0]);
        $own=SparkSprint_Integrations::client_readiness($a,'facebook','content');
        $assert($own&&$own['asset_id']==='FictionalPage123'&&!isset($own['evidence_ref'],$own['actor']),'Customer-safe readiness omits internal evidence and actor');
        $assert(SparkSprint_Integrations::client_readiness($b,'facebook','content')===null,'Other business evidence cannot be read');
        $assert($invoke($a,array_replace($record,['revision'=>'1']))==='die','Customer cannot modify integration evidence');
        ob_start();SparkSprint_Integration_Evidence::portal('customer');$html=ob_get_clean();
        $assert(strpos($html,'FictionalPage123')!==false&&strpos($html,'OtherFictionalPage456')===false&&strpos($html,'Fictional internal record A')===false,'Actual private portal displays only own safe account fields');
        wp_set_current_user($admin);
        ob_start();SparkSprint_Integration_Evidence::portal('customer');$preview=ob_get_clean();$assert($preview==='','Admin preview does not impersonate customer');
        $revoke=array_replace($record,['revision'=>'1','status'=>'revoked','evidence_ref'=>'Fictional revoke record']);
        $assert($invoke($a,$revoke)==='redirect','Administrator records revocation explicitly');
        $row=SparkSprint_Integrations::records($a)['facebook'];
        $assert($row['revision']===2&&$row['asset_id']===''&&$row['history'][0]['asset_id']==='FictionalPage123'&&SparkSprint_Integrations::client_readiness($a,'facebook','content')===null,'Revocation removes readiness but preserves account evidence history');
        // New owner does not inherit previous owner evidence; neither owner can read it.
        delete_post_meta($b,SparkSprint_Customers::USER_META);update_post_meta($a,SparkSprint_Customers::USER_META,(string)$users[1]);
        $assert(SparkSprint_Integrations::state_label($row)==='Needs review (customer owner changed)','Administrative owner-change status is explicit');
        $assert($invoke($a,array_replace($record,['revision'=>'2']))==='die','Existing evidence cannot silently rebind to new account owner');
        wp_set_current_user($users[1]);$assert(SparkSprint_Integration_Evidence::read_client($a,'facebook')===null,'New owner cannot view historical account evidence');
        wp_set_current_user($users[0]);$assert(SparkSprint_Integration_Evidence::read_client($a,'facebook')===null,'Original owner loses access after reassignment');
        wp_set_current_user(0);$assert(SparkSprint_Integration_Evidence::read_client($a,'facebook')===null,'Guest cannot view connection evidence');
    }finally{
        wp_set_current_user($admin);
        foreach($posts as $post)wp_delete_post($post,true);
        foreach($users as $u)wp_delete_user($u);
    }
})();
