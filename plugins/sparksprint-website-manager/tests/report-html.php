<?php
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(2);
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/includes/report-html.php';
function ck($v,$label){if(!$v)throw new RuntimeException($label);}
$r=array('saved'=>'2026-11-28T19:00:00Z','reason'=>'Synthetic <script>escape me</script>','summary'=>array('score'=>100,'checks_passed'=>8,'checks_total'=>8,'checked'=>2,'selected'=>3,'http_ok'=>1,'median_ms'=>1540),'tables'=>array('WordPress operational checks'=>array(array('Category','Check','Status','Evidence','Next action','Help URL'),array('WordPress operational checks','Cache','Warning','<img src=x onerror=alert(1)>','Review','javascript:alert(1)')),'Sitemap and robots'=>array(array('Endpoint','HTTP'),array('wp-sitemap.xml',200))));
$html=SparkSprint_Report_HTML::render($r);
ck(strpos($html,'<!doctype html>')===0&&strpos($html,'Print / Save as PDF')!==false,'Semantic HTML5 report and print control');
ck(strpos($html,'100/100')!==false&&strpos($html,'1,540 ms')!==false&&strpos($html,'2/3')!==false,'Actual snapshot metrics');
ck(strpos($html,'<img src=x')===false&&strpos($html,'&lt;img src=x')!==false&&strpos($html,'href="javascript:')===false&&strpos($html,'<script>escape me')===false,'Untrusted report evidence safely escaped');
ck(strpos($html,'@page{size:A4')!==false&&strpos($html,'table-header-group')!==false&&strpos($html,'class="badge warn"')!==false,'Print layout and status styling');
$part=SparkSprint_Report_HTML::render($r,'Sitemap and robots');
ck(strpos($part,'WordPress operational checks')===false&&strpos($part,'wp-sitemap.xml')!==false,'Saved section isolated');
echo "Professional HTML5 report escaping, status and section fixtures passed.\n";

$sections=array('Page SEO and performance','Sitemap and robots','AI crawler policies','Internal link evidence','Search crawler activity','Security & recovery','Primary setup','WordPress operational checks','Homepage and lead readiness','Tracking','Social media connections','Leads received & sources','Traffic & analytics','Organic traffic & search','Vendor features','Plugin inventory','SEO tool benchmarks');
foreach($sections as $name){$r['tables'][$name]=$r['tables'][$name]??array(array('Category','Check','Status','Evidence','Next action'),array($name,'Unknown','Not Connected','No evidence','Connect'));}
$r['tables']['Page SEO and performance']=array(array('Page','HTTP','HTML fetch ms','Metadata checklist passed','Metadata checklist total'),array('Home',200,1088,8,8),array('About',200,1210,6,8),array('Excluded','','','',''));
$html=SparkSprint_Report_HTML::render($r);
ck(substr_count($html,'class="ssv-visual"')===17,'All seventeen report sections have visual widgets');
ck(strpos($html,'Slowest measured pages')!==false&&strpos($html,'1,149 ms')!==false,'Real median meter and page chart');
ck(strpos($html,'88 %')!==false,'Metadata meter weighted by checklist fields');
ck(strpos(SparkSprint_Report_HTML::visual('AI crawler policies',array(array('Crawler','Purpose','Public paths allowed','Public paths disallowed'),array('Not checked','','',''))),'N/A')!==false,'Unknown crawler metrics not fabricated');
echo "All seventeen section visual fixtures passed.\n";
