<?php
/** Real WordPress smoke; synthetic data only on isolated local CI. */
if (!defined('ABSPATH') || PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || SPARKSPRINT_SYNTHETIC_CI !== true || wp_get_environment_type() !== 'local' ||
    wp_parse_url(home_url('/'), PHP_URL_HOST) !== 'localhost.invalid' ||
    !defined('WP_HTTP_BLOCK_EXTERNAL') || WP_HTTP_BLOCK_EXTERNAL !== true || !current_user_can('manage_options')) {
    throw new RuntimeException('Run only on isolated local WordPress synthetic CI.');
}
(static function () {
    $assertions=0;
    $check=static function($ok,$message) use (&$assertions) {
        if (!$ok) throw new RuntimeException('FAIL: '.$message);
        ++$assertions;
    };

    // Guide links must be a subset of the actual role sidebar, not a separately invented route map.
    $check_guide=static function($html,$role)use($check){
        $check(preg_match('~<section class="ss-portal__guided"[^>]*data-ss-guide-role="'.preg_quote($role,'~').'"[^>]*>(.*?)</section>~s',$html,$match)===1,'Guide renders for real '.$role.' role');
        $guide=$match[1];$allowed=[];
        foreach(SparkSprint_Portal::sidebar_sections() as $items)foreach($items as $item)if(!empty($item['url']))$allowed[]=$item['url'];
        preg_match_all('~href="([^"]+)"~',$guide,$links);
        $check(count($links[1])>0&&strpos($guide,'<form')===false,'Guide is navigation only');
        foreach($links[1] as $encoded){
            $url=html_entity_decode($encoded,ENT_QUOTES,'UTF-8');
            $check(in_array($url,$allowed,true),'Guide destination is authorized sidebar route');
            if(strpos($url,'#')===0)$check(strpos($html,'id="'.substr($url,1).'"')!==false,'Guide fragment has a rendered workspace target');
        }
        return $guide;
    };

    require_once ABSPATH.'wp-admin/includes/user.php';
    $admin_id=get_current_user_id(); $ids=array(); $fixture_posts=array(); $old_get=$_GET; $old_request=$_REQUEST;
    try {
        SparkSprint_Portal::install();
        $check(SparkSprint_Portal::role(wp_get_current_user())==='administrator','administrator role resolved');
        $check(!SparkSprint_Portal::restricted(wp_get_current_user()),'administrator recovery preserved');
        $_GET=array();
        $check(SparkSprint_Portal::admin_bar(true),'administrator toolbar remains available outside portal');
        $_GET=array('ss_portal'=>'admin');
        $check(!SparkSprint_Portal::admin_bar(true),'administrator standalone portal hides native toolbar');
        $check(SparkSprint_Portal::role(new WP_User(0))==='guest','guest resolved');
        $check(strpos(SparkSprint_Portal::url(),'?ss_portal=1')!==false,'portal route uses home URL with query');
        $check(strpos(SparkSprint_Portal::admin_entrance(),'?ss_portal=admin')!==false,'separate administrator entrance');
        $check(SparkSprint_Portal::login_redirect(admin_url(),SparkSprint_Portal::admin_entrance(),wp_get_current_user())===SparkSprint_Portal::admin_entrance(),'administrator redirects to dedicated route');
        $_GET=array('ss_portal'=>'1');
        $check(SparkSprint_Portal::is_portal_request(),'portal request identified');
        $check(basename(SparkSprint_Portal::portal_template('original.php'))==='portal.php','dedicated portal template selected');
        SparkSprint_Portal::enqueue_portal_styles();
        $check(wp_style_is('sparksprint-portal','enqueued'),'scoped portal stylesheet enqueued');
        $_GET=array('ss_portal'=>array('1'));
        $check(!SparkSprint_Portal::is_portal_request(),'non-string portal request ignored');
        $check(SparkSprint_Portal::portal_template('original.php')==='original.php','public theme template remains unchanged');
        $_REQUEST=array('redirect_to'=>'https://example.invalid/');
        $check(!SparkSprint_Portal::is_native_portal_login() && SparkSprint_Portal::login_header_text('WordPress')==='WordPress','regular native login untouched');
        $_REQUEST=array('redirect_to'=>wp_slash(SparkSprint_Portal::url()));
        $check(SparkSprint_Portal::is_native_portal_login(),'native login exact portal return detected');
        $check(SparkSprint_Portal::login_header_url('https://example.invalid/')===SparkSprint_Portal::url(),'native portal logo link remains same-site');
        SparkSprint_Portal::enqueue_native_login_styles();
        $check(wp_style_is('sparksprint-portal-native-login','enqueued'),'scoped native login stylesheet enqueued');
        ob_start(); SparkSprint_Portal::render_view(); $html=ob_get_clean();
        $check(strpos($html,'WordPress administration and recovery')!==false && strpos($html,'Sign out')!==false,'administrator recovery card renders');
        $check(strpos($html,'user-new.php')!==false && strpos($html,'users.php')!==false,'Administrator can open native user creation and management');

        $check(strpos($html,'Signed in as: Administrator')!==false,'administrator actual role badge visible');
        $check(strpos($html,'<header class="ss-portal__workspace-header"')===false && strpos($html,'ss-portal__sidebar')<strpos($html,'ss-portal__app-account'),'no top bar; identity and logout reside in sidebar');
        $check(substr_count($html,'class="ss-app-title"')===1 && strpos($html,'Agency operations')===false && strpos($html,'Viewing: Admin')===false,'single concise actual-role heading; redundant hero and view label removed');
        $check(strpos($html,'<details class="ss-portal__menu" id="ss-portal-nav-details" open>')!==false && strpos($html,'Skip to workspace content')!==false,'native accessible responsive menu renders');
        $admin_sections=SparkSprint_Portal::sidebar_sections();
        $check(isset($admin_sections['Growth and sales'],$admin_sections['Clients and operations'],$admin_sections['Marketing and communications'],$admin_sections['System']),'administrator role navigation groups');
        if (class_exists('SparkSprint_Leads')) $check(strpos($html,'page=sparksprint-leads')!==false,'existing lead admin route linked');
        if (class_exists('SparkSprint_VoIP')) $check(strpos($html,'page=ss-voip')!==false,'VoIP configuration/admin route linked');
        $check(strpos($html,'Staff preview')!==false && strpos($html,'Customer preview')!==false,'administrator can navigate all three views');
        if (class_exists('SparkSprint_Sales') && current_user_can(SparkSprint_Sales::WORK_CAP)) {
            $check(strpos($html,'page=sparksprint-sales')!==false,'Sales administration uses existing permitted route');
        }
        if (class_exists('SparkSprint_Customers')) {
            SparkSprint_Customers::register_post_type();
            ob_start(); SparkSprint_Portal::render_view(); $html=ob_get_clean();
            $check(strpos($html,'post_type=ss_customer_business')!==false,'Customers administration uses existing permitted route');
            $check(strpos($html,'Customer onboarding checklist')!==false && strpos($html,'post-new.php?post_type=ss_customer_business')!==false,'Administrator onboarding links use native permitted routes');
        }
        $check(strpos($html,'ss-portal-workflow-directory')!==false && strpos($html,'WordPress admin')!==false,'Owner workflow directory labels real native and legacy destinations');
        $owner_guide=$check_guide($html,'administrator');
        $check(strpos($owner_guide,'Build pipeline')!==false&&strpos($owner_guide,'Workflow guide · not completion status')!==false,'Owner guide uses recommended work stages and no fabricated progress');
        if(is_callable(array('SparkSprint_Reporting','render_founder_workspace'))){
            $_GET=array('ss_portal'=>'admin','ss_workspace'=>'founder');
            $check(SparkSprint_Portal::owner_workspace()==='founder','Canonical owner-selected native workspace');
            ob_start();SparkSprint_Portal::render_view();$founder=ob_get_clean();
            $check(substr_count($founder,'id="ss-founder-workspace"')===1 && strpos($founder,'id="ss-monthly-kpi-entry"')!==false && strpos($founder,'id="ss-founder-tracker"')!==false,'Existing Reporting native forms rendered once');
            $check(strpos($founder,'id="ssrd-overview"')===false && strpos($founder,'id="ss-portal-workflow-directory"')===false,'Selected founder page does not duplicate owner overview');
            $_GET=array('ss_portal'=>'admin','ss_workspace'=>array('founder'));
            $check(SparkSprint_Portal::owner_workspace()==='overview','Malformed workspace query does not route');
            $_GET=array('ss_portal'=>'admin','ss_workspace'=>'founder','ss_view'=>'staff');
            $check(SparkSprint_Portal::owner_workspace()==='overview','Administrator preview never opens real founder data');
            $_GET=array('ss_portal'=>'admin');
        }
        $_GET=array('ss_portal'=>'admin','ss_workspace'=>'components');
        $check(SparkSprint_Portal::owner_workspace()==='components','Owner component library selected');
        ob_start();SparkSprint_Portal::render_view();$catalog=ob_get_clean();
        $check(substr_count($catalog,'id="ssui-library"')===1 && strpos($catalog,'Component library')!==false && strpos($catalog,'data-ssui-tabs')!==false && strpos($catalog,'<dialog')!==false,'Actual HTML5 component catalogue rendered');
        $check(strpos($catalog,'<form')===false && strpos($catalog,'id="ssrd-overview"')===false && strpos($catalog,'admin-post.php')===false,'Catalogue examples cannot mutate business data');
        $check(strpos($catalog,'ssui-toolbar')!==false && strpos($catalog,'data-ssui-menu-toggle')!==false && strpos($catalog,'aria-controls="ss-portal-nav-details"')!==false,'Reusable toolbar and native sidebar controller');
        $check(strpos(SparkSprint_Portal_UI::tokens_css(),'--ssui-navy:#172336')!==false,'Trusted original design tokens available');
        $_GET=array('ss_portal'=>'admin','ss_workspace'=>'components','ss_view'=>'customer');
        $check(SparkSprint_Portal::owner_workspace()==='overview','Preview cannot enter component catalogue');
        $_GET=array('ss_portal'=>'admin');
        $admin_roles=wp_get_current_user()->roles;
        $admin_caps=wp_get_current_user()->allcaps;
        foreach (array('staff'=>'Staff workspace preview','customer'=>'Customer workspace preview') as $view=>$heading) {
            $_GET=array('ss_portal'=>'1','ss_view'=>$view);
            $check(SparkSprint_Portal::admin_view()===$view,'authorized admin preview route');
            ob_start(); SparkSprint_Portal::render_view(); $html=ob_get_clean();
            $check(strpos($html,$heading)!==false && strpos($html,'Read-only administrator preview')!==false,'read-only preview heading and disclosure');
            $view_label=$view==='staff' ? 'Staff preview' : 'Customer preview';
            $check(strpos($html,'Signed in as: Administrator')!==false && strpos($html,'Viewing: '.$view_label)!==false,'admin badge unchanged in separate preview');
            $preview_sections=SparkSprint_Portal::sidebar_sections();
            $check(count($preview_sections)===1 && !isset($preview_sections['System']) && strpos($html,'page=ss-voip')===false,'admin preview sidebar excludes actual operations links');
            $check(strpos($html,'<form')===false && strpos($html,'admin-post.php')===false,'preview has no write form or posting endpoint');
            $check(strpos($html,'id="ss-portal-guided-actions"')===false,'Read-only preview has no actionable role guide');
            $check(get_current_user_id()===$admin_id && wp_get_current_user()->roles===$admin_roles && wp_get_current_user()->allcaps===$admin_caps,'identity and roles unchanged');
        }
        $_GET=array('ss_portal'=>'1','ss_view'=>array('staff'));
        $check(SparkSprint_Portal::admin_view()==='admin','malformed view falls back to Admin');
        wp_set_current_user(0);
        ob_start(); SparkSprint_Portal::render_view(); $html=ob_get_clean();
        $check(strpos($html,'ss-portal-loginform')!==false && strpos($html,'wp-login.php')!==false && strpos($html,'name="redirect_to"')!==false,'native WordPress login form and return route rendered');
        $check(strpos($html,'Reset password')!==false && strpos($html,'lostpassword')!==false,'native recovery link rendered');
        $check(strpos($html,'id="ss-portal-guided-actions"')===false,'Guest has no private role guide');
        wp_set_current_user($admin_id);
        $suffix=substr(wp_generate_uuid4(),0,8);
        $customer=wp_insert_user(array('user_login'=>'ss-portal-c-'.$suffix,'user_pass'=>wp_generate_password(),'user_email'=>'ss-portal-c-'.$suffix.'@example.invalid','role'=>SparkSprint_Portal::CUSTOMER_ROLE));
        $check(!is_wp_error($customer) && $customer,'customer fixture created'); $ids[]=$customer;
        $other=wp_insert_user(array('user_login'=>'ss-portal-o-'.$suffix,'user_pass'=>wp_generate_password(),'user_email'=>'ss-portal-o-'.$suffix.'@example.invalid','role'=>'subscriber'));
        $check(!is_wp_error($other) && $other,'unassigned fixture created'); $ids[]=$other;
        $check(SparkSprint_Portal::role(get_user_by('id',$customer))==='customer','customer role resolved');
        $check(SparkSprint_Portal::role(get_user_by('id',$other))==='other','unassigned role resolved');
        $check(SparkSprint_Portal::role_label(get_user_by('id',$customer))==='Customer' && SparkSprint_Portal::role_label(get_user_by('id',$other))==='Unassigned','actual customer and unassigned role labels');
        wp_set_current_user($customer);
        $_GET=array('ss_portal'=>'admin');ob_start();SparkSprint_Portal::render_view();$denied=ob_get_clean();
        $check(strpos($denied,'Administrator access required')!==false && strpos($denied,'ssrd-overview')===false,'customer denied dedicated administrator route');
        $_GET=array('ss_portal'=>'admin','ss_workspace'=>'founder');
        ob_start();SparkSprint_Portal::render_view();$founder_denied=ob_get_clean();
        $check(SparkSprint_Portal::owner_workspace()==='overview' && strpos($founder_denied,'ss-founder-workspace')===false && strpos($founder_denied,'Administrator access required')!==false,'Real customer cannot request owner founder data');
        $_GET=array('ss_portal'=>'admin','ss_workspace'=>'components');
        ob_start();SparkSprint_Portal::render_view();$catalog_denied=ob_get_clean();
        $check(SparkSprint_Portal::owner_workspace()==='overview' && strpos($catalog_denied,'id="ssui-library"')===false && strpos($catalog_denied,'Administrator access required')!==false,'Customer cannot access the owner component catalogue');


        $_GET=array('ss_portal'=>'1');
        $check(SparkSprint_Portal::restricted(wp_get_current_user()) && !SparkSprint_Portal::admin_bar(true),'Customer backend and admin toolbar always restricted');
        $check(SparkSprint_Portal::login_redirect(admin_url(),'',wp_get_current_user())===SparkSprint_Portal::url(),'Customer login redirects to dedicated portal');
        wp_set_current_user($admin_id);
        if (class_exists('SparkSprint_Customers')) {
            $business_names=array('Synthetic own '.$suffix,'Synthetic other '.$suffix);
            foreach (array($customer,$other) as $index=>$owner) {
                $pid=wp_insert_post(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>$business_names[$index]),true);
                $check(!is_wp_error($pid) && $pid,'synthetic account-specific fixture');
                $fixture_posts[]=$pid;
                update_post_meta($pid,SparkSprint_Customers::USER_META,$owner);
                update_post_meta($pid,SparkSprint_Customers::STATUS_META,'active');
                update_post_meta($pid,SparkSprint_Customers::SERVICE_META,'Synthetic service');
            }
            $_GET=array('ss_portal'=>'1','ss_view'=>'customer','customer_id'=>(string)$other);
            ob_start(); SparkSprint_Portal::render_view(); $html=ob_get_clean();
            $check(strpos($html,$business_names[0])===false && strpos($html,$business_names[1])===false,'admin preview never renders assigned customer data');
            wp_set_current_user($customer);
            $_GET=array('ss_portal'=>'1','ss_view'=>'staff','customer_id'=>(string)$other);
            $check(SparkSprint_Portal::admin_view()===null,'customer direct staff preview parameter ignored');
            ob_start(); SparkSprint_Portal::render_view(); $html=ob_get_clean();
            $check(strpos($html,$business_names[0])!==false && strpos($html,$business_names[1])===false,'customer sees own business only despite supplied account ID');
            $check(strpos($html,'Signed in as: Customer')!==false,'customer actual badge rendered');
            $customer_guide=$check_guide($html,'customer');
            $check(strpos($customer_guide,'Tell us what you need')!==false&&strpos($customer_guide,'page=sparksprint-leads')===false,'Customer sees service guide, never owner routes');
            if(class_exists('SparkSprint\\Contracts\\Plugin'))$check(strpos($customer_guide,'href="#ss-contracts"')!==false,'Customer guide exposes existing private contracts destination');
            $customer_sections=SparkSprint_Portal::sidebar_sections();
            $check(isset($customer_sections['My business'],$customer_sections['Overview']) && count($customer_sections)===2,'customer sees own role navigation only');
            $check(strpos($html,'#ss-portal-customer')!==false && (strpos($html,'#ssrd-billing')!==false || strpos($html,'Customer access not yet implemented')!==false) && strpos($html,'page=ss-voip')===false,'customer links only actual profile, future features clearly unavailable');
            $check(strpos($html,'Administrator workspace views')===false && strpos($html,'Read-only administrator preview')===false,'customer never sees administrator preview navigation');
            $check(SparkSprint_Customers::current_business_id()===(int)$fixture_posts[0],'mapped customer resolves canonical business ID');
            // Verify the actual content module if installed. Additionally simulate its absence.
            global $shortcode_tags;
            $content_tag='sparksprint_customer_content';
            $saved_content_cb=$shortcode_tags[$content_tag]??null;
            try {
                if (!shortcode_exists($content_tag)) add_shortcode($content_tag, static function(){return '<p>Synthetic artwork section</p>';});
                ob_start(); SparkSprint_Portal::render_view(); $content_html=ob_get_clean();
                $check(strpos($content_html,'#ss-portal-content-approval')!==false && strpos($content_html,'id="ss-portal-content-approval"')!==false,'Mapped customer sees available artwork workspace');
                remove_shortcode($content_tag);
                ob_start(); SparkSprint_Portal::render_view(); $content_html=ob_get_clean();
                $check(strpos($content_html,'id="ss-portal-content-approval"')===false && strpos($content_html,'No linked business or content approval module')!==false,'Missing optional artwork module fails closed');
                $missing_guide=$check_guide($content_html,'customer');
                $check(strpos($missing_guide,'href="#ss-portal-content-approval"')===false,'Guide omits unavailable artwork destination');
                add_shortcode($content_tag, $saved_content_cb ?: static function(){return '<p>Synthetic artwork section</p>';});
                wp_set_current_user($admin_id);
                $_GET=array('ss_portal'=>'1','ss_view'=>'customer');
                ob_start(); SparkSprint_Portal::render_view(); $preview=ob_get_clean();
                $check(strpos($preview,'id="ss-portal-content-approval"')===false && strpos($preview,'Customer onboarding checklist')===false,'Read-only admin preview never renders artwork or onboarding forms');
                wp_set_current_user($customer);
                $_GET=array('ss_portal'=>'1','business_id'=>(string)$fixture_posts[1]);
                delete_post_meta($fixture_posts[0],SparkSprint_Customers::USER_META);
                ob_start(); SparkSprint_Portal::render_view(); $content_html=ob_get_clean();
                $check(SparkSprint_Customers::current_business_id()===0 && strpos($content_html,'id="ss-portal-content-approval"')===false && strpos($content_html,'No linked business or content approval module')!==false,'Cleared mapping disables artwork; supplied business ID ignored');
                $unmapped_guide=$check_guide($content_html,'customer');
                $check(strpos($unmapped_guide,'Check profile')!==false&&strpos($unmapped_guide,'href="#ss-contracts"')===false,'Unmapped customer gets profile guidance only');
                update_post_meta($fixture_posts[0],SparkSprint_Customers::USER_META,$customer);
                wp_set_current_user($other);
                ob_start(); SparkSprint_Portal::render_view(); $content_html=ob_get_clean();
                $check(strpos($content_html,'id="ss-portal-content-approval"')===false,'Mapped subscriber without dedicated role does not see artwork workspace');
            } finally {
                remove_shortcode($content_tag);
                if ($saved_content_cb!==null) add_shortcode($content_tag,$saved_content_cb);
            }
        }
        wp_set_current_user($other);
        $check(!SparkSprint_Portal::restricted(wp_get_current_user()),'other role restrictions remain unchanged');
        $_GET=array('ss_portal'=>'1');
        $check(!SparkSprint_Portal::admin_bar(true),'standalone portal suppresses native toolbar for unassigned users');
        $_GET=array();
        $check(SparkSprint_Portal::admin_bar(true),'public non-portal toolbar preference preserved');
        $_GET=array('ss_portal'=>'1','ss_view'=>'admin');
        $check(SparkSprint_Portal::admin_view()===null,'ordinary user direct admin URL ignored');
        ob_start(); SparkSprint_Portal::render_view(); $html=ob_get_clean();
        $check(strpos($html,'Signed in as: Unassigned')!==false,'unassigned actual badge rendered');
        $check(strpos($html,'user-new.php')===false,'Unassigned account cannot view user creation');
        $check(strpos($html,'No workspace is assigned')!==false && strpos($html,'WordPress administration and recovery')===false,'unassigned account does not see administrative workspace');
        $check(strpos($html,'id="ss-portal-guided-actions"')===false,'Unassigned account has no lifecycle action guide');
        wp_set_current_user($admin_id);
        if (class_exists('SparkSprint_Account_Management') && count($fixture_posts)>=2) {
            SparkSprint_Account_Management::install();
            $manager=wp_insert_user(array('user_login'=>'ss-portal-am-'.$suffix,'user_pass'=>wp_generate_password(),'user_email'=>'ss-portal-am-'.$suffix.'@example.invalid','role'=>SparkSprint_Account_Management::ROLE));
            $check(!is_wp_error($manager)&&$manager,'synthetic actual account manager');$ids[]=$manager;
            update_post_meta($fixture_posts[0],SparkSprint_Account_Management::OWNER,$manager);
            update_post_meta($fixture_posts[1],SparkSprint_Account_Management::OWNER,$admin_id);
            wp_set_current_user($manager);$_GET=array('ss_portal'=>'1','business_id'=>(string)$fixture_posts[1]);
            $check(SparkSprint_Portal::role(wp_get_current_user())==='account_manager' && SparkSprint_Portal::restricted(wp_get_current_user()),'Actual account manager role and portal restriction');
            ob_start();SparkSprint_Portal::render_view();$account_manager_html=ob_get_clean();
            $check(strpos($account_manager_html,'Signed in as: Account Manager')!==false && strpos($account_manager_html,$business_names[0])!==false && strpos($account_manager_html,$business_names[1])===false,'Account manager sees only assigned tenant despite query');
            $check(strpos($account_manager_html,'ss_account_assign')===false && strpos($account_manager_html,'ss_account_followup')!==false && strpos($account_manager_html,'Founder plan and KPI reporting')===false,'Account manager can follow up, not reassign or read owner reporting');
            $account_guide=$check_guide($account_manager_html,'account_manager');
            $check(strpos($account_guide,'ss_account_queue=priority')!==false&&strpos($account_guide,'page=sparksprint-leads')===false,'Account manager guide links assigned priority queue only');
            wp_set_current_user($admin_id);
        }
        if (class_exists('SparkSprint_Sales')) {
            foreach (array('sparksprint_sales_manager'=>'Sales Manager','sparksprint_sales_agent'=>'Sales Staff') as $role=>$label) {
                $uid=wp_insert_user(array('user_login'=>$role.'-'.$suffix,'user_pass'=>wp_generate_password(),'user_email'=>$role.'-'.$suffix.'@example.invalid','role'=>$role));
                $check(!is_wp_error($uid) && $uid,'synthetic sales role user');
                $ids[]=$uid;
                wp_set_current_user($uid);
                $_GET=array('ss_portal'=>'1','ss_view'=>'admin');
                $check(SparkSprint_Portal::role_label(wp_get_current_user())===$label && SparkSprint_Portal::admin_view()===null,'actual sales role and admin preview ignored');
                ob_start(); SparkSprint_Portal::render_view(); $html=ob_get_clean();
                $check(strpos($html,'Signed in as: '.$label)!==false && strpos($html,'Administrator workspace views')===false,'sales role badge rendered without admin preview');
                $sales_guide=$check_guide($html,$role==='sparksprint_sales_manager'?'sales_manager':'sales_agent');
                $check(strpos($sales_guide,'href="#ss-portal-sales"')!==false&&strpos($sales_guide,'page=ss-voip')===false,'Actual sales guide uses assigned workspace and no administrator transport route');
                $staff_sections=SparkSprint_Portal::sidebar_sections();
                $check(isset($staff_sections['My assigned work'],$staff_sections['Overview']) && count($staff_sections)===2 && strpos($html,'#ss-portal-sales')!==false,'staff uses actual assigned-work flow');
                $check(strpos($html,'page=ss-voip')===false && strpos($html,'page=sparksprint-leads')===false && strpos($html,'Staff access not yet implemented')!==false,'staff no admin or unavailable task access');
                $voip_available=class_exists('SparkSprint_VoIP') && is_callable(array('SparkSprint_VoIP','render_call_preparation'));
                $check($voip_available ? strpos($html,'#ss-portal-calling')!==false : strpos($html,'Calling workspace not installed or available')!==false,'calling feature availability reflected');
                wp_set_current_user($admin_id);
            }
        }
        if(class_exists('SparkSprint_Role_Dashboards')&&class_exists('SparkSprint_Delivery_Projects')){
            SparkSprint_Role_Dashboards::install();
            $delivery=wp_insert_user(['user_login'=>'ss-portal-delivery-'.$suffix,'user_pass'=>wp_generate_password(),'user_email'=>'ss-portal-delivery-'.$suffix.'@example.invalid','role'=>'sparksprint_delivery_staff']);
            $check(!is_wp_error($delivery)&&$delivery,'synthetic real delivery role user');$ids[]=$delivery;
            wp_set_current_user($delivery);$_GET=['ss_portal'=>'1','ss_view'=>'admin'];
            ob_start();SparkSprint_Portal::render_view();$delivery_html=ob_get_clean();
            $delivery_guide=$check_guide($delivery_html,'delivery_staff');
            $check(strpos($delivery_guide,'href="#ssrd-delivery"')!==false&&strpos($delivery_guide,'page=sparksprint-leads')===false,'Delivery guide opens assigned tasks only');
        }
    } finally {
        wp_set_current_user($admin_id); $_GET=$old_get; $_REQUEST=$old_request;
        wp_dequeue_style('sparksprint-portal'); wp_dequeue_style('sparksprint-portal-native-login');
        foreach($fixture_posts as $id) wp_delete_post($id,true);
        foreach($ids as $id) wp_delete_user($id);
    }
    echo "portal: ".$assertions." WordPress assertions passed.\n";
})();
