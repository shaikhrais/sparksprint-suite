<?php
/** Isolated WooCommerce native installation, never use on a production store. */
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true')exit(2);
$phase=$argv[1]??'activate';
if(!in_array($phase,['activate','finalize'],true))exit(2);
$root=realpath((string)getenv('SS_CI_WP_ROOT'));
$temp=realpath((string)getenv('RUNNER_TEMP'));
if(!$root||!$temp||strpos($root,$temp.DIRECTORY_SEPARATOR)!==0||!is_file($root.'/wp-load.php'))exit(2);
define('SPARKSPRINT_SYNTHETIC_CI',true);define('WP_ADMIN',true);
$_SERVER['HTTP_HOST']='localhost.invalid';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';
require $root.'/wp-load.php';
global $wpdb;
if(wp_get_environment_type()!=='local'||!defined('DB_NAME')||DB_NAME!=='sparksprint_ci'||$wpdb->prefix!=='ssci_'
    ||!defined('WP_HTTP_BLOCK_EXTERNAL')||!WP_HTTP_BLOCK_EXTERNAL||!defined('DISABLE_WP_CRON')||!DISABLE_WP_CRON)exit(2);
require_once ABSPATH.'wp-admin/includes/plugin.php';
$admin=get_user_by('login','ss_ci_admin');
if(!$admin)exit(2);
wp_set_current_user($admin->ID);
if(!current_user_can('manage_options'))exit(2);
add_filter('pre_wp_mail',static function(){return true;});
foreach((array)get_option('active_plugins',[]) as $plugin)
    if(is_string($plugin)&&stripos($plugin,'stripe')!==false)exit(2);

$plugin='woocommerce/woocommerce.php';
if(!is_file(WP_PLUGIN_DIR.'/'.$plugin))exit(2);
$version=get_plugin_data(WP_PLUGIN_DIR.'/'.$plugin,false,false)['Version']??'';
if($version!=='11.3.1'){fwrite(STDERR,"WooCommerce pinned version mismatch.\n");exit(3);}
// WordPress activates via the actual standard plugin hook. On a new Woo installation
// the 11.3.1 VisualAttributeTermAdmin constructor can query the attributes table before
// that hook creates it. WordPress may return unexpected_output *after* activation.
// We accept only the exact known initial missing-table warning, only if activation
// really completed, and separately require Woo's native schema/version checks below.
if($phase==='finalize'&&!is_plugin_active($plugin)){fwrite(STDERR,"WooCommerce is not active before fresh finalize.\n");exit(3);}
$result=$phase==='activate'?activate_plugin($plugin,'',false,false):null;
if(is_wp_error($result)){
    $code=(string)$result->get_error_code();
    $safe_code=preg_match('/^[a-z0-9_]+$/D',$code)?$code:'unrecognized';
    $data=$result->get_error_data($code);
    $output=is_string($data)?html_entity_decode(strip_tags($data),ENT_QUOTES|ENT_HTML5,'UTF-8'):'';
    $known=strpos($output,"Table 'sparksprint_ci.ssci_woocommerce_attribute_taxonomies' doesn't exist")!==false
        &&strpos($output,'woocommerce_attribute_taxonomies')!==false
        &&stripos($output,'attribute_name')!==false
        &&substr_count(strtolower($output),'wordpress database error')===1
        &&!preg_match('/(?:fatal error|uncaught|parse error|deprecated:|warning:|notice:)/i',$output);
    fwrite(STDERR,'Woo activation result: '.$safe_code.'; known initial table warning='.($known?'yes':'no')
        .'; activated='.(is_plugin_active($plugin)?'yes':'no').'; output bytes='.(is_string($data)?strlen($data):0)."\n");
    if($code!=='unexpected_output'||!$known||!is_plugin_active($plugin))exit(3);
}
if(!is_plugin_active($plugin)||!class_exists('WC_Install')||!function_exists('WC')
    ||!method_exists('WC_Install','get_missing_base_tables')||!defined('WC_VERSION')||WC_VERSION!==$version){
    fwrite(STDERR,"Woo activation did not produce the expected native runtime.\n");exit(3);
}

