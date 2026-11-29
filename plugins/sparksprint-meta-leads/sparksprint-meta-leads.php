<?php
/**
 * Plugin Name: SparkSprint Meta Leads
 * Description: Receive authorized Meta lead notifications and import into SparkSprint Leads. Disabled without explicit configuration.
 * Version: 0.1.1
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 */
if (!defined('ABSPATH')) exit;
final class SparkSprint_Meta_Leads {
    const JOB = 'sparksprint_meta_leads_process';
    static function config() {
        $names = ['APP_SECRET','VERIFY_TOKEN','PAGE_TOKEN','PAGE_ID','GRAPH_VERSION','FORM_IDS'];
        $out = [];
        foreach ($names as $n) {
            $key = 'SPARKSPRINT_META_'.$n;
            if (!defined($key) || !is_string(constant($key)) || !constant($key)) return null;
            $out[$n] = constant($key);
        }
        if (!preg_match('/^v[0-9]+\.[0-9]+$/D',$out['GRAPH_VERSION']) || !self::id($out['PAGE_ID']) || !preg_match('/^[0-9]+(?:,[0-9]+)*$/D',$out['FORM_IDS'])) return null;
        if (strlen($out['VERIFY_TOKEN']) < 32 || strlen($out['APP_SECRET']) < 16) return null;
        return $out;
    }
    static function id($v) { return is_string($v) && preg_match('/^[0-9]{1,30}$/D',$v); }
    static function table() { global $wpdb; return $wpdb->prefix.'sparksprint_meta_lead_queue'; }
    static function activate() {
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $table=self::table(); $collation=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            lead_id varchar(30) NOT NULL,
            form_id varchar(30) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            attempts int unsigned NOT NULL DEFAULT 0,
            available_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (lead_id),
            KEY work (status,available_at)
        ) {$collation};");
        if (!wp_next_scheduled(self::JOB)) wp_schedule_event(time()+60, 'hourly', self::JOB);
    }
    static function deactivate() { wp_clear_scheduled_hook(self::JOB); }
    static function menu() {
        add_management_page('SparkSprint Meta Leads','SparkSprint Meta Leads','manage_options','sparksprint-meta-leads',[__CLASS__,'admin']);
    }
    static function admin() {
        if (!current_user_can('manage_options')) wp_die('Not authorized.');
        global $wpdb;
        $table=self::table();
        $rows=$wpdb->get_results("SELECT status, COUNT(*) AS total FROM {$table} GROUP BY status",ARRAY_A);
        echo '<div class="wrap"><h1>SparkSprint Meta Leads</h1><p>Configuration: '.(self::config()?'Present, not provider-verified':'Not configured').'</p><p>CRM: '.(class_exists('SparkSprint_Leads')?'Available':'Not available').'</p><p>Queue status is not proof of Meta approval or successful connection.</p><table class="widefat"><thead><tr><th>Status</th><th>Count</th></tr></thead><tbody>';
        foreach ($rows?:[] as $row) echo '<tr><td>'.esc_html($row['status']).'</td><td>'.esc_html($row['total']).'</td></tr>';
        echo '</tbody></table></div>';
    }
    static function routes() {
        register_rest_route('sparksprint-meta/v1','/leads', [
            ['methods'=>'GET','callback'=>[__CLASS__,'verify'],'permission_callback'=>'__return_true'],
            ['methods'=>'POST','callback'=>[__CLASS__,'receive'],'permission_callback'=>'__return_true'],
        ]);
    }
    static function verify($request) {
        $c=self::config(); $q=$request->get_query_params();
        $mode=$q['hub_mode']??$q['hub.mode']??''; $token=$q['hub_verify_token']??$q['hub.verify_token']??''; $challenge=$q['hub_challenge']??$q['hub.challenge']??'';
        if (!$c || $mode!=='subscribe' || !is_string($token) || !hash_equals($c['VERIFY_TOKEN'],$token) || !is_string($challenge) || !preg_match('/^[0-9]{1,30}$/D',$challenge)) return new WP_Error('denied','Verification denied',['status'=>403]);
        // Meta requires an exact raw plaintext challenge, not a JSON-encoded string.
        $response=new WP_REST_Response($challenge,200); $response->header('Content-Type','text/plain; charset=utf-8'); return $response;
    }
    static function raw_challenge($served,$result,$request,$server) {
        if (!$served && $request->get_route()==='/sparksprint-meta/v1/leads' && $request->get_method()==='GET' && $result->get_status()===200) { echo $result->get_data(); return true; }
        return $served;
    }
    static function receive($request) {
        $c=self::config(); if (!$c) return new WP_Error('unavailable','Integration not configured',['status'=>503]);
        $raw=$request->get_body(); if (strlen($raw)>262144) return new WP_Error('large','Payload too large',['status'=>413]);
        $signature=$request->get_header('x-hub-signature-256');
        if (!is_string($signature) || !hash_equals('sha256='.hash_hmac('sha256',$raw,$c['APP_SECRET']),$signature)) return new WP_Error('denied','Invalid request',['status'=>403]);
        $data=json_decode($raw,true,512,JSON_BIGINT_AS_STRING); if (!is_array($data) || ($data['object']??null)!=='page' || !is_array($data['entry']??null)) return new WP_Error('invalid','Invalid payload',['status'=>400]);
        global $wpdb; $table=self::table(); $now=current_time('mysql',true); $forms=explode(',',$c['FORM_IDS']);
        foreach ($data['entry'] as $entry) {
            if (!is_array($entry) || (string)($entry['id']??'')!==$c['PAGE_ID'] || !is_array($entry['changes']??null)) continue;
            foreach ($entry['changes'] as $change) {
                if (!is_array($change) || ($change['field']??null)!=='leadgen' || !is_array($change['value']??null)) continue;
                $v=$change['value']; $id=is_int($v['leadgen_id']??null)?(string)$v['leadgen_id']:($v['leadgen_id']??''); $form=is_int($v['form_id']??null)?(string)$v['form_id']:($v['form_id']??'');
                if (!self::id($id) || !self::id($form) || !in_array($form,$forms,true) || (string)($v['page_id']??'')!==$c['PAGE_ID']) continue;
                $ok=$wpdb->query($wpdb->prepare("INSERT INTO {$table} (lead_id,form_id,status,available_at,updated_at) VALUES (%s,%s,'pending',%s,%s) ON DUPLICATE KEY UPDATE lead_id=lead_id",$id,$form,$now,$now));
                if ($ok===false) return new WP_Error('storage','Queue unavailable',['status'=>503]);
            }
        }
        return new WP_REST_Response(['accepted'=>true],200);
    }
    static function process() {
        $c=self::config(); if (!$c || !class_exists('SparkSprint_Leads')) return;
        global $wpdb; $table=self::table(); $now=current_time('mysql',true);
        // Reclaim interrupted workers after a bounded lease; stale writes remain idempotent.
        $stale=gmdate('Y-m-d H:i:s',time()-900);
        $wpdb->query($wpdb->prepare("UPDATE {$table} SET status='pending',available_at=%s WHERE status='working' AND updated_at < %s",$now,$stale));
        $jobs=$wpdb->get_results($wpdb->prepare("SELECT lead_id,form_id,attempts FROM {$table} WHERE status='pending' AND available_at <= %s ORDER BY available_at LIMIT 10",$now),ARRAY_A);
        foreach ($jobs?:[] as $job) {
            $id=$job['lead_id']; $attempt=(int)$job['attempts']+1;
            if ($wpdb->query($wpdb->prepare("UPDATE {$table} SET status='working',attempts=%d,updated_at=%s WHERE lead_id=%s AND status='pending'",$attempt,$now,$id))!==1) continue;
            $result=self::fetch($c,$job);
            $status=in_array($result,['created','duplicate','review'],true)?$result:($attempt>=6?'failed':'pending');
            $retry=gmdate('Y-m-d H:i:s',time()+min(3600,60*(2**min(6,$attempt))));
            $wpdb->query($wpdb->prepare("UPDATE {$table} SET status=%s,available_at=%s,updated_at=%s WHERE lead_id=%s AND attempts=%d AND status='working'",$status,$retry,current_time('mysql',true),$id,$attempt));
        }
    }
    static function fetch($c,$job) {
        if (!self::id($job['lead_id']) || !in_array($job['form_id'],explode(',',$c['FORM_IDS']),true)) return 'review';
        $url='https://graph.facebook.com/'.$c['GRAPH_VERSION'].'/'.$job['lead_id'].'?fields=id,form_id,field_data';
        $response=wp_safe_remote_get($url,['headers'=>['Authorization'=>'Bearer '.$c['PAGE_TOKEN']],'timeout'=>10,'redirection'=>0,'limit_response_size'=>65536]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response)!==200) return 'retry';
        $data=json_decode(wp_remote_retrieve_body($response),true);
        if (!is_array($data) || ($data['id']??null)!==$job['lead_id'] || (string)($data['form_id']??'')!==$job['form_id'] || !is_array($data['field_data']??null)) return 'review';
        $fields=[]; foreach ($data['field_data'] as $f) {if (is_array($f) && is_string($f['name']??null) && is_string($f['values'][0]??null)) $fields[$f['name']]=$f['values'][0];}
        // Only approved business lead fields; no inferred marketing or reply consent.
        $input=['email'=>$fields['email']??'','business'=>$fields['company_name']??$fields['business_name']??'','contact_name'=>$fields['full_name']??'','phone'=>$fields['phone_number']??'','service'=>'Other'];
        $validated=SparkSprint_Leads::validate($input,false); if (is_wp_error($validated)) return 'review';
        $validated['source']='Meta lead form';
        global $wpdb; $table=SparkSprint_Leads::table();
        $lookup=$wpdb->prepare("SELECT id FROM {$table} WHERE email_key=%s",$validated['email_key']);
        if ($wpdb->get_var($lookup)) return 'duplicate';
        // Existing CRM unique index prevents overwriting contact preferences during retry/race.
        $old=$wpdb->suppress_errors(true); $saved=$wpdb->insert($table,$validated); $wpdb->suppress_errors($old);
        if ($saved!==false) return 'created';
        return $wpdb->get_var($lookup)?'duplicate':'retry';
    }
}
register_activation_hook(__FILE__,['SparkSprint_Meta_Leads','activate']);
register_deactivation_hook(__FILE__,['SparkSprint_Meta_Leads','deactivate']);
add_action('admin_menu',['SparkSprint_Meta_Leads','menu']);
add_action('rest_api_init',['SparkSprint_Meta_Leads','routes']);
add_filter('rest_pre_serve_request',['SparkSprint_Meta_Leads','raw_challenge'],10,4);
add_action(SparkSprint_Meta_Leads::JOB,['SparkSprint_Meta_Leads','process']);
