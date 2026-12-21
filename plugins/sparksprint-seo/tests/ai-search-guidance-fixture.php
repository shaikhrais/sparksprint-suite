<?php
define('ABSPATH',__DIR__);
function current_user_can($cap) { return false; }
require dirname(__DIR__).'/includes/ai-search-guidance.php';
$n=0;
$check=static function($ok,$label)use(&$n){if(!$ok)throw new RuntimeException('AI guidance fixture: '.$label);++$n;};
$p=SparkSprint_SEO_AI_Search_Guidance::providers();
$tokens=array_column($p,1);
foreach(array('OAI-SearchBot','ChatGPT-User','GPTBot','Claude-SearchBot','Claude-User','ClaudeBot','PerplexityBot','Perplexity-User','Googlebot','Google-Extended') as $token)
    $check(in_array($token,$tokens,true),'documented token '.$token);
$by=array_column($p,null,1);
$check($by['GPTBot'][2]==='Training preference' && $by['OAI-SearchBot'][2]==='Search discovery','OpenAI independent training choice');
$check($by['ClaudeBot'][2]==='Training preference' && $by['Claude-SearchBot'][2]==='Search discovery' && $by['Claude-User'][2]==='User-directed fetch','Claude separate purposes');
$check(strpos($by['Google-Extended'][3],'not a separate crawler')!==false && strpos($by['Google-Extended'][3],'non-Search grounding')!==false,'Google-Extended token meaning');
$check($by[''][0]==='Brave Search / AI answers' && strpos($by[''][3],'no dedicated crawler user agent')!==false,'no invented Bravebot');
$check(strpos(SparkSprint_SEO_AI_Search_Guidance::sitemap_summary(array()),'no saved')!==false,'missing sitemap unknown');
$state=array('sitemap_checked'=>'2026-11-29T00:00:00Z','sitemaps'=>array('wp-sitemap.xml'=>array('status'=>200,'type'=>'sitemapindex','entries'=>5),'robots.txt'=>array('status'=>200)));
$s=SparkSprint_SEO_AI_Search_Guidance::sitemap_summary($state);
$check(strpos($s,'2026-11-29 00:00 UTC')!==false && strpos($s,'wp-sitemap.xml (sitemapindex)')!==false && strpos($s,'does not establish indexing')!==false,'saved sitemap timestamp and limitations');
$state['sitemaps']['robots.txt']['crawler_policies']=array(array('Claude-SearchBot','Search',2,1,'Allowed'),array('ChatGPT-User','User fetch','','','Advisory only: Allowed'));
$ann=array_column(SparkSprint_SEO_AI_Search_Guidance::annotated_providers($state),null,1);
$check(strpos($ann['Claude-SearchBot'][5],'2 paths allowed, 1 disallowed')!==false && strpos($ann['Claude-SearchBot'][5],'Not this page')!==false,'saved aggregate policy remains scoped');
$check(strpos($ann['ChatGPT-User'][5],'advisory only')!==false,'user fetch policy advisory');
$check(strpos($ann[''][5],'not directly measured')!==false,'no made-up Brave policy');
$state['sitemaps']['wp-sitemap.xml']['type']='invalid/unavailable';
$check(strpos(SparkSprint_SEO_AI_Search_Guidance::sitemap_summary($state),'No valid sitemap')!==false,'failed XML not reported valid');
$check(SparkSprint_SEO_AI_Search_Guidance::state()===array() && SparkSprint_SEO_AI_Search_Guidance::audit_url()==='','capability-gated evidence');
ob_start();SparkSprint_SEO_AI_Search_Guidance::render();$out=ob_get_clean();$check($out==='','restricted settings output empty');
echo "AI search guidance: $n assertions passed.\n";
