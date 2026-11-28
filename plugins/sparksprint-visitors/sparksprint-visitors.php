<?php
/**
 * Plugin Name: SparkSprint Integrity & Visitors Manager
 * Description: Privacy-preserving aggregate marketing reporting and read-only website integrity checks.
 * Version: 0.1.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 */
defined('ABSPATH') || exit;

final class SparkSprint_Visitors {
    const CAP = 'manage_options';
    const PAGE = 'sparksprint-visitors';
    const RECORDS = 'sparksprint_visitors_daily_v1';
    const CHECK = 'sparksprint_visitors_integrity_v1';
    const CONFIG = 'sparksprint_visitors_config_v1';
    const FIELDS = array('users'=>'Active users','sessions'=>'Sessions','views'=>'Page views','leads'=>'Confirmed enquiry conversions','bookings'=>'Confirmed consultation conversions');

    static function boot() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_ss_visitors_record', array(__CLASS__, 'save'));
        add_action('admin_post_ss_visitors_check', array(__CLASS__, 'scan'));
    }

    static function menu() {
        add_management_page('SparkSprint Integrity & Visitors', 'SS Integrity & Visitors', self::CAP, self::PAGE, array(__CLASS__, 'screen'));
    }

    static function day($day) {
        if (!is_string($day) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$day,$m)) return false;
        return checkdate((int)$m[2],(int)$m[3],(int)$m[1]) && $day >= '2000-01-01';
    }

    static function numbers($in) {
        if (!is_array($in)) return false;
        $out = array();
        foreach (self::FIELDS as $k=>$label) {
            $v = $in[$k] ?? '';
            if (!is_string($v) && !is_int($v)) return false;
            $v = trim((string)$v);
            if ($v === '') { $out[$k] = null; continue; }
            if (!preg_match('/^[0-9]{1,9}$/D',$v)) return false;
            $out[$k] = (int)$v;
        }
        return $out;
    }

    static function normalize_id($v) {
        if (!is_string($v)) return '';
        $v = strtoupper(trim($v));
        return preg_match('/^(?:G-[A-Z0-9]{6,20}|GTM-[A-Z0-9]{4,20}|GT-[A-Z0-9]{4,20}|AW-[0-9]{4,20})$/D',$v) ? $v : '';
    }

    static function tags($html) {
        if (!is_string($html)) return array();
        preg_match_all('/\b(?:G-[A-Z0-9]{6,20}|GTM-[A-Z0-9]{4,20}|GT-[A-Z0-9]{4,20}|AW-[0-9]{4,20})\b/',$html,$m);
        $hits = array_values(array_unique($m[0] ?? array()));
        sort($hits);
        return array_slice($hits,0,50);
    }

    static function summary($rows) {
        $totals = array_fill_keys(array_keys(self::FIELDS),0);
        $present = array_fill_keys(array_keys(self::FIELDS),0);
        foreach ($rows as $r) {
            foreach (self::FIELDS as $k=>$label) {
                $v = $r['values'][$k] ?? null;
                if (is_int($v) && $v >= 0) { $totals[$k] += $v; ++$present[$k]; }
            }
        }
        foreach (self::FIELDS as $k=>$label) if ($present[$k] !== count($rows) || !$rows) $totals[$k] = null;
        // Active users are not additive across days; report person-days, not distinct users.
        return array('totals'=>$totals,'coverage'=>$present,'days'=>count($rows));
    }

    private static function auth($action) {
        if (!current_user_can(self::CAP)) wp_die('Access denied.','',array('response'=>403));
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('POST required.','',array('response'=>405));
        check_admin_referer($action);
    }

    private static function redirect($result) {
        wp_safe_redirect(admin_url('tools.php?page='.self::PAGE.'&result='.rawurlencode($result)));
        exit;
    }

    static function save() {
        self::auth('ss_visitors_record');
        $day = isset($_POST['day']) && is_string($_POST['day']) ? wp_unslash($_POST['day']) : '';
        $values = self::numbers(isset($_POST['metrics']) && is_array($_POST['metrics']) ? wp_unslash($_POST['metrics']) : array());
        if (!self::day($day) || $day > wp_date('Y-m-d') || !$values || count(array_filter($values,static function($v){ return $v !== null; })) === 0) wp_die('Enter a valid day and at least one count.','',array('response'=>400));
        $rows = get_option(self::RECORDS,array());
        $rows = is_array($rows) ? $rows : array();
        $rows[$day] = array('values'=>$values,'recorded_utc'=>gmdate('c'));
        krsort($rows);
        update_option(self::RECORDS,array_slice($rows,0,366,true),false);
        self::redirect('saved');
    }

    static function scan() {
        self::auth('ss_visitors_check');
        $raw = isset($_POST['expected']) && is_string($_POST['expected']) ? wp_unslash($_POST['expected']) : '';
        $expected = self::normalize_id($raw);
        if (trim($raw) !== '' && !$expected) wp_die('Invalid tracking ID.','',array('response'=>400));
        update_option(self::CONFIG,array('expected'=>$expected),false);
        // Only the configured site homepage, no user-supplied URLs, redirects or credentials.
        $url = home_url('/');
        $result = array('checked_utc'=>gmdate('c'),'https'=>wp_parse_url($url,PHP_URL_SCHEME)==='https','status'=>null,'tags'=>array(),'expected'=>$expected,'result'=>'not checked');
        $response = wp_safe_remote_get($url,array('timeout'=>8,'redirection'=>0,'limit_response_size'=>524288,'sslverify'=>true,'headers'=>array('Accept'=>'text/html')));
        if (is_wp_error($response)) { $result['result']='Homepage fetch unavailable'; }
        else {
            $result['status'] = (int)wp_remote_retrieve_response_code($response);
            if ($result['status'] === 200) {
                $result['tags'] = self::tags(wp_remote_retrieve_body($response));
                $result['result'] = $expected ? (in_array($expected,$result['tags'],true) ? 'Expected ID present in HTML' : 'Expected ID not found in bounded HTML') : 'Homepage available';
            } else { $result['result']='Homepage returned non-200 status'; }
        }
        update_option(self::CHECK,$result,false);
        self::redirect('checked');
    }

    static function screen() {
        if (!current_user_can(self::CAP)) wp_die('Access denied.','',array('response'=>403));
        $rows = get_option(self::RECORDS,array()); $rows = is_array($rows) ? $rows : array(); krsort($rows);
        $recent = array_filter($rows,static function($key){return self::day($key) && $key >= wp_date('Y-m-d',time()-29*DAY_IN_SECONDS) && $key <= wp_date('Y-m-d');},ARRAY_FILTER_USE_KEY);
        $summary = self::summary($recent);
        $r = get_option(self::CHECK,array()); $config = get_option(self::CONFIG,array());
        echo '<div class="wrap"><h1>SparkSprint Integrity &amp; Visitors Manager</h1><p>Google Analytics remains the source of consent-aware visitor measurement. Record only aggregate totals from the correct GA4 property. No tracking scripts, cookies, raw visit records, IP addresses, external credentials or private portal data are collected by this plugin.</p>';
        echo '<h2>Website integrity</h2><p>Read-only homepage check. Detected IDs indicate HTML presence, not valid ownership, data collection, visitor consent or successful conversions. Multiple IDs are not proof of duplicates.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_visitors_check">';
        wp_nonce_field('ss_visitors_check');
        printf('<label>Expected GA4 or Tag ID <input name="expected" value="%s" maxlength="24" placeholder="G-XXXXXXXXXX"></label> ',esc_attr($config['expected']??''));
        submit_button('Check homepage','secondary','submit',false); echo '</form>';
        if (!empty($r['checked_utc'])) printf('<p>Checked %s • HTTPS URL: %s • HTTP: %s • %s</p><p>Tag IDs: %s</p>',esc_html($r['checked_utc']),!empty($r['https'])?'Yes':'No',esc_html((string)($r['status']??'Unknown')),esc_html($r['result']??''),esc_html(implode(', ',(array)($r['tags']??array())) ?: 'Not detected'));
        else echo '<p>No integrity check recorded.</p>';
        echo '<h2>Marketing integrations</h2><ul>';
        foreach(array('Google Analytics'=>'https://analytics.google.com/','Search Console'=>'https://search.google.com/search-console/','Tag Manager'=>'https://tagmanager.google.com/','Business Profile'=>'https://business.google.com/','Google Ads'=>'https://ads.google.com/','Meta Business Suite'=>'https://business.facebook.com/','TikTok Business Center'=>'https://business.tiktok.com/') as $label=>$link) printf('<li><a href="%s" target="_blank" rel="noopener noreferrer">%s</a> — verify in provider dashboard</li>',esc_url($link),esc_html($label));
        echo '</ul><h2>Last 30 calendar days (recorded days only)</h2><p>Days recorded: '.esc_html((string)$summary['days']).'/30. Missing values are unknown; incomplete totals are not shown as zero. Active users across days are user-days, not unique visitors.</p><ul>';
        foreach(self::FIELDS as $k=>$label) printf('<li>%s: <strong>%s</strong> (%d recorded days)</li>',esc_html($k==='users'?'Active user-days':$label),esc_html($summary['totals'][$k]===null?'Not available':number_format_i18n($summary['totals'][$k])),(int)$summary['coverage'][$k]);
        echo '</ul><h2>Save one day from Google Analytics</h2><p>Same date replaces that snapshot; maximum 366 recorded dates. Use blank for unavailable data. Submit only genuine aggregate counts with the same timezone as the website.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_visitors_record">';
        wp_nonce_field('ss_visitors_record');
        printf('<p><label>Reporting day <input type="date" name="day" required max="%s" value="%s"></label></p>',esc_attr(wp_date('Y-m-d')),esc_attr(wp_date('Y-m-d',time()-DAY_IN_SECONDS)));
        foreach(self::FIELDS as $k=>$label) printf('<p><label>%s <input type="number" name="metrics[%s]" min="0" max="999999999" step="1"></label></p>',esc_html($label),esc_attr($k));
        submit_button('Save daily aggregate'); echo '</form><h2>Daily history</h2><table class="widefat striped"><thead><tr><th>Day</th>';
        foreach(self::FIELDS as $label) printf('<th>%s</th>',esc_html($label));
        echo '</tr></thead><tbody>';
        foreach(array_slice($rows,0,30,true) as $day=>$row) {
            printf('<tr><td>%s</td>',esc_html($day));
            foreach(self::FIELDS as $k=>$label) printf('<td>%s</td>',esc_html(isset($row['values'][$k])?number_format_i18n($row['values'][$k]):'Unknown'));
            echo '</tr>';
        }
        echo '</tbody></table><p>Automatic GA4 Data API synchronization is not configured. Source snapshots must be manually entered until scoped OAuth access and read-only API sync are implemented and verified.</p></div>';
    }
}
SparkSprint_Visitors::boot();
