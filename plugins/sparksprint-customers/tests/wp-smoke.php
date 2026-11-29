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


    SparkSprint_Customers::register_post_type();
    $type=get_post_type_object(SparkSprint_Customers::POST_TYPE);
    $assert($type && !$type->public && !$type->show_in_rest && $type->cap->edit_posts==='manage_options','Customer businesses have no public routes or non-admin edit capability');
    $original_post=$_POST;
    $titleA='Synthetic-Business-A-'.$suffix;$titleB='Synthetic-Business-B-'.$suffix;
    $create=static function($title)use(&$posts,$assert){
        $id=wp_insert_post(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>$title],true);
        $assert(!is_wp_error($id) && $id,'Create synthetic private business');
        $posts[]=(int)$id;return (int)$id;
    };
    $assign=static function($id,$owner,$status='active',$nonce=true) {
        $_POST=wp_slash(['ss_customer_nonce'=>$nonce?wp_create_nonce('ss_customer_save_'.$id):'invalid',
            'ss_customer_user_id'=>(string)$owner,'ss_customer_status'=>$status,'ss_customer_service'=>'Synthetic website support']);
        do_action('save_post_'.SparkSprint_Customers::POST_TYPE,$id,get_post($id));
    };
    try {
        $a=$make_user();$b=$make_user();
        $pa=$create($titleA);$pb=$create($titleB);
        $assign($pa,$a);$assign($pb,$b);
        $assert((int)get_post_meta($pa,SparkSprint_Customers::USER_META,true)===$a &&
            (int)get_post_meta($pb,SparkSprint_Customers::USER_META,true)===$b,'Admin save hooks persist business ownership');
        wp_set_current_user(0);
        $html=do_shortcode('[sparksprint_customer]');
        $assert(strpos($html,$titleA)===false && strpos($html,$titleB)===false,'Anonymous shortcode reveals no business');
        $assert(SparkSprint_Customers::current_business_id()===0,'Anonymous resolves no business ID');
        wp_set_current_user($a);
        $html=do_shortcode('[sparksprint_customer user_id="'.$b.'" id="'.$pb.'"]');
        $assert(strpos($html,$titleA)!==false && strpos($html,$titleB)===false,'Customer A sees own private business despite injected shortcode attributes');
        $assert(SparkSprint_Customers::current_business_id()===$pa,'Customer A resolves own canonical business ID');
        $assign($pa,$b);
        $assert((int)get_post_meta($pa,SparkSprint_Customers::USER_META,true)===$a,'Customer cannot reassign ownership through save hook');
        wp_set_current_user($b);
        $html=do_shortcode('[sparksprint_customer]');
        $assert(strpos($html,$titleB)!==false && strpos($html,$titleA)===false,'Customer B sees only own business');
        $assert(SparkSprint_Customers::current_business_id()===$pb,'Customer B resolves own canonical business ID');
        wp_set_current_user($admin);
        $assign($pa,$b,'active',false);
        $assert((int)get_post_meta($pa,SparkSprint_Customers::USER_META,true)===$a,'Invalid nonce preserves owner');
        $assign($pa,$b);
        remove_filter('redirect_post_location',['SparkSprint_Customers','invalid_redirect']);
        $assert((int)get_post_meta($pa,SparkSprint_Customers::USER_META,true)===$a,'Conflicting owner rejected');
        $assign($pa,'');
        wp_set_current_user($a);
        $assert(strpos(do_shortcode('[sparksprint_customer]'),$titleA)===false,'Clearing owner revokes access');
        $assert(SparkSprint_Customers::current_business_id()===0,'Clearing owner revokes canonical business ID');

    } finally {
        $_POST=$original_post;
        wp_set_current_user($admin);
        foreach(array_reverse($posts) as $post) {wp_delete_post($post,true);}
        foreach($users as $user) {wp_delete_user($user);}
    }
})();
