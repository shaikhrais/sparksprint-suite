<?php
// No real WordPress, phone provider, or network. Pure readiness and URI generation test.
if (PHP_SAPI!=='cli') exit(2);
define('ABSPATH', __DIR__);
function add_action(...$args) {}
function get_option($name,$default=false) { return $GLOBALS['settings'] ?? $default; }
require dirname(__DIR__).'/sparksprint-voip.php';
function voip_test($ok,$name) { if (!$ok) throw new RuntimeException('FAIL '.$name); echo 'PASS '.$name."\n"; }
voip_test(SparkSprint_VoIP::normalized_number('+1 (202) 555-0123')==='+12025550123','Normalize E.164 display punctuation');
foreach (array('2025550123','+12025550123;ext=1','+01234567890','+12','+12025550123#5') as $bad) voip_test(SparkSprint_VoIP::normalized_number($bad)==='','Reject noncanonical or ambiguous number');
$settings=array('provider'=>'native','flags'=>array_fill_keys(array('account','number','policy','consent_process','test_plan'),true));
voip_test(!SparkSprint_VoIP::native_readiness($settings,false),'No authorization means no readiness');
voip_test(SparkSprint_VoIP::native_readiness($settings,true),'Authorized complete checklist');
$incomplete=$settings; $incomplete['flags']['policy']=false;
voip_test(!SparkSprint_VoIP::native_readiness($incomplete,true),'Incomplete compliance checklist denied');
$GLOBALS['settings']=$settings;
voip_test(!SparkSprint_VoIP::provider_adapter()->status()['ready'],'Unset server authorization disables actual adapter');
$adapter=new SparkSprint_Native_Call_Provider(true);
voip_test($adapter->handoff('+12025550123')==='tel:+12025550123','Pure manual device URI');
voip_test($adapter->handoff('invalid')==='', 'Invalid device URI denied');
voip_test((new SparkSprint_Native_Call_Provider(false))->handoff('+12025550123')==='','Disabled device URI denied');
$GLOBALS['settings']=array('provider'=>'twilio','flags'=>$settings['flags']);
voip_test(!SparkSprint_VoIP::provider_adapter()->status()['ready'] && SparkSprint_VoIP::provider_adapter()->handoff('+12025550123')==='', 'Twilio skeleton fails closed');
