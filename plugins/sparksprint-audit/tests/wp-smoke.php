<?php
// Actual WordPress + local database; disposable synthetic CI only.
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true || wp_get_environment_type() !== 'local') {
    throw new RuntimeException('Disposable local WordPress required.');
}
if (!class_exists('SparkSprint_Audit')) throw new RuntimeException('Activate Audit in disposable WordPress first.');
require_once ABSPATH.'wp-admin/includes/admin.php';
$assert=static function($ok,$label){if(!$ok) throw new RuntimeException('FAIL: '.$label); echo 'PASS: '.$label."\n";};
$render=static function($cb){ob_start();try{$cb();return ob_get_contents();}finally{ob_end_clean();}};
global $wpdb;
$table=$wpdb->prefix.'spark_audit_events';
$admin=get_current_user_id();
$target='ss-smoke-'.wp_generate_uuid4().'/fixture.php';
$test_ids=array();
$old_post=$_POST; $old_request=$_REQUEST; $old_method=$_SERVER['REQUEST_METHOD']??null;
$go=static function($location){throw new LogicException('SS_AUDIT_REDIRECT:'.$location);};
$die=static function(){return static function($message){throw new RuntimeException('SS_AUDIT_DENIED');};};
$submit=static function($event,$result,$nonce) use ($go,$die) {
    $_POST=wp_slash(array('event'=>$event,'result'=>$result,'spark_audit_nonce'=>$nonce));
    $_REQUEST=$_POST;
    $_SERVER['REQUEST_METHOD']='POST';
    add_filter('wp_redirect',$go,PHP_INT_MAX);
    add_filter('wp_die_handler',$die,PHP_INT_MAX);
    try {
        do_action('admin_post_spark_audit_manual');
        throw new RuntimeException('Request did not redirect or reject.');
    } catch (LogicException $e) {
        if (strpos($e->getMessage(),'SS_AUDIT_REDIRECT:')!==0) throw $e;
        parse_str((string)parse_url(substr($e->getMessage(),18),PHP_URL_QUERY),$args);
        return isset($args['recorded']) ? (string)$args['recorded'] : 'redirect';
    } catch (RuntimeException $e) {
        if ($e->getMessage()!=='SS_AUDIT_DENIED') throw $e;
        return 'denied';
    } finally {
        remove_filter('wp_redirect',$go,PHP_INT_MAX);
        remove_filter('wp_die_handler',$die,PHP_INT_MAX);
    }
};
try {
    $assert(current_user_can('manage_options'),'Local admin fixture available for audit screen');
    $assert(SparkSprint_Audit::ensure_schema() && get_option(SparkSprint_Audit::SCHEMA_OPTION)===SparkSprint_Audit::SCHEMA_VERSION,'Audit schema initialized in actual WordPress database');
    $assert((bool)wp_next_scheduled(SparkSprint_Audit::CRON_HOOK),'Local retention schedule registered (cron execution disabled by CI)');
    // Directly invoke actual lifecycle entrypoints with a unique inert identifier, not a real plugin activation.
    SparkSprint_Audit::plugin_activated($target,false);
    SparkSprint_Audit::plugin_deactivated($target,false);
    $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE target=%s ORDER BY id",$table,$target));
    foreach ($rows as $row) $test_ids[]=(int)$row->id;
    $assert(count($rows)===2 && $rows[0]->event_type==='plugin_activated' && $rows[1]->event_type==='plugin_deactivated','Actual event handlers persist synthetic lifecycle history');
    $assert((int)$rows[0]->actor_id===$admin && $rows[0]->result==='','Event stores actor ID and bounded component identifier');
    $assert(SparkSprint_Audit::clean_target('/private/path')==='' && SparkSprint_Audit::clean_target('component/../secret')==='','Unsafe component labels refused');
    $screen=$render(array('SparkSprint_Audit','render_page'));
    $assert(strpos($screen,$target)!==false && strpos($screen,'spark_audit_nonce')!==false,'Actual administrator activity list and manual verification nonce render');

    // Actual manual POST handler, interrupted only at WordPress's redirect/die filter.
    $before=(int)$wpdb->get_var($wpdb->prepare('SELECT MAX(id) FROM %i',$table));
    $nonce=wp_create_nonce('spark_audit_manual');
    $status=$submit('restore_verified','not_tested',$nonce);
    $new=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE id>%d AND event_type=%s AND actor_id=%d ORDER BY id",$table,$before,'restore_verified',$admin));
    foreach ($new as $row) $test_ids[]=(int)$row->id;
    $assert($status==='1' && count($new)===1 && $new[0]->result==='not_tested' && $new[0]->target==='','Manual verification request records only a synthetic not-tested result');
    $before_count=(int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i',$table));
    $assert($submit('backup_verified','failed','invalid')==='denied','Invalid nonce blocks actual manual verification action');
    $assert((int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i',$table))===$before_count,'Rejected verification does not write a row');
    wp_set_current_user(0);
    $assert($render(array('SparkSprint_Audit','render_page'))==='','Unauthenticated user cannot render the audit log');
    $assert($submit('backup_verified','failed',wp_create_nonce('spark_audit_manual'))==='denied','Unauthenticated caller cannot record audit result');
} finally {
    wp_set_current_user($admin);
    $_POST=$old_post; $_REQUEST=$old_request;
    if ($old_method===null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD']=$old_method;
    foreach (array_unique($test_ids) as $id) $wpdb->delete($table,array('id'=>$id),array('%d'));
    // Also remove only rows whose unique synthetic target belongs to this test.
    $wpdb->delete($table,array('target'=>$target),array('%s'));
}
