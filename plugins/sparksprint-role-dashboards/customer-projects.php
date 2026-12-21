<?php
/** Explicit administrator-approved customer-facing project summaries. */
defined('ABSPATH') || exit;
final class SparkSprint_Customer_Projects {
    const KEY='_ssrd_customer_project_share';
    static function owner() {
        if(!is_user_logged_in() || !class_exists('SparkSprint_Portal') || SparkSprint_Portal::role(wp_get_current_user())!=='customer' || !class_exists('SparkSprint_Customers')) return null;
        $uid=(int)get_current_user_id();
        $ids=SparkSprint_Customers::assigned_ids($uid,['publish','private'],2);
        if(count($ids)!==1 || !SparkSprint_Customers::current_business() || SparkSprint_Customers::exact_assigned_user((int)$ids[0])!==$uid) return null;
        return ['user'=>$uid,'business'=>(int)$ids[0]];
    }
    static function valid($share,$owner): bool {
        return is_array($share) && is_array($owner) && ($share['user']??null)===$owner['user'] && ($share['business']??null)===$owner['business'] && is_string($share['title']??null) && trim($share['title'])!=='' && is_string($share['summary']??null);
    }
    static function statuses() {return ['not_provided'=>'Not provided','planned'=>'Planned','active'=>'In progress','review'=>'Awaiting review','completed'=>'Completed','on_hold'=>'On hold','cancelled'=>'Cancelled'];}
    static function progress($value) {return is_string($value)&&preg_match('/^(0|[1-9][0-9]?|100)$/D',$value)?(int)$value:null;}
    static function boxes() {
        add_meta_box('ssrd_customer_project','Customer-visible project summary',[__CLASS__,'box'],'ss_delivery_project');
    }
    static function box($post) {
        if(!current_user_can('manage_options')||!current_user_can('edit_post',$post->ID))return;
        $v=get_post_meta($post->ID,self::KEY,true);if(!is_array($v))$v=[];
        wp_nonce_field('ssrd_project_share_'.$post->ID,'ssrd_project_nonce');
        echo '<p>Optional: explicitly share a customer-safe summary. Internal scope and task notes are never shared. Enter 0 to revoke access.</p><p><label>Customer business ID <input type="number" min="0" name="ssrd_business" value="'.esc_attr((string)($v['business']??0)).'"></label></p><p><label>Customer-visible title <input name="ssrd_title" maxlength="160" value="'.esc_attr($v['title']??'').'"></label></p><p><label>Customer-visible summary <textarea name="ssrd_summary" maxlength="1000">'.esc_textarea($v['summary']??'').'</textarea></label></p>';
        echo '<p><label>Customer-visible status <select name="ssrd_project_status">';
        foreach(self::statuses() as $key=>$label)echo '<option value="'.esc_attr($key).'" '.selected($v['status']??'not_provided',$key,false).'>'.esc_html($label).'</option>';
        echo '</select></label></p><p><label>Customer-visible progress % (optional) <input type="number" min="0" max="100" name="ssrd_project_progress" value="'.esc_attr(is_int($v['progress']??null)?(string)$v['progress']:'').'"></label></p><p>Progress is explicitly entered by an administrator, not inferred from private work records.</p>';
    }
    static function field($key) {return isset($_POST[$key])&&is_string($_POST[$key])?wp_unslash($_POST[$key]):'';}
    static function save($id,$post) {
        if($post->post_type!=='ss_delivery_project'||wp_is_post_revision($id)||wp_is_post_autosave($id)||!current_user_can('manage_options')||!current_user_can('edit_post',$id)||!wp_verify_nonce(self::field('ssrd_project_nonce'),'ssrd_project_share_'.$id))return;
        $raw=self::field('ssrd_business');if($raw==='0'){delete_post_meta($id,self::KEY);return;}
        if(!preg_match('/^[1-9][0-9]*$/D',$raw)||!class_exists('SparkSprint_Customers'))return;
        $business=(int)$raw;$p=get_post($business);if(!$p||$p->post_type!==SparkSprint_Customers::POST_TYPE||!in_array($p->post_status,['private','publish'],true))return;
        $uid=SparkSprint_Customers::exact_assigned_user($business);
        $u=$uid?get_user_by('id',$uid):null;
        if(!$u||!class_exists('SparkSprint_Portal')||SparkSprint_Portal::role($u)!=='customer'||array_map('intval',SparkSprint_Customers::assigned_ids($uid,['private','publish'],2))!==[$business])return;
        $title=sanitize_text_field(self::field('ssrd_title'));$summary=sanitize_textarea_field(self::field('ssrd_summary'));
        if(!$title||strlen($title)>160||strlen($summary)>1000)return;
        $status=self::field('ssrd_project_status');$raw_progress=self::field('ssrd_project_progress');
        if($status==='' )$status='not_provided';
        if(!isset(self::statuses()[$status])||($raw_progress!==''&&self::progress($raw_progress)===null))return;
        update_post_meta($id,self::KEY,wp_slash(['user'=>(int)$uid,'business'=>$business,'title'=>$title,'summary'=>$summary,'status'=>$status,'progress'=>self::progress($raw_progress)]));
    }
    static function render() {
        $owner=self::owner();if(!$owner||!class_exists('SparkSprint_Delivery_Projects'))return;
        // Bounded scan of explicitly shared records; never render internal record contents.
        $posts=get_posts(['post_type'=>'ss_delivery_project','post_status'=>'private','numberposts'=>101,'meta_key'=>self::KEY,'orderby'=>'ID','order'=>'DESC']);
        echo '<section class="ssrd-card" id="ssrd-projects"><h3>My project updates</h3><p>Only project summaries approved for your account are listed.</p><div class="ssrd-table-wrap"><table class="ssrd-table" data-ss-record-table="My projects" data-ss-record-columns="0,1,2"><thead><tr><th>Project</th><th>Status</th><th>Progress</th><th>Update</th></tr></thead><tbody>';
        $n=0;foreach(array_slice($posts,0,100) as $post){
            $values=get_post_meta($post->ID,self::KEY,false);
            if($post->post_type!=='ss_delivery_project'||$post->post_status!=='private'||$post->post_password!==''||count($values)!==1||!self::valid($values[0],$owner))continue;
            $v=$values[0];$n++;$status=is_string($v['status']??null)?(self::statuses()[$v['status']]??'Not provided'):'Not provided';
            $progress=$v['progress']??null;$bar=is_int($progress)&&$progress>=0&&$progress<=100?'<progress max="100" value="'.$progress.'"></progress> '.$progress.'%':'Not provided';
            echo '<tr><th scope="row">'.esc_html($v['title']).'</th><td>'.esc_html($status).'</td><td>'.$bar.'</td><td>'.esc_html($v['summary']).'</td></tr>';
        }
        if(!$n)echo '<tr><td colspan="4">No approved project summaries in this view.</td></tr>';
        echo '</tbody></table></div>';
        if(count($posts)>100)echo '<p>Only the most recent 100 shared records are checked in this view.</p>';
        echo '</section>';
    }
}
add_action('add_meta_boxes',[SparkSprint_Customer_Projects::class,'boxes']);
add_action('save_post_ss_delivery_project',[SparkSprint_Customer_Projects::class,'save'],10,2);
