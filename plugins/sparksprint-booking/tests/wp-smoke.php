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

    SparkSprint_Booking::register_type();
    $type=get_post_type_object('ss_consultation');
    $check($type && !$type->public && !$type->show_in_rest && $type->cap->edit_posts==='manage_options','consultation type secured');
    $check(shortcode_exists('sparksprint_consultation'),'consultation shortcode registered');
    $form=do_shortcode('[sparksprint_consultation]');
    $check(strpos($form,'ss_booking_nonce')!==false && strpos($form,'contact_consent')!==false && strpos($form,'marketing_consent')===false,'consent-aware form renders');
    $old_post=$_POST; $old_get=$_GET; $old_request=$_REQUEST; $old_method=$_SERVER['REQUEST_METHOD'] ?? 'GET'; $old_remote=$_SERVER['REMOTE_ADDR'] ?? null;
    $email='synthetic-'.wp_generate_uuid4().'@example.invalid';
    $redirect_handler=static function($location,$status) { throw new RuntimeException('SS_REDIRECT:'.$status.':'.$location); };
    add_filter('wp_redirect',$redirect_handler,PHP_INT_MAX,2);
    $signals=[];
    $conversions=[];
    $conversion_capture=static function($type,$service)use(&$conversions){$conversions[]=[$type,$service];};
    $capture=static function($type) use (&$signals) { $signals[]=$type; };
    add_action('sparksprint_public_lead_saved',$capture);
    add_action('sparksprint_public_conversion_created',$conversion_capture,10,2);
    $invoke=static function($fields) {
        $_SERVER['REQUEST_METHOD']='POST';
        $_SERVER['REMOTE_ADDR']=''; // Avoid altering shared IP-rate test data.
        $_POST=wp_slash($fields);
        $_REQUEST=$_POST;
        try { do_action('admin_post_ss_consultation_request'); }
        catch (RuntimeException $e) { if (strpos($e->getMessage(),'SS_REDIRECT:303:')===0) return $e->getMessage(); throw $e; }
        throw new RuntimeException('Expected booking redirect.');
    };
    try {
        $fields=array('ss_booking_nonce'=>wp_create_nonce('ss_consultation_request'),'business'=>'Synthetic consultation','email'=>$email,'preferred_date'=>'','preferred_time'=>'any','contact_consent'=>'1','website_confirm'=>'');
        $check(strpos($invoke(array_merge($fields,array('contact_consent'=>'0'))),'ss_booking_result=invalid')!==false,'missing consent rejected');
        $check($signals===[]&&$conversions===[],'invalid request did not signal a conversion');
        $check(strpos($invoke(array_merge($fields,array('website_confirm'=>'filled'))),'ss_booking_result=received')!==false,'honeypot generic response');
        $check($signals===[]&&$conversions===[],'honeypot did not signal a conversion');
        $check(strpos($invoke($fields),'ss_booking_result=received')!==false,'consented request received');
        $check($signals===['consultation_request']&&$conversions===[['consultation_request','']],'new consultation signals once with no personal data');
        $posts=get_posts(array('post_type'=>'ss_consultation','post_status'=>'private','meta_key'=>'_ss_book_email','meta_value'=>$email,'numberposts'=>2));
        $check(count($posts)===1,'one private consultation stored');
        $id=$posts[0]->ID;
        $check(get_post_meta($id,'_ss_book_status',true)==='new' && get_post_meta($id,'_ss_book_consent',true)==='1','stored consent and pending status');
        $check(strpos($invoke($fields),'ss_booking_result=retry')!==false,'repeat request throttled');
        $check($signals===['consultation_request']&&$conversions===[['consultation_request','']],'repeat consultation does not signal');
        $_POST=wp_slash(array('ss_booking_edit_nonce'=>wp_create_nonce('ss_booking_edit_'.$id),'ss_book_status'=>'scheduled','ss_book_appointment'=>''));
        SparkSprint_Booking::save($id,get_post($id));
        $check(get_post_meta($id,'_ss_book_status',true)==='new','cannot schedule without date');
        $_POST=wp_slash(array('ss_booking_edit_nonce'=>wp_create_nonce('ss_booking_edit_'.$id),'ss_book_status'=>'scheduled','ss_book_appointment'=>'2027-01-01T12:30'));
        SparkSprint_Booking::save($id,get_post($id));
        $check(get_post_meta($id,'_ss_book_status',true)==='scheduled' && get_post_meta($id,'_ss_book_appointment',true)==='2027-01-01T12:30','manual schedule persisted');
        $export=SparkSprint_Booking::export_data($email);
        $check(count($export['data'])===1 && $export['done'],'privacy export includes only matching record');
        $erased=SparkSprint_Booking::erase_data($email);
        $check($erased['items_removed'] && !get_post($id),'privacy erase removes matching record');
    } finally {
        remove_filter('wp_redirect',$redirect_handler,PHP_INT_MAX);
        remove_action('sparksprint_public_lead_saved',$capture);
        remove_action('sparksprint_public_conversion_created',$conversion_capture,10);
        $_POST=$old_post; $_GET=$old_get; $_REQUEST=$old_request; $_SERVER['REQUEST_METHOD']=$old_method;
        if ($old_remote===null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR']=$old_remote;
        delete_transient('ss_book_em_'.substr(hash_hmac('sha256',strtolower($email),wp_salt('nonce')),0,40));
        foreach (get_posts(array('post_type'=>'ss_consultation','post_status'=>'private','meta_key'=>'_ss_book_email','meta_value'=>$email,'numberposts'=>-1,'fields'=>'ids')) as $id) wp_delete_post($id,true);
    }
    echo "booking: ".$assertions." WordPress assertions passed.\n";
})();

