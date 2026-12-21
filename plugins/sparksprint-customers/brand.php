<?php
defined('ABSPATH') || exit;

/** Bounded, private, customer-owned brand revisions; no WP media attachments. */
final class SparkSprint_Customer_Brand {
    const META = '_ss_brand_revisions_v1';
    const ACTION = 'ss_customer_brand_save';
    const APPROVE = 'ss_customer_brand_approve';
    const LIMIT = 20;
    const LOGO_LIMIT = 96000;

    public static function boot() {
        add_action('admin_post_'.self::ACTION, array(__CLASS__,'save_action'));
        add_action('admin_post_'.self::APPROVE, array(__CLASS__,'approve_action'));
        add_action('admin_menu', array(__CLASS__,'menu'));
        add_shortcode('sparksprint_customer_brand', array(__CLASS__,'shortcode'));
    }
    private static function mapped($id) {
        return is_user_logged_in() && !current_user_can('manage_options')
            && in_array('sparksprint_customer', (array)wp_get_current_user()->roles, true)
            && SparkSprint_Customers::current_business_id() === $id;
    }
    private static function available($id) {
        if (!is_int($id)||$id<1||!is_user_logged_in()) return false;
        $p=get_post($id);
        return $p && $p->post_type===SparkSprint_Customers::POST_TYPE
            && in_array($p->post_status,array('private','publish'),true) && $p->post_password===''
            && (current_user_can('manage_options')||self::mapped($id));
    }
    public static function validate_logo($bytes) {
        if (!is_string($bytes)||strlen($bytes)>self::LOGO_LIMIT||$bytes==='') return null;
        $info=@getimagesizefromstring($bytes);
        if (!$info||!in_array($info['mime'],array('image/png','image/jpeg','image/webp'),true)
            ||$info[0]<1||$info[1]<1||$info[0]>2048||$info[1]>2048) return null;
        return array('mime'=>$info['mime'],'bytes'=>base64_encode($bytes),'sha256'=>hash('sha256',$bytes));
    }
    public static function normalize($profile) {
        if (!is_array($profile)) return null;
        $out=array();
        foreach(array('primary','secondary','accent') as $key) {
            if(!is_string($profile[$key]??null)||!preg_match('/^#[a-fA-F0-9]{6}$/D',$profile[$key])) return null;
            $out[$key]=strtolower($profile[$key]);
        }
        foreach(array('font'=>120,'tone'=>240,'creative'=>1000) as $key=>$limit) {
            if(!is_string($profile[$key]??null)) return null;
            $value=sanitize_textarea_field($profile[$key]);
            if(strlen($value)>$limit) return null;
            $out[$key]=$value;
        }
        $logo=$profile['logo']??null;
        if($logo!==null) {
            if(!is_array($logo)||!is_string($logo['bytes']??null)||strlen($logo['bytes'])>128000) return null;
            $bytes=base64_decode($logo['bytes'],true);
            if($bytes===false||self::validate_logo($bytes)!==$logo) return null;
        }
        $out['logo']=$logo;
        return $out;
    }
    private static function fingerprint($id,$revision,$owner,$profile) {
        return hash('sha256',wp_json_encode(array('business'=>$id,'revision'=>$revision,'owner'=>$owner,'profile'=>$profile)));
    }
    /** Return null for missing, false for malformed. Every revision and approval binds the saved bytes. */
    private static function ledger($id) {
        $rows=get_post_meta($id,self::META,false);
        if(count($rows)===0) return null;
        if(count($rows)!==1||!is_array($rows[0])||!count($rows[0])||count($rows[0])>self::LIMIT) return false;
        $ledger=$rows[0];$prev=0;
        foreach($ledger as $rev) {
            ++$prev;
            if(!is_array($rev)||($rev['revision']??null)!==$prev||!is_int($rev['owner']??null)||$rev['owner']<1
                ||!is_string($rev['saved_at']??null)||!isset($rev['profile'])||self::normalize($rev['profile'])!==$rev['profile']
                ||($rev['fingerprint']??null)!==self::fingerprint($id,$prev,$rev['owner'],$rev['profile'])
                ||!array_key_exists('approval',$rev)) return false;
            $a=$rev['approval'];
            if($a!==null&&(!is_array($a)||($a['fingerprint']??null)!==$rev['fingerprint']
                ||!is_int($a['actor']??null)||$a['actor']<1||!is_string($a['at']??null))) return false;
        }
        return $ledger;
    }
    private static function latest($ledger) {return $ledger?end($ledger):null;}
    public static function state($id) {
        if(!self::available($id)) return 'unavailable';
        $v=self::ledger($id);
        if($v===false) return 'invalid';
        if($v===null) return 'missing';
        $last=self::latest($v);
        $owner=SparkSprint_Customers::exact_assigned_user($id);
        if(!$owner||$last['owner']!==$owner) return 'invalid';
        return $last['approval']===null?'pending':'approved';
    }
    public static function approved_fingerprint($id) {
        if(!self::available($id)) return '';
        $ledger=self::ledger($id);
        if(!is_array($ledger)) return '';
        $last=self::latest($ledger);
        $owner=SparkSprint_Customers::exact_assigned_user($id);
        return $owner && $last['owner']===$owner && $last['approval']!==null ? $last['fingerprint'] : '';
    }
    /** Called only from authenticated, nonce-checked form handler. Exact old ledger compare prevents stale overwrites. */
    public static function save_revision($id,$expected,$profile) {
        if(!self::mapped($id)||!is_int($expected)||$expected<0) return false;
        $prior=self::ledger($id); $clean=self::normalize($profile);
        if($prior===false||$clean===null||count($prior??array())!==$expected||$expected>=self::LIMIT) return false;
        $owner=(int)get_current_user_id();
        if($prior&&self::latest($prior)['owner']!==$owner) return false;
        $revision=$expected+1;
        $next=$prior??array();
        $next[]=array('revision'=>$revision,'owner'=>$owner,'saved_at'=>current_time('mysql',true),
            'profile'=>$clean,'fingerprint'=>self::fingerprint($id,$revision,$owner,$clean),'approval'=>null);
        if($prior===null) {
            $lock='_ss_brand_initialize_'.$id;
            if(!add_option($lock,'1','','no')) return false; // Unique option key guards simultaneous initialization.
            try {
                if(self::ledger($id)!==null) return false;
                return (bool)add_post_meta($id,self::META,wp_slash($next),true);
            } finally {delete_option($lock);}
        }
        return (bool)update_post_meta($id,self::META,wp_slash($next),$prior);
    }
    /** Administrator must review the latest exact revision, not an earlier profile. */
    public static function approve_revision($id,$expected,$fingerprint) {
        if(!self::available($id)||!current_user_can('manage_options')||self::state($id)!=='pending') return false;
        $prior=self::ledger($id);$last=self::latest($prior);
        if(!is_int($expected)||$last['revision']!==$expected||!is_string($fingerprint)||!hash_equals($last['fingerprint'],$fingerprint)) return false;
        $next=$prior;
        $next[count($next)-1]['approval']=array('actor'=>(int)get_current_user_id(),'at'=>current_time('mysql',true),'fingerprint'=>$fingerprint);
        return (bool)update_post_meta($id,self::META,wp_slash($next),$prior);
    }
    private static function post($key) {return isset($_POST[$key])&&is_string($_POST[$key])?wp_unslash($_POST[$key]):'';}
    private static function fail() {wp_die('Brand preferences were not saved. Reload the workspace and try again or contact support.','',array('response'=>400));}
    public static function save_action() {
        $id=SparkSprint_Customers::current_business_id();
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::mapped($id)||$id<1
            ||!wp_verify_nonce(self::post('brand_nonce'),self::ACTION.'_'.$id)) self::fail();
        $expected=SparkSprint_Customers::parse_user_id(self::post('revision'));
        $prior=self::ledger($id);
        if($prior===false||$expected===null) self::fail();
        $last=self::latest($prior);
        $profile=array();
        foreach(array('primary','secondary','accent','font','tone','creative') as $k) $profile[$k]=self::post($k);
        $profile['logo']=$last['profile']['logo']??null;
        $file=$_FILES['brand_logo']??null;
        if(self::post('remove_logo')==='1') $profile['logo']=null;
        if($file!==null) {
            if(!is_array($file)||!is_int($file['error']??null)) self::fail();
            if($file['error']!==UPLOAD_ERR_NO_FILE) {
                if($file['error']!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])
                    ||!is_int($file['size']??null)||$file['size']>self::LOGO_LIMIT||self::post('remove_logo')==='1') self::fail();
                $bytes=file_get_contents($file['tmp_name'],false,null,0,self::LOGO_LIMIT+1);
                $profile['logo']=self::validate_logo($bytes); if(!$profile['logo']) self::fail();
            }
        }
        if(!self::save_revision($id,$expected,$profile)) self::fail();
        wp_safe_redirect(home_url('/?ss_portal=1&ss_brand_saved=1#ss-portal-brand'),303);exit;
    }
    public static function approve_action() {
        $id=SparkSprint_Customers::parse_user_id(self::post('business'));
        $rev=SparkSprint_Customers::parse_user_id(self::post('revision'));
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!$id||!$rev||!current_user_can('manage_options')
            ||!wp_verify_nonce(self::post('brand_nonce'),self::APPROVE.'_'.$id)||self::post('confirm')!=='1'
            ||!self::approve_revision($id,$rev,self::post('fingerprint'))) self::fail();
        wp_safe_redirect(admin_url('admin.php?page=ss-customer-brand&business='.$id),303);exit;
    }
    private static function render_profile($profile) {
        if($profile['logo']) {
            $l=$profile['logo'];printf('<img class="ss-brand-logo" alt="Saved customer logo" src="data:%s;base64,%s">',esc_attr($l['mime']),esc_attr($l['bytes']));
        } else echo '<p>No logo saved.</p>';
        echo '<div class="ss-brand-palette">';
        foreach(array('primary','secondary','accent') as $key) printf('<span><i style="background:%s" aria-hidden="true"></i>%s: %s</span>',esc_attr($profile[$key]),esc_html(ucfirst($key)),esc_html($profile[$key]));
        echo '</div>';
    }
    private static function text_fields($profile) {
        foreach(array('font'=>'Font preferences','tone'=>'Tone of voice','creative'=>'Creative preferences') as $key=>$label)
            printf('<label>%s<textarea name="%s" maxlength="%d">%s</textarea></label>',esc_html($label),esc_attr($key),$key==='creative'?1000:($key==='tone'?240:120),esc_textarea($profile[$key]));
    }
    public static function shortcode() {
        $id=SparkSprint_Customers::current_business_id();
        if(!$id||!self::mapped($id)) return '';
        $state=self::state($id);$last=self::latest(self::ledger($id));
        ob_start();
        echo '<section class="ss-brand-profile" aria-label="Brand preferences"><h2>Your brand preferences</h2>';
        if($state==='invalid'){echo '<p>Brand profile needs administrator attention.</p></section>';return ob_get_clean();}
        $profile=$last['profile']??array('primary'=>'#4632da','secondary'=>'#3d4459','accent'=>'#06d9fa','font'=>'','tone'=>'','creative'=>'','logo'=>null);
        printf('<p>Brand review: %s. Revision %d.</p>',esc_html($state),$last['revision']??0);
        echo '<p>Saved preferences do not authorize publication. A staff review of the current revision is required.</p>';
        if($last) self::render_profile($profile);
        if(($last['revision']??0)>=self::LIMIT){echo '<p>Revision retention limit reached. Contact your administrator for a retention review.</p></section>';return ob_get_clean();}
        printf('<form method="post" action="%s" enctype="multipart/form-data"><input type="hidden" name="action" value="%s"><input type="hidden" name="revision" value="%d">',esc_url(admin_url('admin-post.php')),esc_attr(self::ACTION),$last['revision']??0);
        wp_nonce_field(self::ACTION.'_'.$id,'brand_nonce');
        echo '<label>Private logo (PNG, JPEG or WebP; 96,000 bytes max)<input type="file" name="brand_logo" accept="image/png,image/jpeg,image/webp"></label>';
        if($profile['logo']) echo '<label><input type="checkbox" name="remove_logo" value="1"> Remove existing logo</label>';
        foreach(array('primary','secondary','accent') as $key) printf('<label>%s color <input type="color" name="%s" value="%s"></label>',esc_html(ucfirst($key)),esc_attr($key),esc_attr($profile[$key]));
        self::text_fields($profile);
        echo '<button type="submit">Save brand preferences</button></form></section>';
        return ob_get_clean();
    }
    public static function menu() {
        add_submenu_page('edit.php?post_type='.SparkSprint_Customers::POST_TYPE,'Brand review','Brand review','manage_options','ss-customer-brand',array(__CLASS__,'admin_page'));
    }
    public static function admin_page() {
        if(!current_user_can('manage_options')) return;
        $id=SparkSprint_Customers::parse_user_id(isset($_GET['business'])&&is_string($_GET['business'])?wp_unslash($_GET['business']):'');
        echo '<div class="wrap"><h1>Private brand review</h1>';
        if(!$id||!self::available($id)){echo '<p>Open a customer business record and follow its brand review link.</p></div>';return;}
        $state=self::state($id);printf('<h2>%s</h2><p>Brand review: %s.</p>',esc_html(get_the_title($id)),esc_html($state));
        if(in_array($state,array('pending','approved'),true)) {
            $last=self::latest(self::ledger($id));$p=$last['profile'];self::render_profile($p);
            printf('<p>Revision %d; saved %s UTC; exact fingerprint <code>%s</code>.</p>',$last['revision'],esc_html($last['saved_at']),esc_html($last['fingerprint']));
            foreach(array('font','tone','creative') as $key) printf('<p>%s: %s</p>',esc_html(ucfirst($key)),esc_html($p[$key]));
            if($state==='pending') {
                printf('<form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="business" value="%d"><input type="hidden" name="revision" value="%d"><input type="hidden" name="fingerprint" value="%s">',esc_url(admin_url('admin-post.php')),esc_attr(self::APPROVE),$id,$last['revision'],esc_attr($last['fingerprint']));
                wp_nonce_field(self::APPROVE.'_'.$id,'brand_nonce');
                echo '<p><label><input type="checkbox" name="confirm" value="1" required> I reviewed this exact logo, palette, font, tone and creative preferences with appropriate permission.</label></p><button type="submit" class="button button-primary">Approve exact brand revision</button></form>';
            }
        }
        echo '</div>';
    }
}
