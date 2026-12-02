<?php
defined('ABSPATH') || exit;

/** Explicit client-facing handoff records. Internal project/task data is never copied. */
final class SparkSprint_Project_Acceptance {
    const TYPE='ss_delivery_review';
    const META='_ss_project_acceptance_v1';
    const MAP='_ss_project_customer_owner_v1';
    const BUSINESS_INDEX='_ss_project_acceptance_business_index';
    const OWNER_INDEX='_ss_project_acceptance_owner_index';
    const ADMIN='ss_project_acceptance_admin';
    const CUSTOMER='ss_project_acceptance_customer';
    const LIMIT=40;
    const PROJECT='ss_delivery_project';

    public static function boot() {
        add_action('init',array(__CLASS__,'register'));
        add_filter('wp_insert_post_data',array(__CLASS__,'private_storage'),10,1);
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_post_'.self::ADMIN,array(__CLASS__,'admin_action'));
        add_action('admin_post_'.self::CUSTOMER,array(__CLASS__,'customer_action'));
        add_action('sparksprint_portal_dashboard',array(__CLASS__,'portal'));
        add_action('wp_enqueue_scripts',array(__CLASS__,'style'));
        add_action('template_redirect',array(__CLASS__,'private_headers'),0);
    }
    public static function register() {
        register_post_type(self::TYPE,array('label'=>'Private project acceptance records','public'=>false,'publicly_queryable'=>false,
            'exclude_from_search'=>true,'show_ui'=>false,'show_in_menu'=>false,'show_in_rest'=>false,'rewrite'=>false,'query_var'=>false,
            'has_archive'=>false,'can_export'=>false,'supports'=>array('title'),'map_meta_cap'=>false,'delete_with_user'=>false,
            'capabilities'=>array_fill_keys(array('read_post','edit_post','delete_post','edit_posts','edit_others_posts','publish_posts',
                'read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts',
                'edit_private_posts','edit_published_posts','create_posts'),'manage_options')));
    }
    public static function private_storage($data) {
        if(($data['post_type']??'')===self::TYPE){
            if(!in_array($data['post_status']??'',array('auto-draft','trash'),true)) $data['post_status']='private';
            $data['post_content']='';$data['post_excerpt']='';$data['comment_status']='closed';$data['ping_status']='closed';
        }
        return $data;
    }
    public static function style() {wp_enqueue_style('sparksprint-project-acceptance',plugin_dir_url(__FILE__).'assets/acceptance.css',array(),'0.2.0');}
    public static function private_headers() {
        if(is_user_logged_in()){if(!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);nocache_headers();}
    }
    private static function admin() {return current_user_can('manage_options');}
    private static function customer() {
        if(!is_user_logged_in()||self::admin()||(array)wp_get_current_user()->roles!==array('sparksprint_customer')||!current_user_can('read')
            ||!is_callable(array('SparkSprint_Customers','current_business_id'))) return 0;
        return (int)SparkSprint_Customers::current_business_id();
    }
    private static function positive($v) {
        if(is_int($v)) return $v>0?$v:0;
        if(!is_string($v)||!preg_match('/^[1-9][0-9]*$/D',$v)) return 0;
        return (int)(filter_var($v,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)))?:0);
    }
    private static function project($id) {
        $p=get_post($id);
        return $p&&$p->post_type===self::PROJECT&&$p->post_status==='private'&&$p->post_password==='';
    }
    /** Resolve admin-selected business against current unique owner; old owner never transferred. */
    private static function owner($business) {
        if(!is_callable(array('SparkSprint_Customers','exact_assigned_user'))||!is_callable(array('SparkSprint_Customers','assigned_ids'))) return 0;
        $p=get_post($business);
        if(!$p||$p->post_type!==SparkSprint_Customers::POST_TYPE||!in_array($p->post_status,array('private','publish'),true)||$p->post_password!=='') return 0;
        $owner=SparkSprint_Customers::exact_assigned_user($business);
        if(!$owner||!SparkSprint_Customers::eligible_user($owner)) return 0;
        $ids=SparkSprint_Customers::assigned_ids($owner,array('publish','private'),2);
        $user=get_user_by('id',$owner);
        if(count($ids)!==1||(int)$ids[0]!==$business||!$user||(array)$user->roles!==array('sparksprint_customer')||!user_can($user,'read')
            ||user_can($user,'manage_options')||!SparkSprint_Customers::valid_status(get_post_meta($business,SparkSprint_Customers::STATUS_META,true))) return 0;
        return $owner;
    }
    /** Read current exact dedicated customer mapping for administrative handoff. */
    public static function current_owner(int $business): int {
        return self::admin()?(int)self::owner($business):0;
    }
    /** Bind the privately created project before any review exists, with the same immutable rule. */
    public static function bind_order_project(int $project,int $business,int $owner): bool {
        return self::bind($project,$business,$owner);
    }
    private static function mapping($project) {
        $rows=get_post_meta($project,self::MAP,false);
        if(!$rows) return null;
        if(count($rows)!==1||!is_array($rows[0])||array_keys($rows[0])!==array('business','owner')
            ||!self::positive($rows[0]['business'])||!self::positive($rows[0]['owner'])) return false;
        return $rows[0];
    }
    /** Immutable mapping, set once by an administrator using the exact owner. */
    private static function bind($project,$business,$owner) {
        if(!self::admin()||!self::project($project)||self::owner($business)!==$owner) return false;
        $expected=array('business'=>$business,'owner'=>$owner);$current=self::mapping($project);
        if($current!==null) return $current===$expected;
        $lock='_ss_project_acceptance_bind_'.$project;
        if(!add_option($lock,'1','','no')) return false;
        try {
            $current=self::mapping($project);
            return $current!==null?$current===$expected:(bool)add_post_meta($project,self::MAP,$expected,true);
        } finally {delete_option($lock);}
    }
    public static function checklist() {return array('brief'=>'Brief and scope documented','brand'=>'Brand preferences or not-applicable reason documented',
        'access'=>'Access plan or not-applicable reason documented (no credentials)','delivery'=>'Delivery and review path documented');}
    public static function kinds() {return array('onboarding'=>'Client onboarding','delivery'=>'Delivery milestone');}
    private static function plain($v,$max,$multi=true) {
        if(!is_string($v)) return null;
        $v=$multi?sanitize_textarea_field($v):sanitize_text_field($v);
        return preg_match('/^.{0,'.$max.'}$/usD',$v)===1?$v:null;
    }
    public static function payload($raw,$kind) {
        if(!is_array($raw)||!in_array($kind,array('onboarding','delivery'),true)) return null;
        $out=array();
        foreach(array('title'=>160,'summary'=>1600,'criteria'=>1800,'reference'=>600,'due'=>10) as $k=>$limit) {
            $v=self::plain($raw[$k]??null,$limit,$k!=='title'&&$k!=='due');
            if($v===null) return null;
            $out[$k]=$v;
        }
        if(trim($out['title'])===''||!SparkSprint_Delivery_Projects::valid_date($out['due'])) return null;
        $checks=array();
        foreach(self::checklist() as $key=>$label) {
            if(!is_array($raw['checklist']??null)||!is_bool($raw['checklist'][$key]??null)) return null;
            $checks[$key]=$kind==='onboarding'?$raw['checklist'][$key]:false;
        }
        $out['checklist']=$checks;
        return $out;
    }
    public static function ready($payload,$kind) {
        return trim($payload['summary'])!==''&&trim($payload['criteria'])!==''&&trim($payload['reference'])!==''
            &&($kind!=='onboarding'||!in_array(false,$payload['checklist'],true));
    }
    private static function fingerprint($r,$revision,$payload) {
        return hash('sha256',wp_json_encode(array('project'=>$r['project'],'business'=>$r['business'],'owner'=>$r['owner'],'kind'=>$r['kind'],
            'revision'=>$revision,'payload'=>$payload)));
    }
    private static function event($r,$sequence,$revision,$payload,$state,$role,$feedback='') {
        return array('sequence'=>$sequence,'revision'=>$revision,'payload'=>$payload,'state'=>$state,'actor'=>(int)get_current_user_id(),
            'role'=>$role,'at'=>gmdate('Y-m-d H:i:s'),'fingerprint'=>self::fingerprint($r,$revision,$payload),'feedback'=>$feedback);
    }
    private static function ledger($id) {
        if(!is_int($id)||$id<1) return null;
        $post=get_post($id);$rows=get_post_meta($id,self::META,false);
        if(!$post||$post->post_type!==self::TYPE||$post->post_status!=='private'||$post->post_password!==''||count($rows)!==1||!is_array($rows[0])) return null;
        $r=$rows[0];
        if(!is_int($r['project']??null)||!self::project($r['project'])||(int)$post->post_parent!==$r['project']
            ||!is_int($r['business']??null)||!is_int($r['owner']??null)||self::mapping($r['project'])!==array('business'=>$r['business'],'owner'=>$r['owner'])
            ||!is_string($r['kind']??null)||!array_key_exists($r['kind'],self::kinds())||!is_array($r['events']??null)
            ||!count($r['events'])||count($r['events'])>self::LIMIT||array_keys($r['events'])!==range(0,count($r['events'])-1)) return null;
        $previous=null;
        foreach($r['events'] as $i=>$e) {
            if(!is_array($e)||($e['sequence']??null)!==$i+1||!is_int($e['revision']??null)||$e['revision']<1
                ||!is_int($e['actor']??null)||$e['actor']<1||!is_string($e['at']??null)||!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$e['at'])
                ||!is_array($e['payload']??null)||self::payload($e['payload'],$r['kind'])!==$e['payload']
                ||($e['fingerprint']??null)!==self::fingerprint($r,$e['revision'],$e['payload'])
                ||!is_string($e['feedback']??null)||self::plain($e['feedback'],1000)!==$e['feedback']) return null;
            $state=$e['state']??'';$role=$e['role']??'';
            if($previous===null) {
                if($state!=='draft'||$role!=='admin'||$e['revision']!==1||$e['feedback']!=='') return null;
            } else {
                if($e['at']<$previous['at']) return null;
                if($state==='draft') {
                    if($role!=='admin'||!in_array($previous['state'],array('draft','changes'),true)||$e['revision']!==$previous['revision']+1||$e['feedback']!=='') return null;
                } else {
                    if($e['revision']!==$previous['revision']||$e['fingerprint']!==$previous['fingerprint']) return null;
                    if($state==='review') {
                        if($previous['state']!=='draft'||$role!=='admin'||!self::ready($e['payload'],$r['kind'])||$e['feedback']!=='') return null;
                    } elseif(in_array($state,array('accepted','changes'),true)) {
                        if($previous['state']!=='review'||$role!=='customer'||$e['actor']!==$r['owner']||($state==='changes'&&trim($e['feedback'])==='')) return null;
                    } else return null;
                }
            }
            $previous=$e;
        }
        return $r;
    }
    private static function latest($r) {return end($r['events']);}
    private static function owned($r) {
        $id=self::customer();
        return $id&&$r&&$r['business']===$id&&$r['owner']===(int)get_current_user_id()&&self::owner($id)===$r['owner'];
    }
    public static function read($id) {
        $r=self::ledger($id);
        if(!$r) return null;
        if(self::admin()) return $r;
        if(!self::owned($r)) return null;
        // Expose submitted/reviewed snapshots only; a draft revision and its internal text are withheld.
        $open=self::latest($r)['state']==='review';
        $visible=array_values(array_filter($r['events'],static function($e){return $e['state']!=='draft';}));
        if(!$visible) return null;
        // A prior submitted revision may be shown as historical while latest draft is not reviewable.
        $r['events']=$visible;
        $r['review_open']=$open;
        return $r;
    }
    /** Narrow gate for manager status oversight; never uses the public customer identity or preview. */
    private static function account_summary_owner(int $business): int {
        if($business<1||!is_user_logged_in()||!current_user_can('read'))return 0;
        if(!self::admin()) {
            if(!class_exists('SparkSprint_Account_Management')||
                (array)wp_get_current_user()->roles!==[SparkSprint_Account_Management::ROLE]||
                !current_user_can(SparkSprint_Account_Management::CAP)||
                !SparkSprint_Account_Management::owns($business)||
                get_post_meta($business,SparkSprint_Account_Management::OWNER,false)!==[(string)get_current_user_id()])return 0;
        }
        if(!class_exists('SparkSprint_Customers'))return 0;
        $states=get_post_meta($business,SparkSprint_Customers::STATUS_META,false);
        if(count($states)!==1||!SparkSprint_Customers::valid_status($states[0]))return 0;
        return (int)self::owner($business);
    }

    /** Account managers receive only fixed keys and numeric current-state counts, not any project/review payload. */
    public static function account_summary(int $business): ?array {
        if(!($owner=self::account_summary_owner($business)))return null;
        $expected=['business'=>$business,'owner'=>$owner];
        $out=['projects'=>array_fill_keys(['planned','active','on_hold','completed','cancelled','unknown'],0),
            'reviews'=>array_fill_keys(['draft','review','accepted','changes'],0),'partial'=>false];
        // Existing immutable mapping is an exact serialized meta value, not a site-wide scan.
        $projects=get_posts(['post_type'=>self::PROJECT,'post_status'=>'private','numberposts'=>101,
            'orderby'=>'ID','order'=>'DESC','fields'=>'ids','suppress_filters'=>true,
            'meta_key'=>self::MAP,'meta_value'=>maybe_serialize($expected)]);
        if(count($projects)>100)$out['partial']=true;
        foreach(array_slice($projects,0,100) as $id) {
            $id=(int)$id;
            if(!self::project($id)||self::mapping($id)!==$expected){$out['partial']=true;continue;}
            $rows=get_post_meta($id,'_ss_delivery_status',false);
            $status=count($rows)===1&&is_string($rows[0])&&array_key_exists($rows[0],$out['projects'])?$rows[0]:'unknown';
            $out['projects'][$status]++;
        }
        $reviews=get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>101,
            'orderby'=>'ID','order'=>'DESC','fields'=>'ids','suppress_filters'=>true,'meta_query'=>[
                ['key'=>self::BUSINESS_INDEX,'value'=>(string)$business,'compare'=>'='],
                ['key'=>self::OWNER_INDEX,'value'=>(string)$owner,'compare'=>'=']]]);
        if(count($reviews)>100)$out['partial']=true;
        foreach(array_slice($reviews,0,100) as $id) {
            $r=self::ledger((int)$id);
            if(!$r||$r['business']!==$business||$r['owner']!==$owner||
                get_post_meta($id,self::BUSINESS_INDEX,false)!==[(string)$business]||
                get_post_meta($id,self::OWNER_INDEX,false)!==[(string)$owner]){$out['partial']=true;continue;}
            $state=self::latest($r)['state'];
            if(array_key_exists($state,$out['reviews']))$out['reviews'][$state]++;
            else $out['partial']=true;
        }
        // Re-check after source reads; a change in delegation/customer binding denies the entire result.
        return self::account_summary_owner($business)===$owner?$out:null;
    }

    /** Aggregate exact submitted/decision events only, by UTC event month.
     * The customer-safe report receives counts, never any review text or staff notes.
     * A bounded source scan explicitly marks partial evidence.
     */
    public static function monthly_summary(int $business,int $owner,string $month): ?array {
        if(!self::admin()||$business<1||$owner<1||self::owner($business)!==$owner||
            !preg_match('/^([0-9]{4})-(0[1-9]|1[0-2])$/D',$month,$matches)||
            !checkdate((int)$matches[2],1,(int)$matches[1])) return null;
        $ids=get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>101,
            'orderby'=>'ID','order'=>'DESC','fields'=>'ids','suppress_filters'=>true,'meta_query'=>[
                ['key'=>self::BUSINESS_INDEX,'value'=>(string)$business,'compare'=>'='],
                ['key'=>self::OWNER_INDEX,'value'=>(string)$owner,'compare'=>'=']]]);
        $out=['submitted'=>0,'onboarding_accepted'=>0,'delivery_accepted'=>0,'changes'=>0,'partial'=>count($ids)>100];
        foreach(array_slice($ids,0,100) as $id) {
            $r=self::ledger((int)$id);
            if(!$r||$r['business']!==$business||$r['owner']!==$owner||
                get_post_meta($id,self::BUSINESS_INDEX,false)!==[(string)$business]||
                get_post_meta($id,self::OWNER_INDEX,false)!==[(string)$owner]) {$out['partial']=true;continue;}
            foreach($r['events'] as $e) {
                if(substr($e['at'],0,7)!==$month) continue;
                if($e['state']==='review') $out['submitted']++;
                elseif($e['state']==='changes') $out['changes']++;
                elseif($e['state']==='accepted') $out[$r['kind'].'_accepted']++;
            }
        }
        return $out;
    }
    public static function create($project,$business,$kind,$raw) {
        if(!self::admin()||!is_int($project)||!is_int($business)||!self::project($project)) return 0;
        $owner=self::owner($business);$payload=self::payload($raw,$kind);
        if(!$owner||$payload===null||!self::bind($project,$business,$owner)) return 0;
        $id=wp_insert_post(wp_slash(array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$project,'post_title'=>$payload['title'])),true);
        if(is_wp_error($id)||!$id) return 0;
        $r=array('project'=>$project,'business'=>$business,'owner'=>$owner,'kind'=>$kind,'events'=>array());
        $r['events'][]=self::event($r,1,1,$payload,'draft','admin');
        if(!add_post_meta($id,self::META,wp_slash($r),true)
            ||!add_post_meta($id,self::BUSINESS_INDEX,(string)$business,true)
            ||!add_post_meta($id,self::OWNER_INDEX,(string)$owner,true)){wp_delete_post($id,true);return 0;}
        return (int)$id;
    }
    private static function append($id,$r,$event) {
        if(count($r['events'])>=self::LIMIT||$event['at']<self::latest($r)['at']) return false;
        $next=$r;$next['events'][]=$event;
        return (bool)update_post_meta($id,self::META,wp_slash($next),$r);
    }
    public static function revise($id,$expected,$raw) {
        if(!self::admin()) return false;
        $r=self::ledger($id);if(!$r||self::owner($r['business'])!==$r['owner']) return false;
        $last=self::latest($r);$p=self::payload($raw,$r['kind']);
        if(count($r['events'])>=self::LIMIT-2||$last['sequence']!==$expected||!in_array($last['state'],array('draft','changes'),true)||$p===null) return false;
        return self::append($id,$r,self::event($r,$expected+1,$last['revision']+1,$p,'draft','admin'));
    }
    public static function submit($id,$expected,$digest) {
        if(!self::admin()) return false;
        $r=self::ledger($id);if(!$r||self::owner($r['business'])!==$r['owner']) return false;
        $last=self::latest($r);
        if(count($r['events'])>=self::LIMIT-1||$last['sequence']!==$expected||$last['state']!=='draft'||!is_string($digest)||!hash_equals($last['fingerprint'],$digest)||!self::ready($last['payload'],$r['kind'])) return false;
        return self::append($id,$r,self::event($r,$expected+1,$last['revision'],$last['payload'],'review','admin'));
    }
    public static function decide($id,$expected,$digest,$decision,$confirm,$feedback) {
        $r=self::ledger($id);
        if(!self::owned($r)||!in_array($decision,array('accepted','changes'),true)) return false;
        $last=self::latest($r);$feedback=self::plain($feedback,1000);
        if($last['sequence']!==$expected||$last['state']!=='review'||!is_string($digest)||!hash_equals($last['fingerprint'],$digest)
            ||$feedback===null||($decision==='accepted'&&$confirm!==true)||($decision==='changes'&&trim($feedback)==='')) return false;
        return self::append($id,$r,self::event($r,$expected+1,$last['revision'],$last['payload'],$decision,'customer',$feedback));
    }
    private static function value($key) {return isset($_POST[$key])&&is_string($_POST[$key])?wp_unslash($_POST[$key]):'';}
    private static function raw() {
        $raw=array();foreach(array('title','summary','criteria','reference','due') as $key) $raw[$key]=self::value($key);
        $posted=isset($_POST['checks'])&&is_array($_POST['checks'])?wp_unslash($_POST['checks']):array();
        foreach(self::checklist() as $key=>$label) $raw['checklist'][$key]=($posted[$key]??'')==='1';
        return $raw;
    }
    private static function fail() {wp_die('Project review not saved. Reload the current workspace and confirm the exact revision.','',array('response'=>400));}
    public static function admin_action() {
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::admin()||!wp_verify_nonce(self::value('acceptance_nonce'),self::ADMIN)) self::fail();
        $verb=self::value('verb');$id=self::positive(self::value('id'));$v=self::positive(self::value('version'));
        if($verb==='create') {$id=self::create(self::positive(self::value('project')),self::positive(self::value('business')),self::value('kind'),self::raw());if(!$id) self::fail();}
        elseif($verb==='revise') {if(!$id||!$v||!self::revise($id,$v,self::raw())) self::fail();}
        elseif($verb==='submit') {if(!$id||!$v||!self::submit($id,$v,self::value('fingerprint'))) self::fail();}
        else self::fail();
        wp_safe_redirect(admin_url('admin.php?page=ss-project-acceptance&id='.$id),303);exit;
    }
    public static function customer_action() {
        $id=self::positive(self::value('id'));$v=self::positive(self::value('version'));
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!$id||!$v||!self::customer()
            ||!wp_verify_nonce(self::value('acceptance_nonce'),self::CUSTOMER.'_'.$id.'_'.$v)
            ||!self::decide($id,$v,self::value('fingerprint'),self::value('verb'),self::value('confirm')==='1',self::value('feedback'))) self::fail();
        wp_safe_redirect(home_url('/?ss_portal=1&ss_project_review='.$id.'#ss-portal-project-acceptance'),303);exit;
    }
    private static function state_label($state) {return array('draft'=>'Internal draft','review'=>'Awaiting customer review','accepted'=>'Customer accepted exact revision','changes'=>'Customer requested changes')[$state];}
    private static function selected($key) {return self::positive(isset($_GET[$key])&&is_string($_GET[$key])?wp_unslash($_GET[$key]):'');}
    private static function admin_url_for($id) {return admin_url('admin.php?page=ss-project-acceptance&id='.$id);}
    private static function customer_url_for($id) {return home_url('/?ss_portal=1&ss_project_review='.$id.'#ss-portal-project-acceptance');}
    private static function show_payload($r,$e) {
        $p=$e['payload'];
        printf('<h3>%s</h3><p>%s · Revision %d · %s</p>',esc_html($p['title']),esc_html(self::kinds()[$r['kind']]),$e['revision'],esc_html(self::state_label($e['state'])));
        foreach(array('summary'=>'Customer-facing brief / delivered scope','criteria'=>'Acceptance criteria','reference'=>'Documented evidence reference','due'=>'Target date') as $key=>$label)
            if($p[$key]!=='') printf('<p><strong>%s</strong><br>%s</p>',esc_html($label),nl2br(esc_html($p[$key])));
        if($r['kind']==='onboarding') {
            echo '<ul class="ss-project-checks">';
            foreach(self::checklist() as $key=>$label) printf('<li>%s: %s</li>',esc_html($label),esc_html($p['checklist'][$key]?'Documented by administrator':'Not documented'));
            echo '</ul>';
        }
        printf('<p>Exact revision fingerprint: <code>%s</code></p>',esc_html($e['fingerprint']));
        if($e['feedback']!=='') printf('<p><strong>Customer feedback:</strong> %s</p>',nl2br(esc_html($e['feedback'])));
        printf('<p>Recorded %s UTC.</p>',esc_html($e['at']));
    }
    private static function form_start($action,$id=0,$e=null) {
        printf('<form method="post" action="%s"><input type="hidden" name="action" value="%s">',esc_url(admin_url('admin-post.php')),esc_attr($action));
        if($id&&$e) printf('<input type="hidden" name="id" value="%d"><input type="hidden" name="version" value="%d"><input type="hidden" name="fingerprint" value="%s">',$id,$e['sequence'],esc_attr($e['fingerprint']));
        wp_nonce_field($action===self::CUSTOMER?$action.'_'.$id.'_'.$e['sequence']:$action,'acceptance_nonce');
    }
    private static function fields($payload=null) {
        $p=$payload??array('title'=>'','summary'=>'','criteria'=>'','reference'=>'','due'=>'','checklist'=>array_fill_keys(array_keys(self::checklist()),false));
        printf('<label>Customer-facing title<input name="title" maxlength="160" value="%s" required></label>',esc_attr($p['title']));
        foreach(array('summary'=>array('Customer-facing brief or delivery summary',1600),'criteria'=>array('Specific acceptance criteria',1800),'reference'=>array('Actual evidence reference (no links to private data or credentials)',600)) as $key=>$cfg)
            printf('<label>%s<textarea name="%s" maxlength="%d" rows="4">%s</textarea></label>',esc_html($cfg[0]),esc_attr($key),$cfg[1],esc_textarea($p[$key]));
        printf('<label>Target date (optional)<input type="date" name="due" value="%s"></label>',esc_attr($p['due']));
        echo '<fieldset><legend>Onboarding checklist (only applicable to onboarding records)</legend>';
        foreach(self::checklist() as $key=>$label) printf('<label><input type="checkbox" name="checks[%s]" value="1" %s> %s</label>',esc_attr($key),checked($p['checklist'][$key],true,false),esc_html($label));
        echo '</fieldset><p>Check only if actually documented. Record not-applicable reasons in the brief. This is a service review, not a contract signature.</p>';
    }
    private static function listing($admin) {
        $page=max(1,min(200,self::selected('ss_project_page')));
        $args=array('post_type'=>self::TYPE,'post_status'=>'private','posts_per_page'=>26,'offset'=>($page-1)*25,'orderby'=>'date','order'=>'DESC','fields'=>'ids','no_found_rows'=>true);
        // These scalar indices restrict the native query. Exact current ownership
        // and project binding are rechecked against the protected complete ledger.
        if(!$admin) $args['meta_query']=array(
            array('key'=>self::BUSINESS_INDEX,'value'=>(string)self::customer(),'compare'=>'='),
            array('key'=>self::OWNER_INDEX,'value'=>(string)get_current_user_id(),'compare'=>'='));
        $ids=get_posts($args);$more=count($ids)>25;$shown=0;
        echo '<ul class="ss-project-review-list">';
        foreach(array_slice($ids,0,25) as $id) {
            $r=self::read((int)$id);if(!$r) continue;$e=self::latest($r);$shown++;
            printf('<li><a href="%s">%s</a> · %s · %s</li>',esc_url($admin?self::admin_url_for($id):self::customer_url_for($id)),esc_html($e['payload']['title']),esc_html(self::kinds()[$r['kind']]),esc_html(self::state_label($e['state'])));
        }
        echo '</ul>';if(!$shown) echo '<p>No submitted project reviews are available on this page.</p>';
        $base=$admin?admin_url('admin.php?page=ss-project-acceptance'):home_url('/?ss_portal=1#ss-portal-project-acceptance');
        if($page>1) printf('<a href="%s">Previous reviews</a> ',esc_url(add_query_arg('ss_project_page',$page-1,$base)));
        if($more&&$page<200) printf('<a href="%s">Next reviews</a>',esc_url(add_query_arg('ss_project_page',$page+1,$base)));
    }
    public static function portal($role) {
        if($role!=='customer'||!self::customer()) return;
        echo '<section id="ss-portal-project-acceptance" class="ss-portal__card ss-portal__workspace-card ss-project-acceptance" aria-label="Project acceptance"><h2>Project onboarding and delivery reviews</h2><p>Review the exact submitted service milestone. Acceptance records your service feedback; it is not a contract signature or authorization to charge or publish.</p>';
        $id=self::selected('ss_project_review');$r=$id?self::read($id):null;
        if($r) {
            $e=self::latest($r);echo '<article>';self::show_payload($r,$e);
            if(!empty($r['review_open'])&&$e['state']==='review') {
                self::form_start(self::CUSTOMER,$id,$e);
                echo '<label>Feedback (required for changes)<textarea name="feedback" maxlength="1000"></textarea></label><label><input type="checkbox" name="confirm" value="1"> I reviewed the exact brief, criteria and evidence for this revision and accept this service milestone.</label><button name="verb" value="accepted" type="submit">Accept exact revision</button> <button name="verb" value="changes" type="submit">Request changes</button></form>';
            } elseif($e['state']==='changes') echo '<p>Changes recorded. Wait for the agency to submit a new exact revision before reviewing again.</p>';
            echo '<details><summary>Submitted revision and decision history</summary><ol>';
            foreach($r['events'] as $event) printf('<li>%s · revision %d · %s UTC · <code>%s</code></li>',esc_html(self::state_label($event['state'])),$event['revision'],esc_html($event['at']),esc_html($event['fingerprint']));
            echo '</ol></details></article>';
        }
        self::listing(false);echo '</section>';
    }
    public static function menu(){add_submenu_page('edit.php?post_type='.self::PROJECT,'Client reviews','Client reviews','manage_options','ss-project-acceptance',array(__CLASS__,'page'));}
    public static function page() {
        if(!self::admin()) return;
        echo '<div class="wrap ss-project-acceptance"><h1>Private client onboarding and milestone reviews</h1><p>Internal project/task scope is never copied to the client. Create a separate customer-safe brief and evidence reference. The first assignment binds the project to its exact current customer owner; reassignment never transfers historical reviews. No notifications, contracts or publication.</p>';
        $id=self::selected('id');$r=$id?self::read($id):null;
        if($r) {
            $e=self::latest($r);$current=self::owner($r['business'])===$r['owner'];
            printf('<p>Project #%d · Business #%d · %s</p>',$r['project'],$r['business'],esc_html($current?'Original mapping current':'Mapping changed; customer access revoked'));
            echo '<article>';self::show_payload($r,$e);
            if($current&&in_array($e['state'],array('draft','changes'),true)&&count($r['events'])<self::LIMIT-2) {
                self::form_start(self::ADMIN,$id,$e);self::fields($e['payload']);echo '<button type="submit" name="verb" value="revise">Save new draft revision</button></form>';
            }
            if($current&&$e['state']==='draft'&&self::ready($e['payload'],$r['kind'])&&count($r['events'])<self::LIMIT-1) {
                self::form_start(self::ADMIN,$id,$e);echo '<button type="submit" name="verb" value="submit">Submit exact revision for customer review</button></form>';
            }
            if(count($r['events'])>=self::LIMIT-2) echo '<p>Review history retention limit is near. An accepted record remains final; use a new explicitly scoped milestone for additional work.</p>';
            echo '<h3>Immutable event history</h3><ol>';
            foreach($r['events'] as $event) printf('<li>%s · revision %d · %s UTC · %s actor #%d · <code>%s</code></li>',esc_html(self::state_label($event['state'])),$event['revision'],esc_html($event['at']),esc_html($event['role']),$event['actor'],esc_html($event['fingerprint']));
            echo '</ol></article>';
        }
        SparkSprint_Project_Order_Handoff::panel();
        self::listing(true);
        echo '<h2>Create a new customer-safe draft</h2>';self::form_start(self::ADMIN);
        echo '<label>Existing delivery project ID<input type="number" name="project" min="1" required></label><label>Mapped customer business ID<input type="number" name="business" min="1" required></label><label>Review type<select name="kind"><option value="onboarding">Client onboarding</option><option value="delivery">Delivery milestone</option></select></label>';
        self::fields();echo '<button type="submit" name="verb" value="create">Create private draft</button></form></div>';
    }
}
