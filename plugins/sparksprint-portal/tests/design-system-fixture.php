<?php
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(2);
define('ABSPATH',__DIR__);
function esc_attr($text){return htmlspecialchars((string)$text,ENT_QUOTES,'UTF-8');}
function esc_html($text){return htmlspecialchars((string)$text,ENT_QUOTES,'UTF-8');}
require dirname(__DIR__).'/design-system.php';
function ds_check($ok,$label){if(!$ok)throw new RuntimeException($label);}
$c='SparkSprint_Portal_UI';
$css=$c::tokens_css();
ds_check(strpos($css,'--ssui-navy:#172336')!==false&&strpos($css,'.ssui-theme,.ss-portal')!==false,'Shared trusted local token CSS');
$icon=$c::icon('menu',24);
ds_check(strpos($icon,'width="24"')!==false&&strpos($icon,'aria-hidden="true"')!==false&&strpos($icon,'focusable="false"')!==false,'Fixed icon semantics');
$unknown=$c::icon('<script>',999);
ds_check(strpos($unknown,'width="20"')!==false&&strpos($unknown,'<script>')===false,'Unknown icon and size use fixed fallback');
$badge=$c::badge('<script>','malformed','check');
ds_check(strpos($badge,'ssui-badge--neutral')!==false&&strpos($badge,'&lt;script&gt;')!==false&&strpos($badge,'<script>')===false,'Badge escaped and tone whitelisted');
ds_check($c::nav_icon('Founder plan and KPI reporting','Dashboard')==='growth'&&$c::group_icon('Clients and operations')==='users','Business navigation uses fixed icon family');
$families=$c::families();$states=array_count_values(array_column($families,1));
ds_check(count($families)===16&&($states['Implemented']??0)===11&&($states['Not ported']??0)===3,'Original implementation inventory distinguishes unsupported families');
echo "Original native UI token, icon, badge and family fixtures passed.\n";
