<?php
/** Local, bounded, privacy-minimized consent receipt storage. */
defined('ABSPATH') || exit;
final class SSCM_Records {
    const SCHEMA='1'; const LIMIT=10000; const DAILY_LIMIT=1000;
    static function table() { global $wpdb; return $wpdb->prefix.'sscm_consent_records'; }
    static function install() {
        global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $table=self::table(); $collate=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $table (receipt char(64) NOT NULL, recorded_at datetime NOT NULL, policy varchar(32) NOT NULL, preferences tinyint(1) NOT NULL, statistics tinyint(1) NOT NULL, marketing tinyint(1) NOT NULL, action varchar(12) NOT NULL, PRIMARY KEY  (receipt), KEY recorded_at (recorded_at)) $collate;");
        update_option('sscm_records_schema',self::SCHEMA,false);
        if (!wp_next_scheduled('sscm_prune_records')) wp_schedule_event(time()+DAY_IN_SECONDS,'daily','sscm_prune_records');
    }
    static function active() { return SSCM_Local::enabled() && !empty(SSCM_Local::settings()['records']) && get_option('sscm_records_schema')===self::SCHEMA; }
    static function same_origin($origin) {
        $a=wp_parse_url(home_url('/')); $b=wp_parse_url($origin);
        if(!is_array($a)||!is_array($b)||isset($b['path'])||isset($b['query'])||isset($b['fragment'])||isset($b['user']))return false;
        return strtolower($a['scheme']??'')===strtolower($b['scheme']??'')&&strtolower($a['host']??'')===strtolower($b['host']??'')&&($a['port']??(($a['scheme']??'')==='https'?443:80))===($b['port']??(($b['scheme']??'')==='https'?443:80));
    }
    static function retention_cutoff($now=null) {
        $days=max(1,min(365,(int)SSCM_Local::settings()['days']));
        return gmdate('Y-m-d H:i:s',($now??time())-$days*DAY_IN_SECONDS);
    }
    static function prune() {
        if(get_option('sscm_records_schema')!==self::SCHEMA)return; global $wpdb; $table=self::table();
        return $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE recorded_at < %s",self::retention_cutoff()));
    }
    static function validated_entry($post,$now=null) {
        $get=static function($k)use($post){return isset($post[$k])&&is_string($post[$k])?wp_unslash($post[$k]):'';};
        $receipt=$get('receipt'); $policy=$get('policy'); $action=$get('choice_action'); $settings=SSCM_Local::settings();
        if(!preg_match('/\A[a-f0-9]{32}\z/D',$receipt)||!hash_equals($settings['policy_version'],$policy)||!in_array($action,array('accept','reject','custom'),true))return null;
        $p=$get('preferences');$s=$get('statistics');$m=$get('marketing');
        if(!in_array($p,array('0','1'),true)||!in_array($s,array('0','1'),true)||!in_array($m,array('0','1'),true))return null;
        if($action==='reject'&&($p!=='0'||$s!=='0'||$m!=='0'))return null;
        if($action==='accept'&&($p!=='1'||$s!=='1'))return null; // GPC may legitimately deny marketing.
        return array('receipt'=>hash('sha256',$receipt),'recorded_at'=>gmdate('Y-m-d H:i:s',$now??time()),'policy'=>$policy,'preferences'=>(int)$p,'statistics'=>(int)$s,'marketing'=>(int)$m,'action'=>$action);
    }
    static function lock_name() {
        return 'sscm_'.substr(hash('sha256',(defined('DB_NAME')?DB_NAME:'').'|'.self::table()),0,56);
    }
    // Serialize receipt deduplication, count checks and insert with MySQL/MariaDB's
    // connection-scoped advisory lock. Failure to obtain the lock is nonfatal to consent.
    static function store($entry) {
        global $wpdb; $table=self::table(); $lock=self::lock_name();
        $acquired=$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)',$lock));
        if((string)$acquired!=='1'||$wpdb->last_error!=='')return 503;
        try {
            $existing=$wpdb->get_var($wpdb->prepare("SELECT receipt FROM $table WHERE receipt=%s",$entry['receipt']));
            if($wpdb->last_error!=='')return 503;
            if($existing===$entry['receipt'])return 200;
            $total=$wpdb->get_var("SELECT COUNT(*) FROM $table");
            if($wpdb->last_error!==''||!is_numeric($total))return 503;
            if((int)$total>=self::LIMIT) {
                // Scheduled cleanup may be delayed on a low-traffic installation.
                if(self::prune()===false)return 503;
                $total=$wpdb->get_var("SELECT COUNT(*) FROM $table");
                if($wpdb->last_error!==''||!is_numeric($total))return 503;
                if((int)$total>=self::LIMIT)return 429;
            }
            $day=substr($entry['recorded_at'],0,10).' 00:00:00';
            $daily=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE recorded_at >= %s",$day));
            if($wpdb->last_error!==''||!is_numeric($daily))return 503;
            if((int)$daily>=self::DAILY_LIMIT)return 429;
            if(!$wpdb->insert($table,$entry,array('%s','%s','%s','%d','%d','%d','%s')))return 503;
            return 200;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock));
        }
    }
    static function record() {
        if(!self::active()||($_SERVER['REQUEST_METHOD']??'')!=='POST'||(int)($_SERVER['CONTENT_LENGTH']??0)>2048||!self::same_origin((string)($_SERVER['HTTP_ORIGIN']??''))||!check_ajax_referer('sscm_record','nonce',false))wp_send_json_error(array('message'=>'Not available'),403);
        $entry=self::validated_entry($_POST);
        if($entry===null)wp_send_json_error(array('message'=>'Invalid receipt'),400);
        $status=self::store($entry);
        if($status===429)wp_send_json_error(array('message'=>'Local retention capacity reached'),429);
        if($status!==200)wp_send_json_error(array('message'=>'Could not store receipt'),503);
        wp_send_json_success(array('recorded'=>true));
    }
    static function summary() {
        if(!current_user_can('manage_options')||get_option('sscm_records_schema')!==self::SCHEMA)return array();global $wpdb;$table=self::table();
        return (array)$wpdb->get_row("SELECT COUNT(*) AS total, COALESCE(SUM(preferences),0) AS preferences, COALESCE(SUM(statistics),0) AS statistics, COALESCE(SUM(marketing),0) AS marketing FROM $table",ARRAY_A);
    }
    static function admin() {
        if(!current_user_can('manage_options'))wp_die('Permission denied.');
        $summary=self::summary(); ?><p>Local receipt logging: <?php echo self::active()?'Enabled':'Disabled'; ?>. Records contain a one-time hashed receipt, timestamp, policy version, category choices and action. No IP, URL, email, user-agent or customer/account identifier.</p><p>Totals: <?php foreach($summary as $key=>$value) echo esc_html($key.': '.$value.'  '); ?></p><p>Records are browser-submitted declarations, not verified identity or complete legal proof. Logging failures do not allow optional tracking without consent.</p><p><a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=sscm_export_records'),'sscm_export_records')); ?>">Export local consent records (CSV)</a></p><p>Retention follows the configured choice duration (maximum 365 days). Capacity limits prevent unbounded storage; monitor capacity and export as needed.</p><?php
    }
    static function export() {
        if(!current_user_can('manage_options'))wp_die('Permission denied.');check_admin_referer('sscm_export_records');
        if(get_option('sscm_records_schema')!==self::SCHEMA)wp_die('Record table unavailable.');
        global $wpdb;$table=self::table();$rows=$wpdb->get_results("SELECT receipt,recorded_at,policy,preferences,statistics,marketing,action FROM $table ORDER BY recorded_at DESC LIMIT 10000",ARRAY_A);
        nocache_headers();header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="sparksprint-consent-records.csv"');$fp=fopen('php://output','w');
        self::write_csv($fp,(array)$rows);fclose($fp);exit;
    }
    static function write_csv($fp,$rows) {
        fputcsv($fp,array('receipt_sha256','recorded_at_utc','policy_version','preferences','statistics','marketing','action'));
        $fields=array('receipt','recorded_at','policy','preferences','statistics','marketing','action');
        foreach($rows as $row){
            $policy=(string)($row['policy']??'');
            if(preg_match('/\A[\x00-\x20]*[=+\-@]/',$policy))$row['policy']="'".$policy;
            fputcsv($fp,array_map(static function($key)use($row){return $row[$key]??'';},$fields));
        }
    }
    static function boot() {add_action('wp_ajax_nopriv_sscm_record',array(__CLASS__,'record'));add_action('wp_ajax_sscm_record',array(__CLASS__,'record'));add_action('admin_post_sscm_export_records',array(__CLASS__,'export'));add_action('sscm_prune_records',array(__CLASS__,'prune'));add_action('admin_init',static function(){if(current_user_can('manage_options')&&get_option('sscm_records_schema')!==self::SCHEMA)self::install();});}
}
