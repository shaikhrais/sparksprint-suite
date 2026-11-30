<?php
/** Guided owner-only local screenshot collection. No server capture or image upload. */
defined('ABSPATH') || exit;
final class SparkSprint_Screenshot_PDF {
    const PAGE='sparksprint-screenshot-pdf';
    const MAX_PAGES=1000;
    const MAX_IMAGES=100;

    public static function url() { return admin_url('tools.php?page='.self::PAGE); }
    public static function menu() {
        add_management_page('SparkSprint Screenshot and PDF','SS Screenshot & PDF','manage_options',self::PAGE,array(__CLASS__,'screen'));
    }
    public static function assets($hook) {
        if($hook!=='tools_page_'.self::PAGE||!current_user_can('manage_options'))return;
        wp_enqueue_style('ss-screenshot-pdf',plugins_url('assets/screenshot-pdf.css',dirname(__DIR__).'/sparksprint-website-manager.php'),array(),SparkSprint_Website_Manager::VERSION);
        wp_enqueue_script('ss-screenshot-pdf-core',plugins_url('assets/screenshot-pdf-core.js',dirname(__DIR__).'/sparksprint-website-manager.php'),array(),SparkSprint_Website_Manager::VERSION,true);
        wp_enqueue_script('ss-screenshot-pdf',plugins_url('assets/screenshot-pdf.js',dirname(__DIR__).'/sparksprint-website-manager.php'),array('ss-screenshot-pdf-core'),SparkSprint_Website_Manager::VERSION,true);
    }
    public static function boot() {
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_enqueue_scripts',array(__CLASS__,'assets'));
    }
    /** Content routes only; no arbitrary URL input and no account/transactional/private routes. */
    public static function eligible_public($post,$url,$home) {
        if(!$post||($post->post_type??'')!=='page'||($post->post_status??'')!=='publish'||(string)($post->post_password??'')!=='')return false;
        if(!SparkSprint_Website_Manager::public_page_url($url,$home))return false;
        if(class_exists('SparkSprint_SEO')&&is_callable(array('SparkSprint_SEO','bulk_eligible_page'))&&!SparkSprint_SEO::bulk_eligible_page($post))return false;
        if(function_exists('wc_get_page_id'))foreach(array('cart','checkout','myaccount') as $type)if((int)$post->ID===(int)wc_get_page_id($type))return false;
        return true;
    }
    public static function inventory() {
        if(!current_user_can('manage_options'))return array('rows'=>array(),'capped'=>false);
        $home=home_url('/');$rows=array();$seen=array();
        $posts=get_posts(array('post_type'=>'page','post_status'=>'publish','has_password'=>false,'numberposts'=>self::MAX_PAGES+1,'orderby'=>'title','order'=>'ASC','suppress_filters'=>true));
        $capped=count($posts)>self::MAX_PAGES;
        foreach(array_slice($posts,0,self::MAX_PAGES) as $post){
            $url=get_permalink($post);
            if(!is_string($url)||!self::eligible_public($post,$url,$home)||isset($seen[$url]))continue;
            $seen[$url]=true;
            $title=wp_strip_all_tags(get_the_title($post));if($title==='')$title='Published page #'.(int)$post->ID;
            $rows[]=array('id'=>'page-'.(int)$post->ID,'title'=>$title,'url'=>$url,'kind'=>'public');
        }
        // Fixed GET workspaces only; no user/account editing, config, credentials, create or action URLs.
        $workspaces=array();
        if(class_exists('SparkSprint_Portal')&&is_callable(array('SparkSprint_Portal','admin_entrance'))){
            $portal=SparkSprint_Portal::admin_entrance();
            $workspaces[]=array('owner-overview','Owner workspace overview',$portal);
            $workspaces[]=array('staff-preview','Staff layout preview (not actual staff session)',add_query_arg('ss_view','staff',$portal));
            $workspaces[]=array('customer-preview','Customer layout preview (not actual customer session)',add_query_arg('ss_view','customer',$portal));
            if(is_callable(array('SparkSprint_Portal','founder_url'))&&is_callable(array('SparkSprint_Reporting','render_founder_workspace')))
                $workspaces[]=array('founder','Owner founder reporting',SparkSprint_Portal::founder_url());
            if(is_callable(array('SparkSprint_Portal','components_url'))&&class_exists('SparkSprint_Portal_UI'))
                $workspaces[]=array('components','Owner component library',SparkSprint_Portal::components_url());
        }
        if(class_exists('SparkSprint_Reporting')&&current_user_can(SparkSprint_Reporting::CAP))
            $workspaces[]=array('reporting','Business KPI reporting view',admin_url('admin.php?page=sparksprint-reporting'));
        $workspaces[]=array('performance','Website performance report',admin_url('tools.php?page=sparksprint-website-performance'));
        $workspaces[]=array('website-audit','Website SEO audit findings',admin_url('tools.php?page='.SparkSprint_Website_Manager::PAGE));
        // Existing owner-only consolidated directory exposes a narrow, capability-checked view-only catalogue.
        // No arbitrary URL, create/edit/action routes, credential settings or private conversation routes.
        if(is_callable(array('SparkSprint_Backend_Menu','screenshot_routes'))){
            foreach(SparkSprint_Backend_Menu::screenshot_routes() as $item){
                if(!is_array($item)||!is_string($item['label']??null)||!is_string($item['url']??null))continue;
                $workspaces[]=array('directory-'.substr(hash('sha256',$item['url']),0,16),$item['label'],$item['url']);
            }
        }
        foreach($workspaces as $item) {
            // All destinations above are canonical fixed module URLs. Enforce same site origin as a second guard.
            if(!self::same_origin($item[2],$home)||isset($seen[$item[2]]))continue;
            $seen[$item[2]]=true;
            $rows[]=array('id'=>'workspace-'.$item[0],'title'=>$item[1],'url'=>$item[2],'kind'=>'workspace');
        }
        return array('rows'=>$rows,'capped'=>$capped);
    }
    public static function same_origin($url,$home) {
        if(!is_string($url)||!is_string($home)||strlen($url)>2048||preg_match('/[\\x00-\\x20\\x7f]/',$url))return false;
        $u=wp_parse_url($url);$h=wp_parse_url($home);
        return is_array($u)&&is_array($h)&&isset($u['scheme'],$u['host'],$h['scheme'],$h['host'])&&
            in_array(strtolower($u['scheme']),array('http','https'),true)&&strtolower($u['scheme'])===strtolower($h['scheme'])&&
            strcasecmp($u['host'],$h['host'])===0&&($u['port']??null)===($h['port']??null)&&!isset($u['user'])&&!isset($u['pass'])&&!isset($u['fragment']);
    }
    public static function link() {
        if(current_user_can('manage_options'))echo '<p><a class="button" href="'.esc_url(self::url()).'">Open Screenshot &amp; PDF workspace</a> · Guided browser capture; images stay on your device.</p>';
    }
    public static function screen() {
        if(!current_user_can('manage_options'))wp_die('Access denied.','',array('response'=>403));
        $inventory=self::inventory();$rows=$inventory['rows'];
        echo '<div class="wrap ss-shot" id="ss-shot-workspace" data-max-images="'.(int)self::MAX_IMAGES.'"><h1>Screenshot &amp; PDF workspace</h1><p>Collect actual visible browser screenshots and create a single PDF on your device. Nothing is uploaded or saved by this plugin. Browser capture is guided: open a listed route, select that tab in your browser permission prompt, then review the screenshot. You may import a local screenshot instead.</p>';
        echo '<div class="ss-shot-notice"><strong>Privacy first.</strong> Workspace views may contain private client, finance or staff information. Never capture credentials, passwords, tokens, account settings, private messaging, payment information or another user’s session. The browser lets you select a screen, so confirm the intended tab is selected. These are human-selected images; the actual route shown in the captured pixels is not independently verified. Only a visible frame is captured, not an unattended full-page scroll. For mobile or full-page views, use your browser’s local screenshot feature and import the image.</div>';
        if($inventory['capped'])echo '<p class="ss-shot-notice">Public inventory capped at '.(int)self::MAX_PAGES.' published pages. Select a smaller batch; more pages may exist.</p>';
        echo '<label class="ss-shot-ack"><input type="checkbox" id="ss-shot-ack"> I am authorized to capture these pages and have checked the selected screen for private or sensitive information. I understand the downloaded PDF is my responsibility.</label>';
        echo '<div class="ss-shot-controls"><button type="button" class="button" id="ss-shot-select-public">Select public pages (up to '.(int)self::MAX_IMAGES.')</button> <button type="button" class="button" id="ss-shot-clear">Clear local captures</button> <button type="button" class="button button-primary" id="ss-shot-download" disabled>Download captured PDF</button><p id="ss-shot-support">Checking browser screen-capture support…</p><progress id="ss-shot-progress" max="1" value="0" aria-label="Capture progress"></progress><p id="ss-shot-status" role="status" aria-live="polite">No screenshots captured.</p><small>Keep this page open; reloading or leaving clears all in-memory images. Maximum '.(int)self::MAX_IMAGES.' images and 64 MB compressed image data per PDF. Long labels and captions may be shortened to fit the printed page.</small></div>';
        $groups=array('public'=>'Published public pages','workspace'=>'Owner-only business workspace views (review carefully)');
        foreach($groups as $kind=>$label){
            echo '<section class="ss-shot-group"><h2>'.esc_html($label).'</h2><div class="ss-shot-grid">';
            $count=0;foreach($rows as $row){if($row['kind']!==$kind)continue;$count++;
                echo '<article class="ss-shot-route" data-ss-shot-route="'.esc_attr($row['id']).'" data-kind="'.esc_attr($kind).'"><label class="ss-shot-select"><input type="checkbox" class="ss-shot-selected"> <strong class="ss-shot-title">'.esc_html($row['title']).'</strong></label><p><a class="ss-shot-target" href="'.esc_url($row['url']).'" target="_blank" rel="noopener noreferrer">Open page in new tab</a></p><small class="ss-shot-url">'.esc_html($row['url']).'</small><label class="ss-shot-caption">Optional caption <input type="text" maxlength="160" placeholder="e.g. Desktop, homepage"></label><div class="ss-shot-actions"><button type="button" class="button ss-shot-capture" disabled>Capture selected tab</button><label class="ss-shot-import">Import local image <input type="file" class="ss-shot-file" accept="image/jpeg,image/png,image/webp" disabled></label><button type="button" class="button ss-shot-remove" disabled>Remove</button></div><p class="ss-shot-row-status" role="status">Not captured</p><img class="ss-shot-preview" alt="Local screenshot preview" hidden></article>';
            }
            if(!$count)echo '<p>No eligible routes are available.</p>';
            echo '</div></section>';
        }
        echo '<noscript><p>JavaScript is required for local capture and PDF generation. No upload fallback exists.</p></noscript></div>';
    }
}
