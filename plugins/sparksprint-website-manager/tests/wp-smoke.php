<?php
defined('ABSPATH')||exit;
$home='https://example.invalid/';
$html='<html lang="en"><head><title>Example</title><meta name="description" content="Test"><meta name="viewport" content="width=device-width"><link rel="canonical" href="https://example.invalid/"><meta property="og:title" content="Test"><script type="application/ld+json">{"@type":"WebPage"}</script></head><body><h1>Test</h1><img alt=""><script>G-TESTABC123</script></body></html>';
$a=SparkSprint_Website_Manager::analyze($html,'G-TESTABC123',$home);
$checks=array(class_exists('SparkSprint_Website_Manager'),SparkSprint_Website_Manager::safe_url($home,$home),!SparkSprint_Website_Manager::safe_url('https://other.invalid/',$home),!SparkSprint_Website_Manager::safe_url('https://example.invalid/?ss_portal=1',$home),!SparkSprint_Website_Manager::safe_url('https://example.invalid/my-account/',$home),!SparkSprint_Website_Manager::safe_url('https://example.invalid:8080/',$home),$a['h1']===1,$a['missing_alt']===0,$a['issues']===array(),$a['ids']===array('G-TESTABC123'),SparkSprint_Website_Manager::analyze($html,'G-OTHER1234',$home,'noindex')['noindex']===true,SparkSprint_Website_Manager::xml_info('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://example.invalid/</loc></url></urlset>')['entries']===1,SparkSprint_Website_Manager::xml_info('<!DOCTYPE x><urlset/>')['type']==='invalid/unavailable');
foreach($checks as $i=>$ok)if(!$ok)throw new RuntimeException('Website Manager assertion '.($i+1).' failed');
ob_start();SparkSprint_Website_Manager::screen();$html=ob_get_clean();if(strpos($html,'Page audit')===false||strpos($html,'Sitemap and robots.txt')===false)throw new RuntimeException('Website Manager dashboard failed');
echo count($checks)." website manager assertions passed.\n";
