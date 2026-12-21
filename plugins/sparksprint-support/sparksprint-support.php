<?php
/**
 * Plugin Name: SparkSprint Support
 * Description: Private support queue and isolated mapped customer conversations.
 * Version: 0.4.0
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 * Text Domain: sparksprint-support
 */

defined( 'ABSPATH' ) || exit;
require_once __DIR__.'/conversations.php';
require_once __DIR__.'/sla.php';
require_once __DIR__.'/knowledge.php';

final class SparkSprint_Support {
    const VERSION = '0.4.0';
    const POST_TYPE = 'spark_support_ticket';
    const NONCE_FIELD = 'spark_support_nonce';
    const FIELDS = array(
        'business' => '_spark_support_business',
        'reference' => '_spark_support_reference',
        'details' => '_spark_support_details',
        'severity' => '_spark_support_severity',
        'status' => '_spark_support_status',
        'assignee' => '_spark_support_assignee',
    );

    public static function boot() {
        SparkSprint_Support_Conversations::boot();
        SparkSprint_Support_SLA::boot();
        SparkSprint_Support_Knowledge::boot();
        add_action( 'init', array( __CLASS__, 'register_tickets' ) );
        add_filter( 'wp_insert_post_data', array( __CLASS__, 'sanitize_ticket_post' ), 10, 1 );
        add_action( 'add_meta_boxes_' . self::POST_TYPE, array( __CLASS__, 'add_ticket_fields' ) );
        add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_ticket_fields' ), 10, 2 );
        add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
        add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_content' ), 10, 2 );
        add_action( 'restrict_manage_posts', array( __CLASS__, 'render_filters' ), 10, 2 );
        add_action( 'pre_get_posts', array( __CLASS__, 'apply_filters' ) );
    }

    public static function severity_options() {
        return array( 'low' => __( 'Low', 'sparksprint-support' ), 'normal' => __( 'Normal', 'sparksprint-support' ), 'high' => __( 'High', 'sparksprint-support' ), 'urgent' => __( 'Urgent', 'sparksprint-support' ) );
    }

    public static function status_options() {
        return array( 'new' => __( 'New', 'sparksprint-support' ), 'open' => __( 'Open', 'sparksprint-support' ), 'waiting' => __( 'Waiting', 'sparksprint-support' ), 'resolved' => __( 'Resolved', 'sparksprint-support' ), 'closed' => __( 'Closed', 'sparksprint-support' ) );
    }

    public static function capabilities() {
        // WordPress post and collection operations all require the administrator capability.
        return array_fill_keys( array(
            'edit_post', 'read_post', 'delete_post', 'edit_posts',
            'edit_others_posts', 'publish_posts', 'read_private_posts',
            'delete_posts', 'delete_private_posts', 'delete_published_posts',
            'delete_others_posts', 'edit_private_posts', 'edit_published_posts',
            'create_posts', 'read',
        ), 'manage_options' );
    }

    public static function register_tickets() {
        register_post_type( self::POST_TYPE, array(
            'labels' => array(
                'name' => __( 'Support Tickets', 'sparksprint-support' ),
                'singular_name' => __( 'Support Ticket', 'sparksprint-support' ),
                'add_new_item' => __( 'Create Support Ticket', 'sparksprint-support' ),
                'edit_item' => __( 'Edit Support Ticket', 'sparksprint-support' ),
                'new_item' => __( 'New Support Ticket', 'sparksprint-support' ),
                'not_found' => __( 'No support tickets found.', 'sparksprint-support' ),
                'search_items' => __( 'Search Ticket Subjects', 'sparksprint-support' ),
            ),
            'public' => false,
            'publicly_queryable' => false,
            'exclude_from_search' => true,
            'show_ui' => true,
            'show_in_menu' => true,
            'show_in_admin_bar' => false,
            'show_in_nav_menus' => false,
            'show_in_rest' => false,
            'has_archive' => false,
            'rewrite' => false,
            'query_var' => false,
            'can_export' => false,
            'menu_icon' => 'dashicons-sos',
            'supports' => array( 'title' ),
            'capability_type' => 'spark_support_ticket',
            'capabilities' => self::capabilities(),
            'map_meta_cap' => false,
            'delete_with_user' => false,
        ) );
    }

