<?php
/**
 * Plugin Name: SparkSprint Delivery Projects
 * Description: Private project/task tracker and mapped customer milestone acceptance.
 * Version: 0.2.2
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 * Text Domain: sparksprint-projects
 */
if (!defined('ABSPATH')) {
    exit;
}
require_once __DIR__.'/acceptance.php';
require_once __DIR__.'/order-handoff.php';
final class SparkSprint_Delivery_Projects {
    private const PROJECT = 'ss_delivery_project';
    private const TASK = 'ss_delivery_task';
    private const PROJECT_STATUSES = ['planned', 'active', 'on_hold', 'completed', 'cancelled'];
    private const TASK_STATUSES = ['todo', 'in_progress', 'blocked', 'review', 'completed', 'cancelled'];

    public static function init(): void {
        SparkSprint_Project_Acceptance::boot();
        SparkSprint_Project_Order_Handoff::boot();
        add_action('init', [self::class, 'register_types']);
        add_filter('wp_insert_post_data', [self::class, 'private_storage'], 10, 2);
        foreach ([self::PROJECT, self::TASK] as $type) {
            add_action('add_meta_boxes_' . $type, [self::class, 'register_box']);
            add_action('save_post_' . $type, [self::class, 'save'], 10, 2);
            add_filter('manage_' . $type . '_posts_columns', [self::class, 'columns']);
            add_action('manage_' . $type . '_posts_custom_column', [self::class, 'column'], 10, 2);
        }
        add_action('admin_notices', [self::class, 'notice']);
    }

    public static function register_types(): void {
        foreach ([self::PROJECT => ['Delivery projects', 'Delivery project'], self::TASK => ['Delivery tasks', 'Delivery task']] as $type => [$plural, $singular]) {
            register_post_type($type, [
                'labels' => ['name' => $plural, 'singular_name' => $singular],
                'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true,
                'show_ui' => true, 'show_in_menu' => $type === self::TASK ? 'edit.php?post_type=' . self::PROJECT : true,
                'show_in_rest' => false, 'rewrite' => false, 'query_var' => false,
                'supports' => ['title'], 'map_meta_cap' => false,
                'capabilities' => array_fill_keys([
                    'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts',
                    'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts',
                    'delete_published_posts', 'delete_others_posts', 'edit_private_posts',
                    'edit_published_posts', 'create_posts'
                ], 'manage_options'),
                'menu_icon' => 'dashicons-clipboard',
            ]);
        }
    }

    public static function private_storage(array $data, array $postarr): array {
        if (in_array($data['post_type'] ?? '', [self::PROJECT, self::TASK], true)
            && !in_array($data['post_status'] ?? '', ['auto-draft', 'trash'], true)) {
            $data['post_status'] = 'private';
        }
        return $data;
    }

    public static function register_box(WP_Post $post): void {
        add_meta_box('ss_delivery_details', __('Delivery details', 'sparksprint-projects'), [self::class, 'box'], $post->post_type);
    }

    private static function statuses(string $type): array {
        return $type === self::PROJECT ? self::PROJECT_STATUSES : self::TASK_STATUSES;
    }

    private static function meta(int $id, string $key): string {
        return (string) get_post_meta($id, '_ss_delivery_' . $key, true);
    }

    public static function valid_date(string $value): bool {
        if ($value === '') return true;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return false;
        [$year, $month, $day] = array_map('intval', explode('-', $value));
        return checkdate($month, $day, $year);
    }

    public static function box(WP_Post $post): void {
        if (!current_user_can('manage_options') || !current_user_can('edit_post', $post->ID)) return;
        if($post->post_type===self::PROJECT) printf('<p><a href="%s">Client onboarding and milestone reviews</a> (project #%d)</p>',esc_url(admin_url('admin.php?page=ss-project-acceptance')),$post->ID);
        wp_nonce_field('ss_delivery_update_' . $post->ID, 'ss_delivery_nonce');
        $status = self::meta($post->ID, 'status') ?: self::statuses($post->post_type)[0];
        $assignee = (int) self::meta($post->ID, 'assignee');
        ?>
        <p><?php esc_html_e('Internal records only. Enter short service scope and task instructions; do not store payment, patient, medical or other sensitive information.', 'sparksprint-projects'); ?></p>
        <?php if ($post->post_type === self::TASK) : ?>
            <p><label for="ss_delivery_project"><?php esc_html_e('Parent project ID', 'sparksprint-projects'); ?></label><br>
            <input id="ss_delivery_project" name="ss_delivery_project" type="number" min="1" required value="<?php echo esc_attr(self::meta($post->ID, 'project')); ?>">
            <a href="<?php echo esc_url(admin_url('edit.php?post_type=' . self::PROJECT)); ?>"><?php esc_html_e('Find project IDs', 'sparksprint-projects'); ?></a></p>
        <?php endif; ?>
        <p><label for="ss_delivery_status"><?php esc_html_e('Status', 'sparksprint-projects'); ?></label><br>
            <select id="ss_delivery_status" name="ss_delivery_status">
                <?php foreach (self::statuses($post->post_type) as $option) : ?>
                    <option value="<?php echo esc_attr($option); ?>" <?php selected($status, $option); ?>><?php echo esc_html(ucwords(str_replace('_', ' ', $option))); ?></option>
                <?php endforeach; ?>
            </select></p>
        <p><label for="ss_delivery_assignee"><?php esc_html_e('Assigned WordPress user', 'sparksprint-projects'); ?></label><br>
            <?php wp_dropdown_users([
                'name' => 'ss_delivery_assignee', 'id' => 'ss_delivery_assignee', 'selected' => $assignee,
                'show_option_none' => __('Unassigned', 'sparksprint-projects'), 'option_none_value' => '0',
                'blog_id' => get_current_blog_id(), 'orderby' => 'display_name',
            ]); ?>
            <br><small><?php esc_html_e('Assignment records an owner only; it does not grant permissions or send messages.', 'sparksprint-projects'); ?></small></p>
        <p><label for="ss_delivery_due"><?php esc_html_e('Due date (optional)', 'sparksprint-projects'); ?></label><br>
            <input id="ss_delivery_due" name="ss_delivery_due" type="date" value="<?php echo esc_attr(self::meta($post->ID, 'due')); ?>"></p>
        <p><label for="ss_delivery_scope"><?php esc_html_e('Internal scope / task instructions', 'sparksprint-projects'); ?></label><br>
            <textarea id="ss_delivery_scope" name="ss_delivery_scope" rows="6" maxlength="3000" class="large-text"><?php echo esc_textarea(self::meta($post->ID, 'scope')); ?></textarea></p>
        <?php
    }

