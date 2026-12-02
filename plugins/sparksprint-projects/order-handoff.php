<?php
defined('ABSPATH') || exit;

/** Owner-confirmed bridge from the existing reconciled order ledger to delivery work.
 * Repeated requests do not create new projects or staff tasks. No payment or customer
 * communication is performed by this module.
 */
final class SparkSprint_Project_Order_Handoff {
    const ACTION = 'ss_project_order_handoff';
    const SOURCE = '_ss_delivery_order_source_v1';
    const ROOT = '_ss_delivery_order_root';
    const TASK = '_ss_delivery_order_initial_task';

    public static function boot(): void {
        add_action('admin_post_'.self::ACTION, [self::class,'handle']);
    }

    private static function admin(): bool {
        return is_user_logged_in() && current_user_can('read') && current_user_can('manage_options');
    }

    private static function id($v): int {
        if (is_int($v)) return max(0,$v);
        if (!is_string($v) || !preg_match('/^[1-9][0-9]*$/D',$v)) return 0;
        return (int)(filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0);
    }

    /** Only an actual site administrator or dedicated service-delivery member may be assigned. */
    public static function eligible_assignee(int $id): bool {
        $u=$id?get_user_by('id',$id):null;
        return $u && is_user_member_of_blog($id,get_current_blog_id()) && user_can($u,'read') &&
            (user_can($u,'manage_options') || ((array)$u->roles===['sparksprint_delivery_staff'] && user_can($u,'sparksprint_delivery_work')));
    }

    /** Exact current canonical order; source must be independently reconciled in the ledger. */
    public static function preview(int $root): ?array {
        if (!self::admin() || $root<1 || !is_callable(['\SparkSprint\Commerce\Plugin','delivery_order'])) return null;
        $order=\SparkSprint\Commerce\Plugin::delivery_order($root);
        if (!is_array($order) || ($order['root']??null)!==$root || !is_int($order['version_id']??null) ||
            $order['version_id']<1 || !is_int($order['business_id']??null) || $order['business_id']<1 ||
            !is_string($order['reference']??null) || !preg_match('/^[A-Z0-9][A-Z0-9._-]{0,79}$/D',$order['reference']) ||
            !is_string($order['description']??null) || trim($order['description'])==='' ||
            !is_int($order['total_cents']??null) || $order['total_cents']<=0 ||
            ($order['paid_cents']??null)!==$order['total_cents'] || ($order['status']??null)!=='closed') return null;
        $business=$order['business_id'];
        $owner=SparkSprint_Project_Acceptance::current_owner($business);
        if (!$owner || !in_array(get_post_meta($business,SparkSprint_Customers::STATUS_META,false),[['active'],['onboarding']],true)) return null;
        // Freeze the exact source order identity and terms digest, not a copied internal description.
        $source=['root'=>$root,'version'=>$order['version_id'],'business'=>$business,'owner'=>$owner,
            'reference'=>$order['reference'],'paid_cents'=>$order['paid_cents'],'scope_sha256'=>hash('sha256',$order['description'])];
        $source['fingerprint']=hash('sha256',wp_json_encode($source));
        return ['source'=>$source,'scope'=>$order['description']];
    }

    /** Find prior handoff even if trashed; uncertain or incomplete projects fail closed. */
    private static function existing(int $root): array {
        return get_posts(['post_type'=>'ss_delivery_project','post_status'=>array_values(get_post_stati()),
            'meta_key'=>self::ROOT,'meta_value'=>(string)$root,'numberposts'=>2,'fields'=>'ids','suppress_filters'=>true]);
    }

