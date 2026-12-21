<?php
defined('ABSPATH')||exit;
$home='https://example.invalid/';
$html='<html lang="en"><head><title>Example</title><meta name="description" content="Test"><meta name="viewport" content="width=device-width"><link rel="canonical" href="https://example.invalid/"><meta property="og:title" content="Test"><meta property="og:description" content="Test"><meta property="og:image" content="https://example.invalid/cover.jpg"><script type="application/ld+json">{"@type":"WebPage"}</script></head><body><h1>Test</h1><img alt=""><script>G-TESTABC123</script></body></html>';
$a=SparkSprint_Website_Manager::analyze($html,'G-TESTABC123',$home);
$b=$a['rendered_benchmarks']??null;
if(!is_array($b)||$b['approx_words']!==1||$b['title_chars']!==7||$b['description_chars']!==4)throw new RuntimeException('Initial HTML advisory counts incorrect');
$builder=SparkSprint_Website_Manager::analyze('<html><body><nav>Excluded words</nav><main><h1>Useful service</h1><h2>Next step</h2><p>Request help.</p><script>not a word</script></main><footer>Excluded words</footer></body></html>','',$home);
if(($builder['rendered_benchmarks']['approx_words']??null)!==6||$builder['rendered_benchmarks']['h2']!==1||$builder['rendered_benchmarks']['source']!=='Main landmark initial HTML')throw new RuntimeException('Main landmark advisory wrong');

$review=SparkSprint_Website_Manager::analyze('<html><body><main><p>Lorem ipsum sample</p><p>[Insert Province, e.g., Ontario]</p><script>Lorem ipsum</script></main><footer>Lorem ipsum</footer></body></html>','',$home);
if(($review['page_content_review']['placeholder_occurrences']??null)!==2||!in_array('2 possible template placeholder occurrences; review public content',$review['issues'],true))throw new RuntimeException('Public content placeholder review failed');
$service_dom=new DOMDocument();$service_dom->loadHTML('<html><body><main><section><h3>SEO</h3><a href="/seo/">Learn More</a></section><section><h3>Web Design</h3><a href="/seo/">Learn More</a></section></main></body></html>');
$service_review=SparkSprint_Operational_Audit::page_content(new DOMXPath($service_dom),'https://sparksprint.ca/','https://sparksprint.ca/services/',true);
if($service_review['service_cards_found']!==2||$service_review['service_cards_wrong']!==1)throw new RuntimeException('Service destination review failed');
if(SparkSprint_Operational_Audit::page_content(new DOMXPath($service_dom),'https://sparksprint.ca/','https://sparksprint.ca/services/',false)!==null)throw new RuntimeException('Truncated HTML must not claim a complete review');
$checks=array(class_exists('SparkSprint_Website_Manager'),SparkSprint_Website_Manager::safe_url($home,$home),!SparkSprint_Website_Manager::safe_url('https://other.invalid/',$home),!SparkSprint_Website_Manager::safe_url('https://example.invalid/?ss_portal=1',$home),!SparkSprint_Website_Manager::safe_url('https://example.invalid/my-account/',$home),!SparkSprint_Website_Manager::safe_url('https://example.invalid:8080/',$home),$a['h1']===1,$a['missing_alt']===0,$a['issues']===array('1 empty alt attributes; review decorative vs informative images'),$a['score']===array('passed'=>8,'total'=>8),$a['blank_alt']===1,$a['performance']['images']===1,$a['performance']['images_missing_dimensions']===1,SparkSprint_Website_Manager::analyze($html,'G-TESTABC123',$home,'noindex')['score']===null,$a['ids']===array('G-TESTABC123'),SparkSprint_Website_Manager::analyze($html,'G-OTHER1234',$home,'noindex')['noindex']===true,SparkSprint_Website_Manager::xml_info('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://example.invalid/</loc></url></urlset>')['entries']===1,SparkSprint_Website_Manager::xml_info('<!DOCTYPE x><urlset/>')['type']==='invalid/unavailable');
foreach($checks as $i=>$ok)if(!$ok)throw new RuntimeException('Website Manager assertion '.($i+1).' failed');
ob_start();SparkSprint_Website_Manager::screen();$html=ob_get_clean();if(strpos($html,'Page audit')===false||strpos($html,'Sitemap and robots.txt')===false||strpos($html,'Metadata checklist')===false)throw new RuntimeException('Website Manager dashboard failed');
echo count($checks)." website manager assertions passed.\n";
// The actual dashboard must expose the expanded AI evidence and stable cross-plugin anchor.
foreach(array('id="ss-ai-search-visibility"','AI search visibility','Claude-User','Perplexity-User','Google-Extended','Brave Search','Not connected','not verified visits') as $label)
    if(strpos($html,$label)===false)throw new RuntimeException('AI search visibility dashboard missing: '.$label);
