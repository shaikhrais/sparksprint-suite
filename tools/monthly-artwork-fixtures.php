<?php
/** Fictional monthly artwork records for browser acceptance on disposable CI only. */
if (PHP_SAPI !== 'cli' || getenv('GITHUB_ACTIONS') !== 'true' || getenv('SS_SCREENSHOT_CONTEXT') !== 'disposable') exit(2);
$root = realpath((string)getenv('SS_CI_WP_ROOT'));
if (!$root || $root !== realpath(__DIR__) || !is_file($root.'/wp-config.php')) exit(3);
$_SERVER['HTTP_HOST']='127.0.0.1:8088';
$_SERVER['REQUEST_URI']='/';
$_SERVER['REQUEST_METHOD']='GET';
$_SERVER['SERVER_PROTOCOL']='HTTP/1.1';
require $root.'/wp-load.php';
if (wp_get_environment_type() !== 'local' || DB_NAME !== 'sparksprint_ci' || WP_HOME !== 'http://127.0.0.1:8088'
    || !defined('WP_HTTP_BLOCK_EXTERNAL') || WP_HTTP_BLOCK_EXTERNAL !== true
    || !defined('DISABLE_WP_CRON') || DISABLE_WP_CRON !== true) { fwrite(STDERR, 'Refusing non-disposable WordPress fixture configuration.\n'); exit(4); }
$password = (string)getenv('SS_SCREENSHOT_PASSWORD');
if (strlen($password) < 20 || !class_exists('SparkSprint_Content') || !class_exists('SparkSprint_Customers')
    || !class_exists('SparkSprint_Portal') || !get_role(SparkSprint_Portal::CUSTOMER_ROLE)) exit(5);
// The existing disposable dashboard administrator is reused. No new admin or external account.
$admin = get_user_by('login','ss-demo-administrator');
if (!$admin || !user_can($admin,'manage_options')) exit(6);
wp_set_current_user($admin->ID);
add_filter('pre_wp_mail', static function(){return true;});
$fixture = array('admin'=>'ss-demo-administrator','alpha'=>'ss-artwork-alpha','beta'=>'ss-artwork-beta');
foreach (array('alpha','beta') as $key) {
    $id = wp_insert_user(array('user_login'=>$fixture[$key],'user_pass'=>$password,'user_email'=>$fixture[$key].'@example.invalid',
        'display_name'=>'Fictional artwork '.ucfirst($key),'role'=>SparkSprint_Portal::CUSTOMER_ROLE));
    if (!$id || is_wp_error($id)) throw new RuntimeException('Failed fictional customer fixture: '.$key);
    $business = wp_insert_post(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private',
        'post_title'=>'Fictional artwork '.ucfirst($key).' business',
        'meta_input'=>array(SparkSprint_Customers::USER_META=>(int)$id,SparkSprint_Customers::STATUS_META=>'active',
            SparkSprint_Customers::SERVICE_META=>'Fictional monthly artwork')),true);
    if (!$business || is_wp_error($business)) throw new RuntimeException('Failed fictional business fixture: '.$key);
    $fixture[$key.'_business']=(int)$business;
}
$month=(new DateTimeImmutable('first day of next month',new DateTimeZone('UTC')))->format('Y-m');
$fixture['month']=$month;
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAFAAAAAwCAIAAAAJh2qgAAAAxklEQVR42u3asRHCMAyFYYdjnbAAVZiBKg2rQUPFDHRZgInYAIgjCT37f60L3Xev0Z01TOO19JRd6SyAAQMGDBgw4P9l//l5ecxWk47nOw2b5fm6dAT+XdsCeJVWHrxWqw2u0AqD67Sq4Gotm1br9eqBN2rFwNu1SmATrQzYSqsBNtQKgG212cHm2tRgD21esJM2KdhPyy7der3pwN7aXOAAbSJwjDYLOEybAhypLV+/WgJyOtwixw1c8QAGDBgwYMCAATvlDRklNPjNXSaMAAAAAElFTkSuQmCC',true);
$artwork=SparkSprint_Content::artwork_from_bytes($png);
if (!$artwork) throw new RuntimeException('Raster fixture rejected.');
$fixture['png_base64']=base64_encode($png);
$png2=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAFAAAAAwCAIAAAAJh2qgAAAAx0lEQVR42u3ZQQqDMBCFYU3deAMPqVCQXkIRBC/pJYRuCxWqySR9mn+WYiAf85BkLOt2KHIqV2RWgAEDBgwYMOD/VeW9cp1e3w+bfhQHlx5Hy13qVdinwT+1Huate1p5HstsFumD1M+XBVvtYmgDV/GVTg4OaZRak12CHUuZiXTmYKs06qSaDgMGDBgw4OuAre53OvdEOgw4PI1Scw8Xe8dqUx4ibdoowSFedXb3Mca0KYtBfBj7nr9aOHgABgwYMGDAgAEfqTeetjlbwKZDLQAAAABJRU5ErkJggg==',true);
$png3=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAFAAAAAwCAIAAAAJh2qgAAAAzElEQVR42u3ZQQqDMBCFYQ3eR+gFutIjiBfwVL1A6RG6686VZ3IrKKjJJD6bf5ZiIB/zkGQsm3oscipXZFaAAQMGDBgw4Ouq8l75fb3XD9uhFweXHkfLTepd2KfBu1oP8+/zsPI8u8ks0gepy5cFW+1iaANX8ZVODg5plFqTXYIdS5mJdOZgqzTqpJoOAwYMGDDg+4Ct7nc690Q6DDg8jVJzDxd7x2pTHiJt2ijBIV51dvcxxrQpi0F8GPs/f7Vw8AAMGDBgwIABAz5SM8qzOskUXJZiAAAAAElFTkSuQmCC',true);
$fixture['png_variants_base64']=array(base64_encode($png),base64_encode($png2),base64_encode($png3));
$artwork2=SparkSprint_Content::artwork_from_bytes($png2);
$artwork3=SparkSprint_Content::artwork_from_bytes($png3);
if(!$artwork2 || !$artwork3) throw new RuntimeException('Additional raster fixture rejected.');

