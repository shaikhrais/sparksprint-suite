<?php
/** Real WordPress smoke; synthetic data only on isolated local CI. */
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true || wp_get_environment_type() !== 'local' ||
    wp_parse_url(home_url('/'), PHP_URL_HOST) !== 'localhost.invalid' ||
    !defined('WP_HTTP_BLOCK_EXTERNAL') || WP_HTTP_BLOCK_EXTERNAL !== true || !current_user_can('manage_options')) {
    throw new RuntimeException('Run only on isolated local WordPress synthetic CI.');
}
(static function () {
    $assertions=0;
    $check=static function($ok,$message) use (&$assertions) {
        if (!$ok) throw new RuntimeException('FAIL: '.$message);
        ++$assertions;
    };

    SparkSprint_Content::register();
    $type=get_post_type_object(SparkSprint_Content::TYPE);
    $check($type && !$type->public && !$type->show_in_rest && !$type->publicly_queryable,'private type registered');
    $check(has_action('admin_post_'.SparkSprint_Content::ACTION), 'WP admin-post hook registered');
    $check(SparkSprint_Content::supported_surface('x','carousel')!=='' && SparkSprint_Content::supported_surface('threads','video')!=='' &&
        SparkSprint_Content::supported_surface('youtube','image')==='', 'manual organic surface registry covers X and Threads conservatively');
    $reflect=new ReflectionMethod('SparkSprint_Content','render_design_guidance');
    $reflect->setAccessible(true);
    ob_start();$reflect->invoke(null,'x');$guidance=ob_get_clean();
    $check(strpos($guidance,'X profile')!==false && strpos($guidance,'1200 × 675')!==false &&
        strpos($guidance,'not guaranteed platform specifications')!==false && strpos($guidance,'Threads profile')===false,
        'admin intended platform guidance has dimensions and verified-scope distinction');
    $old_post=$_POST; $old_request=$_REQUEST; $old_get=$_GET; $old_method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
    $title='Synthetic content '.wp_generate_uuid4();
    $monthly_title=$title.' monthly';
    $admin_id=get_current_user_id(); $customer_ids=array(); $user_ids=array();
    $redirect_handler=static function($location,$status) { throw new RuntimeException('SS_REDIRECT:'.$status.':'.$location); };
    $die_handler=static function() { return static function($message,$title='',$args=array()) { throw new RuntimeException('SS_DIE:'.(is_string($message)?$message:'WP error')); }; };
    add_filter('wp_redirect',$redirect_handler,PHP_INT_MAX,2);
    add_filter('wp_die_handler',$die_handler,PHP_INT_MAX);
    $invoke=static function(array $payload) use ($check) {
        $_SERVER['REQUEST_METHOD']='POST';
        $_POST=wp_slash(array_merge(array('_wpnonce'=>wp_create_nonce(SparkSprint_Content::ACTION)),$payload));
        $_REQUEST=$_POST;
        try { do_action('admin_post_'.SparkSprint_Content::ACTION); }
        catch (RuntimeException $e) { 
            if (strpos($e->getMessage(),'SS_REDIRECT:')===0 || strpos($e->getMessage(),'SS_DIE:')===0) return $e->getMessage();
            throw $e; 
        }
        throw new RuntimeException('Expected handler outcome.');
    };
    $customer_invoke=static function(array $payload) {
        $_SERVER['REQUEST_METHOD']='POST';
        $_POST=wp_slash(array_merge(array('_wpnonce'=>wp_create_nonce(SparkSprint_Content::CUSTOMER_ACTION.'_'.$payload['id']),
            '_wp_http_referer'=>home_url('/?ss_portal=1')),$payload));
        $_REQUEST=$_POST;
        try {do_action('admin_post_'.SparkSprint_Content::CUSTOMER_ACTION);}
        catch(RuntimeException $e) {
            if(strpos($e->getMessage(),'SS_REDIRECT:')===0 || strpos($e->getMessage(),'SS_DIE:')===0) return $e->getMessage();
            throw $e;
        }
        throw new RuntimeException('Expected customer handler outcome.');
    };
    $success=static function($result) use ($check) { $check(strpos($result,'SS_REDIRECT:303:')===0,'successful form save returns 303'); };
    $failure=static function($result) use ($check) { $check(strpos($result,'SS_DIE:')===0,'invalid workflow rejected'); };
    $data=static function($id) { return json_decode(get_post($id)->post_content,true); };
    try {

        $fields=array('title'=>$title,'id'=>'0','version'=>'0','verb'=>'save','sector'=>'rmt','channel'=>'Website','body'=>'Synthetic clinic content only','source'=>'Synthetic reference');
        $r=$invoke($fields); $success($r);
        $posts=get_posts(array('post_type'=>SparkSprint_Content::TYPE,'post_status'=>'private','title'=>$title,'numberposts'=>2));
        $check(count($posts)===1,'one private content record created'); $id=$posts[0]->ID;
        $check($data($id)['status']==='draft' && $data($id)['version']===1,'initial draft version');
        $step=static function($verb,$version,$extra=array()) use ($id,$invoke) {return $invoke(array_merge(array('id'=>(string)$id,'version'=>(string)$version,'verb'=>$verb),$extra));};
        $failure($step('approved',1));
        $success($step('review',1));
        $check($data($id)['status']==='review','submitted for review');
        $failure($step('approved',2,array('factual'=>'1','note'=>'Synthetic evidence')));
        $check($data($id)['status']==='review' && $data($id)['approval']===null,'missing clinician signoff leaves record unchanged');
        $success($step('approved',2,array('factual'=>'1','note'=>'Synthetic evidence','clinician'=>'Synthetic reviewer','clinical'=>'1','rmt_review'=>'1')));
        $check($data($id)['status']==='approved' && $data($id)['approval']['clinician']==='Synthetic reviewer','approval records evidence and clinician');
        $failure($step('draft',2)); // stale version
        $success($step('draft',3));
        $check($data($id)['approval']===null && $data($id)['status']==='draft','return to draft invalidates approval');

        // Customer-specific records and independent actor approvals, synthetic data only.
        $check(class_exists('SparkSprint_Customers') && class_exists('SparkSprint_Integrations'),'customer and integration dependencies active');
        SparkSprint_Customers::register_post_type();
        $check(shortcode_exists('sparksprint_customer_content') && has_action('admin_post_'.SparkSprint_Content::CUSTOMER_ACTION),'customer entry points registered');
        foreach (array('owner','other') as $suffix) {
            $user=wp_insert_user(array('user_login'=>'ss-artwork-'.wp_generate_password(12,false),'user_pass'=>wp_generate_password(),
                'role'=>'sparksprint_customer'));
            $check(!is_wp_error($user) && $user>0,'synthetic customer created');
            $user_ids[]=(int)$user;
            $profile=wp_insert_post(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>$title.' '.$suffix),true);
            $check(!is_wp_error($profile) && $profile>0,'synthetic business created');
            $customer_ids[]=(int)$profile;
            update_post_meta($profile,SparkSprint_Customers::USER_META,(string)$user);
            update_post_meta($profile,SparkSprint_Customers::STATUS_META,'active');
        }
        $customer=$customer_ids[0]; $other=$customer_ids[1];
        $planned=gmdate('Y-m-d',time()+3*DAY_IN_SECONDS); $month=substr($planned,0,7);
        $monthly=array_merge($fields,array('title'=>$monthly_title,'sector'=>'general','customer_id'=>(string)$customer,
            'planned_date'=>$planned,'platform'=>'facebook','body'=>'Synthetic customer-specific caption','source'=>'No real data'));
        for($v=1;$v<=3;$v++) {
            $monthly['variant_'.$v.'_format']=$v===2?'video':($v===3?'carousel':'image');
            $monthly['variant_'.$v.'_title']='Synthetic option '.$v;
            $monthly['variant_'.$v.'_caption']='Synthetic customer-specific caption '.$v;
        }
        $monthly['variant_2_production_sha256']=str_repeat('a',64);
        $monthly['variant_2_production_notes']='Synthetic MP4 review notes';
        $monthly['variant_2_duration_seconds']='30';
        $monthly['variant_2_width']='1080';
        $monthly['variant_2_height']='1920';
        $failure($invoke(array_merge($monthly,array('planned_date'=>'2026-02-30'))));
        $success($invoke($monthly));
        $records=get_posts(array('post_type'=>SparkSprint_Content::TYPE,'post_status'=>'private','title'=>$monthly_title,'numberposts'=>2));
        $check(count($records)===1,'one monthly record created'); $mid=$records[0]->ID;
        $check($data($mid)['customer_id']===$customer && (int)get_post($mid)->post_parent===$customer &&
            get_post_meta($mid,SparkSprint_Content::MONTH_META,true)===$month,'owner and month index stored');
        $failure($invoke(array_merge($monthly,array('id'=>(string)$mid,'version'=>'1','customer_id'=>(string)$other))));
        $check($data($mid)['customer_id']===$customer,'owner cannot be changed');
        $monthly_step=static function($verb,$version,$extra=array()) use($mid,$invoke) {return $invoke(array_merge(array('id'=>(string)$mid,'version'=>(string)$version,'verb'=>$verb),$extra));};
        $cust_step=static function($verb,$version,$extra=array()) use($mid,$customer_invoke) {return $customer_invoke(array_merge(array('id'=>(string)$mid,'version'=>(string)$version,'verb'=>$verb),$extra));};
        $failure($monthly_step('review',1));
        // CLI cannot create an HTTP-uploaded temporary file: inject the same validated raster data into the synthetic draft.
        $img=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jB7sAAAAASUVORK5CYII=',true);
        $artwork=SparkSprint_Content::artwork_from_bytes($img);
        $check($artwork!==null,'PNG fixture accepted by upload validator');
        $fixture=$data($mid);
        $green=SparkSprint_Content::artwork_from_bytes(base64_decode('iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAIAAAD8GO2jAAAAKUlEQVR4nO3NMQEAAAjDMMC/ZzDBvlRA07UVbbJ7AAAAAAAAAAAA8NcBosUBP3JAlsoAAAAASUVORK5CYII=',true));
        $blue=SparkSprint_Content::artwork_from_bytes(base64_decode('iVBORw0KGgoAAAANSUhEUgAAACAAAAAgCAIAAAD8GO2jAAAAKUlEQVR4nO3NMQEAAAjDsIF/z2ACvlRAU8nks369AwAAAAAAAAAAgMMWocYBP7wfsd0AAAAASUVORK5CYII=',true));
        $fixture['variants'][1]['previews']=array(1=>$artwork);
        $fixture['variants'][2]['previews']=array(1=>$green);
        $fixture['variants'][3]['previews']=array(1=>$green,2=>$blue);
        $check(SparkSprint_Content::options_supported($fixture),'three complete distinct variant options');
        wp_update_post(wp_slash(array('ID'=>$mid,'post_content'=>wp_json_encode($fixture))));
        $check(class_exists('SparkSprint_Customer_Brand'),'brand revisions available for content runtime');
        $check(SparkSprint_Content::current_brand_context($customer)['state']==='missing' && SparkSprint_Content::brand_review_current($data($mid)),'optional missing brand has no approval claim');
        $brand=array('primary'=>'#123456','secondary'=>'#ffffff','accent'=>'#112233','font'=>'Synthetic font','tone'=>'Professional','creative'=>'Synthetic preference','logo'=>null);
        wp_set_current_user($user_ids[0]);
        $check(SparkSprint_Customer_Brand::save_revision($customer,0,$brand),'customer saves brand revision');
        wp_set_current_user($admin_id);
        $check(SparkSprint_Content::current_brand_context($customer)['state']==='pending','configured pending brand visible');
        $failure($monthly_step('review',1));
        $ledger=get_post_meta($customer,SparkSprint_Customer_Brand::META,true);$brandA=$ledger[0]['fingerprint'];
        $check(SparkSprint_Customer_Brand::approve_revision($customer,1,$brandA),'admin approves exact brand revision');
        $failure($monthly_step('review',1)); // old missing-brand draft remains stale even after brand approval.
        $failure($invoke(array_merge($monthly,array('id'=>(string)$mid,'version'=>'1'))));
        $failure($invoke(array_merge($monthly,array('id'=>(string)$mid,'version'=>'1','brand_review'=>'1','brand_review_fingerprint'=>str_repeat('f',64)))));
        $success($invoke(array_merge($monthly,array('id'=>(string)$mid,'version'=>'1','brand_review'=>'1','brand_review_fingerprint'=>$brandA))));
        $check($data($mid)['brand_context']===array('state'=>'approved','fingerprint'=>$brandA) && SparkSprint_Content::brand_review_current($data($mid)),'explicit resave binds approved brand revision');
        $success($monthly_step('review',2));
        $failure($monthly_step('approved',3,array('factual'=>'1','note'=>'No customer decision yet')));
        wp_set_current_user($user_ids[1]);
        $_GET=array('ss_artwork_month'=>$month);
        $view=do_shortcode('[sparksprint_customer_content]');
        $check(strpos($view,$monthly_title)===false && strpos($view,'Synthetic customer-specific caption')===false,'other customer sees no title or caption');
        $failure($cust_step('customer_approved',3,array('confirm'=>'1')));
        wp_set_current_user($user_ids[0]);
        $view=do_shortcode('[sparksprint_customer_content]');
        $check(strpos($view,$monthly_title)!==false && strpos($view,'Synthetic customer-specific caption')!==false &&
            strpos($view,'data:image/png;base64,')!==false && strpos($view,'Approve selected option')!==false && substr_count($view,'name="variant"')===3 && strpos($view,'Storyboard only, not playable')!==false,'assigned customer sees exact private artwork and approval UI');
        $failure($cust_step('customer_approved',3));
        $failure($cust_step('changes_requested',3));
        $failure($cust_step('customer_approved',3,array('confirm'=>'1','variant'=>'4')));
        $failure($cust_step('customer_approved',3,array('confirm'=>'1')));
        $success($cust_step('customer_approved',3,array('confirm'=>'1','variant'=>'1')));
        $check($data($mid)['status']==='customer_approved' && $data($mid)['customer_decision']['actor']===$user_ids[0] && $data($mid)['customer_decision']['variant']===1 && SparkSprint_Content::selected_variant_current($data($mid)),'customer approval records actual actor');
        $failure($cust_step('customer_approved',3,array('confirm'=>'1')));
        wp_set_current_user($admin_id);
        $failure($monthly_step('approved',4,array('factual'=>'1','note'=>'Missing format check')));
        $success($monthly_step('approved',4,array('factual'=>'1','format_review'=>'1','note'=>'Synthetic admin review')));
        $failure($monthly_step('scheduled',5,array('scheduled_at'=>$planned.'T12:00')));
        $connection=SparkSprint_Integrations::normalize(array('provider'=>'facebook','status'=>'manual_verified','asset_id'=>'synthetic-page-a','scope'=>'content','confirmed'=>'1'));
        $check(is_array($connection),'synthetic connection record valid');
        update_post_meta($customer,SparkSprint_Integrations::META,array('facebook'=>$connection));
        $failure($monthly_step('scheduled',5,array('scheduled_at'=>$planned.'T12:00')));
        $evidence=array('provider'=>'facebook','status'=>'manual_verified','asset_id'=>'synthetic-page-a','scope'=>'content','confirmed'=>'1',
          'mapped_confirmed'=>'1','owner_confirmed'=>'1','expires_on'=>gmdate('Y-m-d',time()+DAY_IN_SECONDS),'evidence_ref'=>'Synthetic exact account review');
        $check(SparkSprint_Integration_Evidence::save_client($customer,$evidence,0),'Legacy evidence preserved; exact new review recorded');
        $failure($monthly_step('scheduled',5,array('scheduled_at'=>$planned.'T12:00')));
        $evidence['expires_on']=gmdate('Y-m-d',time()+10*DAY_IN_SECONDS);
        $check(SparkSprint_Integration_Evidence::save_client($customer,$evidence,1),'Account review extended before planned slot');
        $failure($monthly_step('scheduled',5,array('scheduled_at'=>gmdate('Y-m-d',time()-DAY_IN_SECONDS).'T12:00')));
        $success($monthly_step('scheduled',5,array('scheduled_at'=>$planned.'T12:00')));
        $check($data($mid)['status']==='scheduled' && $data($mid)['schedule']['asset_id']==='synthetic-page-a' && $data($mid)['schedule']['fingerprint']===$data($mid)['customer_decision']['fingerprint'],'queue binds exact platform asset');
        $failure($monthly_step('published',6,array('published_confirm'=>'1','publish_reference'=>'Synthetic reference')));
        $check(SparkSprint_Content::schedule_connection_current($data($mid)),'approved selected creative and current exact brand schedule valid');
        $legacySlot=$data($mid);unset($legacySlot['schedule']['connection_evidence_fingerprint']);
        $check(!SparkSprint_Content::schedule_connection_current($legacySlot),'Legacy slot without exact evidence held');
        $brand['primary']='#abcdef';
        wp_set_current_user($user_ids[0]);
        $check(SparkSprint_Customer_Brand::save_revision($customer,1,$brand),'configured brand changed after customer approval');
        $view=do_shortcode('[sparksprint_customer_content]');
        $check(strpos($view,'Brand review on hold')!==false,'customer explicitly sees brand hold');
        wp_set_current_user($admin_id);
        $check(!SparkSprint_Content::schedule_connection_current($data($mid)),'pending changed brand holds queue despite same provider asset');
        $check(SparkSprint_Content::admin_transitions($data($mid))===array('draft'),'brand stale queue may only return to draft');
        $ledger=get_post_meta($customer,SparkSprint_Customer_Brand::META,true); $brandB=$ledger[1]['fingerprint'];
        $check(SparkSprint_Customer_Brand::approve_revision($customer,2,$brandB),'admin approves revised brand');
        $check(!SparkSprint_Content::brand_review_current($data($mid)) && !SparkSprint_Content::schedule_connection_current($data($mid)),'newly approved brand does not retroactively renew queue');
        $evidence['asset_id']='synthetic-page-b';
        $check(SparkSprint_Integration_Evidence::save_client($customer,$evidence,2),'Exact new account evidence revision recorded');
        $check(!SparkSprint_Content::schedule_connection_current($data($mid)),'changed asset holds scheduled content');
        wp_set_current_user($user_ids[0]);
        $success($cust_step('changes_requested',6,array('feedback'=>'Please revise the colors.')));
        $check($data($mid)['status']==='changes_requested' && $data($mid)['approval']===null && $data($mid)['schedule']===null,'customer withdrawal cancels approval and queue');
        wp_set_current_user($admin_id);
        $success($monthly_step('draft',7));
        $check($data($mid)['customer_decision']===null && strpos(wp_json_encode($data($mid)['history']),'Please revise the colors.')!==false,'revision clears decisions but preserves feedback history');
        $failure($monthly_step('review',8));
        $success($invoke(array_merge($monthly,array('id'=>(string)$mid,'version'=>'8','brand_review'=>'1','brand_review_fingerprint'=>$brandB))));
        $check($data($mid)['brand_context']['fingerprint']===$brandB && SparkSprint_Content::brand_review_current($data($mid)),'new explicit draft save binds latest approved brand');
        $success($monthly_step('review',9));
        wp_set_current_user($user_ids[0]);
        $success($cust_step('customer_approved',10,array('confirm'=>'1','variant'=>'2')));
        $check(!SparkSprint_Content::selected_variant_current($data($mid)),'motion storyboard alone does not authorize final publication');
        wp_set_current_user($admin_id);
        $failure($monthly_step('approved',11,array('factual'=>'1','format_review'=>'1','note'=>'Storyboard only')));
        wp_set_current_user($user_ids[0]);
        $view=do_shortcode('[sparksprint_customer_content]');
        $check(strpos($view,'Confirm final file review')!==false,'the customer can record independent full-file review');
        $failure($cust_step('full_media_review',11,array('full_confirm'=>'1','full_sha256'=>str_repeat('b',64),'full_reference'=>'Synthetic review')));
        $failure($cust_step('full_media_review',11,array('full_confirm'=>'1','full_sha256'=>str_repeat('a',64),'full_reference'=>'https://example.invalid/private')));
        $failure($cust_step('full_media_review',10,array('full_confirm'=>'1','full_sha256'=>str_repeat('a',64),'full_reference'=>'Synthetic review')));
        $success($cust_step('full_media_review',11,array('full_confirm'=>'1','full_sha256'=>str_repeat('a',64),'full_reference'=>'Synthetic review of exact clip')));
        $check(SparkSprint_Content::selected_variant_current($data($mid)),'final review attestation matches exact production hash and selection');
        wp_set_current_user($admin_id);
        $success($monthly_step('approved',12,array('factual'=>'1','format_review'=>'1','note'=>'Reapproved synthetic content')));
        $success($monthly_step('scheduled',13,array('scheduled_at'=>$planned.'T12:00')));
        // Fixture a past due slot without waiting; this is not a customer write or external publication.
        $fixture=$data($mid); $fixture['schedule']['at_utc']=gmdate('Y-m-d H:i:s',time()-60);
        wp_update_post(wp_slash(array('ID'=>$mid,'post_content'=>wp_json_encode($fixture))));
        $failure($monthly_step('published',14,array('published_confirm'=>'1')));
        $success($monthly_step('published',14,array('published_confirm'=>'1','publish_reference'=>'Synthetic manually recorded evidence')));
        $check($data($mid)['status']==='published' && $data($mid)['publication']['reference']==='Synthetic manually recorded evidence','evidence-backed manual completion recorded');
        $historical=$data($mid);
        $brand['tone']='Revised tone';
        wp_set_current_user($user_ids[0]);
        $check(SparkSprint_Customer_Brand::save_revision($customer,2,$brand),'customer changes brand after publication');
        $view=do_shortcode('[sparksprint_customer_content]');
        $check(strpos($view,$monthly_title)!==false && strpos($view,'Brand review on hold')===false && $data($mid)===$historical,'published record remains historical with original fingerprint and no current hold');
        wp_set_current_user($admin_id);
        $check(SparkSprint_Content::admin_transitions($data($mid))===array('archived'),'published workflow remains archive-only');

    } finally {
        wp_set_current_user($admin_id);
        remove_filter('wp_redirect',$redirect_handler,PHP_INT_MAX);
        remove_filter('wp_die_handler',$die_handler,PHP_INT_MAX);
        $_POST=$old_post; $_REQUEST=$old_request; $_GET=$old_get; $_SERVER['REQUEST_METHOD']=$old_method;
        foreach (array($title,$monthly_title) as $cleanup_title)
            foreach (get_posts(array('post_type'=>SparkSprint_Content::TYPE,'post_status'=>'private','title'=>$cleanup_title,'posts_per_page'=>-1,'fields'=>'ids')) as $id) wp_delete_post($id,true);
        foreach($customer_ids as $profile) wp_delete_post($profile,true);
        if(!function_exists('wp_delete_user')) require_once ABSPATH.'wp-admin/includes/user.php';
        foreach($user_ids as $uid) wp_delete_user($uid);
    }
    echo "content: ".$assertions." WordPress assertions passed.\n";
})();
require __DIR__.'/creative-handoff-runtime.php';

require __DIR__.'/creative-delivery-runtime.php';

require __DIR__.'/editorial-planning-runtime.php';

require __DIR__.'/manual-social-readiness-runtime.php';
