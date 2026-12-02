<?php
/**
 * Plugin Name: SparkSprint Website Manager
 * Description: Administrator-only published-page technical SEO, sitemap and basic performance reports.
 * Version: 0.5.8
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 */
defined('ABSPATH') || exit;
require_once __DIR__.'/includes/ai-readiness.php';
require_once __DIR__.'/includes/indexing-controls.php';
require_once __DIR__.'/includes/operational-audit.php';
require_once __DIR__.'/includes/health-center.php';
require_once __DIR__.'/includes/audit-fixes.php';
require_once __DIR__.'/includes/report-history.php';
require_once __DIR__.'/includes/report-html.php';
require_once __DIR__.'/includes/dashboard-access.php';
require_once __DIR__.'/includes/screenshot-pdf.php';

final class SparkSprint_Website_Manager {
    const VERSION='0.5.8';
    const CAP='manage_options';
    const PAGE='sparksprint-website-manager';
    const OPTION='sparksprint_website_audit_v1';
    const LOCK='sparksprint_website_audit_lock_v1';
    const LIMIT=1048576;
    const MAX_PAGES=1000;
    static function boot(){
        SparkSprint_Dashboard_Access::boot();
        SparkSprint_Indexing_Controls::boot();
        SparkSprint_Screenshot_PDF::boot();
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_post_ss_website_start',array(__CLASS__,'start'));
        add_action('admin_post_ss_website_next',array(__CLASS__,'next_batch'));
        add_action('admin_post_ss_website_sitemap',array(__CLASS__,'sitemap'));
        add_action('wp_ajax_ss_website_run_batch',array(__CLASS__,'ajax_batch'));
        add_action('admin_post_ss_website_export',array(__CLASS__,'export'));
        add_action('admin_post_ss_website_fix',array(__CLASS__,'fix'));
        add_action('admin_post_ss_website_snapshot',array(__CLASS__,'snapshot_report'));
        add_action('admin_post_ss_website_pdf',array(__CLASS__,'pdf_report'));
        add_action('wp_enqueue_scripts',array(__CLASS__,'portal_assets'));
        add_action('admin_enqueue_scripts',array(__CLASS__,'assets'));
    }
    private static function enqueue(){
        wp_enqueue_style('ss-website-health',plugins_url('assets/health-center.css',__FILE__),array(),self::VERSION);
        wp_enqueue_style('ss-website-audit',plugins_url('assets/audit.css',__FILE__),array(),self::VERSION);
        wp_enqueue_script('ss-website-audit',plugins_url('assets/audit.js',__FILE__),array(),self::VERSION,true);
    }
    static function assets($hook){if(in_array($hook,array('tools_page_'.self::PAGE,'tools_page_sparksprint-website-performance'),true))self::enqueue();}
    static function portal_assets(){if(current_user_can(self::CAP)&&is_callable(array('SparkSprint_Portal','is_portal_request'))&&SparkSprint_Portal::is_portal_request())self::enqueue();}
    static function menu(){add_management_page('SparkSprint Website Manager','SS Website Manager',self::CAP,self::PAGE,array(__CLASS__,'screen'));add_management_page('SparkSprint Website Performance','SS Website Performance',self::CAP,'sparksprint-website-performance',array(__CLASS__,'performance_screen'));}
    static function performance_screen(){if(!current_user_can(self::CAP))wp_die('Access denied.','',array('response'=>403));echo '<div class="wrap">';self::render_performance_report();echo '</div>';}
    /** Aggregate only persisted results, with exclusions/missing measurements explicit. */
    static function performance_summary($state){
        $rows=(array)($state['checked']??array());$times=array();$pass=0;$possible=0;$healthy=0;$failed=0;$excluded=0;$findings=0;$eligible=0;$other2=0;$redirect=0;$notfound=0;$other4=0;$server=0;$unavailable=0;$other=0;
        foreach($rows as $row){
            if(!empty($row['issues']))$findings++;
            if(($row['status']??null)===200){
                $healthy++;
                if(is_numeric($row['ms']??null))$times[]=(int)$row['ms'];
                $score=$row['seo']['score']??null;
                if(is_array($score)&&($score['total']??null)===8){$pass+=max(0,min(8,(int)($score['passed']??0)));$possible+=8;$eligible++;}
            }elseif(($row['status']??null)===null&&($row['ms']??null)===null)$excluded++;
            else {
                $failed++;$status=(int)($row['status']??0);
                if(!$status)$unavailable++;
                elseif($status>=200&&$status<300)$other2++;
                elseif($status>=300&&$status<400)$redirect++;
                elseif($status===404)$notfound++;
                elseif($status>=400&&$status<500)$other4++;
                elseif($status>=500&&$status<600)$server++;
                else $other++;
            }
        }
        sort($times);$n=count($times);$median=$n?($n%2?$times[intdiv($n,2)]:round(($times[intdiv($n,2)-1]+$times[intdiv($n,2)])/2)):null;
        $selected=count((array)($state['queue']??array()));$checked=count($rows);
        return array('checked'=>$checked,'selected'=>$selected,'total'=>(int)($state['total']??0),'http_ok'=>$healthy,'http_failed'=>$failed,'other2xx'=>$other2,'redirects'=>$redirect,'notfound'=>$notfound,'other4xx'=>$other4,'server5xx'=>$server,'unavailable'=>$unavailable,'other_status'=>$other,'excluded'=>$excluded,'findings'=>$findings,'eligible'=>$eligible,'checks_passed'=>$pass,'checks_total'=>$possible,'score'=>$possible?(int)round(100*$pass/$possible):null,'median_ms'=>$median===null?null:(int)$median,'slowest_ms'=>$n?max($times):null,'timed_pages'=>$n,'progress'=>$selected?(int)round(100*min($selected,$checked)/$selected):null,'started'=>$state['started']??null,'updated'=>$state['updated']??null,'sitemap_checked'=>$state['sitemap_checked']??null);
    }
    private static function controls($state,$summary){
        echo '<div class="sswa-controls"><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_website_start"><input type="hidden" name="return_view" value="performance">';wp_nonce_field('ss_website_start');
        printf('<label>Expected Google tag (optional) <input name="expected" value="%s" maxlength="24" placeholder="GTM-XXXXXXXX"></label> ',esc_attr($state['expected']??''));
        echo '<label>Content scope <select name="scope"><option value="pages">Pages only</option><option value="all">Pages, articles and products</option></select></label> <button class="button button-primary sswa-button">Start new page audit</button> <button name="run_full" value="1" class="button">Start &amp; run full audit (pages + sitemap)</button></form>';
        if($summary['checked']<$summary['selected']){
            printf('<button type="button" class="button button-primary sswa-button" id="ss-website-run" data-endpoint="%s" data-nonce="%s" data-checked="%d" data-total="%d">Run remaining pages</button> <button type="button" class="button" id="ss-website-stop" disabled>Pause after current batch</button>',esc_url(admin_url('admin-ajax.php')),esc_attr(wp_create_nonce('ss_website_run_batch')),$summary['checked'],$summary['selected']);
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_website_next"><input type="hidden" name="return_view" value="performance">';wp_nonce_field('ss_website_next');echo '<button class="button">Check next 2 pages</button></form>';
        }
        echo '<form method="post" data-sswa-sitemap-form action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_website_sitemap"><input type="hidden" name="return_view" value="performance">';wp_nonce_field('ss_website_sitemap');echo '<button class="button">Check sitemap and robots</button></form>';
        if($summary['checked']||!empty($state['sitemaps'])){
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_website_export">';wp_nonce_field('ss_website_export');
            echo '<button name="format" value="html" class="button">Download full HTML report</button> <button name="format" value="csv" class="button">Download CSV</button></form>';
        }
        echo '</div><p id="ss-website-status" class="sswa-status" role="status" aria-live="polite"></p>';
    }
    private static function full_run_receipt(){
        $token=isset($_GET['ss_run'])&&is_string($_GET['ss_run'])?wp_unslash($_GET['ss_run']):'';
        if(!preg_match('/^[a-f0-9-]{36}$/D',$token))return false;
        $key='sswa_run_'.get_current_user_id();$stored=get_transient($key);
        return is_string($stored)&&hash_equals($stored,$token)&&delete_transient($key);
    }
    static function render_performance_report(){
        if(!current_user_can(self::CAP))return;
        $state=self::state();$m=self::performance_summary($state);
        $rows=array_values(array_filter((array)($state['checked']??array()),static function($r){return ($r['status']??null)===200 && is_array($r['seo']['performance']??null);}));
        usort($rows,static function($a,$b){return ((int)($b['ms']??0))<=>((int)($a['ms']??0));});
        echo '<section class="ssrd-card sswa-dashboard" id="ss-website-performance"'.(self::full_run_receipt()?' data-sswa-auto-run="1"':'').'><header class="sswa-hero"><div><span class="sswa-eyebrow">Website health center</span><h2>Website performance report</h2><p>Measured server-side HTML fetch duration and HTML resource references. Not a browser PageSpeed, Lighthouse, Core Web Vitals, TTFB, or Google ranking score.</p></div><div class="sswa-timestamp"><strong>Last page audit update</strong><span data-sswa="updated">'.esc_html($m['updated']??'Not measured').'</span><small>UTC · saved measurements</small></div></header>';
        echo '<div class="sswa-grid"><article class="sswa-widget"><h3>SEO metadata checklist</h3><svg class="sswa-gauge" viewBox="0 0 220 127" role="img" aria-label="Eight-field SEO metadata score gauge"><path d="M20 110 A90 90 0 0 1 200 110" pathLength="100" class="sswa-gauge-track"/><path d="M20 110 A90 90 0 0 1 200 110" pathLength="100" class="sswa-gauge-score" data-sswa-gauge="score" stroke-dasharray="'.esc_attr(($m['score']??0).' 100').'"/><text x="13" y="126">0</text><text x="190" y="126">100</text></svg><strong class="sswa-value" data-sswa="score">'.esc_html($m['score']===null?'Not measured':$m['score'].'/100').'</strong><small><span data-sswa="checks_passed">'.(int)$m['checks_passed'].'</span>/<span data-sswa="checks_total">'.(int)$m['checks_total'].'</span> checks · <span data-sswa="eligible">'.(int)$m['eligible'].'</span> eligible pages</small></article>';
        echo '<article class="sswa-widget"><h3>Median successful HTML fetch</h3><strong class="sswa-value" data-sswa="median_ms">'.esc_html($m['median_ms']===null?'Not measured':number_format_i18n($m['median_ms']).' ms').'</strong><small>Server HTTP transaction; not TTFB</small><div class="sswa-metricline">Slowest successful <b data-sswa="slowest_ms">'.esc_html($m['slowest_ms']===null?'Not measured':number_format_i18n($m['slowest_ms']).' ms').'</b></div><div class="sswa-metricline">Measured pages <b data-sswa="timed_pages">'.(int)$m['timed_pages'].'</b></div></article>';
        echo '<article class="sswa-widget"><h3>Audit coverage</h3><strong class="sswa-value"><span data-sswa="checked">'.(int)$m['checked'].'</span>/<span data-sswa="selected">'.(int)$m['selected'].'</span></strong><small>Selected content checked (including exclusions)</small><progress aria-label="Audit progress" data-sswa-progress max="'.max(1,$m['selected']).'" value="'.min($m['checked'],max(1,$m['selected'])).'"></progress><small>Public content selected at start: '.(int)$m['total'].($m['total']>self::MAX_PAGES?' (capped at 1,000 selected)':'').'</small></article></div>';
        echo '<div class="sswa-counts"><div><span>HTTP 200 responses</span><b data-sswa="http_ok">'.(int)$m['http_ok'].'</b></div><div><span>Failed / non-200</span><b data-sswa="http_failed">'.(int)$m['http_failed'].'</b></div><div><span>Excluded routes</span><b data-sswa="excluded">'.(int)$m['excluded'].'</b></div><div><span>Pages with findings</span><b data-sswa="findings">'.(int)$m['findings'].'</b></div></div>';
        echo '<h3>HTTP response status</h3><p>Counts come only from selected published pages. Redirects are not followed; fetch failures may include timeouts.</p><div class="sswa-counts sswa-http">';
        foreach(array('HTTP 200'=>'http_ok','Other 2xx'=>'other2xx','3xx redirect'=>'redirects','404 not found'=>'notfound','Other 4xx'=>'other4xx','5xx server error'=>'server5xx','Fetch unavailable'=>'unavailable','Other response'=>'other_status') as $label=>$key)printf('<div><span>%s</span><b data-sswa="%s">%d</b></div>',esc_html($label),esc_attr($key),(int)$m[$key]);
        echo '</div>';
        self::controls($state,$m); SparkSprint_Screenshot_PDF::link(); SparkSprint_Report_History::render($state);
        echo '<section class="sswa-widget"><h3>Visual audit center</h3><p>All sections reflect the saved evidence. Refresh the page after an audit completes to update these visuals.</p><div class="ssv-overview">';
        foreach(SparkSprint_Report_History::sections($state) as $name=>$table){
            echo '<article class="ssv-panel"><h3>'.esc_html($name).'</h3>'.SparkSprint_Report_HTML::visual($name,$table);
            SparkSprint_Report_History::download_form('',$name);echo '</article>';
        }
        echo '</div></section>';
        echo '<h3>Page-level measurements</h3><p>Results are sorted by slowest successful fetch. Reload after a batch for the full updated table. <a href="'.esc_url(admin_url('tools.php?page='.self::PAGE)).'">Full SEO findings</a> · <a href="https://pagespeed.web.dev/" target="_blank" rel="noopener noreferrer">Mobile and desktop PageSpeed Insights</a> · <a href="'.esc_url(admin_url('tools.php?page=sparksprint-google-pagespeed')).'">Run and save Google lab results</a></p>';
        self::render_performance_table($rows);
        SparkSprint_Website_Health_Center::render($state); SparkSprint_AI_Readiness::render($state); SparkSprint_Indexing_Controls::render(); self::render_link_findings($state); if(class_exists('SparkSprint_Indexing_Evidence'))SparkSprint_Indexing_Evidence::render();
        echo '<h3>HTTP failures and exclusions</h3><div class="sswa-table"><table><thead><tr><th>Page</th><th>HTTP</th><th>Fetch ms</th><th>Finding</th></tr></thead><tbody>';
        $errors=0;foreach((array)($state['checked']??array()) as $row){if(($row['status']??null)===200)continue;$errors++;
            printf('<tr><th scope="row">%s</th><td>%s</td><td>%s</td><td>%s</td></tr>',esc_html($row['title']??'Page'),esc_html((string)($row['status']??'Not measured')),esc_html((string)($row['ms']??'—')),esc_html(implode('; ',(array)($row['issues']??array()))));
        }
        if(!$errors)echo '<tr><td colspan="4">No recorded non-200 or excluded rows in saved results.</td></tr>';
        echo '</tbody></table></div>';
        echo '<h3>Sitemap and robots.txt</h3><p>Last checked: '.esc_html($m['sitemap_checked']??'Not measured').'. A sitemap index counts child maps, not Google-indexed pages.</p><ul>';
        foreach((array)($state['sitemaps']??array()) as $name=>$r)printf('<li>%s — HTTP %s; %s</li>',esc_html($name),esc_html((string)($r['status']??'Unavailable')),esc_html(isset($r['type'])?$r['type'].' / '.$r['entries'].' loc entries':(isset($r['sitemap_directives'])?'Sitemap directives: '.$r['sitemap_directives'].'; root Disallow: '.($r['global_disallow']?'yes (review scope)':'no'):$r['error'])));
        if(empty($state['sitemaps']))echo '<li>No saved sitemap checks yet.</li>';
        echo '</ul>';
        echo '<h3>Optimization backlog</h3><ol><li>Measure repeat requests and server cache safely; exclude logged-in, account and payment pages.</li><li>Optimize large images, specify width/height and lazy-load below-fold media; do not delay the hero.</li><li>Review unused CSS and scripts, font loading and unnecessary tracking. Regression-test forms and navigation.</li><li>Verify mobile and desktop Lighthouse plus available field data before and after.</li></ol></section>';
    }
    private static function render_performance_table($rows){
        echo '<div class="sswa-table"><table class="widefat striped ssrd-table"><thead><tr><th>Page</th><th>HTML fetch ms</th><th>HTML bytes</th><th>Scripts / CSS</th><th>Images / lazy</th><th>Missing dimensions</th><th>Suggested review</th></tr></thead><tbody>';
        foreach($rows as $row){
            $p=$row['seo']['performance'];$review=array();
            if((int)$row['ms']>1500)$review[]='Server response and cache';
            if((int)$p['stylesheets']>20||(int)$p['scripts']>20)$review[]='Unused CSS/JS and third-party overhead';
            if((int)$p['images_missing_dimensions']>0)$review[]='Image dimensions and layout shift';
            if((int)$p['images']>5 && (int)$p['lazy_images']<2)$review[]='Below-fold lazy loading; prioritize hero';
            printf('<tr><th scope="row">%s</th><td>%d</td><td>%d</td><td>%d / %d</td><td>%d / %d</td><td>%d</td><td>%s</td></tr>',esc_html($row['title']??'Page'),(int)$row['ms'],(int)$row['bytes'],(int)$p['scripts'],(int)$p['stylesheets'],(int)$p['images'],(int)$p['lazy_images'],(int)$p['images_missing_dimensions'],esc_html(implode('; ',$review)?:'No threshold findings; measure browser metrics'));
        }
        if(!$rows)echo '<tr><td colspan="7">No measured performance rows yet. Run the page audit.</td></tr>';
        echo '</tbody></table></div>';
    }
    static function link_findings($state){
        $rows=array(array('Source page','Destination path','Observed HTTP status','Evidence'));$by_path=array();
        foreach((array)($state['checked']??array()) as $r)if(self::public_page_url($r['url']??'',home_url('/'))&&is_numeric($r['status']??null)){$path=wp_parse_url($r['url'],PHP_URL_PATH)?:'/';$by_path[rtrim($path,'/')?:'/']=(int)$r['status'];}
        $matched=0;$unknown=0;
        foreach((array)($state['checked']??array()) as $r)foreach((array)($r['seo']['link_paths']??array()) as $path){
            if(!is_string($path))continue;$key=rtrim($path,'/')?:'/';if(!isset($by_path[$key])){$unknown++;continue;}$matched++;$status=$by_path[$key];if($status>=300&&count($rows)<501)$rows[]=array($r['title']??'Page',$path,$status,'Same-origin destination in selected audit');
        }
        if(count($rows)===1)$rows[]=array('Summary','', '', $matched.' linked destinations matched; '.$unknown.' not checked; no matching non-2xx finding');
        else $rows[]=array('Summary','','',$matched.' linked destinations matched; '.$unknown.' not checked; up to 500 findings shown');
        return $rows;
    }
    static function render_link_findings($state){
        echo '<section class="sswa-widget"><h3>Internal link status</h3><p>Only destinations already checked by this audit are compared. External, relative and unmeasured destinations are not asserted healthy.</p><div class="sswa-table"><table class="widefat striped"><thead><tr>'; $rows=self::link_findings($state);
        foreach(array_shift($rows) as $cell)echo '<th scope="col">'.esc_html($cell).'</th>';echo '</tr></thead><tbody>';foreach($rows as $row){echo '<tr>';foreach($row as $cell)echo '<td>'.esc_html((string)$cell).'</td>';echo '</tr>';}echo '</tbody></table></div></section>';
    }
    static function export_rows($state){
        $out=array(array('Page','URL','HTTP','HTML fetch ms','HTML bytes','Metadata checklist passed','Metadata checklist total','External scripts','Inline scripts','Stylesheets','Images','Lazy images','Images missing dimensions','Missing alt','Blank alt','Noindex','Tag IDs','Findings'));
        foreach((array)($state['checked']??array()) as $r){
            $seo=$r['seo']??array();$p=$seo['performance']??array();
            $out[]=array($r['title']??'Page',self::public_page_url($r['url']??'',home_url('/'))?$r['url']:'', $r['status']??'', $r['ms']??'', $r['bytes']??'', $seo['score']['passed']??'', $seo['score']['total']??'', $p['scripts']??'', $p['inline_scripts']??'', $p['stylesheets']??'', $p['images']??'', $p['lazy_images']??'', $p['images_missing_dimensions']??'', $seo['missing_alt']??'', $seo['blank_alt']??'', isset($seo['noindex'])?($seo['noindex']?'Yes':'No'):'', implode(', ',(array)($r['ids']??array())),implode('; ',(array)($r['issues']??array())));
        }
        return $out;
    }
    /** Treat data as text in spreadsheets, including values starting with tabs or formula operators. */
    static function csv_cell($value){
        return is_string($value)&&preg_match('/^(?:[\s\x00-\x1f]*[=+@-]|[\t\r\n])/',$value)?"'".$value:$value;
    }
    static function export(){
        self::auth('ss_website_export');$s=self::state();$m=self::performance_summary($s);
        if(!$m['checked']&&empty($s['sitemaps']))wp_die('No audit results to download.','',array('response'=>400));
        $format=isset($_POST['format'])&&is_string($_POST['format'])?sanitize_key(wp_unslash($_POST['format'])):'';
        if(!in_array($format,array('csv','html'),true))wp_die('Invalid report format.','',array('response'=>400));
        nocache_headers();header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment; filename="sparksprint-audit-'.gmdate('Y-m-d').'.'.$format.'"');
        $summary=array('Page audit started UTC'=>$m['started']??'Not measured','Page audit last updated UTC'=>$m['updated']??'Not measured','Scope status'=>$m['checked']<$m['selected']?'Partial':'Selected pages complete','Selected pages'=>$m['selected'],'Checked pages'=>$m['checked'],'Public content at start'=>$m['total'],'HTTP 200'=>$m['http_ok'],'Failed / non-200'=>$m['http_failed'],'Other 2xx'=>$m['other2xx'],'3xx redirect'=>$m['redirects'],'404 not found'=>$m['notfound'],'Other 4xx'=>$m['other4xx'],'5xx server error'=>$m['server5xx'],'Fetch unavailable (may include timeout)'=>$m['unavailable'],'Other response'=>$m['other_status'],'Excluded'=>$m['excluded'],'Metadata checklist'=>$m['score']===null?'Not measured':$m['score'].'/100','Checklist checks passed / total'=>$m['checks_passed'].'/'.$m['checks_total'],'Median successful HTML fetch ms'=>$m['median_ms']??'Not measured','Slowest successful HTML fetch ms'=>$m['slowest_ms']??'Not measured','Sitemap last checked UTC'=>$m['sitemap_checked']??'Not measured','Methodology'=>'Same-origin server-side HTTP HTML fetch and static checks; not full browser loading, TTFB, Core Web Vitals or Lighthouse.');
        $maps=array(array('Endpoint','HTTP','Fetch ms','Type','Entries','Sitemap directives','Root Disallow rule (review agent scope)','Error'));
        foreach((array)($s['sitemaps']??array()) as $name=>$r)$maps[]=array($name,$r['status']??'',$r['ms']??'',$r['type']??'',$r['entries']??'',$r['sitemap_directives']??'',isset($r['global_disallow'])?($r['global_disallow']?'Yes':'No'):'',$r['error']??'');
        $rows=self::export_rows($s);$health=SparkSprint_Website_Health_Center::report_rows($s);$ai=SparkSprint_AI_Readiness::rows($s);$links=self::link_findings($s);$activity=SparkSprint_AI_Readiness::activity_rows();
        if($format==='csv'){
            header('Content-Type: text/csv; charset=UTF-8');$fp=fopen('php://output','w');
            foreach($summary as $key=>$value)fputcsv($fp,array_map(array(__CLASS__,'csv_cell'),array($key,$value)),',','"','');
            fputcsv($fp,array(),',','"','');foreach($rows as $row)fputcsv($fp,array_map(array(__CLASS__,'csv_cell'),$row),',','"','');
            fputcsv($fp,array(),',','"','');foreach($maps as $row)fputcsv($fp,array_map(array(__CLASS__,'csv_cell'),$row),',','"','');
            foreach(array($health,$ai,$links,$activity,SparkSprint_Report_History::benchmark_rows($s),SparkSprint_Report_History::indexing_rows(),SparkSprint_Indexing_Controls::report_rows()) as $table){fputcsv($fp,array(),',','"','');foreach($table as $row)fputcsv($fp,array_map(array(__CLASS__,'csv_cell'),$row),',','"','');}
            fclose($fp);exit;
        }
        self::html_report_headers();
        echo SparkSprint_Report_HTML::render(SparkSprint_Report_History::snapshot($s,'Current evidence'),'All sections');exit;
    }
    private static function html_report_headers(){
        header('Content-Type: text/html; charset=UTF-8');
        $hash=base64_encode(hash('sha256',SparkSprint_Report_HTML::PRINT_SCRIPT,true));
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src data:; script-src 'sha256-".$hash."'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
        header('Referrer-Policy: no-referrer');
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
    static function public_page_url($url,$home){
        return self::safe_url($url,$home)&&SparkSprint_AI_Readiness::public_path(wp_parse_url($url,PHP_URL_PATH)?:'/');
    }
    static function fetch($url){
        if(!self::public_page_url($url,home_url('/')))return array('status'=>null,'ms'=>null,'body'=>'','robots'=>'','error'=>'Excluded URL');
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
        $out['clarity_detected']=(bool)preg_match('~(?:https?:)?//(?:www\.)?clarity\.ms/(?:tag|s)/~i',$html);
        if(!class_exists('DOMDocument')){$out['issues'][]='DOM XML extension unavailable';return $out;}
        $d=new DOMDocument();$prev=libxml_use_internal_errors(true);
        try{$ok=$d->loadHTML($html,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);}
        finally{libxml_clear_errors();libxml_use_internal_errors($prev);}
        if(!$ok){$out['issues'][]='HTML parse failed';return $out;}
        $x=new DOMXPath($d);
        $out['homepage_regression']=SparkSprint_Operational_Audit::homepage($x,home_url('/'),$url,strlen($html)<self::LIMIT);
        $out['page_content_review']=SparkSprint_Operational_Audit::page_content($x,home_url('/'),$url,strlen($html)<self::LIMIT);
        $content_review=$out['page_content_review'];
        if(!empty($content_review['placeholder_occurrences']))$out['issues'][]=(int)$content_review['placeholder_occurrences'].' possible template placeholder occurrences; review public content';
        if(!empty($content_review['service_cards_wrong']))$out['issues'][]=(int)$content_review['service_cards_wrong'].' service card destinations do not match their service; review page links';
        $first=static function($q)use($x){$n=$x->query($q);return $n&&$n->length?$n->item(0):null;};
        $count=static function($q)use($x){$n=$x->query($q);return $n?$n->length:0;};
        $title=$first('//head/title');$out['title']=$title?wp_html_excerpt(trim($title->textContent),180,''):'';
        $desc=$first('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="description"]');
        $out['description']=$desc&&trim($desc->getAttribute('content'))!=='';
        $out['description_text']=$out['description']?wp_html_excerpt(trim($desc->getAttribute('content')),320,''):'';
        $out['h1']=$count('//h1');
        // Source-only advisory evidence for builder-rendered pages, not browser visibility or vendor scores.
        $out['rendered_benchmarks']=null;
        if(strlen($html)<self::LIMIT){
            $main=$first('//main | //*[@role="main"]');
            $root=$main?:$first('//body');
            if($root){
                $text_parts=array();
                $nodes=$x->query('.//text()[not(ancestor::script or ancestor::style or ancestor::noscript or ancestor::template or ancestor::svg or ancestor::nav or ancestor::header or ancestor::footer)]',$root);
                foreach($nodes as $text_node)$text_parts[]=trim($text_node->nodeValue);
                $text=implode(' ',$text_parts);
                $words=preg_match_all('/[\p{L}\p{N}]+/u',$text);
                $out['rendered_benchmarks']=array(
                    'source'=>$main?'Main landmark initial HTML':'Body initial HTML (excluding common navigation blocks)',
                    'approx_words'=>$words===false?null:$words,
                    'h2'=>$count('//h2'),'h3'=>$count('//h3'),
                    'title_chars'=>function_exists('mb_strlen')?mb_strlen($title?trim($title->textContent):'','UTF-8'):null,
                    'description_chars'=>function_exists('mb_strlen')?mb_strlen($desc?trim($desc->getAttribute('content')):'','UTF-8'):null
                );
            }
        }

        if($count('//head/title')>1)$out['issues'][]='Multiple document title tags';
        if($count('//head/meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="description"]')>1)$out['issues'][]='Multiple meta description tags';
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
        $out['link_paths']=array();$out['empty_link_labels']=0;
        foreach($x->query('//body//a[@href]') as $anchor){
            $href=trim($anchor->getAttribute('href'));if($href===''||$href[0]==='#')continue;
            if(trim($anchor->textContent)===''&&trim($anchor->getAttribute('aria-label'))===''&&trim($anchor->getAttribute('title'))===''&&!$x->query('.//img[string-length(normalize-space(@alt))>0]',$anchor)->length)$out['empty_link_labels']++;
            if(substr($href,0,1)==='/'&&substr($href,0,2)!=='//')$href=rtrim(home_url('/'),'/').$href;
            if(self::public_page_url($href,home_url('/'))){$path=wp_parse_url($href,PHP_URL_PATH)?:'/';$out['link_paths'][$path]=true;}
            if(count($out['link_paths'])>=150)break;
        }
        $out['link_paths']=array_keys($out['link_paths']);
        if($out['empty_link_labels']>0)$out['issues'][]=$out['empty_link_labels'].' links without a text or image label; review accessibility';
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
    private static function done(){
        $page=isset($_POST['return_view'])&&$_POST['return_view']==='performance'?'sparksprint-website-performance':self::PAGE;
        $url=admin_url('tools.php?page='.$page);
        if($page==='sparksprint-website-performance'&&($_POST['action']??null)==='ss_website_start'&&($_POST['run_full']??null)==='1'){
            $token=wp_generate_uuid4();
            if(set_transient('sswa_run_'.get_current_user_id(),$token,120))$url=add_query_arg('ss_run',$token,$url);
        }
        wp_safe_redirect($url,303);exit;
    }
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
            SparkSprint_Report_History::capture(self::state(),'Before rerun');
            $scope=($_POST['scope']??'')==='all'?'all':'pages';$types=$scope==='all'?array_values(array_intersect(array('page','post','product'),get_post_types(array('public'=>true),'names'))):array('page');
            $q=new WP_Query(array('post_type'=>$types,'post_status'=>'publish','posts_per_page'=>self::MAX_PAGES,'fields'=>'ids','orderby'=>'ID','order'=>'ASC','no_found_rows'=>false,'ignore_sticky_posts'=>true));
            $ids=array_map('intval',$q->posts);
            update_option(self::OPTION,array('queue'=>$ids,'scope'=>$scope,'total'=>(int)$q->found_posts,'checked'=>array(),'expected'=>$id,'started'=>gmdate('c'),'sitemaps'=>self::state()['sitemaps']??array(),'sitemap_checked'=>self::state()['sitemap_checked']??null),false);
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
        self::process_batch();$s=self::state();wp_send_json_success(array('checked'=>count((array)($s['checked']??array())),'total'=>count((array)($s['queue']??array())),'summary'=>self::performance_summary($s)));
    }
    private static function process_batch(){
        self::lock();
        try{
            $s=self::state();$q=(array)($s['queue']??array());$checked=(array)($s['checked']??array());$was_complete=count($checked)===count($q);
            foreach(array_slice($q,count($checked),2) as $id){
                $p=get_post($id);$url=$p?get_permalink($id):'';
                $skip=!$p||!in_array($p->post_type,($s['scope']??'pages')==='all'?array('page','post','product'):array('page'),true)||$p->post_status!=='publish'||$p->post_password!==''||!self::public_page_url($url,home_url('/'));
                if(function_exists('wc_get_page_id')&&in_array($id,array(wc_get_page_id('cart'),wc_get_page_id('checkout'),wc_get_page_id('myaccount')),true))$skip=true;
                $row=array('title'=>$p?wp_html_excerpt($p->post_title,100,''):'Missing page','url'=>is_string($url)?$url:'','status'=>null,'ms'=>null,'bytes'=>null,'issues'=>array(),'ids'=>array());
                if($skip){$row['issues'][]='Excluded protected, removed or non-public route';}
                else{
                    $f=self::fetch($url);$row['status']=$f['status'];$row['ms']=$f['ms'];$row['bytes']=strlen($f['body']);
                    if($f['status']===200){$a=self::analyze($f['body'],$s['expected']??'',$url,$f['robots']);$row['issues']=$a['issues'];$row['ids']=$a['ids'];$row['seo']=$a;if($f['ms']>1500)$row['issues'][]='Server fetch took over 1.5 seconds (review; not a Core Web Vital)';}
                    else {
                        $status=(int)($f['status']??0);
                        $row['issues'][]=$f['error']?:($status===404?'HTTP 404 not found':($status>=500&&$status<600?'HTTP '.$status.' server error':($status>=300&&$status<400?'HTTP '.$status.' redirect; target not followed':'HTTP '.$status.' non-200 response')));
                    }
                }
                $checked[(string)$id]=$row;
            }
            $s['checked']=$checked;$s['updated']=gmdate('c');update_option(self::OPTION,$s,false);if(!$was_complete&&count($checked)===count($q)&&!empty($q))SparkSprint_Report_History::capture($s,'Page SEO and performance complete');
        }finally{delete_option(self::LOCK);}
    }
    static function sitemap(){
        self::auth('ss_website_sitemap');self::lock();
        try{
            $s=self::state();$out=array();
            foreach(array('wp-sitemap.xml','sitemap_index.xml','sitemap.xml','robots.txt') as $path){
                $f=self::fetch(home_url('/'.$path));$r=array('status'=>$f['status'],'ms'=>$f['ms'],'error'=>$f['error']);
                if($path==='robots.txt'&&$f['status']===200&&strlen($f['body'])<self::LIMIT&&SparkSprint_AI_Readiness::is_robots_document($f['body'])){$r['sitemap_directives']=preg_match_all('/^\s*Sitemap\s*:/mi',$f['body']);$r['global_disallow']=(bool)preg_match('/^\s*Disallow\s*:\s*\/\s*$/mi',$f['body']);$paths=array('/');foreach((array)($s['queue']??array()) as $id){$p=get_post($id);$url=$p?get_permalink($id):'';if($p&&in_array($p->post_type,($s['scope']??'pages')==='all'?array('page','post','product'):array('page'),true)&&$p->post_status==='publish'&&$p->post_password===''&&(!function_exists('wc_get_page_id')||!in_array((int)$id,array((int)wc_get_page_id('cart'),(int)wc_get_page_id('checkout'),(int)wc_get_page_id('myaccount')),true))&&self::public_page_url($url,home_url('/')))$paths[]=wp_parse_url($url,PHP_URL_PATH)?:'/';}$r['crawler_policies']=SparkSprint_AI_Readiness::policies($f['body'],array_values(array_unique($paths)));}
                elseif($path==='robots.txt'&&$f['status']===200)$r['error']='Robots response is HTML, malformed or truncated; policy evidence unavailable';
                elseif($f['status']===200)$r+=self::xml_info($f['body']);
                $out[$path]=$r;
            }
            $s['sitemaps']=$out;$s['sitemap_checked']=gmdate('c');update_option(self::OPTION,$s,false);SparkSprint_Report_History::capture($s,'Sitemap and robots complete');
        }finally{delete_option(self::LOCK);}
        self::done();
    }
    static function snapshot_report(){
        self::auth('ss_website_snapshot');
        $section=isset($_POST['section'])&&is_string($_POST['section'])?sanitize_text_field(wp_unslash($_POST['section'])):'';
        if(!in_array($section,array_merge(array('All local evidence'),SparkSprint_Report_History::LOCAL),true))wp_die('Unknown report section.','',array('response'=>400));
        self::lock();try{SparkSprint_Report_History::capture(self::state(),'Local evidence refresh: '.$section);}finally{delete_option(self::LOCK);}
        self::done();
    }
    static function pdf_report(){
        self::auth('ss_website_pdf');
        $id=isset($_POST['report_id'])&&is_string($_POST['report_id'])?sanitize_text_field(wp_unslash($_POST['report_id'])):'';
        $section=isset($_POST['section'])&&is_string($_POST['section'])?sanitize_text_field(wp_unslash($_POST['section'])):'';
        $r=$id===''?SparkSprint_Report_History::snapshot(self::state(),'Current evidence'):SparkSprint_Report_History::find($id);
        if(!$r||($section!=='All sections'&&!array_key_exists($section,$r['tables']??array())))wp_die('Report or section not found.','',array('response'=>404));
        // The PDF export uses the browser's native A4 print renderer on this exact HTML5 report.
        // No server-side text dump or external conversion service.
        nocache_headers();header('X-Content-Type-Options: nosniff');self::html_report_headers();
        echo SparkSprint_Report_HTML::render($r,$section);exit;
    }
    static function fix(){
        self::auth('ss_website_fix');
        $target=isset($_POST['target'])&&is_string($_POST['target'])&&ctype_digit($_POST['target'])?(int)$_POST['target']:-1;
        if($target<0)wp_die('Invalid target.','',array('response'=>400));
        $fallback=isset($_POST['fallback'])&&is_string($_POST['fallback'])&&ctype_digit($_POST['fallback'])?(int)$_POST['fallback']:0;
        $s=self::state();if(count((array)($s['checked']??array()))!==count((array)($s['queue']??array())))wp_die('Complete the audit before fixing recommendations.','',array('response'=>409));
        self::lock();
        try{$s=self::state();if(count((array)($s['checked']??array()))!==count((array)($s['queue']??array()))){$result=array('changed'=>0,'skipped'=>0);}else $result=SparkSprint_Audit_Fixes::apply($s['checked']??array(),$target,$fallback);if($result['changed']){SparkSprint_Report_History::capture($s,'Before rerun');$s['checked']=array();$s['started']=gmdate('c');unset($s['updated']);update_option(self::OPTION,$s,false);}}
        finally{delete_option(self::LOCK);}
        set_transient('sswa_fix_receipt_'.get_current_user_id(),$result,120);
        self::done();
    }
    static function screen(){
        if(!current_user_can(self::CAP))wp_die('Access denied.','',array('response'=>403));
        $s=self::state();$rows=(array)($s['checked']??array());$queue=(array)($s['queue']??array());$total=(int)($s['total']??0);
        SparkSprint_Website_Health_Center::render($s); SparkSprint_AI_Readiness::render($s); SparkSprint_Indexing_Controls::render(); self::render_link_findings($s); if(class_exists('SparkSprint_Indexing_Evidence'))SparkSprint_Indexing_Evidence::render();
        echo '<div class="wrap"><h1>SparkSprint Website Manager</h1><p>Audits selected public published WordPress content. Audits are read-only; explicit Fix actions update eligible metadata only. No external crawling or visitor data. HTTP duration is a server-side fetch time, not Lighthouse or Core Web Vitals. Tag detection uses initial HTML, not JavaScript execution. Google Search Console and Tag Assistant are needed for true indexing and event delivery.</p><h2>Page audit</h2>';
        SparkSprint_Screenshot_PDF::link();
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
        $receipt=get_transient('sswa_fix_receipt_'.get_current_user_id());if(is_array($receipt)){delete_transient('sswa_fix_receipt_'.get_current_user_id());printf('<p role="status">Saved %d changes; %d rows not applicable or unchanged. Start a fresh audit to verify.</p>',(int)$receipt['changed'],(int)$receipt['skipped']);}
        SparkSprint_Report_History::render($s);
        SparkSprint_Audit_Fixes::render($rows);
        echo '<table class="widefat striped"><thead><tr><th>Page</th><th>HTTP</th><th>Fetch ms</th><th>HTML bytes</th><th>Checklist</th><th>Tag IDs</th><th>Findings</th></tr></thead><tbody>';
        foreach($rows as $id=>$r){
            $url=$r['url']??'';$label=$r['title']??'Page';echo '<tr><td>';
            if(self::public_page_url($url,home_url('/')))printf('<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',esc_url($url),esc_html($label));else echo esc_html($label);
            printf('</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>',esc_html((string)($r['status']??'—')),esc_html((string)($r['ms']??'—')),esc_html((string)($r['bytes']??'—')),esc_html(isset($r['seo']['score']['passed'])?$r['seo']['score']['passed'].'/8':'—'),esc_html(implode(', ',(array)($r['ids']??array()))?:'—'));
            if(!empty($r['issues'])){echo '<ul>';foreach((array)$r['issues'] as $issue)SparkSprint_Audit_Fixes::finding((int)$id,$r,$issue);echo '</ul>';}else echo 'No findings from these checks';
            echo '</td></tr>';
        }
        echo '</tbody></table><h2>Sitemap and robots.txt</h2><p>Checks standard sitemap endpoints; a sitemap index counts child maps, not unique indexed pages. Google indexing is not inferred from sitemap presence.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_website_sitemap">';wp_nonce_field('ss_website_sitemap');submit_button('Check sitemap and robots','secondary','submit',false);echo '</form><ul>';
        foreach((array)($s['sitemaps']??array()) as $name=>$r)printf('<li>%s — HTTP %s; %s</li>',esc_html($name),esc_html((string)($r['status']??'Unknown')),esc_html(isset($r['type'])?$r['type'].' / '.$r['entries'].' loc entries':(isset($r['sitemap_directives'])?'Sitemap directives: '.$r['sitemap_directives'].'; root Disallow rule present: '.($r['global_disallow']?'yes (review agent scope)':'no'):$r['error'])));
        echo '</ul><p><a href="https://search.google.com/search-console/" target="_blank" rel="noopener noreferrer">Google Search Console</a> | <a href="https://pagespeed.web.dev/" target="_blank" rel="noopener noreferrer">PageSpeed Insights</a> | <a href="https://tagassistant.google.com/" target="_blank" rel="noopener noreferrer">Tag Assistant</a></p></div>';
    }
}
SparkSprint_Website_Manager::boot();

require_once __DIR__.'/includes/hosting-privacy-evidence.php';
SparkSprint_Hosting_Privacy_Evidence::boot();

require_once __DIR__.'/includes/accessibility-evidence.php';
SparkSprint_Accessibility_Evidence::boot();

/** Read-only, owner-initiated Google PageSpeed Insights lab evidence. */
final class SparkSprint_Google_PageSpeed {
    const PAGE='sparksprint-google-pagespeed';
    const OPTION='sparksprint_google_pagespeed_v1';
    static function boot(){
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_post_ss_google_pagespeed_run',array(__CLASS__,'run'));
    }
    static function menu(){add_management_page('Google PageSpeed Insights','SS Google PageSpeed','manage_options',self::PAGE,array(__CLASS__,'screen'));}
    static function urls(){
        $home=home_url('/');
        $urls=array();
        $front=(int)get_option('page_on_front');
        if(SparkSprint_Website_Manager::public_page_url($home,$home)&&(!$front||get_option('show_on_front')!=='page'||(get_post_status($front)==='publish'&&get_post_field('post_password',$front)==='')))$urls[$home]=$home;
        $ids=get_posts(array('post_type'=>'page','post_status'=>'publish','has_password'=>false,'numberposts'=>100,'fields'=>'ids','no_found_rows'=>true));
        foreach($ids as $id){
            $url=get_permalink($id);
            if(SparkSprint_Website_Manager::public_page_url($url,$home))$urls[$url]=get_the_title($id).' — '.$url;
        }
        return $urls;
    }
    static function normalize($data){
        if(!is_array($data)||!empty($data['error'])||!empty($data['lighthouseResult']['runtimeError']))return null;
        $l=$data['lighthouseResult']??array();$scores=array();$metrics=array();$findings=array();
        foreach(array('performance','accessibility','best-practices','seo') as $k){
            $v=$l['categories'][$k]['score']??null;
            $scores[$k]=is_numeric($v)&&$v>=0&&$v<=1?(int)round($v*100):null;
        }
        if($scores['performance']===null)return null;
        foreach(array('first-contentful-paint','largest-contentful-paint','speed-index','total-blocking-time','cumulative-layout-shift') as $k){
            $v=$l['audits'][$k]['displayValue']??'';
            if(is_string($v)&&$v!=='')$metrics[$k]=sanitize_text_field($v);
        }
        foreach((array)($l['audits']??array()) as $k=>$v){
            if(count($findings)>=12)break;
            if(!is_array($v)||!is_numeric($v['score']??null)||$v['score']>=0.9||empty($v['title']))continue;
            $findings[]=array('title'=>sanitize_text_field($v['title']),'value'=>sanitize_text_field($v['displayValue']??''));
        }
        return array('scores'=>$scores,'metrics'=>$metrics,'findings'=>$findings,'lighthouse'=>sanitize_text_field($l['lighthouseVersion']??''),'final_url'=>esc_url_raw($l['finalDisplayedUrl']??($l['finalUrl']??'')));
    }
    static function run(){
        if(!current_user_can('manage_options'))wp_die('Access denied.','',array('response'=>403));
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('POST required.','',array('response'=>405));
        check_admin_referer('ss_google_pagespeed_run');
        $url=isset($_POST['url'])&&is_string($_POST['url'])?wp_unslash($_POST['url']):'';
        $strategy=isset($_POST['strategy'])&&is_string($_POST['strategy'])?wp_unslash($_POST['strategy']):'';
        if(!isset(self::urls()[$url])||!in_array($strategy,array('mobile','desktop'),true))wp_die('Select an eligible public page and device.','',array('response'=>400));
        if(get_transient('ss_psi_busy'))wp_die('A recent request is still running. Try again in a minute.','',array('response'=>429));
        set_transient('ss_psi_busy',1,90);
        $api='https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url='.rawurlencode($url).'&strategy='.$strategy.'&category=performance&category=accessibility&category=best-practices&category=seo';
        if(defined('SPARKSPRINT_PAGESPEED_API_KEY')&&is_string(SPARKSPRINT_PAGESPEED_API_KEY)&&SPARKSPRINT_PAGESPEED_API_KEY!=='')$api.='&key='.rawurlencode(SPARKSPRINT_PAGESPEED_API_KEY);
        $response=wp_safe_remote_get($api,array('timeout'=>55,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>4194304,'headers'=>array('Accept'=>'application/json')));
        $status=is_wp_error($response)?0:(int)wp_remote_retrieve_response_code($response);
        $result=$status===200?self::normalize(json_decode(wp_remote_retrieve_body($response),true)):null;
        $rows=get_option(self::OPTION,array());if(!is_array($rows))$rows=array();
        $id=hash('sha256',$url.'|'.$strategy);
        $rows[$id]=array('url'=>$url,'device'=>$strategy,'attempted'=>gmdate('Y-m-d H:i:s').' UTC','status'=>$status,'result'=>$result);
        if(count($rows)>200)$rows=array_slice($rows,-200,null,true);
        update_option(self::OPTION,$rows,false);
        delete_transient('ss_psi_busy');
        wp_safe_redirect(admin_url('tools.php?page='.self::PAGE));exit;
    }
    static function screen(){
        if(!current_user_can('manage_options'))wp_die('Access denied.','',array('response'=>403));
        echo '<div class="wrap"><h1>Google PageSpeed Insights</h1><p>Request a real Lighthouse lab test from Google for a selected public SparkSprint page. Only the public URL and device are sent. No private pages, visitor data or automatic fixes. Scores may vary; real-user Core Web Vitals are separate.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_google_pagespeed_run">';
        wp_nonce_field('ss_google_pagespeed_run');
        echo '<label>Published page <select name="url">';
        foreach(self::urls() as $url=>$label)echo '<option value="'.esc_attr($url).'">'.esc_html($label).'</option>';
        echo '</select></label> <label>Device <select name="strategy"><option value="mobile">Mobile</option><option value="desktop">Desktop</option></select></label> ';
        submit_button('Run Google test','primary','submit',false);
        echo '</form><p>Google may rate-limit requests without an API key. <a href="https://pagespeed.web.dev/" target="_blank" rel="noopener noreferrer">Open official PageSpeed Insights</a>.</p><h2>Saved Google results</h2>';
        $rows=get_option(self::OPTION,array());
        if(!is_array($rows)||!$rows)echo '<p>Not measured yet.</p>';
        else foreach(array_reverse($rows) as $row){
            echo '<section style="background:#fff;border:1px solid #ccd0d4;padding:16px;margin:12px 0"><h3>'.esc_html(($row['device']??'').' — '.($row['url']??'')).'</h3><p>'.esc_html($row['attempted']??'').'</p>';
            $r=$row['result']??null;
            if(!$r){echo '<p>Not measured — Google request unavailable (HTTP '.esc_html((string)($row['status']??0)).').</p></section>';continue;}
            echo '<p>Lab scores · Lighthouse '.esc_html($r['lighthouse']).' · Final URL: '.esc_html($r['final_url']).'</p><ul>';
            foreach($r['scores'] as $k=>$v)echo '<li><strong>'.esc_html(ucwords(str_replace('-',' ',$k))).':</strong> '.esc_html($v===null?'Unavailable':(string)$v.'/100').'</li>';
            echo '</ul><h4>Lab metrics</h4><ul>';
            foreach($r['metrics'] as $k=>$v)echo '<li>'.esc_html($k.': '.$v).'</li>';
            echo '</ul><h4>Google findings</h4><ul>';
            foreach($r['findings'] as $v)echo '<li>'.esc_html($v['title'].' '.$v['value']).'</li>';
            echo '</ul></section>';
        }
        echo '</div>';
    }
}
SparkSprint_Google_PageSpeed::boot();
