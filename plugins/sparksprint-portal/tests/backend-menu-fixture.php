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
require dirname(__DIR__).'/backend-menu.php';
function fixture(){
    global $menu,$submenu,$_registered_pages;
    $menu=array(
        array('Leads','manage_options','sparksprint-leads','SparkSprint Leads'),array('Proposals','manage_options','sparksprint-proposals'),
        array('Sales','ss_sales','sparksprint-sales'),array('Support','edit_posts','edit.php?post_type=spark_support_ticket'),
        array('Delivery','edit_posts','edit.php?post_type=ss_delivery_project'),
        array('Customers','edit_posts','edit.php?post_type=ss_customer_business'),
        array('Finance','unknown_cap','sparksprint-commerce'),array('Subscriptions','manage_options','sparksprint-subscriptions'),array('VoIP','manage_options','ss-voip'),array('Settings','manage_options','options-general.php'),
        array('Tools','manage_options','tools.php'),array('Unrelated','manage_options','sparksprint-unrelated'),array('Unregistered','manage_options','sparksprint-mail')
    );
    $submenu=array(
        'sparksprint-proposals'=>array(array('Proposals','manage_options','sparksprint-proposals'),array('Review','manage_options','sparksprint-proposal-review')),
        'edit.php?post_type=spark_support_ticket'=>array(array('KB','edit_posts','edit.php?post_type=spark_support_kb'),array('Targets','manage_options','ss-support-sla'),array('Conversations','manage_options','ss-support-conversations'),array('Inbox','manage_options','ss-support-inbox-receipts'),array('Third party','manage_options','foreign-submenu')),
        'edit.php?post_type=ss_delivery_project'=>array(array('Delivery','edit_posts','edit.php?post_type=ss_delivery_project'),array('Task','edit_posts','edit.php?post_type=ss_delivery_task'),array('Add task','create_posts','post-new.php?post_type=ss_delivery_task'),array('Reviews','manage_options','ss-project-acceptance')),
        'edit.php?post_type=ss_customer_business'=>array(array('Businesses','edit_posts','edit.php?post_type=ss_customer_business'),array('Add business','create_posts','post-new.php?post_type=ss_customer_business'),array('Briefs','manage_options','ss-customer-onboarding')),
        'options-general.php'=>array(array('SEO','manage_options','sparksprint-seo'),array('Third party SEO','manage_options','foreign-seo')),
        'tools.php'=>array(array('Audit','manage_options','sparksprint-audit'),array('Screenshot PDF','manage_options','sparksprint-screenshot-pdf'))
    );
    foreach ($menu as &$row) if (!isset($row[3])) $row[3] = $row[0].' page title';
    unset($row);
    foreach ($submenu as &$rows) {
        foreach ($rows as &$row) $row[3] = $row[0].' page title';
        unset($row);
    }
    unset($rows);
    $_registered_pages=array();
    foreach(array('sparksprint-leads','sparksprint-proposals','sparksprint-sales','sparksprint-commerce','sparksprint-subscriptions','ss-voip','sparksprint-unrelated') as $slug)$_registered_pages[get_plugin_page_hookname($slug,'')]=true;
    foreach(array('sparksprint-proposals'=>'sparksprint-proposal-review','edit.php?post_type=spark_support_ticket'=>'ss-support-sla','edit.php?post_type=ss_delivery_project'=>'ss-project-acceptance','edit.php?post_type=ss_customer_business'=>'ss-customer-onboarding','options-general.php'=>'sparksprint-seo','tools.php'=>'sparksprint-audit') as $parent=>$slug)$_registered_pages[get_plugin_page_hookname($slug,$parent)]=true;
    foreach (array('ss-support-conversations','ss-support-inbox-receipts') as $slug)
        $_registered_pages[get_plugin_page_hookname($slug,'edit.php?post_type=spark_support_ticket')]=true;
    $_registered_pages[get_plugin_page_hookname('sparksprint-screenshot-pdf','tools.php')]=true;
    $GLOBALS['callbacks']=array();
}
$n=0;$assert=static function($ok,$label)use(&$n){if(!$ok)throw new RuntimeException('Backend menu: '.$label);++$n;};
fixture();SparkSprint_Backend_Menu::boot();
$assert($GLOBALS['hooks'][0][0]==='admin_menu' && $GLOBALS['hooks'][0][2]===PHP_INT_MAX,'late native menu hook');
$assert($GLOBALS['hooks'][1][0]==='admin_enqueue_scripts' && $GLOBALS['hooks'][2][0]==='admin_body_class','scoped admin style hook and body marker registered');
$original_submenus=$submenu;$original_registration=$_registered_pages;SparkSprint_Backend_Menu::register();
$top=array_column($menu,2);
$assert(in_array('sparksprint-backend',$top,true) && count($submenu['sparksprint-backend'])>=4,'central native home and section submenus registered');
$assert(!in_array('sparksprint-leads',$top,true)&&!in_array('sparksprint-proposals',$top,true)&&!in_array('sparksprint-sales',$top,true),'known eligible duplicate top menus hidden');
// Native load hook runs after core route checks, before admin-header get_admin_page_title/strip_tags.
$hook_suffix=get_plugin_page_hookname('sparksprint-leads','');$plugin_page='sparksprint-leads';$title=null;
$load_action=array_values(array_filter($GLOBALS['hooks'],static function($r)use($hook_suffix){return $r[0]==='load-'.$hook_suffix;}));
$assert(count($load_action)===1,'hidden canonical menu has exact load hook to preserve title');
call_user_func($load_action[0][1]);
$assert($title==='SparkSprint Leads','original registered page title survives hidden top row');
$title='Explicit module title';call_user_func($load_action[0][1]);
$assert($title==='Explicit module title','explicit native module title not overridden');
$title=null;$plugin_page='sparksprint-unrelated';call_user_func($load_action[0][1]);
$assert($title===null,'mismatched plugin route never receives fallback title');
$plugin_page='sparksprint-leads';$hook_suffix='unrelated-hook';call_user_func($load_action[0][1]);
$assert($title===null,'mismatched hook never receives fallback title');
$hook_suffix=get_plugin_page_hookname('sparksprint-leads','');$GLOBALS['caps']=array('edit_posts');call_user_func($load_action[0][1]);
$assert($title===null,'fallback cannot bypass owner or native page capability');
$GLOBALS['caps']=array('manage_options','edit_posts','create_posts','ss_sales');

