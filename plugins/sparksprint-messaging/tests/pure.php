<?php
if (PHP_SAPI!=='cli') exit(2);
define('ABSPATH',__DIR__);
function add_action(...$args) {}
require dirname(__DIR__).'/sparksprint-messaging.php';
function ssmsg_pure($ok,$label) { if (!$ok) throw new RuntimeException('FAIL '.$label); echo "PASS $label\n"; }
ssmsg_pure(SparkSprint_Messaging::normalized_number('+1 (202) 555-0123')==='+12025550123','Normalize E.164 with punctuation');
foreach(array('2025550123','+12025550123;ext=1','+0123456789','+12','+12025550123#5') as $bad) ssmsg_pure(SparkSprint_Messaging::normalized_number($bad)==='','Reject ambiguous recipient');
ssmsg_pure(SparkSprint_Messaging::recipient_key('+12025550123')===hash('sha256','+12025550123'),'Stable private suppression key');
ssmsg_pure(SparkSprint_Messaging::reference('Acme-X')==='acme-x','Normalize business reference');
ssmsg_pure(!SparkSprint_Messaging::valid_date('2026-02-30') && !SparkSprint_Messaging::valid_date('2099-01-01'),'Reject impossible/future consent dates');
ssmsg_pure(SparkSprint_Messaging::valid_date('2020-01-01'),'Accept historical consent date');
$base=array('channel'=>'sms','purpose'=>'service_response','text'=>'Synthetic Agency, 1 Example St, info@example.test. Reply STOP to unsubscribe.','sender'=>'Synthetic Agency','address'=>'1 Example St','contact'=>'info@example.test','unsubscribe'=>'Reply STOP to unsubscribe.','sid'=>'');
ssmsg_pure(SparkSprint_Messaging::valid_template($base),'Identified SMS template with unsubscribe');
ssmsg_pure(!SparkSprint_Messaging::valid_template(array_merge($base,array('text'=>'Missing identification'))),'Reject template missing required content');
ssmsg_pure(!SparkSprint_Messaging::valid_template(array_merge($base,array('text'=>$base['text'].' {{1}}'))),'Reject unsupported variables');
$wa=array_merge($base,array('channel'=>'whatsapp','sid'=>'HX'.str_repeat('1',32)));
ssmsg_pure(SparkSprint_Messaging::valid_template($wa),'Fixed WhatsApp ContentSid template');
ssmsg_pure(!SparkSprint_Messaging::valid_template(array_merge($wa,array('sid'=>''))),'WhatsApp without template SID denied');
$flags=array_fill_keys(array_keys(SparkSprint_Messaging::flags()),true);
ssmsg_pure(SparkSprint_Messaging::readiness(array('flags'=>$flags),'sms'),'SMS checklist complete');
$flags['sms_sender']=false;
ssmsg_pure(!SparkSprint_Messaging::readiness(array('flags'=>$flags),'sms') && SparkSprint_Messaging::readiness(array('flags'=>$flags),'whatsapp'),'Readiness channel scoped');
$adapter=new SparkSprint_Messaging_Dry_Run();
ssmsg_pure($adapter->evaluate('sms',$base)==='dry_run_passed','Local SMS dry-run only');
ssmsg_pure($adapter->evaluate('whatsapp',$wa)==='dry_run_passed','Local WhatsApp dry-run only');
ssmsg_pure($adapter->evaluate('whatsapp',$base)==='blocked','Mismatched channel denied');
