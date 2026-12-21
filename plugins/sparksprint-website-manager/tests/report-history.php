<?php
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(2);
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/includes/report-history.php';
function ck($v,$label){if(!$v)throw new RuntimeException($label);}
$r=array('saved'=>'2026-11-28T19:00:00Z','reason'=>'Synthetic','summary'=>array('score'=>100,'checks_passed'=>8,'checks_total'=>8),'tables'=>array('Page SEO and performance'=>array(array('Title','Finding'),array('Test (page)','OK')),'Tracking'=>array(array('Status'),array('Not connected'))));
$full=SparkSprint_Report_History::lines($r,'All sections');
$part=SparkSprint_Report_History::lines($r,'Tracking');
ck(in_array('=== Tracking ===',$full,true)&&in_array('=== Page SEO and performance ===',$full,true),'all sections');
ck(in_array('=== Tracking ===',$part,true)&&!in_array('=== Page SEO and performance ===',$part,true),'section scope');
$pdf=SparkSprint_Report_History::pdf(array_merge($full,array_fill(0,70,'ABC (def) \\ text')));
ck(substr($pdf,0,8)==='%PDF-1.4'&&substr($pdf,-6)==="%%EOF\n",'PDF signature');
ck(strpos($pdf,'ABC \\(def\\) \\\\ text')!==false,'PDF literal escaping');
ck(preg_match('/startxref\n(\d+)\n%%EOF/',$pdf,$m)&&substr($pdf,(int)$m[1],4)==='xref','xref location');
ck(preg_match('/\/Type \/Pages \/Count ([2-9][0-9]*) /',$pdf),'multi-page output');
echo "Report section isolation, literal escaping, multi-page PDF and xref checks passed.\n";
