<?php
defined('ABSPATH') || exit;

/** Owner-triggered IndexNow notifications. Never equates receipt with indexing. */
final class SparkSprint_Indexing_Controls {
    const ACTION = 'sswa_indexnow_submit';
    const SETUP = 'sswa_indexnow_setup';
    const KEY_OPTION = 'sswa_indexnow_public_key_v1';
    const PROOF_OPTION = 'sswa_indexnow_proof_status_v1';
    const VERIFY = 'sswa_indexnow_verify';
    const RECEIPTS = 'sswa_indexnow_receipts_v1';
    const ENDPOINT = 'https://api.indexnow.org/indexnow';

    public static function boot() {
        add_action('admin_post_' . self::ACTION, array(__CLASS__, 'handle'));
        add_action('admin_post_' . self::SETUP, array(__CLASS__, 'setup'));
        add_action('admin_post_' . self::VERIFY, array(__CLASS__, 'verify'));
        add_action('template_redirect', array(__CLASS__, 'serve_proof'), 0);
    }

    public static function valid_key($key) {
        return is_string($key) && preg_match('/^[A-Za-z0-9-]{8,128}$/D', $key);
    }

    private static function key() {
        if (defined('SS_INDEXNOW_KEY')) return self::valid_key(SS_INDEXNOW_KEY)?SS_INDEXNOW_KEY:'';
        $key=get_option(self::KEY_OPTION,'');
        return self::valid_key($key)?$key:'';
    }

    public static function root_site($home) {
        $parts=parse_url($home);
        return $parts && ($parts['scheme']??'')==='https' && !empty($parts['host'])
            && ($parts['path']??'/')==='/' && !isset($parts['port']) && !isset($parts['user'])
            && !isset($parts['pass']) && !isset($parts['query']) && !isset($parts['fragment']);
    }

    public static function proof_path($key) { return self::valid_key($key)?'/'.$key.'.txt':''; }

    /** Only this exact public proof resource; do not change normal WordPress routing. */
    public static function is_proof_request($path,$method,$host,$home,$key) {
        return self::root_site($home) && self::valid_key($key)
            && in_array($method,array('GET','HEAD'),true)
            && is_string($host) && strcasecmp($host,parse_url($home,PHP_URL_HOST))===0
            && $path===self::proof_path($key);
    }

    public static function serve_proof() {
        // Manually configured constants may rely on owner-managed static proof files.
        if (defined('SS_INDEXNOW_KEY') || !is_ssl()) return;
        $key=self::key();
        if (!self::is_proof_request($_SERVER['REQUEST_URI']??'',$_SERVER['REQUEST_METHOD']??'',$_SERVER['HTTP_HOST']??'',home_url('/'),$key)) return;
        status_header(200);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        nocache_headers();
        if (($_SERVER['REQUEST_METHOD']??'')==='GET') echo $key;
        exit;
    }

    public static function setup() {
        if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_die('Administrator POST required.', '', array('response'=>403));
        check_admin_referer(self::SETUP);
        if (defined('SS_INDEXNOW_KEY') || !self::root_site(home_url('/'))) wp_die('Manual root proof setup is required; no existing configuration has been overwritten.', '', array('response'=>400));
        if (!self::key()) add_option(self::KEY_OPTION,bin2hex(random_bytes(16)),'',false);
        if (!self::key()) wp_die('Ownership key could not be stored.', '', array('response'=>500));
        wp_safe_redirect(admin_url('tools.php?page=sparksprint-website-performance')); exit;
    }

    public static function verify() {
        if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_die('Administrator POST required.', '', array('response'=>403));
        check_admin_referer(self::VERIFY);
        $key=self::key();
        if (!$key) wp_die('Set up a key first.', '', array('response'=>400));
        self::proof_verified($key);
        wp_safe_redirect(admin_url('tools.php?page=sparksprint-website-performance')); exit;
    }

    /** Ownership proof is fetched anonymously, exact bytes, no redirects. */
    public static function valid_proof_response($code,$type,$body,$key) {
        return (int)$code===200 && is_string($type) && preg_match('~^text/plain(?:\s*;|$)~i',$type)
            && is_string($body) && self::valid_key($key) && $body===$key;
    }

