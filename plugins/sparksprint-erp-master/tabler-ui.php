<?php
defined('ABSPATH') || exit;
/** One local, versioned central design library. No external calls or UI authorization decisions. */
final class SparkSprint_Tabler_UI {
    const VERSION='1.7.5';
    static function available() {return is_readable(__DIR__.'/assets/vendor/tabler-scoped.css');}
    static function enqueue($dependency) {
        if(!self::available())return;
        wp_enqueue_style('ss-tabler-core',plugins_url('assets/vendor/tabler-scoped.css',__FILE__),array(),self::VERSION);
        wp_enqueue_style('ss-tabler-adapter',plugins_url('assets/tabler-ui.css',__FILE__),array('ss-tabler-core',$dependency),SPARKSPRINT_ERP_MASTER_VERSION);
        wp_enqueue_script('ss-tabler-adapter',plugins_url('assets/tabler-ui.js',__FILE__),array(),SPARKSPRINT_ERP_MASTER_VERSION,true);
        wp_enqueue_script('ss-motion-settings',plugins_url('assets/motion-settings.js',__FILE__),array('ss-tabler-adapter'),SPARKSPRINT_ERP_MASTER_VERSION,true);
    }
}
