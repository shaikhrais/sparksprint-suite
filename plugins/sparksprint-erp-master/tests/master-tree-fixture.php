<?php
/** Pure offline menu-entry fixture. Native callback/asset smoke still requires WordPress. */
define('ABSPATH', __DIR__);
$GLOBALS['logged']=true;$GLOBALS['role']='administrator';$GLOBALS['caps']=array('manage_options','edit_posts','create_posts','ss_sales');
$GLOBALS['callbacks']=array();$GLOBALS['hooks']=array();
function add_action($hook,$cb,$priority=10){$GLOBALS['hooks'][]=array($hook,$cb,$priority);}
function add_filter($hook,$cb,$priority=10){$GLOBALS['hooks'][]=array($hook,$cb,$priority);}
function get_current_screen(){return $GLOBALS['fixture_screen']??null;}
function plugins_url($path,$file){return 'https://example.invalid/wp-content/plugins/sparksprint-portal/'.$path;}
function wp_enqueue_style($handle,$url,$deps,$ver){$GLOBALS['styles'][]=array($handle,$url);}
function wp_enqueue_script($handle,$url,$deps,$ver,$footer){$GLOBALS['scripts'][]=array($handle,$url);}

function is_user_logged_in(){return $GLOBALS['logged'];}
function current_user_can($cap){return in_array($cap,$GLOBALS['caps'],true);}
function wp_get_current_user(){return (object)array('ID'=>1,'roles'=>array($GLOBALS['role']));}
function is_multisite(){return false;}
function is_super_admin($id){return false;}
function admin_url($route){return ($GLOBALS['external_route']??'')===$route ? 'https://outside.invalid/wp-admin/'.$route : 'https://example.invalid/wp-admin/'.$route;}
function site_url($route,$scheme=''){return 'https://example.invalid/'.ltrim($route,'/');}
function wp_parse_url($url){return parse_url($url);}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function esc_attr($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function esc_url($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function wp_die($message,$title='',$args=array()){throw new RuntimeException((string)($args['response']??0));}
function get_plugin_page_hookname($slug,$parent){return ($parent?:'toplevel').':'.$slug;}
function get_post_type_object($slug){
    if(!in_array($slug,array('spark_support_ticket','spark_support_kb','ss_delivery_project','ss_delivery_task','ss_customer_business'),true))return null;
    return (object)array('show_ui'=>true,'cap'=>(object)array('edit_posts'=>'edit_posts','create_posts'=>'create_posts'));
}
function add_menu_page($title,$label,$cap,$slug,$cb,$icon='',$position=null){
    global $menu,$_registered_pages;
    $menu[]=array($label,$cap,$slug,$title);$hook=get_plugin_page_hookname($slug,'');$_registered_pages[$hook]=true;$GLOBALS['callbacks'][$hook]=$cb;return $hook;
}
function add_submenu_page($parent,$title,$label,$cap,$slug,$cb){
    global $submenu,$_registered_pages;
    $submenu[$parent][]=array($label,$cap,$slug,$title);$hook=get_plugin_page_hookname($slug,$parent);$_registered_pages[$hook]=true;$GLOBALS['callbacks'][$hook]=$cb;return $hook;
}
function remove_menu_page($slug){
    global $menu;
    foreach($menu as $k=>$row)if($row[2]===$slug){unset($menu[$k]);return $row;}return false;
}
function wp_unslash($s){return stripslashes($s);}
define('SPARKSPRINT_ERP_MASTER_VERSION','0.1.0');
require dirname(__DIR__).'/backend-menu.php';
$menu=array();$submenu=array();$_registered_pages=array();
SparkSprint_Backend_Menu::register();
ob_start();SparkSprint_Backend_Menu::render_home();$html=ob_get_clean();
if(substr_count($html,'class="ss-backend-group-header"')!==7)throw new RuntimeException('Missing master-first categories');
$total=0;foreach(SparkSprint_Backend_Menu::catalog() as $group)$total+=count($group[1]);
if(substr_count($html,'data-ss-placeholder="1"')!==$total || strpos($html,'data-ss-native="1"')!==false)throw new RuntimeException('Incorrect first-install placeholders');
if(strpos($html,'ss-erp-children')===false)throw new RuntimeException('Missing hierarchy');
if(substr_count($html,'data-ss-guide-step=')!==6 || substr_count($html,'class="ss-erp-guide-unavailable"')!==6 || strpos($html,'data-ss-guide-native=')!==false)throw new RuntimeException('First-install journey must not guess working modules');
if(substr_count($html,'class="ss-erp-category-link"')!==7 || strpos($html,'Customer journey')===false || strpos($html,'not a record of completion')===false)throw new RuntimeException('Overview guidance or category cards missing');
if(strpos($html,'<details class="ss-erp-child-details" open')!==false)throw new RuntimeException('Overview child actions should be compact by default');
$_GET['module']=hash('sha256','|sparksprint-leads');
ob_start();SparkSprint_Backend_Menu::render_home();$html=ob_get_clean();
if(strpos($html,'Module not available')===false || strpos($html,'Lead management')===false)throw new RuntimeException('Placeholder view absent');
unset($_GET['module']);
$menu=array(array('Leads','manage_options','sparksprint-leads','Lead management'));$submenu=array();$_registered_pages=array(get_plugin_page_hookname('sparksprint-leads','')=>true);
SparkSprint_Backend_Menu::register();
ob_start();SparkSprint_Backend_Menu::render_home();$html=ob_get_clean();
if(substr_count($html,'data-ss-native="1"')!==1 || substr_count($html,'data-ss-placeholder="1"')!==$total-1)throw new RuntimeException('Installed module not connected');
if(in_array('sparksprint-leads',array_column($menu,2),true))throw new RuntimeException('Native duplicate remains');
if(substr_count($html,'data-ss-guide-native="1"')!==1 || strpos($html,'data-ss-guide-native="1" href="https://example.invalid/wp-admin/admin.php?page=sparksprint-leads"')===false)throw new RuntimeException('Guide did not reuse the actual canonical registered route');
ob_start();SparkSprint_Backend_Menu::render_group('sales');$group=ob_get_clean();
if(substr_count($group,'class="ss-backend-group-header"')!==1 || substr_count($group,'data-ss-guide-step=')!==4 || strpos($group,'Suggested next steps')===false || strpos($group,'<details class="ss-erp-child-details" open')===false)throw new RuntimeException('Category-specific workflow or expanded hierarchy missing');
if(strpos($group,'Customer journey')!==false || strpos($group,'ss-erp-category-grid')===false)throw new RuntimeException('Category should not repeat overview journey');
// Capability re-check on render, including the formerly alternate placeholder route.
$menu=array(array('Leads','ss_sales','sparksprint-leads','Lead management'));$submenu=array();$_registered_pages=array(get_plugin_page_hookname('sparksprint-leads','')=>true);
SparkSprint_Backend_Menu::register();
$GLOBALS['caps']=array('manage_options');
ob_start();SparkSprint_Backend_Menu::render_home();$html=ob_get_clean();
if(strpos($html,'data-ss-guide-native=')!==false||strpos($html,'data-ss-native=')!==false)throw new RuntimeException('Revoked capability still produces working card link');
$_GET['module']=hash('sha256','|sparksprint-leads');ob_start();SparkSprint_Backend_Menu::render_home();$html=ob_get_clean();unset($_GET['module']);
if(strpos($html,'Module not available')===false || strpos($html,'Open module')!==false)throw new RuntimeException('Placeholder exposed revoked native route');
// A registered route with an external URL filter is never recommended as a guided next step.
$GLOBALS['caps']=array('manage_options','edit_posts','create_posts','ss_sales');
$GLOBALS['external_route']='admin.php?page=sparksprint-leads';
$menu=array(array('Leads','manage_options','sparksprint-leads','Lead management'));$submenu=array();$_registered_pages=array(get_plugin_page_hookname('sparksprint-leads','')=>true);
SparkSprint_Backend_Menu::register();
ob_start();SparkSprint_Backend_Menu::render_home();$html=ob_get_clean();unset($GLOBALS['external_route']);
if(strpos($html,'data-ss-guide-native=')!==false)throw new RuntimeException('Guide recommended a filtered external route');
// Group routes keep native CPT child routing, not generic admin-page guesses.
$parent='edit.php?post_type=ss_customer_business';$slug='ss-customer-onboarding';
$menu=array(array('Customers','edit_posts',$parent,'Customer businesses'));
$submenu=array($parent=>array(array('Onboarding','manage_options',$slug,'Client onboarding briefs')));
$_registered_pages=array(get_plugin_page_hookname($slug,$parent)=>true);
SparkSprint_Backend_Menu::register();
ob_start();SparkSprint_Backend_Menu::render_group('clients');$group=ob_get_clean();
if(strpos($group,'data-ss-guide-native="1" href="https://example.invalid/wp-admin/edit.php?post_type=ss_customer_business&amp;page=ss-customer-onboarding"')===false)throw new RuntimeException('CPT child guide did not preserve canonical parent path');
$GLOBALS['role']='subscriber';ob_start();try {SparkSprint_Backend_Menu::render_home();throw new RuntimeException('Non-owner rendered directory');} catch(RuntimeException $error) {if($error->getMessage()!=='403')throw $error;} finally {ob_end_clean();}
echo "ERP master-first tree: $total placeholders, seven categories, guided registration, capability revocation, native route hierarchy and owner guard passed.\n";
