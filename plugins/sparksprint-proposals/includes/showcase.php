<?php
namespace SparkSprint\Proposals;
defined('ABSPATH') || exit;
final class Showcase {
    const PAGES=['index','clinic','restaurant','real-estate','retail','professional','proposal'];
    static function boot():void {
        add_action('template_redirect',[self::class,'render'],-19);
        add_action('admin_menu',[self::class,'menu'],35);
    }
    static function allowed():bool {return is_user_logged_in()&&current_user_can('manage_options');}
    static function url(string $page='index'):string {return add_query_arg('ss_agency_showcase',$page,home_url('/'));}
    static function menu():void {add_submenu_page('sparksprint-proposals','Agency sample showroom','Sample showroom','manage_options','ss-agency-showcase',[self::class,'screen']);}
    static function screen():void {
        if(!self::allowed())wp_die('Access denied.','',['response'=>403]);
        echo '<div class="wrap"><h1>Agency sample showroom</h1><p>Private review of fictional website demos and local editable proposal samples. No actual clients, bookings, submissions or live publishing.</p><p><a class="button button-primary" href="'.esc_url(self::url()).'">Open HTML5 showroom</a></p></div>';
    }
    static function render():void {
        if(!isset($_GET['ss_agency_showcase']))return;
        if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
        nocache_headers();header('Cache-Control: private, no-store, max-age=0, must-revalidate',true);
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data:; font-src data:; connect-src 'none'; object-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        if(!self::allowed()){status_header(403);echo 'Private showcase';exit;}
        if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){status_header(405);echo 'GET required';exit;}
        $name=$_GET['ss_agency_showcase'];
        if(!is_string($name)||!in_array($name,self::PAGES,true)){status_header(404);echo 'Sample not found';exit;}
        ob_start();require dirname(__DIR__).'/showcase/'.$name.'.php';$page=ob_get_clean();
        // Rewrite only the seven locally generated leaf links. No user-controlled include paths.
        foreach(self::PAGES as $p)$page=str_replace('href="'.$p.'.html"','href="'.esc_url(self::url($p)).'"',$page);
        header('Content-Type: text/html; charset=UTF-8');echo $page;exit;
    }
}