$records=array(
    'approval'=>array('alpha','review','05','FICTIONAL ALPHA — review and approve'),
    'revision'=>array('alpha','review','12','FICTIONAL ALPHA — request changes'),
    'hidden'=>array('alpha','draft','20','FICTIONAL ALPHA — private agency draft'),
    'motion'=>array('alpha','review','16','FICTIONAL ALPHA — animation direction only'),
    'legacy'=>array('alpha','review','18','FICTIONAL ALPHA — legacy review'),
    'beta_record'=>array('beta','review','09','FICTIONAL BETA — separate review'),
);
foreach ($records as $key=>$row) {
    list($owner,$status,$day,$title)=$row;
    $business=$fixture[$owner.'_business'];
    $date=$month.'-'.$day;
    $body='Fictional internal brief '.$key.'; never published.';
    $motionFormat=$key==='motion'?'animation':'video';
    $motionHash=hash('sha256','Synthetic production hash reference only; no actual final file provided: '.$key);
    $variants=array();
    if($key!=='legacy') {
        $base=array('production_sha256'=>'','production_notes'=>'','duration_seconds'=>0,'width'=>0,'height'=>0);
        $variants[1]=array('format'=>'image','title'=>'Fictional image '.$key,'caption'=>'Fictional image caption '.$key,'previews'=>array(1=>$artwork))+$base;
        $variants[2]=array('format'=>'carousel','title'=>'Fictional carousel '.$key,'caption'=>'Fictional carousel caption '.$key,'previews'=>array(1=>$artwork2,2=>$artwork3))+$base;
        $variants[3]=array('format'=>$motionFormat,'title'=>'Fictional '.$motionFormat.' '.$key,'caption'=>'Fictional motion caption '.$key,
            'previews'=>array(1=>$artwork3),'production_sha256'=>$motionHash,
            'production_notes'=>'Synthetic storyboard and hash reference only; no final file reviewed.',
            'duration_seconds'=>12,'width'=>1080,'height'=>1920);
        if(!SparkSprint_Content::variants_ready($variants)) throw new RuntimeException('Malformed three-option fixture: '.$key);
    }
    $data=array('sector'=>'general','channel'=>'social','body'=>$body,'source'=>'Fictional CI artwork only',
        'customer_id'=>$business,'planned_date'=>$date,'platform'=>'facebook','artwork'=>$key==='legacy'?$artwork:null,'variants'=>$variants,
        'customer_decision'=>null,'approval'=>null,'schedule'=>null,'publication'=>null,
        'status'=>$status,'version'=>1,'creative_revision'=>$variants?1:0,'history'=>array(array('actor'=>(int)$admin->ID,'time_utc'=>current_time('mysql',true),'event'=>'fixture')));
    if($variants&&!SparkSprint_Content::options_supported($data)) throw new RuntimeException('Unsupported organic placement fixture: '.$key);
    $post=wp_insert_post(wp_slash(array('post_type'=>SparkSprint_Content::TYPE,'post_status'=>'private','post_title'=>$title,
        'post_author'=>(int)$admin->ID,'post_parent'=>$business,'post_content'=>wp_json_encode($data),
        'meta_input'=>array(SparkSprint_Content::MONTH_META=>$month,SparkSprint_Content::DATE_META=>$date,SparkSprint_Content::STATE_META=>$status))),true);
    if (!$post || is_wp_error($post)) throw new RuntimeException('Failed artwork fixture: '.$key);
    $saved=get_post($post);
    if (!$saved || $saved->post_status!=='private' || (int)$saved->post_parent!==$business || json_decode($saved->post_content,true)!==$data) {
        throw new RuntimeException('Artwork fixture was not stored exactly: '.$key);
    }
    $fixture[$key]=array('id'=>(int)$post,'title'=>$title,'caption'=>$body,'planned_date'=>$date,'motion_hash'=>$motionHash);
    if($variants) {
        $fixture[$key]['options']=array();
        foreach($variants as $i=>$v) {
            $fp=SparkSprint_Content::variant_fingerprint($data,(int)$i);
            if(!preg_match('/^[a-f0-9]{64}$/D',$fp)) throw new RuntimeException('Invalid option fingerprint.');
            $fixture[$key]['options'][]=array('title'=>$v['title'],'caption'=>$v['caption'],'format'=>$v['format'],'fingerprint'=>$fp);
        }
    }
}
$project=wp_insert_post(array('post_type'=>'ss_delivery_project','post_status'=>'private','post_title'=>'Fictional browser delivery project'),true);
if(!$project||is_wp_error($project)) throw new RuntimeException('Synthetic project fixture failed.');
$fixture['project_id']=(int)$project;
// Fictional reconciled order for native order-to-delivery workflow (no gateway traffic).
$reference='CI-BROWSER-ORDER-DELIVERY';
$orderData=array_merge(['reference'=>$reference,'kind'=>'order','customer_ref'=>'CUSTOMER-'.$fixture['alpha_business'],
    'description'=>'Fictional confirmed website project scope','status'=>'closed','tax_bps'=>0,'version'=>1,
    'confirmed_at_gmt'=>gmdate('Y-m-d H:i:s'),'confirmed_by'=>(int)$admin->ID,'confirmation_reason'=>'reconciled',
    'saved_at_gmt'=>gmdate('Y-m-d H:i:s'),'saved_by'=>(int)$admin->ID],
    \SparkSprint\Commerce\Ledger::totals(20000,0,20000,'closed'));
$order=wp_insert_post(wp_slash(['post_type'=>'ss_ledger_version','post_status'=>'private','post_title'=>$reference,
    'meta_input'=>['_ss_ledger_data'=>$orderData,'_ss_ledger_reference'=>$reference]]),true);
$staff=get_user_by('login','ss-demo-delivery');
if(!$order||is_wp_error($order)||!$staff||!SparkSprint_Project_Order_Handoff::preview((int)$order))
    throw new RuntimeException('Synthetic paid-order delivery fixture failed.');
$fixture['delivery_order']=(int)$order;$fixture['delivery_staff']=(int)$staff->ID;$fixture['delivery_login']=$staff->user_login;
$fixture['delivery_task_title']='Prepare onboarding for '.$reference;

echo json_encode($fixture,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
