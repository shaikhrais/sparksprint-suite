<?php
/** Customer relationship workspace using existing private business records. */
defined('ABSPATH') || exit;
final class SparkSprint_Account_Management {
    const ROLE='sparksprint_account_manager';
    const CAP='sparksprint_manage_assigned_accounts';
    const OWNER='_ss_account_manager_id';
    const RELATION='_ss_account_relationship';
    const ASSIGNMENT_HISTORY='_ss_account_assignment_history';
    const SUMMARY_LIMIT=5000;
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
        $previous=(int)get_post_meta($id,self::OWNER,true);
        if ($previous===$manager) return true;
        if ($manager) update_post_meta($id,self::OWNER,$manager); else delete_post_meta($id,self::OWNER);
        if ((int)get_post_meta($id,self::OWNER,true)!==$manager) return false;
        // A separate metadata entry per transition preserves earlier records across handoffs.
        return (bool)add_post_meta($id,self::ASSIGNMENT_HISTORY,[
            'from'=>$previous,'to'=>$manager,'actor'=>get_current_user_id(),
            'date'=>current_time('mysql',true)
        ]);
    }
    static function valid_date($date) {
        if (!is_string($date)) return false;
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
        if (!is_string($note)) return false;
        $note=sanitize_textarea_field($note);
        if (!self::valid_date($date) || !in_array($health,['healthy','attention','at_risk'],true) || strlen($note)>500 || trim($note)==='') return false;
        $prior=get_post_meta($id,self::RELATION,true);
        $history=is_array($prior)&&isset($prior['history'])&&is_array($prior['history'])?$prior['history']:[];
        $history[]=['date'=>current_time('mysql',true),'actor'=>get_current_user_id(),'note'=>$note];
        // WordPress unslashes post meta, so preserve literal backslashes in internal notes.
        $next=['next'=>$date,'health'=>$health,'history'=>$history];
        return (bool)update_post_meta($id,self::RELATION,wp_slash($next));
    }
    /**
     * Role-checked portfolio totals independent of the displayed page. Bound read work
     * and label incomplete summaries; never include another manager's records.
     */
    static function portfolio() {
        $admin=current_user_can('manage_options');
        if (!is_user_logged_in() || (!$admin&&!self::manager(wp_get_current_user()))) return null;
        $args=['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>['publish','private'],
            'has_password'=>false,'posts_per_page'=>self::SUMMARY_LIMIT+1,'orderby'=>'ID','order'=>'ASC',
            'no_found_rows'=>true,'update_post_term_cache'=>false];
        if (!$admin) $args['meta_query']=[['key'=>self::OWNER,'value'=>get_current_user_id(),'compare'=>'=','type'=>'NUMERIC']];
        $q=new WP_Query($args);
        $total=['count'=>0,'due'=>0,'unscheduled'=>0,'at_risk'=>0,'active'=>0];
        $groups=[];$queue=[];$today=current_time('Y-m-d');
        foreach(array_slice($q->posts,0,self::SUMMARY_LIMIT) as $post) {
            $id=(int)$post->ID;
            if (!self::owns($id)) continue;
            $owner=(int)get_post_meta($id,self::OWNER,true);
            if ($owner&&!self::eligible($owner)) $owner=-1;
            $rel=get_post_meta($id,self::RELATION,true);$rel=is_array($rel)?$rel:[];
            $date=$rel['next']??'';
            $row=['count'=>1,'due'=>0,'unscheduled'=>0,'at_risk'=>0,'active'=>0];
            if (!$date||!self::valid_date($date)) $row['unscheduled']=1;
            elseif ($date<=$today) $row['due']=1;
            if (($rel['health']??'')==='at_risk') $row['at_risk']=1;
            $status=get_post_meta($id,SparkSprint_Customers::STATUS_META,true);
            if ($status==='active') $row['active']=1;
            // Only assigned, authorized record IDs enter the queue. No project or report
            // private content is read here; their existing APIs remain role-restricted.
            $queue[$id]=['due'=>(bool)$row['due'],'unscheduled'=>(bool)$row['unscheduled'],
                'at_risk'=>(bool)$row['at_risk'],'attention'=>($rel['health']??'attention')==='attention',
                'onboarding'=>$status==='onboarding','date'=>self::valid_date($date)&&$date!==''?$date:''];
            if (!isset($groups[$owner])) $groups[$owner]=array_fill_keys(array_keys($total),0);
            foreach($row as $key=>$value){$total[$key]+=$value;$groups[$owner][$key]+=$value;}
        }
        return ['totals'=>$total,'managers'=>$groups,'queue'=>$queue,'limited'=>count($q->posts)>self::SUMMARY_LIMIT];
    }
    static function queue_modes() {
        return [''=>'All customers','priority'=>'Priority: due or at risk','due'=>'Follow-ups due',
            'at_risk'=>'At-risk relationships','attention'=>'Needs attention','unscheduled'=>'Contact not scheduled','onboarding'=>'Onboarding'];
    }
    /** Build a bounded, role-derived ID list. An empty array is never sent directly to WP_Query. */
    static function queue_ids($mode,$summary) {
        if (!is_string($mode)||!array_key_exists($mode,self::queue_modes())||$mode===''||!is_array($summary)) return [];
        $rows=[];
        foreach($summary['queue']??[] as $id=>$row){
            if(!self::owns((int)$id))continue;
            if($mode==='priority'?($row['due']||$row['at_risk']):!empty($row[$mode]))$rows[(int)$id]=$row;
        }
        // At-risk relationships first, then overdue contacts oldest first, then other records.
        uksort($rows,static function($a,$b)use($rows){
            $aa=$rows[$a];$bb=$rows[$b];
            return [-((int)$aa['at_risk']),-((int)$aa['due']),$aa['date']?:'9999-12-31',$a]
                <=>[-((int)$bb['at_risk']),-((int)$bb['due']),$bb['date']?:'9999-12-31',$b];
        });
        return array_keys($rows);
    }
    static function render_portfolio($admin,$users,$url,$summary=null) {
        if($summary===null)$summary=self::portfolio();if($summary===null)return;
        $total=$summary['totals'];
        echo '<section class="ss-portal__card ss-portal__account-summary" aria-label="Account portfolio summary"><h3>'.($admin?'Portfolio overview':'My portfolio overview').'</h3>';
        if($summary['limited'])echo '<p role="status">Summary limited to the first '.self::SUMMARY_LIMIT.' eligible records. Refine the customer list for individual records.</p>';
        echo '<dl><div class="ss-portal__portfolio-metric"><dt>Managed customer records</dt><dd>'.(int)$total['count'].'</dd></div><div class="ss-portal__portfolio-metric"><dt>Active services</dt><dd>'.(int)$total['active'].'</dd></div>';
        foreach(['due'=>'Follow-ups due','unscheduled'=>'Unscheduled','at_risk'=>'At risk'] as $key=>$label)
            echo '<div class="ss-portal__portfolio-metric"><dt>'.esc_html($label).'</dt><dd><a href="'.esc_url(add_query_arg('ss_account_queue',$key,$url).'#ss-account-management').'">'.(int)$total[$key].'</a></dd></div>';
        echo '</dl><p><a class="btn btn-primary" href="'.esc_url(add_query_arg('ss_account_queue','priority',$url).'#ss-account-management').'">Open priority customer queue</a></p>';
        if($admin) {
            $groups=$summary['managers'];$people=[];
            foreach($users as $user)if(self::eligible($user->ID))$people[(int)$user->ID]=$user->display_name;
            foreach(array_keys($groups) as $id)if($id>0&&!isset($people[$id])) {
                $u=get_user_by('id',$id);if($u && self::eligible($id))$people[$id]=$u->display_name;
            }
            // Show managers with zero assigned accounts so the owner can balance work.
            $people=[0=>'Unassigned']+$people;
            if(isset($groups[-1]))$people[-1]='Needs reassignment (inactive or removed manager)';
            echo '<div class="table-responsive"><table class="table"><thead><tr><th>Account manager</th><th>Accounts</th><th>Active</th><th>Due</th><th>Unscheduled</th><th>At risk</th></tr></thead><tbody>';
            foreach($people as $id=>$name){
                $row=$groups[$id]??array_fill_keys(array_keys($total),0);
                $target=add_query_arg('ss_account_owner',$id?(string)$id:'unassigned',$url).'#ss-account-management';
                echo '<tr><th scope="row">'.($id===-1?esc_html($name):'<a href="'.esc_url($target).'">'.esc_html($name).'</a>').'</th>';
                foreach(['count','active','due','unscheduled','at_risk'] as $key)echo '<td>'.(int)$row[$key].'</td>';
                echo '</tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</section>';
    }
    /** Accept only the documented count projection; never retain extra fields from source modules. */
    private static function status_counts($source,$keys) {
        if(!is_array($source))return null;
        $out=[];
        foreach($keys as $key){
            $value=$source[$key]??null;
            if(!is_int($value)||$value<0)return null;
            $out[$key]=$value;
        }
        return $out;
    }
    static function delivery_status($business) {
        if(!is_int($business)||$business<1||!self::owns($business))return null;
        $out=['projects'=>null,'reports'=>null,'renewals'=>null];
        if(is_callable(['SparkSprint_Project_Acceptance','account_summary'])){
            $data=SparkSprint_Project_Acceptance::account_summary($business);
            $data=is_array($data)?$data:[];
            $projects=self::status_counts($data['projects']??null,['planned','active','on_hold','completed','cancelled','unknown']);
            $reviews=self::status_counts($data['reviews']??null,['draft','review','accepted','changes']);
            if($projects!==null&&$reviews!==null&&is_bool($data['partial']??null))
                $out['projects']=['projects'=>$projects,'reviews'=>$reviews,'partial'=>$data['partial']];
        }
        if(is_callable(['SparkSprint_Customer_Monthly_Reports','account_summary'])){
            $month=gmdate('Y-m');
            $data=SparkSprint_Customer_Monthly_Reports::account_summary($business,$month);
            $data=is_array($data)?$data:[];
            $versions=self::status_counts($data['versions']??null,['draft','shared','withdrawn']);
            if($versions!==null&&($data['month']??null)===$month&&
                in_array($data['latest']??null,['none','draft','shared','withdrawn','unknown'],true)&&is_bool($data['partial']??null))
                $out['reports']=['month'=>$data['month'],'versions'=>$versions,'latest'=>$data['latest'],'partial'=>$data['partial']];
        }
        if(is_callable(['\SparkSprint\Subscriptions\Renewal','account_summary'])){
            $data=\SparkSprint\Subscriptions\Renewal::account_summary($business);$data=is_array($data)?$data:[];
            $services=self::status_counts($data['services']??null,['draft','active','paused','cancelled']);
            $reviews=self::status_counts($data['reviews']??null,['none','draft','review','continue','changes','decline','confirmed','not_renewing','historical','unknown']);
            $dates=self::status_counts($data,['overdue','due_today']);
            $next=$data['next_review']??null;$today=$data['as_of']??null;
            if($services!==null&&$reviews!==null&&$dates!==null&&is_bool($data['partial']??null)&&
                is_string($today)&&$today!==''&&self::valid_date($today)&&
                ($next===null||(is_string($next)&&$next>$today&&self::valid_date($next))))
                $out['renewals']=['as_of'=>$today,'services'=>$services,'reviews'=>$reviews,'overdue'=>$dates['overdue'],
                    'due_today'=>$dates['due_today'],'next_review'=>$next,'partial'=>$data['partial']];
        }
        // Recheck immediately before display so an intervening assignment change fails closed.
        return self::owns($business)?$out:null;
    }
    static function render_delivery_status($business) {
        $out=self::delivery_status($business);if($out===null)return;
        echo '<div class="border rounded p-2 mb-2" aria-label="Assigned delivery status"><h4>Delivery and approvals</h4>';
        if($out['projects']===null)echo '<p>Project and approval status unavailable.</p>';
        else {
            $p=$out['projects'];$counts=$p['projects'];$reviews=$p['reviews'];
            echo '<p><strong>Projects:</strong> '.(int)$counts['planned'].' planned · '.(int)$counts['active'].' active · '.(int)$counts['on_hold'].' on hold · '.(int)$counts['completed'].' completed';
            if($counts['cancelled'])echo ' · '.(int)$counts['cancelled'].' cancelled';
            if($counts['unknown'])echo ' · '.(int)$counts['unknown'].' status unknown';
            echo '</p><p><strong>Approval status:</strong> '.(int)$reviews['draft'].' draft · '.(int)$reviews['review'].' awaiting customer review · '.(int)$reviews['accepted'].' accepted · '.(int)$reviews['changes'].' changes requested</p>';
            if($p['partial'])echo '<p role="status">Project summary is partial; some records could not be included or verified.</p>';
        }
        echo '<h4>Monthly service report</h4>';
        if($out['reports']===null)echo '<p>Current-month report status unavailable.</p>';
        else {
            $r=$out['reports'];$labels=['none'=>'No report yet','draft'=>'Draft','shared'=>'Shared','withdrawn'=>'Withdrawn','unknown'=>'Unknown'];
            echo '<p>'.esc_html($r['month']).' UTC · Latest report: <strong>'.esc_html($labels[$r['latest']]).'</strong></p>';
            echo '<p>'.(int)$r['versions']['draft'].' draft · '.(int)$r['versions']['shared'].' shared · '.(int)$r['versions']['withdrawn'].' withdrawn versions</p>';
            if($r['partial'])echo '<p role="status">Report summary is partial; some versions could not be included or verified.</p>';
        }
        echo '<h4>Service renewal follow-up</h4>';
        if($out['renewals']===null)echo '<p>Renewal status unavailable.</p>';
        else{
            $r=$out['renewals'];$services=$r['services'];$reviews=$r['reviews'];
            echo '<p><strong>Services:</strong> '.(int)$services['active'].' active · '.(int)$services['paused'].' paused';
            if($services['draft'])echo ' · '.(int)$services['draft'].' draft';
            if($services['cancelled'])echo ' · '.(int)$services['cancelled'].' cancelled';
            echo '</p><p><strong>Review queue:</strong> '.(int)$r['overdue'].' overdue · '.(int)$r['due_today'].' due today';
            echo ' · Next upcoming review: '.esc_html($r['partial']?'Unknown (partial evidence)':($r['next_review']??'None scheduled')).'</p>';
            echo '<p><strong>Review responses:</strong> '.(int)$reviews['review'].' awaiting customer · '.(int)$reviews['continue'].' wish to continue · '.(int)$reviews['changes'].' changes requested · '.(int)$reviews['decline'].' prefer not renewing</p>';
            echo '<p>'.(int)$reviews['none'].' no review · '.(int)$reviews['draft'].' draft · '.(int)$reviews['confirmed'].' confirmed · '.(int)$reviews['not_renewing'].' non-renewal recorded';
            if($reviews['historical'])echo ' · '.(int)$reviews['historical'].' historical snapshot';
            if($reviews['unknown'])echo ' · '.(int)$reviews['unknown'].' unknown';
            echo '</p><small>As of '.esc_html($r['as_of']).' (site date). Review dates are not service expiry or payment due dates.</small>';
            if($r['partial'])echo '<p role="status">Renewal summary is partial; some records could not be included or verified.</p>';
        }
        echo '</div>';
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
        $summary=self::portfolio();
        $mode=!isset($_GET['ss_account_queue'])?'':(is_string($_GET['ss_account_queue'])?wp_unslash($_GET['ss_account_queue']):'invalid');
        $valid_mode=array_key_exists($mode,self::queue_modes());
        if($mode!==''||!$valid_mode){
            $ids=$valid_mode?self::queue_ids($mode,$summary):[];
            if(isset($args['post__in']))$ids=array_values(array_intersect($ids,$args['post__in']));
            $args['post__in']=$ids?:[0]; // An empty WordPress post__in would otherwise return every record.
            $args['orderby']='post__in';
        }
        $q=new WP_Query($args);
        $url=$admin?SparkSprint_Portal::admin_entrance():SparkSprint_Portal::url();
        $users=$admin?get_users(['role__in'=>['administrator',self::ROLE],'orderby'=>'display_name','number'=>500]):[];
        $filters=['ss_account_search'=>$search,'ss_account_owner'=>$filter,'ss_account_queue'=>$mode];
        echo '<section id="ss-account-management" class="ss-portal__card ss-portal__workspace-card"><h2>'.($admin?'Account manager oversight':'My assigned customers').'</h2><p>Manage relationships and record completed follow-ups. No automatic messages are sent.</p>';
        if(isset($_GET['ss_account_result']) && is_string($_GET['ss_account_result'])) {
            $result=sanitize_key(wp_unslash($_GET['ss_account_result']));
            if($result==='saved')echo '<p role="status">Saved.</p>';
            if($result==='invalid')echo '<p role="alert">Check assignment or follow-up details.</p>';
        }
        self::render_portfolio($admin,$users,$url,$summary);
        echo '<form method="get" action="'.esc_url(home_url('/')).'#ss-account-management" class="ss-portal__account-filters"><input type="hidden" name="ss_portal" value="'.($admin?'admin':'1').'">';
        echo '<label>Find customer <input type="search" name="ss_account_search" maxlength="120" value="'.esc_attr($search).'" placeholder="Business name"></label> ';
        if($admin) {
            echo '<label>Filter account manager <select name="ss_account_owner"><option value="" '.selected($filter,'',false).'>All managers</option><option value="unassigned" '.selected($filter,'unassigned',false).'>Unassigned</option>';
            foreach($users as $u)if(self::eligible($u->ID))echo '<option value="'.(int)$u->ID.'" '.selected($filter,(string)$u->ID,false).'>'.esc_html($u->display_name).'</option>';
            echo '</select></label> ';
        }
        echo '<label>Work queue <select name="ss_account_queue">';
        foreach(self::queue_modes() as $value=>$label)echo '<option value="'.esc_attr($value).'" '.selected($mode,$value,false).'>'.esc_html($label).'</option>';
        echo '</select></label> ';
        if(!$valid_mode)echo '<p role="alert">Unknown work queue. Select a supported queue.</p>';
        if($mode!==''&&($summary['limited']??false))echo '<p role="status">Queue is limited to the first '.self::SUMMARY_LIMIT.' scoped customer records.</p>';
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
            echo '<article class="ss-portal__card"><h3>'.esc_html($p->post_title).'</h3><p>Account manager: '.esc_html($person?$person->display_name:($owner?'Needs reassignment':'Unassigned')).'</p><p>Service: '.esc_html((string)get_post_meta($id,SparkSprint_Customers::SERVICE_META,true)).'</p><p>Next contact: '.esc_html($next?:'Not scheduled').($next&&$next<=current_time('Y-m-d')?' • Due':'').'</p>';
            $status=get_post_meta($id,SparkSprint_Customers::STATUS_META,true);
            $statuses=SparkSprint_Customers::statuses();
            echo '<p>Service status: '.esc_html($statuses[$status]??'Not set').'</p>';
            $reasons=[];
            if($health==='at_risk')$reasons[]='At risk';
            elseif($health==='attention')$reasons[]='Needs attention';
            if(!$next||!self::valid_date($next))$reasons[]='Contact not scheduled';
            elseif($next<=current_time('Y-m-d'))$reasons[]='Follow-up due';
            if($status==='onboarding')$reasons[]='Onboarding';
            if($reasons)echo '<p><strong>Next actions:</strong> '.esc_html(implode(' · ',$reasons)).'</p>';
            self::render_delivery_status($id);
            if($admin) {
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_account_assign"><input type="hidden" name="business" value="'.$id.'">';
                wp_nonce_field('ss_account_assign_'.$id);
                echo '<label>Assign account manager <select name="manager"><option value="">Unassigned</option>';
                foreach($users as $u)if(self::eligible($u->ID))echo '<option value="'.(int)$u->ID.'" '.selected($owner,$u->ID,false).'>'.esc_html($u->display_name).'</option>';
                echo '</select></label> <button type="submit">Save assignment</button></form>';
                $changes=get_post_meta($id,self::ASSIGNMENT_HISTORY,false);
                if($changes){
                    echo '<details><summary>Recent assignment history</summary><ul>';
                    foreach(array_reverse(array_slice($changes,-10)) as $change){
                        if(!is_array($change))continue;
                        $from=(int)($change['from']??0);$to=(int)($change['to']??0);
                        $from_user=$from?get_user_by('id',$from):false;$to_user=$to?get_user_by('id',$to):false;
                        $from_label=$from_user?$from_user->display_name:($from?'Former account manager':'Unassigned');
                        $to_label=$to_user?$to_user->display_name:($to?'Former account manager':'Unassigned');
                        $actor=(int)($change['actor']??0);$actor_user=$actor?get_user_by('id',$actor):false;
                        echo '<li>'.esc_html(($change['date']??'').' UTC: '.$from_label.' → '.$to_label.' · By '.($actor_user?$actor_user->display_name:'Former administrator')).'</li>';
                    }
                    echo '</ul></details>';
                }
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
