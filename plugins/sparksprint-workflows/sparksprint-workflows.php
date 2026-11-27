<?php
/**
 * Plugin Name: SparkSprint Workflows
 * Description: Private internal task and deadline reminders, without sending messages or triggering external actions.
 * Version: 0.1.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 * Text Domain: sparksprint-workflows
 */
defined('ABSPATH') || exit;

final class SparkSprint_Workflows {
    const TYPE = 'ss_workflow_task';
    const CAP = 'manage_options';
    const STATUSES = array('open','in_progress','blocked','done','cancelled');
    const KINDS = array('lead_followup','consultation','proposal','onboarding','content_review','report','retention','internal');
    const PREFIX = '_ss_workflow_';

    static function boot() {
        add_action('init', array(__CLASS__, 'register_type'));
        add_filter('wp_insert_post_data', array(__CLASS__, 'private_storage'), 10, 2);
        add_action('add_meta_boxes_' . self::TYPE, array(__CLASS__, 'register_box'));
        add_action('save_post_' . self::TYPE, array(__CLASS__, 'save'), 10, 2);
        add_filter('manage_' . self::TYPE . '_posts_columns', array(__CLASS__, 'columns'));
        add_action('manage_' . self::TYPE . '_posts_custom_column', array(__CLASS__, 'column'), 10, 2);
        add_action('wp_dashboard_setup', array(__CLASS__, 'dashboard'));
        add_action('admin_notices', array(__CLASS__, 'notice'));
    }

    static function register_type() {
        register_post_type(self::TYPE, array(
            'labels' => array('name' => 'SparkSprint Workflow Tasks', 'singular_name' => 'Workflow Task'),
            'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true,
            'show_ui' => true, 'show_in_menu' => true, 'show_in_rest' => false,
            'rewrite' => false, 'query_var' => false, 'supports' => array('title'), 'map_meta_cap' => false,
            'capabilities' => array_fill_keys(array('edit_post','read_post','delete_post','edit_posts','edit_others_posts',
                'publish_posts','read_private_posts','delete_posts','delete_private_posts','delete_published_posts',
                'delete_others_posts','edit_private_posts','edit_published_posts','create_posts'), self::CAP),
            'menu_icon' => 'dashicons-clock',
        ));
    }

    static function private_storage($data, $postarr) {
        if (($data['post_type'] ?? '') === self::TYPE && !in_array($data['post_status'] ?? '', array('auto-draft','trash'), true)) {
            $data['post_status'] = 'private';
        }
        return $data;
    }

    static function valid_date($value) {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return false;
        $p = array_map('intval', explode('-', $value));
        return $p[0] >= 1000 && checkdate($p[1], $p[2], $p[0]);
    }

    static function reminder($due, $status, $today, $week) {
        if (!self::valid_date($due) || !self::valid_date($today) || !self::valid_date($week) || !in_array($status, self::STATUSES, true)) return 'unscheduled';
        if (in_array($status, array('done','cancelled'), true)) return 'closed';
        if ($due < $today) return 'overdue';
        if ($due === $today) return 'today';
        return $due <= $week ? 'upcoming' : 'scheduled';
    }

    private static function field($key) { return isset($_POST[$key]) && is_string($_POST[$key]) ? trim(wp_unslash($_POST[$key])) : ''; }
    private static function value($id, $key) { return (string) get_post_meta($id, self::PREFIX . $key, true); }
    private static function label($value) { return ucwords(str_replace('_',' ', $value)); }

    static function register_box($post) {
        add_meta_box('ss_workflow_details', 'Workflow details', array(__CLASS__, 'box'), self::TYPE);
    }

    static function box($post) {
        if (!current_user_can(self::CAP) || !current_user_can('edit_post', $post->ID)) return;
        wp_nonce_field('ss_workflow_' . $post->ID, 'ss_workflow_nonce');
        $status = self::value($post->ID, 'status') ?: 'open';
        $kind = self::value($post->ID, 'kind') ?: 'internal';
        echo '<p>Internal checklist only. Do not enter patient information, passwords, private payment details or other sensitive data. Assigning tasks does not grant access or send messages.</p>';
        foreach (array('kind' => self::KINDS, 'status' => self::STATUSES) as $name => $options) {
            printf('<p><label for="ss_workflow_%s">%s</label><br><select id="ss_workflow_%s" name="ss_workflow_%s">', esc_attr($name), esc_html(self::label($name)), esc_attr($name), esc_attr($name));
            foreach ($options as $option) printf('<option value="%s" %s>%s</option>', esc_attr($option), selected($name === 'kind' ? $kind : $status, $option, false), esc_html(self::label($option)));
            echo '</select></p>';
        }
        echo '<p><label for="ss_workflow_assignee">Assigned user</label><br>';
        wp_dropdown_users(array('name'=>'ss_workflow_assignee','id'=>'ss_workflow_assignee','selected'=>(int)self::value($post->ID,'assignee'),'show_option_none'=>'Unassigned','option_none_value'=>'0','blog_id'=>get_current_blog_id(),'orderby'=>'display_name'));
        echo '</p>';
        printf('<p><label for="ss_workflow_due">Due date (site timezone)</label><br><input id="ss_workflow_due" name="ss_workflow_due" type="date" required value="%s"></p>', esc_attr(self::value($post->ID,'due')));
        printf('<p><label for="ss_workflow_reference">Internal reference (optional)</label><br><input id="ss_workflow_reference" name="ss_workflow_reference" maxlength="100" value="%s"></p>', esc_attr(self::value($post->ID,'reference')));
        printf('<p><label for="ss_workflow_notes">Instructions</label><br><textarea id="ss_workflow_notes" name="ss_workflow_notes" rows="5" class="large-text" maxlength="2000">%s</textarea></p>', esc_textarea(self::value($post->ID,'notes')));
    }