    private static function proof_verified($key) {
        $home=home_url('/');
        if (!self::root_site($home)||!self::valid_key($key)) return false;
        $r=wp_safe_remote_get(rtrim($home,'/').self::proof_path($key),array('timeout'=>8,'redirection'=>0,'limit_response_size'=>256));
        $ok=!is_wp_error($r) && self::valid_proof_response(wp_remote_retrieve_response_code($r),wp_remote_retrieve_header($r,'content-type'),wp_remote_retrieve_body($r),$key);
        update_option(self::PROOF_OPTION,array('key_hash'=>hash('sha256',$key),'utc'=>gmdate('Y-m-d H:i:s'),'verified'=>(bool)$ok),false);
        return $ok;
    }

    /** Intentionally restrict to canonical HTTPS URLs, with no query, credentials or private routes. */
    public static function valid_url($url, $home) {
        if (!is_string($url) || strlen($url)>2048 || preg_match('/[\\x00-\\x20\\x7f\\\\\\\\]/', $url)) return false;
        $u = parse_url($url); $h = parse_url($home);
        if (!$u || !$h || ($u['scheme']??'')!=='https' || ($h['scheme']??'')!=='https'
            || empty($u['host']) || empty($h['host']) || strcasecmp($u['host'],$h['host'])!==0
            || isset($u['user']) || isset($u['pass']) || isset($u['query']) || isset($u['fragment'])
            || isset($u['port']) || isset($h['port'])) return false;
        $path = $u['path']??'/';
        if (!preg_match('~^/[A-Za-z0-9/_-]*$~D',$path) || strpos($path,'//')!==false) return false;
        $base = rtrim($h['path']??'', '/');
        if ($base!=='' && $path!==$base && strpos($path,$base.'/')!==0) return false;
        return !preg_match('~/(?:wp-admin|wp-login|wp-content|wp-includes|wp-json|login|logout|register|registration|customer-registration|customer-login|dashboard|account|my-account|cart|checkout|portal|customer|staff|ssstage|private|admin|preview|staging|order-pay|order-received|lost-password|reset-password)(?:/|$)~i',$path);
    }

    public static function eligible_url($post) {
        if (!$post || !in_array($post->post_type,array('post','page'),true) || $post->post_status!=='publish'
            || (string)$post->post_password!=='' || (string)get_option('blog_public')!=='1') return '';
        if (class_exists('SparkSprint_SEO') && !SparkSprint_SEO::bulk_eligible_page($post)) return '';
        if (function_exists('wc_get_page_id')) foreach(array('cart','checkout','myaccount') as $page) {
            if ((int)$post->ID===(int)wc_get_page_id($page)) return '';
        }
        $url = get_permalink($post);
        return self::valid_url($url,home_url('/')) ? $url : '';
    }

    public static function response_label($code) {
        $labels=array(200=>'Received by IndexNow; indexing unverified',202=>'Received; key verification pending',400=>'Rejected: invalid request',403=>'Rejected: key not verified',422=>'Rejected: URL or key ownership mismatch',429=>'Rate limited; do not repeat immediately');
        return $labels[$code]??($code===0?'Transport error; receipt unconfirmed':'Unexpected response; receipt unconfirmed');
    }

    private static function history() {
        $rows=get_option(self::RECEIPTS,array());
        return is_array($rows)?$rows:array();
    }

