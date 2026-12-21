<?php
/** Native wp-admin directory. Existing module registrations and handlers remain authoritative. */
defined('ABSPATH') || exit;

final class SparkSprint_Backend_Menu {
    const ROOT = 'sparksprint-backend';
    private static $directory = array();
    private static $master_registered = false;
    private static $style_hooks = array();
    private static $style_post_types = array();
    private static $style_active = false;

    public static function boot() {
        // Run after module/CPT admin registrations, before WordPress draws its menu.
        add_action('admin_menu', array(__CLASS__, 'register'), PHP_INT_MAX);
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_ui'), PHP_INT_MAX);
        add_filter('admin_body_class', array(__CLASS__, 'body_class'));
        add_action('admin_head', array(__CLASS__, 'partial_marker'));
        add_action('admin_head', array(__CLASS__, 'single_menu_style'));
        add_action('in_admin_header', array(__CLASS__, 'render_shell'));
    }

    private static function owner() {
        if (!is_user_logged_in() || !current_user_can('manage_options')) return false;
        $user = wp_get_current_user();
        return in_array('administrator', (array) $user->roles, true)
            || (is_multisite() && is_super_admin($user->ID));
    }

    /** Explicit first-party registrations only; never group by label or arbitrary slug prefix. */
    public static function catalog() {
        return array(
            'sales' => array('Growth & sales', array(
                array('Lead management', '', 'sparksprint-leads'),
                array('CRM Kanban', '', 'sparksprint-kanban'),
                array('Sales assignments', '', 'sparksprint-sales'),
                array('Consultations', '', 'edit.php?post_type=ss_consultation'),
                array('Add consultation', 'edit.php?post_type=ss_consultation', 'post-new.php?post_type=ss_consultation'),
                array('Proposals', '', 'sparksprint-proposals'),
                array('Contracts and offers', 'sparksprint-proposals', 'sparksprint-contracts'),
                array('Customer proposal review', 'sparksprint-proposals', 'sparksprint-proposal-review'),
                array('Sample showroom', 'sparksprint-proposals', 'ss-agency-showcase'),
                array('Tender readiness', 'sparksprint-proposals', 'sparksprint-tenders'),
                array('Partners / referrals', '', 'sparksprint-partners'),
                array('Meta lead intake', 'tools.php', 'sparksprint-meta-leads'),
            )),
            'clients' => array('Clients & delivery', array(
                array('Customer businesses', '', 'edit.php?post_type=ss_customer_business'),
                array('Add customer business', 'edit.php?post_type=ss_customer_business', 'post-new.php?post_type=ss_customer_business'),
                array('Customer handover inventory', 'edit.php?post_type=ss_customer_business', 'ss-customer-handover'),
                array('Brand review', 'edit.php?post_type=ss_customer_business', 'ss-customer-brand'),
                array('Client onboarding briefs', 'edit.php?post_type=ss_customer_business', 'ss-customer-onboarding'),
                array('Service catalog', '', 'edit.php?post_type=ss_service_package'),
                array('Add service package', 'edit.php?post_type=ss_service_package', 'post-new.php?post_type=ss_service_package'),
                array('Service catalog settings', 'edit.php?post_type=ss_service_package', 'sparksprint-services-settings'),
                array('Service interest requests', 'edit.php?post_type=ss_service_package', 'ss-service-interest'),
                array('Delivery projects', '', 'edit.php?post_type=ss_delivery_project'),
                array('Add delivery project', 'edit.php?post_type=ss_delivery_project', 'post-new.php?post_type=ss_delivery_project'),
                array('Delivery tasks', 'edit.php?post_type=ss_delivery_project', 'edit.php?post_type=ss_delivery_task'),
                array('Add delivery task', 'edit.php?post_type=ss_delivery_project', 'post-new.php?post_type=ss_delivery_task'),
                array('Project acceptance reviews', 'edit.php?post_type=ss_delivery_project', 'ss-project-acceptance'),
                array('Workflow tasks', '', 'edit.php?post_type=ss_workflow_task'),
                array('Add workflow task', 'edit.php?post_type=ss_workflow_task', 'post-new.php?post_type=ss_workflow_task'),
                array('Support tickets', '', 'edit.php?post_type=spark_support_ticket'),
                array('Add support ticket', 'edit.php?post_type=spark_support_ticket', 'post-new.php?post_type=spark_support_ticket'),
                array('Internal knowledge base', 'edit.php?post_type=spark_support_ticket', 'edit.php?post_type=spark_support_kb'),
                array('Add knowledge base article', 'edit.php?post_type=spark_support_ticket', 'post-new.php?post_type=spark_support_kb'),
                array('Customer conversations', 'edit.php?post_type=spark_support_ticket', 'ss-support-conversations'),
                array('Manual inbox receipts', 'edit.php?post_type=spark_support_ticket', 'ss-support-inbox-receipts'),
                array('Support response targets', 'edit.php?post_type=spark_support_ticket', 'ss-support-sla'),
            )),
            'finance' => array('Finance & team', array(
                array('Order / invoice ledger', '', 'sparksprint-commerce'),
                array('Subscriptions', '', 'sparksprint-subscriptions'),
                array('Team and commission ledger', '', 'sparksprint-team'),
            )),
            'marketing' => array('Marketing & creative', array(
                array('Campaign planning', '', 'sparksprint-campaigns'),
                array('Content approval', '', 'sparksprint-content'),
                array('Editorial planning', 'sparksprint-content', 'sparksprint-editorial-planning'),
                array('Creative Studio', 'sparksprint-content', 'sparksprint-creative-studio'),
                array('Creative handoffs', 'sparksprint-content', 'sparksprint-creative-handoffs'),
                array('Private asset delivery', 'sparksprint-content', 'sparksprint-creative-delivery'),
                array('Manual publishing readiness', 'sparksprint-content', 'sparksprint-social-readiness'),
                array('Social integrations', '', 'sparksprint-integrations'),
            )),
            'communications' => array('Communications', array(
                array('VoIP / calling setup', '', 'ss-voip'),
                array('Mail', '', 'ss-mail'),
                array('Mailbox administration', 'ss-mail', 'ss-mailboxes'),
                array('Email follow-up tasks', 'ss-mail', 'ss-mail-tasks'),
                array('Messaging', '', 'ss-messaging'),
                array('Notifications', '', 'ss-notifications'),
                array('Email automation', '', 'ss-email-automation'),
            )),
            'website' => array('Website, SEO & analytics', array(
                array('Website manager', 'tools.php', 'sparksprint-website-manager'),
                array('Website performance', 'tools.php', 'sparksprint-website-performance'),
                array('Screenshot & PDF', 'tools.php', 'sparksprint-screenshot-pdf'),
                array('Visitors and tracking', 'tools.php', 'sparksprint-visitors'),
                array('Accessibility evidence', 'tools.php', 'sparksprint-accessibility-evidence'),
                array('Hosting and privacy evidence', 'tools.php', 'sparksprint-hosting-evidence'),
                array('SEO settings', 'options-general.php', 'sparksprint-seo'),
                array('Page metadata editor', 'options-general.php', 'sparksprint-seo-pages'),
                array('Image alt review', 'options-general.php', 'sparksprint-seo-images'),
                array('SEO benchmarks', 'options-general.php', 'sparksprint-seo-benchmarks'),
                array('Analytics settings', 'options-general.php', 'sparksprint-analytics'),
                array('Contact conversion', 'options-general.php', 'sparksprint-contact-conversion'),
                array('Consent preferences', 'options-general.php', 'sparksprint-sitekit-consent'),
                array('Clarity consent', 'options-general.php', 'sparksprint-clarity-consent'),
            )),
            'reports' => array('Reports & system', array(
                array('Reporting', '', 'sparksprint-reporting'),
                array('Customer monthly reports', 'sparksprint-reporting', 'sparksprint-customer-reports'),
                array('Audit', 'tools.php', 'sparksprint-audit'),
                array('Backup', 'tools.php', 'sparksprint-backup'),
                array('Plugin manager', 'tools.php', 'sparksprint-manager'),
            )),
        );
    }