$assert(!in_array('edit.php?post_type=ss_delivery_project',$top,true)&&!in_array('edit.php?post_type=ss_customer_business',$top,true),'native CPT parents hidden only when child links represented');
$assert(in_array('edit.php?post_type=spark_support_ticket',$top,true),'unknown child keeps its parent accessible');
foreach(array('options-general.php','tools.php','sparksprint-unrelated','sparksprint-mail','sparksprint-commerce') as $slug)$assert(in_array($slug,$top,true),'unrelated/core or unauthorized/unregistered parent stays untouched '.$slug);
foreach($original_submenus as $p=>$rows)$assert($submenu[$p]===$rows,'canonical child registrations unchanged '.$p);
foreach($original_registration as $hook=>$status)$assert(($_registered_pages[$hook]??null)===$status,'original registered hook preserved '.$hook);
ob_start();call_user_func($GLOBALS['callbacks'][get_plugin_page_hookname('sparksprint-backend','')]);$html=ob_get_clean();
$assert(strpos($html,'admin.php?page=sparksprint-proposal-review')!==false,'plugin child canonical URL');
$assert(substr_count($html,'<h1>Administration</h1>')===1 && strpos($html,'ss-backend-toolbar')!==false,'one compact administration title and toolbar');
$assert(strpos($html,'Open the original module pages')===false && strpos($html,'SparkSprint Media Inc. / Administration')===false && strpos($html,'ss-backend-help')===false,'redundant directory introductions removed');
$assert(strpos($html,'class="ss-backend-count" aria-label="')!==false,'compact count badge keeps accessible meaning');

