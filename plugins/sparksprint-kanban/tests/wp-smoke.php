<?php
/** Real synthetic WordPress/DB test. Only on isolated local CI. */
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true ||
    wp_get_environment_type() !== 'local' || wp_parse_url(home_url('/'),PHP_URL_HOST) !== 'localhost.invalid' ||
    !defined('WP_HTTP_BLOCK_EXTERNAL') || WP_HTTP_BLOCK_EXTERNAL !== true || !current_user_can('manage_options')) {
    throw new RuntimeException('Run only in isolated local WordPress synthetic CI.');
}
(static function() {
    $assertions=0;
    $check=static function($ok,$message) use (&$assertions) {
        if (!$ok) throw new RuntimeException('FAIL: '.$message);
        $assertions++;
    };
    global $wpdb;
    $check(SparkSprint_Kanban::ready(),'existing Leads table is ready');
    $check(SparkSprint_Kanban::stages()===SparkSprint_Leads::statuses(),'canonical labels match Leads');
    $check(SparkSprint_Kanban::parse_id('7')===7 && SparkSprint_Kanban::parse_id('-1')===0 && SparkSprint_Kanban::parse_id('07')===0,'strict positive ID parse');
    $check(has_action('admin_post_'.SparkSprint_Kanban::ACTION) && !has_action('admin_post_nopriv_'.SparkSprint_Kanban::ACTION),'authenticated-only POST hook');
    require_once ABSPATH.'wp-admin/includes/user.php';
    $admin=get_current_user_id(); $viewer=0; $id=0;
    $old_post=$_POST; $old_request=$_REQUEST; $old_get=$_GET; $old_method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
    $table=SparkSprint_Leads::table();
    $suffix=substr(wp_generate_uuid4(),0,12);
    $email='kanban-'.$suffix.'@example.invalid';
    $business='Synthetic Kanban '.$suffix;
    $key=hash('sha256',$email);
    $redirect=static function($location,$status) { throw new RuntimeException('SS_KANBAN_REDIRECT:'.$status.':'.$location); };
    $die=static function() { return static function($message,$title='',$args=array()) {
        throw new RuntimeException('SS_KANBAN_DIE:'.(is_string($message)?$message:'WordPress error'));
    }; };
    add_filter('wp_redirect',$redirect,PHP_INT_MAX,2);
    add_filter('wp_die_handler',$die,PHP_INT_MAX);
    $invoke=static function(array $fields) {
        $_SERVER['REQUEST_METHOD']='POST'; $_POST=wp_slash($fields); $_REQUEST=$_POST;
        try { do_action('admin_post_'.SparkSprint_Kanban::ACTION); }
        catch (RuntimeException $e) {
            if (strpos($e->getMessage(),'SS_KANBAN_')===0) return $e->getMessage();
            throw $e;
        }
        throw new RuntimeException('Expected form redirect or rejection.');
    };
    $read=static function() use ($wpdb,$table,$key) {return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE email_key=%s",$key), ARRAY_A);};
    try {
        $check(SparkSprint_Leads::create(array('business'=>$business,'email'=>$email,'service'=>'Website audit','reply_consent'=>'1','marketing_consent'=>'1'),true)==='created','create canonical fixture');
        $before=$read(); $id=(int)$before['id'];
        $check($id>0 && $before['status']==='New','fixture uses canonical stage');
        $wpdb->update($table,array('notes'=>'Fixture notes','followup'=>'2027-01-15','opted_out'=>1,'opted_out_at'=>current_time('mysql',true)),array('id'=>$id));
        $before=$read();
        $_GET=array();
        ob_start(); SparkSprint_Kanban::screen(); $html=ob_get_clean();
        $check(strpos($html,'ss-kanban-board')!==false && strpos($html,'Move stage')!==false && strpos($html,'ss_kanban_nonce')!==false,'board renders form fallback');
        $check(strpos($html,$business)!==false && strpos($html,'Do not contact')!==false && strpos($html,$email)===false,'minimum necessary card data and opt-out warning');
        $before_demo=$read();
        $count_demo=$wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        $_GET=array('ss_demo'=>'1');
        ob_start(); SparkSprint_Kanban::screen(); $demo=ob_get_clean();
        $check(substr_count($demo,'DEMO · Fictional')===9 && strpos($demo,'DEMO ONLY')!==false,'isolated demo displays nine labeled sample cards');
        $check(strpos($demo,$business)===false && strpos($demo,'ss_kanban_nonce')===false && strpos($demo,'<form')===false,'demo has no live data or write form');
        $check($read()===$before_demo && $wpdb->get_var("SELECT COUNT(*) FROM {$table}")===$count_demo,'rendering demo creates no leads and preserves live records');
        $_GET=array();

        $check(SparkSprint_Kanban::move_stage($id,'New','Invalid')==='invalid' && $read()['status']==='New','invalid stage rejected');
        $check(SparkSprint_Kanban::move_stage($id,'Qualified','Won')==='conflict','stale stage rejected');
        $nonce_fields=array('lead_id'=>(string)$id,'from_status'=>'New','to_status'=>'Qualified','ss_kanban_nonce'=>wp_create_nonce(SparkSprint_Kanban::ACTION.'_'.$id));
        $result=$invoke(array_merge($nonce_fields,array('ss_kanban_nonce'=>'invalid')));
        $check(strpos($result,'SS_KANBAN_DIE:')===0 && $read()['status']==='New','invalid nonce rejects move');
        $result=$invoke($nonce_fields);
        $check(strpos($result,'SS_KANBAN_REDIRECT:303:')===0 && strpos($result,'ss_kanban_result=moved')!==false,'authenticated form redirects after move');
        $after=$read();
        $check($after['status']==='Qualified','existing Leads record updated');
        foreach (array('id','email_key','email','business','phone','followup','notes','reply_consent','marketing_consent','consent_at','consent_version','opted_out','opted_out_at','source') as $field) {
            $check($before[$field]===$after[$field],$field.' remains unchanged');
        }
        $check(SparkSprint_Kanban::move_stage($id,'New','Won')==='conflict','stale card cannot overwrite new stage');
        $check(SparkSprint_Kanban::move_stage($id,'Qualified','Qualified')==='unchanged','same-stage move is a no-op');
        $viewer=wp_insert_user(array('user_login'=>'ss-kanban-'.$suffix,'user_pass'=>wp_generate_password(),'user_email'=>'viewer-'.$suffix.'@example.invalid','role'=>'subscriber'));
        $check(!is_wp_error($viewer) && $viewer,'create synthetic ordinary account');
        wp_set_current_user($viewer);
        $check(!SparkSprint_Kanban::permitted() && SparkSprint_Kanban::move_stage($id,'Qualified','Won')==='denied','unauthorized direct data call rejected');
        $result=$invoke(array('lead_id'=>(string)$id,'from_status'=>'Qualified','to_status'=>'Won','ss_kanban_nonce'=>wp_create_nonce(SparkSprint_Kanban::ACTION.'_'.$id)));
        $check(strpos($result,'SS_KANBAN_DIE:')===0 && $read()['status']==='Qualified','ordinary user cannot move with valid own nonce');
        try { SparkSprint_Kanban::screen(); $check(false,'ordinary user must not view board'); }
        catch(RuntimeException $e) { $check(strpos($e->getMessage(),'SS_KANBAN_DIE:')===0,'ordinary user denied board'); }
        $_GET=array('ss_demo'=>'1');
        try { SparkSprint_Kanban::screen(); $check(false,'ordinary user must not view demo'); }
        catch(RuntimeException $e) { $check(strpos($e->getMessage(),'SS_KANBAN_DIE:')===0,'ordinary user denied demo'); }

    } finally {
        wp_set_current_user($admin);
        remove_filter('wp_redirect',$redirect,PHP_INT_MAX); remove_filter('wp_die_handler',$die,PHP_INT_MAX);
        $_POST=$old_post; $_REQUEST=$old_request; $_GET=$old_get; $_SERVER['REQUEST_METHOD']=$old_method;
        $wpdb->delete($table,array('email_key'=>$key));
        if ($viewer && !is_wp_error($viewer)) wp_delete_user($viewer);
    }
    echo 'Kanban: '.$assertions." WordPress assertions passed.\n";
})();
