<?php
/** Shared display-only metric visuals; fixed icons, exact scoped values. */
defined('ABSPATH') || exit;
function ssrd_visual_icon($name): string {
    $paths=['target'=>'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18m0 4a5 5 0 1 0 0 10 5 5 0 0 0 0-10m0 4v2','clock'=>'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18m0 4v5l3 2','phone'=>'M5 3h4l2 5-3 2c2 4 3 5 7 7l2-3 5 2v4c0 1-1 2-2 2C10 21 3 14 3 5c0-1 1-2 2-2z','folder'=>'M3 6h7l2 3h9v11H3z','users'=>'M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8M2 21v-2a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v2','check'=>'m5 12 4 4L19 6','activity'=>'M3 12h4l3-7 4 14 3-7h4','mail'=>'M3 5h18v14H3zM3 6l9 7 9-7','money'=>'M4 6h16v12H4zM8 12h.01m8 0h.01M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6','doc'=>'M5 3h10l4 4v14H5zM14 3v5h5M8 12h8m-8 4h8'];
    if(class_exists('SparkSprint_Portal_UI')&&in_array($name,['clock','phone','folder','users','check','mail','money','doc'],true))return SparkSprint_Portal_UI::icon($name,20);
    return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="'.($paths[$name]??$paths['doc']).'"/></svg>';
}
function ssrd_visual_icon_for($label): string {
    $label=strtolower($label);
    foreach(['overdue'=>'clock','follow-up'=>'clock','due'=>'clock','minutes'=>'clock','duration'=>'clock','call'=>'phone','log'=>'activity','customer'=>'users','business'=>'users','assignment'=>'target','lead'=>'target','won'=>'check','service'=>'folder','project'=>'folder','budget'=>'money','status'=>'check'] as $word=>$icon)if(strpos($label,$word)!==false)return $icon;
    return 'doc';
}
function ssrd_visual_metric_head($label,$icon=''): string {
    return '<div class="ssrd-visual-head"><span class="ssrd-kpi-symbol">'.ssrd_visual_icon($icon!==''?$icon:ssrd_visual_icon_for($label)).'</span><h3>'.esc_html($label).'</h3></div>';
}
function ssrd_visual_ratio($value,$total,$label): string {
    if(!is_int($value)||!is_int($total)||$total<=0||$value<0||$value>$total)return '';
    $pct=(int)round(100*$value/$total);
    return '<div class="ssrd-ratio"><progress max="'.$total.'" value="'.$value.'" aria-label="'.esc_html($label.' '.$value.' of '.$total).'"></progress><span>'.esc_html($pct.'%').'</span></div>';
}