    /** Result includes a replay flag; replays never overwrite assignments or status. */
    public static function create(int $root,int $version,string $fingerprint,int $assignee,bool $confirmed): ?array {
        if (!self::admin() || !$confirmed || !self::eligible_assignee($assignee) ||
            !preg_match('/^[a-f0-9]{64}$/D',$fingerprint)) return null;
        $preview=self::preview($root);
        if (!$preview || $preview['source']['version']!==$version || !hash_equals($preview['source']['fingerprint'],$fingerprint)) return null;
        $lock='_ss_delivery_order_lock_'.$root;
        if (!add_option($lock,time(),'','no')) return null;
        $created=[];
        try {
            // Re-check both source revision and the selected staff member inside the lock.
            $current=self::preview($root);
            if (!$current || $current['source']!==$preview['source'] || !self::eligible_assignee($assignee)) return null;
            $source=$current['source'];
            $existing=self::existing($root);
            if ($existing) {
                if (count($existing)!==1) return null;
                $project=(int)$existing[0];$p=get_post($project);
                $rows=get_post_meta($project,self::SOURCE,false);
                $task_rows=get_post_meta($project,self::TASK,false);
                $task=count($task_rows)===1?self::id($task_rows[0]):0;$t=$task?get_post($task):null;
                // A revised order does not automatically mutate a previously allocated project.
                if (!$p || $p->post_status!=='private' || $rows!==[$source] || !$t || $t->post_type!=='ss_delivery_task' ||
                    $t->post_status!=='private' || get_post_meta($task,'_ss_delivery_project',false)!==[(string)$project] ||
                    get_post_meta($project,SparkSprint_Project_Acceptance::MAP,false)!==[['business'=>$source['business'],'owner'=>$source['owner']]]) return null;
                return ['project'=>$project,'task'=>$task,'replay'=>true];
            }

            $project=wp_insert_post(wp_slash(['post_type'=>'ss_delivery_project','post_status'=>'private',
                'post_title'=>'Order '.$source['reference'].' delivery',
                'meta_input'=>[self::ROOT=>(string)$root,self::SOURCE=>$source,
                    '_ss_delivery_status'=>'planned','_ss_delivery_assignee'=>(string)$assignee,
                    '_ss_delivery_scope'=>'Review the confirmed order scope in the private ledger; prepare onboarding and delivery plan.']]),true);
            if (is_wp_error($project) || !$project) return null;
            $project=(int)$project;$created[]=$project;
            if (get_post_meta($project,self::SOURCE,false)!==[$source] ||
                get_post_meta($project,self::ROOT,false)!==[(string)$root] ||
                !SparkSprint_Project_Acceptance::bind_order_project($project,$source['business'],$source['owner'])) return null;
            $task=wp_insert_post(wp_slash(['post_type'=>'ss_delivery_task','post_status'=>'private',
                'post_title'=>'Prepare onboarding for '.$source['reference'],
                'meta_input'=>['_ss_delivery_project'=>(string)$project,'_ss_delivery_status'=>'todo',
                    '_ss_delivery_assignee'=>(string)$assignee,
                    '_ss_delivery_scope'=>'Confirm service instructions with the administrator. Prepare the customer-safe brief, evidence and delivery checklist.']]),true);
            if (is_wp_error($task) || !$task) return null;
            $task=(int)$task;$created[]=$task;
            if (get_post_meta($task,'_ss_delivery_project',false)!==[(string)$project] ||
                get_post_meta($task,'_ss_delivery_assignee',false)!==[(string)$assignee] ||
                !add_post_meta($project,self::TASK,(string)$task,true) ||
                get_post_meta($project,self::TASK,false)!==[(string)$task]) return null;
            $last=self::preview($root);
            if (!$last || $last['source']!==$source || !self::eligible_assignee($assignee)) return null;
            $created=[]; // All related writes verified.
            return ['project'=>$project,'task'=>$task,'replay'=>false];
        } finally {
            foreach (array_reverse($created) as $id) wp_delete_post($id,true);
            delete_option($lock);
        }
    }

    private static function field(string $name): string {
        return isset($_POST[$name])&&is_string($_POST[$name])?wp_unslash($_POST[$name]):'';
    }

