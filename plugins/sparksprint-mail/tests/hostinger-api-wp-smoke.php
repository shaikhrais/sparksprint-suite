<?php
/** Real WP roles, options, admin-post and portal, disposable fake provider only. */
if(!defined('ABSPATH')){echo "SKIP: Hostinger API runtime requires disposable WordPress.\n";return;}
if(PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||SPARKSPRINT_SYNTHETIC_CI!==true||
    wp_get_environment_type()!=='local'||defined('SPARKSPRINT_MAIL_API_TOKENS')||defined('SPARKSPRINT_MAIL_ENABLE_API'))
    throw new RuntimeException('Disposable synthetic API configuration required.');
(function(){
    $assert='ss_smoke_mail_assert';$admin=get_current_user_id();
    $prefix='api.'.str_replace('-','',wp_generate_uuid4());$a=$prefix.'.a@sparksprint.ca';$b=$prefix.'.b@sparksprint.ca';$info='info@sparksprint.ca';
    define('SPARKSPRINT_MAIL_ENABLE_API',true);
    define('SPARKSPRINT_MAIL_API_TOKENS',[$a=>'synthetic-token-only-a-123',$b=>'synthetic-token-only-b-123',$info=>'synthetic-token-only-info-123']);
    $ids=[$a=>'ACFixtureA',$b=>'ACFixtureB',$info=>'ACFixtureInfo'];$requests=[];$modes=[];$users=[];
    $fixture=static function($response,$address,$path)use(&$requests,&$modes,$ids,$a,$b){
        $requests[]=[$address,$path];
        $mode=$modes[$address]??'ok';$resource=$ids[$address]??'';
        if($mode==='redirect')return ['status'=>302,'body'=>'{}'];
        if($mode==='oversize')return ['status'=>200,'body'=>str_repeat('x',SparkSprint_Hostinger_Mail_API::LIMIT+1)];
        if($path==='/me'){
            $mailboxes=[['resourceId'=>$mode==='changed'?'ACChanged':$resource,'address'=>$mode==='mismatch'?$b:$address]];
            if($mode==='broad')$mailboxes[]=['resourceId'=>'ACOther','address'=>'other@sparksprint.ca'];
            return ['status'=>200,'body'=>wp_json_encode(['data'=>['orderResourceId'=>'ORFixture','mailboxes'=>$mailboxes]])];
        }
        $base='/mailboxes/'.$resource.'/folders';
        if($path===$base.'?page=1&perPage=100')$payload=['data'=>[['path'=>'INBOX.Sent','specialUse'=>'\Sent']],'pagination'=>['totalPages'=>1]];
        elseif($path===$base.'/INBOX/messages?page=1&perPage=20&sort=-uid'||$path===$base.'/INBOX.Sent/messages?page=1&perPage=20&sort=-uid'||
            $path===$base.'/INBOX/messages/42'){
            $row=['uid'=>42,'path'=>strpos($path,'INBOX.Sent')!==false?'INBOX.Sent':'INBOX','date'=>'2026-11-30T10:00:00Z','subject'=>'Fixture message '.$address,
                'from'=>['address'=>'sender@example.invalid','name'=>'Fixture Sender'],'to'=>[['address'=>$address,'name'=>'']],
                'size'=>1024,'messageId'=>'<fictional-thread@example.invalid>','unseen'=>true];
            $payload=['data'=>strpos($path,'?')!==false?[$row]:$row,'pagination'=>['totalPages'=>1]];
        }elseif($path===$base.'/INBOX/messages/42/text')$payload=['data'=>['text'=>'Inert <img src="https://example.invalid/pixel"> plain message','html'=>'<script>unsafeHtml()</script>']];
        else return ['status'=>404,'body'=>'{}'];
        return ['status'=>200,'body'=>wp_json_encode($payload)];
    };
    add_filter('ss_hostinger_mail_api_fixture',$fixture,10,3);
    $original_post=$_POST;$original_request=$_REQUEST;$original_get=$_GET;$method=$_SERVER['REQUEST_METHOD']??'GET';
    try{
        $assert(SparkSprint_Mailboxes::normalize($info)===''&&SparkSprint_Hostinger_Mail_API::configured($info),'System sender reserved from staff assignment but eligible owner connection');
        ob_start();SparkSprint_Hostinger_Mail_API::owner_panel();$panel=ob_get_clean();
        $assert(!$requests&&strpos($panel,$a)!==false&&strpos($panel,'synthetic-token-only')===false,'Initial owner screen lists configured addresses without provider call or token');
        $modes[$a]='broad';
        $payload=['operation'=>'connect','mailbox'=>$a,'confirm'=>'1'];
        $assert(ss_smoke_mail_action('ss_mail_api_connection',$payload)==='failed'&&!SparkSprint_Hostinger_Mail_API::connected($a),'Reject broad provider token');
        $modes[$a]='mismatch';
        $assert(ss_smoke_mail_action('ss_mail_api_connection',$payload)==='failed','Reject mismatched provider address');
        $modes[$a]='ok';
        $before=count($requests);
        $assert(ss_smoke_mail_action('ss_mail_api_connection',array_merge($payload,['confirm'=>'']))==='failed'&&count($requests)===$before,'Explicit connection confirmation required before request');
        $assert(ss_smoke_mail_action('ss_mail_api_connection',$payload,null,'invalid')==='denied'&&count($requests)===$before,'Invalid nonce makes no provider call');
        $assert(ss_smoke_mail_action('ss_mail_api_connection',$payload)==='saved'&&SparkSprint_Hostinger_Mail_API::connected($a),'Exact mailbox connection verified and recorded');
        $assert(ss_smoke_mail_action('ss_mail_api_connection',array_merge($payload,['mailbox'=>$b]))==='saved','Owner explicitly connects second address');
        $record=get_option(SparkSprint_Hostinger_Mail_API::OPTION_PREFIX.hash('sha256',$a));
        $assert(array_keys($record)===['address','order','resource','actor','verified_at']&&strpos(wp_json_encode($record),'synthetic-token-only')===false,'Connection metadata only: no token or mailbox contents');
        $rows=SparkSprint_Hostinger_Mail_API::read($a,'inbox');
        $assert(is_array($rows)&&count($rows)===1&&$rows[0]['to']===$a,'Owner reads only selected A inbox');
        $rows=SparkSprint_Hostinger_Mail_API::read($b,'sent');
        $assert(count($rows)===1&&$rows[0]['to']===$b,'Owner switches to explicitly connected B Sent');
        $assert(SparkSprint_Hostinger_Mail_API::read($info,'inbox')===false,'Configured but not connected info mailbox cannot be read');
        $modes[$a]='changed';$before=count($requests);
        $assert(SparkSprint_Hostinger_Mail_API::read($a,'inbox')===false&&count($requests)===$before+1,'Changed resource identity denied before content fetch');
        $modes[$a]='redirect';$assert(SparkSprint_Hostinger_Mail_API::read($a,'inbox')===false,'Redirect response refused');
        $modes[$a]='oversize';$assert(SparkSprint_Hostinger_Mail_API::read($a,'inbox')===false,'Oversized response refused');
        $modes[$a]='ok';$message=SparkSprint_Hostinger_Mail_API::read($a,'inbox',42);
        $assert($message['body']==='Inert <img src="https://example.invalid/pixel"> plain message'&&$message['uidvalidity']===0&&
            strpos(wp_json_encode($message),'unsafeHtml')===false,'Preview uses only bounded plain text; no HTML or unstable task reference');
        $_POST=wp_slash(['ss_api_mail_read'=>'1','mailbox'=>$a,'folder'=>'inbox','uid'=>'42','_wpnonce'=>wp_create_nonce('ss_api_mail_read')]);$_REQUEST=$_POST;$_GET=[];$_SERVER['REQUEST_METHOD']='POST';
        ob_start();SparkSprint_Mail::screen();$panel=ob_get_clean();
        $assert(strpos($panel,'&lt;img')!==false&&strpos($panel,'<img src="https://example.invalid/pixel">')===false&&
            strpos($panel,'unsafeHtml')===false&&strpos($panel,'synthetic-token-only')===false,'Real owner Mail screen renders inert plain text; no token or provider HTML');
        $_POST=[];$_REQUEST=[];$_GET=[];
        SparkSprint_Role_Dashboards::install();
        foreach([$a,$b] as $i=>$address){
            $uid=wp_insert_user(['user_login'=>$prefix.'.staff'.$i,'user_pass'=>wp_generate_password(),'user_email'=>$prefix.'.staff'.$i.'@example.invalid','role'=>'sparksprint_delivery_staff']);
            $assert(!is_wp_error($uid)&&$uid,'Synthetic assigned API staff');$users[]=(int)$uid;
            $assert(SparkSprint_Mailboxes::request_mailbox($address,(int)$uid,$admin,time())&&SparkSprint_Mailboxes::transition($address,'confirm',0,$admin,time(),true)&&
                SparkSprint_Mailboxes::transition($address,'assign',(int)$uid,$admin,time(),false),'Actual staff mailbox registry assignment');
        }
        $send_calls=[];
        $assert(!SparkSprint_Hostinger_Mail_API::owner_send_enabled()&&!SparkSprint_Hostinger_Mail_API::send_owner(['to'=>'owner@example.invalid','subject'=>'Test','body'=>'Direct call denied']),'Owner sending disabled by default and direct API dispatch denied');
        $send_fixture=static function($result,$address,$path,$body)use(&$send_calls){
            $send_calls[]=[$address,$path,json_decode($body,true)];return ['status'=>204];
        };
        add_filter('ss_hostinger_mail_api_send_fixture',$send_fixture,10,4);
        $assert(!SparkSprint_Hostinger_Mail_API::staff_send_enabled($a)&&SparkSprint_Hostinger_Mail_API::set_staff_send($a,true),'Administrator explicitly enables single mailbox send');
        wp_set_current_user($users[0]);
        $draft=['from'=>$a,'to'=>$b,'subject'=>'Synthetic test','body'=>'Fictional message'];
        $assert(SparkSprint_Hostinger_Mail_API::send_staff(array_merge($draft,['from'=>$b]))===false&&!$send_calls,'Foreign sender cannot dispatch');
        $assert(SparkSprint_Hostinger_Mail_API::send_staff($draft)&&count($send_calls)===1&&$send_calls[0]===[$a,'/mailboxes/ACFixtureA/send',['to'=>[$b],'subject'=>'Synthetic test','text'=>'Fictional message']],'Exact single-mailbox API send fixture; no network');
        $source=['kind'=>'reply','folder'=>'inbox','uid'=>42,'hash'=>hash('sha256','<fictional-thread@example.invalid>')];
        $reply=array_merge($draft,['to'=>'sender@example.invalid','source'=>$source]);
        $assert(SparkSprint_Hostinger_Mail_API::send_staff($reply)&&count($send_calls)===2&&$send_calls[1][2]['inReplyTo']===['uid'=>42,'folder'=>'INBOX'],'Threaded reply uses revalidated same-mailbox source');
        $forward=array_merge($draft,['source'=>array_merge($source,['kind'=>'forward'])]);
        $assert(SparkSprint_Hostinger_Mail_API::send_staff($forward)&&count($send_calls)===3&&$send_calls[2][2]['forwardOf']===['uid'=>42,'folder'=>'INBOX'],'Threaded forward uses verified source');
        $assert(!SparkSprint_Hostinger_Mail_API::send_staff(array_merge($reply,['source'=>array_merge($source,['hash'=>str_repeat('a',64)])]))&&count($send_calls)===3,'Changed source denied');
        $assert(!SparkSprint_Hostinger_Mail_API::send_staff(array_merge($reply,['to'=>$b]))&&count($send_calls)===3,'Reply recipient must match source sender');
        $assert(SparkSprint_Mailboxes::workspace_read($b,'inbox',0)===false,'New workspace rejects foreign mailbox');
        $message=SparkSprint_Mailboxes::workspace_read($a,'inbox',42);
        $assert($message['source_hash']===$source['hash']&&$message['unseen']===true,'New reader returns validated text and actual unread state');
        $_GET=['ss_mail_workspace'=>'1'];$_POST=[];ob_start();SparkSprint_Mailboxes::portal('delivery_staff');$modern=ob_get_clean();$_GET=[];
        $assert(strpos($modern,'data-ss-mail-account')!==false&&strpos($modern,'data-mail-reply')!==false&&strpos($modern,$a)!==false&&strpos($modern,$b)===false,'Modern mailbox only exposes assigned address and action controls');
        remove_filter('ss_hostinger_mail_api_send_fixture',$send_fixture,10);
        $before=count($requests);
        $assert(SparkSprint_Mail::assigned_read($b,'inbox')===false&&SparkSprint_Hostinger_Mail_API::read($a,'inbox',0,false)===false&&count($requests)===$before,'Staff cannot use foreign or owner route; no request made');
        $assert(ss_smoke_mail_action('ss_mail_api_connection',array_merge($payload,['mailbox'=>$b]))==='denied','Staff cannot manage provider connections');
        $rows=SparkSprint_Mail::assigned_read($a,'inbox');
        $assert(count($rows)===1&&$rows[0]['to']===$a,'Staff reads only assigned connected API mailbox');
        $_POST=wp_slash(['ss_assigned_mail_action'=>'read','mailbox'=>$a,'folder'=>'inbox','uid'=>'42','_wpnonce'=>wp_create_nonce('ss_assigned_mail_read')]);$_REQUEST=$_POST;$_SERVER['REQUEST_METHOD']='POST';
        ob_start();SparkSprint_Mailboxes::portal('delivery_staff');$staff=ob_get_clean();
        $assert(strpos($staff,$a)!==false&&strpos($staff,$b)===false&&strpos($staff,'&lt;img')!==false&&strpos($staff,'unsafeHtml')===false,
            'Real staff portal displays only own mailbox and inert plain text');
        $_POST=[];$_REQUEST=[];
        wp_set_current_user($admin);
        $assert(SparkSprint_Mailboxes::transition($a,'unassign',0,$admin,time(),false),'Remove staff assignment');
        wp_set_current_user($users[0]);$before=count($requests);
        $assert(SparkSprint_Mail::assigned_read($a,'inbox')===false&&count($requests)===$before,'Revoked staff scope denies transport');
        wp_set_current_user($admin);
        $assert(ss_smoke_mail_action('ss_mail_api_connection',['operation'=>'disconnect','mailbox'=>$a])==='saved','Owner disconnects locally');
        $before=count($requests);
        $assert(SparkSprint_Hostinger_Mail_API::read($a,'inbox')===false&&count($requests)===$before,'Disconnected mailbox makes no requests');
        $assert(SparkSprint_Hostinger_Mail_API::connect($info,true),'Owner verifies system sender exact connection');
        update_option(SparkSprint_Form_Notifications::OPTION,'owner@example.invalid',false);
        add_filter('ss_hostinger_mail_api_send_fixture',$send_fixture,10,4);
        wp_set_current_user(0);
        $count=count($send_calls);
        $assert(!SparkSprint_Hostinger_Mail_API::send_form_notice('footer','Forged direct dispatch')&&count($send_calls)===$count,'System sender is not a generic public API');
        $fields=[['type'=>'email','value'=>'visitor@example.invalid'],['type'=>'text','value'=>'Ignored newsletter field']];
        $assert(SparkSprint_Form_Notifications::send('footer',$fields)&&count($send_calls)===$count+1,'Validated form action uses exact system sender without user login');
        $sent=$send_calls[$count];
        $assert($sent[0]===$info&&$sent[1]==='/mailboxes/ACFixtureInfo/send'&&$sent[2]['to']===['owner@example.invalid']&&strpos($sent[2]['text'],'visitor@example.invalid')!==false&&strpos($sent[2]['text'],'Ignored newsletter field')===false,'Recipient is owner only, visitor address is body text, no extra fields');
        $assert(!SparkSprint_Form_Notifications::send('unknown',$fields)&&!SparkSprint_Form_Notifications::send('footer',[['type'=>'email','value'=>"bad\nheader"]]),'Unknown form kind and invalid email denied');
        remove_filter('ss_hostinger_mail_api_send_fixture',$send_fixture,10);
        delete_option(SparkSprint_Form_Notifications::OPTION);delete_transient('ss_form_rate_footer');
        $ip=$_SERVER['REMOTE_ADDR']??'';if(!is_string($ip)||!filter_var($ip,FILTER_VALIDATE_IP))$ip='unknown';
        delete_transient('ss_form_rate_'.substr(hash_hmac('sha256','footer|'.$ip,wp_salt('nonce')),0,40));

    }finally{
        wp_set_current_user($admin);remove_filter('ss_hostinger_mail_api_fixture',$fixture,10);
        foreach([$a,$b,$info] as $address){delete_option(SparkSprint_Hostinger_Mail_API::OPTION_PREFIX.hash('sha256',$address));delete_option('ss_mail_api_staff_send_'.hash('sha256',$address));}
        delete_option(SparkSprint_Mailboxes::OPTION);foreach($users as $uid)wp_delete_user($uid);
        $_POST=$original_post;$_REQUEST=$original_request;$_GET=$original_get;$_SERVER['REQUEST_METHOD']=$method;
    }
})();
