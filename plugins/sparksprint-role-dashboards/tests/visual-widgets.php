<?php
/** Display-only standalone HTML5 widget fixtures, no WordPress or network. */
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(2);
define('ABSPATH',__DIR__);
function esc_html($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
require dirname(__DIR__).'/views/visual-widgets.php';
function widget_assert($ok,$label){if(!$ok)throw new RuntimeException($label);}
widget_assert(strpos(ssrd_visual_metric_head('Business <script>'),'&lt;script&gt;')!==false,'Metric labels escaped');
widget_assert(strpos(ssrd_visual_metric_head('Follow-ups due'),'ssrd-kpi-symbol')!==false,'Icon shown for metric');
widget_assert(strpos(ssrd_visual_ratio(2,5,'Open'),'40%')!==false,'Measured ratio accurate');
widget_assert(strpos(ssrd_visual_ratio(0,5,'Open'),'0%')!==false,'Verified zero visible');
widget_assert(ssrd_visual_ratio(0,0,'Open')===''&&ssrd_visual_ratio(null,5,'Open')===''&&ssrd_visual_ratio(6,5,'Open')==='','Unknown and invalid ratios not fabricated');
echo "Visual widgets fixtures passed.\n";