    /** Suggested order only, not a state machine or an automatic business action. */
    private static function guided_catalog() {
        return array(
            'sales' => array('description'=>'Manage prospects from first contact to a reviewed offer and contract.', 'steps'=>array(
                array('Capture a lead', '', 'sparksprint-leads', 'Review prospective customers and their contact details.'),
                array('Plan the follow-up', '', 'sparksprint-sales', 'Assign outreach and record the next conversation.'),
                array('Prepare a proposal', '', 'sparksprint-proposals', 'Build a scope and price for customer review.'),
                array('Prepare the agreement', 'sparksprint-proposals', 'sparksprint-contracts', 'Prepare the final agreement for review and signatures.'),
            )),
            'clients' => array('description'=>'Organize customer records, onboarding, delivery work and support in one place.', 'steps'=>array(
                array('Review the customer', '', 'edit.php?post_type=ss_customer_business', 'Find the business record and confirm the correct customer.'),
                array('Plan onboarding', 'edit.php?post_type=ss_customer_business', 'ss-customer-onboarding', 'Confirm requirements, handover and responsibilities.'),
                array('Plan delivery', '', 'edit.php?post_type=ss_delivery_project', 'Review project scope and outstanding delivery tasks.'),
                array('Review acceptance', 'edit.php?post_type=ss_delivery_project', 'ss-project-acceptance', 'Check customer review and milestone acceptance.'),
            )),
            'finance' => array('description'=>'Review existing invoices, subscriptions and staff compensation records.', 'steps'=>array(
                array('Review billing', '', 'sparksprint-commerce', 'Check the existing order and invoice ledger.'),
                array('Review renewals', '', 'sparksprint-subscriptions', 'Check subscriptions and upcoming renewals.'),
                array('Review commissions', '', 'sparksprint-team', 'Review team and commission records before any separate payment.'),
            )),
            'marketing' => array('description'=>'Plan campaigns, create content, obtain review and prepare approved assets.', 'steps'=>array(
                array('Plan the campaign', '', 'sparksprint-campaigns', 'Define the campaign and intended audience.'),
                array('Plan content', 'sparksprint-content', 'sparksprint-editorial-planning', 'Organize the editorial work and publication plan.'),
                array('Create the assets', 'sparksprint-content', 'sparksprint-creative-studio', 'Prepare creative material for review.'),
                array('Review before publishing', '', 'sparksprint-content', 'Check content approvals before using any publishing channel.'),
            )),
            'communications' => array('description'=>'Organize business messages and follow-ups without bypassing mailbox permissions.', 'steps'=>array(
                array('Review your mail', '', 'ss-mail', 'Open the existing authorized mail workspace.'),
                array('Plan follow-up tasks', 'ss-mail', 'ss-mail-tasks', 'Review assigned tasks, owners and due dates.'),
                array('Review communication settings', '', 'ss-notifications', 'Check the relevant notification configuration.'),
            )),
            'website' => array('description'=>'Manage the website, discoverability, performance and existing analytics settings.', 'steps'=>array(
                array('Review the site', 'tools.php', 'sparksprint-website-manager', 'Inspect public site routes and indexing information.'),
                array('Review page metadata', 'options-general.php', 'sparksprint-seo-pages', 'Check the published page titles and descriptions.'),
                array('Check performance', 'tools.php', 'sparksprint-website-performance', 'Review the existing performance evidence.'),
                array('Review measurement', 'options-general.php', 'sparksprint-analytics', 'Check analytics configuration and tracking scope.'),
            )),
            'reports' => array('description'=>'Review business results, customer reports, audit evidence and maintenance tools.', 'steps'=>array(
                array('Review business results', '', 'sparksprint-reporting', 'Start with the existing business reporting workspace.'),
                array('Review customer reports', 'sparksprint-reporting', 'sparksprint-customer-reports', 'Check customer-specific monthly reporting.'),
                array('Review audit evidence', 'tools.php', 'sparksprint-audit', 'Check recorded activity and investigate exceptions.'),
            )),
        );
    }

