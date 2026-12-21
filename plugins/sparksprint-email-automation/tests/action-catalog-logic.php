<?php
require_once dirname(__DIR__).'/includes/action-catalog.php';
function action_check($ok,$message) {
    if (!$ok) throw new RuntimeException($message);
}
$catalog=SparkSprint_Email_Action_Catalog::all();
action_check(count($catalog)===13,'fixed catalogue size');
foreach ($catalog as $id=>$entry) {
    action_check(preg_match('/^[a-z_]+$/D',$id)===1,'stable ID');
    action_check($entry['status']==='draft_only'&&$entry['http_method']==='GET'&&$entry['mutates_on_click']===false,'draft harmless navigation');
    action_check(SparkSprint_Email_Action_Catalog::destination($id)===null,'default deny before independent route verification');
    action_check(SparkSprint_Email_Action_Catalog::destination($id,array($id=>1))===null,'strict evidence');
    action_check(SparkSprint_Email_Action_Catalog::destination($id,array($id=>'https://example.invalid/'))===null,'URL injection denied');
    action_check(SparkSprint_Email_Action_Catalog::fallback($id)===$entry['fallback_text'],'accessible fallback');
    $url=SparkSprint_Email_Action_Catalog::destination($id,array($id=>true));
    if ($entry['route']===null) {
        action_check($url===null,'unimplemented route stays unavailable');
    } else {
        action_check($url==='https://sparksprint.ca'.$entry['route'],'fixed first-party URL only');
        $parsed=parse_url($url);
        action_check($parsed['scheme']==='https'&&$parsed['host']==='sparksprint.ca'&&!isset($parsed['user'])&&!isset($parsed['pass']),'exact origin');
        if ($entry['requires_auth']) action_check(($parsed['query']??'')==='ss_portal=1','authenticated portal only, no private IDs or secrets');
        else action_check(!isset($parsed['query']),'no public tracking params');
        action_check(SparkSprint_Email_Action_Catalog::fallback($id,array($id=>true))===$entry['label'].': '.$url,'plain accessible link');
    }
}
foreach(array('approve_artwork','renew_service','place_order','view_contract','request_support') as $id) action_check($catalog[$id]['requires_auth']&&$catalog[$id]['requires_confirmation'],'private mutation requires authenticated explicit confirmation');
foreach(array('book_consultation','request_audit','give_feedback','manage_preferences') as $id) action_check($catalog[$id]['requires_confirmation'],'submission confirmation required');
foreach(array('view_contract','manage_preferences','view_audit') as $id) action_check(SparkSprint_Email_Action_Catalog::destination($id,array($id=>true))===null,'unimplemented exact route cannot be overridden');
foreach(array(null,42,array(),str_repeat('a',49),'https://example.invalid/','approve_artwork?secret=1','__construct','unknown') as $id) {
    action_check(SparkSprint_Email_Action_Catalog::find($id)===null,'unknown ID');
    action_check(SparkSprint_Email_Action_Catalog::destination($id,array())===null,'unknown destination');
    action_check(SparkSprint_Email_Action_Catalog::fallback($id)===null,'unknown fallback');
}
$record=SparkSprint_Email_Action_Catalog::find('view_quote');
$record['route']='//evil.invalid/';
action_check(SparkSprint_Email_Action_Catalog::find('view_quote')['route']==='/?ss_portal=1#ss-proposal-review','copy isolation');
echo "Action catalog logic passed\n";
