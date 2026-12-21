<?php
/** Branded, allowlisted entrance ONLY; WordPress remains responsible for authentication. */
defined('ABSPATH') || exit;
final class SparkSprint_Dashboard_Access {
    const QUERY='ss_website_dashboard';
    const CAP='manage_options';
    static function boot(){
        add_action('template_redirect',array(__CLASS__,'entrance'),0);
        add_action('admin_init',array(__CLASS__,'redirect_denied'),0);
        add_action('admin_page_access_denied',array(__CLASS__,'redirect_denied'));
        add_action('login_enqueue_scripts',array(__CLASS__,'login_styles'));
        add_filter('login_headerurl',array(__CLASS__,'login_header'));
        add_filter('login_headertext',array(__CLASS__,'login_header_text'));
        add_filter('login_message',array(__CLASS__,'login_message'));
    }
    static function url(){return add_query_arg(self::QUERY,'1',home_url('/'));}
    static function target(){return admin_url('tools.php?page=sparksprint-website-performance');}
    static function is_requested($get){return isset($get[self::QUERY])&&is_string($get[self::QUERY])&&$get[self::QUERY]==='1';}
    static function is_audit_admin($page,$query,$method){
        return $method==='GET'&&$page==='tools.php'&&isset($query['page'])&&is_string($query['page'])&&in_array($query['page'],array('sparksprint-website-manager','sparksprint-website-performance'),true);
    }
    static function login_target($requested){
        return is_string($requested)&&in_array($requested,array(self::url(),self::target(),admin_url('tools.php?page=sparksprint-website-manager')),true);
    }
    private static function login_scope(){
        return isset($_REQUEST['redirect_to'])&&is_string($_REQUEST['redirect_to'])&&self::login_target(wp_unslash($_REQUEST['redirect_to']));
    }
    static function login_styles(){
        if(!self::login_scope())return;
        wp_enqueue_style('sswa-dashboard-login',plugins_url('assets/dashboard-login.css',dirname(__DIR__).'/sparksprint-website-manager.php'),array('login'),SparkSprint_Website_Manager::VERSION);
    }
    static function login_header($url){return self::login_scope()?home_url('/'):$url;}
    static function login_header_text($text){return self::login_scope()?'SparkSprint Media':$text;}
    static function login_message($message){
        return self::login_scope()?'<div class="sswa-login-intro"><p class="sswa-login-eyebrow">Secure administrator workspace</p><h2>Website Audit Dashboard</h2><p>Sign in with your authorized WordPress administrator account to view reports.</p></div>'.$message:$message;
    }
    static function redirect_denied(){
        global $pagenow;
        if(!self::is_audit_admin($pagenow,$_GET,$_SERVER['REQUEST_METHOD']??'')||current_user_can(self::CAP))return;
        // Only the two audit page GETs are redirected. No role, cookie, password or authorization changes.
        wp_safe_redirect(self::url(),302);exit;
    }
    static function entrance(){
        if(!self::is_requested($_GET)||($_SERVER['REQUEST_METHOD']??'GET')!=='GET')return;
        if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
        nocache_headers();header('X-Robots-Tag: noindex, nofollow',true);
        if(!is_user_logged_in()){
            wp_safe_redirect(wp_login_url(self::url()),302);exit;
        }
        if(current_user_can(self::CAP)){
            wp_safe_redirect(self::target(),302);exit;
        }
        // Authenticated but unauthorized: never show report data. Offer an explicit account switch.
        status_header(403);header('Content-Type: text/html; charset=UTF-8');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        header('X-Content-Type-Options: nosniff');
        $logo=plugins_url('assets/report-logo.png',dirname(__DIR__).'/sparksprint-website-manager.php');$switch=wp_logout_url(self::url());$workspace=class_exists('SparkSprint_Portal',false)&&is_callable(array('SparkSprint_Portal','url'))?SparkSprint_Portal::url():home_url('/');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Administrator access | SparkSprint Media</title><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:linear-gradient(130deg,#4632da,#0d91bd);font:16px/1.55 system-ui,sans-serif;color:#25344f}.card{max-width:500px;background:#fff;padding:36px;border-radius:22px;box-shadow:0 20px 60px #15223855}.logo{width:125px;max-width:100%;height:auto}.tag{font-size:12px;letter-spacing:1px;font-weight:700;color:#4632da;text-transform:uppercase}h1{font-size:29px;line-height:1.15;margin:12px 0}p{color:#526177}a{display:block;text-align:center;border:1px solid #dbe1ec;border-radius:10px;margin-top:12px;padding:12px;color:#3522bd;font-weight:700;text-decoration:none}.primary{color:white;background:#4632da;border-color:#4632da}a:focus-visible{outline:3px solid #089bbe;outline-offset:3px}@media(max-width:480px){.card{padding:25px}h1{font-size:25px}}</style></head><body><main class="card"><img class="logo" src="'.esc_url($logo).'" alt="SparkSprint Media"><p class="tag">Website Audit Dashboard</p><h1>Administrator access required</h1><p>You are signed in, but this account does not have permission to view private audit reports. No report data has been displayed.</p><a class="primary" href="'.esc_url($switch).'">Sign out and switch account</a><a href="'.esc_url($workspace).'">Open my assigned workspace</a><p>If you need administrator access, contact the site owner.</p></main></body></html>';exit;
    }
}
