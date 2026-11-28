<?php
/**
 * Plugin Name: SparkSprint Website Manager
 * Description: Administrator-only published-page technical SEO, sitemap and basic performance reports.
 * Version: 0.2.1
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 */
defined('ABSPATH') || exit;

final class SparkSprint_Website_Manager {
    const CAP='manage_options';
    const PAGE='sparksprint-website-manager';
    const OPTION='sparksprint_website_audit_v1';
    const LOCK='sparksprint_website_audit_lock_v1';
    const LIMIT=1048576;
    const MAX_PAGES=1000;
    static function boot(){
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_post_ss_website_start',array(__CLASS__,'start'));
        add_action('admin_post_ss_website_next',array(__CLASS__,'next_batch'));
        add_action('admin_post_ss_website_sitemap',array(__CLASS__,'sitemap'));
        add_action('wp_ajax_ss_website_run_batch',array(__CLASS__,'ajax_batch'));
        add_action('admin_enqueue_scripts',array(__CLASS__,'assets'));
    }
    static function assets($hook){if($hook==='tools_page_'.self::PAGE)wp_enqueue_script('ss-website-audit',plugins_url('assets/audit.js',__FILE__),array(),'0.2.1',true);}
    static function menu(){add_management_page('SparkSprint Website Manager','SS Website Manager',self::CAP,self::PAGE,array(__CLASS__,'screen'));add_management_page('SparkSprint Website Performance','SS Website Performance',self::CAP,'sparksprint-website-performance',array(__CLASS__,'performance_screen'));}
    static function performance_screen(){if(!current_user_can(self::CAP))wp_die('Access denied.','',array('response'=>403));echo '<div class="wrap">';self::render_performance_report();echo '</div>';}
    static function render_performance_report(){
        if(!current_user_can(self::CAP))return;
        $state=self::state();$rows=array_values(array_filter((array)($state['checked']??array()),static function($r){return ($r['status']??null)===200 && is_array($r['seo']['performance']??null);}));
        usort($rows,static function($a,$b){return ((int)($b['ms']??0))<=>((int)($a['ms']??0));});
        echo '<section class="ssrd-card" id="ss-website-performance"><h2>Website performance report</h2><p>Measured server-side HTML fetch duration and HTML resource-reference counts. These are not full browser loading, network request totals, LCP, INP, CLS or a Lighthouse score. Run a fresh audit after updating the plugin.</p>';
        printf('<p>Pages with performance evidence: %d. Audit updated: %s.</p>',count($rows),esc_html($state['updated']??'Not measured'));
        echo '<p><a href="'.esc_url(admin_url('tools.php?page='.self::PAGE)).'">Start or resume live page audit</a> · <a href="https://pagespeed.web.dev/" target="_blank" rel="noopener noreferrer">Mobile and desktop PageSpeed Insights</a></p>';
        echo '<div class="ssrd-table-wrap"><table class="widefat striped ssrd-table"><thead><tr><th>Page</th><th>HTML fetch ms</th><th>HTML bytes</th><th>Scripts / CSS</th><th>Images / lazy</th><th>Missing dimensions</th><th>Suggested review</th></tr></thead><tbody>';
        foreach($rows as $row){
            $p=$row['seo']['performance'];$review=array();
            if((int)$row['ms']>1500)$review[]='Server response and cache';
            if((int)$p['stylesheets']>20||(int)$p['scripts']>20)$review[]='Unused CSS/JS and third-party overhead';
            if((int)$p['images_missing_dimensions']>0)$review[]='Image dimensions and layout shift';
            if((int)$p['images']>5 && (int)$p['lazy_images']<2)$review[]='Below-fold lazy loading; prioritize hero';
            printf('<tr><th scope="row">%s</th><td>%d</td><td>%d</td><td>%d / %d</td><td>%d / %d</td><td>%d</td><td>%s</td></tr>',esc_html($row['title']??'Page'),(int)$row['ms'],(int)$row['bytes'],(int)$p['scripts'],(int)$p['stylesheets'],(int)$p['images'],(int)$p['lazy_images'],(int)$p['images_missing_dimensions'],esc_html(implode('; ',$review)?:'No threshold findings; measure browser metrics'));
        }
        if(!$rows)echo '<tr><td colspan="7">No measured performance rows yet. Run the page audit.</td></tr>';
        echo '</tbody></table></div><h3>Optimization backlog</h3><ol><li>Measure repeat requests and server cache safely; exclude logged-in, account and payment pages.</li><li>Optimize large images, specify width/height and lazy-load below-fold media; do not delay the hero.</li><li>Review unused CSS and scripts, font loading and unnecessary tracking. Regression-test forms and navigation.</li><li>Verify mobile and desktop Lighthouse plus available field data before and after.</li></ol></section>';
    }
    static function safe_url($url,$home){
        if(!is_string($url)||strlen($url)>2048||preg_match('/[\x00-\x20\x7f]/',$url))return false;
        $u=wp_parse_url($url);$h=wp_parse_url($home);
        if(!is_array($u)||!is_array($h)||empty($u['host'])||empty($h['host'])||empty($u['scheme'])||empty($h['scheme']))return false;
        if(!in_array(strtolower($u['scheme']),array('http','https'),true)||strtolower($u['scheme'])!==strtolower($h['scheme'])||strtolower($u['host'])!==strtolower($h['host']))return false;
        if(($u['port']??null)!==($h['port']??null)||isset($u['query'])||isset($u['fragment'])||isset($u['user'])||isset($u['pass']))return false;
        $path=$u['path']??'/';
        if(preg_match('#(?:^|/)(?:wp-admin|wp-login\.php|wp-json|checkout|cart|my-account|account|staff|customer|portal|ssstage)(?:/|$)#i',$path))return false;
        return true;
    }
    static function fetch($url){
        if(!self::safe_url($url,home_url('/')))return array('status'=>null,'ms'=>null,'body'=>'','robots'=>'','error'=>'Excluded URL');
        $start=microtime(true);
        // Fetch only the site's own published URLs; never follow redirects, fetch assets or send credentials.
        $r=wp_safe_remote_get($url,array('timeout'=>6,'redirection'=>0,'limit_response_size'=>self::LIMIT,'sslverify'=>true,'headers'=>array('Accept'=>'text/html,application/xml,text/plain')));
        $ms=(int)round((microtime(true)-$start)*1000);
        if(is_wp_error($r))return array('status'=>null,'ms'=>$ms,'body'=>'','robots'=>'','error'=>'Fetch unavailable');
        return array('status'=>(int)wp_remote_retrieve_response_code($r),'ms'=>$ms,'body'=>(string)wp_remote_retrieve_body($r),'robots'=>(string)wp_remote_retrieve_header($r,'x-robots-tag'),'error'=>'');
    }
    static function analyze($html,$expected,$url,$header=''){
        $out=array('title'=>'','description'=>false,'description_text'=>'','og_description'=>false,'og_image'=>false,'blank_alt'=>null,'score'=>null,'performance'=>null,'h1'=>null,'lang'=>false,'viewport'=>false,'canonical'=>false,'noindex'=>false,'missing_alt'=>null,'images'=>null,'open_graph'=>false,'schema'=>false,'ids'=>array(),'issues'=>array());
        if(!is_string($html)||$html===''){$out['issues'][]='No HTML to inspect';return $out;}
        preg_match_all('/\b(?:G-[A-Z0-9]{6,20}|GTM-[A-Z0-9]{4,20}|GT-[A-Z0-9]{4,20}|AW-[0-9]{4,20})\b/',$html,$m);
        $out['ids']=array_slice(array_values(array_unique($m[0]??array())),0,30);
        if(!class_exists('DOMDocument')){$out['issues'][]='DOM XML extension unavailable';return $out;}
        $d=new DOMDocument();$prev=libxml_use_internal_errors(true);
        try{$ok=$d->loadHTML($html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}
        finally{libxml_clear_errors();libxml_use_internal_errors($prev);}
        if(!$ok){$out['issues'][]='HTML parse failed';return $out;}
        $x=new DOMXPath($d);
        $first=static function($q)use($x){$n=$x->query($q);return $n&&$n->length?$n->item(0):null;};
        $count=static function($q)use($x){$n=$x->query($q);return $n?$n->length:0;};
        $title=$first('//head/title');$out['title']=$title?wp_html_excerpt(trim($title->textContent),180,''):'';
        $desc=$first('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="description"]');
        $out['description']=$desc&&trim($desc->getAttribute('content'))!=='';
        $out['description_text']=$out['description']?wp_html_excerpt(trim($desc->getAttribute('content')),320,''):'';
        $out['h1']=$count('//h1');
        $node=$first('//html');$out['lang']=$node&&trim($node->getAttribute('lang'))!=='';
        $vp=$first('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="viewport"]');$out['viewport']=$vp&&trim($vp->getAttribute('content'))!=='';
        $canon=$x->query('//link[translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="canonical"]');
        $out['canonical']=$canon&&$canon->length===1&&trim($canon->item(0)->getAttribute('href'))!=='';
        if($out['canonical']){
            $target=trim($canon->item(0)->getAttribute('href'));
            if(rtrim($target,'/')!==rtrim($url,'/'))$out['issues'][]='Canonical differs from audited URL; review';
        }
        $r=$x->query('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="robots" or translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="googlebot"]');
        $robots=$header;foreach($r as $n)$robots.=' '.$n->getAttribute('content');
        $out['noindex']=(bool)preg_match('/\b(?:noindex|none)\b/i',$robots);
        $out['images']=$count('//img');$out['missing_alt']=$count('//img[not(@alt)]');$out['blank_alt']=$count('//img[@alt and normalize-space(@alt)=""]');
        $out['performance']=array('scripts'=>$count('//script[@src]'),'stylesheets'=>$count('//link[translate(@rel,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="stylesheet"]'),'inline_scripts'=>$count('//script[not(@src)]'),'images'=>$out['images'],'lazy_images'=>$count('//img[translate(@loading,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="lazy"]'),'images_missing_dimensions'=>$count('//img[not(@width) or not(@height) or normalize-space(@width)="" or normalize-space(@height)=""]'));

        $out['open_graph']=$count('//meta[@property="og:title" and string-length(normalize-space(@content))>0]')>0;
        $out['og_description']=$count('//head/meta[@property="og:description" and string-length(normalize-space(@content))>0]')>0;
        $out['og_image']=$count('//head/meta[@property="og:image" and string-length(normalize-space(@content))>0]')>0;
        $out['schema']=$count('//script[@type="application/ld+json" and string-length(normalize-space(.))>0]')>0;
        $schema_nodes=$x->query('//script[@type="application/ld+json"]');
        foreach($schema_nodes as $schema_node){json_decode(trim($schema_node->textContent),true);if(json_last_error()!==JSON_ERROR_NONE){$out['issues'][]='Invalid JSON-LD syntax; review';break;}}
        if(!$out['noindex']&&strlen($html)<self::LIMIT)$out['score']=array('passed'=>array_sum(array((int)($out['title']!==''),(int)$out['description'],(int)$out['canonical'],(int)$out['viewport'],(int)$out['open_graph'],(int)$out['og_description'],(int)$out['og_image'],(int)($out['h1']===1))),'total'=>8);
        if($out['title']==='')$out['issues'][]='Missing title';
        if(!$out['description'])$out['issues'][]='Missing meta description';
        if($out['h1']!==1)$out['issues'][]='Review heading structure: '.(int)$out['h1'].' H1 headings';
        if(!$out['lang'])$out['issues'][]='Missing HTML language';
        if(!$out['viewport'])$out['issues'][]='Missing viewport';
        if(!$out['canonical'])$out['issues'][]='Missing or multiple canonical tags';
        if($out['noindex'])$out['issues'][]='Noindex signal; confirm this is intentional';
        if($out['missing_alt']>0)$out['issues'][]=$out['missing_alt'].' images missing alt attribute';
        if(!$out['open_graph'])$out['issues'][]='Open Graph title not detected';
        if(!$out['og_description'])$out['issues'][]='Open Graph description not detected';
        if(!$out['og_image'])$out['issues'][]='Open Graph image not detected';
        if($out['blank_alt']>0)$out['issues'][]=$out['blank_alt'].' empty alt attributes; review decorative vs informative images';
        if(!$out['schema'])$out['issues'][]='JSON-LD structured data not detected';
        if($expected!==''&&!in_array($expected,$out['ids'],true))$out['issues'][]='Expected tag not found in initial HTML; runtime Tag Assistant check required';
        if(strlen($html)>=self::LIMIT)$out['issues'][]='HTML may be truncated; results incomplete';
        return $out;
    }
    static function xml_info($xml){
        if(!is_string($xml)||$xml===''||stripos($xml,'<!DOCTYPE')!==false||!class_exists('DOMDocument'))return array('type'=>'invalid/unavailable','entries'=>0);
        $d=new DOMDocument();$prev=libxml_use_internal_errors(true);
        try{$ok=$d->loadXML($xml,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}
        finally{libxml_clear_errors();libxml_use_internal_errors($prev);}
        if(!$ok||!$d->documentElement)return array('type'=>'invalid/unavailable','entries'=>0);
        $type=$d->documentElement->localName;
        if(!in_array($type,array('sitemapindex','urlset'),true))return array('type'=>'unexpected XML','entries'=>0);
        return array('type'=>$type,'entries'=>$d->getElementsByTagName('loc')->length);
    }
    private static function auth($a){if(!current_user_can(self::CAP))wp_die('Access denied.','',array('response'=>403));if(($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('POST required.','',array('response'=>405));check_admin_referer($a);}
    private static function state(){ $r=get_option(self::OPTION,array());return is_array($r)?$r:array();}
    private static function done(){wp_safe_redirect(admin_url('tools.php?page='.self::PAGE));exit;}
    private static function lock(){
        $old=(int)get_option(self::LOCK,0);
        if($old && time()-$old>120) delete_option(self::LOCK);
        if(!add_option(self::LOCK,time(),'','no'))wp_die('Another audit batch is running. Please wait.','',array('response'=>409));
    }
    static function start(){
        self::auth('ss_website_start');
        $id=isset($_POST['expected'])&&is_string($_POST['expected'])?strtoupper(trim(wp_unslash($_POST['expected']))):'';
        if($id!==''&&!preg_match('/^(?:G-[A-Z0-9]{6,20}|GTM-[A-Z0-9]{4,20}|GT-[A-Z0-9]{4,20})$/D',$id))wp_die('Invalid tracking ID.','',array('response'=>400));
        self::lock();
        try{
            $q=new WP_Query(array('post_type'=>'page','post_status'=>'publish','posts_per_page'=>self::MAX_PAGES,'fields'=>'ids','orderby'=>'ID','order'=>'ASC','no_found_rows'=>false,'ignore_sticky_posts'=>true));
            $ids=array_map('intval',$q->posts);
            update_option(self::OPTION,array('queue'=>$ids,'total'=>(int)$q->found_posts,'checked'=>array(),'expected'=>$id,'started'=>gmdate('c'),'sitemaps'=>self::state()['sitemaps']??array()),false);
        }finally{delete_option(self::LOCK);}
        self::done();
    }
    static function next_batch(){
        self::auth('ss_website_next');self::process_batch();self::done();
    }
    static function ajax_batch(){
        if(!current_user_can(self::CAP))wp_send_json_error(array('message'=>'Access denied'),403);
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_send_json_error(array('message'=>'POST required'),405);
        check_ajax_referer('ss_website_run_batch','nonce');
        self::process_batch();$s=self::state();wp_send_json_success(array('checked'=>count((array)($s['checked']??array())),'total'=>count((array)($s['queue']??array()))));
    }
    private static function process_batch(){
        self::lock();
        try{
            $s=self::state();$q=(array)($s['queue']??array());$checked=(array)($s['checked']??array());
            foreach(array_slice($q,count($checked),2) as $id){
                $p=get_post($id);$url=$p?get_permalink($id):'';
                $skip=!$p||$p->post_type!=='page'||$p->post_status!=='publish'||$p->post_password!==''||!self::safe_url($url,home_url('/'));
                if(function_exists('wc_get_page_id')&&in_array($id,array(wc_get_page_id('cart'),wc_get_page_id('checkout'),wc_get_page_id('myaccount')),true))$skip=true;
                $row=array('title'=>$p?wp_html_excerpt($p->post_title,100,''):'Missing page','url'=>is_string($url)?$url:'','status'=>null,'ms'=>null,'bytes'=>null,'issues'=>array(),'ids'=>array());
                if($skip){$row['issues'][]='Excluded protected, removed or non-public route';}
                else{
                    $f=self::fetch($url);$row['status']=$f['status'];$row['ms']=$f['ms'];$row['bytes']=strlen($f['body']);
                    if($f['status']===200){$a=self::analyze($f['body'],$s['expected']??'',$url,$f['robots']);$row['issues']=$a['issues'];$row['ids']=$a['ids'];$row['seo']=$a;if($f['ms']>1500)$row['issues'][]='Server fetch took over 1.5 seconds (review; not a Core Web Vital)';}
                    else $row['issues'][]=$f['error']?:'Non-200 HTTP status; review redirect or unavailable page';
                }
                $checked[(string)$id]=$row;
            }
            $s['checked']=$checked;$s['updated']=gmdate('c');update_option(self::OPTION,$s,false);
        }finally{delete_option(self::LOCK);}
    }
    static function sitemap(){
        self::auth('ss_website_sitemap');self::lock();
        try{
            $s=self::state();$out=array();
            foreach(array('wp-sitemap.xml','sitemap_index.xml','sitemap.xml','robots.txt') as $path){
                $f=self::fetch(home_url('/'.$path));$r=array('status'=>$f['status'],'ms'=>$f['ms'],'error'=>$f['error']);
                if($path==='robots.txt'&&$f['status']===200){$r['sitemap_directives']=preg_match_all('/^\s*Sitemap\s*:/mi',$f['body']);$r['global_disallow']=(bool)preg_match('/^\s*Disallow\s*:\s*\/\s*$/mi',$f['body']);}
                elseif($f['status']===200)$r+=self::xml_info($f['body']);
                $out[$path]=$r;
            }
            $s['sitemaps']=$out;$s['sitemap_checked']=gmdate('c');update_option(self::OPTION,$s,false);
        }finally{delete_option(self::LOCK);}
        self::done();
    }
    static function screen(){
        if(!current_user_can(self::CAP))wp_die('Access denied.','',array('response'=>403));
        $s=self::state();$rows=(array)($s['checked']??array());$queue=(array)($s['queue']??array());$total=(int)($s['total']??0);
        echo '<div class="wrap"><h1>SparkSprint Website Manager</h1><p>Audits public published WordPress pages only. No edits, no external crawling or visitor data. HTTP duration is a server-side fetch time, not Lighthouse or Core Web Vitals. Tag detection uses initial HTML, not JavaScript execution. Google Search Console and Tag Assistant are needed for true indexing and event delivery.</p><h2>Page audit</h2>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_website_start">';wp_nonce_field('ss_website_start');
        printf('<label>Expected tracking ID <input name="expected" value="%s" placeholder="GTM-XXXXXXXX" maxlength="24"></label> ',esc_attr($s['expected']??''));submit_button('Start / replace audit','secondary','submit',false);echo '</form>';
        if(isset($s['started'])){
            printf('<p>Checked %d/%d selected pages; %d published pages total. %s</p>',count($rows),count($queue),$total,$total>self::MAX_PAGES?'Scope capped at 1000 pages; remaining pages not audited.':'');
            printf('<progress max="%d" value="%d"></progress>',max(1,count($queue)),count($rows));
            if(count($rows)<count($queue)){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_website_next">';wp_nonce_field('ss_website_next');submit_button('Check next 2 pages','primary','submit',false);echo '</form>';printf('<button type="button" class="button button-primary" id="ss-website-run" data-endpoint="%s" data-nonce="%s" data-checked="%d" data-total="%d">Run remaining pages</button> <button type="button" class="button" id="ss-website-stop" disabled>Pause after current batch</button><p id="ss-website-status" role="status" aria-live="polite"></p>',esc_url(admin_url('admin-ajax.php')),esc_attr(wp_create_nonce('ss_website_run_batch')),count($rows),count($queue));}
            else echo '<p>Selected audit complete.</p>';
        }
        $issue_pages=0;foreach($rows as $r)if(!empty($r['issues']))++$issue_pages;
        printf('<p>Pages with findings or exclusions: %d. WordPress site visibility: %s.</p>',$issue_pages,get_option('blog_public')?'Public setting enabled':'Search engine visibility discouraged');
        $passed=0;$possible=0;$scores=0;$times=array();$titles=array();$descriptions=array();
        foreach($rows as $r){
            $a=$r['seo']??array();$score=$a['score']??null;
            if(is_array($score)&&($score['total']??0)===8){$passed+=(int)$score['passed'];$possible+=8;$scores++;}
            if(($r['status']??null)===200&&is_numeric($r['ms']??null))$times[]=(int)$r['ms'];
            if(!empty($a['title']))$titles[strtolower(trim($a['title']))][]=($r['title']??'Page');
            if(!empty($a['description_text']))$descriptions[strtolower(trim($a['description_text']))][]=($r['title']??'Page');
        }
        sort($times);$n=count($times);$median=$n?($n%2?$times[intdiv($n,2)]:round(($times[intdiv($n,2)-1]+$times[intdiv($n,2)])/2)):null;
        printf('<p><strong>Metadata checklist:</strong> %s. %d/%d checks, %d eligible audited pages. Noindex, excluded and legacy/unparsed pages do not count. Eight equally weighted fields; not a Lighthouse or Google ranking score.</p>',esc_html($possible?round(100*$passed/$possible).'/100':'Not measured'),$passed,$possible,$scores);
        printf('<p>Median successful HTML fetch: %s; last audit update: %s.</p>',esc_html($median===null?'Not measured':$median.' ms'),esc_html($s['updated']??'Not measured'));
        foreach(array('Duplicate title'=>$titles,'Duplicate description'=>$descriptions) as $label=>$groups)foreach($groups as $group)if(count($group)>1)echo '<p>'.esc_html($label.': '.implode(', ',$group)).'</p>';
        echo '<table class="widefat striped"><thead><tr><th>Page</th><th>HTTP</th><th>Fetch ms</th><th>HTML bytes</th><th>Checklist</th><th>Tag IDs</th><th>Findings</th></tr></thead><tbody>';
        foreach($rows as $r){
            $url=$r['url']??'';$label=$r['title']??'Page';echo '<tr><td>';
            if(self::safe_url($url,home_url('/')))printf('<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',esc_url($url),esc_html($label));else echo esc_html($label);
            printf('</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',esc_html((string)($r['status']??'—')),esc_html((string)($r['ms']??'—')),esc_html((string)($r['bytes']??'—')),esc_html(isset($r['seo']['score']['passed'])?$r['seo']['score']['passed'].'/8':'—'),esc_html(implode(', ',(array)($r['ids']??array()))?:'—'),esc_html(implode('; ',(array)($r['issues']??array()))?:'No findings from these checks'));
        }
        echo '</tbody></table><h2>Sitemap and robots.txt</h2><p>Checks standard sitemap endpoints; a sitemap index counts child maps, not unique indexed pages. Google indexing is not inferred from sitemap presence.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_website_sitemap">';wp_nonce_field('ss_website_sitemap');submit_button('Check sitemap and robots','secondary','submit',false);echo '</form><ul>';
        foreach((array)($s['sitemaps']??array()) as $name=>$r)printf('<li>%s — HTTP %s; %s</li>',esc_html($name),esc_html((string)($r['status']??'Unknown')),esc_html(isset($r['type'])?$r['type'].' / '.$r['entries'].' loc entries':(isset($r['sitemap_directives'])?'Sitemap directives: '.$r['sitemap_directives'].'; root Disallow rule present: '.($r['global_disallow']?'yes (review agent scope)':'no'):$r['error'])));
        echo '</ul><p><a href="https://search.google.com/search-console/" target="_blank" rel="noopener noreferrer">Google Search Console</a> | <a href="https://pagespeed.web.dev/" target="_blank" rel="noopener noreferrer">PageSpeed Insights</a> | <a href="https://tagassistant.google.com/" target="_blank" rel="noopener noreferrer">Tag Assistant</a></p></div>';
    }
}
SparkSprint_Website_Manager::boot();
