<?php
/** Self-contained HTML5 report: the browser prints this exact document to PDF. */
defined('ABSPATH') || exit;
final class SparkSprint_Report_HTML {
    const PRINT_SCRIPT='document.getElementById("ss-print").addEventListener("click",function(){window.print()});';
    private static function e($v){return htmlspecialchars(is_scalar($v)?(string)$v:'',ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    private static function number($v){return is_numeric($v)?number_format((float)$v,0,'.',','):'Not measured';}
    private static function cell($v){return $v===null||$v===''?'&ndash;':self::e($v);}
    private static function status($v){
        $class=array('Passed'=>'pass','Warning'=>'warn','Failed'=>'fail','Not Connected'=>'unknown')[$v]??'unknown';
        return '<span class="badge '.$class.'">'.self::e($v).'</span>';
    }
    private static function link($v){
        if(!is_string($v)||!preg_match('~^https?://[^\s]+$~iD',$v)||strlen($v)>2048)return '';
        return '<a class="reference" href="'.self::e($v).'" target="_blank" rel="noopener noreferrer">Reference / help ↗</a>';
    }
    private static function table($title,$headers,$rows,$classes=array()){
        $out='<h3>'.self::e($title).'</h3><div class="table-wrap"><table><thead><tr>';
        foreach($headers as $i=>$head)$out.='<th scope="col"'.(isset($classes[$i])?' class="'.self::e($classes[$i]).'"':'').'>'.self::e($head).'</th>';
        $out.='</tr></thead><tbody>';
        foreach($rows as $row){$out.='<tr>';foreach($headers as $i=>$head)$out.='<td>'.self::cell($row[$i]??null).'</td>';$out.='</tr>';}
        if(!$rows)$out.='<tr><td colspan="'.count($headers).'">No measured records.</td></tr>';
        return $out.'</tbody></table></div>';
    }
    private static function page_table($table){
        $header=$table[0]??array();$rows=array_slice($table,1);$ix=array_flip($header);
        if(!isset($ix['Page'],$ix['HTML fetch ms'],$ix['Metadata checklist passed']))return self::generic($table);
        $v=static function($r,$k)use($ix){return isset($ix[$k])?($r[$ix[$k]]??null):null;};
        $metrics=array();$resources=array();$findings=array();
        foreach($rows as $r){
            $page=$v($r,'Page');$passed=$v($r,'Metadata checklist passed');$total=$v($r,'Metadata checklist total');
            $metrics[]=array($page,$v($r,'HTTP'),$v($r,'HTML fetch ms'),$v($r,'HTML bytes'),$total!==null&&$total!==''?$passed.'/'.$total:null,$v($r,'Noindex'));
            $resources[]=array($page,$v($r,'External scripts'),$v($r,'Inline scripts'),$v($r,'Stylesheets'),$v($r,'Images'),$v($r,'Lazy images'),$v($r,'Images missing dimensions'),$v($r,'Missing alt'),$v($r,'Blank alt'));
            $findings[]=array($page,$v($r,'URL'),$v($r,'Tag IDs'),$v($r,'Findings'));
        }
        return self::table('Page measurements',array('Page','HTTP','Fetch (ms)','HTML bytes','Metadata','Noindex'),$metrics,array(0=>'wide-first'))
            .self::table('Resource and accessibility indicators',array('Page','Scripts','Inline JS','CSS','Images','Lazy','No size','No alt','Blank alt'),$resources,array(0=>'wide-first'))
            .self::table('Page findings and tracking markers',array('Page','URL','Tag IDs','Findings'),$findings,array(0=>'page-name',1=>'url-col',2=>'tag-col',3=>'evidence-col'));
    }
    private static function generic($table){
        $header=$table[0]??array();$rows=array_slice($table,1);
        if(!$header)return '<p class="empty">No measured records.</p>';
        if(count($header)<=6)return self::table('Measured records',$header,$rows);
        $out='<div class="detail-grid">';
        foreach($rows as $r){$out.='<article class="record"><h3>'.self::cell($r[0]??null).'</h3><dl>';foreach($header as $i=>$k)if($i>0){$out.='<div><dt>'.self::e($k).'</dt><dd>'.self::cell($r[$i]??null).'</dd></div>';}$out.='</dl></article>';}
        return $out.($rows?'':'<p class="empty">No measured records.</p>').'</div>';
    }
    private static function operational($table){
        $out='<div class="table-wrap"><table class="operational"><thead><tr><th scope="col">Check</th><th scope="col">Status</th><th scope="col">Evidence</th><th scope="col">Next action</th></tr></thead><tbody>';
        foreach(array_slice($table,1) as $r)$out.='<tr><td class="check">'.self::cell($r[1]??null).'</td><td>'.self::status($r[2]??'Not Connected').'</td><td>'.self::cell($r[3]??null).'</td><td>'.self::cell($r[4]??null).self::link($r[5]??'').'</td></tr>';
        if(count($table)<2)$out.='<tr><td colspan="4">No measured records.</td></tr>';
        return $out.'</tbody></table></div>';
    }
    /** Pure presentation of recorded evidence. No additional scans or inferred provider metrics. */
    private static function chart_card($label,$value,$note=''){
        return '<div class="ssv-kpi"><span>'.self::e($label).'</span><strong>'.self::e($value).'</strong><small>'.self::e($note).'</small></div>';
    }
    private static function bars($items,$label){
        $max=0;foreach($items as $item)$max=max($max,(float)$item[1]);
        $out='<figure class="ssv-chart"><figcaption>'.self::e($label).'</figcaption>';
        if(!$items)$out.='<p>No measured values.</p>';
        foreach($items as $item){$v=max(0,(float)$item[1]);$w=$max>0?100*$v/$max:0;
            $out.='<div class="ssv-row"><span>'.self::e($item[0]).'</span><div class="ssv-track"><i style="width:'.round($w,2).'%"></i></div><b>'.self::number($v).'</b></div>';}
        return $out.'</figure>';
    }
    private static function meter($label,$value,$max,$unit,$note){
        $pct=$max>0&&is_numeric($value)?max(0,min(100,100*$value/$max)):0;
        return '<figure class="ssv-meter"><figcaption>'.self::e($label).'</figcaption><svg viewBox="0 0 200 116" role="img" aria-label="'.self::e($label.': '.(is_numeric($value)?self::number($value).' '.$unit:'Not measured')).'"><path d="M20 100 A80 80 0 0 1 180 100" pathLength="100" fill="none" stroke="#e2e8f0" stroke-width="15"/><path d="M20 100 A80 80 0 0 1 180 100" pathLength="100" fill="none" stroke="#4632da" stroke-width="15" stroke-dasharray="'.round($pct,2).' 100"/><text x="100" y="88" text-anchor="middle" font-size="24" font-weight="700" fill="#243350">'.self::e(is_numeric($value)?self::number($value).' '.$unit:'N/A').'</text></svg><small>'.self::e($note).'</small></figure>';
    }
    public static function visual($name,$table){
        $rows=array_slice($table,1);$h=$table[0]??array();$ix=array_flip($h);$out='<div class="ssv-visual" aria-label="'.self::e($name.' visual evidence').'">';
        if(($h[0]??'')==='Category'){
            $counts=array('Passed'=>0,'Warning'=>0,'Failed'=>0,'Not Connected'=>0);
            foreach($rows as $r)if(isset($counts[$r[2]??'']))$counts[$r[2]]++;
            $total=array_sum($counts);$out.='<div class="ssv-kpis">';
            foreach($counts as $label=>$n)$out.=self::chart_card($label,$n,$total?round(100*$n/$total).'% of recorded checks':'No records');
            $out.='</div><div class="ssv-stacked" role="img" aria-label="Status distribution">';
            $colors=array('#00856c','#dc9314','#be3c48','#8291a6');$i=0;
            foreach($counts as $n){$color=$colors[$i++];if($total&&$n)$out.='<i style="flex:'.$n.';background:'.$color.'"></i>';}
            $out.='</div><small>Recorded status distribution; not a compliance or performance score.</small>';
        }elseif($name==='Page SEO and performance'){
            $passed=0;$total=0;$speeds=array();$ms=array();
            foreach($rows as $r){if(is_numeric($r[$ix['Metadata checklist total']??-1]??null)){$total+=(int)$r[$ix['Metadata checklist total']];$passed+=(int)($r[$ix['Metadata checklist passed']??-1]??0);}
                $v=$r[$ix['HTML fetch ms']??-1]??null;if((string)($r[$ix['HTTP']??-1]??'')==='200'&&is_numeric($v)&&$v>=0){$speeds[]=array($r[0]??'Page',(float)$v);$ms[]=(float)$v;}}
            sort($ms);$n=count($ms);$median=$n?($ms[(int)floor(($n-1)/2)]+$ms[(int)floor($n/2)])/2:null;$max=$n?max($ms):0;
            usort($speeds,static function($a,$b){return $b[1]<=>$a[1];});
            $out.='<div class="ssv-meters">'.self::meter('Metadata checklist',$total?100*$passed/$total:null,100,'%', $passed.'/'.$total.' measured checks').self::meter('Median HTML fetch',$median,$max,'ms','Scale: 0 to slowest measured fetch (not Lighthouse)').'</div>'.self::bars(array_slice($speeds,0,8),'Slowest measured pages · milliseconds');
        }elseif($name==='AI crawler policies'){
            $allowed=0;$blocked=0;$measured=0;foreach($rows as $r)if(is_numeric($r[2]??null)&&is_numeric($r[3]??null)){$allowed+=(int)$r[2];$blocked+=(int)$r[3];$measured++;}
            $out.='<div class="ssv-kpis">'.self::chart_card('Crawler policies measured',$measured).self::chart_card('Allowed path decisions',$measured?$allowed:'N/A').self::chart_card('Disallowed path decisions',$measured?$blocked:'N/A').'</div>'.self::bars($measured?array(array('Allowed',$allowed),array('Disallowed',$blocked)):array(),'Robots policy decisions · not actual crawls');
        }elseif($name==='Sitemap and robots'){
            $ok=0;$other=0;$unknown=0;$times=array();foreach($rows as $r){$status=$r[1]??null;if((string)$status==='200')$ok++;elseif(is_numeric($status))$other++;else $unknown++;if(is_numeric($r[2]??null))$times[]=array($r[0]??'Endpoint',max(0,(float)$r[2]));}
            $out.='<div class="ssv-kpis">'.self::chart_card('HTTP 200',$ok).self::chart_card('Other HTTP',$other).self::chart_card('Not measured',$unknown).'</div>'.self::bars($times,'Endpoint fetch time · milliseconds');
        }elseif($name==='Internal link evidence'){
            $matched=null;$unknown=null;$findings=0;foreach($rows as $r){if(($r[0]??'')==='Summary'&&preg_match('/^(\d+) linked destinations matched; (\d+) not checked/',(string)($r[3]??''),$m)){$matched=(int)$m[1];$unknown=(int)$m[2];}elseif(is_numeric($r[2]??null))$findings++;}
            $out.='<div class="ssv-kpis">'.self::chart_card('Matched destinations',$matched??'N/A').self::chart_card('Unchecked destinations',$unknown??'N/A').self::chart_card('Reported findings',$findings,'Up to 500 shown').'</div>';
            if($matched!==null&&$unknown!==null)$out.=self::bars(array(array('Matched',$matched),array('Unchecked',$unknown)),'Link evidence coverage');
        }elseif($name==='Search crawler activity'){
            $confirmed=0;foreach($rows as $r)if(is_string($r[1]??null)&&preg_match('/^\d{4}-\d{2}-\d{2}/',$r[1]))$confirmed++;
            $out.='<div class="ssv-kpis">'.self::chart_card('Listed providers',count($rows)).self::chart_card('Confirmed crawl dates',$confirmed).self::chart_card('No confirmed crawl date',count($rows)-$confirmed).'</div>'.self::bars(array(array('Confirmed',$confirmed),array('Not confirmed',count($rows)-$confirmed)),'Available crawl-date evidence');
        }else{$out.=self::chart_card('Recorded rows',count($rows));}
        if(!$rows)$out.='<p>No measured records yet.</p>';
        return $out.'</div>';
    }
    public static function visual_css(){
        return '.ssv-visual{padding:14px;margin:10px 0 16px;border:1px solid #dce3ee;border-radius:12px;background:#f8f9fd;color:#243350;break-inside:avoid-page}.ssv-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:8px}.ssv-kpi{padding:10px;background:white;border:1px solid #dce3ee;border-radius:8px;min-width:0}.ssv-kpi span,.ssv-kpi small,.ssv-visual>small,.ssv-meter small{display:block;font-size:11px;color:#526177}.ssv-kpi strong{display:block;font-size:25px;line-height:1.25;overflow-wrap:anywhere}.ssv-stacked{display:flex;height:13px;border-radius:8px;overflow:hidden;background:#e2e8f0;margin:12px 0 6px}.ssv-chart,.ssv-meter{margin:12px 0 0}.ssv-chart figcaption,.ssv-meter figcaption{font-weight:700;font-size:13px;margin-bottom:8px}.ssv-row{display:grid;grid-template-columns:minmax(75px,35%) 1fr auto;gap:8px;align-items:center;margin:5px 0;font-size:11px}.ssv-track{height:12px;border-radius:5px;background:#e2e8f0;overflow:hidden}.ssv-track i{display:block;height:100%;background:#4632da;border-radius:5px}.ssv-meters{display:grid;grid-template-columns:1fr 1fr;gap:12px}.ssv-meter{text-align:center;background:white;border:1px solid #dce3ee;border-radius:10px;padding:10px}.ssv-meter svg{width:100%;max-width:180px;height:auto;display:block;margin:auto}.ssv-overview{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}.ssv-panel{min-width:0;border:1px solid #dce3ee;border-radius:12px;padding:12px;background:white}.ssv-panel h3{margin:0}.ssv-panel .ssv-visual{margin-bottom:0}@media(max-width:700px){.ssv-overview{grid-template-columns:1fr}.ssv-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}}@media print{.ssv-visual{padding:9px}.ssv-kpi strong{font-size:19px}.ssv-kpi span,.ssv-kpi small,.ssv-visual>small,.ssv-meter small{font-size:9px}.ssv-meter svg{max-width:140px}.ssv-row{font-size:9px}.ssv-kpis{grid-template-columns:repeat(4,minmax(0,1fr))}}';
    }
    static function render($report,$section='All sections'){
        $m=(array)($report['summary']??array());$all=$section==='All sections';
        $tables=(array)($report['tables']??array());if(!$all)$tables=isset($tables[$section])?array($section=>$tables[$section]):array();
        $counts=array('Passed'=>0,'Warning'=>0,'Failed'=>0,'Not Connected'=>0);
        foreach($tables as $t)if(($t[0][0]??'')==='Category')foreach(array_slice($t,1) as $r)if(isset($counts[$r[2]??'']))$counts[$r[2]]++;
        $total=array_sum($counts);$score=isset($m['score'])?max(0,min(100,(int)$m['score'])):null;
        $scope=(int)($m['checked']??0).'/'.(int)($m['selected']??0);
        $css=<<<'CSS'
:root{color-scheme:light;--ink:#152238;--muted:#526177;--navy:#243350;--purple:#4632da;--sky:#06b8db;--line:#dce3ee;--pale:#f4f6fb}
*{box-sizing:border-box}html{background:#e9edf4}body{margin:0;color:var(--ink);font:14px/1.52 Arial,Helvetica,sans-serif}a{color:#3c32b6;text-decoration:underline}button{font:inherit}
.toolbar{position:sticky;top:0;z-index:2;display:flex;gap:12px;align-items:center;justify-content:center;padding:12px;background:#fff;border-bottom:1px solid var(--line);box-shadow:0 2px 12px #17203312}.toolbar button{border:0;border-radius:8px;background:var(--purple);color:#fff;padding:10px 20px;font-weight:700;cursor:pointer}.toolbar span{color:var(--muted)}
.report{width:min(1050px,100%);margin:24px auto;background:#fff;padding:32px 40px;border-radius:14px;box-shadow:0 8px 35px #17203312}.hero{overflow:hidden;border-radius:14px;padding:30px 32px;background:linear-gradient(130deg,#4632da,#245cb9 68%,#078eae);color:#fff}.brand{display:flex;align-items:center;gap:10px;font-size:18px;font-weight:800;letter-spacing:.2px}.logo-mark{width:32px;height:32px;border-radius:8px;background:#fff;color:#4632da;display:inline-flex;align-items:center;justify-content:center;font-size:21px;font-weight:900}.brand-logo{display:block;width:105px;height:57px;object-fit:contain;padding:3px 8px;background:#fff;border-radius:9px}.eyebrow{font-size:11px;letter-spacing:1.75px;text-transform:uppercase;font-weight:700;color:#d7f3ff;margin:26px 0 4px}h1{font-size:36px;letter-spacing:-1px;line-height:1.08;margin:0 0 14px}.hero p{margin:0;max-width:640px;font-size:14px;line-height:1.45}.hero-meta{font-size:11px;margin-top:20px;padding-top:12px;border-top:1px solid #ffffff66;display:flex;flex-wrap:wrap;gap:12px 22px}.hero-meta b{display:block}
.metrics{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin:22px 0 14px}.metric{border:1px solid var(--line);border-top:3px solid var(--purple);padding:12px;border-radius:9px;background:#fff}.metric b{display:block;font-size:24px;letter-spacing:-.6px;color:#273857;overflow-wrap:anywhere}.metric span{display:block;font-size:11px;color:var(--muted)}.metric small{font-size:10px;color:var(--muted)}
.gauge{height:7px;background:#e3e8f3;border-radius:8px;overflow:hidden;margin-top:7px}.gauge i{display:block;height:100%;background:#31a680}
.summary{border:1px solid var(--line);border-radius:12px;padding:16px;margin:16px 0;background:var(--pale)}.summary h2{margin:0 0 9px;font-size:20px}.status-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px}.status-card{border:1px solid var(--line);border-radius:8px;background:#fff;padding:10px 12px}.status-card b{display:block;font-size:22px;line-height:1.1;color:#263653}.status-card span{font-size:11px;font-weight:700}.bar{height:13px;margin:12px 0;display:flex;border-radius:6px;overflow:hidden;background:#dfe5ef}.bar span{height:100%}.bar .pass{background:#00856c}.bar .warn{background:#dc9314}.bar .fail{background:#be3c48}.bar .unknown{background:#8291a6}
.note{margin:14px 0 0;padding:11px 13px;border-left:4px solid #9887e8;color:#36455d;background:#f5f3fc;font-size:11.5px}.section{margin-top:28px;border-top:3px solid var(--purple);padding-top:12px}.section-header{display:flex;justify-content:space-between;gap:12px;align-items:baseline;margin-bottom:10px}.section-header h2{font-size:22px;margin:0;letter-spacing:-.35px}.section-header span{font-size:10px;color:var(--muted);white-space:nowrap}.section h3{font-size:13px;color:#3c4d66;margin:16px 0 6px}.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;table-layout:fixed;font-size:11px;line-height:1.4;overflow-wrap:anywhere}th{background:#263653;color:white;font-size:10px;letter-spacing:.15px;text-align:left;vertical-align:top;padding:8px 7px}td{vertical-align:top;padding:7px;border-bottom:1px solid var(--line)}tbody tr:nth-child(even){background:#f8f9fc}td:first-child{font-weight:600}.wide-first{width:27%}.page-name{width:16%}.url-col{width:25%}.tag-col{width:20%}.evidence-col{width:39%}.operational th:nth-child(1){width:22%}.operational th:nth-child(2){width:14%}.operational th:nth-child(3){width:34%}.operational th:nth-child(4){width:30%}.check{font-weight:700}.badge{display:inline-block;padding:3px 6px;border-radius:5px;line-height:1.15;font-size:9px;font-weight:700;white-space:normal;border:1px solid transparent}.badge.pass{color:#006b54;background:#dff5eb;border-color:#b7e4d6}.badge.warn{color:#805000;background:#fff1cd;border-color:#ffdf92}.badge.fail{color:#a52638;background:#fee6e8;border-color:#f3b5bc}.badge.unknown{color:#47566e;background:#e7ebf2;border-color:#cdd6e5}.reference{display:block;margin-top:5px;font-weight:700;font-size:9px}.detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px}.record{border:1px solid var(--line);border-radius:8px;padding:10px;background:#fff}.record h3{margin:0 0 8px;color:#263653}.record dl{margin:0;display:grid;grid-template-columns:repeat(2,1fr);gap:8px}.record dt{font-size:9px;font-weight:700;color:#526177}.record dd{margin:0;font-size:11px;overflow-wrap:anywhere}.empty{color:var(--muted)}.endnote{margin-top:24px;border-top:1px solid var(--line);padding:12px 0;color:var(--muted);font-size:10px}
@media(max-width:700px){.report{margin:0;padding:18px;box-shadow:none;border-radius:0}.hero{padding:20px}.metrics,.status-grid{grid-template-columns:repeat(2,1fr)}h1{font-size:30px}.detail-grid{grid-template-columns:1fr}.toolbar{position:static;flex-wrap:wrap}.table-wrap table{min-width:620px}}
@page{size:A4;margin:13mm 12mm 15mm;@bottom-left{content:"SparkSprint Media  |  Website audit";font-size:9pt;color:#526177}@bottom-right{content:"Page " counter(page) " of " counter(pages);font-size:9pt;color:#526177}}
@media print{html,body{background:white}body{font-size:11px;-webkit-print-color-adjust:exact;print-color-adjust:exact}.toolbar{display:none!important}.report{width:auto;margin:0;padding:0;border-radius:0;box-shadow:none}.hero{padding:22px;border-radius:10px}.hero h1{font-size:31px}.hero p{font-size:12px}.eyebrow{margin-top:17px}.metrics{margin:16px 0 10px;gap:7px}.metric{padding:9px}.metric b{font-size:20px}.metric span{font-size:10px}.summary{padding:12px;margin:12px 0}.status-card{padding:7px 9px}.section{margin-top:20px;break-inside:auto}.section-header,.section h3{break-after:avoid-page}.hero,.metrics,.summary,.note,.record{break-inside:avoid-page}.table-wrap{overflow:visible}table{font-size:9px;line-height:1.35;min-width:0!important}th{font-size:8.5px;padding:6px}td{padding:5px}thead{display:table-header-group}tr{break-inside:avoid-page}.badge{font-size:8px;padding:2px 4px}.reference{font-size:8px}.detail-grid{display:block}.record{display:inline-block;vertical-align:top;width:48.5%;margin:0 .8% 8px 0}.record dd{font-size:9px}.note,.endnote{font-size:10px}.section-header h2{font-size:19px}}
CSS;
        $out='<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>SparkSprint Website Audit | '.self::e($section).'</title><style>'.$css.self::visual_css().'</style></head><body><nav class="toolbar" aria-label="Report export"><button id="ss-print" type="button">Print / Save as PDF</button><span>Choose Save as PDF in your browser. A4 print layout.</span></nav><main class="report">';
        $logo=__DIR__.'/../assets/report-logo.png';$mark=is_readable($logo)?'<img class="brand-logo" alt="SparkSprint Media logo" src="data:image/png;base64,'.base64_encode((string)file_get_contents($logo)).'">':'<span class="logo-mark" aria-hidden="true">S</span>';
        $out.='<header class="hero"><div class="brand">'.$mark.' SparkSprint Media</div><div class="eyebrow">Website audit &amp; operational readiness</div><h1>'.self::e($all?'Website health report':$section).'</h1><p>Evidence-based review of public website content, technical SEO, WordPress configuration, marketing readiness and connected service status.</p><div class="hero-meta"><div><b>Report captured (UTC)</b>'.self::e($report['saved']??'Unknown').'</div><div><b>Page audit (UTC)</b>'.self::e($m['updated']??'Not measured').'</div><div><b>Report source</b>'.self::e($report['reason']??'Current evidence').'</div></div></header>';
        $out.='<section class="metrics" aria-label="Executive metrics"><article class="metric"><span>SEO metadata checklist</span><b>'.($score===null?'Not measured':$score.'/100').'</b><small>'.(int)($m['checks_passed']??0).'/'.(int)($m['checks_total']??0).' measured fields</small>';
        if($score!==null)$out.='<div class="gauge" role="img" aria-label="'.(int)$score.' percent"><i style="width:'.(int)$score.'%"></i></div>';
        $out.='</article><article class="metric"><span>Page coverage</span><b>'.self::e($scope).'</b><small>'.(int)($m['excluded']??0).' excluded routes</small></article><article class="metric"><span>HTTP 200</span><b>'.(int)($m['http_ok']??0).'</b><small>'.(int)($m['http_failed']??0).' failed/non-200</small></article><article class="metric"><span>Median HTML fetch</span><b>'.self::number($m['median_ms']??null).(isset($m['median_ms'])?' ms':'').'</b><small>Server HTTP, not Lighthouse</small></article></section>';
        $out.='<section class="summary"><h2>Operational evidence</h2><div class="status-grid">';
        foreach($counts as $key=>$n)$out.='<article class="status-card"><b>'.$n.'</b>'.self::status($key).'</article>';
        $out.='</div>';if($total){$out.='<div class="bar" role="img" aria-label="Operational status distribution">';$styles=array('Passed'=>'pass','Warning'=>'warn','Failed'=>'fail','Not Connected'=>'unknown');foreach($counts as $key=>$n)if($n)$out.='<span class="'.$styles[$key].'" style="width:'.round(100*$n/$total,3).'%"></span>';$out.='</div>';}
        $out.='<p class="note"><b>Scope status:</b> '.((int)($m['checked']??0)<(int)($m['selected']??0)?'Partial':'Selected pages complete').'. Sitemap checked: '.self::e($m['sitemap_checked']??'Not measured').'. The SEO checklist is not Lighthouse, search ranking, indexing or security certification. Not Connected includes unavailable or unverified evidence; it is not a failed test.</p></section>';
        $idx=0;foreach($tables as $name=>$table){$idx++;$out.='<section class="section"><header class="section-header"><h2>'.self::e(sprintf('%02d',$idx).' · '.$name).'</h2><span>'.max(0,count($table)-1).' records</span></header>';$out.=self::visual($name,$table);if(($table[0][0]??'')==='Category')$out.=self::operational($table);elseif($name==='Page SEO and performance')$out.=self::page_table($table);else $out.=self::generic($table);$out.='</section>';}
        $out.='<footer class="endnote">SparkSprint Media · Website Manager · Private administration report. Measurements and attestations reflect the captured evidence only. No claim of guaranteed search ranking, legal compliance, or conversion performance.</footer></main><script>'.self::PRINT_SCRIPT.'</script></body></html>';
        return $out;
    }
}
