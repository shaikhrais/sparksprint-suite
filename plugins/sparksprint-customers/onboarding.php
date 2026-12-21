<?php
defined('ABSPATH') || exit;
/** Private onboarding brief, exact mapped owner and immutable submissions. */
final class SparkSprint_Customer_Onboarding {
    const META='_ss_onboarding_brief_v1';
    const SAVE='ss_onboarding_submit';
    const REVIEW='ss_onboarding_review';
    const PAGE='ss-customer-onboarding';
    const LIMIT=12;

    static function boot() {
        add_action('admin_menu',[__CLASS__,'menu']);
        add_action('admin_post_'.self::SAVE,[__CLASS__,'save_action']);
        add_action('admin_post_'.self::REVIEW,[__CLASS__,'review_action']);
        add_action('sparksprint_portal_dashboard',[__CLASS__,'portal']);
    }
    static function labels() {return [
        'goals'=>'Business goals and success measures',
        'audience'=>'Target customers and locations',
        'services'=>'Requested services and deliverables',
        'content'=>'Content themes, offers and restrictions',
        'accessibility'=>'Website accessibility, languages and usability needs',
        'dependencies'=>'Materials, decisions and dependencies'
    ];}
    static function normalize($input) {
        if(!is_array($input))return null;
        $out=[];
        foreach(self::labels() as $field=>$label){
            if(!is_string($input[$field]??null))return null;
            $v=trim(sanitize_textarea_field($input[$field]));
            if(strlen($v)>2000||(($field==='goals'||$field==='services')&&$v===''))return null;
            $out[$field]=$v;
        }
        return $out;
    }
    static function owner($business) {
        if(!is_int($business)||$business<1||!class_exists('SparkSprint_Portal'))return 0;
        $p=get_post($business);
        if(!$p||$p->post_type!==SparkSprint_Customers::POST_TYPE||!in_array($p->post_status,['private','publish'],true)||$p->post_password!=='')return 0;
        $owner=SparkSprint_Customers::exact_assigned_user($business);
        if(!$owner||!SparkSprint_Customers::eligible_user($owner)||!SparkSprint_Customers::valid_status(get_post_meta($business,SparkSprint_Customers::STATUS_META,true)))return 0;
        $u=get_user_by('id',$owner);
        if(!$u||(array)$u->roles!==['sparksprint_customer']||!user_can($u,'read')||SparkSprint_Portal::role($u)!=='customer'||array_map('intval',SparkSprint_Customers::assigned_ids((int)$owner,['private','publish'],2))!==[$business])return 0;
        return (int)$owner;
    }
    static function mapped($id) {
        return is_user_logged_in()&&self::owner($id)===(int)get_current_user_id()&&SparkSprint_Customers::current_business_id()===$id&&!current_user_can('manage_options');
    }
    static function digest($id,$version,$owner,$fields) {return hash('sha256',serialize([$id,$version,$owner,$fields]));}
    static function ledger($id) {
        if(!current_user_can('manage_options')&&!self::mapped($id))return false;
        $owner=self::owner($id);if(!$owner)return false;
        $values=get_post_meta($id,self::META,false);
        if(!$values)return [];
        if(count($values)!==1||!is_array($values[0])||count($values[0])>self::LIMIT)return false;
        $ledger=$values[0];$i=0;
        foreach($ledger as $row){
            $i++;
            if(!is_array($row)||($row['version']??null)!==$i||($row['owner']??null)!==$owner
                ||!isset($row['fields'],$row['fingerprint'])||self::normalize($row['fields'])!==$row['fields']
                ||!is_string($row['fingerprint'])||!hash_equals(self::digest($id,$i,$owner,$row['fields']),$row['fingerprint']))return false;
            $review=$row['review']??null;
            if($review!==null&&(!is_array($review)||!in_array($review['decision']??null,['approved','revision_requested'],true)
                ||($review['fingerprint']??null)!==$row['fingerprint']||!is_string($review['note']??null)))return false;
        }
        return $ledger;
    }
    static function save_revision($id,$expected,$fields) {
        if(!self::mapped($id)||!is_int($expected)||$expected<0||$expected>=self::LIMIT)return false;
        $clean=self::normalize($fields);$prior=self::ledger($id);if($clean===null||$prior===false||count($prior)!==$expected)return false;
        $owner=(int)get_current_user_id();$next=$prior;
        $next[]=['version'=>$expected+1,'owner'=>$owner,'fields'=>$clean,'fingerprint'=>self::digest($id,$expected+1,$owner,$clean),'submitted_at'=>current_time('mysql',true),'review'=>null];
        if(!$prior){
            $lock='_ss_onboarding_init_'.$id;
            if(!add_option($lock,'1','',false))return false;
            try {if(self::ledger($id)!==[])return false;return (bool)add_post_meta($id,self::META,wp_slash($next),true);}
            finally{delete_option($lock);}
        }
        return (bool)update_post_meta($id,self::META,wp_slash($next),$prior);
    }
    static function review($id,$version,$fingerprint,$decision,$note) {
        if(!current_user_can('manage_options')||!is_int($version)||!in_array($decision,['approved','revision_requested'],true)||!is_string($note))return false;
        $note=trim(sanitize_textarea_field($note));if(strlen($note)>1000||($decision==='revision_requested'&&$note===''))return false;
        $prior=self::ledger($id);if(!is_array($prior)||count($prior)!==$version||$version<1)return false;
        $last=$prior[$version-1];
        if($last['review']!==null||!is_string($fingerprint)||!hash_equals($last['fingerprint'],$fingerprint))return false;
        $next=$prior;$next[$version-1]['review']=['decision'=>$decision,'note'=>$note,'fingerprint'=>$fingerprint,'by'=>(int)get_current_user_id(),'at'=>current_time('mysql',true)];
        return (bool)update_post_meta($id,self::META,wp_slash($next),$prior);
    }
    static function field($key){return isset($_POST[$key])&&is_string($_POST[$key])?wp_unslash($_POST[$key]):'';}
    static function fail(){wp_die('Onboarding action unavailable. Reload and review the current record.','',['response'=>400]);}
    static function save_action(){
        $id=SparkSprint_Customers::current_business_id();
        $version=SparkSprint_Customers::parse_user_id(self::field('version'));
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::mapped($id)||!wp_verify_nonce(self::field('nonce'),self::SAVE.'_'.$id)||$version===null||self::field('confirm')!=='1')self::fail();
        $fields=[];foreach(self::labels() as $k=>$label)$fields[$k]=self::field($k);
        if(!self::save_revision($id,$version,$fields))self::fail();
        wp_safe_redirect(home_url('/?ss_portal=1#ss-client-onboarding'),303);exit;
    }
    static function review_action(){
        $id=SparkSprint_Customers::parse_user_id(self::field('business'));$version=SparkSprint_Customers::parse_user_id(self::field('version'));
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!current_user_can('manage_options')||!$id||!$version
            ||!wp_verify_nonce(self::field('nonce'),self::REVIEW.'_'.$id)||self::field('confirm')!=='1'
            ||!self::review($id,$version,self::field('fingerprint'),self::field('decision'),self::field('note')))self::fail();
        wp_safe_redirect(admin_url('admin.php?page='.self::PAGE.'&business='.$id),303);exit;
    }
    static function menu(){add_submenu_page('edit.php?post_type='.SparkSprint_Customers::POST_TYPE,'Client onboarding briefs','Onboarding briefs','manage_options',self::PAGE,[__CLASS__,'screen']);}
    static function state($last){return $last?($last['review']['decision']??'submitted'):'not_started';}
    static function screen(){
        if(!current_user_can('manage_options'))wp_die('Access denied.','',['response'=>403]);
        $id=isset($_GET['business'])&&is_string($_GET['business'])?SparkSprint_Customers::parse_user_id(wp_unslash($_GET['business'])):0;
        echo '<div class="wrap"><h1>Client onboarding briefs</h1><p>Review goals and scope for the exact latest submission. An approved brief is not a contract, payment or publishing authorization.</p>';
        if(!$id){
            $list=get_posts(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>['private','publish'],'numberposts'=>100,'orderby'=>'title','order'=>'ASC']);
            echo '<ul>';foreach($list as $p)if(self::owner((int)$p->ID))echo '<li><a href="'.esc_url(admin_url('admin.php?page='.self::PAGE.'&business='.$p->ID)).'">'.esc_html($p->post_title).'</a></li>';echo '</ul></div>';return;
        }
        $ledger=self::ledger($id);if(!is_array($ledger)){echo '<p>Mapping or record needs review.</p></div>';return;}
        $last=$ledger?end($ledger):null;
        printf('<h2>%s</h2><p>Status: %s · Revision %d</p>',esc_html(get_the_title($id)),esc_html(self::state($last)),count($ledger));
        if($last){
            foreach(self::labels() as $k=>$label)echo '<h3>'.esc_html($label).'</h3><p style="white-space:pre-wrap">'.esc_html($last['fields'][$k]).'</p>';
            if($last['review']===null){
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
                wp_nonce_field(self::REVIEW.'_'.$id,'nonce');
                foreach(['action'=>self::REVIEW,'business'=>$id,'version'=>$last['version'],'fingerprint'=>$last['fingerprint']] as $k=>$v)echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr((string)$v).'">';
                echo '<label>Review note <textarea name="note" maxlength="1000"></textarea></label><p><label><input type="checkbox" name="confirm" value="1" required> I reviewed this exact brief.</label></p><button class="button button-primary" name="decision" value="approved">Approve brief</button> <button class="button" name="decision" value="revision_requested">Request revision</button></form>';
            }else echo '<p>'.esc_html($last['review']['note']).'</p>';
        }
        echo '</div>';
    }
    static function portal($role){
        if($role!=='customer')return;$id=SparkSprint_Customers::current_business_id();if(!$id||!self::mapped($id))return;
        $ledger=self::ledger($id);echo '<section class="ss-portal__card" id="ss-client-onboarding"><h2>Your onboarding brief</h2><p>Save business goals and service preferences. Do not include passwords, payment or health records. Approval concerns this brief only.</p>';
        if(!is_array($ledger)){echo '<p>Record needs administrator attention.</p></section>';return;}
        $last=$ledger?end($ledger):null;printf('<p>Status: %s · Revision %d</p>',esc_html(self::state($last)),count($ledger));
        if($last&&$last['review'])echo '<p>'.esc_html($last['review']['note']).'</p>';
        if(count($ledger)>=self::LIMIT){echo '<p>Version limit reached; contact support.</p></section>';return;}
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr(self::SAVE).'"><input type="hidden" name="version" value="'.count($ledger).'">';
        wp_nonce_field(self::SAVE.'_'.$id,'nonce');
        foreach(self::labels() as $k=>$label)echo '<p><label for="ss-onboard-'.esc_attr($k).'">'.esc_html($label).'</label><br><textarea id="ss-onboard-'.esc_attr($k).'" name="'.esc_attr($k).'" maxlength="2000" rows="3" style="width:100%" '.(in_array($k,['goals','services'],true)?'required':'').'>'.esc_textarea($last['fields'][$k]??'').'</textarea></p>';
        echo '<p><label><input type="checkbox" name="confirm" value="1" required> I confirm these business preferences.</label></p><button type="submit">Submit new briefing revision</button></form></section>';
    }
}
