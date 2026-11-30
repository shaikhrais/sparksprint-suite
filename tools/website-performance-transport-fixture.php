<?php
/**
 * MU-plugin for disposable browser CI only. Supplies deterministic transport
 * responses through WordPress HTTP's documented short-circuit filter, so
 * browser tests drive the real audit and export handlers without network I/O.
 */
if(!defined('ABSPATH')||getenv('GITHUB_ACTIONS')!=='true'||getenv('SS_SCREENSHOT_CONTEXT')!=='disposable'||wp_get_environment_type()!=='local'||DB_NAME!=='sparksprint_ci'||WP_HOME!=='http://127.0.0.1:8088'||!WP_HTTP_BLOCK_EXTERNAL)return;
$ss_perf_cases=array('ok'=>200,'redirect'=>302,'notfound'=>404,'other4xx'=>410,'server'=>503,'unavailable'=>null,'other2xx'=>204);
add_filter('page_link',static function($link,$post_id)use($ss_perf_cases){
    $post=get_post($post_id);
    if(!$post||$post->post_type!=='page'||$post->post_status!=='publish')return $link;
    foreach($ss_perf_cases as $key=>$status)if($post->post_name==='ss-perf-fixture-'.$key)return home_url('/'.$post->post_name.'/');
    if(in_array($_POST['action']??null,array('ss_website_run_batch','ss_website_sitemap'),true))return add_query_arg('page_id',(int)$post_id,home_url('/'));
    return $link;
},10,2);
add_filter('pre_http_request',static function($pre,$args,$url)use($ss_perf_cases){
    if(!in_array($_POST['action']??null,array('ss_website_run_batch','ss_website_sitemap'),true))return $pre;
    // No unknown URL may fall through to network from this test audit.
    if(!is_string($url)||strpos($url,'http://127.0.0.1:8088/')!==0)return new WP_Error('ss_ci_transport','Synthetic audit blocked unknown URL');
    $path=wp_parse_url($url,PHP_URL_PATH);
    $body='';$code=null;
    foreach($ss_perf_cases as $key=>$status){
        if($path==='/ss-perf-fixture-'.$key.'/'){
            if($status===null)return new WP_Error('ss_ci_unavailable','Synthetic fetch unavailable');
            $code=$status;
            if($status===200)$body='<html lang="en"><head><title>SYNTHETIC performance health</title><meta name="description" content="Synthetic HTTP fixture"><meta name="viewport" content="width=device-width"><link rel="canonical" href="'.esc_attr($url).'"><meta property="og:title" content="Synthetic"><meta property="og:description" content="Synthetic"><meta property="og:image" content="http://127.0.0.1:8088/synthetic.jpg"><script type="application/ld+json">{"@type":"WebPage"}</script></head><body><h1>Synthetic page</h1></body></html>';
            break;
        }
    }
    if($path==='/wp-sitemap.xml'){$code=200;$body='<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>http://127.0.0.1:8088/ss-perf-fixture-ok/</loc></url></urlset>';}
    if($path==='/robots.txt'){$code=200;$body="User-agent: *\nSitemap: http://127.0.0.1:8088/wp-sitemap.xml\n";}
    if($path==='/sitemap_index.xml'||$path==='/sitemap.xml')$code=404;
    if($code===null)return new WP_Error('ss_ci_transport','Synthetic audit blocked unknown route');
    return array('headers'=>array(),'body'=>$body,'response'=>array('code'=>$code,'message'=>'Synthetic CI fixture'),'cookies'=>array(),'filename'=>null);
},PHP_INT_MAX,3);
