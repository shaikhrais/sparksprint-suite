<?php
/**
 * Plugin Name: SparkSprint Team
 * Description: Private, administrator-only staff roster and manual CAD commission ledger.
 * Version: 0.1.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * Text Domain: sparksprint-team
 */
defined( 'ABSPATH' ) || exit;

final class SparkSprint_Team {
    const CAP = 'manage_options';
    const SLUG = 'sparksprint-team';
    const SCHEMA_VERSION = '1';

    static function boot() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_action( 'admin_post_sparksprint_team_save_staff', array( __CLASS__, 'save_staff' ) );
        add_action( 'admin_post_sparksprint_team_create_commission', array( __CLASS__, 'create_commission' ) );
        add_action( 'admin_post_sparksprint_team_advance_commission', array( __CLASS__, 'advance_commission' ) );
    }

    static function staff_table() {
        global $wpdb;
        return $wpdb->prefix . 'sparksprint_staff';
    }

    static function commission_table() {
        global $wpdb;
        return $wpdb->prefix . 'sparksprint_commissions';
    }

    static function install( $network_wide = false ) {
        if ( $network_wide ) {
            wp_die( esc_html__( 'Activate SparkSprint Team separately on each site; network-wide activation is not supported.', 'sparksprint-team' ) );
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $staff = self::staff_table();
        $commission = self::commission_table();
        dbDelta( "CREATE TABLE $staff (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            role_label varchar(32) NOT NULL,
            status varchar(16) NOT NULL DEFAULT 'active',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            updated_by bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY user_id (user_id),
            KEY staff_status (status)
        ) $charset;" );
        dbDelta( "CREATE TABLE $commission (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            staff_id bigint(20) unsigned NOT NULL,
            reference varchar(64) NOT NULL,
            amount_cents bigint(20) unsigned NOT NULL,
            currency char(3) NOT NULL DEFAULT 'CAD',
            status varchar(16) NOT NULL DEFAULT 'earned',
            notes varchar(255) NOT NULL DEFAULT '',
            earned_at datetime NOT NULL,
            earned_by bigint(20) unsigned NOT NULL,
            approved_at datetime DEFAULT NULL,
            approved_by bigint(20) unsigned DEFAULT NULL,
            paid_at datetime DEFAULT NULL,
            paid_by bigint(20) unsigned DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY staff_reference (staff_id,reference),
            KEY ledger_status (status),
            KEY earned_at (earned_at)
        ) $charset;" );
        // Confirm both known tables were actually created before recording schema success.
        foreach ( array( $staff, $commission ) as $table ) {
            $found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
            if ( $found !== $table ) {
                wp_die( esc_html__( 'Staff or commission table creation failed. Ask your site administrator to inspect database permissions.', 'sparksprint-team' ) );
            }
        }
        update_option( 'sparksprint_team_schema', self::SCHEMA_VERSION, false );
    }

    static function roles() {
        return array(
            'administrator' => __( 'Administrator', 'sparksprint-team' ),
            'sales_manager' => __( 'Sales manager', 'sparksprint-team' ),
            'telecaller' => __( 'Telecaller / appointment setter', 'sparksprint-team' ),
            'sales_rep' => __( 'Sales representative', 'sparksprint-team' ),
            'service_delivery' => __( 'Service delivery', 'sparksprint-team' ),
            'contractor' => __( 'Contractor', 'sparksprint-team' ),
            'other' => __( 'Other', 'sparksprint-team' ),
        );
    }

    static function staff_states() { return array( 'active', 'inactive' ); }

    static function next_state( $current ) {
        if ( 'earned' === $current ) { return 'approved'; }
        if ( 'approved' === $current ) { return 'paid'; }
        return null;
    }

    static function amount_cents( $value ) {
        // Exact cents, positive CAD, no floats, no signs, commas, or exponent syntax.
        if ( ! is_string( $value ) || ! preg_match( '/\A([0-9]{1,7})(?:\.([0-9]{1,2}))?\z/D', trim( $value ), $parts ) ) {
            return null;
        }
        $cents = (int) $parts[1] * 100 + (int) str_pad( $parts[2] ?? '', 2, '0' );
        return 0 < $cents && $cents <= 100000000 ? $cents : null;
    }

    static function reference( $value ) {
        if ( ! is_string( $value ) ) { return null; }
        $value = strtoupper( trim( $value ) );
        return preg_match( '/\A[A-Z0-9][A-Z0-9._-]{0,63}\z/D', $value ) ? $value : null;
    }

    static function user_label( $id ) {
        $user = get_userdata( (int) $id );
        return $user ? $user->display_name . ' (#' . (int) $id . ')' : __( 'Former or missing user', 'sparksprint-team' ) . ' (#' . (int) $id . ')';
    }

    private static function authorization( $action ) {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'You do not have access to team management.', 'sparksprint-team' ), '', array( 'response' => 403 ) );
        }
        if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
            wp_die( esc_html__( 'POST is required.', 'sparksprint-team' ), '', array( 'response' => 405 ) );
        }
        check_admin_referer( $action );
        if ( self::SCHEMA_VERSION !== (string) get_option( 'sparksprint_team_schema' ) ) {
            wp_die( esc_html__( 'The database schema is not ready. Reactivate this plugin on staging first.', 'sparksprint-team' ) );
        }
    }

    private static function field( $name ) {
        return isset( $_POST[$name] ) && is_string( $_POST[$name] ) ? wp_unslash( $_POST[$name] ) : '';
    }

    private static function id_field( $name ) {
        $value = self::field( $name );
        return preg_match( '/\A[1-9][0-9]{0,18}\z/D', $value ) && (string) (int) $value === $value ? (int) $value : 0;
    }

    private static function finish( $code ) {
        wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'result' => $code ), admin_url( 'admin.php' ) ) );
        exit;
    }

    static function save_staff() {
        self::authorization( 'sparksprint_team_save_staff' );
        global $wpdb;
        $user_id = self::id_field( 'user_id' );
        $role = self::field( 'role_label' );
        $status = self::field( 'status' );
        if ( ! $user_id || ! get_userdata( $user_id )
            || ( is_multisite() && ! is_user_member_of_blog( $user_id, get_current_blog_id() ) )
            || ! array_key_exists( $role, self::roles() ) || ! in_array( $status, self::staff_states(), true ) ) {
            self::finish( 'invalid_staff' );
        }
        $table = self::staff_table();
        $existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE user_id = %d", $user_id ) );
        $fields = array( 'role_label' => $role, 'status' => $status, 'updated_at' => current_time( 'mysql', true ), 'updated_by' => get_current_user_id() );
        if ( $existing ) {
            $outcome = $wpdb->update( $table, $fields, array( 'id' => (int) $existing ), array( '%s', '%s', '%s', '%d' ), array( '%d' ) );
        } else {
            $fields['user_id'] = $user_id;
            $fields['created_at'] = current_time( 'mysql', true );
            $outcome = $wpdb->insert( $table, $fields, array( '%s', '%s', '%s', '%d', '%d', '%s' ) );
        }
        self::finish( false === $outcome ? 'not_saved' : 'staff_saved' );
    }

    static function create_commission() {
        self::authorization( 'sparksprint_team_create_commission' );
        global $wpdb;
        $staff_id = self::id_field( 'staff_id' );
        $reference = self::reference( self::field( 'reference' ) );
        $amount = self::amount_cents( self::field( 'amount' ) );
        $notes = sanitize_text_field( self::field( 'notes' ) );
        if ( strlen( $notes ) > 255 || null === $reference || null === $amount || ! $staff_id ) {
            self::finish( 'invalid_commission' );
        }
        $staff = self::staff_table();
        $record = $wpdb->get_row( $wpdb->prepare( "SELECT user_id,status FROM $staff WHERE id = %d", $staff_id ) );
        if ( ! $record || 'active' !== $record->status || ! get_userdata( (int) $record->user_id )
            || ( is_multisite() && ! is_user_member_of_blog( (int) $record->user_id, get_current_blog_id() ) ) ) {
            self::finish( 'invalid_commission' );
        }
        $ledger = self::commission_table();
        $existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $ledger WHERE staff_id = %d AND reference = %s", $staff_id, $reference ) );
        if ( $existing ) {
            self::finish( 'duplicate_reference' );
        }
        // A unique index also guards concurrent/repeated submissions.
        $outcome = $wpdb->insert( $ledger, array(
            'staff_id' => $staff_id, 'reference' => $reference, 'amount_cents' => $amount,
            'currency' => 'CAD', 'status' => 'earned', 'notes' => $notes,
            'earned_at' => current_time( 'mysql', true ), 'earned_by' => get_current_user_id(),
        ), array( '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%d' ) );
        self::finish( false === $outcome ? 'not_saved' : 'commission_saved' );
    }

    static function advance_commission() {
        $id = self::id_field( 'commission_id' );
        self::authorization( 'sparksprint_team_advance_commission_' . $id );
        global $wpdb;
        $current = self::field( 'current_status' );
        $next = self::next_state( $current );
        if ( ! $id || null === $next || ( 'paid' === $next && '1' !== self::field( 'confirmed_paid' ) ) ) {
            self::finish( 'invalid_transition' );
        }
        // Conditional atomic update guards stale forms and concurrent administrators.
        // Paid is a manual bookkeeping state only; no payment, payroll, or transfers.
        $date_col = 'approved' === $next ? 'approved_at' : 'paid_at';
        $user_col = 'approved' === $next ? 'approved_by' : 'paid_by';
        $outcome = $wpdb->update(
            self::commission_table(),
            array( 'status' => $next, $date_col => current_time( 'mysql', true ), $user_col => get_current_user_id() ),
            array( 'id' => $id, 'status' => $current ),
            array( '%s', '%s', '%d' ), array( '%d', '%s' )
        );
        self::finish( 1 === $outcome ? 'commission_updated' : 'stale_transition' );
    }

    static function menu() {
        add_menu_page(
            __( 'SparkSprint Team', 'sparksprint-team' ), __( 'SparkSprint Team', 'sparksprint-team' ),
            self::CAP, self::SLUG, array( __CLASS__, 'admin' ), 'dashicons-groups'
        );
    }

    private static function show_notice() {
        $result = isset( $_GET['result'] ) && is_string( $_GET['result'] ) ? sanitize_key( wp_unslash( $_GET['result'] ) ) : '';
        $messages = array(
            'staff_saved' => __( 'Roster record saved. WordPress user privileges were not changed.', 'sparksprint-team' ),
            'commission_saved' => __( 'Earned commission recorded. No funds moved.', 'sparksprint-team' ),
            'commission_updated' => __( 'Commission status recorded. No funds moved.', 'sparksprint-team' ),
            'duplicate_reference' => __( 'A commission already exists for that staff member and reference.', 'sparksprint-team' ),
            'invalid_staff' => __( 'Select an existing site user, a valid role label and a staff status.', 'sparksprint-team' ),
            'invalid_commission' => __( 'Select active staff, a unique reference, and a positive amount in CAD; notes must be short.', 'sparksprint-team' ),
            'invalid_transition' => __( 'Only earned → approved → paid bookkeeping transitions are supported. Confirm actual payment before recording paid.', 'sparksprint-team' ),
            'stale_transition' => __( 'Status was not changed. Refresh the ledger and check the current status.', 'sparksprint-team' ),
            'not_saved' => __( 'The record was not saved. Check database readiness or duplicate references.', 'sparksprint-team' ),
        );
        if ( isset( $messages[$result] ) ) {
            $style = in_array( $result, array( 'staff_saved', 'commission_saved', 'commission_updated' ), true ) ? 'notice-success' : 'notice-warning';
            echo '<div class="notice ' . esc_attr( $style ) . '"><p>' . esc_html( $messages[$result] ) . '</p></div>';
        }
    }

    static function admin() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'You do not have access to team management.', 'sparksprint-team' ), '', array( 'response' => 403 ) );
        }
        if ( self::SCHEMA_VERSION !== (string) get_option( 'sparksprint_team_schema' ) ) {
            echo '<div class="wrap"><h1>SparkSprint Team</h1><p>' . esc_html__( 'Schema not ready. Confirm activation on staging.', 'sparksprint-team' ) . '</p></div>';
            return;
        }
        global $wpdb;
        $staff_table = self::staff_table();
        $ledger_table = self::commission_table();
        $staff = $wpdb->get_results( "SELECT * FROM $staff_table ORDER BY id DESC LIMIT 200" );
        $read_error = ! empty( $wpdb->last_error );
        $ledger = $wpdb->get_results( "SELECT ledger.*, staff.user_id FROM $ledger_table ledger LEFT JOIN $staff_table staff ON staff.id = ledger.staff_id ORDER BY ledger.id DESC LIMIT 200" );
        $read_error = $read_error || ! empty( $wpdb->last_error );
        // Existing users only. Bounded selection; the form also accepts an exact user ID.
        $users = get_users( array( 'number' => 200, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => array( 'ID', 'display_name' ) ) );
        $totals = $wpdb->get_results( "SELECT status, SUM(amount_cents) AS cents FROM $ledger_table WHERE currency = 'CAD' GROUP BY status", OBJECT_K );
        $roles = self::roles();
        if ( $read_error || ! empty( $wpdb->last_error ) || ! is_array( $staff ) || ! is_array( $ledger ) || ! is_array( $totals ) ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'Ledger or roster data could not be read. Check the database before using the figures.', 'sparksprint-team' ) . '</p></div>';
            return;
        }
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'SparkSprint Team', 'sparksprint-team' ); ?></h1>
            <p><?php esc_html_e( 'Private staff directory and manual commission records. These are operational labels and records, not WordPress permissions, contracts, payroll or bank transfers.', 'sparksprint-team' ); ?></p>
            <?php self::show_notice(); ?>
            <h2><?php esc_html_e( 'Add or edit staff', 'sparksprint-team' ); ?></h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
              <input type="hidden" name="action" value="sparksprint_team_save_staff">
              <?php wp_nonce_field( 'sparksprint_team_save_staff' ); ?>
              <table class="form-table">
                <tr><th scope="row"><label for="ss-team-user"><?php esc_html_e( 'Existing site user ID', 'sparksprint-team' ); ?></label></th>
                  <td><input id="ss-team-user" name="user_id" type="number" min="1" required list="ss-team-users">
                    <datalist id="ss-team-users"><?php foreach ( $users as $user ) : ?><option value="<?php echo esc_attr( (string) $user->ID ); ?>"><?php echo esc_html( $user->display_name ); ?></option><?php endforeach; ?></datalist>
                    <p class="description"><?php esc_html_e( 'Use the existing WordPress user ID. Saving the same ID updates its roster label and status.', 'sparksprint-team' ); ?></p></td></tr>
                <tr><th scope="row"><label for="ss-team-role"><?php esc_html_e( 'Role label', 'sparksprint-team' ); ?></label></th>
                  <td><select id="ss-team-role" name="role_label"><?php foreach ( $roles as $role => $label ) : ?><option value="<?php echo esc_attr( $role ); ?>"><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td></tr>
                <tr><th scope="row"><label for="ss-team-status"><?php esc_html_e( 'Roster status', 'sparksprint-team' ); ?></label></th>
                  <td><select id="ss-team-status" name="status"><option value="active"><?php esc_html_e( 'Active', 'sparksprint-team' ); ?></option><option value="inactive"><?php esc_html_e( 'Inactive', 'sparksprint-team' ); ?></option></select></td></tr>
              </table>
              <?php submit_button( __( 'Save roster record', 'sparksprint-team' ) ); ?>
            </form>
            <h2><?php esc_html_e( 'Recent roster records (up to 200)', 'sparksprint-team' ); ?></h2>
            <table class="widefat striped">
                <thead><tr><th scope="col"><?php esc_html_e( 'User', 'sparksprint-team' ); ?></th><th scope="col"><?php esc_html_e( 'Role label', 'sparksprint-team' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'sparksprint-team' ); ?></th><th scope="col"><?php esc_html_e( 'Updated UTC', 'sparksprint-team' ); ?></th></tr></thead>
                <tbody><?php foreach ( $staff as $row ) : ?><tr>
                    <td><?php echo esc_html( self::user_label( $row->user_id ) ); ?></td><td><?php echo esc_html( $roles[$row->role_label] ?? $row->role_label ); ?></td><td><?php echo esc_html( $row->status ); ?></td><td><?php echo esc_html( $row->updated_at ); ?></td>
                </tr><?php endforeach; ?></tbody>
            </table>
            <h2><?php esc_html_e( 'Add earned commission', 'sparksprint-team' ); ?></h2>
            <p><?php esc_html_e( 'Manual reference only. Do not put customer personal, banking or payroll details in this ledger.', 'sparksprint-team' ); ?></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="sparksprint_team_create_commission">
                <?php wp_nonce_field( 'sparksprint_team_create_commission' ); ?>
                <table class="form-table">
                    <tr><th scope="row"><label for="ss-team-staff"><?php esc_html_e( 'Active staff', 'sparksprint-team' ); ?></label></th><td><select id="ss-team-staff" name="staff_id" required><option value=""><?php esc_html_e( 'Select staff', 'sparksprint-team' ); ?></option><?php foreach ( $staff as $row ) : if ( 'active' !== $row->status || ! get_userdata( (int) $row->user_id ) ) { continue; } ?><option value="<?php echo esc_attr( $row->id ); ?>"><?php echo esc_html( self::user_label( $row->user_id ) ); ?></option><?php endforeach; ?></select></td></tr>
                    <tr><th scope="row"><label for="ss-team-ref"><?php esc_html_e( 'Internal reference', 'sparksprint-team' ); ?></label></th><td><input id="ss-team-ref" name="reference" type="text" maxlength="64" required pattern="[A-Za-z0-9][A-Za-z0-9._-]{0,63}"><p class="description"><?php esc_html_e( 'Unique for each staff member, e.g. DEAL-123-202611. Never include a customer name or email.', 'sparksprint-team' ); ?></p></td></tr>
                    <tr><th scope="row"><label for="ss-team-amount"><?php esc_html_e( 'Commission (CAD)', 'sparksprint-team' ); ?></label></th><td><input id="ss-team-amount" name="amount" type="text" inputmode="decimal" maxlength="10" placeholder="25.00" required></td></tr>
                    <tr><th scope="row"><label for="ss-team-notes"><?php esc_html_e( 'Internal note', 'sparksprint-team' ); ?></label></th><td><input id="ss-team-notes" class="regular-text" name="notes" type="text" maxlength="255"></td></tr>
                </table>
                <?php submit_button( __( 'Record earned commission', 'sparksprint-team' ) ); ?>
            </form>
            <h2><?php esc_html_e( 'Commission totals by current status (CAD)', 'sparksprint-team' ); ?></h2>
            <ul><?php foreach ( array( 'earned', 'approved', 'paid' ) as $state ) :
                $cents = isset( $totals[$state] ) ? (int) $totals[$state]->cents : 0;
                echo '<li>' . esc_html( ucfirst( $state ) . ': $' . number_format( $cents / 100, 2, '.', ',' ) ) . '</li>';
            endforeach; ?></ul>
            <h2><?php esc_html_e( 'Recent commission records (up to 200)', 'sparksprint-team' ); ?></h2>
            <table class="widefat striped">
                <thead><tr><th scope="col"><?php esc_html_e( 'Staff / reference', 'sparksprint-team' ); ?></th><th scope="col"><?php esc_html_e( 'Amount', 'sparksprint-team' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'sparksprint-team' ); ?></th><th scope="col"><?php esc_html_e( 'Earned / approved / paid UTC', 'sparksprint-team' ); ?></th><th scope="col"><?php esc_html_e( 'Note', 'sparksprint-team' ); ?></th><th scope="col"><?php esc_html_e( 'Next manual step', 'sparksprint-team' ); ?></th></tr></thead>
                <tbody><?php foreach ( $ledger as $row ) : $next = self::next_state( $row->status ); ?><tr>
                    <td><?php echo esc_html( self::user_label( $row->user_id ) ); ?><br><?php echo esc_html( $row->reference ); ?></td>
                    <td><?php echo esc_html( '$' . number_format( (int) $row->amount_cents / 100, 2, '.', ',' ) . ' CAD' ); ?></td><td><?php echo esc_html( $row->status ); ?></td>
                    <td><?php echo esc_html( $row->earned_at . ' / ' . ( $row->approved_at ?? '—' ) . ' / ' . ( $row->paid_at ?? '—' ) ); ?></td>
                    <td><?php echo esc_html( $row->notes ); ?></td>
                    <td><?php if ( null !== $next ) : ?>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                            <input type="hidden" name="action" value="sparksprint_team_advance_commission">
                            <input type="hidden" name="commission_id" value="<?php echo esc_attr( $row->id ); ?>">
                            <input type="hidden" name="current_status" value="<?php echo esc_attr( $row->status ); ?>">
                            <?php wp_nonce_field( 'sparksprint_team_advance_commission_' . $row->id ); ?>
                            <?php if ( 'paid' === $next ) : ?><label><input type="checkbox" name="confirmed_paid" value="1" required> <?php esc_html_e( 'I confirm payment was completed outside this plugin.', 'sparksprint-team' ); ?></label><br><?php endif; ?>
                            <?php submit_button( 'approved' === $next ? __( 'Record approval', 'sparksprint-team' ) : __( 'Record paid (already paid elsewhere)', 'sparksprint-team' ), 'secondary', 'submit', false ); ?>
                        </form>
                        <?php else : esc_html_e( 'Final record', 'sparksprint-team' ); endif; ?></td>
                </tr><?php endforeach; ?></tbody>
            </table>
        </div>
        <?php
    }
}

register_activation_hook( __FILE__, array( 'SparkSprint_Team', 'install' ) );
SparkSprint_Team::boot();
