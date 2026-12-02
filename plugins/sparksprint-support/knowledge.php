<?php
defined('ABSPATH') || exit;

/** Private administrator/staff knowledge workflow; no public or customer article routes. */
final class SparkSprint_Support_Knowledge {
    const TYPE='spark_support_kb';
    const META='_ss_support_kb_article_v1';
    public static function boot() {
        add_action('init',array(__CLASS__,'register'));
        add_filter('wp_insert_post_data',array(__CLASS__,'sanitize_post'),10,1);
        add_action('add_meta_boxes_'.self::TYPE,array(__CLASS__,'box'));
        add_action('save_post_'.self::TYPE,array(__CLASS__,'save'),10,2);
        add_filter('manage_'.self::TYPE.'_posts_columns',array(__CLASS__,'columns'));
        add_action('manage_'.self::TYPE.'_posts_custom_column',array(__CLASS__,'column'),10,2);
    }
    public static function register() {
        register_post_type(self::TYPE,array(
            'labels'=>array('name'=>'Internal knowledge base','singular_name'=>'Troubleshooting article','add_new_item'=>'Draft article','edit_item'=>'Edit article'),
            'public'=>false,'publicly_queryable'=>false,'exclude_from_search'=>true,'show_ui'=>true,'show_in_menu'=>'edit.php?post_type='.SparkSprint_Support::POST_TYPE,
            'show_in_rest'=>false,'show_in_admin_bar'=>false,'show_in_nav_menus'=>false,'has_archive'=>false,'rewrite'=>false,'query_var'=>false,'can_export'=>false,
            'supports'=>array('title'),'capabilities'=>SparkSprint_Support::capabilities(),'map_meta_cap'=>false,'delete_with_user'=>false));
    }
    public static function sanitize_post($data) {
        if(($data['post_type']??'')!==self::TYPE) return $data;
        $data['post_title']=wp_slash(SparkSprint_Support::clean_line(wp_unslash($data['post_title']??''),160));
        $data['post_content']='';$data['post_excerpt']='';
        if(in_array($data['post_status']??'',array('publish','future'),true)) $data['post_status']='private';
        $data['comment_status']='closed';$data['ping_status']='closed';
        return $data;
    }
    private static function fields() {return array('summary'=>500,'steps'=>4000,'limitations'=>1000,'source'=>600);}
    public static function normalize($input) {
        if(!is_array($input)) return null;
        $r=array();
        foreach(self::fields() as $field=>$limit) {
            if(!is_string($input[$field]??null)) return null;
            $v=sanitize_textarea_field($input[$field]);
            if(!preg_match('/^.{0,'.$limit.'}$/usD',$v)) return null;
            $r[$field]=$v;
        }
        return $r;
    }
    private static function digest($title,$fields) {return hash('sha256',wp_json_encode(array('title'=>$title,'article'=>$fields)));}
    public static function read($id) {
        if(!current_user_can('manage_options')) return null;
        $post=get_post($id);$rows=get_post_meta($id,self::META,false);
        if(!$post||$post->post_type!==self::TYPE||!in_array($post->post_status,array('draft','private'),true)||$post->post_password!==''||count($rows)!==1||!is_array($rows[0])) return null;
        $row=$rows[0];
        if(!is_int($row['version']??null)||$row['version']<1||!is_array($row['article']??null)||self::normalize($row['article'])!==$row['article']
            ||!array_key_exists('review',$row)) return null;
        $review=$row['review'];
        $reviewed=$post->post_status==='private'&&is_array($review)&&is_int($review['actor']??null)&&$review['actor']>0
            &&is_string($review['at']??null)&&($review['fingerprint']??null)===self::digest($post->post_title,$row['article']);
        return array('version'=>$row['version'],'article'=>$row['article'],'reviewed'=>$reviewed,'review'=>$reviewed?$review:null);
    }
    public static function box() {add_meta_box('ss-support-kb','Private troubleshooting instructions',array(__CLASS__,'render'),self::TYPE,'normal','high');}
    public static function render($post) {
        if(!current_user_can('manage_options')||!current_user_can('edit_post',$post->ID)) return;
        $row=self::read($post->ID);
        $article=$row['article']??array_fill_keys(array_keys(self::fields()),'');
        printf('<p>State: %s. Administrator/staff reference only. Never store passwords, client-specific records, payment or health information. Do not paste customer messages into articles.</p>',esc_html(($row['reviewed']??false)?'Reviewed exact revision':'Draft / review needed'));
        wp_nonce_field('ss_support_kb_'.$post->ID,'kb_nonce');
        printf('<input name="kb_version" type="hidden" value="%d">',$row['version']??0);
        foreach(array('summary'=>'Issue / symptoms','steps'=>'Verified troubleshooting steps','limitations'=>'Limits, escalation and safety boundaries','source'=>'Review evidence / source reference (no credentials)') as $field=>$label)
            printf('<p><label>%s<br><textarea name="kb[%s]" rows="%d" maxlength="%d" class="widefat">%s</textarea></label></p>',esc_html($label),esc_attr($field),$field==='steps'?10:4,self::fields()[$field],esc_textarea($article[$field]));
        if(!empty($row['reviewed'])) printf('<p>Reviewed: %s UTC, revision %d.</p>',esc_html($row['review']['at']),$row['version']);
        echo '<p><label><input type="checkbox" name="kb_review" value="1"> I reviewed the exact title and steps against current evidence and limits. Save as Private to mark reviewed.</label></p>';
    }
    public static function save($id,$post) {
        if($post->post_type!==self::TYPE||wp_is_post_revision($id)||wp_is_post_autosave($id)||!current_user_can('manage_options')||!current_user_can('edit_post',$id)) return;
        if(!isset($_POST['kb_nonce'],$_POST['kb_version'],$_POST['kb'])||!is_string($_POST['kb_nonce'])||!is_string($_POST['kb_version'])
            ||!wp_verify_nonce(wp_unslash($_POST['kb_nonce']),'ss_support_kb_'.$id)||!preg_match('/^(?:0|[1-9][0-9]{0,7})$/D',wp_unslash($_POST['kb_version']))) return;
        $version=(int)wp_unslash($_POST['kb_version']);$article=self::normalize(wp_unslash($_POST['kb']));
        if($article===null) return;
        $rows=get_post_meta($id,self::META,false);
        if(count($rows)>1||($rows&&(!is_array($rows[0])||!is_int($rows[0]['version']??null)))||($rows?($rows[0]['version']!==$version):$version!==0)) return;
        $review=null;
        if(($post->post_status==='private')&&isset($_POST['kb_review'])&&$_POST['kb_review']==='1'&&trim($post->post_title)!==''&&trim($article['summary'])!==''&&trim($article['steps'])!==''&&trim($article['source'])!=='') {
            $review=array('actor'=>(int)get_current_user_id(),'at'=>gmdate('Y-m-d H:i:s'),'fingerprint'=>self::digest($post->post_title,$article));
        }
        $next=array('version'=>$version+1,'article'=>$article,'review'=>$review);
        if($rows) update_post_meta($id,self::META,wp_slash($next),$rows[0]);
        else add_post_meta($id,self::META,wp_slash($next),true);
    }
    public static function render_reference() {
        if(!current_user_can('manage_options')) return;
        $ids=get_posts(array('post_type'=>self::TYPE,'post_status'=>'private','posts_per_page'=>12,'fields'=>'ids',
            'orderby'=>'modified','order'=>'DESC','no_found_rows'=>true));
        echo '<section class="ss-support-knowledge"><h2>Recent reviewed internal references</h2><p>Use as troubleshooting guidance only; verify the exact customer situation before writing a response. Never automatically paste or send these instructions.</p>';
        $shown=0;
        foreach($ids as $id) {
            $r=self::read((int)$id);
            if(!$r||!$r['reviewed']) continue;
            printf('<details><summary>%s</summary><p>%s</p><p>%s</p><p><strong>Limits:</strong> %s</p><p><small>Reviewed %s UTC · revision %d</small></p></details>',
                esc_html(get_the_title($id)),nl2br(esc_html($r['article']['summary'])),nl2br(esc_html($r['article']['steps'])),
                nl2br(esc_html($r['article']['limitations'])),esc_html($r['review']['at']),$r['version']);
            if(++$shown>=5) break;
        }
        if(!$shown) echo '<p>No reviewed references among recent articles.</p>';
        echo '</section>';
    }
    public static function columns($cols) {$cols['ss_kb_state']='Review state';return $cols;}
    public static function column($key,$id) {
        if($key!=='ss_kb_state'||!current_user_can('manage_options')) return;
        $r=self::read((int)$id);echo esc_html(($r['reviewed']??false)?'Reviewed exact revision':'Draft / review needed');
    }
}