// Woo's schema list is dynamic: on a normal fresh plugin boot the HPOS controller
// and feature registry may add tables that did not appear during activation.
// Finalize in a separate normal request before requiring another fresh strict fixture.
$safe_scalar=static function($value): string {
    if(is_bool($value))return $value?'true':'false';
    return is_scalar($value)&&preg_match('/^[A-Za-z0-9._-]{1,40}$/D',(string)$value)?(string)$value:'unset-or-redacted';
};
$diagnose=static function(string $label,array $missing)use($safe_scalar): void {
    $names=array_map(static function($name){
        return is_string($name)&&preg_match('/^ssci_[A-Za-z0-9_]{1,80}$/D',$name)?$name:'redacted-table';
    },array_values($missing));
    echo $label.'; code='.$safe_scalar(defined('WC_VERSION')?WC_VERSION:null)
        .'; installed='.$safe_scalar(get_option('woocommerce_version'))
        .'; db='.$safe_scalar(get_option('woocommerce_db_version'))
        .'; hpos='.$safe_scalar(get_option('woocommerce_custom_orders_table_enabled'))
        .'; sync='.$safe_scalar(get_option('woocommerce_custom_orders_table_data_sync_enabled'))
        .'; missing='.count($missing).' ['.implode(',',$names)."]\n";
};
$missing=WC_Install::get_missing_base_tables();
$diagnose('Woo native schema '.$phase.' before',$missing);
if(get_option('woocommerce_version')!==$version||!is_string(get_option('woocommerce_db_version'))||get_option('woocommerce_db_version')===''){
    // Only the vendor installer can complete options/version and roles.
    WC_Install::install();
}
$missing=WC_Install::get_missing_base_tables();
if($missing){
    // Official Woo status-tool equivalent: create/repair its actual database schema.
    if(!method_exists('WC_Install','verify_base_tables'))exit(4);
    WC_Install::verify_base_tables(true,true);
    $missing=WC_Install::get_missing_base_tables();
}
if($phase==='finalize'&&$missing){
    // The native Woo CLI uses DataSynchronizer::create_database_tables for HPOS.
    // Use only if the official checker still identifies its actual core order tables.
    $hpos_tables=array_map(static function($suffix)use($wpdb){return $wpdb->prefix.$suffix;},
        ['wc_orders','wc_order_addresses','wc_order_operational_data','wc_orders_meta']);
    if(array_intersect($hpos_tables,array_values($missing))){
        $synchronizer=wc_get_container()->get(\Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class);
        if(!method_exists($synchronizer,'create_database_tables'))exit(4);
        $synchronizer->create_database_tables();
        WC_Install::verify_base_tables(true,false);
        $missing=WC_Install::get_missing_base_tables();
    }
}
$diagnose('Woo native schema '.$phase.' after',$missing);
if($missing||get_option('woocommerce_version')!==$version
    ||!is_string(get_option('woocommerce_db_version'))||get_option('woocommerce_db_version')===''){
    fwrite(STDERR,"Woo native installation incomplete.\n");exit(4);
}
// The plugin's official check accounts for HPOS settings; these common tables are
// independently confirmed because native order/item CRUD depends on them.
foreach(['woocommerce_attribute_taxonomies','woocommerce_order_items','woocommerce_order_itemmeta'] as $suffix){
    $name=$wpdb->prefix.$suffix;
    if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($name)))!==$name){
        fwrite(STDERR,'Woo required native table missing: '.$suffix."\n");exit(4);
    }
}
echo 'Verified actual WooCommerce '.$version.' activation and native base tables; a fresh process will now execute the CRUD fixture.'."\n";