    private static function journey() {
        return array(
            array('Lead', '', 'sparksprint-leads', 'Capture and qualify a prospect.'),
            array('Proposal', '', 'sparksprint-proposals', 'Prepare scope and pricing.'),
            array('Agreement', 'sparksprint-proposals', 'sparksprint-contracts', 'Prepare a reviewed agreement.'),
            array('Onboarding', 'edit.php?post_type=ss_customer_business', 'ss-customer-onboarding', 'Confirm client requirements.'),
            array('Delivery', '', 'edit.php?post_type=ss_delivery_project', 'Track project and task progress.'),
            array('Reporting', '', 'sparksprint-reporting', 'Review results and next actions.'),
        );
    }

    private static function authorized_links($groups) {
        $targets = array();
        foreach ($groups as $group) foreach ($group['links'] as $target) {
            if (current_user_can($target['cap'])) $targets[$target['parent'].'|'.$target['slug']] = $target;
        }
        return $targets;
    }

    /** Guided cards only use static canonical routes already discovered from native registrations. */
    private static function guided_url($target) {
        if (!is_array($target) || !is_string($target['route'] ?? null) || !is_string($target['url'] ?? null)) return null;
        $route=$target['route'];
        if (!preg_match('/^(?:admin\.php\?page=[a-z0-9_-]+|(?:tools|options-general)\.php\?page=[a-z0-9_-]+|edit\.php\?post_type=[a-z0-9_]+(?:&page=[a-z0-9_-]+)?)$/D',$route)) return null;
        $base=wp_parse_url(site_url('wp-admin/','admin'));$parts=wp_parse_url($target['url']);$relative=wp_parse_url($route);
        if (!is_array($base)||!is_array($parts)||!is_array($relative)||!in_array($parts['scheme']??'',array('http','https'),true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass'])||isset($parts['fragment'])) return null;
        foreach (array('scheme','host','port') as $component) if (($parts[$component]??null)!==($base[$component]??null)) return null;
        if (($parts['path']??'')!==rtrim((string)($base['path']??''),'/').'/'.($relative['path']??'')||($parts['query']??'')!==($relative['query']??'')) return null;
        return $target['url'];
    }

    private static function render_guide($steps,$targets,$heading) {
        echo '<section class="ss-erp-guide" aria-labelledby="ss-erp-guide-title"><div class="ss-erp-guide-heading"><div><h2 id="ss-erp-guide-title">'.esc_html($heading).'</h2><p>Choose the next relevant step; this is a suggested sequence, not a record of completion.</p></div><span class="ss-erp-guide-badge">Suggested workflow</span></div><ol class="ss-erp-guide-grid">';
        foreach ($steps as $index=>$step) {
            $target=$targets[$step[1].'|'.$step[2]]??null;$url=self::guided_url($target);
            echo '<li class="ss-erp-guide-step" data-ss-guide-step="'.($index+1).'"><span class="ss-erp-guide-number" aria-hidden="true">'.($index+1).'</span><div><h3>'.esc_html($step[0]).'</h3><p>'.esc_html($step[3]).'</p>';
            if ($url) echo '<a data-ss-guide-native="1" href="'.esc_url($url).'">Open '.esc_html($target['label']).'<span aria-hidden="true"> ›</span></a>';
            else echo '<span class="ss-erp-guide-unavailable">Page not available</span>';
            echo '</div></li>';
        }
        echo '</ol></section>';
    }

    private static function row($rows, $slug) {
        foreach ((array) $rows as $row) {
            if (is_array($row) && ($row[2] ?? null) === $slug) return $row;
        }
        return null;
    }

    private static function occupied_slug($slug) {
        global $menu, $submenu;
        if (self::row($menu, $slug)) return true;
        foreach ((array) $submenu as $rows) if (self::row($rows, $slug)) return true;
        return false;
    }

    private static function allowed_row($row) {
        return is_array($row) && is_string($row[1] ?? null) && $row[1] !== '' && current_user_can($row[1]);
    }

    /** Link only to a registered, capability-checked native target; no callback re-registration. */
    public static function target($entry) {
        global $menu, $submenu, $_registered_pages;
        list($label, $parent, $slug) = $entry;
        // Top-level rows are tested before hiding, nested rows keep their original parent.
        $row = self::row($parent === '' ? $menu : ($submenu[$parent] ?? array()), $slug);
        if (!self::allowed_row($row)) return null;
        if (preg_match('/^(edit|post-new)\.php\?post_type=([a-z0-9_]+)$/D', $slug, $m)) {
            $type = get_post_type_object($m[2]);
            $cap = $m[1] === 'post-new' ? ($type->cap->create_posts ?? null) : ($type->cap->edit_posts ?? null);
            if (!$type || empty($type->show_ui) || !is_string($cap) || !current_user_can($cap)) return null;
            return array('label'=>$label, 'url'=>admin_url($slug), 'parent'=>$parent, 'slug'=>$slug, 'cap'=>$row[1], 'post_type'=>$m[2], 'route'=>$slug);
        }
        // Validate known slug/parent against WordPress's actual registration, not guessed URLs.
        if (!preg_match('/^[a-z0-9_-]+$/D', $slug) || !function_exists('get_plugin_page_hookname')) return null;
        $hook = get_plugin_page_hookname($slug, $parent);
        if (!is_string($hook) || empty($_registered_pages[$hook])) return null;
        if ($parent === 'tools.php' || $parent === 'options-general.php') {
            $route = $parent . '?page=' . rawurlencode($slug);
        } elseif (preg_match('/^edit\.php\?post_type=[a-z0-9_]+$/D', $parent)) {
            $route = $parent . '&page=' . rawurlencode($slug);
        } else {
            $route = 'admin.php?page=' . rawurlencode($slug);
        }
        return array('label'=>$label, 'url'=>admin_url($route), 'parent'=>$parent, 'slug'=>$slug, 'cap'=>$row[1], 'hook'=>$hook, 'route'=>$route, 'page_title'=>is_string($row[3] ?? null) ? $row[3] : '');
    }

    /** Capture the exact native registrations before any presentation-only menu hiding. */
    private static function capture_style_target($target) {
        if (isset($target['hook'])) {
            self::$style_hooks[$target['hook']] = array('slug'=>$target['slug'], 'cap'=>$target['cap'], 'owner_only'=>false);
        } elseif (isset($target['post_type']) && strpos($target['slug'], 'edit.php?') === 0) {
            // An authorized, registered list destination establishes its native business post type.
            self::$style_post_types[$target['post_type']] = $target['cap'];
        }
    }

    /**
     * Only the exact registered page hook plus native plugin slug, or a real allowlisted
     * CPT screen, is styled. Never rely on a query prefix or a title match.
     */
    public static function scope_matches($hook, $screen, $page, $plugin) {
        if (!is_user_logged_in() || !is_string($hook) || !is_object($screen)) return false;
        if (is_string($plugin) && $plugin !== '') {
            $match = self::$style_hooks[$hook] ?? null;
            return is_array($match) && $match['slug'] === $plugin && current_user_can($match['cap'])
                && (!$match['owner_only'] || self::owner());
        }
        if ($hook !== $page || !in_array($page, array('edit.php','post.php','post-new.php'), true)) return false;
        $type_name = $screen->post_type ?? null;
        if (!is_string($type_name) || !isset(self::$style_post_types[$type_name]) || !current_user_can(self::$style_post_types[$type_name])) return false;
        $type = get_post_type_object($type_name);
        if (!$type || empty($type->show_ui)) return false;
        if ($page === 'edit.php') {
            return ($screen->base ?? '') === 'edit' && ($screen->id ?? '') === 'edit-' . $type_name
                && is_string($type->cap->edit_posts ?? null) && current_user_can($type->cap->edit_posts);
        }
        if (($screen->base ?? '') !== 'post' || ($screen->id ?? '') !== $type_name) return false;
        if ($page === 'post-new.php') {
            return is_string($type->cap->create_posts ?? null) && current_user_can($type->cap->create_posts);
        }
        // For actual native edit UI, the loaded record must have that exact type and edit permission.
        global $post;
        return is_object($post) && (int)($post->ID ?? 0) > 0 && ($post->post_type ?? '') === $type_name
            && current_user_can('edit_post', (int)$post->ID);
    }

    public static function enqueue_ui($hook) {
        global $pagenow, $plugin_page;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        self::$style_active = self::scope_matches($hook, $screen, $pagenow ?? '', $plugin_page ?? '');
        if (!self::$style_active) return;
        $version=SPARKSPRINT_ERP_MASTER_VERSION;
        wp_enqueue_style('sparksprint-ui-tokens', plugins_url('assets/ui-tokens.css', __FILE__), array(), $version);
        wp_enqueue_style('sparksprint-backend-ui', plugins_url('assets/backend-ui.css', __FILE__), array('sparksprint-ui-tokens'), $version);
        wp_enqueue_script('sparksprint-record-table', plugins_url('assets/record-table.js', __FILE__),array(),$version,true);
        if (class_exists('SparkSprint_Tabler_UI')) SparkSprint_Tabler_UI::enqueue('sparksprint-backend-ui');
        if (self::shell_available()) {
            wp_enqueue_style('ss-erp-admin-shell', plugins_url('assets/admin-shell.css', __FILE__), array('ss-tabler-adapter'), $version);
            wp_enqueue_script('ss-erp-admin-shell', plugins_url('assets/admin-shell.js', __FILE__), array(), $version, true);
        }
        if (self::partial_context()) wp_enqueue_script('sparksprint-admin-partial-nav',plugins_url('assets/admin-partial-nav.js',__FILE__),array('sparksprint-record-table'),$version,true);
    }

    /** Canonical owner-only GET destinations. No arbitrary request URL or action parameters. */
    private static function partial_context() {
        if (!self::owner() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') return null;
        $uri=$_SERVER['REQUEST_URI'] ?? '';
        if (!is_string($uri) || !preg_match('~^/[^?#]*\?page=[a-z0-9_-]+$~D',$uri)) return null;
        $routes=array();
        foreach (self::screenshot_routes() as $row) {
            if (strpos($row['route'],'admin.php?page=')===0) $routes[]=$row['url'];
        }
        // These two pages are read-only GET surfaces; mutations remain explicit native POSTs.
        foreach (self::$directory as $group) foreach ($group['links'] as $target) {
            if ($target['parent']==='ss-mail' && in_array($target['slug'],array('ss-mailboxes','ss-mail-tasks'),true) && current_user_can($target['cap']) && self::safe_screenshot_route($target['url'],$target['route'])) $routes[]=$target['url'];
        }
        $routes=array_values(array_unique($routes));sort($routes,SORT_STRING);
        foreach ($routes as $url) {
            $parts=wp_parse_url($url);
            if (($parts['path']??'').'?'.($parts['query']??'')===$uri) return array('route'=>$uri,'routes'=>$routes);
        }
        return null;
    }
    public static function partial_marker() {
        $context=self::partial_context();
        if (!$context) return;
        printf('<meta name="ss-admin-partial" content="%s" data-ss-route="%s" data-ss-routes="%s">',esc_attr(wp_create_nonce('ss_admin_partial_session')),esc_attr($context['route']),esc_attr(wp_json_encode($context['routes'])));
    }

    public static function body_class($classes) {
        if (!self::$style_active) return $classes;
        return trim($classes . ' ss-backend-ui ssui-theme') . ' ';
    }

    /** Keep a legacy parent if *any* submenu would become inaccessible in the directory. */
    private static function all_children_linked($slug, $linked) {
        global $submenu;
        foreach ((array) ($submenu[$slug] ?? array()) as $row) {
            if (!is_array($row) || !is_string($row[2] ?? null)) return false;
            $child = $row[2];
            // WordPress often duplicates the parent's own link as its first submenu.
            if ($child === $slug && self::allowed_row($row)) continue;
            if (empty($linked[$slug][$child])) return false;
        }
        return true;
    }

    public static function register() {
        global $menu, $submenu, $_registered_pages;
        self::$style_hooks = array();
        self::$style_post_types = array();
        self::$style_active = false;
        self::$directory = array();
        self::$master_registered = false;
        if (!is_user_logged_in()) return;
        foreach (self::catalog() as $group) {
            foreach ($group[1] as $entry) {
                $target = self::target($entry);
                if ($target) self::capture_style_target($target);
            }
        }
        if (!self::owner()) return;
        // Protect a pre-existing unrelated registration rather than hijack its slug.
        if (self::occupied_slug(self::ROOT) || !empty($_registered_pages[get_plugin_page_hookname(self::ROOT, '')])) return;
        foreach (array_keys(self::catalog()) as $key) if (self::occupied_slug(self::ROOT . '-' . $key)) return;
        $tops = array(); $linked = array();
        foreach (self::catalog() as $key=>$group) {
            $links = array();
            foreach ($group[1] as $entry) {
                $target = self::target($entry);
                if (!$target) continue;
                $links[] = $target;
                $linked[$target['parent']][$target['slug']] = $target;
                if ($target['parent'] === '') $tops[] = $target['slug'];
            }
            self::$directory[$key] = array('label'=>$group[0], 'links'=>$links, 'entries'=>$group[1]);
        }
        $registered = add_menu_page('SparkSprint ERP administration', 'ERP', 'manage_options', self::ROOT, array(__CLASS__, 'render_home'), 'dashicons-screenoptions', 57);
        if (!$registered) return;
        self::$master_registered = true;
        self::$style_hooks[$registered] = array('slug'=>self::ROOT,'cap'=>'manage_options','owner_only'=>true);
        add_submenu_page(self::ROOT, 'All modules', 'All modules', 'manage_options', self::ROOT, array(__CLASS__, 'render_home'));
        foreach (self::$directory as $key=>$group) {
            $slug = self::ROOT . '-' . $key;
            // If the group registration collides, leave all existing module top menus intact.
            if (!empty($_registered_pages[get_plugin_page_hookname($slug, self::ROOT)])) return;
            $hook = add_submenu_page(self::ROOT, $group['label'], $group['label'], 'manage_options', $slug, static function() use ($key) { self::render_group($key); });
            if (!$hook) return;
            self::$style_hooks[$hook] = array('slug'=>$slug,'cap'=>'manage_options','owner_only'=>true);
        }
        // Hide only known first-party top-level duplicates. Do not unset submenus,
        // registered page hooks, capabilities, core recovery menus or unrelated plugins.
        foreach ($tops as $slug) {
            if (!self::all_children_linked($slug, $linked)) continue;
            $targets = array_merge(array($linked[''][$slug]), array_values($linked[$slug] ?? array()));
            // A missing original plugin page title is a reason to keep the native parent visible.
            foreach ($targets as $target) if (isset($target['hook']) && trim($target['page_title'] ?? '') === '') continue 2;
            if (remove_menu_page($slug)) {
                foreach ($targets as $target) if (isset($target['hook'])) self::preserve_page_title($target);
            }
        }
    }

    /**
     * WordPress derives a top-level plugin's page title from the menu row. Once
     * its duplicate presentation is hidden, that row is absent from
     * get_admin_page_title(). Supply only its original registered title, on
     * the exact already-authorized native load hook before admin-header.php.
     */
    private static function preserve_page_title($target) {
        $hook = $target['hook']; $slug = $target['slug']; $cap = $target['cap']; $original = $target['page_title'];
        add_action('load-' . $hook, static function() use ($hook, $slug, $cap, $original) {
            global $title, $plugin_page, $hook_suffix;
            if (($plugin_page ?? null) !== $slug || ($hook_suffix ?? null) !== $hook || !self::owner() || !current_user_can($cap)) return;
            if (!is_string($title ?? null) || trim($title) === '') $title = $original;
        }, PHP_INT_MAX);
    }

    /** Only exact, registered read-only business destinations are eligible for a screenshot inventory. */
    public static function screenshot_routes() {
        global $_registered_pages;
        if (!self::owner()) return array();
        $allow = array(
            '|sparksprint-leads', '|sparksprint-kanban', '|sparksprint-sales',
            '|edit.php?post_type=ss_consultation', '|sparksprint-proposals',
            '|edit.php?post_type=ss_customer_business', '|edit.php?post_type=ss_service_package',
            '|edit.php?post_type=ss_delivery_project', 'edit.php?post_type=ss_delivery_project|edit.php?post_type=ss_delivery_task',
            '|edit.php?post_type=ss_workflow_task', '|edit.php?post_type=spark_support_ticket',
            '|sparksprint-team', '|sparksprint-reporting', '|sparksprint-campaigns',
            'sparksprint-content|sparksprint-editorial-planning',
        );
        $result = array();
        foreach (self::$directory as $group) {
            foreach ($group['links'] as $target) {
                if (!in_array($target['parent'].'|'.$target['slug'], $allow, true) || !current_user_can($target['cap'])) continue;
                if (isset($target['hook'])) {
                    if (empty($_registered_pages[$target['hook']])) continue;
                } elseif (isset($target['post_type'])) {
                    $type = get_post_type_object($target['post_type']);
                    if (!$type || empty($type->show_ui) || !is_string($type->cap->edit_posts ?? null) || !current_user_can($type->cap->edit_posts)) continue;
                } else continue;
                if (!self::safe_screenshot_route($target['url'], $target['route'])) continue;
                $result[] = array('label'=>$target['label'],'url'=>$target['url'],'slug'=>$target['slug'],'parent'=>$target['parent'],'route'=>$target['route']);
            }
        }
        // Include only actual registered consolidated group routes, with no query or action substitution.
        foreach (self::$style_hooks as $hook=>$row) {
            if (empty($row['owner_only']) || !current_user_can($row['cap']) || empty($_registered_pages[$hook])) continue;
            $slug = $row['slug'];
            $key = strpos($slug, self::ROOT . '-') === 0 ? substr($slug, strlen(self::ROOT)+1) : '';
            if ($slug === self::ROOT) $label = 'All modules';
            elseif (isset(self::$directory[$key]) && $slug === self::ROOT . '-' . $key) $label = self::$directory[$key]['label'];
            else continue;
            $route = 'admin.php?page=' . $slug; $url = admin_url($route);
            if (self::safe_screenshot_route($url, $route)) $result[] = array('label'=>$label,'url'=>$url,'slug'=>$slug,'parent'=>self::ROOT,'route'=>$route);
        }
        return $result;
    }

    /** Reject filtered/external destinations and any query beyond the precise static route. */
    private static function safe_screenshot_route($url, $route) {
        if (!is_string($url) || !is_string($route) || !preg_match('/^(?:admin\.php\?page=[a-z0-9_-]+|edit\.php\?post_type=[a-z0-9_]+)$/D', $route)) return false;
        $base = wp_parse_url(site_url('wp-admin/', 'admin'));
        $parts = wp_parse_url($url); $relative = wp_parse_url($route);
        if (!is_array($base) || !is_array($parts) || !is_array($relative)) return false;
        if (!in_array($parts['scheme'] ?? '', array('http','https'), true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) return false;
        foreach (array('scheme','host','port') as $component) {
            if (($parts[$component] ?? null) !== ($base[$component] ?? null)) return false;
        }
        return ($parts['path'] ?? '') === rtrim((string)($base['path'] ?? ''), '/') . '/' . ($relative['path'] ?? '')
            && ($parts['query'] ?? '') === ($relative['query'] ?? '');
    }

    public static function single_menu_style() {
        if (!self::$master_registered || !self::owner()) return;
        // Native registered callbacks remain intact; only the redundant ERP flyout is hidden.
        echo '<style id="ss-erp-single-menu">#toplevel_page_sparksprint-backend > .wp-submenu{display:none}#toplevel_page_sparksprint-backend > a{padding-right:8px}</style>';
    }

    private static function shell_available() {
        return self::$style_active && self::$master_registered && self::owner()
            && class_exists('SparkSprint_Tabler_UI') && SparkSprint_Tabler_UI::available();
    }

    /** Owner-only presentation of the same canonical directory. Native admin remains underneath. */
    public static function render_shell() {
        if (!self::shell_available()) return;
        $home=admin_url('admin.php?page='.self::ROOT);
        echo '<aside id="ss-erp-admin-sidebar" class="ss-tabler-scope ss-erp-sidebar navbar navbar-vertical" hidden aria-label="SparkSprint ERP navigation">';
        echo '<div class="ss-erp-brand"><a class="navbar-brand" href="'.esc_url($home).'">SparkSprint <span class="badge bg-primary-lt">ERP</span></a><button type="button" class="btn btn-sm btn-outline-secondary ss-erp-close" aria-label="Close ERP menu" data-ss-erp-toggle>×</button></div>';
        echo '<div class="ss-erp-search"><label class="form-label" for="ss-erp-search">Find a module</label><input id="ss-erp-search" class="form-control" type="search" autocomplete="off" placeholder="Search pages"></div>';
        echo '<nav class="ss-erp-sections" aria-label="Business modules"><a class="nav-link ss-erp-overview" data-ss-erp-route href="'.esc_url($home).'">All modules</a>';
        foreach (self::$directory as $key=>$group) {
            $by_slug=array();
            foreach ($group['links'] as $link) if (current_user_can($link['cap'])) $by_slug[$link['parent'].'|'.$link['slug']]=$link;
            $entries=$group['entries'];$roots=array();$children=array();$slugs=array_column($entries,2);
            foreach($entries as $entry) {
                if($entry[1]!=='' && in_array($entry[1],$slugs,true))$children[$entry[1]][]=$entry;
                else $roots[]=$entry;
            }
            echo '<details class="ss-erp-section" data-ss-erp-group><summary><span>'.esc_html($group['label']).'</span><span class="badge">'.count($by_slug).'</span></summary>';
            echo '<ul class="navbar-nav"><li class="nav-item"><a class="nav-link ss-erp-section-overview" data-ss-erp-route href="'.esc_url(admin_url('admin.php?page='.self::ROOT.'-'.$key)).'">Category overview</a></li>';
            foreach($roots as $entry){
                echo '<li class="nav-item ss-erp-branch" data-ss-erp-branch>';
                self::shell_link($entry,$by_slug);
                if(!empty($children[$entry[2]])){
                    echo '<ul class="ss-erp-subtree">';
                    foreach($children[$entry[2]] as $child){echo '<li>';self::shell_link($child,$by_slug);echo '</li>';}
                    echo '</ul>';
                }
                echo '</li>';
            }
            echo '</ul></details>';
        }
        echo '</nav><div class="ss-erp-recovery"><a class="btn btn-outline-secondary w-100" data-ss-admin-native href="'.esc_url(admin_url('index.php')).'">Native WordPress / recovery</a></div></aside>';
        echo '<header id="ss-erp-admin-header" class="ss-tabler-scope ss-erp-header" hidden><button class="btn btn-outline-secondary" type="button" data-ss-erp-toggle aria-controls="ss-erp-admin-sidebar" aria-expanded="true">☰ <span>Menu</span></button><div><span class="text-secondary small" id="ss-erp-active-context">ERP workspace</span><strong id="ss-erp-active-label">All modules</strong></div>';
        if(class_exists('SparkSprint_Portal'))echo '<a data-ss-admin-native class="btn btn-outline-primary ms-auto" href="'.esc_url(SparkSprint_Portal::admin_entrance()).'">Agency dashboard</a>';
        echo '</header>';
    }
    private static function shell_link($entry,$targets) {
        $id=$entry[1].'|'.$entry[2];
        if(isset($targets[$id])) {
            $url=$targets[$id]['url']; $extra='';
        } else {
            $url=admin_url('admin.php?page='.self::ROOT.'&module='.hash('sha256',$id));$extra='<small class="text-secondary">Not available</small>';
        }
        echo '<a class="nav-link" data-ss-erp-route href="'.esc_url($url).'"><span>'.esc_html($entry[0]).'</span>'.$extra.'</a>';
    }

    public static function render_home() { self::render_group(null); }

    public static function render_group($key = null) {
        if (!self::owner()) wp_die('Access denied.', '', array('response'=>403));
        echo '<div class="wrap" id="ss-backend-directory"><header class="ss-backend-toolbar"><h1>Administration</h1>';
        if (class_exists('SparkSprint_Portal')) {
            echo '<a class="button button-primary" href="' . esc_url(SparkSprint_Portal::admin_entrance()) . '">Agency dashboard</a>';
        }
        echo '</header><nav class="ss-backend-nav" aria-label="Administration module groups">';
        echo '<a href="' . esc_url(admin_url('admin.php?page=' . self::ROOT)) . '"' . ($key === null ? ' aria-current="page"' : '') . '>All modules</a>';
        foreach (self::$directory as $group_key=>$group) {
            echo '<a href="' . esc_url(admin_url('admin.php?page=' . self::ROOT . '-' . $group_key)) . '"' . ($key === $group_key ? ' aria-current="page"' : '') . '>' . esc_html($group['label']) . '</a>';
        }
        echo '</nav>';
        $groups = $key === null ? self::$directory : (isset(self::$directory[$key]) ? array($key=>self::$directory[$key]) : array());
        if (!$groups) echo '<p>No available modules in this section.</p>';
        $placeholder = isset($_GET['module']) && is_string($_GET['module']) ? wp_unslash($_GET['module']) : '';
        if ($placeholder !== '') {
            foreach (self::$directory as $group) foreach ($group['entries'] as $entry) {
                if (hash('sha256', $entry[1].'|'.$entry[2]) !== $placeholder) continue;
                foreach ($group['links'] as $link) if ($link['slug'] === $entry[2] && $link['parent'] === $entry[1] && current_user_can($link['cap'])) {
                    echo '<p>This module is available. <a href="'.esc_url($link['url']).'">Open module</a></p></div>'; return;
                }
                echo '<section class="card ss-backend-group"><h2>'.esc_html($entry[0]).'</h2><p>Module not available. Install and activate the corresponding SparkSprint plugin first.</p></section></div>'; return;
            }
            echo '<p>Module not found.</p></div>'; return;
        }
        $guide=self::guided_catalog();
        $targets=self::authorized_links(self::$directory);
        if ($key===null) {
            $expected=0;foreach ($groups as $group) $expected+=count($group['entries']);
            echo '<div class="ss-erp-overview-strip"><div><strong>Business workspaces</strong><p>Pick a category or follow the suggested customer journey below.</p></div><div class="ss-erp-availability"><strong>'.count($targets).' / '.$expected.'</strong><span>registered pages available</span></div></div>';
            self::render_guide(self::journey(),$targets,'Customer journey');
        } elseif (isset($guide[$key]) && isset($groups[$key])) {
            echo '<div class="ss-erp-overview-strip"><div><a class="ss-erp-back" href="'.esc_url(admin_url('admin.php?page='.self::ROOT)).'">‹ All modules</a><strong>'.esc_html($groups[$key]['label']).'</strong><p>'.esc_html($guide[$key]['description']).'</p></div></div>';
            self::render_guide($guide[$key]['steps'],$targets,'Suggested next steps');
        }
        echo '<div class="ss-backend-grid'.($key===null?' ss-erp-overview-grid':' ss-erp-category-grid').'">';
        foreach ($groups as $group_key=>$group) {
            $links = array_filter($group['links'], static function($link) { return current_user_can($link['cap']); });
            $by_slug = array();
            foreach ($links as $link) $by_slug[$link['parent'].'|'.$link['slug']] = $link;
            // Native parent slugs establish a hierarchy, while WP Settings/Tools are transport parents.
            $entries = $group['entries'];
            $roots = array(); $children = array();
            $slugs = array_column($entries, 2);
            foreach ($entries as $entry) {
                if ($entry[1] !== '' && in_array($entry[1], $slugs, true)) $children[$entry[1]][] = $entry;
                else $roots[] = $entry;
            }
            echo '<section class="card ss-backend-group"><div class="ss-backend-group-header"><h2>' . esc_html($group['label']) . '</h2><span class="ss-backend-count" aria-label="' . esc_attr(count($links) . ' of '.count($entries).' registered pages available') . '">' . count($links) . '/' . count($entries) . '</span></div>';
            if (isset($guide[$group_key])) echo '<p class="ss-erp-group-description">'.esc_html($guide[$group_key]['description']).'</p>';
            if ($key===null) echo '<a class="ss-erp-category-link" href="'.esc_url(admin_url('admin.php?page='.self::ROOT.'-'.$group_key)).'">View '.esc_html($group['label']).'<span aria-hidden="true"> ›</span></a>';
            echo '<ul class="ss-erp-tree">';
            foreach ($roots as $entry) {
                echo '<li>';
                self::render_node($entry,$by_slug);
                if (!empty($children[$entry[2]])) {
                    // Category pages expose every related action; the overview stays compact.
                    echo '<details class="ss-erp-child-details"'.($key!==null?' open':'').'><summary>Related actions <span>'.count($children[$entry[2]]).'</span></summary><ul class="ss-erp-children">';
                    foreach ($children[$entry[2]] as $child) { echo '<li>'; self::render_node($child,$by_slug); echo '</li>'; }
                    echo '</ul></details>';
                }
                echo '</li>';
            }
            echo '</ul></section>';
        }
        echo '</div></div>';
    }

    private static function render_node($entry,$targets) {
        $id=$entry[1].'|'.$entry[2];
        if (isset($targets[$id])) {
            echo '<a data-ss-native="1" href="'.esc_url($targets[$id]['url']).'">'.esc_html($entry[0]).'<span aria-hidden="true" class="ss-backend-arrow">›</span></a>';
        } else {
            $url=admin_url('admin.php?page='.self::ROOT.'&module='.hash('sha256',$id));
            echo '<a data-ss-placeholder="1" href="'.esc_url($url).'">'.esc_html($entry[0]).'<span class="ss-erp-status">Not available</span></a>';
        }
    }
}
