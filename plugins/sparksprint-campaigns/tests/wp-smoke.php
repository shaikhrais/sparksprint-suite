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

    SparkSprint_Campaigns::register();
    $type=get_post_type_object(SparkSprint_Campaigns::TYPE);
    $check($type && !$type->public && !$type->show_in_rest && !$type->publicly_queryable,'private type registered');
    $check(has_action('admin_post_'.SparkSprint_Campaigns::ACTION), 'WP admin-post hook registered');
    $old_post=$_POST; $old_request=$_REQUEST; $old_get=$_GET; $old_method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
    $title='Synthetic campaigns '.wp_generate_uuid4();
    $scoped_title=$title.' customer'; $customer_profiles=array();
    $redirect_handler=static function($location,$status) { throw new RuntimeException('SS_REDIRECT:'.$status.':'.$location); };
    $die_handler=static function() { return static function($message,$title='',$args=array()) { throw new RuntimeException('SS_DIE:'.(is_string($message)?$message:'WP error')); }; };
    add_filter('wp_redirect',$redirect_handler,PHP_INT_MAX,2);
    add_filter('wp_die_handler',$die_handler,PHP_INT_MAX);
    $invoke=static function(array $payload) use ($check) {
        $_SERVER['REQUEST_METHOD']='POST';
        $_POST=wp_slash(array_merge(array('_wpnonce'=>wp_create_nonce(SparkSprint_Campaigns::ACTION)),$payload));
        $_REQUEST=$_POST;
        try { do_action('admin_post_'.SparkSprint_Campaigns::ACTION); }
        catch (RuntimeException $e) { 
            if (strpos($e->getMessage(),'SS_REDIRECT:')===0 || strpos($e->getMessage(),'SS_DIE:')===0) return $e->getMessage();
            throw $e; 
        }
        throw new RuntimeException('Expected handler outcome.');
    };
    $success=static function($result) use ($check) { $check(strpos($result,'SS_REDIRECT:303:')===0,'successful form save returns 303'); };
    $failure=static function($result) use ($check) { $check(strpos($result,'SS_DIE:')===0,'invalid workflow rejected'); };
    $data=static function($id) { return json_decode(get_post($id)->post_content,true); };
    try {

        $fields=array('title'=>$title,'id'=>'0','version'=>'0','verb'=>'save','channel'=>'seo','start'=>'2026-12-01','end'=>'2026-12-31','budget'=>'599.99','objective'=>'Synthetic awareness planning','audience'=>'Synthetic business only','kpis'=>'Measure actual data after authorized launch');
        $failure($invoke(array_merge($fields,array('budget'=>'-1'))));
        $failure($invoke(array_merge($fields,array('start'=>'2026-02-30'))));
        $success($invoke($fields));
        $posts=get_posts(array('post_type'=>SparkSprint_Campaigns::TYPE,'post_status'=>'private','title'=>$title,'numberposts'=>2));
        $check(count($posts)===1,'one private campaign record created'); $id=$posts[0]->ID;
        $check($data($id)['status']==='draft' && $data($id)['budget_cents']===59999,'integer CAD cents stored');
        $step=static function($verb,$version,$extra=array()) use ($id,$invoke) {return $invoke(array_merge(array('id'=>(string)$id,'version'=>(string)$version,'verb'=>$verb),$extra));};
        $success($step('review',1));
        $failure($step('approved',2,array('reviewed'=>'1')));
        $success($step('approved',2,array('reviewed'=>'1','reference'=>'Synthetic authorization only')));
        $check($data($id)['status']==='approved','approval records actual supplied reference');
        $success($step('tracking',3));
        $failure($step('completed',4));
        $success($step('completed',4,array('results'=>'No measured data; simulated only.')));
        $check($data($id)['results']==='No measured data; simulated only.','explicit no-data result stored');
        $measurement=array('measurement_confirm'=>'1','measurement_reference'=>'Synthetic expense source only','measurement_date'=>'2026-01-01','measurement_spend'=>'100.00','measurement_clicks'=>'100','measurement_leads'=>'10','measurement_conversations'=>'12','measurement_qualified'=>'5','measurement_won'=>'2','measurement_paid'=>'1');
        $failure($step('measure',5,array_merge($measurement,array('measurement_paid'=>'3'))));
        $failure($step('measure',5,array_merge($measurement,array('measurement_spend'=>''))));
        $success($step('measure',5,$measurement));
        $check($data($id)['measurement']['expense_cents']===10000 && $data($id)['status']==='completed','actual expense recorded without changing status');
        $cells=SparkSprint_Campaigns::board_cells($data($id)['measurement']);
        $check($cells[7]==='10.0%'&&$cells[8]==='10.00'&&$cells[9]==='100.00','correct conversion CPL and CAC');
        $check(SparkSprint_Campaigns::board_cells(null)===array_fill(0,11,'Not measured'),'missing data not invented');
        $failure($step('measure',5,$measurement));
        $_GET=array('ss_id'=>(string)$id);
        ob_start();SparkSprint_Campaigns::screen();$board=ob_get_clean();
        $check(strpos($board,'sscb-hero')!==false&&strpos($board,'sscb-card-purple')!==false&&strpos($board,'sscb-stage-grid')!==false&&strpos($board,'sscb-table')!==false,'premium campaign UI and stage graph rendered');
        $check(strpos($board,'100.00')!==false&&strpos($board,'Lead conversion')!==false&&strpos($board,'Customer conversations')!==false,'actual metrics and workflow shortcuts visible');

        $check(class_exists('SparkSprint_Customers'),'customer dependency available');
        SparkSprint_Customers::register_post_type();
        foreach(array('customer A','customer B') as $label) {
            $profile=wp_insert_post(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>$title.' '.$label),true);
            $check(!is_wp_error($profile) && $profile>0,'synthetic business created');
            $customer_profiles[]=(int)$profile;
            update_post_meta($profile,SparkSprint_Customers::STATUS_META,'active');
        }
        $scoped=array_merge($fields,array('title'=>$scoped_title,'customer_id'=>(string)$customer_profiles[0]));
        $failure($invoke(array_merge($scoped,array('customer_id'=>'-1'))));
        $success($invoke($scoped));
        $posts=get_posts(array('post_type'=>SparkSprint_Campaigns::TYPE,'post_status'=>'private','title'=>$scoped_title,'numberposts'=>2));
        $check(count($posts)===1,'one scoped campaign saved'); $sid=$posts[0]->ID;
        $check($data($sid)['customer_id']===$customer_profiles[0] && (int)get_post($sid)->post_parent===$customer_profiles[0],'campaign linked to exact customer');
        $failure($invoke(array_merge($scoped,array('id'=>(string)$sid,'version'=>'1','customer_id'=>(string)$customer_profiles[1]))));
        $check($data($sid)['customer_id']===$customer_profiles[0],'campaign cannot be transferred between customers');

    } finally {
        remove_filter('wp_redirect',$redirect_handler,PHP_INT_MAX);
        remove_filter('wp_die_handler',$die_handler,PHP_INT_MAX);
        $_POST=$old_post; $_REQUEST=$old_request; $_GET=$old_get; $_SERVER['REQUEST_METHOD']=$old_method;
        foreach(array($title,$scoped_title) as $cleanup_title)
            foreach (get_posts(array('post_type'=>SparkSprint_Campaigns::TYPE,'post_status'=>'private','title'=>$cleanup_title,'posts_per_page'=>-1,'fields'=>'ids')) as $id) wp_delete_post($id,true);
        foreach($customer_profiles as $id) wp_delete_post($id,true);
    }
    echo "campaigns: ".$assertions." WordPress assertions passed.\n";
})();
