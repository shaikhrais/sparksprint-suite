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
