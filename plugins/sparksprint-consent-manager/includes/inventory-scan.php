<?php
/** Bounded, owner-triggered inventory of ordinary public HTML responses on this WordPress site. */
defined('ABSPATH') || exit;
final class SSCM_Scan {
    const OPTION='sscm_inventory_scan_v1'; const BATCH=5; const LIMIT=200;
    static function allowed_url($url,$home) {
        $a=wp_parse_url($url);$b=wp_parse_url($home);
        if(!is_array($a)||!is_array($b)||($a['scheme']??'')!=='https'||($b['scheme']??'')!=='https'||strtolower($a['host']??'')!==strtolower($b['host']??'')||($a['port']??443)!==($b['port']??443)||isset($a['user'],$a['pass'])||isset($a['user'])||isset($a['pass'])||isset($a['query'])||isset($a['fragment']))return false;
        $path=rawurldecode($a['path']??'/');$base=rtrim($b['path']??'/','/').'/';
        if(strpos($path,$base)!==0||preg_match('#(?:^|/)(?:wp-admin|wp-json|wp-login\.php|account|my-account|checkout|cart|staff|customer|portal|login|register|order-pay|order-received)(?:/|$)#i',$path)||strpos($path,'..')!==false||strpos($path,'\\')!==false||preg_match('/[\x00-\x1f]/',$path))return false;
        return true;
    }
    static function host_matches($host,$domain){return $host===$domain||substr($host,-strlen('.'.$domain))==='.'. $domain;}
    static function classify_host($host,$own) {
        $host=strtolower(rtrim($host,'.'));$own=strtolower($own);
        if($host===$own)return array('First-party site','review');
        foreach(array('googletagmanager.com'=>array('Google Tag Manager / Google tag','review'), 'google-analytics.com'=>array('Google Analytics','statistics'),'analytics.google.com'=>array('Google Analytics','statistics'),'doubleclick.net'=>array('Google advertising','marketing'),'googleadservices.com'=>array('Google advertising','marketing'),'facebook.com'=>array('Meta','marketing'),'facebook.net'=>array('Meta','marketing'),'clarity.ms'=>array('Microsoft Clarity','statistics'),'youtube.com'=>array('YouTube embed','review'),'youtube-nocookie.com'=>array('YouTube embed','review'),'accounts.google.com'=>array('Google sign-in','review'),'gstatic.com'=>array('Google assets','review'),'cookiebot.com'=>array('Cookiebot CMP','review'),'usercentrics.eu'=>array('Usercentrics CMP','review'),'cookieyes.com'=>array('CookieYes CMP','review')) as $domain=>$info)if(self::host_matches($host,$domain))return $info;
        return array('Unknown or unreviewed service','unclassified');
    }
    static function classify_cookie($name) {
        if(preg_match('/^(_ga(?:_|$)|_gid$|_gat(?:_|$))/',$name))return array('Google Analytics','statistics');
        if(preg_match('/^(_fbp$|_fbc$|fr$)/',$name))return array('Meta','marketing');
        if(preg_match('/^(_clck$|_clsk$)/',$name))return array('Microsoft Clarity','statistics');
        if(preg_match('/^(wordpress_(?:logged_in_|sec_|test_cookie$)|wp_woocommerce_session_|woocommerce_(?:cart_hash|items_in_cart)$|wp_consent_|sscm_choice_v1$)/',$name))return array('WordPress / WooCommerce / consent','necessary');
        return array('Unknown or unreviewed cookie','unclassified');
    }
    // HTML external-resource relations may initiate network activity; ordinary
    // metadata links are kept separately. Unknown relations stay under review.
    // Source: https://html.spec.whatwg.org/multipage/links.html
    static function link_kind($rel,$host,$path) {
        $tokens=preg_split('/\s+/',strtolower(trim((string)$rel)),-1,PREG_SPLIT_NO_EMPTY);
        if(array_intersect($tokens,array('dns-prefetch','preconnect','prefetch','preload','modulepreload','stylesheet','icon','manifest','pingback','prerender')))return 'resource';
        if($tokens===array('profile')&&$host==='gmpg.org'&&$path==='/xfn/11')return 'metadata';
        if($tokens&&!array_diff($tokens,array('canonical','author','license','help','privacy-policy','terms-of-service','alternate','prev','next')))return 'metadata';
        return 'review';
    }
    static function sources($html,$own) {
        if(!class_exists('DOMDocument'))return array();$dom=new DOMDocument();$old=libxml_use_internal_errors(true);$ok=$dom->loadHTML($html,LIBXML_NONET);libxml_clear_errors();libxml_use_internal_errors($old);if(!$ok)return array();$items=array();
        foreach(array('script'=>'src','iframe'=>'src','img'=>'src','video'=>'src','source'=>'src','link'=>'href') as $tag=>$attr){
            foreach($dom->getElementsByTagName($tag) as $node){if(count($items)>=150)break 2;$src=$node->getAttribute($attr);if(strpos($src,'//')===0)$src='https:'.$src;if(!preg_match('#^https?://#i',$src))continue;$h=wp_parse_url($src,PHP_URL_HOST);if(!is_string($h)||!preg_match('/\A[a-z0-9.-]{1,253}\z/iD',$h))continue;$h=strtolower($h);if($h===$own)continue;$path=(string)wp_parse_url($src,PHP_URL_PATH);$kind=$tag==='link'?self::link_kind($node->getAttribute('rel'),$h,$path):'resource';$info=self::classify_host($h,$own);if($kind==='metadata')$info=array('Document metadata link','metadata');elseif($h==='news.google.com'&&strpos($path,'/swg/')===0)$info=array('Google Reader Revenue Manager','review');$items[$tag.'|'.$h.'|'.$kind.'|'.$info[0]]=array('element'=>$tag,'host'=>$h,'service'=>$info[0],'category'=>$info[1],'kind'=>$kind);}
        }
        // A hint is not proof of script execution; do not retain inline source or URL query data.
        foreach(array('Google tag'=>'googletagmanager.com','Google Analytics'=>'google-analytics.com','Meta'=>'connect.facebook.net','Microsoft Clarity'=>'clarity.ms') as $service=>$domain)if(stripos($html,$domain)!==false){$info=self::classify_host($domain,$own);$items['hint|'.$domain]=array('element'=>'source hint','host'=>$domain,'service'=>$service,'category'=>$info[1],'kind'=>'source hint');}
        return array_values($items);
    }
    static function routes() {
        $home=home_url('/');$urls=array($home);$skip=array();
        if(function_exists('wc_get_page_id'))foreach(array('myaccount','cart','checkout') as $name)$skip[]=wc_get_page_id($name);
        foreach(get_posts(array('post_type'=>array('page','post'),'post_status'=>'publish','numberposts'=>self::LIMIT,'orderby'=>'ID','order'=>'ASC','suppress_filters'=>true)) as $post){if(!empty($post->post_password)||in_array((int)$post->ID,$skip,true))continue;$url=get_permalink($post);if(is_string($url)&&self::allowed_url($url,$home))$urls[]=$url;}
        return array_slice(array_values(array_unique(array_filter($urls,static function($url)use($home){return self::allowed_url($url,$home);}))),0,self::LIMIT);
    }
    static function inspect($url,$home) {
        $path=wp_parse_url($url,PHP_URL_PATH)?:'/';$out=array('path'=>$path,'status'=>'not inspected','resources'=>array(),'cookies'=>array());
        if(!self::allowed_url($url,$home))return $out;
        $response=wp_safe_remote_get($url,array('timeout'=>4,'redirection'=>0,'limit_response_size'=>524288,'cookies'=>array(),'user-agent'=>'SparkSprint Consent Inventory/1.0','headers'=>array('Accept'=>'text/html')));
        if(is_wp_error($response)){$out['status']='Request unavailable';return $out;}
        $status=(int)wp_remote_retrieve_response_code($response);$out['status']='HTTP '.$status;if($status!==200)return $out;
        $type=(string)wp_remote_retrieve_header($response,'content-type');if(stripos($type,'text/html')===false){$out['status']='Non-HTML response';return $out;}
        $body=(string)wp_remote_retrieve_body($response);if(strlen($body)>=524288)$out['status']='HTTP 200; truncated HTML';
        $out['resources']=self::sources($body,(string)wp_parse_url($home,PHP_URL_HOST));
        foreach(array_slice(wp_remote_retrieve_cookies($response),0,100) as $cookie){$name=$cookie->name??'';if(!is_string($name)||!preg_match('/\A[a-zA-Z0-9_.-]{1,120}\z/D',$name))continue;$info=self::classify_cookie($name);$out['cookies'][]=array('name'=>$name,'service'=>$info[0],'category'=>$info[1]);}
        return $out;
    }
    static function run() {
        if(!current_user_can('manage_options'))wp_die('Permission denied.');check_admin_referer('sscm_scan_public');
        if(get_transient('sscm_inventory_scan_busy'))wp_safe_redirect(admin_url('admin.php?page=sscm-local&tab=scan'));else{
            set_transient('sscm_inventory_scan_busy',1,30);$urls=self::routes();$home=home_url('/');$report=get_option(self::OPTION,array());$reset=!empty($_POST['reset'])||!is_array($report)||!isset($report['rows'],$report['offset'],$report['route_digest']);$digest=hash('sha256',wp_json_encode($urls));if($reset||$report['route_digest']!==$digest)$report=array('rows'=>array(),'offset'=>0,'route_digest'=>$digest,'started'=>time());
            foreach(array_slice($urls,(int)$report['offset'],self::BATCH) as $url){$row=self::inspect($url,$home);$report['rows'][(int)$report['offset']]=$row;if($row['status']==='HTTP 429'){$report['paused']='Rate limited; stop without retry. Resume only when appropriate.';break;}unset($report['paused']);$report['offset']++;}
            $report['total']=count($urls);$report['updated']=time();$report['rows']=array_slice($report['rows'],0,self::LIMIT);update_option(self::OPTION,$report,false);delete_transient('sscm_inventory_scan_busy');wp_safe_redirect(admin_url('admin.php?page=sscm-local&tab=scan'));}
        exit;
    }
    static function admin() {
        $report=get_option(self::OPTION,array()); ?><p>Inspect ordinary published public HTML from this exact HTTPS site, five pages per click. The scanner never executes scripts, follows redirects, requests discovered third-party URLs, submits forms or stores cookie values. It is an inventory aid; dynamic cookies and actual network traffic still require browser verification.</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="sscm_scan_public"><?php wp_nonce_field('sscm_scan_public'); ?><button class="button button-primary" type="submit">Scan next public pages</button> <button class="button" type="submit" name="reset" value="1">Start new scan</button></form>
        <?php if(!empty($report['paused'])) : ?><p><?php echo esc_html($report['paused']); ?></p><?php endif; ?><?php if(empty($report['rows'])) : ?><p>No report yet.</p><?php else : ?><p>Inspected <?php echo esc_html((int)$report['offset']); ?> of <?php echo esc_html((int)$report['total']); ?> discovered routes (max 200).</p><table class="widefat striped"><thead><tr><th>Public route</th><th>Response</th><th>Service hints</th><th>Response cookie names</th></tr></thead><tbody><?php foreach($report['rows'] as $row) : ?><tr><td><?php echo esc_html($row['path']); ?></td><td><?php echo esc_html($row['status']); ?></td><td><?php foreach($row['resources'] as $r)echo esc_html($r['service'].' — '.$r['host'].' — '.$r['category'].' — '.($r['kind']??'legacy hint')).'<br>'; ?></td><td><?php foreach($row['cookies'] as $r)echo esc_html($r['name'].' — '.$r['service'].' — '.$r['category']).'<br>'; ?></td></tr><?php endforeach; ?></tbody></table><p>Review unknown and service hints before adding them to the public cookie declaration. A report is not a compliance certificate.</p><?php endif;
    }
    static function boot(){add_action('admin_post_sscm_scan_public',array(__CLASS__,'run'));}
}
