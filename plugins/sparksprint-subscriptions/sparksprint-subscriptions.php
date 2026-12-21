<?php
/**
 * Plugin Name: SparkSprint Subscriptions
 * Description: Private manual recurring-service register and renewal review dates. Does not collect or initiate payments.
 * Version: 0.2.1
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 * Text Domain: sparksprint-subscriptions
 */
namespace SparkSprint\Subscriptions;
defined('ABSPATH') || exit;
require_once __DIR__ . '/includes/class-record.php';
require_once __DIR__ . '/includes/class-renewal.php';

final class Plugin {
    private const CAP = 'manage_options';
    private const PAGE = 'sparksprint-subscriptions';
    private const SCHEMA = 'ss_subscriptions_schema';
    public static function table(): string {
        global $wpdb;
        return $wpdb->prefix . 'sparksprint_subscriptions';
    }
    public static function boot(): void {
        Renewal::boot();
        add_action('admin_init',[self::class,'upgrade']);
        add_action('admin_menu', [self::class,'menu']);
        add_action('admin_post_ss_subscription_save', [self::class,'save']);
    }
    public static function install($network_wide = false): void {
        if ($network_wide) { wp_die('Activate separately on each site.'); }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            reference varchar(64) NOT NULL,
            customer_ref varchar(64) NOT NULL,
            plan varchar(120) NOT NULL,
            amount_cents int(10) unsigned NOT NULL,
            cycle varchar(16) NOT NULL,
            review_date date NOT NULL,
            status varchar(16) NOT NULL,
            business_id bigint(20) unsigned NOT NULL DEFAULT 0,
            owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
            renewal_data longtext NULL,
            revision bigint(20) unsigned NOT NULL DEFAULT 1,
            created_at datetime NOT NULL,
            created_by bigint(20) unsigned NOT NULL,
            updated_at datetime NOT NULL,
            updated_by bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY reference (reference),
            KEY review_status (status, review_date),
            KEY customer_owner (business_id, owner_id)
        ) $charset;");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            wp_die('Subscription storage creation failed.');
        }
        $columns=$wpdb->get_col("SHOW COLUMNS FROM $table");
        if(!is_array($columns)||array_diff(['business_id','owner_id','renewal_data'],$columns))wp_die('Subscription renewal storage upgrade failed.');
        update_option(self::SCHEMA,'2',false);
    }
    public static function storage_ready(): bool {return (string)get_option(self::SCHEMA)==='2';}
    public static function upgrade(): void {
        if(current_user_can(self::CAP)&&(string)get_option(self::SCHEMA)==='1')self::install(false);
    }
    public static function menu(): void {
        add_menu_page('SparkSprint Subscriptions','Subscriptions',self::CAP,self::PAGE,[self::class,'screen'],'dashicons-calendar-alt');
    }
    private static function guard(): void {
        if (!current_user_can(self::CAP)) { wp_die('Access denied.', '', ['response'=>403]); }
        if (!self::storage_ready()) { wp_die('Subscription storage is not ready. Reactivate on staging.'); }
    }
    private static function field(string $name): string {
        $value = $_POST[$name] ?? '';
        if (!is_string($value)) { throw new \InvalidArgumentException('Invalid input.'); }
        return trim(wp_unslash($value));
    }
    private static function id($value): int {
        return is_string($value) && preg_match('/\A[1-9][0-9]{0,18}\z/D',$value) && (string)(int)$value === $value ? (int)$value : 0;
    }
    public static function url(array $args=[]): string {
        return add_query_arg(array_merge(['page'=>self::PAGE],$args),admin_url('admin.php'));
    }
    public static function find(int $id): ?object {
        global $wpdb;
        $table=self::table();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d",$id)) ?: null;
    }
    public static function save(): void {
        self::guard();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('POST required.', '', ['response'=>405]); }
        check_admin_referer('ss_subscription_save');
        global $wpdb;
        $table=self::table();
        try {
            $raw_id = self::field('id');
            $id = self::id($raw_id);
            if ($raw_id !== '' && !$id) { throw new \InvalidArgumentException('Invalid record ID.'); }
            $old = $id ? self::find($id) : null;
            if ($id && !$old) { throw new \InvalidArgumentException('Record not found.'); }
            $ref = Record::reference(self::field('reference'));
            $customer = Record::reference(self::field('customer_ref'));
            $plan = sanitize_text_field(self::field('plan'));
            if ($plan === '' || strlen($plan)>120) { throw new \InvalidArgumentException('Plan name is required and limited to 120 bytes.'); }
            $cycle = self::field('cycle');
            $status = self::field('status');
            if (!isset(Record::CYCLES[$cycle]) || !Record::can_transition($old ? $old->status : 'draft',$status)) {
                throw new \InvalidArgumentException('Invalid billing cycle or status transition.');
            }
            $amount = Record::cents(self::field('amount'));
            $date = Record::date(self::field('review_date'));
            $now = current_time('mysql',true);
            $actor = get_current_user_id();
            $values = ['reference'=>$ref,'customer_ref'=>$customer,'plan'=>$plan,
                'amount_cents'=>$amount,'cycle'=>$cycle,'review_date'=>$date,'status'=>$status,'updated_at'=>$now,'updated_by'=>$actor];
            $format = ['%s','%s','%s','%d','%s','%s','%s','%s','%d'];
            if ($old) {
                if ($ref !== $old->reference || $customer !== $old->customer_ref) {
                    throw new \InvalidArgumentException('Reference and customer cannot be changed.');
                }
                if ($old->status === 'cancelled') { throw new \InvalidArgumentException('Cancelled records are retained read-only.'); }
                $revision = self::id(self::field('revision'));
                if (!$revision || $revision !== (int)$old->revision) { throw new \InvalidArgumentException('Record changed. Reload the latest copy.'); }
                $values['revision'] = $revision+1;
                $format[] = '%d';
                $ok = $wpdb->update($table,$values,['id'=>$id,'revision'=>$revision],$format,['%d','%d']);
            } else {
                $values['created_at']=$now; $values['created_by']=$actor;
                $format[]='%s'; $format[]='%d';
                $ok = $wpdb->insert($table,$values,$format);
                $id = (int)$wpdb->insert_id;
            }
            if ($ok !== 1) { throw new \RuntimeException('Record was not saved; check for a duplicate reference or stale edit.'); }
            if (!self::find($id)) { throw new \RuntimeException('Saved row could not be read back.'); }
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            wp_die(esc_html($e->getMessage()),'Subscription not saved',['response'=>400,'back_link'=>true]);
        }
        wp_safe_redirect(self::url(['edit'=>$id,'saved'=>1])); exit;
    }
    private static function input(string $name,string $label,string $value,int $length,bool $readonly=false,string $type='text'): void {
        printf('<p><label for="%1$s">%2$s</label><br><input class="regular-text" id="%1$s" name="%1$s" type="%3$s" maxlength="%4$d" value="%5$s" required%6$s></p>',
            esc_attr($name),esc_html($label),esc_attr($type),$length,esc_attr($value),$readonly?' readonly':'');
    }
    private static function selection(string $name,string $label,array $options,string $value): void {
        echo '<p><label for="'.esc_attr($name).'">'.esc_html($label).'</label><br><select name="'.esc_attr($name).'" id="'.esc_attr($name).'">';
        foreach ($options as $key=>$caption) {
            echo '<option value="'.esc_attr($key).'"'.selected($value,$key,false).'>'.esc_html($caption).'</option>';
        }
        echo '</select></p>';
    }
    public static function screen(): void {
        self::guard();
        global $wpdb;
        $table=self::table();
        $requested=self::id($_GET['edit'] ?? '');
        $row=$requested ? self::find($requested):null;
        $d=$row ? (array)$row : ['id'=>'','revision'=>'','reference'=>'','customer_ref'=>'','plan'=>'','amount_cents'=>0,'cycle'=>'monthly','review_date'=>wp_date('Y-m-d'),'status'=>'draft'];
        echo '<div class="wrap"><h1>SparkSprint Subscriptions</h1><p>Private manual records only. Review dates do not schedule charging, payments, emails or renewals; never enter card or bank data.</p>';
        echo '<p><a href="'.esc_url(self::url()).'">Create a record</a></p>';
        if ($row && isset($_GET['saved'])) { echo '<div class="notice notice-success"><p>Subscription record saved.</p></div>'; }
        if ($requested && !$row) { echo '<p>Record not found. Use Create a record.</p>'; }
        elseif (!$row || $row->status !== 'cancelled') {
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
            wp_nonce_field('ss_subscription_save');
            echo '<input type="hidden" name="action" value="ss_subscription_save"><input type="hidden" name="id" value="'.esc_attr((string)$d['id']).'"><input type="hidden" name="revision" value="'.esc_attr((string)$d['revision']).'">';
            self::input('reference','Unique subscription reference',$d['reference'],64,(bool)$row);
            self::input('customer_ref','Customer business reference',$d['customer_ref'],64,(bool)$row);
            self::input('plan','Service plan',$d['plan'],120);
            self::input('amount','Price per cycle (CAD)',Record::decimal((int)$d['amount_cents']),9);
            self::selection('cycle','Billing cycle',Record::CYCLES,$d['cycle']);
            self::input('review_date','Manual renewal review date',$d['review_date'],10,false,'date');
            self::selection('status','Status',array_filter(Record::STATUSES,static function($key) use($d){return Record::can_transition($d['status'],$key);},ARRAY_FILTER_USE_KEY),$d['status']);
            submit_button('Save private subscription');
            echo '</form>';
        } else { echo '<p>Cancelled record retained read-only.</p>'; }
        if($row) Renewal::admin_panel($row);
        $page=max(1,self::id($_GET['paged'] ?? '1'));
        $offset=($page-1)*30;
        if ($page>1000000) {wp_die('Invalid page.');}
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table ORDER BY review_date ASC,id DESC LIMIT 31 OFFSET %d",$offset));
        echo '<h2>Renewal review register</h2><table class="widefat striped"><thead><tr><th>Reference</th><th>Customer</th><th>Plan</th><th>Price / cycle</th><th>Review date</th><th>Status</th><th>Service renewal</th><th>Review</th></tr></thead><tbody>';
        foreach (array_slice($rows ?: [],0,30) as $r) {
            echo '<tr><td>'.esc_html($r->reference).'</td><td>'.esc_html($r->customer_ref).'</td><td>'.esc_html($r->plan).'</td><td>'.esc_html('CAD '.Record::decimal((int)$r->amount_cents).' / '.$r->cycle).'</td><td>'.esc_html($r->review_date).'</td><td>'.esc_html($r->status).'</td><td>'.esc_html(Renewal::summary($r)).'</td><td><a href="'.esc_url(self::url(['edit'=>$r->id])).'">Open</a></td></tr>';
        }
        if (!$rows) { echo '<tr><td colspan="8">No records on this page.</td></tr>'; }
        echo '</tbody></table>';
        if ($page>1) { echo '<p><a href="'.esc_url(self::url(['paged'=>$page-1])).'">Previous page</a></p>'; }
        if (count($rows ?: [])>30) { echo '<p><a href="'.esc_url(self::url(['paged'=>$page+1])).'">Next page</a></p>'; }
        echo '</div>';
    }
}
register_activation_hook(__FILE__,[Plugin::class,'install']);
Plugin::boot();
