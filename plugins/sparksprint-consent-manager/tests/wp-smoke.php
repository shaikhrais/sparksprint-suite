<?php
/** WordPress runtime test. Only synthetic disposable CI database; no real data or outgoing requests. */
if (!defined('SPARKSPRINT_SYNTHETIC_CI') || !SPARKSPRINT_SYNTHETIC_CI) throw new RuntimeException('Synthetic only');
if (!function_exists('wp_has_consent') || !function_exists('wp_set_consent')) throw new RuntimeException('Official WP Consent API not active');
$owner=get_current_user_id();
$settings=SSCM_Local::settings();$settings['enabled']=1;$settings['records']=1;$settings['policy_version']='ci-synthetic';update_option(SSCM_Local::OPTION,$settings,false);
if(!SSCM_Local::enabled()||!SSCM_Records::active())throw new RuntimeException('Consent core or receipt table unavailable');
$fixture=['receipt'=>str_repeat('a',32),'policy'=>'ci-synthetic','choice_action'=>'reject','preferences'=>'0','statistics'=>'0','marketing'=>'0'];
$entry=SSCM_Records::validated_entry($fixture);
if(!$entry||SSCM_Records::store($entry)!==200||SSCM_Records::store($entry)!==200)throw new RuntimeException('Receipt insert/idempotency failed against MariaDB');
if((int)(SSCM_Records::summary()['total']??-1)!==1)throw new RuntimeException('Unexpected receipt count');
$old=SSCM_Records::validated_entry(array_replace($fixture,['receipt'=>str_repeat('b',32)]),time()-181*DAY_IN_SECONDS);
if(SSCM_Records::store($old)!==200||SSCM_Records::prune()!==1)throw new RuntimeException('Receipt pruning failed');
$id=wp_insert_user(['user_login'=>'sscm_ci_subscriber','user_pass'=>'synthetic-test-only-password','user_email'=>'sscm@example.invalid','role'=>'subscriber']);
if(is_wp_error($id))throw new RuntimeException('Could not create synthetic subscriber');
wp_set_current_user($id);
if(SSCM_Records::summary()!==[] || current_user_can('manage_options'))throw new RuntimeException('Receipt access restrictions failed');
wp_set_current_user($owner);
if((int)(SSCM_Records::summary()['total']??-1)!==1)throw new RuntimeException('Admin can no longer view receipt aggregate');
$fp=fopen('php://temp','w+');SSCM_Records::write_csv($fp,[$entry]);rewind($fp);$head=fgetcsv($fp);$line=fgetcsv($fp);fclose($fp);
if(count($head)!==7||count($line)!==7||$head[0]!=='receipt_sha256')throw new RuntimeException('Receipt CSV schema invalid');
if(strpos(SSCM_Local::declaration(),'Cookie declaration')===false)throw new RuntimeException('Public declaration unavailable');
echo "Consent manager: official WP Consent API, MariaDB receipt lifecycle, admin-only summary and CSV verified.\n";

if(SSCM_Local::cookie_policy_url()!=='')throw new RuntimeException('Unexpected cookie policy page in disposable database');
$policy_page=wp_insert_post(['post_type'=>'page','post_name'=>'cookie-policy','post_title'=>'Synthetic Cookie Policy','post_content'=>'[sscm_cookie_declaration]','post_status'=>'draft'],true);
if(is_wp_error($policy_page)||SSCM_Local::cookie_policy_url()!=='')throw new RuntimeException('Draft policy exposed');
wp_update_post(['ID'=>$policy_page,'post_status'=>'publish']);
if(SSCM_Local::cookie_policy_url()!==get_permalink($policy_page))throw new RuntimeException('Published policy not linked');
wp_update_post(['ID'=>$policy_page,'post_password'=>'synthetic-protected']);
if(SSCM_Local::cookie_policy_url()!=='')throw new RuntimeException('Protected policy exposed');
wp_update_post(['ID'=>$policy_page,'post_password'=>'','post_content'=>'No declaration shortcode']);
if(SSCM_Local::cookie_policy_url()!=='')throw new RuntimeException('Unrelated page exposed');
echo "Consent manager: only published public policy with declaration shortcode is linked.\n";