    /** Fail closed for nonpublic or noindex pages. Uses anonymous GET only, no redirects or forwarded auth. */
    private static function public_html($url) {
        $r=wp_safe_remote_get($url,array('timeout'=>8,'redirection'=>0,'limit_response_size'=>1048576));
        if (is_wp_error($r) || (int)wp_remote_retrieve_response_code($r)!==200) return false;
        if (stripos((string)wp_remote_retrieve_header($r,'content-type'),'text/html')===false) return false;
        if (preg_match('/\\b(?:noindex|none)\\b/i',(string)wp_remote_retrieve_header($r,'x-robots-tag'))) return false;
        $body=wp_remote_retrieve_body($r);
        if (!class_exists('WP_HTML_Tag_Processor') || stripos($body,'</head>')===false) return false;
        $p=new WP_HTML_Tag_Processor($body);
        while($p->next_tag()) {
            if ($p->get_tag()==='META' && preg_match('/\\b(?:robots|bingbot|yandex|naver|seznambot)\\b/i',(string)$p->get_attribute('name'))
                && preg_match('/\\b(?:noindex|none)\\b/i',(string)$p->get_attribute('content'))) return false;
            if ($p->get_tag()==='LINK' && preg_match('/\\bcanonical\\b/i',(string)$p->get_attribute('rel'))
                && $p->get_attribute('href')!==$url) return false;
        }
        $robots=wp_safe_remote_get(home_url('/robots.txt'),array('timeout'=>8,'redirection'=>0,'limit_response_size'=>65536));
        if (is_wp_error($robots) || (int)wp_remote_retrieve_response_code($robots)!==200 || !class_exists('SparkSprint_AI_Readiness')) return false;
        foreach(array('bingbot','YandexBot','Naver','SeznamBot','Amazonbot','YepBot') as $bot) {
            if (SparkSprint_AI_Readiness::policy(wp_remote_retrieve_body($robots),$bot,parse_url($url,PHP_URL_PATH)?:'/')!=='Allowed') return false;
        }
        return true;
    }

