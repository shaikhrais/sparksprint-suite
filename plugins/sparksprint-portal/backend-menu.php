<?php
/** Native wp-admin directory. Existing module registrations and handlers remain authoritative. */
defined('ABSPATH') || exit;

final class SparkSprint_Backend_Menu {
    const ROOT = 'sparksprint-backend';
    private static $directory = array();
    private static $style_hooks = array();
    private static $style_post_types = array();
    private static $style_active = false;

    public static function boot() {
        // Run after module/CPT admin registrations, before WordPress draws its menu.
        add_action('admin_menu', array(__CLASS__, 'register'), PHP_INT_MAX);
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_ui'), PHP_INT_MAX);
        add_filter('admin_body_class', array(__CLASS__, 'body_class'));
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
            return array('label'=>$label, 'url'=>admin_url($slug), 'parent'=>$parent, 'slug'=>$slug, 'cap'=>$row[1], 'post_type'=>$m[2]);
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
        return array('label'=>$label, 'url'=>$url, 'parent'=>$parent, 'slug'=>$slug, 'cap'=>$row[1], 'hook'=>$hook);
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
        $version=defined('SparkSprint_Portal::VERSION') ? SparkSprint_Portal::VERSION : null;
        wp_enqueue_style('sparksprint-ui-tokens', plugins_url('assets/ui-tokens.css', __FILE__), array(), $version);
        wp_enqueue_style('sparksprint-backend-ui', plugins_url('assets/backend-ui.css', __FILE__), array('sparksprint-ui-tokens'), $version);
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
            if (self::all_children_linked($slug, $linked)) remove_menu_page($slug);
        }
    }

    public static function render_home() { self::render_group(null); }

    public static function render_group($key = null) {
        if (!self::owner()) wp_die('Access denied.', '', array('response'=>403));
        echo '<div class="wrap" id="ss-backend-directory"><header class="ss-backend-hero"><p class="ss-backend-eyebrow">SparkSprint Media Inc. / Administration</p><h1>SparkSprint administration</h1><p>Open the original module pages from one directory. Existing permissions, settings, actions and native WordPress recovery remain unchanged.</p>';
        if (class_exists('SparkSprint_Portal')) {
            echo '<p><a class="button button-primary" href="' . esc_url(SparkSprint_Portal::admin_entrance()) . '">Open SparkSprint administrator dashboard</a></p>';
        }
        echo '</header><nav class="ss-backend-nav" aria-label="Administration module groups">';
        echo '<a href="' . esc_url(admin_url('admin.php?page=' . self::ROOT)) . '"' . ($key === null ? ' aria-current="page"' : '') . '>All modules</a>';
        foreach (self::$directory as $group_key=>$group) {
            echo '<a href="' . esc_url(admin_url('admin.php?page=' . self::ROOT . '-' . $group_key)) . '"' . ($key === $group_key ? ' aria-current="page"' : '') . '>' . esc_html($group['label']) . '</a>';
        }
        echo '</nav>';
        $groups = $key === null ? self::$directory : (isset(self::$directory[$key]) ? array($key=>self::$directory[$key]) : array());
        if (!$groups) echo '<p>No registered, authorized module pages in this section.</p>';
        echo '<div class="ss-backend-grid">';
        foreach ($groups as $group) {
            $links = array_filter($group['links'], static function($link) { return current_user_can($link['cap']); });
            if (!$links) continue;
            echo '<section class="card ss-backend-group"><div class="ss-backend-group-header"><h2>' . esc_html($group['label']) . '</h2><span class="ss-backend-count">' . count($links) . ' modules</span></div><ul>';
            foreach ($links as $link) {
                echo '<li><a href="' . esc_url($link['url']) . '">' . esc_html($link['label']) . '<span aria-hidden="true" class="ss-backend-arrow">›</span></a></li>';
            }
            echo '</ul></section>';
        }
        echo '</div><p class="ss-backend-help"><small>Native Settings, Tools and existing third-party extension menus are preserved. Deactivating the Portal restores the original menu presentation.</small></p></div>';
    }
}
