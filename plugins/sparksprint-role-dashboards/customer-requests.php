<?php
/** Owner-scoped, internal support requests; no customer messaging and no public ticket entry. */
defined('ABSPATH') || exit;
final class SparkSprint_Dashboard_Requests {
    const OWNER='_ssrd_customer_owner'; const BUSINESS='_ssrd_customer_business'; const SUBMISSION='_ssrd_submission_digest'; const CATEGORY='_ssrd_request_category';
    static function context() {
        if (!is_user_logged_in() || !class_exists('SparkSprint_Portal') || SparkSprint_Portal::role(wp_get_current_user())!=='customer' || !class_exists('SparkSprint_Customers') || !class_exists('SparkSprint_Support') || !post_type_exists(SparkSprint_Support::POST_TYPE)) return null;
        $profile=SparkSprint_Customers::current_business(); if (!is_array($profile) || !is_string($profile['business']??null) || trim($profile['business'])==='') return null;
        $id=(int)get_current_user_id(); $ids=SparkSprint_Customers::assigned_ids($id,['publish','private'],2);
        if (count($ids)!==1 || SparkSprint_Customers::exact_assigned_user((int)$ids[0])!==$id) return null;
        return ['user'=>$id,'business_id'=>(int)$ids[0],'business'=>$profile['business']];
    }
    static function exact($post_id,$key,$expected) { $v=get_post_meta($post_id,$key,false);return is_array($v)&&count($v)===1&&is_scalar($v[0])&&(string)$v[0]===(string)$expected; }
    static function records($c) {
        $posts=get_posts(['post_type'=>SparkSprint_Support::POST_TYPE,'post_status'=>'private','posts_per_page'=>20,'author'=>$c['user'],'meta_query'=>['relation'=>'AND',['key'=>self::OWNER,'value'=>(string)$c['user']],['key'=>self::BUSINESS,'value'=>(string)$c['business_id']]],'no_found_rows'=>true,'suppress_filters'=>true]);
        return array_values(array_filter($posts,static function($p)use($c){return $p instanceof WP_Post && $p->post_type===SparkSprint_Support::POST_TYPE && $p->post_status==='private' && $p->post_password==='' && (int)$p->post_author===$c['user'] && self::exact($p->ID,self::OWNER,$c['user']) && self::exact($p->ID,self::BUSINESS,$c['business_id']);}));
    }
    static function categories() {
        return ['support'=>'General support','new_service'=>'New service or quotation','requirements'=>'Project requirements','revision'=>'Revision request','billing'=>'Billing question','profile'=>'Business profile correction'];
    }
    static function category($id) {
        $v=get_post_meta($id,self::CATEGORY,false);
        if(count($v)===1 && is_string($v[0]) && isset(self::categories()[$v[0]]))return self::categories()[$v[0]];
        return 'General support';
    }
    static function filter_records($posts,$status,$search) {
        $valid=SparkSprint_Support::status_options();
        $search=trim($search);
        return array_values(array_filter($posts,static function($post)use($status,$search,$valid){
            $actual=get_post_meta($post->ID,SparkSprint_Support::FIELDS['status'],true);
            if(isset($valid[$status]) && $status!==$actual)return false;
            return $search==='' || stripos($post->post_title,$search)!==false || stripos(self::category($post->ID),$search)!==false;
        }));
    }
    static function render() {
        $c=self::context();if (!$c) return;
        $result=isset($_GET['ssrd_request'])&&is_string($_GET['ssrd_request'])?sanitize_key(wp_unslash($_GET['ssrd_request'])):'';
        $status_messages=['saved'=>'Request saved for the SparkSprint team. No message has been sent.','duplicate'=>'This form was already processed.','invalid'=>'Please select a request category and complete both text fields.','failed'=>'Unable to store the request. No send attempted.','too-soon'=>'Please wait briefly before submitting another request.'];
        echo '<section class="ssrd-card" id="ssrd-support"><h3>Request service or support</h3><p>Send your requirements, request a service or revision, or ask a question. The request is linked to your assigned customer profile. Do not include passwords, payment details or health information.</p>';
        if (isset($status_messages[$result])) echo '<p role="status">'.esc_html($status_messages[$result]).'</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ssrd_submit_request">';
        wp_nonce_field('ssrd_submit_request','ssrd_nonce');
        echo '<label for="ssrd-category">Request type</label><select id="ssrd-category" name="ssrd_category" required>';
        foreach(self::categories() as $key=>$label)echo '<option value="'.esc_attr($key).'">'.esc_html($label).'</option>';
        echo '</select>';
        echo '<input type="hidden" name="ssrd_submission" value="'.esc_attr(wp_generate_uuid4()).'"><label for="ssrd-subject">Subject</label><input id="ssrd-subject" name="ssrd_subject" type="text" maxlength="160" required><label for="ssrd-details">Request details</label><textarea id="ssrd-details" name="ssrd_details" rows="4" maxlength="2000" required></textarea><p><button type="submit">Submit internal request</button></p></form>';
        $status_filter='';
        if(isset($_POST['ssrd_filter_nonce'])&&is_string($_POST['ssrd_filter_nonce'])&&wp_verify_nonce(wp_unslash($_POST['ssrd_filter_nonce']),'ssrd_filter_requests')&&isset($_POST['ssrd_request_status'])&&is_string($_POST['ssrd_request_status']))$status_filter=sanitize_key(wp_unslash($_POST['ssrd_request_status']));
        $search='';
        if(isset($_POST['ssrd_filter_nonce'])&&is_string($_POST['ssrd_filter_nonce'])&&wp_verify_nonce(wp_unslash($_POST['ssrd_filter_nonce']),'ssrd_filter_requests')&&isset($_POST['ssrd_request_search'])&&is_string($_POST['ssrd_request_search']))$search=SparkSprint_Support::clean_line(wp_unslash($_POST['ssrd_request_search']),100);
        echo '<h4>My recent portal requests</h4><form method="post" action="'.esc_url(SparkSprint_Portal::url()).'#ssrd-support">'.wp_nonce_field('ssrd_filter_requests','ssrd_filter_nonce',true,false).'<label>Find by subject or category<input type="search" name="ssrd_request_search" maxlength="100" value="'.esc_attr($search).'"></label><label>Status<select name="ssrd_request_status"><option value="">All statuses</option>';
        foreach(SparkSprint_Support::status_options() as $key=>$label)echo '<option value="'.esc_attr($key).'" '.selected($status_filter,$key,false).'>'.esc_html($label).'</option>';
        echo '</select></label><button type="submit">Filter requests</button></form><div class="ssrd-table-wrap"><table class="ssrd-table"><thead><tr><th scope="col">Subject</th><th scope="col">Type</th><th scope="col">Status</th><th scope="col">Date</th></tr></thead><tbody>';
        $posts=self::filter_records(self::records($c),$status_filter,$search);foreach ($posts as $post) { $status=get_post_meta($post->ID,SparkSprint_Support::FIELDS['status'],true);$options=SparkSprint_Support::status_options();$label=is_string($status)?($options[$status]??'Unknown'):'Unknown';$kind=in_array($status,['closed','resolved'],true)?'green':'amber';echo '<tr><th scope="row">'.esc_html($post->post_title).'</th><td>'.esc_html(self::category($post->ID)).'</td><td><span class="ssrd-badge ssrd-badge--'.esc_attr($kind).'">'.esc_html($label).'</span></td><td>'.esc_html(get_the_date('', $post)).'</td></tr>'; }
        if (!$posts) echo '<tr><td colspan="4">No matching portal requests in your recent history.</td></tr>';
        echo '</tbody></table></div><small>Filters cover your latest 20 linked portal requests. Existing manually entered tickets require an explicit ownership link.</small></section>';
    }
    static function submit() {
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !($c=self::context())) wp_die('Not authorized.','',['response'=>403]);
        check_admin_referer('ssrd_submit_request','ssrd_nonce');
        $subject=isset($_POST['ssrd_subject'])&&is_string($_POST['ssrd_subject'])?SparkSprint_Support::clean_line(wp_unslash($_POST['ssrd_subject']),160):'';
        $details=isset($_POST['ssrd_details'])&&is_string($_POST['ssrd_details'])?SparkSprint_Support::clean_details(wp_unslash($_POST['ssrd_details'])):'';
        $category=isset($_POST['ssrd_category'])&&is_string($_POST['ssrd_category'])?wp_unslash($_POST['ssrd_category']):(isset($_POST['ssrd_category'])?'':'support');
        $token=isset($_POST['ssrd_submission'])&&is_string($_POST['ssrd_submission'])?wp_unslash($_POST['ssrd_submission']):'';
        if (!isset(self::categories()[$category]) || !$subject || !$details || strlen($details)>8000 || !preg_match('/^[0-9a-f-]{36}$/D',$token)) self::redirect('invalid');
        $digest=hash('sha256',$c['user'].'|'.$c['business_id'].'|'.$token);$key='ssrd_request_'.$digest;
        if (!add_option($key, time(), '', false)) self::redirect('duplicate');
        $existing=get_posts(['post_type'=>SparkSprint_Support::POST_TYPE,'post_status'=>'private','author'=>$c['user'],'meta_key'=>self::SUBMISSION,'meta_value'=>$digest,'fields'=>'ids','posts_per_page'=>1,'no_found_rows'=>true,'suppress_filters'=>true]);
        if ($existing) {delete_option($key);self::redirect('duplicate');}
        $rate_key='ssrd_customer_rate_'.$c['user'];
        if (get_transient($rate_key)) {delete_option($key);self::redirect('too-soon');}
        set_transient($rate_key,1,20);
        // The server derives ownership; clients cannot specify another business or ticket.
        $meta=[self::OWNER=>$c['user'],self::BUSINESS=>$c['business_id'],self::SUBMISSION=>$digest,self::CATEGORY=>$category,SparkSprint_Support::FIELDS['reference']=>self::categories()[$category],SparkSprint_Support::FIELDS['business']=>$c['business'],SparkSprint_Support::FIELDS['details']=>$details,SparkSprint_Support::FIELDS['status']=>'new',SparkSprint_Support::FIELDS['severity']=>'normal',SparkSprint_Support::FIELDS['assignee']=>0];
        $post=wp_insert_post(wp_slash(['post_type'=>SparkSprint_Support::POST_TYPE,'post_status'=>'private','post_title'=>$subject,'post_author'=>$c['user'],'meta_input'=>$meta]),true);
        if (is_wp_error($post)||!$post) {delete_option($key);self::redirect('failed');}
        if (!self::exact($post,self::OWNER,$c['user'])||!self::exact($post,self::BUSINESS,$c['business_id'])||!self::exact($post,self::SUBMISSION,$digest)||!self::exact($post,self::CATEGORY,$category)) self::redirect('failed');
        delete_option($key);self::redirect('saved');
    }
    static function redirect($status) {wp_safe_redirect(add_query_arg('ssrd_request',$status,SparkSprint_Portal::url()).'#ssrd-support',303);exit;}
}
add_action('admin_post_ssrd_submit_request',['SparkSprint_Dashboard_Requests','submit']);