if(SparkSprint_Website_Manager::public_page_url('https://example.invalid/dashboard/',$home)||SparkSprint_Website_Manager::public_page_url('https://example.invalid/service/%70rivate/',$home)||!SparkSprint_Website_Manager::safe_url('https://example.invalid/wp-content/uploads/2026/11/image.png',$home))throw new RuntimeException('Private routes must remain out of public audit');


ob_start();SparkSprint_Website_Manager::render_performance_report();$perf=ob_get_clean();if(strpos($perf,'Website performance report')===false||strpos($perf,'Optimization backlog')===false)throw new RuntimeException('Performance dashboard not rendered');

// Aggregate actual saved measurements, never approximate Lighthouse or TTFB.
$m=SparkSprint_Website_Manager::performance_summary(array());
if($m['score']!==null||$m['median_ms']!==null||$m['checked']!==0||$m['progress']!==null)throw new RuntimeException('Empty performance data must not invent values');
$fixture=array('queue'=>range(1,9),'total'=>9,'updated'=>'2026-11-28T09:00:00Z','checked'=>array(
    1=>array('title'=>'Example','url'=>home_url('/example/'),'status'=>200,'ms'=>100,'bytes'=>500,'seo'=>array('score'=>array('passed'=>8,'total'=>8),'performance'=>array('scripts'=>2,'stylesheets'=>1,'inline_scripts'=>0,'images'=>1,'lazy_images'=>0,'images_missing_dimensions'=>0)),'issues'=>array()),
    2=>array('title'=>'Partial','url'=>home_url('/partial/'),'status'=>200,'ms'=>300,'seo'=>array('score'=>array('passed'=>4,'total'=>8)),'issues'=>array('Missing meta description')),
    3=>array('title'=>'Gone','url'=>home_url('/gone/'),'status'=>404,'ms'=>80,'issues'=>array('HTTP 404 not found')),
    4=>array('status'=>301,'ms'=>20),5=>array('status'=>503,'ms'=>70),6=>array('status'=>403,'ms'=>50),
    7=>array('status'=>null,'ms'=>6000,'issues'=>array('Fetch unavailable')),
    8=>array('status'=>null,'ms'=>null,'url'=>'https://unrelated.invalid/','issues'=>array('Excluded route'))
));
$m=SparkSprint_Website_Manager::performance_summary($fixture);
$verified=array('checked'=>8,'score'=>75,'checks_passed'=>12,'checks_total'=>16,'eligible'=>2,'median_ms'=>200,'slowest_ms'=>300,'http_ok'=>2,'http_failed'=>5,'notfound'=>1,'redirects'=>1,'other4xx'=>1,'server5xx'=>1,'unavailable'=>1,'excluded'=>1,'progress'=>89);
foreach($verified as $k=>$v)if($m[$k]!==$v)throw new RuntimeException('Performance aggregate wrong: '.$k);
$export=SparkSprint_Website_Manager::export_rows($fixture);
if(count($export)!==9||$export[3][2]!==404||strpos($export[3][17],'404')===false||$export[8][1]!=='')throw new RuntimeException('Report must include errors and exclude untrusted URLs');
foreach(array('=1+2',' +SUM(1,2)','@test','-1',"\t=1") as $v)if(SparkSprint_Website_Manager::csv_cell($v)!=="'".$v)throw new RuntimeException('CSV formula treated as data');
if(SparkSprint_Website_Manager::csv_cell(5)!==5||SparkSprint_Website_Manager::csv_cell('A valid string')!=='A valid string')throw new RuntimeException('CSV altered safe values');
$old=get_option(SparkSprint_Website_Manager::OPTION,false);
try{
    update_option(SparkSprint_Website_Manager::OPTION,$fixture,false);
    ob_start();SparkSprint_Website_Manager::render_performance_report();$dashboard=ob_get_clean();
    foreach(array('75/100','200 ms','404 not found','HTTP failures and exclusions','Start &amp; run full audit','Download full HTML report','Download CSV','data-sswa-progress') as $label)
        if(strpos($dashboard,$label)===false)throw new RuntimeException('Performance dashboard missing: '.$label);
}finally{if($old===false)delete_option(SparkSprint_Website_Manager::OPTION);else update_option(SparkSprint_Website_Manager::OPTION,$old,false);}
echo "Actual performance aggregates, error distribution, export rows and dashboard controls verified.\n";

