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

    } finally {
        remove_filter('wp_redirect',$redirect_handler,PHP_INT_MAX);
        remove_filter('wp_die_handler',$die_handler,PHP_INT_MAX);
        $_POST=$old_post; $_REQUEST=$old_request; $_GET=$old_get; $_SERVER['REQUEST_METHOD']=$old_method;
        foreach (get_posts(array('post_type'=>SparkSprint_Campaigns::TYPE,'post_status'=>'private','title'=>$title,'posts_per_page'=>-1,'fields'=>'ids')) as $id) wp_delete_post($id,true);
    }
    echo "campaigns: ".$assertions." WordPress assertions passed.\n";
})();
