<?php
/** Read-only, administrator-only evidence center. No remote calls or settings changes. */
defined('ABSPATH') || exit;

final class SparkSprint_Website_Health_Center {
    const CAP = 'manage_options';
    const PASS = 'Passed';
    const WARN = 'Warning';
    const FAIL = 'Failed';
    const UNKNOWN = 'Not Connected';
    const DAY = 86400;

    private static function row($category, $check, $status, $evidence, $action, $help='') {
        return array($category, $check, $status, $evidence, $action, $help);
    }
    private static function timestamp($value) {
        if (!is_numeric($value) || (int)$value <= 0 || (int)$value > time()+300) return null;
        return (int)$value;
    }
    private static function parse_utc($value) {
        if (!is_string($value) || !preg_match('/^\d{4}-\d\d-\d\d[T ]\d\d:\d\d:\d\d(?:Z|\+00:00)?$/D',$value)) return null;
        $parsed = strtotime(preg_match('/(?:Z|\+00:00)$/D',$value) ? $value : $value.' UTC');
        return self::timestamp($parsed);
    }
    private static function age_label($stamp) {
        return $stamp ? gmdate('Y-m-d H:i:s', $stamp).' UTC' : 'time unknown';
    }
    private static function plugin_active($file, $active, $network) {
        return in_array($file, $active, true) || array_key_exists($file, $network);
    }
    private static function has_prefix($active, $prefix) {
        foreach ($active as $file) if (is_string($file) && strpos($file, $prefix.'/') === 0) return true;
        return false;
    }
    /** Only WordPress's saved update metadata is consulted: no forced update check or vendor license call. */
    static function plugin_rows($plugins, $active, $network, $cache, $now) {
        $rows = array();
        $stamp = $cache instanceof stdClass ? self::timestamp($cache->last_checked ?? null) : null;
        $fresh = $stamp && $now-$stamp <= self::DAY;
        $updates = $cache instanceof stdClass && is_array($cache->response ?? null) ? $cache->response : array();
        $current = $cache instanceof stdClass && is_array($cache->no_update ?? null) ? $cache->no_update : array();
        foreach ($plugins as $file=>$data) {
            if (!is_string($file) || !is_array($data)) continue;
            $name = trim(strip_tags((string)($data['Name']??''))) ?: 'Unnamed plugin';
            $version = trim(strip_tags((string)($data['Version']??''))) ?: 'unknown';
            $enabled = self::plugin_active($file,$active,$network);
            $status = self::UNKNOWN; $info = 'No vendor response in the saved WordPress cache.';
            if (!$fresh) { $info = 'Update cache missing or older than 24 hours ('.self::age_label($stamp).').'; }
            elseif (isset($updates[$file])) { $status = self::WARN; $info = 'WordPress reports an update is available ('.self::age_label($stamp).').'; }
            elseif (isset($current[$file])) { $status = self::PASS; $info = 'No update was offered at '.self::age_label($stamp).'; not proof of vendor entitlement.'; }
            $requires_php = trim((string)($data['RequiresPHP']??''));
            $requires_wp = trim((string)($data['RequiresWP']??''));
            if (($requires_php!=='' && version_compare(PHP_VERSION,$requires_php,'<')) || ($requires_wp!=='' && version_compare((string)get_bloginfo('version'),$requires_wp,'<'))) {
                $status = self::FAIL; $info .= ' The declared minimum PHP or WordPress version is unmet.';
            }
            $evidence = ($enabled?'Active':'Inactive').' · v'.$version.'. '.$info.' License/renewal: not verified.';
            $rows[] = self::row('Plugin inventory',$name,$status,$evidence,'Review updates and vendor license in the plugin’s settings; test on staging before updates.', 'https://wordpress.org/support/article/managing-plugins/');
        }
        if (!$rows) $rows[] = self::row('Plugin inventory','Installed plugins',self::UNKNOWN,'No plugin inventory returned.','Check WordPress Plugins.');
        return $rows;
    }
    /** Initial HTML evidence only, including an optional Clarity marker if the parser supports it. */
    static function tag_summary($state) {
        $hits = array('gtm'=>array(),'ga'=>array(),'tag'=>array(),'ads'=>array());
        $seen = array('gtm'=>0,'ga'=>0,'tag'=>0,'ads'=>0,'clarity'=>0); $pages=0;
        foreach ((array)($state['checked']??array()) as $r) {
            if (($r['status']??null)!==200 || !is_array($r['seo']??null)) continue;
            $pages++; $one=array();
            foreach ((array)($r['ids']??($r['seo']['ids']??array())) as $id) {
                if (!is_string($id)) continue;
                $k = preg_match('/^GTM-[A-Z0-9]{4,20}$/D',$id)?'gtm':(preg_match('/^G-[A-Z0-9]{6,20}$/D',$id)?'ga':(preg_match('/^GT-[A-Z0-9]{4,20}$/D',$id)?'tag':(preg_match('/^AW-[0-9]{4,20}$/D',$id)?'ads':'')));
                if ($k) { $hits[$k][$id]=true; $one[$k]=true; }
            }
            foreach ($one as $k=>$unused) $seen[$k]++;
            if (isset($r['seo']['clarity_detected']) && $r['seo']['clarity_detected']===true) ++$seen['clarity'];
        }
        return array('pages'=>$pages,'seen'=>$seen,'unique'=>array_map('count',$hits));
    }
    private static function tracker_rows($state, $active) {
        $rows=array(); $s=self::tag_summary($state);
        $definitions=array('gtm'=>array('Google Tag Manager','https://tagassistant.google.com/'), 'ga'=>array('Google Analytics 4','https://analytics.google.com/'), 'tag'=>array('Google tag','https://tagassistant.google.com/'), 'ads'=>array('Google Ads conversion tag','https://ads.google.com/'), 'clarity'=>array('Microsoft Clarity','https://clarity.microsoft.com/'));
        foreach ($definitions as $key=>$item) {
            $n=$s['seen'][$key]; $status=$n?self::WARN:self::UNKNOWN;
            $unique=isset($s['unique'][$key])?' '.$s['unique'][$key].' distinct IDs.':'';
            $evidence = !$s['pages']?'No successful page audit with parsed HTML.':($n?$n.'/'.$s['pages'].' scanned pages contain a matching static marker.'.$unique:'No matching static marker in '.$s['pages'].' parsed pages. Consent-gated or dynamically injected tags may not be visible.');
            $evidence .= ' Last page audit: '.self::age_label(self::parse_utc($state['updated']??'')).'.';
            $rows[]=self::row('Tracking',$item[0],$status,$evidence,'Use authorized provider diagnostics to test real event delivery after consent, rejection, single tag source, and private route exclusion.', $item[1]);
        }
        $ga_sources=array('google-site-kit','sparksprint-analytics','google-analytics-for-wordpress','duracelltomi-google-tag-manager','ga-google-analytics');
        $active_count=0; foreach ($ga_sources as $plugin) if(self::has_prefix($active,$plugin)) ++$active_count;
        $rows[] = self::row('Tracking','Potential overlapping Google tag sources',$active_count>1?self::WARN:self::UNKNOWN,$active_count.' recognized analytics/tag plugin(s) active; themes, snippets and runtime scripts are outside this count.','Check Tag Assistant for duplicate events and consent implementation.','https://tagassistant.google.com/');
        $native_clarity=self::has_prefix($active,'microsoft-clarity');
        $custom_clarity=self::has_prefix($active,'sparksprint-clarity-consent');
        $rows[]=self::row('Tracking','Clarity consent controllers',$native_clarity&&$custom_clarity?self::WARN:self::UNKNOWN,($native_clarity?'Official plugin active. ':'Official plugin not detected. ').($custom_clarity?'Custom controller active.':'Custom controller not detected.'),'Review actual consent, sensitive data masking and tag loading.','https://learn.microsoft.com/en-us/clarity/');
        return $rows;
    }
    private static function integration_rows() {
        $data = class_exists('SparkSprint_Integrations',false) ? get_option('sparksprint_integrations_agency_v1',array()) : array();
        if (!is_array($data)) $data=array();
        $rows=array(); $defaults=array('google_analytics'=>array('Google Analytics','https://analytics.google.com/'),'google_tags'=>array('Google Tag Manager','https://tagmanager.google.com/'),'google_search'=>array('Google Search Console','https://search.google.com/search-console/'),'bing_webmaster'=>array('Bing Webmaster Tools','https://www.bing.com/webmasters/'),'google_business'=>array('Google Business Profile','https://business.google.com/'),'google_ads'=>array('Google Ads','https://ads.google.com/'),'meta_pixel'=>array('Meta Pixel & events','https://business.facebook.com/events_manager/'),'meta_leads'=>array('Meta lead forms','https://business.facebook.com/'));
        if(class_exists('SparkSprint_Integrations',false)&&is_callable(array('SparkSprint_Integrations','providers'))){
            foreach(SparkSprint_Integrations::providers() as $key=>$provider)if(is_array($provider)&&isset($provider[0],$provider[1])&&!isset($defaults[$key]))$defaults[$key]=array($provider[0],$provider[1]);
        }
        foreach($defaults as $key=>$item) {
            $record = is_array($data[$key]??null)?$data[$key]:array();
            $state=$record['status']??'not_started';
            $stamp=self::parse_utc($record['checked_utc']??'');
            $status=self::UNKNOWN; $evidence='No authorized agency registry verification recorded.';
            if($state==='manual_verified') { $status=self::WARN; $evidence='Manual access attestation: '.self::age_label($stamp).'. '.(!$stamp||time()-$stamp>30*self::DAY?'Reverification due. ':'').'Not an API connection or delivery result.'; }
            elseif(in_array($state,array('authorized','requested','needs_review','revoked','not_applicable'),true)) { $evidence='Registry: '.str_replace('_',' ',$state).'. No API verification.'; $status=in_array($state,array('needs_review','revoked'),true)?self::WARN:self::UNKNOWN; }
            $rows[] = self::row(($key==='bing_webmaster'||strpos($key,'google_')===0)?'Primary setup':'Social media connections',$item[0],$status,$evidence,'Confirm the authorized site, property or business account; validate current access in provider console.',$item[1]);
        }
        return $rows;
    }
    /** Query only latest allowlisted manually recorded outcomes, never raw audit actor/target fields. */
    private static function backup_rows() {
        $rows=array(); $verified = class_exists('SparkSprint_Audit',false) && (string)get_option('spark_audit_schema_version')==='1' && !is_multisite();
        global $wpdb;
        foreach(array('backup_verified'=>'Backup verification','restore_verified'=>'Restore verification') as $event=>$check) {
            $record=null;
            if($verified && is_object($wpdb)) {
                $old = $wpdb->suppress_errors(true);
                try { $record=$wpdb->get_row($wpdb->prepare('SELECT occurred_utc, result FROM %i WHERE event_type = %s ORDER BY id DESC LIMIT 1',$wpdb->prefix.'spark_audit_events',$event)); if($wpdb->last_error)$record=null; }
                finally { $wpdb->suppress_errors($old); }
            }
            $status=self::UNKNOWN; $sentence='No current verification attestation in the SparkSprint Audit history (bounded retention).';
            if(is_object($record)&&in_array($record->result??null,array('passed','failed','not_tested'),true)) {
                $stamp=self::parse_utc($record->occurred_utc??'');
                $cutoff=$event==='backup_verified'?7:30;
                $status=$record->result==='failed'?self::FAIL:($record->result==='passed'&&$stamp&&time()-$stamp<=$cutoff*self::DAY?self::PASS:self::WARN);
                $sentence='Manual attestation: '.str_replace('_',' ',$record->result).' at '.self::age_label($stamp).'. Not a backup job or automated restore test. Review age threshold: '.$cutoff.' days.';
            }
            $rows[]=self::row('Security & recovery',$check,$status,$sentence,$event==='backup_verified'?'Verify a recent encrypted backup in approved storage.':'Test recovery on isolated staging; document integrity and time to restore.','https://developer.wordpress.org/advanced-administration/security/backup/');
        }
        $rows[]=self::row('Security & recovery','Backup schedule, remote storage and retention',self::UNKNOWN,'No standardized verified backup-provider feed connected.','Check Hostinger or authorized storage directly; verify timing and retention.','https://developer.wordpress.org/advanced-administration/security/backup/');
        return $rows;
    }
    static function lead_source_counts($counts){
        $known=array('Website request'=>0,'Manual research'=>0,'Meta lead form'=>0);$other=0;$total=0;
        if(!is_array($counts))return null;
        foreach($counts as $value){if(!is_array($value))continue;$n=max(0,(int)($value['total']??0));$key=$value['source']??'';if(is_string($key)&&isset($known[$key]))$known[$key]+=$n;else $other+=$n;$total+=$n;}
        return array('sources'=>array_merge($known,array('Other recorded source'=>$other)),'total'=>$total);
    }
    private static function lead_source_rows(){
        $category='Leads received & sources';$help=admin_url('admin.php?page=sparksprint-leads');$rows=array();$counts=null;
        global $wpdb;
        if(class_exists('SparkSprint_Leads',false)&&is_callable(array('SparkSprint_Leads','table'))&&get_option('sparksprint_leads_schema_version')&&is_object($wpdb)){
            $old=$wpdb->suppress_errors(true);
            try{$counts=$wpdb->get_results($wpdb->prepare('SELECT source, COUNT(*) AS total FROM %i GROUP BY source',SparkSprint_Leads::table()),ARRAY_A);if($wpdb->last_error)$counts=null;}
            finally{$wpdb->suppress_errors($old);}
        }
        $summary=self::lead_source_counts($counts);$total=$summary['total']??0;
        foreach(($summary['sources']??array('Website request'=>0,'Manual research'=>0,'Meta lead form'=>0,'Other recorded source'=>0)) as $source=>$n)$rows[]=self::row($category,$source,is_array($counts)?self::WARN:self::UNKNOWN,is_array($counts)?$n.' raw CRM row(s), including any test records.':'Lead register not connected or read failed.','Review the private register; exclude demonstrations before business KPI reporting.',$help);
        $rows[]=self::row($category,'Raw CRM total',is_array($counts)?self::WARN:self::UNKNOWN,is_array($counts)?$total.' raw records; not qualified or converted customer count.':'Unavailable.','Reconcile source attribution and test labels before performance ranking.',$help);
        $rows[]=self::row($category,'Google / organic and paid attribution',self::UNKNOWN,'No reliable website-to-lead channel attribution feed connected.','Connect consent-aware campaign attribution and reconcile with Google Search Console or Analytics.','https://search.google.com/search-console/');
        $rows[]=self::row($category,'TikTok, LinkedIn and other social leads',self::UNKNOWN,'No verified channel-specific lead delivery record.','Configure approved platform integration and test with synthetic data before live lead import.','https://business.tiktok.com/');
        return $rows;
    }
    private static function traffic_rows() {
        $rows = array();
        $records=class_exists('SparkSprint_Visitors',false)?get_option('sparksprint_visitors_daily_v1',array()):array();
        if (!is_array($records)) $records=array();
        krsort($records); $last=null;
        foreach($records as $date=>$record) {
            if(is_string($date) && preg_match('/^\d{4}-\d\d-\d\d$/D',$date) && is_array($record['values']??null)) { $last=array($date,$record['values']); break; }
        }
        $metrics=array('users'=>'Daily active users','sessions'=>'Daily sessions','views'=>'Daily page views','leads'=>'Daily enquiry conversions','bookings'=>'Daily consultation conversions');
        foreach($metrics as $key=>$title) {
            $value=$last[1][$key]??null; $known=is_int($value)&&$value>=0;
            $rows[]=self::row('Traffic & analytics',$title,$known?self::WARN:self::UNKNOWN,$known?'Manually entered aggregate: '.$value.' on '.$last[0].'. Not a live GA report.':'No aggregate on the latest saved reporting day.','Reconcile in authorized Google Analytics reporting.','https://analytics.google.com/');
        }
        foreach(array('Keyword ranks and organic impressions','Backlinks and referring domains','Search indexing and actual AI citations') as $check) $rows[]=self::row('Organic traffic & search',$check,self::UNKNOWN,'No live search-property report connected; cannot infer this metric from metadata or sitemap presence.','Review in Google Search Console and the relevant search platform.','https://search.google.com/search-console/');
        $rows[]=self::row('Organic traffic & search','Core Web Vitals / field performance',self::UNKNOWN,'No verified Lighthouse mobile/desktop scores or field metrics. HTML fetch time is not a browser or real-user performance result.','Use PageSpeed Insights, Search Console or authorized real-user monitoring.','https://pagespeed.web.dev/');
        return $rows;
    }
    static function core_update_row($cache, $now) {
        $stamp = $cache instanceof stdClass ? self::timestamp($cache->last_checked??null) : null;
        $status=self::UNKNOWN; $evidence='WordPress update cache missing or older than 24 hours (' . self::age_label($stamp) . ').';
        if ($stamp && $now-$stamp<=self::DAY && is_array($cache->updates??null)) {
            $latest=false; $upgrade=false;
            foreach($cache->updates as $candidate) if(is_object($candidate)) {
                $latest=$latest || ($candidate->response??'')==='latest';
                $upgrade=$upgrade || ($candidate->response??'')==='upgrade';
            }
            if($upgrade || $latest) { $status=$upgrade?self::WARN:self::PASS; $evidence=($upgrade?'WordPress reports an update available.':'No WordPress core update offered.').' Cached at '.self::age_label($stamp).'. Not a vulnerability or support assessment.'; }
            else $evidence='No current-version or upgrade evidence in the saved WordPress core update cache.';
        }
        return self::row('Primary setup','Core updates',$status,$evidence,'Review WordPress Updates; stage and back up before upgrades.','https://wordpress.org/documentation/article/dashboard-updates-screen/');
    }
    private static function environment_rows() {
        $rows=array();$https=strtolower((string)wp_parse_url(home_url('/'),PHP_URL_SCHEME))==='https';
        $rows[]=self::row('Security & recovery','HTTPS site URL',$https?self::PASS:self::WARN,$https?'Configured public site uses HTTPS. Certificate, mixed content and redirect policy not tested here.':'Configured site URL is not HTTPS.','Verify HTTPS certificate and redirects through standard hosting settings.','https://developer.wordpress.org/advanced-administration/security/https/');
        $public=(bool)get_option('blog_public');
        $rows[]=self::core_update_row(get_site_transient('update_core'),time());
        $rows[]=self::row('Primary setup','WordPress search visibility',$public?self::PASS:self::WARN,$public?'WordPress public indexing preference is enabled, not evidence of search inclusion.':'WordPress discourages search engine indexing.','Confirm the intended public visibility and robots rules.','https://wordpress.org/documentation/article/settings-reading-screen/');
        $rows[]=self::row('Primary setup','Runtime',version_compare(PHP_VERSION,'7.4','>=')?self::WARN:self::FAIL,'WordPress '.get_bloginfo('version').', PHP '.PHP_VERSION.'. Version evidence, not a patch or vulnerability assessment.','Check the host’s supported releases and WordPress recommendations.','https://wordpress.org/about/requirements/');
        $debug=defined('WP_DEBUG')&&WP_DEBUG;
        $display=$debug&&(!defined('WP_DEBUG_DISPLAY')||WP_DEBUG_DISPLAY);
        $rows[]=self::row('Security & recovery','WordPress public debug mode',$display?self::WARN:self::PASS,$display?'WordPress debug display settings may expose runtime messages.':'WordPress public debug display is disabled.','Keep debug display off on public production websites.','https://developer.wordpress.org/advanced-administration/debug/debug-wordpress/');
        $rows[]=self::row('Primary setup','Native WordPress health report',self::UNKNOWN,'This dashboard does not execute Site Health tests or access service credentials.','Open Site Health and review its actual critical/recommended findings.');
        $rows[]=self::row('Security & recovery','Security hardening and monitoring',self::UNKNOWN,'No security or malware scan performed; secure configuration needs separate review.','Review access controls, updates and trusted monitoring with the site administrator.','https://developer.wordpress.org/advanced-administration/security/hardening/');
        return $rows;
    }
    private static function vendor_rows($plugins, $active) {
        $vendors=array('elementor-pro'=>array('Elementor Pro','https://my.elementor.com/'),'wp-rocket'=>array('WP Rocket','https://wp-rocket.me/'),'wordpress-seo-premium'=>array('Yoast SEO Premium','https://yoast.com/'),'seo-by-rank-math-pro'=>array('Rank Math PRO','https://rankmath.com/'),'updraftplus'=>array('UpdraftPlus','https://updraftplus.com/'));
        $installed=array_keys($plugins); $rows=array();
        foreach($vendors as $directory=>$item) if(self::has_prefix($installed,$directory)) {
            $rows[]=self::row('Vendor features',$item[0],self::UNKNOWN,(self::has_prefix($active,$directory)?'Plugin active. ':'Plugin inactive. ').'Purchase, plan, entitlement, renewal and vendor account status not queried.','Open the vendor/purchase account independently; verify site assignment and renewal. Do not purchase or activate without owner approval.',$item[1]);
        }
        if (!$rows) $rows[]=self::row('Vendor features','Paid licenses',self::UNKNOWN,'No recognized vendor-specific module in inventory; other paid packages may be installed.','Review plugin settings, contracts and invoices.');
        return $rows;
    }
    /** Export schema; callers must use their existing spreadsheet/HTML escaping. */
    static function report_rows($state) {
        $header=array('Category','Check','Status','Evidence','Next action','Help URL');
        if(!current_user_can(self::CAP)) return array($header);
        if(!function_exists('get_plugins')) require_once ABSPATH.'wp-admin/includes/plugin.php';
        $plugins=get_plugins(); if(!is_array($plugins))$plugins=array();
        $active=(array)get_option('active_plugins',array());
        $network=is_multisite()?(array)get_site_option('active_sitewide_plugins',array()):array();
        $combined=array_merge($active,array_keys($network));
        return array_merge(array($header),self::environment_rows(),SparkSprint_Operational_Audit::configuration_rows($plugins,$active,$network),SparkSprint_Operational_Audit::homepage_rows($state,home_url('/')),self::tracker_rows($state,$combined),self::integration_rows(),self::backup_rows(),self::lead_source_rows(),self::traffic_rows(),self::vendor_rows($plugins,$combined),self::plugin_rows($plugins,$active,$network,get_site_transient('update_plugins'),time()));
    }
    static function render($state) {
        if(!current_user_can(self::CAP))return;
        $rows=self::report_rows($state);array_shift($rows);
        $groups=array(); $counts=array(self::PASS=>0,self::WARN=>0,self::FAIL=>0,self::UNKNOWN=>0);
        foreach($rows as $r) { $groups[$r[0]][]=$r; if(isset($counts[$r[2]]))++$counts[$r[2]]; }
        echo '<section class="sswh" aria-label="Website operational readiness"><header class="sswh-heading"><span class="sswh-kicker">Operational readiness</span><h2>Website health center</h2><p>WordPress evidence and saved audits only. A passed result applies to that specific check, not the whole site. Warning requires review; Not Connected means missing or unverified provider evidence. No security probes, paid purchases, remote calls or account changes are made here.</p></header><div class="sswh-summary" role="list">';
        $classes=array(self::PASS=>'pass',self::WARN=>'warn',self::FAIL=>'fail',self::UNKNOWN=>'unknown');
        foreach($counts as $label=>$number) printf('<article class="sswh-card %s" role="listitem"><strong>%d</strong><span>%s</span></article>',esc_attr($classes[$label]),(int)$number,esc_html($label));
        echo '</div><p class="sswh-guide"><a href="'.esc_url(admin_url('plugins.php')).'">Installed plugins</a> · <a href="'.esc_url(admin_url('site-health.php')).'">WordPress Site Health</a> · <a href="'.esc_url(admin_url('update-core.php')).'">WordPress updates</a></p>';
        $ordered=array('Primary setup','WordPress operational checks','Homepage and lead readiness','Security & recovery','Social media connections','Leads received & sources','Organic traffic & search','Traffic & analytics','Tracking','Vendor features','Plugin inventory');
        foreach($ordered as $section)if(!isset($groups[$section]))$groups[$section]=array();
        $organized=array();foreach($ordered as $section)if(isset($groups[$section]))$organized[$section]=$groups[$section];foreach($groups as $section=>$group)if(!isset($organized[$section]))$organized[$section]=$group;$groups=$organized;
        foreach($groups as $title=>$group) {
            if(!$group)continue;
            echo '<details class="sswh-section"'.($title==='Primary setup'?' open':'').'><summary><strong>'.esc_html($title).'</strong> <span>'.count($group).' checks</span></summary><div class="sswh-table-wrap" tabindex="0" role="region" aria-label="'.esc_attr($title.' checks').'"><table class="sswh-table"><caption class="sswh-sr">'.esc_html($title).' checks</caption><thead><tr><th scope="col">Check</th><th scope="col">Status</th><th scope="col">Evidence</th><th scope="col">Action / help</th></tr></thead><tbody>';
            foreach($group as $r){printf('<tr><th scope="row">%s</th><td><span class="sswh-pill %s">%s</span></td><td>%s</td><td>%s',esc_html($r[1]),esc_attr($classes[$r[2]]??'unknown'),esc_html($r[2]),esc_html($r[3]),esc_html($r[4]));if($r[5])printf(' <a href="%s" target="_blank" rel="noopener noreferrer">Help ↗</a>',esc_url($r[5]));echo '</td></tr>';}
            echo '</tbody></table></div>';if(class_exists('SparkSprint_Report_History'))SparkSprint_Report_History::section_controls($title);echo '</details>';
        }
        echo '</section>';
    }
}
