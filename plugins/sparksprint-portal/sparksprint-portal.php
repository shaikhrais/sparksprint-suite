<?php
/**
 * Plugin Name: SparkSprint Portal
 * Description: WordPress-authenticated role-based workspace and opt-in dashboard navigation restriction.
 * Version: 0.8.4
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 */
defined('ABSPATH') || exit;
require_once __DIR__.'/feedback.php';
require_once __DIR__.'/backend-menu.php';
require_once __DIR__.'/design-system.php';

final class SparkSprint_Portal {
    const CUSTOMER_ROLE = 'sparksprint_customer';
    const VERSION = '0.8.4';

    public static function boot() {
        SparkSprint_Portal_Feedback::boot();
        SparkSprint_Backend_Menu::boot();
        add_action('template_redirect', array(__CLASS__, 'prepare_portal'), 0);
        add_filter('template_include', array(__CLASS__, 'portal_template'), 99);
        add_filter('body_class',array(__CLASS__,'portal_body_class'));
        add_action('admin_init', array(__CLASS__, 'restrict_admin'), 1);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_portal_styles'));
        add_action('login_enqueue_scripts', array(__CLASS__, 'enqueue_native_login_styles'));
        add_filter('login_headerurl', array(__CLASS__, 'login_header_url'));
        add_filter('login_headertext', array(__CLASS__, 'login_header_text'));
        add_filter('login_redirect', array(__CLASS__, 'login_redirect'), 20, 3);
        add_filter('show_admin_bar', array(__CLASS__, 'admin_bar'));
        add_filter('sparksprint_sales_workspace_url', array(__CLASS__, 'sales_url'));
    }

    public static function install($network_wide = false) {
        if ($network_wide && is_multisite()) {
            wp_die('Activate SparkSprint Portal individually on each site.');
        }
        add_role(self::CUSTOMER_ROLE, 'SparkSprint Customer', array('read' => true));
    }

    public static function url() {
        return add_query_arg('ss_portal', '1', home_url('/'));
    }

    public static function admin_entrance() { return add_query_arg('ss_portal','admin',home_url('/')); }

    public static function admin_request() { return isset($_GET['ss_portal']) && $_GET['ss_portal']==='admin'; }

    public static function role($user) {
        if (!$user instanceof WP_User || !$user->exists()) return 'guest';
        if (user_can($user, 'manage_options') || is_super_admin($user->ID)) return 'administrator';
        if (class_exists('SparkSprint_Account_Management') && SparkSprint_Account_Management::manager($user)) return 'account_manager';
        if (user_can($user, 'sparksprint_sales_manage')) return 'sales_manager';
        if (user_can($user, 'sparksprint_sales_work')) return 'sales_agent';
        if (in_array(self::CUSTOMER_ROLE, $user->roles, true)) return 'customer';
        if (in_array('sparksprint_delivery_staff', $user->roles, true) && user_can($user, 'sparksprint_delivery_work')) return 'delivery_staff';
        return 'other';
    }

    public static function role_label($user) {
        $labels = array(
            'administrator' => 'Administrator',
            'sales_manager' => 'Sales Manager',
            'sales_agent' => 'Sales Staff',
            'customer' => 'Customer',
            'account_manager' => 'Account Manager',
            'delivery_staff' => 'Service Delivery Staff',
            'other' => 'Unassigned',
            'guest' => 'Guest',
        );
        return $labels[self::role($user)] ?? 'Unassigned';
    }

    public static function restricted($user) {
        // Customer portal is always the only interactive workspace for the dedicated business customer role.
        $role = self::role($user);
        if (in_array($role,['customer','account_manager'],true)) return true;
        // Staff restriction remains opt-in; existing admin and unrelated WordPress roles are unaffected.
        if (!defined('SPARKSPRINT_RESTRICT_WP_ADMIN') || SPARKSPRINT_RESTRICT_WP_ADMIN !== true) return false;
        if (in_array($role, array('sales_agent', 'sales_manager'), true)) return class_exists('SparkSprint_Sales');
        return false;
    }

    public static function login_redirect($redirect, $requested, $user) {
        if ($requested===self::admin_entrance() && $user instanceof WP_User) return self::role($user)==='administrator'?self::admin_entrance():self::url();
        if ($requested===self::url() && $user instanceof WP_User && self::role($user)==='administrator') return self::admin_entrance();
        return self::restricted($user) ? self::url() : $redirect;
    }

