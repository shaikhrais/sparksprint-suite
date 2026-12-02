<?php
// Run via WP-CLI eval-file against disposable WordPress, never production.
if (!defined('ABSPATH') || !class_exists('SparkSprint_Leads')) {
    throw new RuntimeException('Activate SparkSprint Leads in disposable WordPress first.');
}
function ss_lead_assert($condition, $description) {
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $description);
    }
    echo "PASS: $description\n";
}
global $wpdb;
$table = SparkSprint_Leads::table();
$email = 'synthetic-' . wp_generate_uuid4() . '@example.test';
$key = hash('sha256', $email);
$fields = array('business' => 'Synthetic business', 'email' => $email, 'service' => 'Website audit', 'reply_consent' => '1');
try {
    $missing = $fields;
    unset($missing['reply_consent']);
    ss_lead_assert(is_wp_error(SparkSprint_Leads::validate($missing, true)), 'Require permission to reply on website');
    $manual = SparkSprint_Leads::validate($fields, false);
    ss_lead_assert($manual['reply_consent'] === 0 && $manual['marketing_consent'] === 0, 'Manual record cannot fabricate consent');
    ss_lead_assert(SparkSprint_Leads::valid_followup('2026-02-30') === false, 'Reject impossible follow-up date');
    ss_lead_assert(SparkSprint_Leads::valid_followup('2026-12-01') === '2026-12-01', 'Accept valid follow-up date');
    ss_lead_assert(SparkSprint_Leads::create($fields, true) === 'created', 'Create synthetic public lead');
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE email_key = %s", $key));
    ss_lead_assert($row && (int) $row->reply_consent === 1 && (int) $row->marketing_consent === 0 && $row->consent_at, 'Separate recorded reply consent from optional marketing');
    $wpdb->update($table, array('opted_out' => 1), array('id' => $row->id));
    $duplicate = $fields;
    $duplicate['email'] = strtoupper($email);
    $duplicate['marketing_consent'] = '1';
    ss_lead_assert(SparkSprint_Leads::create($duplicate, true) === 'duplicate', 'Case-insensitive duplicate recognized');
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE email_key = %s", $key));
    ss_lead_assert((int) $row->opted_out === 1 && (int) $row->marketing_consent === 0, 'Duplicate cannot clear opt-out or overwrite consent');
    ss_lead_assert(strpos(SparkSprint_Leads::form(), 'ss_lead_nonce') !== false, 'Shortcode generates nonce field');
    if (defined('SPARKSPRINT_SYNTHETIC_CI') && SPARKSPRINT_SYNTHETIC_CI === true && wp_get_environment_type() === 'local' && wp_parse_url(home_url('/'), PHP_URL_HOST) === 'localhost.invalid') {
        $signals = [];
        $conversions = [];
        $conversion_capture = static function($type,$service) use (&$conversions) { $conversions[] = [$type,$service]; };
        $capture = static function($type) use (&$signals) { $signals[] = $type; };
        $redirect = static function($location, $status) { throw new RuntimeException('SS_REDIRECT:' . $status . ':' . $location); };
        $old_post = $_POST;
        $old_method = $_SERVER['REQUEST_METHOD'] ?? null;
        $old_remote = $_SERVER['REMOTE_ADDR'] ?? null;
        $new_email = 'synthetic-' . wp_generate_uuid4() . '@example.test';
        $fresh = array_merge($fields, array('email' => $new_email, 'ss_lead_nonce' => wp_create_nonce('sparksprint_lead_submit')));
        $invoke = static function($values) {
            $_POST = wp_slash($values);
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['REMOTE_ADDR'] = '';
            try { SparkSprint_Leads::submit(); }
            catch (RuntimeException $e) {
                if (strpos($e->getMessage(), 'SS_REDIRECT:303:') === 0) return;
                throw $e;
            }
            throw new RuntimeException('Expected inquiry redirect');
        };
        add_action('sparksprint_public_lead_saved', $capture);
        add_action('sparksprint_public_conversion_created',$conversion_capture,10,2);
        add_filter('wp_redirect', $redirect, PHP_INT_MAX, 2);
        try {
            $invoke(array_merge($fresh, array('reply_consent' => '0')));
            $invoke(array_merge($fresh, array('website_confirm' => 'filled')));
            ss_lead_assert($signals === [] && $conversions === [], 'Invalid and honeypot submissions do not signal');
            $invoke($fresh);
            ss_lead_assert($signals === ['website_inquiry'] && $conversions === [['lead_shortcode','Website audit']], 'New public lead signals once with no personal data');
            $invoke($fresh);
            ss_lead_assert($signals === ['website_inquiry'] && $conversions === [['lead_shortcode','Website audit']], 'Duplicate public lead does not signal');
        } finally {
            remove_action('sparksprint_public_lead_saved', $capture);
            remove_action('sparksprint_public_conversion_created',$conversion_capture,10);
            remove_filter('wp_redirect', $redirect, PHP_INT_MAX);
            $_POST = $old_post;
            if ($old_method === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $old_method;
            if ($old_remote === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $old_remote;
            $wpdb->delete($table, array('email_key' => hash('sha256', $new_email)));
        }
    }

    $eemail='elementor-'.wp_generate_uuid4().'@example.test';
    $efields=['ss_business'=>['type'=>'text','value'=>'Fictional business'],'name'=>['type'=>'text','value'=>'QA person'],'email'=>['type'=>'tel','value'=>'5550100'],'field_1'=>['type'=>'email','value'=>$eemail],'message'=>['type'=>'textarea','value'=>'Fictional inquiry'],'ss_reply_consent'=>['type'=>'checkbox','value'=>'1']];
    try {
        $missing=$efields;unset($missing['ss_reply_consent']);
        ss_lead_assert(SparkSprint_Leads::elementor_input($missing,'Website audit')===null,'Elementor inquiry requires explicit contact permission');
        $missing=$efields;unset($missing['ss_business']);
        ss_lead_assert(SparkSprint_Leads::elementor_input($missing,'Website audit')===null,'Elementor inquiry requires actual business name');
        $ed=SparkSprint_Leads::validate(SparkSprint_Leads::elementor_input($efields,'Website audit'),true);
        ss_lead_assert($ed['email']===$eemail&&$ed['phone']==='5550100'&&$ed['marketing_consent']===0&&$ed['notes']==='Fictional inquiry','Exact field types map without marketing permission');
        ss_lead_assert(SparkSprint_Leads::elementor_capture_result($efields,'Website audit')==='created'&&SparkSprint_Leads::elementor_capture_result($efields,'Website audit')==='duplicate','Elementor inquiry stored and duplicate handled');
        $erow=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE email_key = %s",hash('sha256',$eemail)));
        ss_lead_assert($erow&&(int)$erow->reply_consent===1&&(int)$erow->marketing_consent===0,'Stored Elementor lead has separate consent');
    } finally {$wpdb->delete($table,['email_key'=>hash('sha256',$eemail)]);}
    $plan=json_encode(array('posts'=>'8 posts','platforms'=>array('Instagram','LinkedIn'),'extras'=>array('SEO review')));
    $social=$fields;$social['service']='Social media';$social['ss_social_plan']=wp_slash($plan);
    $validated=SparkSprint_Leads::validate($social,true);
    ss_lead_assert(strpos($validated['notes'],'8 posts')!==false && strpos($validated['notes'],'SEO review')!==false,'Quote-only plan stored as restricted notes');
    $social['ss_social_plan']=wp_slash(json_encode(array('posts'=>'8 posts','platforms'=>array('invalid arbitrary text'),'extras'=>array())));
    ss_lead_assert(SparkSprint_Leads::validate($social,true)['notes']==='','Unrecognized plan option omitted');
    ss_lead_assert(strpos(SparkSprint_Leads::form(array('social_plan'=>'1')),'ss_social_plan')!==false,'Landing form includes plan field only when requested');
} finally {
    $wpdb->delete($table, array('email_key' => $key));
}

