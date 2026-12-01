<?php
// Included by wp-smoke.php only in disposable WordPress; standalone CI wildcard safely skips.
if (!defined('ABSPATH')) {echo "SKIP: preference ledger needs disposable WordPress.\n";return;}
if (PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||SPARKSPRINT_SYNTHETIC_CI!==true||wp_get_environment_type()!=='local')
    throw new RuntimeException('Disposable local WordPress required for preference smoke.');
(static function(){
    global $wpdb;
    $assert=static function($ok,$label){if(!$ok)throw new RuntimeException('FAIL: '.$label);echo 'PASS: '.$label."\n";};
    if(!class_exists('SparkSprint_Leads')||!class_exists('SparkSprint_Notifications')||!class_exists('SparkSprint_Email_Preferences_Store')||!class_exists('SparkSprint_Email_Preferences_Admin'))
        throw new RuntimeException('Preference, CRM and notification modules must be active.');
    $admin=get_current_user_id();$old_post=$_POST;$old_req=$_REQUEST;$old_get=$_GET;$old_method=$_SERVER['REQUEST_METHOD']??null;
    $leads=array();$posts=array();
    $token=wp_generate_uuid4();
    $create=static function($suffix,$marketing)use($token,$wpdb,&$leads,$assert){
        $mail='synthetic-preference-'.$token.'-'.$suffix.'@example.test';
        $result=SparkSprint_Leads::create(array('business'=>'Synthetic preference fixture','email'=>$mail,'service'=>'Website audit','reply_consent'=>'1','marketing_consent'=>$marketing?'1':'0'),true);
        $assert($result==='created','Synthetic preference CRM fixture created');
        $id=(int)$wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE email_key=%s',SparkSprint_Leads::table(),hash('sha256',$mail)));
        if($id)$leads[]=$id;
        $assert($id>0,'Disposable CRM fixture has known internal ID');
        return $id;
    };
    $redirect=static function($location){throw new LogicException('SS_PREF_REDIRECT:'.$location);};
    $die=static function(){return static function(){throw new RuntimeException('SS_PREF_DENIED');};};
    $submit=static function($payload,$wrong_nonce=false)use($redirect,$die){
        $name=SparkSprint_Email_Preferences_Admin::ACTION;
        $nonce=$name.'_'.$payload['lead_id'].'_'.$payload['purpose'].'_'.$payload['decision'];
        $_POST=wp_slash(array_merge($payload,array('_wpnonce'=>$wrong_nonce?'invalid':wp_create_nonce($nonce))));
        $_REQUEST=$_POST;$_SERVER['REQUEST_METHOD']='POST';
        add_filter('wp_redirect',$redirect,PHP_INT_MAX); add_filter('wp_die_handler',$die,PHP_INT_MAX);
        try{
            do_action('admin_post_'.$name);
            throw new RuntimeException('Preference handler failed to redirect or deny.');
        }catch(LogicException $e){
            $prefix='SS_PREF_REDIRECT:';
            if(strpos($e->getMessage(),$prefix)!==0)throw $e;
            parse_str((string)parse_url(substr($e->getMessage(),strlen($prefix)),PHP_URL_QUERY),$query);
            return $query['result']??'redirect';
        }catch(RuntimeException $e){
            if($e->getMessage()!=='SS_PREF_DENIED')throw $e;
            return 'denied';
        }finally{
            remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);
        }
    };
    $snapshot=static function($id,$purpose='marketing'){return SparkSprint_Email_Preferences_Store::read_snapshot($id,$purpose,SparkSprint_Leads::CONSENT_VERSION,time());};
    $eligible=static function($id,$purpose='marketing')use($snapshot){
        $state=$snapshot($id,$purpose);
        return !is_wp_error($state)&&SparkSprint_Email_Audience::eligible($state,$purpose,SparkSprint_Leads::CONSENT_VERSION,time());
    };
    try{
        $assert(current_user_can('manage_options'),'Administrator verified for preference smoke');
        $assert(SparkSprint_Email_Preferences_Store::install()===true,'Preference schema install/migrate succeeds');
        $assert(SparkSprint_Email_Preferences_Store::install()===true&&get_option(SparkSprint_Email_Preferences_Store::OPTION)===SparkSprint_Email_Preferences_Store::SCHEMA_VERSION,'Preference schema idempotent and option persisted');
        if(!post_type_exists(SparkSprint_Notifications::SUPPRESS))SparkSprint_Notifications::register();
        $id=$create('a',true);$no_marketing=$create('b',false);
        $assert(!$eligible($id),'Missing ledger evidence denies existing CRM lead');
        $assert(is_wp_error(SparkSprint_Email_Preferences_Store::verified_crm_evidence($no_marketing,'marketing',SparkSprint_Leads::CONSENT_VERSION,time())),'CRM opt-in absent: no marketing grant possible');
        $assert(is_wp_error(SparkSprint_Email_Preferences_Store::verified_crm_evidence($id,'marketing:audit',SparkSprint_Leads::CONSENT_VERSION,time())),'Topic-specific permission never inferred');
        $assert(is_wp_error(SparkSprint_Email_Preferences_Store::verified_crm_evidence($id,'marketing','stale-version',time())),'Wrong current evidence version refused');
        $evidence=SparkSprint_Email_Preferences_Store::verified_crm_evidence($id,'marketing',SparkSprint_Leads::CONSENT_VERSION,time());
        $assert(!is_wp_error($evidence)&&strlen($evidence['evidence_digest'])===64,'Exact existing CRM affirmative evidence exposed for review');
        $_GET=array('lead_id'=>(string)$id,'purpose'=>'marketing');
        ob_start();try{SparkSprint_Email_Preferences_Admin::screen();$html=ob_get_contents();}finally{ob_end_clean();}
        $assert(strpos($html,'Record verified evidence')!==false&&strpos($html,'synthetic-preference-'.$token)===false,'Actual preference screen offers evidence review without recipient address');
        $payload=array('lead_id'=>(string)$id,'purpose'=>'marketing','decision'=>'grant','evidence_digest'=>$evidence['evidence_digest'],'confirm'=>'1');
        $assert($submit($payload,true)==='denied','Invalid preference action nonce denied');
        $unconfirmed=$payload;$unconfirmed['confirm']='0';
        $assert($submit($unconfirmed)==='confirmation_required','Explicit change confirmation required');
        $bad=$payload;$bad['evidence_digest']=str_repeat('0',64);
        $assert($submit($bad)==='blocked','Unverified evidence digest denied');
        $assert($submit($payload)==='recorded'&&$eligible($id),'Explicit confirmed CRM proof persisted and preview eligible');
        $assert($submit($payload)==='already_recorded','Repeated evidence insert is idempotent');
        $assert(!$eligible($id,'inquiry_reply'),'Marketing evidence cannot authorize inquiry reply');
        $reply=SparkSprint_Email_Preferences_Store::verified_crm_evidence($id,'inquiry_reply',SparkSprint_Leads::CONSENT_VERSION,time());
        $assert(!is_wp_error($reply),'Separate CRM reply evidence available');
        $reply_payload=array_merge($payload,array('purpose'=>'inquiry_reply','evidence_digest'=>$reply['evidence_digest']));
        $assert($submit($reply_payload)==='recorded'&&$eligible($id,'inquiry_reply'),'Separate inquiry grant persisted');
        $post=wp_insert_post(array('post_type'=>SparkSprint_Notifications::SUPPRESS,'post_status'=>'private','post_title'=>'Synthetic preference '.$token,'meta_input'=>array('_ssn_reference'=>'lead-'.$id,'_ssn_channel'=>'email')),true);
        if(!is_wp_error($post)&&$post)$posts[]=$post;
        $assert(!is_wp_error($post)&&$post&&!$eligible($id),'Actual notification module suppression denies preview');
        wp_delete_post($post,true);$assert($eligible($id),'Removing disposable notification fixture restores previously valid evidence');
        $assert(unregister_post_type(SparkSprint_Notifications::SUPPRESS)===true&&!$eligible($id),'Unknown notification store registration fails closed');
        SparkSprint_Notifications::register();
        $assert($eligible($id),'Registered suppression store verified again');
        $withdraw=array('lead_id'=>(string)$id,'purpose'=>'marketing','decision'=>'revoke','confirm'=>'1','reason'=>'withdrawal');
        $assert($submit($withdraw)==='recorded'&&!$eligible($id)&&$eligible($id,'inquiry_reply'),'Marketing withdrawal persisted without falsely revoking inquiry evidence');
        $assert($submit($payload)==='already_recorded'&&!$eligible($id),'Old affirmative proof cannot undo withdrawal');
        $withdraw['purpose']='global';
        $assert($submit($withdraw)==='recorded'&&!$eligible($id,'inquiry_reply'),'Global opt-out persists and blocks inquiry also');
        $assert($submit($reply_payload)==='blocked','Global opt-out cannot be overridden by reviewing prior grant');
        $state=$snapshot($id,'inquiry_reply');
        $assert(!is_wp_error($state)&&$state['optout']===1,'Read-back verifies sticky global opt-out');
        wp_set_current_user(0);
        $assert($submit($withdraw)==='denied'&&is_wp_error($snapshot($id)),'Unauthenticated admin handler and internal read denied');
    }finally{
        wp_set_current_user($admin);$_POST=$old_post;$_REQUEST=$old_req;$_GET=$old_get;
        if($old_method===null)unset($_SERVER['REQUEST_METHOD']);else $_SERVER['REQUEST_METHOD']=$old_method;
        if(!post_type_exists(SparkSprint_Notifications::SUPPRESS))SparkSprint_Notifications::register();
        foreach($posts as $post)wp_delete_post($post,true);
        foreach($leads as $id){
            $wpdb->delete(SparkSprint_Email_Preferences_Store::table(),array('lead_id'=>$id));
            $wpdb->delete(SparkSprint_Leads::table(),array('id'=>$id));
        }
    }
})();