    public static function handle(): void {
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !self::admin()) wp_die('Delivery handoff unavailable.','',['response'=>403]);
        check_admin_referer(self::ACTION);
        $result=self::create(self::id(self::field('order_root')),self::id(self::field('order_version')),
            self::field('order_fingerprint'),self::id(self::field('assignee')),self::field('confirmed')==='1');
        if (!$result) wp_die('No delivery handoff was created. Check order, current revision, customer mapping, assigned delivery member or existing project.','',['response'=>409]);
        wp_safe_redirect(add_query_arg(['page'=>'ss-project-acceptance','ss_order_project'=>$result['project'],'ss_order_task'=>$result['task'],
            'ss_order_result'=>$result['replay']?'existing':'created','ss_delivery_order'=>self::id(self::field('order_root'))],admin_url('admin.php')),303);
        exit;
    }

    /** Embedded on the existing ERP Client Reviews destination. */
    public static function panel(): void {
        if (!self::admin()) return;
        echo '<section class="ss-project-order-handoff"><h2>Start delivery from a reconciled order</h2><p>Preview the latest closed order, confirm its scope and choose a delivery owner. Creates one private project and one assigned onboarding task. This does not charge, notify or publish anything.</p>';
        $root=self::id(isset($_GET['ss_delivery_order'])&&is_string($_GET['ss_delivery_order'])?wp_unslash($_GET['ss_delivery_order']):'');
        printf('<form method="get" action="%s"><input type="hidden" name="page" value="ss-project-acceptance"><label>Order root ID <input type="number" name="ss_delivery_order" value="%s" min="1" required></label><button type="submit" class="button">Preview confirmed order</button></form>',esc_url(admin_url('admin.php')),esc_attr($root?:''));
        if (!$root) {echo '</section>';return;}
        $preview=self::preview($root);
        if (!$preview) {echo '<p>No eligible current order. It must be a mapped, reconciled, positive-amount closed order, not a draft, invoice or unconfirmed payment.</p></section>';return;}
        $s=$preview['source'];
        $previous=self::existing($root);
        if ($previous) {
            echo '<p>A delivery record already references this order. Verify its existing project and assignment; a revised order cannot create another project.</p>';
            if(count($previous)===1&&get_post_status((int)$previous[0])==='private')printf('<p><a href="%s">Open existing delivery project #%d</a></p>',esc_url(get_edit_post_link((int)$previous[0])),(int)$previous[0]);
            echo '</section>';return;
        }
        printf('<p>Order %s · revision record #%d · business #%d · recorded CAD %s</p><p>%s</p>',
            esc_html($s['reference']),$s['version'],$s['business'],esc_html(number_format($s['paid_cents']/100,2,'.','')),nl2br(esc_html($preview['scope'])));
        printf('<form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="order_root" value="%d"><input type="hidden" name="order_version" value="%d"><input type="hidden" name="order_fingerprint" value="%s">',esc_url(admin_url('admin-post.php')),esc_attr(self::ACTION),$s['root'],$s['version'],esc_attr($s['fingerprint']));
        wp_nonce_field(self::ACTION);
        // Limit enumeration, including no customer identities. Exact member validation runs again on submission.
        $ids=get_users(['role__in'=>['administrator','sparksprint_delivery_staff'],'number'=>100,'fields'=>'ID','orderby'=>'ID']);
        echo '<label>Delivery owner <select name="assignee" required><option value="">Select eligible staff / administrator</option>';
        foreach($ids as $id)if(self::eligible_assignee((int)$id)) { $u=get_user_by('id',$id);printf('<option value="%d">%s (#%d)</option>',(int)$id,esc_html($u->display_name),(int)$id); }
        echo '</select></label><label><input type="checkbox" name="confirmed" value="1" required> I reviewed the exact recorded order and authorize this internal delivery assignment.</label><button type="submit" class="button button-primary">Create assigned delivery project</button></form></section>';
    }
}
