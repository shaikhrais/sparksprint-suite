<?php
defined('ABSPATH') || exit;
/** Native, private browser-only composition workspace. Never reads or writes customer approval data. */
final class SparkSprint_Content_Studio {
    const QUERY='ss_creative_studio';
    const MENU='sparksprint-creative-studio';
    public static function boot() {
        add_action('template_redirect',array(__CLASS__,'respond'),-20);
        add_action('admin_menu',array(__CLASS__,'menu'),20);
        add_shortcode('sparksprint_staff_creative_studio_link',array(__CLASS__,'shortcode_link'));
    }
    public static function allowed() {
        if(!is_user_logged_in() || !current_user_can('read')) return false;
        if(current_user_can('manage_options')) return true;
        $user=wp_get_current_user();
        // Only dedicated service-delivery staff. A customer, sales agent or arbitrary WP role never gains entry through an admin preview.
        return $user && (array)$user->roles===array('sparksprint_delivery_staff') && current_user_can('sparksprint_delivery_work');
    }
    public static function url() { return add_query_arg(self::QUERY,'1',home_url('/')); }
    public static function requested() { return isset($_GET[self::QUERY]) && is_string($_GET[self::QUERY]) && $_GET[self::QUERY]==='1'; }
    public static function shortcode_link() {
        if(!self::allowed()) return '';
        return '<p><a href="'.esc_url(self::url()).'">Open private Creative Studio</a> · Design and download artwork locally; no publishing.</p>';
    }
    public static function menu() {
        add_submenu_page(SparkSprint_Content::SLUG,'Creative Studio','Creative Studio','manage_options',self::MENU,array(__CLASS__,'menu_screen'));
    }
    public static function menu_screen() {
        if(!current_user_can('manage_options') || !self::allowed()) wp_die('Access denied.','',array('response'=>403));
        echo '<div class="wrap"><h1>Creative Studio</h1><p>Staff-only browser design workspace. No customer records, uploads, accounts or automatic publication.</p>'.self::shortcode_link().'</div>';
    }
    private static function deny($code,$message) {
        status_header($code);
        header('Content-Type: text/plain; charset=UTF-8');
        echo $message;
        exit;
    }
    public static function respond() {
        if(!self::requested()) return;
        if(!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE',true);
        nocache_headers();
        header('Cache-Control: private, no-store, max-age=0, must-revalidate',true);
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data: blob:; media-src blob:; connect-src 'none'; object-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        if(($_SERVER['REQUEST_METHOD'] ?? '')!=='GET') self::deny(405,'GET required.');
        if(!self::allowed()) self::deny(403,'Private Creative Studio is available only to authorized agency staff.');
        status_header(200);
        header('Content-Type: text/html; charset=UTF-8');
        require __DIR__.'/creative-studio-view.php';
        exit;
    }
}
