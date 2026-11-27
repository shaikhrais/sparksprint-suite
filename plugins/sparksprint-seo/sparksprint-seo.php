<?php
/**
 * Plugin Name: SparkSprint SEO & Local SEO
 * Description: Independent page-level metadata, canonical URLs, Open Graph and owner-confirmed LocalBusiness schema.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 * Text Domain: sparksprint-seo
 */

defined( 'ABSPATH' ) || exit;

final class SparkSprint_SEO {
    const VERSION = '0.1.0';
    const DESCRIPTION = '_sparkseo_description';
    const CANONICAL = '_sparkseo_canonical';
    const SETTINGS = 'sparkseo_local_business';

    public static function boot() {
        add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
        add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ) );
        add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
        add_action( 'save_post', array( __CLASS__, 'save_meta' ), 10, 2 );
        add_filter( 'get_canonical_url', array( __CLASS__, 'canonical' ), 10, 2 );
        add_action( 'wp_head', array( __CLASS__, 'render_metadata' ), 8 );
    }

    private static function active_plugin_paths() {
        $paths = (array) get_option( 'active_plugins', array() );
        if ( is_multisite() ) {
            $paths = array_merge( $paths, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
        }
        return $paths;
    }

    public static function competing_seo() {
        foreach ( array( 'WPSEO_VERSION', 'RANK_MATH_VERSION', 'AIOSEO_VERSION', 'SEOPRESS_VERSION', 'THE_SEO_FRAMEWORK_VERSION', 'SLIM_SEO_VER' ) as $constant ) {
            if ( defined( $constant ) ) {
                return true;
            }
        }
        foreach ( self::active_plugin_paths() as $path ) {
            $directory = strtok( (string) $path, '/' );
            if ( in_array( $directory, array( 'wordpress-seo', 'wordpress-seo-premium', 'seo-by-rank-math', 'seo-by-rank-math-pro', 'all-in-one-seo-pack', 'all-in-one-seo-pack-pro', 'wp-seopress', 'wp-seopress-pro', 'autodescription', 'the-seo-framework', 'slim-seo', 'smartcrawl-seo', 'squirrly-seo' ), true ) ) {
                return true;
            }
        }
        return false;
    }

    private static function competing_social() {
        if ( defined( 'JETPACK__VERSION' ) ) {
            return true;
        }
        foreach ( self::active_plugin_paths() as $path ) {
            if ( in_array( strtok( (string) $path, '/' ), array( 'jetpack', 'wp-open-graph', 'open-graph-protocol-framework' ), true ) ) {
                return true;
            }
        }
        return false;
    }

    public static function text_value( $value, $limit = 320 ) {
        if ( ! is_scalar( $value ) ) {
            return '';
        }
        $value = sanitize_text_field( (string) $value );
        return wp_html_excerpt( $value, $limit, '' );
    }

    /**
     * Accept absolute HTTP(S) URLs only. These values are never fetched.
     * Reject credentials and fragments; do not silently canonicalize them.
     */
    public static function clean_url( $value ) {
        if ( ! is_string( $value ) ) {
            return '';
        }
        $value = trim( $value );
        if ( '' === $value || strlen( $value ) > 2048 || preg_match( '/[\x00-\x20\x7f]/', $value ) ) {
            return '';
        }
        $parts = wp_parse_url( $value );
        if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['fragment'] ) ) {
            return '';
        }
        return esc_url_raw( $value, array( 'http', 'https' ) );
    }

    public static function add_meta_boxes() {
        foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
            if ( 'attachment' !== $type ) {
                add_meta_box( 'sparkseo-meta', __( 'SparkSprint SEO', 'sparksprint-seo' ), array( __CLASS__, 'render_meta_box' ), $type, 'normal', 'default', array( '__block_editor_compatible_meta_box' => true ) );
            }
        }
    }

    public static function render_meta_box( $post ) {
        wp_nonce_field( 'sparkseo_save_' . $post->ID, 'sparkseo_nonce' );
        if ( self::competing_seo() ) {
            echo '<p><strong>' . esc_html__( 'Another SEO plugin is active. SparkSprint will not output public metadata until it is disabled.', 'sparksprint-seo' ) . '</strong></p>';
        }
        echo '<p><label for="sparkseo-description">' . esc_html__( 'Search description', 'sparksprint-seo' ) . '</label></p>';
        echo '<textarea class="widefat" rows="3" maxlength="320" id="sparkseo-description" name="sparkseo_description">' . esc_textarea( get_post_meta( $post->ID, self::DESCRIPTION, true ) ) . '</textarea>';
        echo '<p class="description">' . esc_html__( 'Write a unique, accurate description; about 150–160 characters is usually a practical length. Leave blank to use an explicit post excerpt, if present.', 'sparksprint-seo' ) . '</p>';
        echo '<p><label for="sparkseo-canonical">' . esc_html__( 'Canonical URL (optional)', 'sparksprint-seo' ) . '</label></p>';
        echo '<input class="widefat" type="url" id="sparkseo-canonical" name="sparkseo_canonical" value="' . esc_attr( get_post_meta( $post->ID, self::CANONICAL, true ) ) . '">';
        echo '<p class="description">' . esc_html__( 'Use an absolute HTTP(S) URL without a fragment only when this content should point to another canonical page. Otherwise leave it blank to preserve the WordPress default.', 'sparksprint-seo' ) . '</p>';
    }

    public static function save_meta( $post_id, $post ) {
        if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || ! is_post_type_viewable( $post->post_type ) || 'attachment' === $post->post_type ) {
            return;
        }
        if ( ! isset( $_POST['sparkseo_nonce'] ) || ! is_string( $_POST['sparkseo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sparkseo_nonce'] ) ), 'sparkseo_save_' . $post_id ) ) {
            return;
        }
        if ( isset( $_POST['sparkseo_description'] ) && is_string( $_POST['sparkseo_description'] ) ) {
            $description = self::text_value( wp_unslash( $_POST['sparkseo_description'] ) );
            if ( '' === $description ) {
                delete_post_meta( $post_id, self::DESCRIPTION );
            } else {
                update_post_meta( $post_id, self::DESCRIPTION, $description );
            }
        }
        if ( isset( $_POST['sparkseo_canonical'] ) && is_string( $_POST['sparkseo_canonical'] ) ) {
            $raw = trim( wp_unslash( $_POST['sparkseo_canonical'] ) );
            $canonical = self::clean_url( $raw );
            if ( '' === $raw ) {
                delete_post_meta( $post_id, self::CANONICAL );
            } elseif ( '' !== $canonical ) {
                update_post_meta( $post_id, self::CANONICAL, $canonical );
            }
        }
    }

    private static function eligible_singular() {
        return is_singular() && ! is_preview() && ! is_feed() && ! is_404() && ! is_paged() && (int) get_query_var( 'page', 1 ) <= 1 && (int) get_query_var( 'cpage', 1 ) <= 1 && ! post_password_required() && 'publish' === get_post_status( get_queried_object_id() );
    }

    public static function canonical( $url, $post ) {
        if ( self::competing_seo() || ! self::eligible_singular() || ! is_object( $post ) || (int) $post->ID !== (int) get_queried_object_id() ) {
            return $url;
        }
        $override = self::clean_url( get_post_meta( $post->ID, self::CANONICAL, true ) );
        return '' !== $override ? $override : $url;
    }

    public static function register_settings() {
        register_setting( 'sparkseo_settings', self::SETTINGS, array( 'type' => 'array', 'default' => array(), 'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ) ) );
    }

    public static function sanitize_settings( $input ) {
        $out = array();
        if ( ! is_array( $input ) ) {
            return $out;
        }
        $out['enabled'] = isset( $input['enabled'] ) && is_scalar( $input['enabled'] ) && '1' === (string) $input['enabled'] ? 1 : 0;
        $out['confirmed'] = isset( $input['confirmed'] ) && is_scalar( $input['confirmed'] ) && '1' === (string) $input['confirmed'] ? 1 : 0;
        foreach ( array( 'name', 'telephone', 'street', 'locality', 'region', 'postal' ) as $key ) {
            $out[$key] = self::text_value( $input[$key] ?? '', 200 );
        }
        $out['country'] = strtoupper( self::text_value( $input['country'] ?? '', 2 ) );
        if ( ! preg_match( '/^[A-Z]{2}$/', $out['country'] ) ) {
            $out['country'] = '';
        }
        $out['url'] = self::clean_url( $input['url'] ?? '' );
        return $out;
    }

    public static function add_settings_page() {
        add_options_page( __( 'SparkSprint SEO', 'sparksprint-seo' ), __( 'SparkSprint SEO', 'sparksprint-seo' ), 'manage_options', 'sparksprint-seo', array( __CLASS__, 'render_settings_page' ) );
    }

    public static function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $options = self::sanitize_settings( get_option( self::SETTINGS, array() ) );
        echo '<div class="wrap"><h1>' . esc_html__( 'SparkSprint SEO & Local SEO', 'sparksprint-seo' ) . '</h1>';
        echo '<p>' . esc_html__( 'Page metadata is edited on each page or post. LocalBusiness structured data is optional and only appears on the main public homepage.', 'sparksprint-seo' ) . '</p>';
        if ( self::competing_seo() ) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Another SEO plugin is active. Public SparkSprint SEO output is suppressed to avoid duplicate metadata.', 'sparksprint-seo' ) . '</p></div>';
        }
        echo '<p>' . esc_html__( 'Only enter information you have verified and intend to publish. An address is optional; leave it empty rather than inventing one.', 'sparksprint-seo' ) . '</p>';
        echo '<form method="post" action="options.php">';
        settings_fields( 'sparkseo_settings' );
        echo '<table class="form-table" role="presentation">';
        foreach ( array( 'name' => 'Verified business name', 'url' => 'Verified website URL', 'telephone' => 'Public business telephone', 'street' => 'Public street address', 'locality' => 'City', 'region' => 'Province or region', 'postal' => 'Postal code', 'country' => 'Two-letter country code' ) as $key => $label ) {
            echo '<tr><th scope="row"><label for="sparkseo-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input id="sparkseo-' . esc_attr( $key ) . '" class="regular-text" type="' . ( 'url' === $key ? 'url' : 'text' ) . '" name="' . esc_attr( self::SETTINGS . '[' . $key . ']' ) . '" value="' . esc_attr( $options[$key] ?? '' ) . '"></td></tr>';
        }
        echo '<tr><th scope="row">' . esc_html__( 'Publish structured data', 'sparksprint-seo' ) . '</th><td><label><input type="checkbox" name="' . esc_attr( self::SETTINGS ) . '[enabled]" value="1" ' . checked( 1, $options['enabled'] ?? 0, false ) . '> ' . esc_html__( 'Enable on the homepage', 'sparksprint-seo' ) . '</label><br><label><input type="checkbox" name="' . esc_attr( self::SETTINGS ) . '[confirmed]" value="1" ' . checked( 1, $options['confirmed'] ?? 0, false ) . '> ' . esc_html__( 'I confirm these details are accurate and may be published', 'sparksprint-seo' ) . '</label></td></tr>';
        echo '</table>';
        submit_button();
        echo '</form></div>';
    }

    public static function local_business_schema( $options ) {
        $options = self::sanitize_settings( $options );
        if ( empty( $options['enabled'] ) || empty( $options['confirmed'] ) || empty( $options['name'] ) ) {
            return array();
        }
        $schema = array( '@context' => 'https://schema.org', '@type' => 'LocalBusiness', 'name' => $options['name'] );
        if ( ! empty( $options['url'] ) ) {
            $schema['url'] = $options['url'];
        }
        if ( ! empty( $options['telephone'] ) ) {
            $schema['telephone'] = $options['telephone'];
        }
        // Emit an address only when the owner supplies all required public fields.
        if ( ! empty( $options['street'] ) && ! empty( $options['locality'] ) && ! empty( $options['region'] ) && ! empty( $options['postal'] ) && ! empty( $options['country'] ) ) {
            $schema['address'] = array(
                '@type' => 'PostalAddress',
                'streetAddress' => $options['street'],
                'addressLocality' => $options['locality'],
                'addressRegion' => $options['region'],
                'postalCode' => $options['postal'],
                'addressCountry' => $options['country'],
            );
        }
        return $schema;
    }

    private static function render_og( $name, $value ) {
        if ( '' !== $value ) {
            echo '<meta property="' . esc_attr( $name ) . '" content="' . esc_attr( $value ) . '" />' . "\n";
        }
    }

    public static function render_metadata() {
        if ( self::competing_seo() || is_admin() || is_feed() || is_preview() || is_404() || is_search() || '0' === (string) get_option( 'blog_public', '1' ) ) {
            return;
        }
        if ( self::eligible_singular() ) {
            $post_id = get_queried_object_id();
            $description = self::text_value( get_post_meta( $post_id, self::DESCRIPTION, true ) );
            if ( '' === $description ) {
                $description = self::text_value( get_post_field( 'post_excerpt', $post_id ) );
            }
            if ( '' !== $description ) {
                echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
            }
            if ( ! self::competing_social() ) {
                self::render_og( 'og:title', self::text_value( wp_get_document_title() ) );
                self::render_og( 'og:description', $description );
                self::render_og( 'og:type', is_singular( 'post' ) ? 'article' : 'website' );
                self::render_og( 'og:url', self::clean_url( wp_get_canonical_url( $post_id ) ?: '' ) );
                self::render_og( 'og:image', self::clean_url( get_the_post_thumbnail_url( $post_id, 'full' ) ?: '' ) );
                self::render_og( 'og:site_name', self::text_value( get_bloginfo( 'name' ) ) );
            }
        }
        if ( is_front_page() && ! is_paged() && ( ! is_singular() || self::eligible_singular() ) ) {
            $schema = self::local_business_schema( get_option( self::SETTINGS, array() ) );
            if ( ! empty( $schema ) ) {
                echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script>' . "\n";
            }
        }
    }
}
SparkSprint_SEO::boot();
