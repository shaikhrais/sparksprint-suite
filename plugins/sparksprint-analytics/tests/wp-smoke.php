<?php
// Actual WordPress runtime; disposable local CI only, no browser or Google requests.
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true || wp_get_environment_type() !== 'local') {
    throw new RuntimeException('Disposable local WordPress required.');
}
if (!class_exists('SparkSprint_Analytics')) throw new RuntimeException('Activate Analytics in disposable WordPress first.');
require_once ABSPATH.'wp-admin/includes/admin.php';
$assert = static function ($ok,$label) {
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
    echo 'PASS: '.$label."\n";
};
$render = static function ($cb) { ob_start(); try { $cb(); return ob_get_contents(); } finally { ob_end_clean(); } };
$admin = get_current_user_id();
$old_https = $_SERVER['HTTPS'] ?? null;
$old_query = $GLOBALS['wp_query'] ?? null;
$old_post = $GLOBALS['post'] ?? null;
$had_screen = array_key_exists('current_screen',$GLOBALS);
$old_screen = $GLOBALS['current_screen'] ?? null;
$was_script = wp_script_is('sparksprint-analytics','enqueued');
$was_style = wp_style_is('sparksprint-analytics','enqueued');
$page_id = 0;
$fixture = array('measurement_id'=>'G-SYNTH123456','enabled'=>1,'reviewed'=>1,'paths'=>"/\n/services/");
$settings = array();
$conflicts = array();
$option_filter = static function () use (&$settings) { return $settings; };
$conflicts_filter = static function () use (&$conflicts) { return $conflicts; };
add_filter('pre_option_'.SparkSprint_Analytics::OPTION,$option_filter);
add_filter('pre_option_active_plugins',$conflicts_filter);
try {
    $assert(current_user_can('manage_options'),'Local admin fixture available for analytics screen');
    SparkSprint_Analytics::register();
    $registered = get_registered_settings();
    $assert(isset($registered[SparkSprint_Analytics::OPTION]) && $registered[SparkSprint_Analytics::OPTION]['show_in_rest'] === false,'Private analytics settings registered without REST exposure');
    $assert(SparkSprint_Analytics::settings()['enabled']===0,'Absent analytics settings remain disabled');
    $assert(SparkSprint_Analytics::sanitize($fixture)['enabled']===1,'Reviewed synthetic static public configuration accepted');
    $bad=$fixture; $bad['reviewed']=0;
    $assert(SparkSprint_Analytics::sanitize($bad)['enabled']===0,'Absent review prevents analytics enablement');
    $conflicts=array('google-site-kit/google-site-kit.php');
    $assert(SparkSprint_Analytics::sanitize($fixture)['enabled']===0,'Competing synthetic Site Kit activation blocks duplicate tag');
    $conflicts=array();
    $settings=$fixture;
    $admin_html=$render(array('SparkSprint_Analytics','admin'));
    $assert(strpos($admin_html,'ssga-id')!==false && strpos($admin_html,'_wpnonce')!==false,'Actual administrator configuration form and nonce render');
    $assert(strpos($admin_html,'G-SYNTH123456')!==false,'Synthetic saved ID displays in administrator form');

    // Exercise plugin frontend entrypoints with a synthetic published WP page object.
    $_SERVER['HTTPS']='on';
    // CI bootstraps administrative APIs under WP_ADMIN=true. WordPress's own
    // front screen explicitly makes is_admin() false without changing that
    // immutable constant or weakening the plugin's production visibility guard.
    $GLOBALS['current_screen']=WP_Screen::get('front');
    $assert(!is_admin(),'WordPress frontend screen fixture established');
    // A fabricated WP_Post with no raw filter and ID zero is not a
    // WordPress post: get_post_status() normalizes it via get_instance(0)
    // and correctly returns false. Use a real disposable fixture instead.
    $page_id=wp_insert_post(array(
        'post_type'=>'page',
        'post_status'=>'publish',
        'post_title'=>'Synthetic analytics page',
        'post_name'=>'ss-analytics-'.wp_generate_uuid4(),
        'post_author'=>$admin,
        'post_content'=>'Synthetic CI only'
    ),true);
    $assert(!is_wp_error($page_id) && $page_id>0 && get_post_status($page_id)==='publish','Published synthetic WordPress page fixture established');
    wp_set_current_user(0);
    $q=new WP_Query();
    $q->is_page=true; $q->is_singular=true;
    $GLOBALS['wp_query']=$q;
    $GLOBALS['post']=get_post($page_id);
    $assert(get_post_status()==='publish' && !post_password_required() && !is_user_logged_in(),'Actual page context is published, unprotected and anonymous');
    $controls=$render(array('SparkSprint_Analytics','controls'));
    $assert(strpos($controls,'id="ssga-controls"')!==false && strpos($controls,'hidden')!==false,'Consent UI is initially hidden until JavaScript choice handling');
    $assert(strpos($controls,'data-eligible="1"')!==false,'Synthetic public anonymous page eligible for consent-gated measurement');
    $assert(strpos($controls,'id="ssga-accept"')!==false && strpos($controls,'id="ssga-decline"')!==false,'Both visitor choices rendered');
    $assert(strpos($controls,'googletagmanager.com')===false && strpos($controls,'<script')===false,'PHP controls do not emit an external Google script');
    SparkSprint_Analytics::assets();
    $assert(wp_script_is('sparksprint-analytics','enqueued') && wp_style_is('sparksprint-analytics','enqueued'),'Only local consent handling asset handles enqueued');

    wp_set_current_user($admin);
    $private=$render(array('SparkSprint_Analytics','controls'));
    $assert(strpos($private,'data-eligible="0"')!==false,'Signed-in visitor is not eligible for measurement');
    $conflicts=array('google-site-kit/google-site-kit.php');
    $assert($render(array('SparkSprint_Analytics','controls'))==='','Known competing analytics plugin suppresses controls');
    $conflicts=array(); $settings['enabled']=0;
    $assert($render(array('SparkSprint_Analytics','controls'))==='','Disabled settings suppress frontend measurement controls');
} finally {
    remove_filter('pre_option_'.SparkSprint_Analytics::OPTION,$option_filter);
    remove_filter('pre_option_active_plugins',$conflicts_filter);
    wp_set_current_user($admin);
    $GLOBALS['wp_query']=$old_query; $GLOBALS['post']=$old_post;
    if ($had_screen) $GLOBALS['current_screen']=$old_screen; else unset($GLOBALS['current_screen']);
    if ($old_https===null) unset($_SERVER['HTTPS']); else $_SERVER['HTTPS']=$old_https;
    if (!$was_script) wp_dequeue_script('sparksprint-analytics');
    if (!$was_style) wp_dequeue_style('sparksprint-analytics');
    if ($page_id && !is_wp_error($page_id)) wp_delete_post($page_id,true);
}
