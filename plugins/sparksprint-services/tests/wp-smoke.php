<?php
/** Integration smoke test: run only in the isolated SparkSprint CI WordPress. */
if (PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || !SPARKSPRINT_SYNTHETIC_CI ||
    !defined('ABSPATH') || wp_get_environment_type() !== 'local') {
    throw new RuntimeException('Refusing non-disposable WordPress execution.');
}
(function () {
    $assert = static function ($condition, $description) {
        if (!$condition) { throw new RuntimeException('FAIL: ' . $description); }
        echo "PASS: $description\n";
    };
    $admin = get_current_user_id();
    $landing=do_shortcode('[sparksprint_social_landing]');
    $assert(strpos($landing,'ss-social-landing')!==false && strpos($landing,'ss-social-inquiry')!==false && strpos($landing,'ORIGINAL CONCEPT WORK')!==false && strpos($landing,'{{asset}}')===false,'Social landing uses actual scoped assets and inquiry section');
    $assert(strpos($landing,'name="ss_social_plan"')!==false && strpos($landing,'reply_consent')!==false,'Social inquiry delegates to genuine consent-aware CRM form');
    $assert(current_user_can('manage_options'), 'Synthetic administrator available');
    $suffix = substr(str_replace('-', '', wp_generate_uuid4()), 0, 12);
    $posts = [];
    $users = [];
    require_once ABSPATH . 'wp-admin/includes/user.php';
    $make_user = static function () use (&$users, $suffix, $assert) {
        $login = 'ss-' . $suffix . '-' . count($users);
        $id = wp_insert_user(['user_login'=>$login,'user_pass'=>wp_generate_password(),'user_email'=>$login.'@example.invalid','role'=>'subscriber']);
        $assert(!is_wp_error($id) && $id, 'Create synthetic subscriber');
        $users[]=(int)$id;
        return (int)$id;
    };


    SparkSprint_Services::register_post_type();
    $type=get_post_type_object(SparkSprint_Services::POST_TYPE);
    $assert($type && !$type->public && !$type->show_in_rest && $type->cap->edit_posts==='manage_options','Service records are native private types with admin-only editing');
    $original_post=$_POST;
    $title='Synthetic-Package-'.$suffix;
    $draft_title='Draft-Package-'.$suffix;
    $create=static function($title,$status)use(&$posts,$assert){
        $id=wp_insert_post(['post_type'=>SparkSprint_Services::POST_TYPE,'post_status'=>$status,
            'post_title'=>$title,'post_content'=>'Synthetic deliverables'],true);
        $assert(!is_wp_error($id) && $id,'Create synthetic service package');
        $posts[]=(int)$id;return (int)$id;
    };
    $save=static function($id,$price,$nonce=true) {
        $_POST=wp_slash(['ss_services_nonce'=>$nonce?wp_create_nonce('ss_services_save_'.$id):'invalid',
            'ss_services_price'=>$price,'ss_services_cadence'=>'monthly']);
        do_action('save_post_'.SparkSprint_Services::POST_TYPE,$id,get_post($id));
    };
    try {
        $published=$create($title,'publish');$draft=$create($draft_title,'draft');
        $save($published,'299.95');$save($draft,'599.00');
        $assert((int)get_post_meta($published,SparkSprint_Services::PRICE_META,true)===29995,'Real service save hook persists exact cents');
        $html=do_shortcode('[sparksprint_services]');
        $assert(strpos($html,$title)!==false && strpos($html,'299.95')!==false && strpos($html,$draft_title)===false,'Real catalog shortcode shows priced published package only');
        $save($published,'500.00',false);
        $assert((int)get_post_meta($published,SparkSprint_Services::PRICE_META,true)===29995,'Invalid nonce preserves stored price');
        $subscriber=$make_user();wp_set_current_user($subscriber);
        $save($published,'500.00');
        $assert((int)get_post_meta($published,SparkSprint_Services::PRICE_META,true)===29995,'Subscriber cannot alter price through save hook');
        wp_set_current_user($admin);
        $save($published,'2e3');
        remove_filter('redirect_post_location',['SparkSprint_Services','invalid_price_redirect']);
        $assert((int)get_post_meta($published,SparkSprint_Services::PRICE_META,true)===29995,'Invalid amount preserves stored price');
        // Real native customer-service workflow; only fictional disposable records.
        $_POST=[];
        SparkSprint_Service_Requests::register();
        $owners=[];
        foreach(['alpha','beta'] as $label){
            $uid=wp_insert_user(['user_login'=>'service-'.$label.'-'.$suffix,'user_pass'=>wp_generate_password(),'role'=>'sparksprint_customer']);
            $assert(!is_wp_error($uid)&&$uid,'Mapped synthetic customer');$users[]=(int)$uid;$owners[]=(int)$uid;
            $biz=wp_insert_post(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Synthetic '.$label,
              'meta_input'=>[SparkSprint_Customers::USER_META=>(string)$uid,SparkSprint_Customers::STATUS_META=>'active']],true);
            $assert(!is_wp_error($biz)&&$biz,'Mapped synthetic business');$posts[]=(int)$biz;
        }
        $offer=SparkSprint_Service_Requests::offer($published);
        $assert($offer&&$offer['snapshot']['price_cents']===29995,'Exact current offer captured');
        wp_set_current_user($owners[0]);
        $assert(!SparkSprint_Service_Requests::submit($published,str_repeat('0',64),'Synthetic'),'Stale offer refused');
        $rid=SparkSprint_Service_Requests::submit($published,$offer['fingerprint'],'Synthetic scope question');
        $assert($rid>0,'Native private service request persisted');$posts[]=$rid;
        $assert(SparkSprint_Service_Requests::read($rid)['snapshot']===$offer['snapshot'],'Immutable captured offer');
        $assert(!SparkSprint_Service_Requests::submit($published,$offer['fingerprint'],'Duplicate'),'Duplicate active request refused');
        wp_set_current_user($owners[1]);
        $assert(SparkSprint_Service_Requests::read($rid)===null,'Unrelated customer cannot see request');
        wp_set_current_user($admin);
        $assert(SparkSprint_Service_Requests::review($rid,1,'review','Synthetic quote review'),'Administrator review persisted');
        $assert(!SparkSprint_Service_Requests::review($rid,1,'declined','Stale decision'),'Stale review refused');
        wp_set_current_user($owners[0]);
        $assert(SparkSprint_Service_Requests::read($rid)['status']==='review','Customer sees own current review');
        wp_set_current_user($admin);
        $_POST=[];
        wp_update_post(['ID'=>$published,'post_password'=>'SYNTHETIC-TEST']);
        $assert(strpos(do_shortcode('[sparksprint_services]'),$title)===false,'Password-protected published package omitted');

    } finally {
        $_POST=$original_post;
        wp_set_current_user($admin);
        foreach(array_reverse($posts) as $post) {wp_delete_post($post,true);}
        foreach($users as $user) {wp_delete_user($user);}
    }
})();