    public static function restrict_admin() {
        if (!is_user_logged_in()) return;
        $user=wp_get_current_user();
        if (!self::restricted($user)) return;
        // Core form and AJAX handlers retain their own capability and nonce checks.
        global $pagenow;
        if (wp_doing_ajax() || $pagenow === 'admin-post.php') return;
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            wp_die('Use your assigned workspace.', '', array('response' => 403));
        }
        wp_safe_redirect(self::url(), 302);
        exit;
    }

    public static function admin_bar($show) {
        return self::is_portal_request() || self::restricted(wp_get_current_user()) ? false : $show;
    }

    public static function sales_url($url) {
        $role = self::role(wp_get_current_user());
        return in_array($role, array('sales_agent', 'sales_manager'), true) ? self::url() : $url;
    }

    public static function is_portal_request() {
        return isset($_GET['ss_portal']) && in_array($_GET['ss_portal'],array('1','admin'),true);
    }

    public static function portal_body_class($classes) { if(self::is_portal_request())$classes[]='ss-portal-page';return $classes; }

    public static function enqueue_portal_styles() {
        if (!self::is_portal_request()) return;
        wp_enqueue_style('sparksprint-portal', plugin_dir_url(__FILE__) . (is_user_logged_in() ? 'assets/app.css' : 'assets/portal.css'), array(), self::VERSION);
        wp_enqueue_script('sparksprint-portal-ui',plugin_dir_url(__FILE__).'assets/portal-ui.js',array(),self::VERSION,true);
        if (is_user_logged_in()) {
            wp_enqueue_style('sparksprint-ui-tokens',plugin_dir_url(__FILE__).'assets/ui-tokens.css',array(),self::VERSION);
            wp_enqueue_style('sparksprint-portal-design-system',plugin_dir_url(__FILE__).'assets/design-system.css',array('sparksprint-portal','sparksprint-ui-tokens'),self::VERSION);
            wp_enqueue_script('sparksprint-portal-design-system',plugin_dir_url(__FILE__).'assets/design-system.js',array('sparksprint-portal-ui'),self::VERSION,true);
        }
    }

    // Scope wp-login.php styling to the portal's exact, same-site return URL.
    // Regular administrator login/recovery routes remain untouched.
    public static function is_native_portal_login() {
        return isset($_REQUEST['redirect_to']) && is_string($_REQUEST['redirect_to']) &&
            in_array(wp_unslash($_REQUEST['redirect_to']),array(self::url(),self::admin_entrance()),true);
    }

    public static function login_header_url($url) {
        return self::is_native_portal_login() ? self::url() : $url;
    }

    public static function login_header_text($text) {
        return self::is_native_portal_login() ? 'SparkSprint sign in' : $text;
    }

    public static function enqueue_native_login_styles() {
        if (!self::is_native_portal_login()) return;
        wp_enqueue_style('sparksprint-portal-native-login', plugin_dir_url(__FILE__) . 'assets/native-login.css', array('login'), self::VERSION);
        $logo_id = absint(get_theme_mod('custom_logo'));
        $logo = $logo_id ? wp_get_attachment_image_url($logo_id, 'full') : false;
        // Verified existing first-party brand media; do not copy or fetch it from PHP.
        if (!$logo && strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST)) === 'sparksprint.ca') {
            $logo = 'https://sparksprint.ca/wp-content/uploads/2023/12/logo-1-3.png';
        }
        // Existing local site logo only. Conservative URL characters keep inline CSS inert.
        // Native login retains its accessible text fallback when no logo is configured.
        if (is_string($logo) && preg_match('#\Ahttps?://[A-Za-z0-9._~:/%?=&+-]+\z#D', $logo) &&
            wp_parse_url($logo, PHP_URL_HOST) === wp_parse_url(home_url('/'), PHP_URL_HOST)) {
            wp_add_inline_style('sparksprint-portal-native-login', '.login h1 a{background-image:url("' . $logo . '");background-size:contain;width:220px;max-width:100%;height:84px;overflow:hidden;text-indent:-9999px;}');
        }
    }

    // Admin preview is a presentation choice only, never a role switch.
    public static function admin_view() {
        if (!is_user_logged_in() || self::role(wp_get_current_user()) !== 'administrator') return null;
        $requested = isset($_GET['ss_view']) && is_string($_GET['ss_view']) ? wp_unslash($_GET['ss_view']) : '';
        return in_array($requested, array('admin', 'staff', 'customer'), true) ? $requested : 'admin';
    }

    public static function founder_url() {
        return add_query_arg('ss_workspace','founder',self::admin_entrance());
    }

    private static function founder_available() {
        return self::admin_view()==='admin' && current_user_can('manage_options') &&
            is_callable(array('SparkSprint_Reporting','render_founder_workspace'));
    }

    public static function components_url() {
        return add_query_arg('ss_workspace','components',self::admin_entrance());
    }

    public static function owner_workspace() {
        if (!self::admin_request() || self::admin_view()!=='admin' || !current_user_can('manage_options')) return 'overview';
        $workspace=isset($_GET['ss_workspace']) && is_string($_GET['ss_workspace']) ? wp_unslash($_GET['ss_workspace']) : '';
        if ($workspace==='founder'&&self::founder_available()) return 'founder';
        if ($workspace==='components') return 'components';
        return 'overview';
    }

    private static function founder_item() {
        return array('label'=>'Founder plan and KPI reporting','url'=>self::founder_available()?self::founder_url():'',
            'unavailable'=>'Updated Reporting module required','kind'=>'workspace');
    }

    /** Native anchors belong to the overview unless selected on that overview itself. */
    private static function item_url($item) {
        $url=$item['url']??'';
        if (self::owner_workspace()!=='overview' && strpos($url,'#')===0) return self::admin_entrance().$url;
        return $url;
    }

    private static function item_kind($item) {
        if (empty($item['url'])) return '';
        if (isset($item['kind'])) return $item['kind'];
        return strpos((string)wp_parse_url($item['url'],PHP_URL_PATH),'/wp-admin/')!==false?'admin':'workspace';
    }

    private static function admin_navigation($view) {
        echo '<nav aria-label="Administrator workspace views" class="ss-portal__view-nav">';
        foreach (array('admin'=>'Admin', 'staff'=>'Staff preview', 'customer'=>'Customer preview') as $key=>$label) {
            printf('<a href="%s"%s>%s</a>', esc_url(add_query_arg('ss_view', $key, self::admin_entrance())),
                $view === $key ? ' aria-current="page"' : '', esc_html($label));
        }
        echo '</nav>';
    }

    // Every destination is a fixed, existing module route with its own server-side
    // permissions. Unavailable modules are rendered as plain disabled text.
    private static function admin_module($label, $class, $path, $args, $cap = 'manage_options') {
        return array('label'=>$label, 'kind'=>'admin', 'url'=>class_exists($class) && current_user_can($cap)
            ? add_query_arg($args, admin_url($path)) : '', 'unavailable'=>'Unavailable');
    }

    private static function admin_post_type($label, $class, $type) {
        $object = class_exists($class) ? get_post_type_object($type) : null;
        return array('label'=>$label, 'kind'=>'admin', 'url'=>$object && !empty($object->show_ui) && !empty($object->cap->edit_posts) &&
            current_user_can($object->cap->edit_posts) ? add_query_arg('post_type', $type, admin_url('edit.php')) : '',
            'unavailable'=>'Unavailable');
    }

    private static function anchor_item($label, $anchor, $available = true, $why = 'Unavailable') {
        return array('label'=>$label, 'kind'=>'workspace', 'url'=>$available ? '#'.$anchor : '', 'unavailable'=>$why);
    }

    private static function calling_workspace_available() {
        if (!is_user_logged_in()) return false;
        $role = self::role(wp_get_current_user());
        return in_array($role, array('sales_agent','sales_manager'), true)
            && (current_user_can('sparksprint_sales_work') || current_user_can('sparksprint_sales_manage'))
            && class_exists('SparkSprint_VoIP')
            && is_callable(array('SparkSprint_VoIP','render_call_preparation'));
    }

    /** A mapped customer is required; an administrator's preview is not a customer session. */
    private static function customer_brand_available() {
        return is_user_logged_in() && self::role(wp_get_current_user()) === 'customer'
            && is_callable(array('SparkSprint_Customers','current_business_id'))
            && SparkSprint_Customers::current_business_id()>0 && shortcode_exists('sparksprint_customer_brand');
    }

    private static function customer_content_available() {
        return is_user_logged_in() && self::role(wp_get_current_user()) === 'customer'
            && is_callable(array('SparkSprint_Customers', 'current_business_id'))
            && SparkSprint_Customers::current_business_id() > 0
            && shortcode_exists('sparksprint_customer_content');
    }

    private static function customer_onboarding_available() {
        if (self::admin_view() !== 'admin' || !current_user_can('manage_options') || !class_exists('SparkSprint_Customers')) return false;
        $type = get_post_type_object(SparkSprint_Customers::POST_TYPE);
        return $type && !empty($type->show_ui) && !empty($type->cap->edit_posts) && current_user_can($type->cap->edit_posts);
    }

    public static function sidebar_sections() {
        if (!is_user_logged_in()) return array();
        $role = self::role(wp_get_current_user());
        if ($role === 'administrator') {
            $view = self::admin_view();
            if ($view === 'staff') return array('Staff preview'=>array(
                self::anchor_item('Assigned work', 'ss-portal-staff-preview'),
                self::anchor_item('Provider calling', '', false, 'Read-only preview')
            ));
            if ($view === 'customer') return array('Customer preview'=>array(
                self::anchor_item('Business profile', 'ss-portal-customer-preview'),
                self::anchor_item('Service status', 'ss-portal-customer-preview')
            ));
            return array(
                'Dashboard'=>array(self::anchor_item('Overview','ss-portal-role-home'),self::anchor_item('Live business dashboard','ssrd-overview',class_exists('SparkSprint_Role_Dashboards')),self::founder_item(),array('label'=>'UI component library','url'=>current_user_can('manage_options')?self::components_url():'','kind'=>'workspace','unavailable'=>'Owner access required')),
                'Growth and sales'=>array(
                    self::admin_module('Lead management','SparkSprint_Leads','admin.php',array('page'=>'sparksprint-leads')),
                    self::admin_module('CRM Kanban','SparkSprint_Kanban','admin.php',array('page'=>'sparksprint-kanban')),
                    self::admin_module('Meta leads','SparkSprint_Meta_Leads','tools.php',array('page'=>'sparksprint-meta-leads')),
                    self::admin_module('Sales assignments','SparkSprint_Sales','admin.php',array('page'=>'sparksprint-sales'),'sparksprint_sales_work'),
                    self::admin_post_type('Consultations','SparkSprint_Booking','ss_consultation'),
                    self::admin_module('Proposals','SparkSprint\\Proposals\\Plugin','admin.php',array('page'=>'sparksprint-proposals')),
                    self::admin_module('Tender Readiness','SparkSprint\\Proposals\\Tenders\\TenderTracker','admin.php',array('page'=>'sparksprint-tenders')),
                    self::admin_module('Sample showroom','SparkSprint\\Proposals\\Showcase','admin.php',array('page'=>'ss-agency-showcase')),
                    self::admin_module('Customer proposal review','SparkSprint\\Proposals\\CustomerReview','admin.php',array('page'=>'sparksprint-proposal-review')),
                    self::admin_module('Partners and referrals','SparkSprint\\Partners\\Plugin','admin.php',array('page'=>'sparksprint-partners')),
                    self::admin_module('Calling setup / manual logs','SparkSprint_VoIP','admin.php',array('page'=>'ss-voip')),
                ),
                'Clients and operations'=>array(
                    self::anchor_item('Account manager oversight','ss-account-management',class_exists('SparkSprint_Account_Management')),
                    self::anchor_item('Customer onboarding','ss-portal-onboarding',self::customer_onboarding_available()),
                    self::admin_post_type('Customer businesses','SparkSprint_Customers','ss_customer_business'),
                    self::admin_module('Customer handover inventory','SparkSprint_Customer_Handover','edit.php',array('post_type'=>'ss_customer_business','page'=>'ss-customer-handover')),
                    self::admin_module('Client onboarding briefs','SparkSprint_Customer_Onboarding','admin.php',array('page'=>'ss-customer-onboarding')),
                    self::admin_post_type('Service catalog','SparkSprint_Services','ss_service_package'),
                    self::admin_module('Service interest requests','SparkSprint_Service_Requests','edit.php',array('post_type'=>'ss_service_package','page'=>'ss-service-interest')),
                    self::admin_post_type('Delivery projects','SparkSprint_Delivery_Projects','ss_delivery_project'),
                    self::admin_module('Project acceptance reviews','SparkSprint_Project_Acceptance','admin.php',array('page'=>'ss-project-acceptance')),
                    self::admin_post_type('Delivery tasks','SparkSprint_Delivery_Projects','ss_delivery_task'),
                    self::admin_post_type('Workflow tasks','SparkSprint_Workflows','ss_workflow_task'),
                    self::admin_post_type('Support tickets','SparkSprint_Support','spark_support_ticket'),
                    self::admin_module('Manual inbox receipts','SparkSprint_Support_Inbox_Receipts','edit.php',array('post_type'=>'spark_support_ticket','page'=>'ss-support-inbox-receipts')),
                    self::admin_module('Customer conversations','SparkSprint_Support_Conversations','admin.php',array('page'=>'ss-support-conversations')),
                    self::admin_module('Response targets','SparkSprint_Support_SLA','admin.php',array('page'=>'ss-support-sla')),
                    self::admin_post_type('Internal knowledge base','SparkSprint_Support_Knowledge','spark_support_kb'),
                    self::admin_module('Team and commission ledger','SparkSprint_Team','admin.php',array('page'=>'sparksprint-team')),
                    self::admin_module('Order / invoice ledger','SparkSprint\\Commerce\\Plugin','admin.php',array('page'=>'sparksprint-commerce')),
                    self::admin_module('Subscriptions','SparkSprint\\Subscriptions\\Plugin','admin.php',array('page'=>'sparksprint-subscriptions')),
                ),
                'Marketing and communications'=>array(
                    self::admin_module('Campaign planning','SparkSprint_Campaigns','admin.php',array('page'=>'sparksprint-campaigns')),
                    self::admin_module('Editorial planning','SparkSprint_Editorial_Planning','admin.php',array('page'=>'sparksprint-editorial-planning')),
                    self::admin_module('Content approval','SparkSprint_Content','admin.php',array('page'=>'sparksprint-content')),
                    array('label'=>'Creative Studio','url'=>class_exists('SparkSprint_Content_Studio') && SparkSprint_Content_Studio::allowed()?SparkSprint_Content_Studio::url():'','unavailable'=>'Creative Studio module required'),
                    self::admin_module('Manual publishing readiness','SparkSprint_Manual_Social_Readiness','admin.php',array('page'=>'sparksprint-social-readiness')),
                    self::admin_module('Creative Handoffs','SparkSprint_Creative_Handoff','admin.php',array('page'=>'sparksprint-creative-handoffs')),
                    self::admin_module('Private asset delivery','SparkSprint_Creative_Delivery','admin.php',array('page'=>'sparksprint-creative-delivery')),
                    self::admin_module('Notifications','SparkSprint_Notifications','admin.php',array('page'=>'ss-notifications')),
                    self::admin_module('Mail','SparkSprint_Mail','admin.php',array('page'=>'ss-mail')),
                    self::admin_module('Email automation','SparkSprint_Email_Automation','admin.php',array('page'=>'ss-email-automation')),
                    self::admin_module('Messaging','SparkSprint_Messaging','admin.php',array('page'=>'ss-messaging')),
                    self::admin_module('Social integrations','SparkSprint_Integrations','admin.php',array('page'=>'sparksprint-integrations')),
                    self::admin_module('Accessibility maintenance evidence','SparkSprint_Accessibility_Evidence','tools.php',array('page'=>'sparksprint-accessibility-evidence')),
                    self::admin_module('Hosting and privacy evidence','SparkSprint_Hosting_Privacy_Evidence','tools.php',array('page'=>'sparksprint-hosting-evidence')),
                    self::admin_module('Website SEO audit','SparkSprint_Website_Manager','tools.php',array('page'=>'sparksprint-website-manager')),
                    self::admin_module('Screenshot & PDF','SparkSprint_Screenshot_PDF','tools.php',array('page'=>'sparksprint-screenshot-pdf')),
                    self::anchor_item('Website performance report','ss-website-performance',is_callable(array('SparkSprint_Website_Manager','render_performance_report')),'Updated Website Manager required'),
                    self::admin_module('Visitors and tracking','SparkSprint_Visitors','tools.php',array('page'=>'sparksprint-visitors')),
                    is_callable(array('SparkSprint_SEO','render_bulk_page')) ? self::admin_module('Page metadata editor','SparkSprint_SEO','options-general.php',array('page'=>'sparksprint-seo-pages')) : self::anchor_item('Page metadata editor','',false,'Updated SEO module required'),
                    self::admin_module('SEO settings','SparkSprint_SEO','options-general.php',array('page'=>'sparksprint-seo')),
                    self::admin_module('Analytics settings','SparkSprint_Analytics','options-general.php',array('page'=>'sparksprint-analytics')),
                    self::admin_module('Reporting','SparkSprint_Reporting','admin.php',array('page'=>'sparksprint-reporting')),
                    self::admin_module('Customer monthly reports','SparkSprint_Customer_Monthly_Reports','admin.php',array('page'=>'sparksprint-customer-reports')),
                ),
                'User management'=>array(
                    self::anchor_item('HTML5 user workspace','ssrd-users',class_exists('SparkSprint_Dashboard_Users')),
                    array('label'=>'Manage user accounts and roles','url'=>current_user_can('list_users')?admin_url('users.php'):'','unavailable'=>'Permission required'),
                    array('label'=>'Create new user','url'=>current_user_can('create_users')?admin_url('user-new.php'):'','unavailable'=>'Permission required'),
                ),
                'System'=>array(
                    array('label'=>'WordPress administration','url'=>admin_url(),'unavailable'=>'Unavailable'),
                    self::admin_module('Audit','SparkSprint_Audit','tools.php',array('page'=>'sparksprint-audit')),
                    self::admin_module('Backup','SparkSprint_Backup','tools.php',array('page'=>'sparksprint-backup')),
                    self::admin_module('Plugin manager','SparkSprint_Manager','tools.php',array('page'=>'sparksprint-manager')),
                )
            );
        }
        if (in_array($role, array('sales_agent','sales_manager'), true)) {
            return array('Overview'=>array(self::anchor_item('Dashboard','ssrd-overview',class_exists('SparkSprint_Role_Dashboards'))),'My assigned work'=>array(
                self::anchor_item('Sales assignments, follow-up and activity','ss-portal-sales',class_exists('SparkSprint_Sales')),
                self::anchor_item('Calling preparation','ss-portal-calling',self::calling_workspace_available(),'Calling workspace not installed or available'),
                self::anchor_item('Delivery / workflow tasks','',false,'Staff access not yet implemented')
            ));
        }
        if ($role === 'account_manager') return array('Overview'=>array(self::anchor_item('My workspace','ss-portal-role-home')),'Customer relationships'=>array(self::anchor_item('My assigned customers','ss-account-management',class_exists('SparkSprint_Account_Management'))));
        if ($role === 'delivery_staff') {
            return array('My delivery work'=>array(self::anchor_item('Dashboard','ssrd-overview',class_exists('SparkSprint_Role_Dashboards')),self::anchor_item('Assigned delivery tasks and work logs','ssrd-delivery',function_exists('sparksprint_dashboard_delivery') && class_exists('SparkSprint_Delivery_Projects')),array('label'=>'Creative Studio','url'=>class_exists('SparkSprint_Content_Studio') && SparkSprint_Content_Studio::allowed()?SparkSprint_Content_Studio::url():'','unavailable'=>'Creative Studio module or permission required'),array('label'=>'Assigned creative handoffs','url'=>class_exists('SparkSprint_Creative_Handoff') && SparkSprint_Creative_Handoff::dedicated_staff()?SparkSprint_Creative_Handoff::staff_url():'','unavailable'=>'Creative handoff module or permission required'),array('label'=>'Private asset delivery requests','url'=>class_exists('SparkSprint_Creative_Delivery') && SparkSprint_Creative_Delivery::staff()?SparkSprint_Creative_Delivery::staff_url():'','unavailable'=>'Asset delivery module or permission required')));
        }
        if ($role === 'customer') {
            $linked = is_callable(array('SparkSprint_Customer_Projects','owner')) && (bool) SparkSprint_Customer_Projects::owner();
            return array('Overview'=>array(self::anchor_item('Dashboard','ssrd-overview',class_exists('SparkSprint_Role_Dashboards'))),'My business'=>array(
                self::anchor_item('Business profile and service status','ss-portal-customer',shortcode_exists('sparksprint_customer')),
                self::anchor_item('Handover inventory','ss-client-handover',$linked && class_exists('SparkSprint_Customer_Handover')),
                self::anchor_item('Your onboarding brief','ss-client-onboarding',$linked && class_exists('SparkSprint_Customer_Onboarding'),'No linked business or onboarding module'),
                self::anchor_item('Request a service','ss-service-requests',$linked && class_exists('SparkSprint_Service_Requests')),
                self::anchor_item('Subscription renewal preferences','ss-portal-subscription-review',$linked && class_exists('SparkSprint\\Subscriptions\\Renewal')),
                self::anchor_item('Approved creative files','ss-customer-assets',$linked && shortcode_exists('sparksprint_customer_asset_delivery')),
                self::anchor_item('Accessibility review','ss-customer-accessibility-evidence',$linked && shortcode_exists('sparksprint_customer_accessibility_evidence')),
                self::anchor_item('Hosting and privacy evidence','ss-customer-hosting-evidence',$linked && shortcode_exists('sparksprint_customer_hosting_evidence')),
                self::anchor_item('Marketing account readiness','ss-portal-integrations',$linked && class_exists('SparkSprint_Integration_Evidence')),
                self::anchor_item('Your brand preferences','ss-portal-brand',self::customer_brand_available()),
                self::anchor_item('My proposal reviews','ss-proposal-review',$linked && class_exists('SparkSprint\\Proposals\\CustomerReview'),'No linked business or proposal module'),
                self::anchor_item('Monthly artwork and approvals','ss-portal-content-approval',self::customer_content_available(),'No linked business or content approval module'),
                self::anchor_item('Invoices and subscriptions','ssrd-billing',$linked && class_exists('SparkSprint_Customer_Billing'),'No linked business or billing module'),
                self::anchor_item('Project updates','ssrd-projects',$linked && class_exists('SparkSprint_Customer_Projects') && class_exists('SparkSprint_Delivery_Projects'),'No linked business or project module'),
                self::anchor_item('Project delivery reviews','ss-portal-project-acceptance',$linked && class_exists('SparkSprint_Project_Acceptance'),'No linked business or acceptance module'),
                self::anchor_item('Monthly service reports','ss-customer-monthly-reports',$linked && class_exists('SparkSprint_Customer_Monthly_Reports') && SparkSprint_Customer_Monthly_Reports::customer_context()!==null,'No linked business or monthly report module'),
                self::anchor_item('Service requests and support','ssrd-support',$linked && class_exists('SparkSprint_Dashboard_Requests'),'No linked business or request module')
            ));
        }
        return array('My workspace'=>array(self::anchor_item('Workspace access','ss-portal-access')));
    }

    private static function render_sidebar() {
        $sections = self::sidebar_sections();
        echo '<aside class="ss-portal__sidebar"><details class="ss-portal__menu" id="ss-portal-nav-details" open><summary>Workspace menu</summary>';
        $user = wp_get_current_user();
        $logo_id=absint(get_theme_mod('custom_logo'));$logo=$logo_id?wp_get_attachment_image_url($logo_id,'full'):false;
        if (!$logo && strtolower((string)wp_parse_url(home_url('/'),PHP_URL_HOST))==='sparksprint.ca') $logo='https://sparksprint.ca/wp-content/uploads/2023/12/logo-1-3.png';
        echo '<div class="ss-portal__app-brand">';
        if ($logo) echo '<img src="'.esc_url($logo).'" alt="SparkSprint">';
        else echo '<strong>SparkSprint</strong>';
        echo '</div><div class="ss-portal__app-account"><span class="ssui-user-mark">'.SparkSprint_Portal_UI::icon('users',24).'</span><strong>'.esc_html($user->display_name).'</strong><span class="ss-portal__role-badge">Signed in as: '.esc_html(self::role_label($user)).'</span><a class="ss-portal__button ss-portal__button--outline" href="'.esc_url(wp_logout_url(self::url())).'">Sign out</a></div>';
        echo '<a class="ss-portal__skip" href="#ss-portal-content">Skip to workspace content</a>';
        $view = self::admin_view();
        if ($view !== null) self::admin_navigation($view);
        echo '<nav class="ss-portal__side-nav" aria-label="Workspace navigation">';
        echo '<div class="ss-portal__nav-search" hidden><label for="ss-portal-nav-search">Find a page</label><input id="ss-portal-nav-search" type="search" placeholder="Search workspace…" autocomplete="off"></div>';
        foreach ($sections as $group=>$items) {
            echo '<section class="ss-portal__nav-group"><h2>' . esc_html($group) . '</h2><ul>';
            foreach ($items as $item) {
                $url=self::item_url($item);$kind=self::item_kind($item);
                if ($url !== '') {
                    $current=$kind==='workspace' && ((self::owner_workspace()==='founder' && $url===self::founder_url())||(self::owner_workspace()==='components' && $url===self::components_url()));
                    printf('<li data-ss-nav-item><a href="%s"%s><span class="ss-portal__menu-icon" aria-hidden="true">%s</span><span class="ss-portal__nav-label">%s</span>%s</a></li>',
                        esc_url($url),$current?' aria-current="page" data-ss-workspace-current="1"':'',
                        SparkSprint_Portal_UI::icon(SparkSprint_Portal_UI::nav_icon($item['label'],$group),20),esc_html($item['label']),
                        $view==='admin'&&$kind==='admin'?'<small class="ss-portal__nav-origin">WP</small>':'');
                } else {
                    printf('<li data-ss-nav-item class="ss-portal__disabled"><span>%s</span><small>%s</small></li>', esc_html($item['label']), esc_html($item['unavailable']));
                }
            }
            echo '</ul></section>';
        }
        echo '</nav></details></aside>';
    }

    private static function role_intro($role) {
        if ($role==='administrator' && self::admin_view()!=='admin') return;
        $copy=array(
            'administrator'=>array('Agency operations','Run your agency from a single role-aware workspace. Review real records, manage active workflows and open legacy WordPress management only where needed.'),
            'account_manager'=>array('Client relationships','Review your assigned customers, track relationship health and record completed follow-ups.'),
            'sales_manager'=>array('Sales operations','Assign approved work, review the sales pipeline and manage team follow-ups.'),
            'sales_agent'=>array('Your sales assignments','Work only on your assigned leads, prepare calling activity and update the recorded outcome.'),
            'delivery_staff'=>array('Your delivery work','Review assigned project tasks, record progress and open your permitted creative workspaces.'),
            'customer'=>array('Your service workspace','Access your own business profile, approvals, service updates, reports and support when available.'),
            'other'=>array('Workspace access','Your account has no assigned business workspace. Contact the administrator.')
        );
        $data=$copy[$role]??$copy['other'];
        echo '<section class="ss-portal__hero" id="ss-portal-role-home"><div><p class="ss-portal__eyebrow">SparkSprint Media · Private workspace</p><h2>'.esc_html($data[0]).'</h2><p>'.esc_html($data[1]).'</p></div>';
        if ($role==='administrator') {
            echo '<div class="ss-portal__hero-actions">';
            if (self::founder_available()) echo '<a class="ss-portal__hero-primary" href="'.esc_url(self::founder_url()).'">Founder plan &amp; KPIs <span aria-hidden="true">→</span></a>';
            echo '<a class="ss-portal__hero-secondary" href="#ss-portal-workflow-directory">Browse workflows</a></div>';
        } else {
            $quick=array('account_manager'=>'#ss-account-management','sales_manager'=>'#ss-portal-sales','sales_agent'=>'#ss-portal-sales','delivery_staff'=>'#ssrd-delivery','customer'=>'#ss-portal-customer','other'=>'#ss-portal-access');
            // Use only links already gated in this role's sidebar.
            $target=$quick[$role]??'';
            foreach(self::sidebar_sections() as $items)foreach($items as $item)if(($item['url']??'')===$target) {
                echo '<a class="ss-portal__hero-primary" href="'.esc_url($target).'">Open your workspace <span aria-hidden="true">→</span></a>';break 2;
            }
        }
        echo '</section>';
    }

    private static function workflow_directory() {
        if (self::admin_view()!=='admin' || !current_user_can('manage_options')) return;
        $descriptions=array('Dashboard'=>'Business metrics and the six-month plan.',
            'Growth and sales'=>'Lead intake, calls, consultations, proposals and referrals.',
            'Clients and operations'=>'Account ownership, onboarding, service delivery, support and billing.',
            'Marketing and communications'=>'Content planning, creative approvals, site health, analytics and reports.',
            'User management'=>'Individual users, business roles and access.',
            'System'=>'Site configuration, audit, backup and recovery.');
        echo '<section class="ss-portal__directory" id="ss-portal-workflow-directory" aria-labelledby="ss-portal-directory-title"><div class="ss-portal__section-heading"><div><p class="ss-portal__eyebrow">All workflows</p><h2 id="ss-portal-directory-title">Manage your business</h2><p>Choose a workflow. Workspace links stay in SparkSprint; WP admin links open the existing protected management screen.</p></div></div><div class="ss-portal__workflow-grid">';
        foreach(self::sidebar_sections() as $group=>$items) {
            $available=0;foreach($items as $item)if(!empty($item['url']))$available++;
            echo '<article class="ss-portal__workflow-card"><div class="ss-portal__workflow-heading"><div class="ss-portal__workflow-symbol" aria-hidden="true">'.SparkSprint_Portal_UI::icon(SparkSprint_Portal_UI::group_icon($group),24).'</div><span class="ss-portal__workflow-count">'.(int)$available.' available</span></div><h3>'.esc_html($group).'</h3><p>'.esc_html($descriptions[$group]??'').'</p><ul>';
            $visible=array_values(array_filter($items,static function($item){return !empty($item['url']);}));
            foreach(array_slice($visible,0,4) as $item) self::directory_item($item);
            echo '</ul>';
            if(count($visible)>4) {
                echo '<details class="ss-portal__workflow-more"><summary>View all '.count($visible).' workflows</summary><ul>';
                foreach(array_slice($visible,4) as $item) self::directory_item($item);
                echo '</ul></details>';
            }
            if($available<count($items)) {
                echo '<details class="ss-portal__workflow-unavailable"><summary>'.(count($items)-$available).' unavailable</summary><ul>';
                foreach($items as $item)if(empty($item['url']))echo '<li>'.esc_html($item['label']).' · '.esc_html($item['unavailable']).'</li>';
                echo '</ul></details>';
            }
            echo '</article>';
        }
        echo '</div></section>';
    }

    private static function directory_item($item) {
        $url=self::item_url($item);$kind=self::item_kind($item);
        if(!$url)return;
        echo '<li><a href="'.esc_url($url).'"><span>'.esc_html($item['label']).'</span><small class="ss-portal__destination ss-portal__destination--'.($kind==='admin'?'admin':'native').'">'.($kind==='admin'?'WP admin':'Workspace').'</small></a></li>';
    }

    private static function render_founder_workspace() {
        if (self::owner_workspace()!=='founder') return;
        echo '<section class="ss-portal__founder" aria-label="Founder workspace"><div class="ss-portal__section-heading"><div><p class="ss-portal__eyebrow">Owner workspace</p><h2>Founder plan &amp; KPI reporting</h2><p>Review the six-month plan and update existing monthly reporting records in this private workspace.</p></div><div class="ss-portal__founder-links"><a class="ss-portal__button ss-portal__button--outline" href="'.esc_url(self::admin_entrance()).'">Back to overview</a><a href="'.esc_url(add_query_arg('page','sparksprint-reporting',admin_url('admin.php'))).'">Reporting · WP admin</a></div></div>';
        SparkSprint_Reporting::render_founder_workspace();
        echo '</section>';
    }

    private static function render_admin_workspace() {
        // Recheck authenticated identity so this renderer cannot be used as a separate access path.
        $view = self::admin_view();
        if ($view === null) return;
        $view_labels = array('admin'=>'Admin', 'staff'=>'Staff preview', 'customer'=>'Customer preview');
        echo '<p class="ss-portal__identity"><span class="ss-portal__view-label">Viewing: ' . esc_html($view_labels[$view]) . '</span> Preview changes the displayed layout, not your account or permissions.</p>';
        if ($view === 'staff') {
            echo '<section id="ss-portal-staff-preview" class="ss-portal__card" aria-labelledby="ss-portal-preview-title"><p class="ss-portal__eyebrow">Read-only administrator preview</p><h2 id="ss-portal-preview-title">Staff workspace preview</h2><p>Staff see only work assigned to their account. This preview contains no actual assignments or staff records and cannot save or send anything.</p><div class="ss-portal__preview-grid"><article class="ss-portal__preview-card"><h3>Assigned work</h3><p>No assignments displayed in preview.</p></article><article class="ss-portal__preview-card"><h3>Follow-up and activity</h3><p>No account activity displayed in preview.</p></article></div></section>';
        } elseif ($view === 'customer') {
            echo '<section id="ss-portal-customer-preview" class="ss-portal__card" aria-labelledby="ss-portal-preview-title"><p class="ss-portal__eyebrow">Read-only administrator preview</p><h2 id="ss-portal-preview-title">Customer workspace preview</h2><p>Customers see their own assigned business profile. This preview contains no actual customer information and cannot change records.</p><div class="ss-portal__preview-grid"><article class="ss-portal__preview-card"><h3>Your business</h3><p>No customer selected or displayed in preview.</p></article><article class="ss-portal__preview-card"><h3>Current service and status</h3><p>No service records displayed in preview.</p></article></div></section>';
        } else {
            self::workflow_directory();
            echo '<section class="ss-portal__card" aria-labelledby="ss-portal-admin-title"><h2 id="ss-portal-admin-title">Administration</h2><p>Manage your WordPress site and recovery options, and open the actual management modules with your existing administrator permissions.</p><p><a class="ss-portal__button" href="' . esc_url(admin_url()) . '">WordPress administration and recovery</a></p><div class="ss-portal__preview-grid">';
            echo '<article class="ss-portal__preview-card"><h3>User accounts and roles</h3><p>Create individual accounts using WordPress authentication and choose the appropriate registered business role. Never reuse an administrator password.</p>';
            if (current_user_can('create_users')) echo '<p><a class="ss-portal__button" href="'.esc_url(admin_url('user-new.php')).'">Create new user</a></p>';
            if (current_user_can('list_users')) echo '<p><a class="ss-portal__button ss-portal__button--outline" href="'.esc_url(admin_url('users.php')).'">Manage user accounts and roles</a></p>';
            echo '<ul><li>Administrator</li><li>Sales Manager</li><li>Sales Agent / Telecaller</li><li>Service Delivery Staff</li><li>Customer</li></ul><p>Business roles appear after their corresponding plugins are activated. Assign work and customer profiles separately.</p></article>';
            echo '<article class="ss-portal__preview-card"><h3>Sales and staff management</h3>';
            if (class_exists('SparkSprint_Sales') && current_user_can(SparkSprint_Sales::WORK_CAP)) {
                echo '<p><a class="ss-portal__button ss-portal__button--outline" href="' . esc_url(add_query_arg('page', SparkSprint_Sales::PAGE, admin_url('admin.php'))) . '">Open Sales administration</a></p>';
            } else {
                echo '<p>Sales module unavailable or not assigned to this account.</p>';
            }
            echo '</article><article class="ss-portal__preview-card"><h3>Customer management</h3>';
            if (class_exists('SparkSprint_Customers') && post_type_exists(SparkSprint_Customers::POST_TYPE) && current_user_can('manage_options')) {
                echo '<p><a class="ss-portal__button ss-portal__button--outline" href="' . esc_url(add_query_arg('post_type', SparkSprint_Customers::POST_TYPE, admin_url('edit.php'))) . '">Open Customers administration</a></p>';
            } else {
                echo '<p>Customers module unavailable or not assigned to this account.</p>';
            }
            echo '</article></div></section>';
            self::render_customer_onboarding();
        }
    }

    private static function render_customer_onboarding() {
        if (!self::customer_onboarding_available()) return;
        $type = get_post_type_object(SparkSprint_Customers::POST_TYPE);
        echo '<section id="ss-portal-onboarding" class="ss-portal__card" aria-labelledby="ss-portal-onboarding-title">';
        echo '<p class="ss-portal__eyebrow">Client setup</p><h2 id="ss-portal-onboarding-title">Customer onboarding checklist</h2>';
        echo '<ol><li>Confirm the customer identity and check whether their WordPress account already exists.';
        if (current_user_can('list_users')) echo ' <a href="'.esc_url(admin_url('users.php')).'">Find existing users</a>.';
        if (current_user_can('create_users')) echo ' If there is no existing account, <a href="'.esc_url(admin_url('user-new.php')).'">create a customer account</a> with the SparkSprint Customer role.';
        echo '</li><li>Use the exact existing account ID and set the business status to Onboarding. Use a private business record and do not store credentials, billing details or personal contacts in it.';
        if (!empty($type->cap->create_posts) && current_user_can($type->cap->create_posts)) echo ' <a href="'.esc_url(add_query_arg('post_type',SparkSprint_Customers::POST_TYPE,admin_url('post-new.php'))).'">Add customer business</a>.';
        echo '</li><li>Confirm that the customer sees only their mapped profile in the customer portal. Share only customer-safe project summaries and artwork for review.</li>';
        echo '<li>Prepare the monthly artwork and calendar in the Content Approval module when available. Obtain customer approval of the current revision before scheduling.</li>';
        echo '<li>Confirm authorized social platform access separately before any external publishing. Neither onboarding nor this portal sends messages, creates provider accounts or starts ad spend.</li></ol></section>';
    }

    public static function render_view() {
        echo '<main class="ss-portal" id="ss-portal-main"><div class="ss-portal__container">';
        if (self::admin_request() && is_user_logged_in() && self::role(wp_get_current_user())!=='administrator') {
            echo '<section class="ss-portal__card"><h2>Administrator access required</h2><p>This entrance is for administrators only.</p><p><a href="'.esc_url(self::url()).'">Open your assigned workspace</a></p></section></div></main>';return;
        }
        if (!is_user_logged_in()) {
            $admin_login=self::admin_request();
            echo '<div class="ss-portal__login-grid"><section class="ss-portal__intro" aria-labelledby="ss-portal-title">';
            echo '<p class="ss-portal__eyebrow">SparkSprint Media · '.($admin_login?'Administrator access':'Client and team access').'</p><h1 id="ss-portal-title">'.($admin_login?'Administrator sign in':'Welcome to SparkSprint').'</h1><p>Sign in to your assigned workspace.</p>';
            echo '<p>Your account is assigned by the SparkSprint team. If you need access, contact your administrator.</p><svg class="ss-portal__login-art" viewBox="0 0 260 155" aria-hidden="true"><rect x="28" y="15" width="196" height="128" rx="14" fill="#fff" opacity=".18"/><rect x="48" y="35" width="156" height="85" rx="12" fill="#fff" opacity=".9"/><g fill="#4632da"><rect x="62" y="49" width="40" height="23" rx="7"/><rect x="109" y="49" width="40" height="23" rx="7" opacity=".65"/><rect x="156" y="49" width="34" height="23" rx="7" opacity=".45"/></g><path d="M63 105L97 89l22 7 31-18 35 10" fill="none" stroke="#06a8d0" stroke-width="6" stroke-linecap="round"/></svg></section>';
            echo '<section class="ss-portal__card ss-portal__login-card" aria-labelledby="ss-portal-login-title">';
            $logo_id=absint(get_theme_mod('custom_logo'));$logo=$logo_id?wp_get_attachment_image_url($logo_id,'full'):false;
            if (!$logo && strtolower((string)wp_parse_url(home_url('/'),PHP_URL_HOST))==='sparksprint.ca') $logo='https://sparksprint.ca/wp-content/uploads/2023/12/logo-1-3.png';
            if ($logo) echo '<img class="ss-portal__login-logo" src="'.esc_url($logo).'" alt="Spark Sprint Media">';
            echo '<span class="ss-portal__role-badge">'.($admin_login?'Administrator access':'Staff &amp; customer access').'</span><h2 id="ss-portal-login-title">'.($admin_login?'Administrator sign in':'Staff &amp; customer sign in').'</h2>';
            wp_login_form(array(
                'redirect' => $admin_login ? self::admin_entrance() : self::url(),
                'form_id' => 'ss-portal-loginform',
                'label_username' => 'Username or email address',
                'label_password' => 'Password',
                'label_log_in' => 'Sign in',
                'id_username' => 'ss-portal-user-login',
                'id_password' => 'ss-portal-user-pass',
                'id_remember' => 'ss-portal-remember',
                'id_submit' => 'ss-portal-submit'
            ));
            echo '<p><a href="'.esc_url($admin_login?self::url():self::admin_entrance()).'">'.($admin_login?'Staff and customer sign in':'Administrator sign in').'</a></p>';
            echo '<p class="ss-portal__recovery"><a href="' . esc_url(wp_lostpassword_url($admin_login?self::admin_entrance():self::url())) . '">Forgot your password? Reset password</a></p></section></div></div></main>';
            return;
        }
        $role = self::role(wp_get_current_user());
        echo '<div class="ss-portal__workspace-layout">';
        self::render_sidebar();
        echo '<div class="ss-portal__workspace-content" id="ss-portal-content" tabindex="-1">';
        SparkSprint_Portal_UI::toolbar($role,self::owner_workspace());
        SparkSprint_Portal_Feedback::render();
        if ($role==='administrator' && self::owner_workspace()==='components') {
            SparkSprint_Portal_UI::render_catalog();
            echo '</div></div></div></main>';return;
        }
        if ($role==='administrator' && self::owner_workspace()==='founder') {
            self::render_founder_workspace();
            echo '</div></div></div></main>';return;
        }
        self::role_intro($role);
        // Optional overview plugin uses the actual authenticated role. Existing scoped workflows remain below.
        do_action('sparksprint_portal_dashboard', $role);
        if ($role === 'administrator') {
            self::render_admin_workspace();
            if(self::admin_view()==='admin' && class_exists('SparkSprint_Account_Management')) SparkSprint_Account_Management::render();
            if(self::admin_view()==='admin' && current_user_can('manage_options') && is_callable(array('SparkSprint_Website_Manager','render_performance_report'))) SparkSprint_Website_Manager::render_performance_report();
        } elseif (in_array($role, array('sales_agent', 'sales_manager'), true) && class_exists('SparkSprint_Sales')) {
            echo '<section id="ss-portal-sales" class="ss-portal__card ss-portal__workspace-card" aria-label="Sales workspace">';
            SparkSprint_Sales::screen();
            echo '</section>';
            if (self::calling_workspace_available()) {
                echo '<section id="ss-portal-calling" class="ss-portal__card ss-portal__workspace-card" aria-label="Calling preparation">';
                SparkSprint_VoIP::render_call_preparation();
                echo '</section>';
            }
        } elseif ($role === 'customer' && shortcode_exists('sparksprint_customer')) {
            echo '<section id="ss-portal-customer" class="ss-portal__card ss-portal__workspace-card" aria-label="Customer workspace">' . do_shortcode('[sparksprint_customer]') . '</section>';
            if (self::customer_brand_available()) {
                echo '<section id="ss-portal-brand" class="ss-portal__card ss-portal__workspace-card" aria-label="Customer brand preferences">' . do_shortcode('[sparksprint_customer_brand]') . '</section>';
            }
            if (self::customer_content_available()) {
                echo '<section id="ss-portal-content-approval" class="ss-portal__card ss-portal__workspace-card" aria-label="Monthly artwork and approvals">' . do_shortcode('[sparksprint_customer_content]') . '</section>';
            }
            if (shortcode_exists('sparksprint_customer_accessibility_evidence')) echo do_shortcode('[sparksprint_customer_accessibility_evidence]');
            if (shortcode_exists('sparksprint_customer_hosting_evidence')) echo do_shortcode('[sparksprint_customer_hosting_evidence]');
            if (shortcode_exists('sparksprint_customer_asset_delivery')) echo do_shortcode('[sparksprint_customer_asset_delivery]');
            if (class_exists('SparkSprint_Customer_Monthly_Reports') && SparkSprint_Customer_Monthly_Reports::customer_context()!==null && shortcode_exists('sparksprint_customer_monthly_reports')) {
                echo '<div class="ss-portal__card ss-portal__workspace-card">' . do_shortcode('[sparksprint_customer_monthly_reports]') . '</div>';
            }
        } elseif ($role === 'account_manager' && class_exists('SparkSprint_Account_Management')) {
            SparkSprint_Account_Management::render();
        } elseif ($role === 'delivery_staff' && class_exists('SparkSprint_Role_Dashboards')) {
            // Assigned delivery workspace rendered by the overview plugin.
        } else {
            echo '<section id="ss-portal-access" class="ss-portal__card"><h2>Workspace access</h2><p>No workspace is assigned to this account. Contact your administrator.</p></section>';
        }
        echo '</div></div></div></main>';
    }

    public static function prepare_portal() {
        if (!self::is_portal_request()) return;
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow', true);
    }

    public static function portal_template($template) {
        return self::is_portal_request() ? __DIR__.'/templates/portal.php' : $template;
    }

}
register_activation_hook(__FILE__, array('SparkSprint_Portal', 'install'));
SparkSprint_Portal::boot();
