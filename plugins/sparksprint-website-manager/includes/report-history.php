<?php
/** Bounded immutable report snapshots and HTML5 print/export controls. */
defined('ABSPATH') || exit;
final class SparkSprint_Report_History {
    const OPTION='sswa_report_history_v1';
    const MAX=5;
    const LOCAL=array('Primary setup','WordPress operational checks','Homepage and lead readiness','Security & recovery','Social media connections','Leads received & sources','Organic traffic & search','Traffic & analytics','Tracking','Vendor features','Plugin inventory','SEO tool benchmarks');
    static function all(){
        $h=get_option(self::OPTION,array());return is_array($h)?$h:array();
    }
    static function sections($s) {
        $maps=array(array('Endpoint','HTTP','Fetch ms','Type','Entries','Sitemap directives','Root Disallow','Error'));
        foreach((array)($s['sitemaps']??array()) as $name=>$r)$maps[]=array($name,$r['status']??'',$r['ms']??'',$r['type']??'',$r['entries']??'',$r['sitemap_directives']??'',isset($r['global_disallow'])?($r['global_disallow']?'Yes':'No'):'',$r['error']??'');
        $tables=array('Page SEO and performance'=>SparkSprint_Website_Manager::export_rows($s),'Sitemap and robots'=>$maps,'AI crawler policies'=>SparkSprint_AI_Readiness::rows($s),'Internal link evidence'=>SparkSprint_Website_Manager::link_findings($s),'Search crawler activity'=>SparkSprint_AI_Readiness::activity_rows());
        $health=SparkSprint_Website_Health_Center::report_rows($s);$header=array_shift($health);
        foreach($health as $r){$cat=$r[0]??'';if(!isset($tables[$cat]))$tables[$cat]=array($header);$tables[$cat][]=$r;}
        $tables['SEO tool benchmarks']=self::benchmark_rows($s);
        $tables['Google Search Console indexing']=self::indexing_rows();
        if(class_exists('SparkSprint_Indexing_Controls'))$tables['IndexNow submission receipts']=SparkSprint_Indexing_Controls::report_rows();
        $tables['Google and Meta campaign readiness']=self::campaign_readiness_rows();
        return $tables;
    }
    /** Dated, manually observed provider evidence; not live provider API results. */
    static function campaign_readiness_rows(){
        $rows=array(array('Category','Check','Status','Evidence','Next action','Reference'));
        $rows[]=array('Google','Google Search Console homepage','Passed','Nov 29, 2026: homepage indexed; reported crawl 6:06 PM Toronto.','Refresh URL Inspection; indexing may change.','https://search.google.com/search-console');
        $rows[]=array('Google','Google indexing requests','Warning','Nov 29–Dec 1: Home, Strategy, Contact, Services and About requests accepted; not proof all are indexed.','Recheck each URL and review exclusions.','https://search.google.com/search-console');
        $rows[]=array('Google','GA4 property / tag','Passed','Previously linked; measurement ID G-1KPPN2LZ4Y. Dec 2: audit conversion switch disabled.','Test successful audit conversion with analytics consent before enabling.','https://analytics.google.com/');
        $rows[]=array('Google','Google Tag Manager','Warning','Dec 1–2: GTM-P8FGFV2B container exists; workspace had zero tags. Existing Google tag and Meta WooCommerce integration are separate.','Confirm live container and consent; avoid duplicate tags.','https://tagmanager.google.com/');
        $rows[]=array('Google','Google Business Profile','Warning','Dec 1–2: community guidance confirms online-only businesses are ineligible; old address issue is unresolved.','Follow support guidance to correct outdated listing; use compliant website visibility.','https://support.google.com/business/answer/13763036');
        $rows[]=array('Google','Google Ads readiness','Not Connected','Dec 1–2: Ads console access unavailable to automation; no verified live conversion or approved launch.','Complete authorized account access and verify conversion; leave ads off.','https://ads.google.com/');
        $rows[]=array('Meta','Business ad account and Pixel identity','Passed','Dec 2, 2026 11:41 UTC: account 201534403022408; matching Pixel 288910914152185.','Recheck account and dataset before launch.','https://eventsmanager.facebook.com/');
        $rows[]=array('Meta','Recent dataset activity','Passed','Dec 2, 2026 11:41 UTC: about 3.2K events over the preceding 28 days; events are not unique leads.','Review updated counts and diagnostics.','https://eventsmanager.facebook.com/');
        $rows[]=array('Meta','Browser Pixel and server CAPI test','Passed','Dec 2, 2026 11:45 UTC: browser and server PageView processed with the same event ID. Browser event showed WooCommerce partner integration.','Matching IDs are evidence of pairing, not proof of Lead deduplication.','https://eventsmanager.facebook.com/');
        $rows[]=array('Meta','Consent and advanced matching','Warning','Dec 2: browser PageView listed advanced matching parameters; anonymous accept/decline behavior not verified.','Verify anonymous marketing consent and review advanced matching before enabling Lead.','https://eventsmanager.facebook.com/');
        $rows[]=array('Meta','Audit Lead conversion','Not Connected','Dec 2: SparkSprint Analytics 0.2.4 deployed from build 224; Meta audit conversion remains disabled and no processed Lead test was confirmed.','After consent review, verify an approved test audit creates one matching Lead event and no duplicate.','https://sparksprint.ca/free-website-seo-audit/');
        $rows[]=array('Funnel','Audit form to CRM and email','Passed','Prior approved QA test: audit inquiry saved in CRM and email received; not a fresh anonymous conversion proof.','Retest anonymous capture and notification with QA label; exclude test lead from marketing.','https://sparksprint.ca/free-website-seo-audit/');
        $rows[]=array('Funnel','Campaign attribution','Not Connected','Dec 2: UTM-to-CRM and conversion attribution not verified.','Test recorded source and attribution on one QA inquiry.','');
        $rows[]=array('Meta','Campaign creation permission','Not Connected','Dec 2: connected ad account read access; campaign creation denied by Meta for missing write permission.','Authorize advertiser access via legitimate consent; prepare paused campaign only.','https://www.facebook.com/business/help/');
        $rows[]=array('Launch','Campaign budget and activation','Warning','Dec 2: no verified campaign launch; planned test budget not approved for Meta.','Approve specific budget only after conversion and attribution checks pass.','');
        return $rows;
    }
    static function indexing_rows(){
        if(class_exists('SparkSprint_Indexing_Evidence'))return SparkSprint_Indexing_Evidence::report_rows();
        return array(array('URL or metric','Google-reported reason','Classification','Recommended action'),array('SEO indexing evidence unavailable','','Not measured','Install the updated SparkSprint SEO plugin.'));
    }
    static function benchmark_rows($state=array()){
        // Integrate the SEO plugin's independently labelled evidence into saved HTML/PDF reports.
        // Do not substitute the metadata checklist score for an actual third-party benchmark.
        $benchmark_header=array('Category','Check','Status','Evidence','Next action','Reference');
        $benchmark=array();
        if(class_exists('SparkSprint_SEO_Benchmarks')&&is_callable(array('SparkSprint_SEO_Benchmarks','report_rows'))){
            $benchmark=SparkSprint_SEO_Benchmarks::report_rows();
        }
        $rows=is_array($benchmark)&&count($benchmark)>1&&($benchmark[0]??null)===$benchmark_header
            ?$benchmark
            :array($benchmark_header,array('SEO tool benchmarks','SEO benchmark evidence','Not Connected','No benchmark evidence is available.','Install or open the SparkSprint SEO Benchmarks dashboard.',''));
        $valid=0;$measured=0;$words=0;$word_pages=0;$h2=0;$h3=0;$main=0;
        foreach((array)($state['checked']??array()) as $r){
            if(($r['status']??null)!==200||!is_array($r['seo']??null)||!empty($r['seo']['noindex']))continue;
            $valid++;$b=$r['seo']['rendered_benchmarks']??null;
            if(!is_array($b))continue;
            $measured++;$h2+=(int)($b['h2']??0);$h3+=(int)($b['h3']??0);
            if(($b['source']??'')==='Main landmark initial HTML')$main++;
            if(is_numeric($b['approx_words']??null)){$words+=(int)$b['approx_words'];$word_pages++;}
        }
        $ref='https://developers.google.com/search/docs/fundamentals/seo-starter-guide';
        $rows[]=array('Initial HTML advisory','Rendered-source coverage',$measured>0?($measured===$valid?'Passed':'Warning'):'Not Connected',
            $measured.' / '.$valid.' successful index-eligible initial HTML pages have current advisory measurements; '.$main.' contain a main landmark.',
            'Rerun the page audit for new measurements. This is not a JavaScript/browser render.',$ref);
        $rows[]=array('Initial HTML advisory','Heading and text inventory',$measured>0?'Passed':'Not Connected',
            $measured>0?($h2.' H2 and '.$h3.' H3 headings; '.($word_pages?$words.' approximate words across '.$word_pages.' measured content areas':'word counts unavailable').'. No magic word count.'):'No measurements from the updated page audit yet.',
            'Review clarity, page purpose and heading hierarchy; no arbitrary word-count target.',$ref);
        return $rows;
    }
    static function snapshot($s,$reason){
        if(!current_user_can('manage_options'))return null;
        $m=SparkSprint_Website_Manager::performance_summary($s);
        return array('id'=>wp_generate_uuid4(),'saved'=>gmdate('c'),'reason'=>$reason,'summary'=>$m,'tables'=>self::sections($s));
    }
    static function capture($s,$reason){
        if(!current_user_can('manage_options')) return false;
        $m=SparkSprint_Website_Manager::performance_summary($s);
        if(!$m['checked']&&empty($s['sitemaps'])&&$reason==='Before rerun')return false;
        $history=self::all();
        // Do not store an identical page/sitemap snapshot before starting another scan.
        if($reason==='Before rerun'&&!empty($history)&&($history[0]['summary']??null)===$m)return false;
        $entry=self::snapshot($s,$reason);if(!$entry)return false;
        array_unshift($history,$entry);$history=array_slice($history,0,self::MAX);
        return update_option(self::OPTION,$history,false);
    }
    static function find($id){
        if(!is_string($id)||!preg_match('/^[a-f0-9-]{36}$/D',$id))return null;
        foreach(self::all() as $r)if(($r['id']??'')===$id)return $r;
        return null;
    }
    static function render($s){
        if(!current_user_can('manage_options'))return;
        $m=SparkSprint_Website_Manager::performance_summary($s);
        echo '<section class="sswa-widget"><h3>Saved audit reports</h3><p>Latest five snapshots are retained automatically when page or sitemap checks finish. Local section refreshes save current evidence; external services remain not connected until verified. Page and sitemap timestamps remain independent. Export PDF opens the professional HTML5 print view; choose Save as PDF.</p>';
        echo '<p><a class="button button-primary" href="'.esc_url(SparkSprint_Dashboard_Access::url()).'">Open live dashboard</a></p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_website_start"><input type="hidden" name="return_view" value="performance"><input type="hidden" name="run_full" value="1"><input type="hidden" name="expected" value="'.esc_attr($s['expected']??'').'"><label>Report scope <select name="scope"><option value="pages">Published pages</option><option value="all">Pages, articles and products</option></select></label> ';wp_nonce_field('ss_website_start');echo '<button class="button button-primary">Run full report (pages + sitemap + local evidence)</button></form>';
        self::download_form('','All sections');
        echo '<div class="sswa-section-actions"><strong>Section exports: </strong>';foreach(array('Page SEO and performance','Sitemap and robots','AI crawler policies','Internal link evidence','Search crawler activity','SEO tool benchmarks','Google and Meta campaign readiness') as $name){echo '<span>'.esc_html($name).' ';self::download_form('',$name);echo '</span> ';}echo '</div>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_website_snapshot">';wp_nonce_field('ss_website_snapshot');echo '<button class="button" name="section" value="All local evidence">Refresh and save local evidence</button></form>';
        echo '<div class="sswa-table"><table class="widefat striped"><thead><tr><th>Saved UTC</th><th>Section / event</th><th>SEO checklist</th><th>Page coverage</th><th>Export</th></tr></thead><tbody>';
        foreach(self::all() as $r){$a=$r['summary']??array();printf('<tr><td>%s</td><td>%s</td><td>%s</td><td>%d/%d</td><td>',esc_html($r['saved']??''),esc_html($r['reason']??''),esc_html(isset($a['score'])?$a['score'].'/100':'Not measured'),(int)($a['checked']??0),(int)($a['selected']??0));self::saved_download_form($r);echo '</td></tr>';}
        if(!self::all())echo '<tr><td colspan="5">No saved report yet. Run an audit or save current evidence.</td></tr>';
        echo '</tbody></table></div></section>';
    }
    static function download_form($id,$section){
        echo '<form method="post" target="_blank" rel="noopener" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline-block"><input type="hidden" name="action" value="ss_website_pdf"><input type="hidden" name="report_id" value="'.esc_attr($id).'"><input type="hidden" name="section" value="'.esc_attr($section).'">';wp_nonce_field('ss_website_pdf');echo '<button class="button">'.esc_html($id?'Export saved PDF':($section==='All sections'?'Export current full PDF':'Export PDF')) .'</button></form> ';
    }
    static function saved_download_form($r){
        echo '<form method="post" target="_blank" rel="noopener" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_website_pdf"><input type="hidden" name="report_id" value="'.esc_attr($r['id']??'').'">';
        wp_nonce_field('ss_website_pdf');
        echo '<label>Report section <select name="section"><option value="All sections">All sections</option>';
        foreach(array_keys((array)($r['tables']??array())) as $key)printf('<option value="%s">%s</option>',esc_attr($key),esc_html($key));
        echo '</select></label> <button class="button">Export saved PDF</button></form>';
    }
    static function section_controls($section) {
        if(!in_array($section,self::LOCAL,true))return;
        $last='Not saved';foreach(self::all() as $r){if(isset($r['tables'][$section])){$last=$r['saved']??'Unknown';break;}}
        echo '<p>Last captured local evidence (UTC): '.esc_html($last).'</p><div class="sswa-section-actions"><form method="post" action="'.esc_url(admin_url('admin-post.php')).'" style="display:inline-block"><input type="hidden" name="action" value="ss_website_snapshot">';wp_nonce_field('ss_website_snapshot');echo '<button class="button" name="section" value="'.esc_attr($section).'">Refresh section evidence</button></form> ';
        self::download_form('',$section);echo '</div>';
    }
    static function lines($r,$section){
        $all=$section==='All sections';$m=$r['summary']??array();
        $lines=array('SparkSprint Website Audit','Saved (UTC): '.($r['saved']??'Unknown'),'Report: '.($r['reason']??'Current'),'Section: '.$section,'Page audit updated (UTC): '.($m['updated']??'Not measured'),'Sitemap updated (UTC): '.($m['sitemap_checked']??'Not measured'),'SEO checklist: '.(isset($m['score'])?$m['score'].'/100':'Not measured').' | '.($m['checks_passed']??0).'/'.($m['checks_total']??0).' checks','Page coverage: '.($m['checked']??0).'/'.($m['selected']??0).' | HTTP 200: '.($m['http_ok']??0).' | Excluded: '.($m['excluded']??0),'Median HTML fetch: '.(isset($m['median_ms'])?$m['median_ms'].' ms':'Not measured'),'Local checklist, not Lighthouse, ranking, indexing, or full accessibility certification.','');
        foreach((array)($r['tables']??array()) as $name=>$table){if(!$all&&$name!==$section)continue;$lines[]='=== '.$name.' ===';$header=array_shift($table);
            if(!$table)$lines[]='No measured records.';
            foreach($table as $row){$parts=array();foreach($header as $i=>$label){$v=$row[$i]??'';if($v!==''&&$v!==null)$parts[]=$label.': '.(is_scalar($v)?(string)$v:'');}$lines[]=implode(' | ',$parts);}
            $lines[]='';
        }
        return $lines;
    }
    /** Small text PDF renderer, no dependencies, network, scripts or embedded content. */
    static function pdf($lines){
        $wrapped=array();
        foreach($lines as $line){
            $line=str_replace(array("\r","\n","\t"),' ',(string)$line);
            // Standard PDF Courier with WinAnsi. Transliterate unsupported characters.
            $converted=function_exists('iconv')?@iconv('UTF-8','Windows-1252//TRANSLIT//IGNORE',$line):false;
            if($converted===false)$converted=preg_replace('/[^\x20-\x7e]/','?',$line);
            $converted=preg_replace('/[\x00-\x1f\x7f]/',' ',$converted);
            foreach(explode("\n",wordwrap($converted,90,"\n",true)) as $piece)$wrapped[]=$piece;
        }
        $pages=array_chunk($wrapped?:array('No records.'),49);
        $objects=array(1=>'<< /Type /Catalog /Pages 2 0 R >>',3=>'<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>');$kids=array();
        foreach($pages as $i=>$page){$pid=4+2*$i;$sid=$pid+1;$kids[]=$pid.' 0 R';$stream="BT /F1 9 Tf 46 789 Td 15 TL\n";
            foreach($page as $line){$line=strtr($line,array('\\'=>'\\\\','('=>'\\(',')'=>'\\)'));$stream.='('.$line.") Tj T*\n";}
            $stream.="ET\nBT /F1 9 Tf 46 35 Td (Page ".($i+1)." of ".count($pages).") Tj ET\n";
            $objects[$pid]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.$sid.' 0 R >>';
            $objects[$sid]='<< /Length '.strlen($stream)." >>\nstream\n".$stream."endstream";
        }
        $objects[2]='<< /Type /Pages /Count '.count($kids).' /Kids ['.implode(' ',$kids).'] >>';ksort($objects);
        $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=array(0);
        foreach($objects as $n=>$obj){$offsets[$n]=strlen($pdf);$pdf.=$n." 0 obj\n".$obj."\nendobj\n";}
        $xref=strlen($pdf);$pdf.="xref\n0 ".count($offsets)."\n0000000000 65535 f \n";
        for($i=1;$i<count($offsets);$i++)$pdf.=sprintf("%010d 00000 n \n",$offsets[$i]);
        return $pdf."trailer\n<< /Size ".count($offsets)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
