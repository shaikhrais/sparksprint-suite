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
require WP_PLUGIN_DIR.'/sparksprint-consent-manager/tests/wp-smoke.php';
echo "Synthetic WordPress: consent-manager runtime smoke verified with actual official dependency after fresh bootstrap.\n";
