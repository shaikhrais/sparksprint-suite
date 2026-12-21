<?php
/**
 * Plugin Name: SparkSprint Partners
 * Description: Private partner directory and manually managed referral pipeline. Sends no communications or compensation.
 * Version: 0.2.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 * Text Domain: sparksprint-partners
 */
namespace SparkSprint\Partners;
defined('ABSPATH') || exit;
require_once __DIR__ . '/includes/class-record.php';
final class Plugin {
    private const CAP='manage_options';
    private const PAGE='sparksprint-partners';
    private const SCHEMA='ss_partners_schema';
    private const SCHEMA_VERSION='2';
    private static function table(string $type): string {
        global $wpdb;
        return $wpdb->prefix . ($type === 'partner' ? 'sparksprint_partners' : 'sparksprint_referrals');
    }
    public static function boot(): void {
        add_action('admin_init',[self::class,'upgrade']);
        add_action('admin_menu',[self::class,'menu']);
        add_action('admin_post_ss_partner_save',[self::class,'save_partner']);
        add_action('admin_post_ss_referral_save',[self::class,'save_referral']);
    }
    public static function upgrade(): void {
        if (!current_user_can(self::CAP) || (string)get_option(self::SCHEMA)===self::SCHEMA_VERSION) {return;}
        // Versions use additive dbDelta migration; never delete legacy records.
        if ((string)get_option(self::SCHEMA)==='1') {self::install(false);}
    }
    public static function install($network_wide=false): void {
        if ($network_wide) { wp_die('Activate separately on each site.'); }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset=$wpdb->get_charset_collate();
        $p=self::table('partner');
        $r=self::table('referral');
        dbDelta("CREATE TABLE $p (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            reference varchar(64) NOT NULL,
            business varchar(120) NOT NULL,
            status varchar(16) NOT NULL,
            notes varchar(1000) NOT NULL DEFAULT '',
            owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
            followup_due varchar(10) NOT NULL DEFAULT '',
            next_action varchar(500) NOT NULL DEFAULT '',
            onboarding varchar(16) NOT NULL DEFAULT 'not-started',
            scope_evidence varchar(1000) NOT NULL DEFAULT '',
            agreement_evidence varchar(1000) NOT NULL DEFAULT '',
            privacy_evidence varchar(1000) NOT NULL DEFAULT '',
            revision bigint(20) unsigned NOT NULL DEFAULT 1,
            created_at datetime NOT NULL,
            created_by bigint(20) unsigned NOT NULL,
            updated_at datetime NOT NULL,
            updated_by bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY reference (reference),
            KEY status (status),
            KEY owner_due (owner_id,followup_due)
        ) $charset;");
        dbDelta("CREATE TABLE $r (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            reference varchar(64) NOT NULL,
            partner_id bigint(20) unsigned NOT NULL,
            lead_ref varchar(64) NOT NULL,
            status varchar(16) NOT NULL,
            notes varchar(1000) NOT NULL DEFAULT '',
            owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
            followup_due varchar(10) NOT NULL DEFAULT '',
            next_action varchar(500) NOT NULL DEFAULT '',
            source_evidence varchar(1000) NOT NULL DEFAULT '',
            revision bigint(20) unsigned NOT NULL DEFAULT 1,
            created_at datetime NOT NULL,
            created_by bigint(20) unsigned NOT NULL,
            updated_at datetime NOT NULL,
            updated_by bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY reference (reference),
            UNIQUE KEY partner_lead (partner_id,lead_ref),
            KEY stage (status),
            KEY owner_due (owner_id,followup_due)
        ) $charset;");
        foreach ([$p,$r] as $table) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table))) !== $table) {
                wp_die('Partner storage could not be created.');
            }
        }
        $required=[$p=>['owner_id','followup_due','next_action','onboarding','scope_evidence','agreement_evidence','privacy_evidence'],
            $r=>['owner_id','followup_due','next_action','source_evidence']];
        foreach ($required as $table=>$columns) {
            foreach ($columns as $column) {
                if ($wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM $table LIKE %s",$wpdb->esc_like($column)))!==$column) {
                    wp_die('Partner schema upgrade incomplete; no records were changed by the application.');
                }
            }
        }
        update_option(self::SCHEMA,self::SCHEMA_VERSION,false);
    }
    public static function menu(): void {
        add_menu_page('SparkSprint Partners','Partners / Referrals',self::CAP,self::PAGE,[self::class,'screen'],'dashicons-groups');
    }
    private static function guard(): void {
        if (!current_user_can(self::CAP)) { wp_die('Access denied.','',['response'=>403]); }
        if ((string)get_option(self::SCHEMA)!==self::SCHEMA_VERSION) { wp_die('Storage is not ready. Reactivate on staging.'); }
    }
    private static function field(string $name): string {
        $v=$_POST[$name] ?? '';
        if (!is_string($v)) { throw new \InvalidArgumentException('Invalid input.'); }
        return trim(wp_unslash($v));
    }
    private static function id($v): int {
        return is_string($v) && preg_match('/\A[1-9][0-9]{0,18}\z/D',$v) && (string)(int)$v===$v ? (int)$v : 0;
    }
    private static function url(array $args=[]): string {
        return add_query_arg(array_merge(['page'=>self::PAGE],$args),admin_url('admin.php'));
    }
    private static function find(string $type,int $id): ?object {
        global $wpdb;
        $table=self::table($type);
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d",$id)) ?: null;
    }
    private static function evidence(string $name,int $limit=1000): string {
        $value=sanitize_textarea_field(self::field($name));
        if (strlen($value)>$limit) {throw new \InvalidArgumentException('Evidence or action exceeds its field limit.');}
        return $value;
    }
    private static function owner(string $raw): int {
        $id=self::id($raw);
        $user=$id?get_user_by('id',$id):false;
        if (!$user || !user_can($user,self::CAP)) {throw new \InvalidArgumentException('Select an existing site administrator as record owner.');}
        return $id;
    }
    public static function save_partner(): void { self::save('partner'); }
    public static function save_referral(): void { self::save('referral'); }
    private static function save(string $type): void {
        self::guard();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('POST required.','',['response'=>405]); }
        check_admin_referer('ss_'.$type.'_save');
        global $wpdb;
        $table=self::table($type);
        try {
            $raw_id=self::field('id');
            $id=self::id($raw_id);
            $old=$id ? self::find($type,$id) : null;
            if ($raw_id!=='' && (!$id || !$old)) { throw new \InvalidArgumentException('Invalid record ID.'); }
            $ref=Record::reference(self::field('reference'));
            if ($old && $old->reference!==$ref) { throw new \InvalidArgumentException('Reference cannot change.'); }
            $status=self::field('status');
            $notes=sanitize_textarea_field(self::field('notes'));
            if (strlen($notes)>1000) { throw new \InvalidArgumentException('Notes are limited to 1,000 bytes.'); }
            $values=['reference'=>$ref,'status'=>$status,'notes'=>$notes,
                'updated_at'=>current_time('mysql',true),'updated_by'=>get_current_user_id()];
            $formats=['%s','%s','%s','%s','%d'];
            $values['owner_id']=self::owner(self::field('owner_id'));$formats[]='%d';
            $values['followup_due']=Record::due_date(self::field('followup_due'));$formats[]='%s';
            $values['next_action']=self::evidence('next_action',500);$formats[]='%s';
            if ($values['followup_due']!=='' && $values['next_action']==='') {throw new \InvalidArgumentException('A due date needs a next action.');}
            if ($type==='partner') {
                $business=sanitize_text_field(self::field('business'));
                if ($business==='' || strlen($business)>120 || !isset(Record::PARTNER_STATES[$status])) {
                    throw new \InvalidArgumentException('Enter a valid business name and status.');
                }
                $values['business']=$business; $formats[]='%s';
                $onboarding=self::field('onboarding');
                $scope=self::evidence('scope_evidence');$agreement=self::evidence('agreement_evidence');$privacy=self::evidence('privacy_evidence');
                Record::onboarding($status,$onboarding,$scope,$agreement,$privacy);
                $values['onboarding']=$onboarding;$formats[]='%s';
                $values['scope_evidence']=$scope;$formats[]='%s';
                $values['agreement_evidence']=$agreement;$formats[]='%s';
                $values['privacy_evidence']=$privacy;$formats[]='%s';
            } else {
                $pid=self::id(self::field('partner_id'));
                $lead=Record::reference(self::field('lead_ref'));
                $partner=$pid ? self::find('partner',$pid) : null;
                if (!$partner || (!$old && ($partner->status!=='active' || $partner->onboarding!=='ready')) || ($old && ((int)$old->partner_id!==$pid || $old->lead_ref!==$lead))) {
                    throw new \InvalidArgumentException('Choose an active, onboarding-ready partner for new referrals. Partner and lead references are immutable.');
                }
                if (!Record::can_transition($old ? $old->status : 'received',$status) || (!$old && $status!=='received')) {
                    throw new \InvalidArgumentException('Create referrals as received and advance manually through the pipeline.');
                }
                if ($old && in_array($old->status,['converted','closed'],true)) { throw new \InvalidArgumentException('Final referrals are retained read-only.'); }
                $values['partner_id']=$pid; $formats[]='%d';
                $values['lead_ref']=$lead; $formats[]='%s';
                $source=self::evidence('source_evidence');
                Record::source($status,$source,!$old);
                $values['source_evidence']=$source;$formats[]='%s';
            }
            if ($old) {
                $revision=self::id(self::field('revision'));
                if (!$revision || (int)$old->revision!==$revision) { throw new \InvalidArgumentException('Record changed. Reload it.'); }
                $values['revision']=$revision+1; $formats[]='%d';
                $ok=$wpdb->update($table,$values,['id'=>$id,'revision'=>$revision],$formats,['%d','%d']);
            } else {
                $values['created_at']=current_time('mysql',true); $formats[]='%s';
                $values['created_by']=get_current_user_id(); $formats[]='%d';
                $ok=$wpdb->insert($table,$values,$formats);
                $id=(int)$wpdb->insert_id;
            }
            if ($ok!==1) { throw new \RuntimeException('Record was not saved. Check for a duplicate or stale edit.'); }
            if (!self::find($type,$id)) { throw new \RuntimeException('Saved row could not be read back.'); }
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            wp_die(esc_html($e->getMessage()),'Record not saved',['response'=>400,'back_link'=>true]);
        }
        wp_safe_redirect(self::url(['view'=>$type,'edit'=>$id,'saved'=>1])); exit;
    }
    private static function input(string $name,string $label,string $value,int $max,bool $readonly=false): void {
        echo '<p><label for="'.esc_attr($name).'">'.esc_html($label).'</label><br><input class="regular-text" id="'.esc_attr($name).'" name="'.esc_attr($name).'" maxlength="'.esc_attr((string)$max).'" value="'.esc_attr($value).'" required'.($readonly?' readonly':'').'></p>';
    }
    private static function selection(string $name,string $label,array $options,string $value): void {
        echo '<p><label for="'.esc_attr($name).'">'.esc_html($label).'</label><br><select id="'.esc_attr($name).'" name="'.esc_attr($name).'">';
        foreach($options as $k=>$v) { echo '<option value="'.esc_attr((string)$k).'"'.selected($value,(string)$k,false).'>'.esc_html($v).'</option>'; }
        echo '</select></p>';
    }
    private static function textarea(string $name,string $label,string $value,int $limit=1000): void {
        echo '<p><label for="'.esc_attr($name).'">'.esc_html($label).'</label><br><textarea class="large-text" name="'.esc_attr($name).'" id="'.esc_attr($name).'" rows="3" maxlength="'.esc_attr((string)$limit).'">'.esc_textarea($value).'</textarea></p>';
    }
    public static function screen(): void {
        self::guard();
        global $wpdb;
        $type=($_GET['view'] ?? '')==='referral' ? 'referral' : 'partner';
        $table=self::table($type);
        $id=self::id($_GET['edit'] ?? '');
        $r=$id ? self::find($type,$id) : null;
        $d=$r ? (array)$r : ['id'=>'','revision'=>'','reference'=>'','business'=>'','partner_id'=>'','lead_ref'=>'','status'=>$type==='partner'?'prospective':'received','notes'=>'','owner_id'=>(string)get_current_user_id(),'followup_due'=>'','next_action'=>'','onboarding'=>'not-started','scope_evidence'=>'','agreement_evidence'=>'','privacy_evidence'=>'','source_evidence'=>''];
        echo '<div class="wrap"><h1>SparkSprint Partners / Referrals</h1><p>Administrative business references only. No invitations, tracking links, outreach, incentives or payments are issued.</p>';
        echo '<p><a href="'.esc_url(self::url(['view'=>'partner'])).'">Partner directory / create partner</a> | <a href="'.esc_url(self::url(['view'=>'referral'])).'">Referral pipeline / create referral</a></p>';
        if ($r && isset($_GET['saved'])) { echo '<div class="notice notice-success"><p>Private record saved.</p></div>'; }
        if ($id && !$r) { echo '<p>Record not found.</p>'; }
        elseif ($type==='referral' && $r && in_array($r->status,['converted','closed'],true)) {
            echo '<h2>Final referral retained read-only</h2><dl>';
            foreach (['reference'=>'Reference','lead_ref'=>'Lead business reference','status'=>'Final status','source_evidence'=>'Referral source evidence','owner_id'=>'Responsible administrator ID','followup_due'=>'Last follow-up date','next_action'=>'Last recorded action','notes'=>'Business notes'] as $key=>$label) {
                echo '<dt><strong>'.esc_html($label).'</strong></dt><dd>'.esc_html((string)($d[$key]??'')).'</dd>';
            }
            echo '</dl>';
        }
        else {
            echo '<h2>'.esc_html($r?'Edit '.$type:'New '.$type).'</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
            wp_nonce_field('ss_'.$type.'_save');
            echo '<input type="hidden" name="action" value="'.esc_attr('ss_'.$type.'_save').'"><input type="hidden" name="id" value="'.esc_attr((string)$d['id']).'"><input type="hidden" name="revision" value="'.esc_attr((string)$d['revision']).'">';
            self::input('reference','Unique reference',$d['reference'],64,(bool)$r);
            if ($type==='partner') {
                self::input('business','Partner business name',$d['business'],120);
                self::selection('status','Partner status',Record::PARTNER_STATES,$d['status']);
                self::selection('onboarding','Onboarding lifecycle',Record::ONBOARDING_STATES,$d['onboarding']);
                self::textarea('scope_evidence','Service / capacity scope and qualification evidence',$d['scope_evidence']);
                self::textarea('agreement_evidence','Agreement and referral terms review evidence (no payment authorization)',$d['agreement_evidence']);
                self::textarea('privacy_evidence','Privacy and lead-sharing requirements review evidence (no personal data)',$d['privacy_evidence']);
            } else {
                self::input('partner_id','Partner record ID (from directory)',(string)$d['partner_id'],19,(bool)$r);
                self::input('lead_ref','Lead business reference',$d['lead_ref'],64,(bool)$r);
                $states=$r?array_filter(Record::REFERRAL_STATES,static function($key)use($d){return Record::can_transition($d['status'],$key);},ARRAY_FILTER_USE_KEY):['received'=>'Received'];
                self::selection('status','Referral stage',$states,$d['status']);
                self::textarea('source_evidence','Referral source evidence / intake reference (business-only; no personal details)',$d['source_evidence']);
            }
            $owners=[''=>'Choose administrator'];
            $current=wp_get_current_user();$owners[(string)$current->ID]=$current->display_name.' (#'.$current->ID.')';
            foreach (get_users(['role'=>'administrator','fields'=>['ID','display_name'],'orderby'=>'display_name','number'=>200]) as $u) {
                $owners[(string)$u->ID]=$u->display_name.' (#'.$u->ID.')';
            }
            $owned=(string)$d['owner_id'];
            if ($owned!=='0' && $owned!=='' && !isset($owners[$owned])) {
                $u=get_user_by('id',(int)$owned);if ($u && user_can($u,self::CAP)) {$owners[$owned]=$u->display_name.' (#'.$u->ID.')';}
            }
            self::selection('owner_id','Responsible administrator',$owners,$owned==='0'?'':$owned);
            echo '<p><label for="followup_due">Follow-up due date (site local date)</label><br><input type="date" id="followup_due" name="followup_due" value="'.esc_attr($d['followup_due']).'"></p>';
            self::textarea('next_action','Next manual action (no automatic outreach)',$d['next_action'],500);
            echo '<p><label for="notes">Non-sensitive business notes</label><br><textarea name="notes" id="notes" rows="4" cols="65" maxlength="1000">'.esc_textarea($d['notes']).'</textarea></p>';
            submit_button('Save private record'); echo '</form>';
        }
        $page=max(1,self::id($_GET['paged'] ?? '1'));
        if ($page>1000000) {wp_die('Invalid page.');}
        $offset=($page-1)*30;
        $late=isset($_GET['due']) && $_GET['due']==='1';
        $today=current_time('Y-m-d');
        $terminal=$type==='partner'?"'inactive'":"'converted','closed'";
        if ($late) {
            $list=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE followup_due<>'' AND followup_due<=%s AND status NOT IN ($terminal) ORDER BY followup_due ASC,id DESC LIMIT 31 OFFSET %d",$today,$offset));
        } else {
            $list=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table ORDER BY id DESC LIMIT 31 OFFSET %d",$offset));
        }
        echo '<p><a href="'.esc_url(self::url(['view'=>$type])).'">All records</a> | <a href="'.esc_url(self::url(['view'=>$type,'due'=>1])).'">Due / overdue follow-ups</a></p>';
        echo '<h2>'.esc_html($type==='partner'?'Partner directory':'Referral pipeline').'</h2><table class="widefat striped"><thead><tr><th>ID</th><th>Reference</th><th>'.esc_html($type==='partner'?'Business':'Partner / lead').'</th><th>Status / onboarding</th><th>Owner</th><th>Follow-up</th><th>Next action</th><th>Updated (UTC)</th><th>Open</th></tr></thead><tbody>';
        foreach(array_slice($list ?: [],0,30) as $item) {
            $label=$type==='partner'?$item->business:('#'.$item->partner_id.' / '.$item->lead_ref);
            $owner=$item->owner_id?get_user_by('id',(int)$item->owner_id):false;
            $owner_label=$owner && user_can($owner,self::CAP)?$owner->display_name:'Unassigned / review';
            $due=$item->followup_due;
            if ($due!=='' && $due<=$today && !in_array($item->status,['inactive','converted','closed'],true)) {$due.=' (due)';}
            $state=$item->status.($type==='partner'?' / '.$item->onboarding:'');
            echo '<tr><td>'.esc_html((string)$item->id).'</td><td>'.esc_html($item->reference).'</td><td>'.esc_html($label).'</td><td>'.esc_html($state).'</td><td>'.esc_html($owner_label).'</td><td>'.esc_html($due ?: 'Not set').'</td><td>'.esc_html($item->next_action).'</td><td>'.esc_html($item->updated_at).'</td><td><a href="'.esc_url(self::url(['view'=>$type,'edit'=>$item->id])).'">Open</a></td></tr>';
        }
        if (!$list) {echo '<tr><td colspan="9">No records on this page.</td></tr>';}
        echo '</tbody></table>';
        if ($page>1) { echo '<p><a href="'.esc_url(self::url(['view'=>$type,'paged'=>$page-1,'due'=>$late?1:0])).'">Previous page</a></p>'; }
        if(count($list ?: [])>30){echo '<p><a href="'.esc_url(self::url(['view'=>$type,'paged'=>$page+1,'due'=>$late?1:0])).'">Next page</a></p>';}
        echo '</div>';
    }
}
register_activation_hook(__FILE__,[Plugin::class,'install']);
Plugin::boot();
