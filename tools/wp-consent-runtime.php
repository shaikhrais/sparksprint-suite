<?php
/** Fresh WordPress bootstrap against the disposable CI database. */
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true')exit(2);
$root=realpath((string)getenv('SS_CI_WP_ROOT'));
if(!$root||$root!==realpath(__DIR__)||!file_exists($root.'/wp-config.php'))exit(3);
$_SERVER['HTTP_HOST']='localhost.invalid';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
define('SPARKSPRINT_SYNTHETIC_CI',true);define('WP_ADMIN',true);
require $root.'/wp-load.php';
$owner=get_user_by('login','ss_ci_admin');if(!$owner)throw new RuntimeException('Synthetic admin missing');
wp_set_current_user($owner->ID);
// Isolate the enabled consent fixture from later independent browser scenarios.
// Only the disposable runner and the exact fixture policy may be restored.
$checkpoint=rtrim((string)getenv('RUNNER_TEMP'),DIRECTORY_SEPARATOR).'/sscm-settings-before-fixture.json';
if(realpath(dirname($checkpoint))!==realpath((string)getenv('RUNNER_TEMP')))throw new RuntimeException('Unexpected CI checkpoint path');
if(($argv[1]??'')==='--restore-fixture'){
    if(!is_file($checkpoint)||SSCM_Local::settings()['policy_version']!=='ci-synthetic')throw new RuntimeException('Consent fixture checkpoint not found');
    $previous=json_decode(file_get_contents($checkpoint),true,512,JSON_THROW_ON_ERROR);
    if(!is_array($previous)||!array_key_exists('setting',$previous)||!($previous['setting']===false||is_array($previous['setting'])))throw new RuntimeException('Invalid fixture checkpoint');
    if($previous['setting']===false)delete_option(SSCM_Local::OPTION);else update_option(SSCM_Local::OPTION,$previous['setting'],false);
    if(get_option(SSCM_Local::OPTION,false)!==$previous['setting'])throw new RuntimeException('Consent fixture restore failed');
    unlink($checkpoint);
    echo "Restored pre-fixture consent configuration in disposable WordPress; consent plugin remains active.\n";
    exit(0);
}
if(file_exists($checkpoint))throw new RuntimeException('Refusing to overwrite consent fixture baseline');
$previous=get_option(SSCM_Local::OPTION,false);
if(!($previous===false||is_array($previous)))throw new RuntimeException('Unexpected consent fixture baseline');
if(file_put_contents($checkpoint,wp_json_encode(['setting'=>$previous]),LOCK_EX)===false)throw new RuntimeException('Could not record consent fixture baseline');
require WP_PLUGIN_DIR.'/sparksprint-consent-manager/tests/wp-smoke.php';
echo "Synthetic WordPress: consent-manager runtime smoke verified with actual official dependency after fresh bootstrap.\n";