$assert(strpos($html,'edit.php?post_type=ss_delivery_task')!==false && strpos($html,'post-new.php?post_type=ss_delivery_task')!==false,'nested CPT list and create paths retained');
$assert(strpos($html,'edit.php?post_type=ss_customer_business&amp;page=ss-customer-onboarding')!==false,'CPT admin page canonical URL with post_type');
$assert(strpos($html,'options-general.php?page=sparksprint-seo')!==false && strpos($html,'tools.php?page=sparksprint-audit')!==false,'native Settings and Tools canonical routes');
$assert(strpos($html,'foreign-submenu')===false && strpos($html,'sparksprint-unrelated')===false && strpos($html,'sparksprint-mail')===false && strpos($html,'sparksprint-commerce')===false,'directory omits foreign, unauthorized and unregistered routes');
$shots=SparkSprint_Backend_Menu::screenshot_routes();
$shot_slugs=array_column($shots,'slug');
foreach(array('sparksprint-leads','sparksprint-sales','sparksprint-proposals','edit.php?post_type=ss_customer_business','edit.php?post_type=ss_delivery_task','edit.php?post_type=spark_support_ticket','sparksprint-backend','sparksprint-backend-sales') as $slug)
    $assert(in_array($slug,$shot_slugs,true),'eligible registered screenshot view '.$slug);
foreach(array('sparksprint-seo','ss-voip','sparksprint-subscriptions','sparksprint-commerce','ss-support-conversations','ss-support-inbox-receipts','ss-customer-onboarding','sparksprint-screenshot-pdf','post-new.php?post_type=ss_customer_business','foreign-submenu','sparksprint-mail') as $slug)
    $assert(!in_array($slug,$shot_slugs,true),'excluded configuration, private, create or unknown screenshot route '.$slug);
foreach($shots as $row)$assert(strpos($row['url'],'https://example.invalid/wp-admin/')===0 && strpos($row['url'],'action=')===false && strpos($row['url'],'nonce')===false,'only canonical native screenshot URLs');
$GLOBALS['caps']=array('manage_options','create_posts','ss_sales');
$assert(!in_array('edit.php?post_type=ss_customer_business',array_column(SparkSprint_Backend_Menu::screenshot_routes(),'slug'),true),'recheck native CPT permission at screenshot inventory read');
$GLOBALS['caps']=array('manage_options','edit_posts','create_posts','ss_sales');

ob_start();call_user_func($GLOBALS['callbacks'][get_plugin_page_hookname('sparksprint-backend-sales','sparksprint-backend')]);$html=ob_get_clean();
$assert(strpos($html,'Growth &amp; sales')!==false && strpos($html,'sparksprint-leads')!==false && strpos($html,'sparksprint-audit')===false,'actual section callback lists only its own group');
$screen=(object)array('id'=>'toplevel_page_sparksprint-leads','base'=>'toplevel_page_sparksprint-leads','post_type'=>'');
$assert(SparkSprint_Backend_Menu::scope_matches(get_plugin_page_hookname('sparksprint-leads',''),$screen,'admin.php','sparksprint-leads'),'exact registered module style hook');
$assert(!SparkSprint_Backend_Menu::scope_matches(get_plugin_page_hookname('sparksprint-leads',''),$screen,'admin.php','sparksprint-unrelated'),'wrong plugin slug cannot inherit module styling');
$assert(!SparkSprint_Backend_Menu::scope_matches(get_plugin_page_hookname('sparksprint-mail',''),$screen,'admin.php','sparksprint-mail'),'unregistered lookalike hook cannot load styling');
$cpt=(object)array('id'=>'edit-ss_customer_business','base'=>'edit','post_type'=>'ss_customer_business');
$assert(SparkSprint_Backend_Menu::scope_matches('edit.php',$cpt,'edit.php',''),'native registered CPT list styling');
$core=(object)array('id'=>'edit-post','base'=>'edit','post_type'=>'post');
$assert(!SparkSprint_Backend_Menu::scope_matches('edit.php',$core,'edit.php',''),'core Posts remains untouched');
$wrong=(object)array('id'=>'edit-post','base'=>'edit','post_type'=>'ss_customer_business');
$assert(!SparkSprint_Backend_Menu::scope_matches('edit.php',$wrong,'edit.php',''),'CPT screen ID must exactly match');
$edit=(object)array('id'=>'ss_customer_business','base'=>'post','post_type'=>'ss_customer_business');
$GLOBALS['post']=(object)array('ID'=>42,'post_type'=>'ss_customer_business');
$GLOBALS['caps'][]='edit_post';
$assert(SparkSprint_Backend_Menu::scope_matches('post.php',$edit,'post.php',''),'authorized native CPT edit with exact loaded record');
$GLOBALS['post']->post_type='page';
$assert(!SparkSprint_Backend_Menu::scope_matches('post.php',$edit,'post.php',''),'wrong loaded record type cannot style');
$assert(SparkSprint_Backend_Menu::scope_matches('post-new.php',$edit,'post-new.php',''),'authorized native CPT new screen');
$GLOBALS['styles']=array();$GLOBALS['fixture_screen']=$screen;$pagenow='admin.php';$plugin_page='sparksprint-leads';
SparkSprint_Backend_Menu::enqueue_ui(get_plugin_page_hookname('sparksprint-leads',''));
$assert(count($GLOBALS['styles'])===2 && $GLOBALS['styles'][0][0]==='sparksprint-ui-tokens' && $GLOBALS['styles'][1][0]==='sparksprint-backend-ui' && strpos(SparkSprint_Backend_Menu::body_class('other'),'ss-backend-ui')!==false,'actual style enqueue and body marker on registered route');
$plugin_page='';$pagenow='index.php';$GLOBALS['fixture_screen']=(object)array('id'=>'dashboard','base'=>'dashboard','post_type'=>'');
SparkSprint_Backend_Menu::enqueue_ui('index.php');
$assert(count($GLOBALS['styles'])===2 && SparkSprint_Backend_Menu::body_class('other')==='other','native core page receives neither asset nor marker');

