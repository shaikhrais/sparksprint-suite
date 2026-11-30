<?php
/** Included by actual disposable Reporting wp-smoke; inert standalone. */
if(!defined('ABSPATH'))return;
if(PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||SPARKSPRINT_SYNTHETIC_CI!==true||wp_get_environment_type()!=='local'||!current_user_can('manage_options'))throw new RuntimeException('Disposable administrator fixture required.');
(static function(){
    $c='SparkSprint_Founder_Tracker';$admin=get_current_user_id();
    $keys=array($c::PLAN_OPTION,$c::WEEK_PREFIX.'2026-12_1',$c::WEEK_PREFIX.'2027-01_1',SparkSprint_Reporting::MONTH_PREFIX.'2026-12',SparkSprint_Reporting::MONTH_PREFIX.'2027-01');
    $old=array();foreach($keys as $key){$old[$key]=get_option($key,false);delete_option($key);}
    $post=$_POST;$request=$_REQUEST;$get=$_GET;$method=$_SERVER['REQUEST_METHOD']??null;
    $check=static function($ok,$label){if(!$ok)throw new RuntimeException('Founder tracker: '.$label);};
    $redirect=static function($url){throw new LogicException('FT_REDIRECT:'.$url);};
    $die=static function(){return static function(){throw new RuntimeException('FT_DENIED');};};
    $invoke=static function($action,$payload,$nonce,$method='POST') use($redirect,$die){
        $_SERVER['REQUEST_METHOD']=$method;$_POST=wp_slash(array_merge($payload,array('_wpnonce'=>$nonce)));$_REQUEST=$_POST;
        add_filter('wp_redirect',$redirect,PHP_INT_MAX);add_filter('wp_die_handler',$die,PHP_INT_MAX);
        try{do_action('admin_post_'.$action);throw new RuntimeException('Handler did not resolve');}
        catch(LogicException $e){if(strpos($e->getMessage(),'FT_REDIRECT:')!==0)throw $e;return 'saved';}
        catch(RuntimeException $e){if($e->getMessage()!=='FT_DENIED')throw $e;return 'denied';}
        finally{remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);}
    };
    $render=static function(){ob_start();try{SparkSprint_Reporting::screen();return ob_get_contents();}finally{ob_end_clean();}};
    try{
        $_GET=array();
        $html=$render();$check(strpos($html,'id="ss-founder-tracker"')!==false&&strpos($html,'Save plan first')!==false&&strpos($html,'26-week execution checklist')!==false,'Actual Reporting screen renders existing tracker entry');
        $check($invoke($c::SAVE_START,array('start_month'=>'2026-12'),wp_create_nonce($c::SAVE_START))==='saved','Nonce-protected start save');
        $check(get_option($c::PLAN_OPTION)['start']==='2026-12','Plan persisted');
        if(class_exists('SparkSprint_Portal')){
            $_GET=array('ss_portal'=>'admin','ss_workspace'=>'founder','edit_month'=>'2026-12');
            ob_start();try{SparkSprint_Reporting::render_founder_workspace();$front=ob_get_contents();}finally{ob_end_clean();}
            $check(strpos($front,'id="ss-founder-workspace"')!==false&&strpos($front,'Record actual monthly business performance')!==false&&strpos($front,'name="ss_reporting_surface" value="portal"')!==false&&strpos($front,'name="kpi[mrr]"')!==false&&strpos($front,'ss_workspace=founder')!==false,'Owner front-end form uses existing KPI entry and fixed route');
            $_GET=array('ss_portal'=>'admin','ss_view'=>'customer','ss_workspace'=>'founder');
            ob_start();try{SparkSprint_Reporting::render_founder_workspace();$preview=ob_get_contents();}finally{ob_end_clean();}
            $check($preview==='','Admin preview never renders actual founder records');
            $_GET=array();
            $_POST=array('ss_reporting_surface'=>'portal');
            $check(SparkSprint_Reporting::portal_return_requested()&&strpos(SparkSprint_Reporting::founder_url(array('edit_month'=>'2026-12'),'ss-monthly-kpi-entry'),'ss_workspace=founder')!==false,'Fixed portal return destination');
            $_POST=array();
        }

        $dec=array('period'=>'2026-12','source'=>'Synthetic owner monthly KPI','values'=>SparkSprint_Reporting::numbers(array('retained'=>'0','wins'=>'0','mrr'=>'0')),'saved_at'=>'2027-01-01 00:00:00');
        update_option(SparkSprint_Reporting::MONTH_PREFIX.'2026-12',$dec,false);
        $html=$render();$check(strpos($html,'CAD $0.00')!==false&&strpos($html,'Unknown')!==false&&strpos($html,'CAD $10,000.00')!==false&&strpos($html,'opening clients retained + new paying customers')!==false&&strpos($html,'ss-monthly-kpi-entry')!==false,'Saved zero, unknown and target values render with explicit client derivation');
        $payload=array('start_month'=>'2026-12','week'=>'1','completed'=>'1');$nonce=wp_create_nonce($c::SAVE_WEEK.'_2026-12_1');
        $check($invoke($c::SAVE_WEEK,$payload,'invalid')==='denied'&&get_option($keys[1],false)===false,'Invalid nonce rejected');
        $check($invoke($c::SAVE_WEEK,$payload,$nonce,'GET')==='denied','GET rejected');
        $check($invoke($c::SAVE_WEEK,$payload,$nonce)==='saved'&&is_string(get_option($keys[1],false)),'Week completion persisted');
        $done=get_option($keys[1]);$check(strpos($render(),'1/26 completed')!==false,'Completion appears on existing entry point');
        $check($invoke($c::SAVE_START,array('start_month'=>'2027-01'),wp_create_nonce($c::SAVE_START))==='saved','Edit first reporting month');
        $check(get_option($keys[1])===$done&&get_option($keys[2],false)===false&&strpos($render(),'0/26 completed')!==false,'Previous checklist preserved, new start has separate completion');
        $check($invoke($c::SAVE_WEEK,$payload,$nonce)==='denied'&&get_option($keys[1])===$done,'Stale prior plan rejected');
        $check($invoke($c::SAVE_START,array('start_month'=>'2026-12'),wp_create_nonce($c::SAVE_START))==='saved'&&strpos($render(),'1/26 completed')!==false,'Return to prior plan restores completion');
        $payload['completed']='0';$check($invoke($c::SAVE_WEEK,$payload,$nonce)==='saved'&&get_option($keys[1],false)===false,'Explicit reopen works');
        $check(get_option(SparkSprint_Reporting::MONTH_PREFIX.'2026-12')===$dec,'Plan changes never overwrite monthly reporting snapshots');
        wp_set_current_user(0);
        $check($invoke($c::SAVE_START,array('start_month'=>'2027-01'),wp_create_nonce($c::SAVE_START))==='denied'&&get_option($c::PLAN_OPTION)['start']==='2026-12','Guest cannot save plan');
        $check($invoke($c::SAVE_WEEK,$payload,wp_create_nonce($c::SAVE_WEEK.'_2026-12_1'))==='denied','Guest cannot mutate checklist');
    }finally{
        wp_set_current_user($admin);foreach($old as $key=>$value){if($value===false)delete_option($key);else update_option($key,$value,false);}
        $_POST=$post;$_REQUEST=$request;$_GET=$get;if($method===null)unset($_SERVER['REQUEST_METHOD']);else $_SERVER['REQUEST_METHOD']=$method;
    }
    echo "Founder tracker WordPress actual screen, persistence and authorization verified.\n";
})();
