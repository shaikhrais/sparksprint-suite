<?php
/** Customer relationship workspace using existing private business records. */
defined('ABSPATH') || exit;
final class SparkSprint_Account_Management {
    const ROLE='sparksprint_account_manager';
    const CAP='sparksprint_manage_assigned_accounts';
    const OWNER='_ss_account_manager_id';
    const RELATION='_ss_account_relationship';
    static function boot() {
        add_action('init',[__CLASS__,'install']);
        add_action('admin_post_ss_account_assign',[__CLASS__,'assign']);
        add_action('admin_post_ss_account_followup',[__CLASS__,'followup']);
    }
    static function install() {
        add_role(self::ROLE,'SparkSprint Account Manager',['read'=>true,self::CAP=>true]);
    }
    static function manager($user) {
        return $user instanceof WP_User && $user->exists() && in_array(self::ROLE,$user->roles,true) && user_can($user,self::CAP);
    }
    static function eligible($id) {
        $u=get_user_by('id',$id);
        return $u && (self::manager($u) || user_can($u,'manage_options'));
    }
    static function record($id) {
        $p=get_post($id);
        return $p && $p->post_type===SparkSprint_Customers::POST_TYPE && in_array($p->post_status,['private','publish'],true) && $p->post_password==='' ? $p : null;
    }
    static function owns($id) {
        if (!is_user_logged_in() || !self::record($id)) return false;
        if (current_user_can('manage_options')) return true;
        return self::manager(wp_get_current_user()) && (int)get_post_meta($id,self::OWNER,true)===get_current_user_id();
    }
    static function field($key) {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
    }
    static function redirect($result) {
        wp_safe_redirect(add_query_arg('ss_account_result',$result,current_user_can('manage_options')?SparkSprint_Portal::admin_entrance():SparkSprint_Portal::url()).'#ss-account-management',303);
        exit;
    }
    static function assign() {
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !current_user_can('manage_options')) wp_die('Access denied','',['response'=>403]);
        $id=SparkSprint_Customers::parse_user_id(self::field('business'));
        check_admin_referer('ss_account_assign_'.$id);
        $manager=SparkSprint_Customers::parse_user_id(self::field('manager'));
        self::redirect(self::save_assignment($id,$manager)?'saved':'invalid');
    }
    static function save_assignment($id,$manager) {
        if (!current_user_can('manage_options') || !$id || !self::record($id) || $manager===null || ($manager && !self::eligible($manager))) return false;
        if ($manager) update_post_meta($id,self::OWNER,$manager); else delete_post_meta($id,self::OWNER);
        return (int)get_post_meta($id,self::OWNER,true)===$manager;
    }
    static function valid_date($date) {
        if ($date==='') return true;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)) return false;
        [$y,$m,$d]=array_map('intval',explode('-',$date));
        return $y>=2000 && $y<=2100 && checkdate($m,$d,$y);
    }
    static function followup() {
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_die('Access denied','',['response'=>403]);
        $id=SparkSprint_Customers::parse_user_id(self::field('business'));
        if (!$id || !self::owns($id)) wp_die('Access denied','',['response'=>403]);
        check_admin_referer('ss_account_followup_'.$id);
        $date=self::field('next_contact');$health=self::field('health');$note=sanitize_textarea_field(self::field('note'));
        self::redirect(self::save_followup($id,$date,$health,$note)?'saved':'invalid');
    }
    static function save_followup($id,$date,$health,$note) {
        if (!self::owns($id)) return false;
        if (!self::valid_date($date) || !in_array($health,['healthy','attention','at_risk'],true) || strlen($note)>1000 || $note==='') return false;
        $prior=get_post_meta($id,self::RELATION,true);
        $history=is_array($prior)&&isset($prior['history'])&&is_array($prior['history'])?$prior['history']:[];
        $history[]=['date'=>current_time('mysql',true),'actor'=>get_current_user_id(),'note'=>$note];
        update_post_meta($id,self::RELATION,['next'=>$date,'health'=>$health,'history'=>$history]);
        return true;
    }
    static function render() {
        $admin=current_user_can('manage_options');
        if (!is_user_logged_in() || (!$admin&&!self::manager(wp_get_current_user()))) return;
        $page=isset($_GET['ss_account_page'])&&is_string($_GET['ss_account_page'])?max(1,min(10000,(int)$_GET['ss_account_page'])):1;
        $args=['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>['publish','private'],'has_password'=>false,'posts_per_page'=>25,'paged'=>$page,'orderby'=>'title','order'=>'ASC'];
        if (!$admin) $args['meta_query']=[['key'=>self::OWNER,'value'=>get_current_user_id(),'compare'=>'=','type'=>'NUMERIC']];
        $search=isset($_GET['ss_account_search'])&&is_string($_GET['ss_account_search'])?substr(sanitize_text_field(wp_unslash($_GET['ss_account_search'])),0,120):'';
        if ($search!=='') $args['s']=$search;
        // An account manager can never expand their tenant scope using query parameters.
        $filter=$admin&&isset($_GET['ss_account_owner'])&&is_string($_GET['ss_account_owner'])?wp_unslash($_GET['ss_account_owner']):'';
        if ($admin && $filter==='unassigned') {
            $args['meta_query']=['relation'=>'OR',['key'=>self::OWNER,'compare'=>'NOT EXISTS'],['key'=>self::OWNER,'value'=>0,'type'=>'NUMERIC']];
        } elseif ($admin && $filter!=='') {
            $manager=SparkSprint_Customers::parse_user_id($filter);
            if (!$manager || !self::eligible($manager)) $args['post__in']=[0];
            else $args['meta_query']=[['key'=>self::OWNER,'value'=>$manager,'compare'=>'=','type'=>'NUMERIC']];
        }
        $q=new WP_Query($args);
        $url=$admin?SparkSprint_Portal::admin_entrance():SparkSprint_Portal::url();
        $users=$admin?get_users(['role__in'=>['administrator',self::ROLE],'orderby'=>'display_name','number'=>500]):[];
        $filters=['ss_account_search'=>$search,'ss_account_owner'=>$filter];
        echo '<section id="ss-account-management" class="ss-portal__card ss-portal__workspace-card"><h2>'.($admin?'Account manager oversight':'My assigned customers').'</h2><p>Manage relationships and record completed follow-ups. No automatic messages are sent.</p>';
        if(isset($_GET['ss_account_result']) && is_string($_GET['ss_account_result'])) {
            $result=sanitize_key(wp_unslash($_GET['ss_account_result']));
            if($result==='saved')echo '<p role="status">Saved.</p>';
            if($result==='invalid')echo '<p role="alert">Check assignment or follow-up details.</p>';
        }
        echo '<form method="get" action="'.esc_url(home_url('/')).'#ss-account-management" class="ss-portal__account-filters"><input type="hidden" name="ss_portal" value="'.($admin?'admin':'1').'">';
        echo '<label>Find customer <input type="search" name="ss_account_search" maxlength="120" value="'.esc_attr($search).'" placeholder="Business name"></label> ';
        if($admin) {
            echo '<label>Filter account manager <select name="ss_account_owner"><option value="" '.selected($filter,'',false).'>All managers</option><option value="unassigned" '.selected($filter,'unassigned',false).'>Unassigned</option>';
            foreach($users as $u)if(self::eligible($u->ID))echo '<option value="'.(int)$u->ID.'" '.selected($filter,(string)$u->ID,false).'>'.esc_html($u->display_name).'</option>';
            echo '</select></label> ';
        }
        echo '<button type="submit">Apply filters</button> <a href="'.esc_url($url.'#ss-account-management').'">Clear filters</a></form>';
        echo '<p>Customer records matching filters: '.esc_html((string)$q->found_posts).'</p>';
        $due=0;$unscheduled=0;$risk=0;
        foreach($q->posts as $visible) {
            if(!self::owns((int)$visible->ID))continue;
            $state=get_post_meta($visible->ID,self::RELATION,true);
            $state=is_array($state)?$state:[];
            $next=$state['next']??'';
            if(!$next)$unscheduled++; elseif(self::valid_date($next)&&$next<=current_time('Y-m-d'))$due++;
            if(($state['health']??'')==='at_risk')$risk++;
        }
        echo '<p><strong>On this page:</strong> '.(int)$due.' follow-ups due · '.(int)$unscheduled.' not scheduled · '.(int)$risk.' at risk</p>';
        if(!$q->posts) echo '<p>No customer businesses assigned on this page.</p>';
        foreach($q->posts as $p) {
            $id=(int)$p->ID;if(!self::owns($id))continue;
            $owner=(int)get_post_meta($id,self::OWNER,true);$person=$owner&&self::eligible($owner)?get_user_by('id',$owner):null;
            $state=get_post_meta($id,self::RELATION,true);if(!is_array($state))$state=[];
            $next=$state['next']??'';$health=$state['health']??'attention';
            echo '<article class="ss-portal__card"><h3>'.esc_html($p->post_title).'</h3><p>Account manager: '.esc_html($person?$person->display_name:'Unassigned').'</p><p>Service: '.esc_html((string)get_post_meta($id,SparkSprint_Customers::SERVICE_META,true)).'</p><p>Next contact: '.esc_html($next?:'Not scheduled').($next&&$next<=current_time('Y-m-d')?' • Due':'').'</p>';
            if($admin) {
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_account_assign"><input type="hidden" name="business" value="'.$id.'">';
                wp_nonce_field('ss_account_assign_'.$id);
                echo '<label>Assign account manager <select name="manager"><option value="">Unassigned</option>';
                foreach($users as $u)if(self::eligible($u->ID))echo '<option value="'.(int)$u->ID.'" '.selected($owner,$u->ID,false).'>'.esc_html($u->display_name).'</option>';
                echo '</select></label> <button type="submit">Save assignment</button></form>';
            }
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_account_followup"><input type="hidden" name="business" value="'.$id.'">';
            wp_nonce_field('ss_account_followup_'.$id);
            echo '<label>Next follow-up <input type="date" name="next_contact" value="'.esc_attr($next).'"></label> <label>Relationship health <select name="health">';
            foreach(['healthy'=>'Healthy','attention'=>'Needs attention','at_risk'=>'At risk'] as $v=>$label)echo '<option value="'.esc_attr($v).'" '.selected($health,$v,false).'>'.esc_html($label).'</option>';
            echo '</select></label><p><label>Contact outcome (internal note)<textarea name="note" maxlength="500" required></textarea></label></p><button type="submit">Record follow-up</button></form>';
            $history=$state['history']??[];
            if(is_array($history)&&$history){echo '<details><summary>Recent contact history</summary><ul>';
                foreach(array_reverse(array_slice($history,-10)) as $entry)echo '<li>'.esc_html($entry['date'].' UTC: '.$entry['note']).'</li>';
                echo '</ul></details>';}
            echo '</article>';
        }
        if($page>1)echo '<p><a href="'.esc_url(add_query_arg(array_merge($filters,['ss_account_page'=>$page-1]),$url).'#ss-account-management').'">Previous page</a></p>';
        if($page<$q->max_num_pages)echo '<p><a href="'.esc_url(add_query_arg(array_merge($filters,['ss_account_page'=>$page+1]),$url).'#ss-account-management').'">Next page</a></p>';
        echo '</section>';
    }
}
SparkSprint_Account_Management::boot();