    private static function input(string $key): string {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? trim(wp_unslash($_POST[$key])) : '';
    }

    private static function fail(): void {
        add_filter('redirect_post_location', static function (string $url): string {
            return add_query_arg('ss_delivery_validation', '1', $url);
        });
    }

    public static function notice(): void {
        if (current_user_can('manage_options') && isset($_GET['ss_delivery_validation']) && $_GET['ss_delivery_validation'] === '1') {
            echo '<div class="notice notice-error"><p>' . esc_html__('Delivery details were not changed. Verify project, assigned user, status, scope length and due date.', 'sparksprint-projects') . '</p></div>';
        }
    }

    public static function save(int $id, WP_Post $post): void {
        if (!in_array($post->post_type, [self::PROJECT, self::TASK], true)
            || wp_is_post_revision($id) || wp_is_post_autosave($id) || !current_user_can('manage_options')
            || !current_user_can('edit_post', $id)
            || !wp_verify_nonce(self::input('ss_delivery_nonce'), 'ss_delivery_update_' . $id)) return;

        $status = self::input('ss_delivery_status');
        $assignee_raw = self::input('ss_delivery_assignee');
        $due = self::input('ss_delivery_due');
        $scope = sanitize_textarea_field(self::input('ss_delivery_scope'));
        if (!preg_match('/^\d+$/D', $assignee_raw) || !in_array($status, self::statuses($post->post_type), true)
            || !self::valid_date($due) || strlen($scope) > 3000) {
            self::fail();
            return;
        }
        $assignee = (int) $assignee_raw;
        if ($assignee && (!get_user_by('id', $assignee) || !is_user_member_of_blog($assignee, get_current_blog_id()))) {
            self::fail();
            return;
        }

        $values = ['status' => $status, 'assignee' => $assignee, 'due' => $due, 'scope' => $scope];
        if ($post->post_type === self::TASK) {
            $project_raw = self::input('ss_delivery_project');
            $project = preg_match('/^[1-9]\d*$/D', $project_raw) ? get_post((int) $project_raw) : null;
            if (!$project || $project->post_type !== self::PROJECT ||
                in_array($project->post_status, ['trash', 'auto-draft'], true)
                || !current_user_can('edit_post', $project->ID)) {
                self::fail();
                return;
            }
            $values['project'] = $project->ID;
        }
        // All fields pass validation before updates are attempted.
        foreach ($values as $key => $value) {
            update_post_meta($id, '_ss_delivery_' . $key, $value);
        }
    }

    public static function columns(array $columns): array {
        $columns['ss_id'] = __('ID', 'sparksprint-projects');
        $columns['ss_status'] = __('Delivery status', 'sparksprint-projects');
        $columns['ss_assignee'] = __('Assignee', 'sparksprint-projects');
        $columns['ss_due'] = __('Due', 'sparksprint-projects');
        if (get_current_screen() && get_current_screen()->post_type === self::TASK) {
            $columns['ss_project'] = __('Parent project', 'sparksprint-projects');
        }
        return $columns;
    }

    public static function column(string $column, int $id): void {
        if (!current_user_can('manage_options') || !current_user_can('edit_post', $id)) return;
        if ($column === 'ss_id') {
            echo (int) $id;
        } elseif ($column === 'ss_status') {
            echo esc_html(ucwords(str_replace('_', ' ', self::meta($id, 'status'))));
        } elseif ($column === 'ss_due') {
            echo esc_html(self::meta($id, 'due'));
        } elseif ($column === 'ss_assignee') {
            $uid = (int) self::meta($id, 'assignee');
            $user = $uid ? get_user_by('id', $uid) : null;
            echo esc_html($user ? $user->display_name : __('Unassigned', 'sparksprint-projects'));
        } elseif ($column === 'ss_project') {
            $pid = (int) self::meta($id, 'project');
            $project = $pid ? get_post($pid) : null;
            if ($project && $project->post_type === self::PROJECT && $project->post_status !== 'trash' && current_user_can('edit_post', $pid)) {
                printf('<a href="%s">%s</a>', esc_url(get_edit_post_link($pid)), esc_html($project->post_title . ' (#' . $pid . ')'));
            } else {
                echo esc_html(__('Missing project', 'sparksprint-projects'));
            }
        }
    }
}
SparkSprint_Delivery_Projects::init();
