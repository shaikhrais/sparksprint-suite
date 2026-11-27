<?php
// Synthetic local stubs only. Does not load WordPress or access any database/site.
define('ABSPATH', __DIR__);
define('SPARKSPRINT_SEED_UNIT_TEST', true);
class SparkSprint_Portal { public static function url() { return 'https://staging.example.invalid/?ss_portal=1'; } }
class WP_Error {}
$GLOBALS['posts'] = array();
$GLOBALS['meta'] = array();
$GLOBALS['writes'] = 0;
function home_url($path) { return 'https://staging.example.invalid' . $path; }
function esc_url($url) { return htmlspecialchars($url, ENT_QUOTES); }
function add_query_arg($key, $value, $url) { return $url . '?' . $key . '=' . $value; }
function shortcode_exists($tag) { return !in_array($tag, $GLOBALS['shortcode_missing'] ?? array(), true); }
function get_posts($args) { return array_values($GLOBALS['posts']); }
function get_post_stati() { return array('draft'=>'draft','publish'=>'publish','private'=>'private','trash'=>'trash','pending'=>'pending','future'=>'future'); }
function get_post_meta($id,$key,$single) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function update_post_meta($id,$key,$value) { $GLOBALS['meta'][$id][$key]=$value; return true; }
function wp_slash($value) { return $value; }
function is_wp_error($value) { return $value instanceof WP_Error; }
function get_post($id) { return isset($GLOBALS['posts'][$id]) ? clone $GLOBALS['posts'][$id] : null; }
function wp_insert_post($postarr,$error,$fire) {
    if ($postarr['post_status'] !== 'draft') throw new RuntimeException('Non-draft write attempted');
    $id = $postarr['ID'] ?? (count($GLOBALS['posts']) + 1);
    $GLOBALS['posts'][$id]=(object) array_merge(array('ID'=>$id,'post_excerpt'=>''),$postarr);
    $GLOBALS['writes']++;
    return $id;
}
function wp_update_post($postarr,$error,$fire) { return wp_insert_post($postarr,$error,$fire); }
require dirname(__DIR__).'/seed-public-pages.php';
function check($yes,$why) {
    if (!$yes) throw new RuntimeException('FAIL: '.$why);
    $GLOBALS['tests'] = ($GLOBALS['tests'] ?? 0)+1;
}
$staging='https://staging.example.invalid/';
check(SparkSprint_Public_Page_Seeder::safe_context('staging',$staging,$staging,'YES','staging.example.invalid',true,false),'valid staging');
check(SparkSprint_Public_Page_Seeder::safe_context('local','http://localhost/','http://localhost/wp/','YES','localhost',true,false),'valid local');
foreach (array(
    array('production',$staging,$staging,'YES','staging.example.invalid',true,false),
    array('staging','https://sparksprint.ca/','https://sparksprint.ca/','YES','sparksprint.ca',true,false),
    array('local','https://WWW.SPARKSPRINT.CA./','https://WWW.SPARKSPRINT.CA./','YES','www.sparksprint.ca',true,false),
    array('staging',$staging,'https://sparksprint.ca/','YES','staging.example.invalid',true,false),
    array('staging',$staging,$staging,'','staging.example.invalid',true,false),
    array('staging',$staging,$staging,'YES','wrong.example.invalid',true,false),
    array('staging',$staging,$staging,'YES','staging.example.invalid',false,false),
    array('staging',$staging,$staging,'YES','staging.example.invalid',true,true),
) as $bad) check(!SparkSprint_Public_Page_Seeder::safe_context(...$bad),'refuse unsafe context');
$directory=dirname(__DIR__,2).'/docs/public-pages';
$plan=SparkSprint_Public_Page_Seeder::load_plan($directory);
check(count($plan)===28,'28 validated pages');
check(strpos($plan['home']['body'],'https://staging.example.invalid/free-audit/')!==false,'local site-relative link resolution');
check(strpos($plan['login']['body'],'?ss_portal=1')!==false,'portal route resolution');
$GLOBALS['shortcode_missing']=array('sparksprint_services');
try {
    SparkSprint_Public_Page_Seeder::load_plan($directory);
    check(false,'missing shortcode should fail');
} catch (RuntimeException $e) {
    check(strpos($e->getMessage(),'Required shortcode unavailable')!==false,'missing shortcode preflight');
}
$GLOBALS['shortcode_missing']=array();
// Existing authored live and draft pages must remain untouched.
$GLOBALS['posts'][1]=(object) array('ID'=>1,'post_type'=>'page','post_status'=>'publish','post_name'=>'home','post_title'=>'Old home','post_content'=>'Authored live content','post_excerpt'=>'');
$GLOBALS['posts'][2]=(object) array('ID'=>2,'post_type'=>'page','post_status'=>'draft','post_name'=>'contact','post_title'=>'Old contact','post_content'=>'Authored draft','post_excerpt'=>'');
$first=SparkSprint_Public_Page_Seeder::seed($plan);
check(count($first)===28,'all plan results');
check($GLOBALS['writes']===26,'create only missing pages');
check($GLOBALS['posts'][1]->post_content==='Authored live content','preserve published page');
check($GLOBALS['posts'][2]->post_content==='Authored draft','preserve authored draft');
$second=SparkSprint_Public_Page_Seeder::seed($plan);
check($GLOBALS['writes']===26,'second run idempotent');
$about_id=0; $services_id=0;
foreach ($GLOBALS['posts'] as $id=>$post) {
    if ($post->post_name==='about') $about_id=$id;
    if ($post->post_name==='services') $services_id=$id;
}
$GLOBALS['posts'][$about_id]->post_content='Edited by a human';
$plan['about']['body']='New seed text';
$plan['services']['body']='Updated seed revision';
$third=SparkSprint_Public_Page_Seeder::seed($plan);
check($GLOBALS['writes']===27,'only unmodified managed draft updated');
check($GLOBALS['posts'][$about_id]->post_content==='Edited by a human','preserve edited seed page');
check($GLOBALS['posts'][$services_id]->post_content==='Updated seed revision','update unmodified owned draft');
$GLOBALS['posts'][$services_id]->post_status='publish';
$plan['services']['body']='Do not write to published managed page';
$fourth=SparkSprint_Public_Page_Seeder::seed($plan);
check($GLOBALS['writes']===27,'never rewrite published managed page');
check(strpos($fourth['services'],'skipped')===0,'published managed skip recorded');
echo 'PASS: ' . $GLOBALS['tests'] . " synthetic seed assertions. No live WordPress or database used.\n";