fixture();$GLOBALS['role']='sparksprint_sales_manager';$original=$menu;SparkSprint_Backend_Menu::register();
$assert($menu===$original && !isset($submenu['sparksprint-backend']),'non-admin staff menu unchanged, even with broad capability fixture');
$assert(SparkSprint_Backend_Menu::screenshot_routes()===array(),'staff cannot retrieve owner screenshot route inventory');
$assert(SparkSprint_Backend_Menu::scope_matches(get_plugin_page_hookname('sparksprint-sales',''),$screen,'admin.php','sparksprint-sales'),'legitimate staff module has presentation styling without owner directory access');
$assert(!SparkSprint_Backend_Menu::scope_matches(get_plugin_page_hookname('sparksprint-backend',''),$screen,'admin.php','sparksprint-backend'),'staff central directory scope denied');

try{SparkSprint_Backend_Menu::render_home();throw new RuntimeException('Expected denial');}catch(RuntimeException $ex){$assert($ex->getMessage()==='403','direct non-admin directory denied');}
fixture();$GLOBALS['role']='administrator';$GLOBALS['caps']=array('edit_posts');$original=$menu;SparkSprint_Backend_Menu::register();
$assert($menu===$original,'administrator without manage_options cannot group');
fixture();$GLOBALS['caps']=array('manage_options','edit_posts','create_posts','ss_sales');$menu[]=array('Other','manage_options','sparksprint-backend-sales');$original=$menu;SparkSprint_Backend_Menu::register();
$assert($menu===$original,'conflicting submenu slug fails closed before any change');
fixture();$GLOBALS['caps'][]='unknown_cap';SparkSprint_Backend_Menu::register();
$assert(!in_array('sparksprint-commerce',array_column(SparkSprint_Backend_Menu::screenshot_routes(),'slug'),true),'payment ledger excluded even when native administrator capability allows access');
$GLOBALS['caps']=array('manage_options','edit_posts','create_posts','ss_sales');
fixture();$menu[0][3]='';SparkSprint_Backend_Menu::register();
$assert(in_array('sparksprint-leads',array_column($menu,2),true),'missing registered title keeps original parent visible rather than causing header deprecation');
fixture();$GLOBALS['external_route']='admin.php?page=sparksprint-leads';SparkSprint_Backend_Menu::register();
$assert(!in_array('sparksprint-leads',array_column(SparkSprint_Backend_Menu::screenshot_routes(),'slug'),true),'externally filtered URL excluded');
$GLOBALS['external_route']='';

echo "Backend admin menu: $n fixture assertions passed.\n";
