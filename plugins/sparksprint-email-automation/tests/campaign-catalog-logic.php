<?php
// Pure catalog tests, executed by the existing PHP fixture CI loop.
defined('ABSPATH') || define('ABSPATH',__DIR__.'/');
require_once dirname(__DIR__).'/includes/campaign-catalog.php';

function catalog_expect($condition,string $label): void {
    if (!$condition) throw new RuntimeException('FAIL: '.$label);
    echo 'PASS: '.$label.PHP_EOL;
}
function catalog_reject(array $document,string $label): void {
    try {
        SparkSprint_Email_Campaign_Catalog::validate($document);
    } catch (InvalidArgumentException $error) {
        catalog_expect(true,$label);return;
    }
    throw new RuntimeException('FAIL: '.$label);
}
$catalog=SparkSprint_Email_Campaign_Catalog::all();
catalog_expect(count($catalog)===18,'Curated B2B draft library has 18 blueprints');
catalog_expect(count(SparkSprint_Email_Campaign_Catalog::categories())===8,'Eight lifecycle categories');
$required=array('new_audit_enquiry','audit_ready','consultation_followup','proposal_conversion','approved_offer',
    'incomplete_checkout','customer_onboarding','monthly_review','renewal_reminder','upsell_cross_sell','win_back','newsletter_education');
foreach ($required as $key) {
    $record=SparkSprint_Email_Campaign_Catalog::find($key);
    catalog_expect($record!==null&&$record['status']==='draft_only'&&$record['key']===$key,'Prior approved blueprint preserved: '.$key);
}
$offer=SparkSprint_Email_Campaign_Catalog::find('approved_offer');
catalog_expect(strpos($offer['steps'][0]['body'],'{{approved_coupon_code}}')!==false,'Discount uses approved placeholder, not live coupon');
catalog_expect($offer['purpose']==='marketing','Discount is marketing, not transactional');
$onboarding=SparkSprint_Email_Campaign_Catalog::find('customer_onboarding');
catalog_expect($onboarding['purpose']==='transactional','Service onboarding has distinct transactional purpose');
catalog_expect(SparkSprint_Email_Campaign_Catalog::find('../private')===null&&SparkSprint_Email_Campaign_Catalog::find('not_present')===null,'Lookup rejects unknown keys');
$onboarding['steps'][0]['subject']='Edited copy';
catalog_expect(SparkSprint_Email_Campaign_Catalog::find('customer_onboarding')['steps'][0]['subject']!=='Edited copy','Editing returned draft cannot mutate bundled source');
$original=json_decode(file_get_contents(dirname(__DIR__).'/assets/campaign-blueprints.json'),true);
catalog_expect(SparkSprint_Email_Campaign_Catalog::validate($original)===$catalog,'Bundled catalog canonical validation');
$d=$original;$d['status']='active';catalog_reject($d,'Non-draft document denied');
$d=$original;$d['blueprints'][0]['status']='scheduled';catalog_reject($d,'Non-draft blueprint denied');
$d=$original;$d['blueprints'][0]['channel']='sms';catalog_reject($d,'Unsupported channel denied');
$d=$original;$d['blueprints'][0]['priority']='P9';catalog_reject($d,'Unknown priority denied');
$d=$original;$d['blueprints'][0]['purpose']='broadcast';catalog_reject($d,'Unknown purpose denied');
$d=$original;$d['blueprints'][0]['category']='other';catalog_reject($d,'Unknown category denied');
$d=$original;$d['blueprints'][1]['key']=$d['blueprints'][0]['key'];catalog_reject($d,'Duplicate key denied');
$d=$original;$d['blueprints'][0]['steps'][0]['delay_hours']=-1;catalog_reject($d,'Negative delay denied');
$d=$original;$d['blueprints'][0]['steps'][0]['delay_hours']=2160;catalog_reject($d,'Total delay beyond 90 day planning window denied');
$d=$original;$d['blueprints'][0]['steps'][0]['action']='send';catalog_reject($d,'Executable-looking step field denied');
$d=$original;$d['blueprints'][0]['recipient']='synthetic@example.invalid';catalog_reject($d,'Recipient identity field denied');
$d=$original;$d['blueprints'][0]['evidence']=array();catalog_reject($d,'Missing evidence denied');
$d=$original;$d['blueprints'][0]['stop_conditions']=array();catalog_reject($d,'Missing stop conditions denied');
$d=$original;$d['blueprints'][0]['steps'][0]['body']='<script>untrusted</script>';catalog_reject($d,'Raw HTML denied');
$d=$original;$d['blueprints'][0]['steps'][0]['subject']="Subject\nInjected";catalog_reject($d,'Multiline subject denied');
$d=$original;$d['blueprints'][0]['steps'][0]['body']='Hello {{unknown_token}}';catalog_reject($d,'Unknown placeholder denied');
$d=$original;$d['blueprints'][0]['steps'][0]['body']='Hello {{first_name';catalog_reject($d,'Malformed placeholder denied');
$d=$original;$d['blueprints'][0]['steps'][0]['body']=str_repeat('a',4001);catalog_reject($d,'Oversized body denied');
$d=$original;$d['blueprints'][0]['steps']=array_fill(0,7,$d['blueprints'][0]['steps'][0]);catalog_reject($d,'Oversized step list denied');
$d=$original;$d['blueprints']=array_fill(0,41,$d['blueprints'][0]);catalog_reject($d,'Oversized catalog denied');
echo "Campaign catalog pure fixtures complete; no production transport or recipient data.".PHP_EOL;
