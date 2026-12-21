<?php
if(PHP_SAPI!=='cli'||defined('ABSPATH'))exit(2);
define('ABSPATH',__DIR__.'/');
function wp_parse_url($u,$component=-1){return parse_url($u,$component);}
function admin_url($p){return 'https://sparksprint.ca/wp-admin/'.$p;}
class SparkSprint_Website_Manager {
    static function safe_url($u,$home){$a=parse_url($u);$h=parse_url($home);return is_array($a)&&($a['host']??'')===$h['host']&&($a['scheme']??'')===$h['scheme']&&!isset($a['query'])&&!isset($a['fragment'])&&!isset($a['user'])&&!isset($a['pass']);}
}
require dirname(__DIR__).'/includes/operational-audit.php';
function ck($condition,$label){if(!$condition)throw new RuntimeException($label);}
function parse_fixture($html,$complete=true){$d=new DOMDocument();$d->loadHTML('<html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);return SparkSprint_Operational_Audit::homepage(new DOMXPath($d),'https://sparksprint.ca/','https://sparksprint.ca/',$complete);}
$cards='';foreach(array('Social Media'=>'social-media','SEO'=>'seo','PPC'=>'ppc','Strategy'=>'strategy','Web Design'=>'web-design','Content Marketing'=>'content-marketing') as $h=>$p)$cards.='<div><h3>'.$h.'</h3><div><a href="/'.$p.'/">Learn More</a></div></div>';
$quotes=str_repeat('<div><a class="elementor-price-table__button elementor-button" href="https://sparksprint.ca/contact-us/">Request A Quote</a></div>',3);
$copy='<h3>Founder-Led By Ray Shaikh</h3><h2>Discover Your Goals</h2><p>Past professional experience</p>';
$result=parse_fixture($cards.$quotes.$copy);
ck($result['service_correct']===6&&$result['service_found']===6&&$result['service_wrong']===0,'six exact links');
ck($result['quotes_correct']===3&&$result['quotes_found']===3,'three quote links');
ck($result['founder']&&$result['process']&&$result['portfolio']&&$result['placeholder_markers']===0,'approved copy markers');
$bad=parse_fixture(str_replace('/seo/','/content-marketing/',$cards).str_replace('https://sparksprint.ca/contact-us/','#',$quotes).'<p>Sophie Leonard</p><a href="https://library.elementor.com/example">Template</a>');
ck($bad['service_correct']===5&&$bad['service_wrong']===1&&$bad['quotes_correct']===0&&$bad['placeholder_markers']===1&&$bad['template_links']===1,'regression detected');
ck(parse_fixture($cards,false)===null,'truncated HTML is unknown');
$rows=SparkSprint_Operational_Audit::homepage_rows(array(),'https://sparksprint.ca/');
ck($rows[0][2]==='Not Connected'&&$rows[4][2]==='Not Connected','legacy/unverified rows stay unknown');
$rows=SparkSprint_Operational_Audit::homepage_rows(array('checked'=>array(array('url'=>'https://sparksprint.ca/','status'=>200,'seo'=>array('homepage_regression'=>$result)))),'https://sparksprint.ca/');
ck(array_column($rows,2)===array('Passed','Passed','Passed','Warning','Not Connected'),'evidence states do not certify truth or conversion');
ck(SparkSprint_Operational_Audit::native_health_counts('{"good":21,"recommended":"5","critical":1}')===array('good'=>21,'recommended'=>5,'critical'=>1),'cached count schema');
ck(SparkSprint_Operational_Audit::native_health_counts('{"good":21,"critical":1}')===null,'missing cached count is unknown');
echo "Homepage regression and native Site Health count fixtures passed.\n";
