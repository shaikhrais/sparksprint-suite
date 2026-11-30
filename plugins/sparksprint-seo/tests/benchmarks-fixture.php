<?php
/** Standalone measured-source and benchmark-report tests; external provider data remains unavailable. */
define('ABSPATH',__DIR__);
function add_action(...$args) {}
function wp_parse_url($url,$component=-1) {return parse_url($url,$component);}
require dirname(__DIR__).'/benchmarks.php';
$n=0;
$check=static function($ok,$label) use(&$n) {if(!$ok) throw new RuntimeException('Benchmark fixture: '.$label); ++$n;};
$check(SparkSprint_SEO_Benchmarks::phrase_mentions('SEO in Hamilton; hamilton','Hamilton')===2,'literal case-insensitive matches');
$check(SparkSprint_SEO_Benchmarks::phrase_mentions('digitalmarketing and digital marketing','digital marketing')===1,'phrase boundary exact');
$check(SparkSprint_SEO_Benchmarks::phrase_mentions('anything','')===null,'missing focus not zero');
$check(SparkSprint_SEO_Benchmarks::characters('Café')===4,'Unicode character count');
$check(SparkSprint_SEO_Benchmarks::words("one two entrepreneur's")===3,'simple lexical count');
$check(SparkSprint_SEO_Benchmarks::csv_cell('=formula')==="'=formula" && SparkSprint_SEO_Benchmarks::csv_cell('Normal')==='Normal','CSV text neutralization');
$check(SparkSprint_SEO_Benchmarks::analyze_source('','example.invalid')['status']==='not_measured','missing source is unavailable');
$check(SparkSprint_SEO_Benchmarks::analyze_source(str_repeat('x',SparkSprint_SEO_Benchmarks::MAX_SOURCE_BYTES+1),'example.invalid')['status']==='not_measured','bounded parse');
$check(SparkSprint_SEO_Benchmarks::analyze_source('[synthetic_dynamic]','example.invalid')['status']==='not_measured','dynamic source not treated as rendered');
$check(SparkSprint_SEO_Benchmarks::analyze_source('<!DOCTYPE html><p>Example</p>','example.invalid')['status']==='not_measured','unsupported declaration not parsed');
$raw='<h1>SEO in Hamilton</h1><h2>Services</h2><p>SEO in Hamilton is our topic. Another sentence.</p>'.
    '<img src="one.png"><img src="two.png" alt=""><img src="three.png" alt="Sample graphic">'.
    '<a href="/services">Service</a><a href="https://example.invalid/contact">Contact</a>'.
    '<a href="https://other.invalid/">External</a><a href="#anchor">Skip</a><a href="mailto:test@example.invalid">Mail</a>'.
    '<script>FAKE_SCRIPT_WORDS SEO in Hamilton</script>';
$source=SparkSprint_SEO_Benchmarks::analyze_source($raw,'example.invalid','SEO in Hamilton');
$check($source['status']==='measured','static source parsed in CI with XML extension');
$check($source['headings']['h1']===1 && $source['headings']['h2']===1,'stored heading inventory');
$check($source['images']===3 && $source['alt_missing']===1 && $source['alt_empty']===1 && $source['alt_nonempty']===1,'absent vs intentionally empty alt preserved separately');
$check($source['internal_links']===2 && $source['outbound_links']===1,'link inventory skips fragments and non-web schemes');
$check($source['focus_in_content']===2 && $source['focus_in_headings']===1,'script text excluded from focus measurement');
$row=array('title'=>'Local title','title_source'=>'Manual SparkSprint title','description'=>'Sample description','focus_phrase'=>'Hamilton',
    'focus_title_mentions'=>0,'focus_description_mentions'=>0,'focus_slug_mentions'=>1,'canonical_mode'=>'WordPress default (not rendered)',
    'social_image_available'=>false,'source'=>$source);
$row2=$row; $row2['title']=' local  TITLE '; $row2['source']=array('status'=>'not_measured','reason'=>'Builder');
$snapshot=array('scope'=>'page','captured_utc'=>'2026-11-28T00:00:00Z','rows'=>array($row,$row2),'capped'=>false,'blog_public'=>true,'competing_seo'=>false);
$report=SparkSprint_SEO_Benchmarks::rows_from_snapshot($snapshot);
$check($report[0]===array('Category','Check','Status','Evidence','Next action','Reference'),'stable report interface');
foreach($report as $columns) $check(count($columns)===6 && count(array_filter($columns,'is_scalar'))===6,'six scalar cells per row');
$indexed=array();
foreach(array_slice($report,1) as $columns) $indexed[$columns[1]]=$columns;
$check($indexed['Repeated saved title'][2]==='Warning' && strpos($indexed['Repeated saved title'][3],'1 exact normalized duplicate groups')!==false,'duplicates counted within measured sample');
$check($indexed['Source analysis coverage'][2]==='Warning' && strpos($indexed['Source analysis coverage'][3],'1 / 2')!==false,'unmeasured builder not counted');
$check($indexed['Image alt attributes'][2]==='Warning','missing alt indicator');
foreach(array('Lighthouse Performance (mobile/desktop)','LCP (CrUX 75th percentile)','INP (CrUX 75th percentile)','CLS (CrUX 75th percentile)','Search Console Clicks','Search Console Indexing','Google Ads Quality Score') as $name)
    $check($indexed[$name][2]==='Not Connected','external metric remains unavailable: '.$name);
$check(strpos($indexed['LCP (CrUX 75th percentile)'][3],'2500 ms')!==false && strpos($indexed['CLS (CrUX 75th percentile)'][3],'0.10')!==false,'official reference thresholds, not measured values');
echo "SEO benchmarks: $n pure fixture assertions passed.\n";
