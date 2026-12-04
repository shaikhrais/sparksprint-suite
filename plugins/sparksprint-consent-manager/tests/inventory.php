<?php
// Synthetic, in-memory inventory tests; no HTTP requests.
define('ABSPATH','/synthetic/');
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
require __DIR__.'/../includes/inventory-scan.php';
function check($condition,$label){if(!$condition){fwrite(STDERR,"FAIL $label\n");exit(1);}}
$home='https://example.test/';
check(SSCM_Scan::allowed_url('https://example.test/about/',$home),'owned public route');
check(!SSCM_Scan::allowed_url('https://external.test/about/',$home),'external excluded');
check(!SSCM_Scan::allowed_url('https://example.test/my-account/',$home),'private excluded');
check(!SSCM_Scan::allowed_url('https://example.test/?id=3',$home),'query excluded');
check(!SSCM_Scan::allowed_url('http://example.test/about/',$home),'non HTTPS excluded');
check(!SSCM_Scan::allowed_url('https://example.test/wp-admin/',$home),'admin excluded');
check(SSCM_Scan::classify_host('www.google-analytics.com','example.test')[1]==='statistics','GA classification');
check(SSCM_Scan::classify_host('google-analytics.com.invalid','example.test')[1]==='unclassified','unknown hostname remains unclassified');
check(SSCM_Scan::classify_cookie('_fbp')[1]==='marketing','Meta category');
check(SSCM_Scan::classify_cookie('unlisted_cookie')[1]==='unclassified','unknown cookie');
check(SSCM_Scan::classify_cookie('wp_woocommerce_session_dummy')[1]==='necessary','cart session');
if(class_exists('DOMDocument')){$rows=SSCM_Scan::sources('<html><head><script src="https://www.google-analytics.com/s.js?ignored=private"></script></head><body><iframe src="https://unknown.test/embed?ignored=value"></iframe></body></html>','example.test');check(count($rows)>=2,'source hints');check(strpos(json_encode($rows),'ignored')===false,'no source query data');}
echo "PASS: public route, category and minimized static inventory checks.\n";
