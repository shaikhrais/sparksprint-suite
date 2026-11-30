<?php
defined('ABSPATH') || exit;
require_once __DIR__.'/editorial-planning-data.php';
final class SparkSprint_Editorial_Planning {
    const TYPE='ss_editorial_brief';
    const MENU='sparksprint-editorial-planning';
    const ACTION='ss_editorial_brief_action';
    const ROOT='_ss_editorial_root';
    const CREATE='_ss_editorial_create';
    const CAP='manage_options';
    public static function boot(){
        add_action('init',array(__CLASS__,'register'));
        add_action('admin_menu',array(__CLASS__,'menu'),25);
        add_action('admin_post_'.self::ACTION,array(__CLASS__,'handle'));
    }
    public static function register(){
        register_post_type(self::TYPE,array('label'=>'Private editorial brief revisions','public'=>false,'publicly_queryable'=>false,'show_ui'=>false,'show_in_rest'=>false,'show_in_menu'=>false,'show_in_nav_menus'=>false,'show_in_admin_bar'=>false,'exclude_from_search'=>true,'can_export'=>false,'has_archive'=>false,'rewrite'=>false,'query_var'=>false,'map_meta_cap'=>false,'supports'=>array('title','editor'),'capabilities'=>array_fill_keys(array('edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts','read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts','edit_private_posts','edit_published_posts','create_posts','read'),self::CAP)));
    }
    public static function menu(){add_submenu_page(SparkSprint_Content::SLUG,'Editorial Planning','Editorial Planning',self::CAP,self::MENU,array(__CLASS__,'screen'));}
    private static function guard(){if(!is_user_logged_in()||!current_user_can('read')||!current_user_can(self::CAP))wp_die('Access denied.','',array('response'=>403));}
    private static function fail($message,$code=400){wp_die(esc_html($message),'',array('response'=>$code,'back_link'=>true));}
    private static function id($v){return is_string($v)&&preg_match('/\A[1-9][0-9]*\z/D',$v)&&filter_var($v,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)))!==false?(int)$v:0;}
    private static function field($name,$multiline=false){
        $v=$_POST[$name]??'';
        if(!is_string($v))throw new InvalidArgumentException('Invalid input.');
        $v=wp_unslash($v);
        // Preserve exact percent-encoded source URLs; normalize/validate rows separately and escape every display.
        if($name==='sources_raw')return trim($v);
        return trim($multiline?sanitize_textarea_field($v):sanitize_text_field($v));
    }
    private static function customer($id){
        if(!is_int($id)||$id<1||!class_exists('SparkSprint_Customers'))return null;
        $p=get_post($id);
        return $p&&$p->post_type===SparkSprint_Customers::POST_TYPE&&in_array($p->post_status,array('private','publish'),true)&&$p->post_password===''&&SparkSprint_Customers::valid_status(get_post_meta($id,SparkSprint_Customers::STATUS_META,true))?$p:null;
    }
    private static function linked_content($id,$customer){
        if(!$id)return array('id'=>0,'version'=>0);
        $p=get_post($id);
        if(!$p||$p->post_type!==SparkSprint_Content::TYPE||$p->post_status!=='private'||$p->post_password!==''||(int)$p->post_parent!==$customer)return null;
        $d=json_decode($p->post_content,true);
        if(!is_array($d)||($d['customer_id']??null)!==$customer||!is_int($d['version']??null)||$d['version']<1)return null;
        return array('id'=>$id,'version'=>$d['version']);
    }
    private static function url($args=array()){return add_query_arg(array_merge(array('page'=>self::MENU),$args),admin_url('admin.php'));}
    private static function read($id){
        $p=get_post($id);
        if(!$p||$p->post_type!==self::TYPE||$p->post_status!=='private'||$p->post_password!=='')return null;
        $d=json_decode($p->post_content,true);
        if(!is_array($d)||!is_int($d['version']??null)||$d['version']<1||!is_int($d['customer_id']??null)||$d['customer_id']<1||(int)$p->post_parent!==$d['customer_id']||!is_int($d['root']??null)||$d['root']<0||!in_array($d['state']??'',array('draft','ready'),true)||!is_array($d['brief']??null)||!is_array($d['content_link']??null))return null;
        $root=$d['root']?:$id;
        if($d['version']===1&&$d['root']!==0)return null;
        if($d['version']>1&&($d['root']<1||get_post_meta($id,self::ROOT,true)!==(string)$root))return null;
        return array('id'=>$id,'root'=>$root,'data'=>$d);
    }
    private static function latest($base){
        $root=self::read($base['root']);
        if(!$root||$root['root']!==$root['id']||$root['data']['customer_id']!==$base['data']['customer_id'])return null;
        $ids=get_posts(array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$root['data']['customer_id'],'meta_key'=>self::ROOT,'meta_value'=>(string)$root['id'],'numberposts'=>1,'orderby'=>'ID','order'=>'DESC','fields'=>'ids','suppress_filters'=>true));
        $latest=$ids?self::read((int)$ids[0]):$root;
        return $latest&&$latest['root']===$root['id']?$latest:null;
    }
    private static function save($d,$create_token=''){
        $meta=array();
        if($d['root'])$meta[self::ROOT]=(string)$d['root'];
        if($create_token!=='')$meta[self::CREATE]=$create_token;
        $json=wp_json_encode($d);
        if(!is_string($json))throw new RuntimeException('Brief encoding failed.');
        $id=wp_insert_post(wp_slash(array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$d['customer_id'],'post_author'=>get_current_user_id(),'post_title'=>'Private editorial brief revision','post_content'=>$json,'meta_input'=>$meta)),true);
        if(is_wp_error($id)||!$id)throw new RuntimeException('Brief revision could not be saved.');
        $saved=self::read((int)$id);
        if(!$saved||$saved['data']!==$d){wp_delete_post($id,true);throw new RuntimeException('Saved revision failed readback.');}
        return (int)$id;
    }
    public static function handle(){
        self::guard();
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')self::fail('POST required.',405);
        check_admin_referer(self::ACTION);
        $lock='';$id=0;$error='';
        try{
            $verb=self::field('verb');
            $raw=self::field('base');$base_id=self::id($raw);$base=$base_id?self::read($base_id):null;
            if($raw!==''&&(!$base_id||!$base))throw new InvalidArgumentException('Invalid saved revision.');
            if(!in_array($verb,array('draft','ready'),true)||($verb==='ready'&&!$base))throw new InvalidArgumentException('Invalid editorial action.');
            $customer=$base?$base['data']['customer_id']:self::id(self::field('customer_id'));
            if(!self::customer($customer))throw new InvalidArgumentException('Choose an existing customer profile.');
            $create='';
            if(!$base){
                $create=self::field('create_token');
                if(!preg_match('/\A[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}\z/D',$create))throw new InvalidArgumentException('Reload the new brief form.');
            }
            $candidate='ss_editorial_lock_'.($base?'root_'.$base['root']:'new_'.hash('sha256',$create));
            if(!add_option($candidate,time(),'','no'))throw new InvalidArgumentException('Brief is being saved. Reload before retrying.');
            $lock=$candidate;
            if($base){
                $latest=self::latest($base);
                if(!$latest||$latest['id']!==$base_id)throw new InvalidArgumentException('A newer version exists. Open the latest revision.');
            }else{
                $dups=get_posts(array('post_type'=>self::TYPE,'post_status'=>'private','meta_key'=>self::CREATE,'meta_value'=>$create,'numberposts'=>1,'fields'=>'ids'));
                if($dups)throw new InvalidArgumentException('This create form was already submitted. Open the saved brief.');
            }
            if($verb==='draft'){
                $input=array();
                foreach(array('topic','objective','audience','copy','cta','claims_note','accessibility','rights_note','format','claim_mode','rights_mode','sources_raw')as $key)$input[$key]=self::field($key,true);
                $brief=SparkSprint_Editorial_Planning_Data::normalize($input);
                $raw=self::field('content_id');$linked=self::id($raw);
                if($raw!==''&&!$linked)throw new InvalidArgumentException('Invalid optional content ID.');
                $link=self::linked_content($linked,$customer);
                if($link===null)throw new InvalidArgumentException('Linked Content Approval record is not owned by this customer.');
                $review=null;
            }else{
                $d=$base['data'];
                if($d['state']!=='draft')throw new InvalidArgumentException('Only a saved draft may receive readiness review.');
                $brief=SparkSprint_Editorial_Planning_Data::normalize($d['brief']);
                $link=$d['content_link'];
                if(self::linked_content($link['id'],$customer)!==$link)throw new InvalidArgumentException('Linked content changed. Save a new draft and review it.');
                $note=SparkSprint_Editorial_Planning_Data::readiness($brief,self::field('confirm'),self::field('review_note',true));
                $review=array('reviewed_version'=>$base_id,'reviewed_by'=>(int)get_current_user_id(),'reviewed_at_utc'=>gmdate('c'),'note'=>$note);
            }
            $record=array('root'=>$base?$base['root']:0,'version'=>$base?$base['data']['version']+1:1,'customer_id'=>$customer,'state'=>$verb,'brief'=>$brief,'content_link'=>$link,'review'=>$review,'saved_by'=>(int)get_current_user_id(),'saved_at_utc'=>gmdate('c'));
            $id=self::save($record,$create);
        }catch(InvalidArgumentException|RuntimeException $e){$error=$e->getMessage();}
        finally{if($lock!=='')delete_option($lock);}
        if($error!=='')self::fail($error);
        wp_safe_redirect(self::url(array('edit'=>$id)),303);exit;
    }
    private static function input($name,$label,$value,$multi=false){
        echo '<p><label for="'.esc_attr($name).'"><strong>'.esc_html($label).'</strong></label><br>';
        if($multi)echo '<textarea class="large-text" rows="4" name="'.esc_attr($name).'" id="'.esc_attr($name).'">'.esc_textarea($value).'</textarea>';
        else echo '<input class="regular-text" type="text" name="'.esc_attr($name).'" id="'.esc_attr($name).'" value="'.esc_attr($value).'">';
        echo '</p>';
    }
    private static function select_field($name,$label,$options,$current){
        echo '<p><label for="'.esc_attr($name).'"><strong>'.esc_html($label).'</strong></label><br><select name="'.esc_attr($name).'" id="'.esc_attr($name).'">';
        foreach($options as $k=>$v)echo '<option value="'.esc_attr((string)$k).'"'.selected((string)$current,(string)$k,false).'>'.esc_html($v).'</option>';
        echo '</select></p>';
    }
    private static function form_start($base,$verb){
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr(self::ACTION).'"><input type="hidden" name="base" value="'.esc_attr($base?(string)$base['id']:'').'"><input type="hidden" name="verb" value="'.esc_attr($verb).'">';
        wp_nonce_field(self::ACTION);
    }
    public static function screen(){
        self::guard();
        $edit=self::id($_GET['edit']??'');$base=$edit?self::read($edit):null;
        if($edit&&!$base)self::fail('Brief unavailable.',404);
        echo '<div class="wrap"><h1>Editorial Planning</h1><p>Private customer-scoped research and draft copy. Ready means internal editorial review only; never artwork approval, customer approval or publication. No source fetching.</p><p><a href="'.esc_url(self::url()).'">New brief</a></p>';
        $customer_id=$base?$base['data']['customer_id']:0;
        $latest=$base?self::latest($base):null;
        if($base){
            $d=$base['data'];$b=$d['brief'];
            echo '<h2>'.esc_html($b['topic']).' · revision '.esc_html((string)$d['version']).'</h2><p>Customer #'.esc_html((string)$customer_id).' · '.esc_html($d['state']).' · '.esc_html($d['saved_at_utc']).'</p>';
            if($d['review'])echo '<p>Recorded internal readiness: '.esc_html($d['review']['note']).' (reviewer #'.esc_html((string)$d['review']['reviewed_by']).')</p>';
            $history=get_posts(array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$customer_id,'meta_key'=>self::ROOT,'meta_value'=>(string)$base['root'],'numberposts'=>100,'orderby'=>'ID','order'=>'DESC','fields'=>'ids'));
            echo '<p>Revision history: <a href="'.esc_url(self::url(array('edit'=>$base['root']))).'">1</a> ';
            foreach($history as $hid){$h=self::read((int)$hid);if($h)echo '<a href="'.esc_url(self::url(array('edit'=>$h['id']))).'">'.esc_html((string)$h['data']['version']).'</a> ';}
            echo '</p>';
            if($d['content_link']['id']&&self::linked_content($d['content_link']['id'],$customer_id)!==$d['content_link'])echo '<p class="notice notice-warning">Linked content has changed or become unavailable; prior readiness is historical only.</p>';
            if(!$latest||$latest['id']!==$edit){
                if($latest)echo '<p><a href="'.esc_url(self::url(array('edit'=>$latest['id']))).'">Open latest revision</a>. This is a historical read-only record.</p>';
                foreach(array('objective','audience','copy','cta','claims_note','sources_raw','accessibility','rights_note')as $k)echo '<h3>'.esc_html($k).'</h3><pre style="white-space:pre-wrap">'.esc_html($b[$k]??'').'</pre>';
                echo '</div>';return;
            }
        }else{$b=array();}
        self::form_start($base,'draft');
        if(!$base){
            $options=array(''=>'Choose customer');
            if(class_exists('SparkSprint_Customers'))foreach(get_posts(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>array('publish','private'),'numberposts'=>200,'orderby'=>'title','order'=>'ASC'))as $p)if(self::customer((int)$p->ID))$options[(string)$p->ID]=$p->post_title.' (#'.$p->ID.')';
            self::select_field('customer_id','Existing customer (first 200; administrator only)',$options,'');
            echo '<input type="hidden" name="create_token" value="'.esc_attr(wp_generate_uuid4()).'">';
        }
        self::input('content_id','Optional linked Content Approval ID (same customer; no artwork copied)',$base&&!empty($base['data']['content_link']['id'])?(string)$base['data']['content_link']['id']:'');
        self::input('topic','Topic / working title',$b['topic']??'');
        self::select_field('format','Editorial format',SparkSprint_Editorial_Planning_Data::FORMATS,$b['format']??'blog');
        self::input('objective','Objective',$b['objective']??'',true);
        self::input('audience','Audience',$b['audience']??'',true);
        self::input('copy','Draft copy (plain text)',$b['copy']??'',true);
        self::input('cta','Call to action (optional)',$b['cta']??'',true);
        self::select_field('claim_mode','Claim status',array(''=>'Not reviewed')+SparkSprint_Editorial_Planning_Data::CLAIMS,$b['claim_mode']??'');
        self::input('claims_note','Claim accuracy review or no-claims rationale',$b['claims_note']??'',true);
        self::input('sources_raw','Manually reviewed sources, one per line: public URL | YYYY-MM-DD | specific evidence (no credentials)',$b['sources_raw']??'',true);
        self::input('accessibility','Accessibility review: plain language, alt text/transcript/captions if needed, or explicit not applicable',$b['accessibility']??'',true);
        self::select_field('rights_mode','Planned image/visual rights',array(''=>'Not reviewed')+SparkSprint_Editorial_Planning_Data::RIGHTS,$b['rights_mode']??'');
        self::input('rights_note','Rights evidence / attribution / consent or no-visual rationale; no assets or personal data here',$b['rights_note']??'',true);
        submit_button($base?'Save as new draft revision (resets readiness)':'Save private draft');echo '</form>';
        if($base&&$base['data']['state']==='draft'){
            echo '<h2>Review the exact saved draft</h2><p>Unsaved edits are NOT included in this review. Save first and open the latest version. This is not customer approval or publication permission.</p>';
            self::form_start($base,'ready');self::input('review_note','Internal reviewer evidence / checklist notes','',true);
            echo '<p><label><input type="checkbox" name="confirm" value="1" required> I reviewed this exact saved draft for accuracy, audience/copy, accessibility, image rights and applicable brand/policy needs; sources and notes reflect actual review.</label></p>';
            submit_button('Record internal editorial readiness');echo '</form>';
        }
        echo '<h2>Recent private brief revisions</h2><table class="widefat striped"><thead><tr><th>Customer</th><th>Topic</th><th>Revision</th><th>State</th><th>Open</th></tr></thead><tbody>';
        foreach(get_posts(array('post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>100,'orderby'=>'ID','order'=>'DESC','fields'=>'ids'))as $id){
            $r=self::read((int)$id);if(!$r)continue;$rd=$r['data'];
            echo '<tr><td>#'.esc_html((string)$rd['customer_id']).'</td><td>'.esc_html($rd['brief']['topic']).'</td><td>'.esc_html((string)$rd['version']).'</td><td>'.esc_html($rd['state']).'</td><td><a href="'.esc_url(self::url(array('edit'=>$r['id']))).'">View</a></td></tr>';
        }
        echo '</tbody></table></div>';
    }
}