    static function save($id, $post) {
        if ($post->post_type !== self::TYPE || wp_is_post_revision($id) || wp_is_post_autosave($id)
            || !current_user_can(self::CAP) || !current_user_can('edit_post',$id)
            || !wp_verify_nonce(self::field('ss_workflow_nonce'), 'ss_workflow_' . $id)) return;
        $kind = self::field('ss_workflow_kind');
        $status = self::field('ss_workflow_status');
        $due = self::field('ss_workflow_due');
        $assignee = self::field('ss_workflow_assignee');
        $notes = sanitize_textarea_field(self::field('ss_workflow_notes'));
        $reference = sanitize_text_field(self::field('ss_workflow_reference'));
        if (!in_array($kind,self::KINDS,true) || !in_array($status,self::STATUSES,true) || !self::valid_date($due)
            || !preg_match('/^\d+$/D',$assignee) || strlen($notes)>2000 || strlen($reference)>100
            || ((int)$assignee && (!get_user_by('id',(int)$assignee) || !is_user_member_of_blog((int)$assignee,get_current_blog_id())))) {
            add_filter('redirect_post_location', static function($url) { return add_query_arg('ss_workflow_invalid','1',$url); });
            return;
        }
        // All submitted workflow metadata is validated before writing any field.
        foreach (array('kind'=>$kind,'status'=>$status,'due'=>$due,'assignee'=>(int)$assignee,'notes'=>$notes,'reference'=>$reference) as $key=>$value) {
            update_post_meta($id,self::PREFIX.$key,$value);
        }
    }

    static function notice() {
        if (current_user_can(self::CAP) && isset($_GET['ss_workflow_invalid']) && $_GET['ss_workflow_invalid'] === '1') {
            echo '<div class="notice notice-error"><p>Workflow metadata was not updated: review the selected values and deadline.</p></div>';
        }
    }

    static function columns($columns) {
        $columns['ss_kind'] = 'Task type'; $columns['ss_status'] = 'Status'; $columns['ss_due'] = 'Due'; $columns['ss_owner'] = 'Assigned';
        return $columns;
    }

    static function column($column, $id) {
        if (!current_user_can(self::CAP) || !current_user_can('edit_post',$id)) return;
        if ($column === 'ss_kind') echo esc_html(self::label(self::value($id,'kind')));
        if ($column === 'ss_status') echo esc_html(self::label(self::value($id,'status')));
        if ($column === 'ss_due') {
            $due = self::value($id,'due');
            $now = current_datetime();
            echo esc_html($due . ' (' . self::label(self::reminder($due,self::value($id,'status'),$now->format('Y-m-d'),$now->modify('+7 days')->format('Y-m-d'))) . ')');
        }
        if ($column === 'ss_owner') {
            $uid = (int)self::value($id,'assignee'); $user = $uid ? get_user_by('id',$uid) : null;
            echo esc_html($user ? $user->display_name : 'Unassigned');
        }
    }

    static function dashboard() {
        if (current_user_can(self::CAP)) wp_add_dashboard_widget('ss_workflow_reminders','SparkSprint workflow reminders',array(__CLASS__,'widget'));
    }

    static function widget() {
        if (!current_user_can(self::CAP)) return;
        $now = current_datetime(); $today = $now->format('Y-m-d'); $week = $now->modify('+7 days')->format('Y-m-d');
        $query = new WP_Query(array('post_type'=>self::TYPE,'post_status'=>'private','posts_per_page'=>25,
            'meta_key'=>self::PREFIX.'due','orderby'=>'meta_value','order'=>'ASC',
            'meta_query'=>array('relation'=>'AND',
                array('key'=>self::PREFIX.'due','value'=>array('1000-01-01',$week),'compare'=>'BETWEEN','type'=>'DATE'),
                array('key'=>self::PREFIX.'status','value'=>array('open','in_progress','blocked'),'compare'=>'IN'))));
        printf('<p>%d unfinished tasks due by %s. Showing up to 25 (earliest first).</p>', (int)$query->found_posts, esc_html($week));
        echo '<ul>';
        foreach ($query->posts as $task) {
            if (!current_user_can('edit_post',$task->ID)) continue;
            $due = self::value($task->ID,'due');
            printf('<li><a href="%s">%s</a> — %s (%s)</li>', esc_url(get_edit_post_link($task->ID)), esc_html($task->post_title ?: 'Untitled task'), esc_html($due), esc_html(self::label(self::reminder($due,self::value($task->ID,'status'),$today,$week))));
        }
        echo '</ul><p><a href="' . esc_url(admin_url('edit.php?post_type=' . self::TYPE)) . '">All workflow tasks</a> | <a href="' . esc_url(admin_url('post-new.php?post_type=' . self::TYPE)) . '">Create task</a></p>';
    }
}
SparkSprint_Workflows::boot();
