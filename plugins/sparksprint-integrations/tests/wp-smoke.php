<?php
defined('ABSPATH') || exit;
$in=array('provider'=>'facebook','status'=>'manual_verified','asset_id'=>'Page Test 123','scope'=>'content','confirmed'=>'1');
$base=SparkSprint_Integrations::normalize($in);
$checks=array(
 class_exists('SparkSprint_Integrations'),count(SparkSprint_Integrations::providers())===21,
 SparkSprint_Integrations::normalize(array_replace($in,array('provider'=>'bing_webmaster','asset_id'=>'example.com','scope'=>'read_only')))['status']==='manual_verified',
 SparkSprint_Integrations::target('0')===0,
 SparkSprint_Integrations::target('-1')===false,
 SparkSprint_Integrations::target('99999999999')===false,
 $base['status']==='manual_verified' && $base['manually_verified'],
 SparkSprint_Integrations::normalize(array_replace($in,array('confirmed'=>'0')))===false,
 SparkSprint_Integrations::normalize(array_replace($in,array('asset_id'=>'https://example.invalid')))===false,
 SparkSprint_Integrations::normalize(array_replace($in,array('scope'=>'not_allowed')))===false,
 SparkSprint_Integrations::normalize(array_replace($in,array('provider'=>'x','asset_id'=>'Synthetic X profile')))['provider']==='x',
 SparkSprint_Integrations::normalize(array_replace($in,array('provider'=>'threads','asset_id'=>'Synthetic Threads profile')))['provider']==='threads',
 SparkSprint_Integrations::normalize(array_replace($in,array('provider'=>'threads','confirmed'=>'0')))===false,
 SparkSprint_Integrations::normalize(array_replace($in,array('provider'=>'fake')))===false,
 SparkSprint_Integrations::normalize(array_replace($in,array('status'=>'revoked')))['asset_id']==='',
 SparkSprint_Integrations::state_label(array('status'=>'manual_verified','checked_utc'=>'2020-01-01'))==='Needs reverification (older than 30 days)',
 SparkSprint_Integrations::state_label($base)==='Access manually verified',
);
foreach($checks as $i=>$ok)if(!$ok)throw new RuntimeException('Integrations assertion '.($i+1).' failed');
$customer=wp_insert_post(array('post_type'=>'ss_customer_business','post_status'=>'private','post_title'=>'Synthetic integration customer'),true);
if(is_wp_error($customer)||SparkSprint_Integrations::target((string)$customer)!==$customer)throw new RuntimeException('Customer target validation failed');
update_post_meta($customer,SparkSprint_Integrations::META,array('facebook'=>$base));
if(SparkSprint_Integrations::records(0)!==array()||SparkSprint_Integrations::records($customer)['facebook']['asset_id']!=='Page Test 123')throw new RuntimeException('Agency/customer separation failed');
wp_delete_post($customer,true);
ob_start();SparkSprint_Integrations::screen();$html=ob_get_clean();
if(strpos($html,'Agency accounts')===false||strpos($html,'Meta Lead Forms')===false||strpos($html,'YouTube Studio')===false||strpos($html,'Bing Webmaster Tools')===false||strpos($html,'No credentials, OAuth tokens')===false)throw new RuntimeException('Integration manager rendering failed');
echo count($checks)." integration assertions passed.\n";