    public static function clean_line( $value, $max = 200 ) {
        return is_string( $value ) ? wp_html_excerpt( sanitize_text_field( $value ), $max, '' ) : '';
    }

    public static function clean_details( $value ) {
        if ( ! is_string( $value ) ) {
            return '';
        }
        $text = sanitize_textarea_field( $value );
        // Unicode-aware length cap that preserves line breaks.
        return preg_match( '/^.{0,5000}/us', $text, $match ) ? $match[0] : '';
    }

    public static function sanitize_ticket_post( $data ) {
        if ( self::POST_TYPE !== ( $data['post_type'] ?? '' ) ) {
            return $data;
        }
        $data['post_title'] = wp_slash( self::clean_line( wp_unslash( $data['post_title'] ?? '' ) ) );
        // Keep a saved ticket private even if the native editor presents Publish.
        if ( in_array( $data['post_status'] ?? '', array( 'publish', 'future' ), true ) ) {
            $data['post_status'] = 'private';
        }
        $data['comment_status'] = 'closed';
        $data['ping_status'] = 'closed';
        return $data;
    }

    public static function choice( $value, $options, $default ) {
        return is_string( $value ) && array_key_exists( $value, $options ) ? $value : $default;
    }

    public static function assignment( $value ) {
        if ( ! is_string( $value ) || ! preg_match( '/^\d+$/D', $value ) ) {
            return 0;
        }
        $id = absint( $value );
        if ( ! $id ) {
            return 0;
        }
        $user = get_userdata( $id );
        // An assignment never grants the assignee access.
        return $user && user_can( $user, 'edit_posts' ) ? $id : 0;
    }

    private static function value( $post_id, $field, $default = '' ) {
        $value = get_post_meta( $post_id, self::FIELDS[$field], true );
        return '' === $value ? $default : $value;
    }

    public static function add_ticket_fields() {
        add_meta_box( 'spark-support-fields', __( 'Ticket details', 'sparksprint-support' ), array( __CLASS__, 'render_ticket_fields' ), self::POST_TYPE, 'normal', 'high' );
    }

