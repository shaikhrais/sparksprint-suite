<?php
define('ABSPATH', __DIR__);
class WP_Hook { public $callbacks = array(); }
class WC_Facebookcommerce_EventsTracker { public function inject_base_pixel_noscript() {} public function inject_page_view_event() {} }
class OtherFooter { public function inject_base_pixel_noscript() {} }
$GLOBALS['wp_filter'] = array('wp_footer' => new WP_Hook());
$GLOBALS['registered'] = null;
$GLOBALS['removed'] = array();
function add_action($hook, $fn, $priority) { if($hook!=='wp_footer'||$priority!==-1000)throw new RuntimeException('wrong hook'); $GLOBALS['registered']=$fn; }
function remove_action($hook, $fn, $priority) { $GLOBALS['removed'][]=array($hook,$fn,$priority); }
$vendor = new WC_Facebookcommerce_EventsTracker();
$other = new OtherFooter();
$GLOBALS['wp_filter']['wp_footer']->callbacks = array(10 => array(
'vendor'=>array('function'=>array($vendor,'inject_base_pixel_noscript')),
'other'=>array('function'=>array($other,'inject_base_pixel_noscript')),
'pageview'=>array('function'=>array($vendor,'inject_page_view_event')),
'footer'=>array('function'=>static function(){})
));
require dirname(__DIR__) . '/meta-noscript-guard.php';
($GLOBALS['registered'])();
if(count($GLOBALS['removed'])!==1 || $GLOBALS['removed'][0]!==array('wp_footer',array($vendor,'inject_base_pixel_noscript'),10))throw new RuntimeException('Unexpected removal');
$GLOBALS['removed']=array();unset($GLOBALS['wp_filter']['wp_footer']);($GLOBALS['registered'])();
if($GLOBALS['removed'])throw new RuntimeException('Absent hook is not safe');
echo "Meta noscript guard: exact callback only; other footer and pageview callbacks preserved.\n";
