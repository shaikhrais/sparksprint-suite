<?php
/** Native wp-admin directory. Existing module registrations and handlers remain authoritative. */
defined('ABSPATH') || exit;

final class SparkSprint_Backend_Menu {
    const ROOT = 'sparksprint-backend';
    private static $directory = array();

    public static function boot() {
        // Run after module/CPT admin registrations, before WordPress draws its menu.
        add_action('admin_menu', array(__CLASS__, 'register'), PHP_INT_MAX);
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
                array('Messaging', '', 'ss-messaging'),
                array('Notifications', '', 'ss-notifications'),
                array('Email automation', '', 'ss-email-automation'),
            )),
            'website' => array('Website, SEO & analytics', array(
                array('Website manager', 'tools.php', 'sparksprint-website-manager'),
                array('Website performance', 'tools.php', 'sparksprint-website-performance'),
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
            return array('label'=>$label, 'url'=>admin_url($slug), 'parent'=>$parent, 'slug'=>$slug, 'cap'=>$row[1]);
        }
        // Validate known slug/parent against WordPress's actual registration, not guessed URLs.
        if (!preg_match('/^[a-z0-9_-]+$/D', $slug) || !function_exists('get_plugin_page_hookname')) return null;
        $hook = get_plugin_page_hookname($slug, $parent);
        if (!is_string($hook) || empty($_registered_pages[$hook])) return null;
        if ($parent === 'tools.php' || $parent === 'options-general.php') {
            $url = admin_url($parent . '?page=' . rawurlencode($slug));
        } elseif (preg_match('/^edit\.php\?post_type=[a-z0-9_]+$/D', $parent)) {
            $url = admin_url($parent . '&page=' . rawurlencode($slug));
        } else {
            $url = admin_url('admin.php?page=' . rawurlencode($slug));
        }
        return array('label'=>$label, 'url'=>$url, 'parent'=>$parent, 'slug'=>$slug, 'cap'=>$row[1]);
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
        if (!self::owner()) return;
        // Protect a pre-existing unrelated registration rather than hijack its slug.
        if (self::occupied_slug(self::ROOT) || !empty($_registered_pages[get_plugin_page_hookname(self::ROOT, '')])) return;
        foreach (array_keys(self::catalog()) as $key) if (self::occupied_slug(self::ROOT . '-' . $key)) return;
        self::$directory = array();
        $tops = array(); $linked = array();
        foreach (self::catalog() as $key=>$group) {
            $links = array();
            foreach ($group[1] as $entry) {
                $target = self::target($entry);
                if (!$target) continue;
                $links[] = $target;
                $linked[$target['parent']][$target['slug']] = true;
                if ($target['parent'] === '') $tops[] = $target['slug'];
            }
            if ($links) self::$directory[$key] = array('label'=>$group[0], 'links'=>$links);
        }
        $registered = add_menu_page('SparkSprint administration', 'SparkSprint', 'manage_options', self::ROOT, array(__CLASS__, 'render_home'), 'dashicons-screenoptions', 57);
        if (!$registered) return;
        add_submenu_page(self::ROOT, 'All modules', 'All modules', 'manage_options', self::ROOT, array(__CLASS__, 'render_home'));
        foreach (self::$directory as $key=>$group) {
            $slug = self::ROOT . '-' . $key;
            // If the group registration collides, leave all existing module top menus intact.
            if (!empty($_registered_pages[get_plugin_page_hookname($slug, self::ROOT)])) return;
            $hook = add_submenu_page(self::ROOT, $group['label'], $group['label'], 'manage_options', $slug, static function() use ($key) { self::render_group($key); });
            if (!$hook) return;
        }
        // Hide only known first-party top-level duplicates. Do not unset submenus,
        // registered page hooks, capabilities, core recovery menus or unrelated plugins.
        foreach ($tops as $slug) {
            if (self::all_children_linked($slug, $linked)) remove_menu_page($slug);
        }
    }

    public static function render_home() { self::render_group(null); }

    public static function render_group($key = null) {
        if (!self::owner()) wp_die('Access denied.', '', array('response'=>403));
        echo '<div class="wrap" id="ss-backend-directory"><h1>SparkSprint administration</h1><p>Open the original module pages from one directory. Existing permissions, settings, actions and native WordPress recovery remain unchanged.</p>';
        if (class_exists('SparkSprint_Portal')) {
            echo '<p><a class="button button-primary" href="' . esc_url(SparkSprint_Portal::admin_entrance()) . '">Open SparkSprint administrator dashboard</a></p>';
        }
        if ($key !== null) echo '<p><a href="' . esc_url(admin_url('admin.php?page=' . self::ROOT)) . '">All modules</a></p>';
        $groups = $key === null ? self::$directory : (isset(self::$directory[$key]) ? array($key=>self::$directory[$key]) : array());
        if (!$groups) echo '<p>No registered, authorized module pages in this section.</p>';
        foreach ($groups as $group) {
            echo '<section class="card ss-backend-group"><h2>' . esc_html($group['label']) . '</h2><ul>';
            foreach ($group['links'] as $link) {
                if (!current_user_can($link['cap'])) continue;
                echo '<li><a href="' . esc_url($link['url']) . '">' . esc_html($link['label']) . '</a></li>';
            }
            echo '</ul></section>';
        }
        echo '<p><small>Native Settings, Tools and existing third-party extension menus are preserved. Deactivating the Portal restores the original menu presentation.</small></p></div>';
    }
}