    public static function render_ticket_fields( $post ) {
        if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post->ID ) ) {
            return;
        }
        if(SparkSprint_Support_Conversations::has_ledger($post->ID)) {
            printf('<p>This private customer conversation has its own versioned response ledger. <a href="%s">Open customer conversation</a>.</p>',esc_url(admin_url('admin.php?page=ss-support-conversations&ticket='.(int)$post->ID)));
            return;
        }
        wp_nonce_field( 'spark_support_save_' . $post->ID, self::NONCE_FIELD );
        echo '<p>' . esc_html__( 'The WordPress title above is the ticket subject. These records are internal only. Do not enter passwords, payment card numbers or patient information.', 'sparksprint-support' ) . '</p>';
        foreach ( array( 'business' => __( 'Customer business', 'sparksprint-support' ), 'reference' => __( 'Reference (optional)', 'sparksprint-support' ) ) as $field => $label ) {
            echo '<p><label for="spark-support-' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label><br><input type="text" class="widefat" maxlength="200" id="spark-support-' . esc_attr( $field ) . '" name="spark_support[' . esc_attr( $field ) . ']" value="' . esc_attr( self::value( $post->ID, $field ) ) . '"></p>';
        }
        echo '<p><label for="spark-support-details">' . esc_html__( 'Details (plain text)', 'sparksprint-support' ) . '</label><br><textarea class="widefat" rows="8" maxlength="5000" id="spark-support-details" name="spark_support[details]">' . esc_textarea( self::value( $post->ID, 'details' ) ) . '</textarea></p>';
        self::select_field( 'severity', __( 'Severity', 'sparksprint-support' ), self::severity_options(), self::value( $post->ID, 'severity', 'normal' ) );
        self::select_field( 'status', __( 'Ticket status', 'sparksprint-support' ), self::status_options(), self::value( $post->ID, 'status', 'new' ) );
        $assignees = array( 0 => __( 'Unassigned', 'sparksprint-support' ) );
        $users = get_users( array( 'capability' => 'edit_posts', 'fields' => array( 'ID', 'display_name' ), 'orderby' => 'display_name', 'order' => 'ASC' ) );
        foreach ( $users as $user ) {
            $assignees[(int) $user->ID] = $user->display_name . ' (#' . $user->ID . ')';
        }
        self::select_field( 'assignee', __( 'Assigned staff', 'sparksprint-support' ), $assignees, self::value( $post->ID, 'assignee', 0 ) );
        echo '<p class="description">' . esc_html__( 'Assignment is an internal label only. Staff do not gain access unless they already have administrator permissions.', 'sparksprint-support' ) . '</p>';
    }

    private static function select_field( $key, $label, $options, $selected ) {
        echo '<p><label for="spark-support-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><br><select id="spark-support-' . esc_attr( $key ) . '" name="spark_support[' . esc_attr( $key ) . ']">';
        foreach ( $options as $value => $name ) {
            echo '<option value="' . esc_attr( $value ) . '" ' . selected( (string) $selected, (string) $value, false ) . '>' . esc_html( $name ) . '</option>';
        }
        echo '</select></p>';
    }

    public static function save_ticket_fields( $post_id, $post ) {
        if ( self::POST_TYPE !== $post->post_type || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }
        if ( SparkSprint_Support_Conversations::has_ledger($post_id) ) return;
        if ( ! isset( $_POST[self::NONCE_FIELD] ) || ! is_string( $_POST[self::NONCE_FIELD] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[self::NONCE_FIELD] ) ), 'spark_support_save_' . $post_id ) || ! isset( $_POST['spark_support'] ) || ! is_array( $_POST['spark_support'] ) ) {
            return;
        }
        $input = wp_unslash( $_POST['spark_support'] );
        $clean = array(
            'business' => self::clean_line( $input['business'] ?? '' ),
            'reference' => self::clean_line( $input['reference'] ?? '' ),
            'details' => self::clean_details( $input['details'] ?? '' ),
            'severity' => self::choice( $input['severity'] ?? '', self::severity_options(), 'normal' ),
            'status' => self::choice( $input['status'] ?? '', self::status_options(), 'new' ),
            'assignee' => self::assignment( $input['assignee'] ?? '' ),
        );
        foreach ( self::FIELDS as $field => $meta ) {
            update_post_meta( $post_id, $meta, is_string( $clean[$field] ) ? wp_slash( $clean[$field] ) : $clean[$field] );
        }
    }

    public static function columns( $columns ) {
        return array(
            'cb' => $columns['cb'] ?? '<input type="checkbox">',
            'title' => __( 'Subject', 'sparksprint-support' ),
            'spark_support_business' => __( 'Business / reference', 'sparksprint-support' ),
            'spark_support_status' => __( 'Ticket status', 'sparksprint-support' ),
            'spark_support_severity' => __( 'Severity', 'sparksprint-support' ),
            'spark_support_assignee' => __( 'Staff', 'sparksprint-support' ),
            'date' => $columns['date'] ?? __( 'Date', 'sparksprint-support' ),
        );
    }

    public static function column_content( $column, $post_id ) {
        if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'read_post', $post_id ) ) {
            return;
        }
        if(SparkSprint_Support_Conversations::has_ledger($post_id)) {
            $r=SparkSprint_Support_Conversations::read((int)$post_id);
            if(!$r){echo esc_html__('Conversation unavailable','sparksprint-support');return;}
            if('spark_support_business'===$column) printf('<a href="%s">Customer #%d · Conversation</a>',esc_url(admin_url('admin.php?page=ss-support-conversations&ticket='.(int)$post_id)),$r['business']);
            elseif('spark_support_status'===$column) echo esc_html(self::status_options()[$r['status']]);
            elseif('spark_support_severity'===$column) echo esc_html(self::severity_options()[$r['severity']]);
            return;
        }
        if ( 'spark_support_business' === $column ) {
            echo esc_html( self::value( $post_id, 'business', '—' ) );
            $ref = self::value( $post_id, 'reference' );
            if ( '' !== $ref ) {
                echo '<br><small>' . esc_html( $ref ) . '</small>';
            }
        } elseif ( 'spark_support_status' === $column ) {
            $options = self::status_options();
            echo esc_html( $options[self::choice( self::value( $post_id, 'status', 'new' ), $options, 'new' )] );
        } elseif ( 'spark_support_severity' === $column ) {
            $options = self::severity_options();
            echo esc_html( $options[self::choice( self::value( $post_id, 'severity', 'normal' ), $options, 'normal' )] );
        } elseif ( 'spark_support_assignee' === $column ) {
            $user = get_userdata( (int) self::value( $post_id, 'assignee', 0 ) );
            echo esc_html( $user ? $user->display_name : __( 'Unassigned', 'sparksprint-support' ) );
        }
    }

    private static function filter_input( $key, $options ) {
        return isset( $_GET[$key] ) && is_string( $_GET[$key] ) ? self::choice( sanitize_text_field( wp_unslash( $_GET[$key] ) ), $options, '' ) : '';
    }

    public static function render_filters( $post_type, $which ) {
        if ( self::POST_TYPE !== $post_type || 'top' !== $which || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        echo '<p>Filters below apply to legacy internal tickets. Use Customer conversations for live conversation status.</p>';
        foreach ( array( 'spark_status_filter' => self::status_options(), 'spark_severity_filter' => self::severity_options() ) as $key => $options ) {
            $selected = self::filter_input( $key, $options );
            $label = 'spark_status_filter' === $key ? __( 'All ticket statuses', 'sparksprint-support' ) : __( 'All severities', 'sparksprint-support' );
            echo '<label class="screen-reader-text" for="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label><select name="' . esc_attr( $key ) . '" id="' . esc_attr( $key ) . '"><option value="">' . esc_html( $label ) . '</option>';
            foreach ( $options as $value => $name ) {
                echo '<option value="' . esc_attr( $value ) . '" ' . selected( $selected, $value, false ) . '>' . esc_html( $name ) . '</option>';
            }
            echo '</select>';
        }
    }

    public static function apply_filters( $query ) {
        if ( ! is_admin() || ! $query->is_main_query() || self::POST_TYPE !== $query->get( 'post_type' ) || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $meta_query = (array) $query->get( 'meta_query' );
        foreach ( array( 'status' => array( 'spark_status_filter', self::status_options(), 'new' ), 'severity' => array( 'spark_severity_filter', self::severity_options(), 'normal' ) ) as $field => $config ) {
            $value = self::filter_input( $config[0], $config[1] );
            if ( '' !== $value ) {
                $clause = array( 'key' => self::FIELDS[$field], 'value' => $value, 'compare' => '=' );
                // Include tickets whose missing metadata displays the default.
                $meta_query[] = $value === $config[2] ? array( 'relation' => 'OR', $clause, array( 'key' => self::FIELDS[$field], 'compare' => 'NOT EXISTS' ) ) : $clause;
            }
        }
        $has_filter=self::filter_input('spark_status_filter',self::status_options())!==''||self::filter_input('spark_severity_filter',self::severity_options())!=='';
        if($has_filter) $meta_query[]=array('key'=>SparkSprint_Support_Conversations::META,'compare'=>'NOT EXISTS');
        if ( ! empty( $meta_query ) ) {
            $query->set( 'meta_query', $meta_query );
        }
    }
}
SparkSprint_Support::boot();

require_once __DIR__.'/inbox-receipts.php';
SparkSprint_Support_Inbox_Receipts::boot();