    /** One URL per explicit click; same URL cannot be repeated for the same revision after acceptance. */
    public static function handle() {
        if (!current_user_can('manage_options') || ($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_die('Administrator POST required.', '', array('response'=>403));
        check_admin_referer(self::ACTION);
        $id=isset($_POST['post_id'])&&is_scalar($_POST['post_id'])?absint($_POST['post_id']):0;
        $post=get_post($id); $url=self::eligible_url($post); $key=self::key();
        if (!$id || !$url || !$key || ($_POST['changed']??'')!=='1') wp_die('Select an eligible published page, configure IndexNow and confirm recent changes.', '', array('response'=>400));
        $rev=(string)$post->post_modified_gmt;
        // Atomic database lease (two-minute cooldown, even after failures).
        // INSERT IGNORE avoids a duplicate-key update granting two concurrent leases.
        global $wpdb;
        $lock='sswa_indexnow_submit_lock_v1'; $now=time();
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND CAST(option_value AS UNSIGNED)<%d",$lock,$now));
        $inserted=$wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name,option_value,autoload) VALUES (%s,%s,%s)",$lock,(string)($now+120),'no'));
        if($inserted!==1) wp_die('Submission cooldown: wait two minutes before retrying.', '', array('response'=>429));
        // Re-read history after obtaining the lease, preventing lost/concurrent receipts.
        $history=self::history();
        foreach($history as $row) if (($row['id']??0)===$id && ($row['revision']??'')===$rev && in_array($row['code']??0,array(200,202),true)) wp_die('This revision was already received. Check indexing with the provider.', '', array('response'=>409));
        if (!self::proof_verified($key)) wp_die('Setup verification pending: the root ownership proof could not be fetched with exact bytes. No indexing request sent.', '', array('response'=>400));
        if (!self::public_html($url)) wp_die('Public page preflight failed (HTTP, crawling policy, noindex or canonical). No indexing request sent.', '', array('response'=>400));
        $result=wp_safe_remote_post(self::ENDPOINT,array(
            'timeout'=>10,'redirection'=>0,'limit_response_size'=>4096,
            'headers'=>array('Content-Type'=>'application/json; charset=utf-8'),
            'body'=>wp_json_encode(array('host'=>parse_url($url,PHP_URL_HOST),'key'=>$key,'urlList'=>array($url))),
        ));
        $code=is_wp_error($result)?0:(int)wp_remote_retrieve_response_code($result);
        array_unshift($history,array('id'=>$id,'url'=>$url,'revision'=>$rev,'utc'=>gmdate('Y-m-d H:i:s'),'code'=>$code));
        update_option(self::RECEIPTS,array_slice($history,0,100),false);
        $return=admin_url('tools.php?page=sparksprint-website-performance');
        wp_safe_redirect($return); exit;
    }

    /** Report evidence is local and read-only; it never discloses the public proof key. */
    public static function report_rows() {
        $rows=array(array('URL','Submission time (UTC)','HTTP response','Outcome'));
        $history=self::history();
        if (!$history) {
            $key=self::key();
            $proof=get_option(self::PROOF_OPTION,array());
            $verified=$key && self::root_site(home_url('/')) && is_array($proof) && !empty($proof['verified']) && ($proof['key_hash']??'')===hash('sha256',$key);
            $status=!$key?'Setup required':($verified?'Local proof fetched; provider receipt not yet recorded':'Setup verification pending');
            $rows[]=array('None','Not recorded','Not available',$status.'; no submission recorded');
        } else {
            foreach(array_slice($history,0,10) as $row) $rows[]=array((string)($row['url']??''),(string)($row['utc']??''),(string)($row['code']?:'No response'),self::response_label((int)$row['code']));
        }
        return $rows;
    }

    public static function render() {
        if (!current_user_can('manage_options')) return;
        echo '<section class="sswa-widget"><h3>On-demand IndexNow submission</h3><p>One notification reaches participating search engines including Bing, Amazon, Naver, Seznam, Yandex and Yep. A receipt is not a crawl, indexed status, or AI citation. Google uses Search Console above. OpenAI/ChatGPT and other independent AI crawlers have no documented submission button here.</p>';
        if (!self::key()) {
            echo '<p><strong>Setup required.</strong> No submission will run until configured.</p>';
            if (!defined('SS_INDEXNOW_KEY') && self::root_site(home_url('/'))) {
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr(self::SETUP).'">';
                wp_nonce_field(self::SETUP);
                echo '<button class="button" type="submit">Generate IndexNow ownership key</button></form>';
            }
            echo '<p>Manual alternative: owner configures SS_INDEXNOW_KEY and serves its matching UTF-8 text proof at the HTTPS website root (actual-key.txt). <a href="https://www.indexnow.org/documentation" target="_blank" rel="noopener noreferrer">Official setup instructions</a>.</p>';
        } else {
            $proof=get_option(self::PROOF_OPTION,array());
            $verified=self::root_site(home_url('/'))&&is_array($proof)&&!empty($proof['verified'])&&($proof['key_hash']??'')===hash('sha256',self::key());
            if ($verified) echo '<p><strong>Public proof fetched successfully</strong> ('.esc_html($proof['utc']).' UTC). This is not provider confirmation.</p>';
            else echo '<p><strong>Key configured; setup verification pending.</strong> If hosting cannot serve the WordPress proof route, use the manual static-file setup.</p>';
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr(self::VERIFY).'">';
            wp_nonce_field(self::VERIFY);
            echo '<button class="button" type="submit">Verify public ownership proof</button></form><p>Each requested submission rechecks the public proof before contacting IndexNow.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr(self::ACTION).'">';
            wp_nonce_field(self::ACTION);
            echo '<label for="sswa-indexnow-post">Recently changed public page: </label><select name="post_id" id="sswa-indexnow-post" required><option value="">Choose a page</option>';
            foreach(get_posts(array('post_type'=>array('page','post'),'post_status'=>'publish','numberposts'=>100,'orderby'=>'modified','order'=>'DESC')) as $post) {
                if(self::eligible_url($post)) echo '<option value="'.(int)$post->ID.'">'.esc_html(get_the_title($post).' (#'.$post->ID.')').'</option>';
            }
            echo '</select><p><label><input type="checkbox" name="changed" value="1" required> I confirm the selected public page was newly published or meaningfully updated and want to submit it.</label></p><button class="button button-primary" type="submit">Notify IndexNow</button></form>';
        }
        echo '<h4>Latest actual submission responses (UTC)</h4><div class="sswa-table"><table class="widefat striped"><thead><tr><th>URL</th><th>Time</th><th>HTTP response</th><th>Outcome</th></tr></thead><tbody>';
        $history=self::history();
        if (!$history) echo '<tr><td colspan="4">No submission recorded.</td></tr>';
        foreach(array_slice($history,0,10) as $row) echo '<tr><td>'.esc_html($row['url']).'</td><td>'.esc_html($row['utc']).'</td><td>'.esc_html($row['code']?:'No response').'</td><td>'.esc_html(self::response_label((int)$row['code'])).'</td></tr>';
        echo '</tbody></table></div></section>';
    }
}
