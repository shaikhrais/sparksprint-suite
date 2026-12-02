<?php
/**
 * Plugin Name: SparkSprint Analytics
 * Description: Independent, consent-first Google Analytics 4 integration for reviewed public pages.
 * Version: 0.2.6
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * Text Domain: sparksprint-analytics
 */
defined( 'ABSPATH' ) || exit;

final class SparkSprint_Analytics {
    const VERSION = '0.2.6';
    const OPTION  = 'sparksprint_analytics_settings';
    const GROUP   = 'sparksprint_analytics_group';
    const SLUG    = 'sparksprint-analytics';

    public static function boot() {
        add_action( 'admin_init', array( __CLASS__, 'register' ) );
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 99 );
        add_action( 'wp_footer', array( __CLASS__, 'controls' ), 10 );
    }

    public static function valid_id( $value ) {
        return is_string( $value ) && (bool) preg_match( '/\AG-[A-Z0-9]{6,20}\z/D', $value );
    }

    public static function paths( $raw ) {
        if ( ! is_string( $raw ) ) {
            return array();
        }
        $paths = array();
        foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
            $path = trim( $line );
            // Only reviewed, public, static paths. Never accept query/hash patterns.
            if ( strlen( $path ) <= 200 && preg_match( '#\A/(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]*/?\z#D', $path ) && false === strpos( $path, '//' ) ) {
                $paths[] = $path;
            }
            if ( count( $paths ) >= 100 ) {
                break;
            }
        }
        return array_values( array_unique( $paths ) );
    }

    public static function settings() {
        $saved = get_option( self::OPTION, array() );
        if ( ! is_array( $saved ) ) {
            $saved = array();
        }
        return wp_parse_args( $saved, array(
            'measurement_id' => '',
            'enabled'        => 0,
            'reviewed'       => 0,
            'paths'          => '/',
        ) );
    }

    public static function active_conflicts() {
        $installed = (array) get_option( 'active_plugins', array() );
        if ( is_multisite() ) {
            $installed = array_merge( $installed, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
        }
        $known = array(
            'google-site-kit' => 'Site Kit by Google',
            'woocommerce-google-adwords-conversion-tracking-tag' => 'Pixel Manager for WooCommerce',
            'google-analytics-for-wordpress' => 'MonsterInsights',
            'duracelltomi-google-tag-manager' => 'GTM4WP',
            'ga-google-analytics' => 'GA Google Analytics',
        );
        $directories = array();
        foreach ( $installed as $basename ) {
            if ( is_string( $basename ) ) {
                $parts = explode( '/', $basename );
                $directories[] = $parts[0];
            }
        }
        return array_values( array_intersect_key( $known, array_flip( $directories ) ) );
    }

    public static function sanitize( $input ) {
        $input = is_array( $input ) ? $input : array();
        $id = isset( $input['measurement_id'] ) && is_string( $input['measurement_id'] ) ? trim( $input['measurement_id'] ) : '';
        $paths = self::paths( isset( $input['paths'] ) ? $input['paths'] : '' );
        $enabled = isset( $input['enabled'] ) && in_array( $input['enabled'], array( 1, '1', true ), true );
        $reviewed = isset( $input['reviewed'] ) && in_array( $input['reviewed'], array( 1, '1', true ), true );
        if ( $id && ! self::valid_id( $id ) ) {
            add_settings_error( self::OPTION, 'invalid_id', __( 'Enter a valid GA4 Measurement ID beginning with G-.', 'sparksprint-analytics' ) );
            $id = '';
        }
        if ( $enabled && ( ! self::valid_id( $id ) || ! $reviewed || empty( $paths ) || self::active_conflicts() ) ) {
            add_settings_error( self::OPTION, 'blocked', __( 'Analytics remains disabled until the ID, public-page allowlist, privacy review and independent tag-source checks are complete.', 'sparksprint-analytics' ) );
            $enabled = false;
        }
        return array(
            'measurement_id' => $id,
            'enabled'        => (int) $enabled,
            'reviewed'       => (int) $reviewed,
            'paths'          => implode( "\n", $paths ),
        );
    }

    public static function register() {
        register_setting( self::GROUP, self::OPTION, array(
            'type'              => 'array',
            'sanitize_callback' => array( __CLASS__, 'sanitize' ),
            'show_in_rest'      => false,
        ) );
    }

    public static function menu() {
        add_options_page(
            __( 'SparkSprint Analytics', 'sparksprint-analytics' ),
            __( 'SparkSprint Analytics', 'sparksprint-analytics' ),
            'manage_options',
            self::SLUG,
            array( __CLASS__, 'admin' )
        );
    }

    public static function admin() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to manage these settings.', 'sparksprint-analytics' ) );
        }
        $s = self::settings();
        $conflicts = self::active_conflicts();
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'SparkSprint Analytics', 'sparksprint-analytics' ); ?></h1>
            <p><?php esc_html_e( 'Use one Google Analytics tag source. This plugin loads the Google tag only after an affirmative visitor choice on reviewed public pages.', 'sparksprint-analytics' ); ?></p>
            <?php settings_errors( self::OPTION ); ?>
            <?php if ( $conflicts ) : ?>
                <div class="notice notice-warning"><p><?php echo esc_html( sprintf( __( 'Activation blocked: another known tag integration is active (%s). Review and deliberately migrate its configuration before enabling this plugin.', 'sparksprint-analytics' ), implode( ', ', $conflicts ) ) ); ?></p></div>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
                <?php settings_fields( self::GROUP ); ?>
                <table class="form-table">
                    <tr><th scope="row"><label for="ssga-id"><?php esc_html_e( 'GA4 Measurement ID', 'sparksprint-analytics' ); ?></label></th>
                        <td><input id="ssga-id" name="<?php echo esc_attr( self::OPTION ); ?>[measurement_id]" type="text" class="regular-text" value="<?php echo esc_attr( is_string( $s['measurement_id'] ) ? $s['measurement_id'] : '' ); ?>" placeholder="G-XXXXXXXXXX" maxlength="22" autocomplete="off" spellcheck="false"><p class="description"><?php esc_html_e( 'Choose the existing web stream in Google Analytics. This is not a secret or OAuth credential.', 'sparksprint-analytics' ); ?></p></td></tr>
                    <tr><th scope="row"><label for="ssga-paths"><?php esc_html_e( 'Reviewed public page paths', 'sparksprint-analytics' ); ?></label></th>
                        <td><textarea id="ssga-paths" name="<?php echo esc_attr( self::OPTION ); ?>[paths]" rows="6" cols="45"><?php echo esc_textarea( is_string( $s['paths'] ) ? $s['paths'] : '/' ); ?></textarea><p class="description"><?php esc_html_e( 'One static URL path per line, including the leading slash and matching trailing slash. Do not include private pages, forms with sensitive content, individual identifiers, checkout, account or search pages.', 'sparksprint-analytics' ); ?></p></td></tr>
                    <tr><th scope="row"><?php esc_html_e( 'Privacy review', 'sparksprint-analytics' ); ?></th>
                        <td><label><input type="checkbox" value="1" name="<?php echo esc_attr( self::OPTION ); ?>[reviewed]" <?php checked( 1, $s['reviewed'] ); ?>> <?php esc_html_e( 'I reviewed privacy disclosures, disabled GA4 Enhanced Measurement and advertising features, confirmed these paths are public and contain no personal data, and verified that no other Google tag source is active.', 'sparksprint-analytics' ); ?></label></td></tr>
                    <tr><th scope="row"><?php esc_html_e( 'Enable analytics', 'sparksprint-analytics' ); ?></th>
                        <td><label><input type="checkbox" value="1" name="<?php echo esc_attr( self::OPTION ); ?>[enabled]" <?php checked( 1, $s['enabled'] ); ?>> <?php esc_html_e( 'Allow consent-based measurement on reviewed public pages.', 'sparksprint-analytics' ); ?></label></td></tr>
                </table>
                <?php submit_button(); ?>
            </form>
            <p><?php esc_html_e( 'After saving, test in a private browser with developer network tools. Verify no Google requests before consent, one page view after consent, and no tracking after declining or withdrawing. This plugin does not replace a complete consent management system for other integrations.', 'sparksprint-analytics' ); ?></p>
        </div>
        <?php
    }

    private static function configured() {
        $s = self::settings();
        return ! empty( $s['enabled'] ) && ! empty( $s['reviewed'] ) && self::valid_id( $s['measurement_id'] )
            && ! empty( self::paths( $s['paths'] ) ) && ! self::active_conflicts() && is_ssl();
    }

    private static function visible() {
        return self::configured() && ! is_admin() && ! is_feed() && ! is_preview();
    }

    private static function eligible() {
        // Do not emit measurements for signed-in visitors, protected content or store transactions.
        if ( is_user_logged_in() || is_search() || is_404() || is_embed() || post_password_required()
            || ( function_exists( 'is_account_page' ) && is_account_page() )
            || ( function_exists( 'is_checkout' ) && is_checkout() )
            || ( function_exists( 'is_cart' ) && is_cart() ) ) {
            return false;
        }
        if ( ! ( is_front_page() || is_home() || is_page() ) ) {
            return false;
        }
        return ! is_singular() || 'publish' === get_post_status();
    }

    public static function assets() {
        if ( ! self::visible() ) {
            return;
        }
        wp_enqueue_style( 'sparksprint-analytics', plugins_url( 'assets/consent.css', __FILE__ ), array(), self::VERSION );
        wp_enqueue_script( 'sparksprint-analytics', plugins_url( 'assets/consent.js', __FILE__ ), array(), self::VERSION, true );
    }

    public static function controls() {
        if ( ! self::visible() ) {
            return;
        }
        $s = self::settings();
        $privacy = get_privacy_policy_url();
        ?>
        <section id="ssga-controls" class="ssga-controls" hidden
            data-id="<?php echo esc_attr( $s['measurement_id'] ); ?>"
            data-paths="<?php echo esc_attr( wp_json_encode( self::paths( $s['paths'] ) ) ); ?>"
            data-eligible="<?php echo esc_attr( self::eligible() ? '1' : '0' ); ?>"
            aria-label="<?php esc_attr_e( 'Analytics preferences', 'sparksprint-analytics' ); ?>">
            <div id="ssga-panel" class="ssga-panel" hidden>
                <h2><?php esc_html_e( 'Optional website analytics', 'sparksprint-analytics' ); ?></h2>
                <p><?php esc_html_e( 'With your permission, Google Analytics measures visits to selected public pages using cookies and device information. Google processes measurement data. Advertising personalization is disabled. You can decline or change your choice at any time.', 'sparksprint-analytics' ); ?></p>
                <?php if ( $privacy ) : ?><p><a href="<?php echo esc_url( $privacy ); ?>"><?php esc_html_e( 'Privacy policy', 'sparksprint-analytics' ); ?></a></p><?php endif; ?>
                <p id="ssga-status" role="status" aria-live="polite"></p>
                <div class="ssga-actions">
                    <button type="button" id="ssga-accept"><?php esc_html_e( 'Allow analytics', 'sparksprint-analytics' ); ?></button>
                    <button type="button" id="ssga-decline"><?php esc_html_e( 'Decline analytics', 'sparksprint-analytics' ); ?></button>
                </div>
            </div>
            <button type="button" id="ssga-settings" class="ssga-settings" aria-controls="ssga-panel" aria-expanded="false"><?php esc_html_e( 'Analytics preferences', 'sparksprint-analytics' ); ?></button>
        </section>
        <?php
    }
}

SparkSprint_Analytics::boot();

require_once __DIR__ . '/includes/sitekit-consent.php';
require_once __DIR__ . '/includes/elementor-leads.php';