// Audit fixes must be explicit and only touch reviewed public metadata.
if (!class_exists('SparkSprint_Audit_Fixes')) throw new RuntimeException('Missing audit fix module');
if (SparkSprint_Audit_Fixes::image_candidate(0,array('status'=>404),0)!=='') throw new RuntimeException('HTTP failure cannot be repaired as SEO metadata');
if (SparkSprint_Audit_Fixes::image_candidate(0,array('status'=>200,'seo'=>array('noindex'=>true,'og_image'=>false)),0)!=='') throw new RuntimeException('Noindex cannot be repaired automatically');
if (SparkSprint_Audit_Fixes::apply(array(),0,0)!==array('changed'=>0,'skipped'=>0)) throw new RuntimeException('Empty audit must not write');
ob_start(); SparkSprint_Audit_Fixes::render(array()); $fix_html=ob_get_clean();
if (strpos($fix_html,'Fix All safe recommendations')===false || strpos($fix_html,'ss_website_fix')===false) throw new RuntimeException('Fix All action missing');
echo "Audit fix guard and controls verified.\n";

$oldHistory=get_option(SparkSprint_Report_History::OPTION,false);
try{
    delete_option(SparkSprint_Report_History::OPTION);
    for($hidx=0;$hidx<6;$hidx++)SparkSprint_Report_History::capture($fixture,'Synthetic report '.$hidx);
    $history=SparkSprint_Report_History::all();
    if(count($history)!==5||$history[0]['reason']!=='Synthetic report 5')throw new RuntimeException('Report retention failed');
    $saved=SparkSprint_Report_History::find($history[0]['id']);
    if(!$saved||$saved['summary']['score']!==75||!isset($saved['tables']['Tracking'],$saved['tables']['Page SEO and performance'],$saved['tables']['WordPress operational checks'],$saved['tables']['Homepage and lead readiness'],$saved['tables']['SEO tool benchmarks']))throw new RuntimeException('Report snapshot evidence missing');
    $benchmark=$saved['tables']['SEO tool benchmarks'];
    if(($benchmark[0]??null)!==array('Category','Check','Status','Evidence','Next action','Reference')||count($benchmark)<2)throw new RuntimeException('Benchmark evidence rows missing');
    foreach(array_slice($benchmark,1) as $row)if(!in_array($row[2]??'',array('Passed','Warning','Failed','Not Connected'),true))throw new RuntimeException('Invalid benchmark evidence status');
    $newEvidence=SparkSprint_Report_History::benchmark_rows(array('checked'=>array(array('status'=>200,'seo'=>$builder))));
    $coverage=array_values(array_filter($newEvidence,static function($r){return ($r[1]??'')==='Rendered-source coverage';}));
    if(count($coverage)!==1||$coverage[0][2]!=='Passed'||strpos($coverage[0][3],'1 / 1')===false)throw new RuntimeException('Initial HTML report coverage failed');

    if(SparkSprint_Report_History::find('invalid')!==null)throw new RuntimeException('Invalid report ID accepted');
    $reportHtml=SparkSprint_Report_HTML::render($saved,'All sections');
    if(strpos($reportHtml,'Homepage and lead readiness')===false||strpos($reportHtml,'WordPress operational checks')===false||strpos($reportHtml,'SEO tool benchmarks')===false||strpos($reportHtml,'Print / Save as PDF')===false||strpos($reportHtml,'<!doctype html>')!==0)throw new RuntimeException('HTML5 report invalid');
    ob_start();SparkSprint_Report_History::render($fixture);$ui=ob_get_clean();
    foreach(array('Saved audit reports','Export current full PDF','Export saved PDF','Refresh and save local evidence') as $label)if(strpos($ui,$label)===false)throw new RuntimeException('Missing report UI: '.$label);
}finally{if($oldHistory===false)delete_option(SparkSprint_Report_History::OPTION);else update_option(SparkSprint_Report_History::OPTION,$oldHistory,false);}
echo "Audit history retention, evidence and PDF controls verified.\n";

require __DIR__.'/hosting-privacy-evidence-runtime.php';

require __DIR__.'/accessibility-evidence-runtime.php';

require __DIR__.'/screenshot-runtime.php';
