<?php
/** Include from support wp-smoke.php after plugin bootstrap; no live execution. */
if(!defined('ABSPATH')){
    if(PHP_SAPI==='cli')echo "SKIP: manual inbox receipt runtime requires isolated WordPress fixture.\n";
    return;
}
if(PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||SPARKSPRINT_SYNTHETIC_CI!==true
    ||wp_get_environment_type()!=='local'||!current_user_can('manage_options'))
    throw new RuntimeException('Disposable local administrator fixture required.');
(function(){
    $check=static function($ok,$label){if(!$ok)throw new RuntimeException('Manual inbox evidence: '.$label);echo "PASS: ".$label."\n";};
    $admin=(int)get_current_user_id();$users=[];$posts=[];$tickets=[];$indices=[];require_once ABSPATH.'wp-admin/includes/user.php';
    SparkSprint_Customers::register_post_type();SparkSprint_Support::register_tickets();
    if(!get_role('sparksprint_customer'))add_role('sparksprint_customer','SparkSprint Customer',['read'=>true]);
    $invoke=static function($ticket,$version,$revision,$input,$confirm=true,$valid=true){
        $action=SparkSprint_Support_Inbox_Receipts::ACTION;
        $previous=[$_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']??'GET'];$terminal=null;
        $redirect=static function($where)use(&$terminal){$terminal='redirect';throw new UnexpectedValueException('ss-receipt-terminal');};
        $die=static function()use(&$terminal){return static function($msg,$title='',$args=[])use(&$terminal){$terminal='die';throw new UnexpectedValueException('ss-receipt-terminal');};};
        add_filter('wp_redirect',$redirect,PHP_INT_MAX);add_filter('wp_die_handler',$die,PHP_INT_MAX);
        $_SERVER['REQUEST_METHOD']='POST';
        $_POST=wp_slash(array_merge($input,['action'=>$action,'ticket'=>(string)$ticket,'ticket_version'=>(string)$version,'receipt_revision'=>(string)$revision,
            'confirm'=>$confirm?'1':'','receipt_nonce'=>$valid?wp_create_nonce($action.'_'.$ticket.'_'.$version.'_'.$revision):'invalid']));
        $_REQUEST=$_POST;
        try{do_action('admin_post_'.$action);}
        catch(UnexpectedValueException $e){if($e->getMessage()!=='ss-receipt-terminal'||$terminal===null)throw $e;}
        finally{remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);[$_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']]=$previous;}
        if($terminal===null)throw new RuntimeException('Receipt callback did not reach terminal response');return $terminal;
    };
    try{
        for($i=0;$i<2;$i++){
            $login='ss-inbox-'.wp_generate_uuid4();$uid=wp_insert_user(['user_login'=>$login,'user_email'=>$login.'@example.invalid','user_pass'=>wp_generate_password(),'role'=>'sparksprint_customer']);
            $check(!is_wp_error($uid)&&$uid,'Synthetic dedicated customer');$users[]=(int)$uid;
            $bid=wp_insert_post(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Fictional inbox business'],true);
            $check(!is_wp_error($bid)&&$bid,'Synthetic mapped business');$posts[]=(int)$bid;
            add_post_meta($bid,SparkSprint_Customers::USER_META,(string)$uid,true);add_post_meta($bid,SparkSprint_Customers::STATUS_META,'active',true);
        }
        wp_set_current_user($users[0]);
        $a=SparkSprint_Support_Conversations::create('Fictional existing ticket A','Fictional existing customer conversation','normal');
        $b=SparkSprint_Support_Conversations::create('Fictional existing ticket B','Fictional second customer conversation','normal');
        $check($a&&$b,'Existing same-owner support tickets created');$tickets[]=$a;$tickets[]=$b;
        wp_set_current_user($users[1]);
        $c=SparkSprint_Support_Conversations::create('Fictional existing other owner ticket','Fictional other customer conversation','normal');
        $check($c>0,'Existing separate customer ticket');$tickets[]=$c;
        wp_set_current_user($admin);
        $before=SparkSprint_Support_Conversations::read($a);
        $suffix=substr(str_replace('-','',wp_generate_uuid4()),0,20);
        $input=['channel'=>'social_message','provider'=>'facebook','account_ref'=>'fictional-page-'.$suffix,
            'receipt_ref'=>'fictional-receipt-'.$suffix,'received_utc'=>gmdate('Y-m-d\TH:i',time()-60),'evidence_ref'=>'fictional-evidence-'.$suffix];
        $norm=SparkSprint_Support_Inbox_Receipts::normalize($input);
        $check($norm!==null,'Actual UTC receipt metadata normalized');
        $indices[]=SparkSprint_Support_Inbox_Receipts::INDEX_PREFIX.SparkSprint_Support_Inbox_Receipts::dedupe_key($norm);
        foreach([
            ['provider'=>'gmail'],['channel'=>'phone'],['account_ref'=>'person@example.invalid'],['receipt_ref'=>'https://example.invalid'],
            ['evidence_ref'=>'Bearer-credential'],['received_utc'=>'2027-02-30T12:00'],['received_utc'=>gmdate('Y-m-d\TH:i',time()+86400)]
        ] as $bad)$check(SparkSprint_Support_Inbox_Receipts::normalize(array_replace($input,$bad))===null,'Invalid provider/reference/date rejected');
        $check(SparkSprint_Support_Inbox_Receipts::normalize(array_merge($input,['message'=>'Fictional raw body']))===null,'Unexpected raw message field rejected');
        $check($invoke($a,1,0,$input,true,false)==='die','Native nonce required');
        $check($invoke($a,1,0,$input,false)==='die','Explicit exact-ticket receipt attestation required');
        $check($invoke($a,1,0,$input)==='redirect','Native administrator records actual metadata on existing ticket');
        $view=SparkSprint_Support_Inbox_Receipts::read($a);
        $check($view&&$view['receipt_revision']===1&&$view['receipts'][0]['owner']===$users[0]&&$view['receipts'][0]['business']===$posts[0],'Exact existing ticket and owner association retained');
        $check($view['receipts'][0]['provider']==='facebook'&&$view['receipts'][0]['received_utc']===$norm['received_utc']&&!isset($view['receipts'][0]['message']),'Exact provider and received timestamp only, no copied message');
        $check(SparkSprint_Support_Conversations::read($a)===$before,'Canonical conversation, status, version and response evidence untouched');
        $check($invoke($a,1,0,$input)==='die','Stale receipt revision refused');
        $check($invoke($a,1,1,$input)==='die','Duplicate provider receipt on same ticket refused');
        $check($invoke($b,1,0,array_replace($input,['channel'=>'social_comment']))==='die','Same account and receipt cannot replay across channel/ticket');
        $check($invoke($c,1,0,$input)==='die','Same exact provider receipt cannot replay against another owner ticket');
        $separate=array_replace($input,['account_ref'=>'fictional-other-page-'.$suffix]);
        $indices[]=SparkSprint_Support_Inbox_Receipts::INDEX_PREFIX.SparkSprint_Support_Inbox_Receipts::dedupe_key(SparkSprint_Support_Inbox_Receipts::normalize($separate));
        $check($invoke($c,1,0,$separate)==='redirect','Different exact provider account has separate receipt namespace');
        wp_set_current_user($users[0]);
        $check(SparkSprint_Support_Inbox_Receipts::read($a)===null&&$invoke($a,1,1,$input)==='die','Even mapped customer has no internal receipt access or write permission');
        $check(SparkSprint_Support_Conversations::read($a)===$before,'Customer conversation API does not expose internal receipt metadata');
        $check(SparkSprint_Support_Conversations::reply($a,1,'Fictional own customer follow-up'),'Existing conversation advances independently');
        wp_set_current_user($admin);
        $next=array_replace($input,['receipt_ref'=>'fictional-next-'.$suffix]);
        $indices[]=SparkSprint_Support_Inbox_Receipts::INDEX_PREFIX.SparkSprint_Support_Inbox_Receipts::dedupe_key(SparkSprint_Support_Inbox_Receipts::normalize($next));
        $check($invoke($a,1,1,$next)==='die','Stale canonical ticket version refused');
        $check($invoke($a,2,1,$next)==='redirect','Latest ticket version and receipt revision accept distinct evidence');
        $view=SparkSprint_Support_Inbox_Receipts::read($a);
        $check($view['receipt_revision']===2&&$view['receipts'][0]['receipt_ref']===$input['receipt_ref']&&$view['receipts'][1]['ticket_version']===2,'Immutable receipt history retained');
        $_GET['ticket']=(string)$a;ob_start();SparkSprint_Support_Inbox_Receipts::page();$html=ob_get_clean();unset($_GET['ticket']);
        $check(strpos($html,$input['receipt_ref'])!==false&&strpos($html,'does not connect any inbox')!==false,'Real administrator page renders exact metadata and honest manual-only disclosure');
        delete_post_meta($posts[1],SparkSprint_Customers::USER_META);update_post_meta($posts[0],SparkSprint_Customers::USER_META,(string)$users[1]);
        $check(!SparkSprint_Support_Inbox_Receipts::read($a)['mapping_current'],'Reassignment retains history but invalidates current owner association');
        $check($invoke($a,2,2,array_replace($next,['receipt_ref'=>'fictional-after-reassignment-'.$suffix]))==='die','Historical receipt cannot be appended under changed owner');
        wp_set_current_user($users[1]);$check(SparkSprint_Support_Inbox_Receipts::read($a)===null,'New owner cannot inspect historical internal receipts');
        wp_set_current_user(0);$check(SparkSprint_Support_Inbox_Receipts::read($a)===null,'Guest cannot inspect receipts');
    }finally{
        wp_set_current_user($admin);unset($_GET['ticket']);
        foreach($tickets as $id)wp_delete_post($id,true);
        foreach($posts as $id)wp_delete_post($id,true);
        foreach($users as $id)wp_delete_user($id);
        // Cleanup only the synthetic fixture dedupe markers.
        foreach($indices as $k)delete_option($k);
    }
})();
