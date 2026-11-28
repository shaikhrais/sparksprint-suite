<?php
/**
 * Plugin Name: SparkSprint SEO & Local SEO
 * Description: Independent page-level metadata, canonical URLs, Open Graph and owner-confirmed LocalBusiness schema.
 * Version: 0.2.1
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 * Text Domain: sparksprint-seo
 */

defined( 'ABSPATH' ) || exit;

final class SparkSprint_SEO {
    const VERSION = '0.2.1';
    const TITLE = '_sparkseo_title';
    const SOCIAL_IMAGE = '_sparkseo_social_image';
    const BULK_PAGE_SIZE = 20;
    const DESCRIPTION = '_sparkseo_description';
    const CANONICAL = '_sparkseo_canonical';
    const SETTINGS = 'sparkseo_local_business';

    public static function boot() {
        add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
        add_action( 'admin_menu', array( __CLASS__, 'add_settings_page' ) );
        add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
        add_action( 'save_post', array( __CLASS__, 'save_meta' ), 10, 2 );
        add_action( 'admin_post_sparkseo_bulk_save', array( __CLASS__, 'handle_bulk_save' ) );
        add_filter( 'document_title_parts', array( __CLASS__, 'document_title_parts' ), 99 );
        add_filter( 'get_canonical_url', array( __CLASS__, 'canonical' ), 10, 2 );
        add_action( 'wp_head', array( __CLASS__, 'render_metadata' ), 8 );
        add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'sitemap_query_args' ), 10, 2 );
        add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'sitemap_provider' ), 10, 2 );
        add_shortcode( 'sparksprint_sitemap', array( __CLASS__, 'html_sitemap' ) );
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
        echo '<p><label for="sparkseo-title">' . esc_html__( 'Search title (optional)', 'sparksprint-seo' ) . '</label></p>';
        echo '<input class="widefat" id="sparkseo-title" name="sparkseo_title" maxlength="120" value="' . esc_attr( get_post_meta( $post->ID, self::TITLE, true ) ) . '">';
        echo '<p class="description">' . esc_html__( 'Leave blank to retain the WordPress title. Does not rename the page or change its URL.', 'sparksprint-seo' ) . '</p>';
        echo '<p><label for="sparkseo-description">' . esc_html__( 'Search description', 'sparksprint-seo' ) . '</label></p>';
        echo '<textarea class="widefat" rows="3" maxlength="320" id="sparkseo-description" name="sparkseo_description">' . esc_textarea( get_post_meta( $post->ID, self::DESCRIPTION, true ) ) . '</textarea>';
        echo '<p class="description">' . esc_html__( 'Write a unique, accurate description; about 150–160 characters is usually a practical length. Leave blank to use an explicit post excerpt, if present.', 'sparksprint-seo' ) . '</p>';
        echo '<p><label for="sparkseo-social-image">' . esc_html__( 'Social preview image URL (optional)', 'sparksprint-seo' ) . '</label></p>';
        echo '<input class="widefat" type="url" id="sparkseo-social-image" name="sparkseo_social_image" maxlength="2048" value="' . esc_attr( get_post_meta( $post->ID, self::SOCIAL_IMAGE, true ) ) . '">';
        echo '<p class="description">' . esc_html__( 'Use a public image you own or are licensed to use. Blank uses the featured image; no external fetch is made.', 'sparksprint-seo' ) . '</p>';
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
        foreach ( array( 'sparkseo_title' => self::TITLE, 'sparkseo_social_image' => self::SOCIAL_IMAGE ) as $field => $key ) {
            if ( ! isset( $_POST[$field] ) || ! is_string( $_POST[$field] ) ) {
                continue;
            }
            $raw = trim( wp_unslash( $_POST[$field] ) );
            $value = self::TITLE === $key ? self::text_value( $raw, 120 ) : self::clean_url( $raw );
            if ( '' === $raw ) {
                delete_post_meta( $post_id, $key );
            } elseif ( '' !== $value ) {
                update_post_meta( $post_id, $key, wp_slash( $value ) );
            }
        }
        if ( isset( $_POST['sparkseo_description'] ) && is_string( $_POST['sparkseo_description'] ) ) {
            $description = self::text_value( wp_unslash( $_POST['sparkseo_description'] ) );
            if ( '' === $description ) {
                delete_post_meta( $post_id, self::DESCRIPTION );
            } else {
                update_post_meta( $post_id, self::DESCRIPTION, wp_slash( $description ) );
            }
        }
        if ( isset( $_POST['sparkseo_canonical'] ) && is_string( $_POST['sparkseo_canonical'] ) ) {
            $raw = trim( wp_unslash( $_POST['sparkseo_canonical'] ) );
            $canonical = self::clean_url( $raw );
            if ( '' === $raw ) {
                delete_post_meta( $post_id, self::CANONICAL );
            } elseif ( '' !== $canonical ) {
                update_post_meta( $post_id, self::CANONICAL, wp_slash( $canonical ) );
            }
        }
    }

    private static function eligible_singular() {
        return is_singular() && ! is_preview() && ! is_feed() && ! is_404() && ! is_paged() && (int) get_query_var( 'page', 1 ) <= 1 && (int) get_query_var( 'cpage', 1 ) <= 1 && ! post_password_required() && 'publish' === get_post_status( get_queried_object_id() );
    }

    /** Modify the existing WordPress title, never emit a second title tag. */
    public static function document_title_parts( $parts ) {
        if ( self::competing_seo() || ! self::eligible_singular() || is_admin() || '0' === (string) get_option( 'blog_public', '1' ) ) {
            return $parts;
        }
        $title = self::text_value( get_post_meta( get_queried_object_id(), self::TITLE, true ), 120 );
        return '' === $title ? $parts : array( 'title' => $title );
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
        $out['clean_sitemap'] = isset( $input['clean_sitemap'] ) && $input['clean_sitemap'] === '1' ? 1 : ( ( $input['clean_sitemap'] ?? null ) === 1 ? 1 : 0 );
        $out['hide_author_sitemap'] = in_array( $input['hide_author_sitemap'] ?? null, array( 1, '1' ), true ) ? 1 : 0;
        return $out;
    }

    public static function add_settings_page() {
        add_options_page( __( 'SparkSprint Page Metadata', 'sparksprint-seo' ), __( 'SparkSprint Page Metadata', 'sparksprint-seo' ), 'manage_options', 'sparksprint-seo-pages', array( __CLASS__, 'render_bulk_page' ) );
        add_options_page( __( 'SparkSprint SEO', 'sparksprint-seo' ), __( 'SparkSprint SEO', 'sparksprint-seo' ), 'manage_options', 'sparksprint-seo', array( __CLASS__, 'render_settings_page' ) );
    }

    /** Exclude transactional/private pages from the editable public marketing-page batch. */
    public static function bulk_eligible_page( $post ) {
        if ( ! $post || 'page' !== $post->post_type || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
            return false;
        }
        if ( in_array( $post->post_name, array( 'cart', 'checkout', 'my-account', 'account', 'portal', 'staff', 'customer', 'ssstage' ), true ) ) {
            return false;
        }
        if ( function_exists( 'wc_get_page_id' ) ) {
            foreach ( array( 'cart', 'checkout', 'myaccount' ) as $name ) {
                if ( (int) $post->ID === (int) wc_get_page_id( $name ) ) return false;
            }
        }
        return true;
    }


    public static function excluded_page_ids() {
        $ids = array();
        foreach ( array( 'cart', 'checkout', 'my-account', 'account', 'portal', 'staff', 'customer', 'ssstage' ) as $slug ) {
            $page = get_page_by_path( $slug, OBJECT, 'page' );
            if ( $page ) $ids[] = (int) $page->ID;
        }
        if ( function_exists( 'wc_get_page_id' ) ) {
            foreach ( array( 'cart', 'checkout', 'myaccount' ) as $name ) {
                $id = (int) wc_get_page_id( $name );
                if ( $id > 0 ) $ids[] = $id;
            }
        }
        return array_values( array_unique( $ids ) );
    }

    public static function sitemap_query_args( $args, $post_type ) {
        $options = self::sanitize_settings( get_option( self::SETTINGS, array() ) );
        if ( self::competing_seo() || empty( $options['clean_sitemap'] ) || 'page' !== $post_type ) return $args;
        $args['post__not_in'] = array_values( array_unique( array_merge( array_map( 'intval', (array) ( $args['post__not_in'] ?? array() ) ), self::excluded_page_ids() ) ) );
        $args['has_password'] = false;
        return $args;
    }

    public static function sitemap_provider( $provider, $name ) {
        $options = self::sanitize_settings( get_option( self::SETTINGS, array() ) );
        return ! self::competing_seo() && ! empty( $options['hide_author_sitemap'] ) && 'users' === $name ? false : $provider;
    }

    public static function html_sitemap() {
        if ( '0' === (string) get_option( 'blog_public', '1' ) ) return '';
        $pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => 200, 'has_password' => false, 'orderby' => 'title', 'order' => 'ASC', 'post__not_in' => self::excluded_page_ids() ) );
        $html = '<nav aria-label="Public page directory"><ul>';
        foreach ( $pages as $page ) {
            if ( ! self::bulk_eligible_page( $page ) ) continue;
            $url = get_permalink( $page );
            if ( ! $url ) continue;
            $html .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( get_the_title( $page ) ) . '</a></li>';
        }
        $html .= '</ul></nav>';
        return $html;
    }

    private static function bulk_values( $id ) {
        $values = array();
        foreach ( array( 'title' => self::TITLE, 'description' => self::DESCRIPTION, 'image' => self::SOCIAL_IMAGE ) as $field => $key ) {
            $value = get_post_meta( $id, $key, true );
            $values[$field] = is_string( $value ) ? $value : '';
        }
        return $values;
    }

    public static function metadata_hash( $id ) {
        return hash( 'sha256', wp_json_encode( self::bulk_values( $id ) ) );
    }

    public static function render_bulk_page() {
        if ( ! current_user_can( 'manage_options' ) ) return;
        $page = isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? max( 1, min( 10000, absint( $_GET['paged'] ) ) ) : 1;
        $posts = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'posts_per_page' => self::BULK_PAGE_SIZE + 1, 'offset' => ( $page - 1 ) * self::BULK_PAGE_SIZE, 'orderby' => array( 'title' => 'ASC', 'ID' => 'ASC' ), 'order' => 'ASC', 'has_password' => false ) );
        echo '<div class="wrap"><h1>' . esc_html__( 'Page metadata', 'sparksprint-seo' ) . '</h1>';
        echo '<p>' . esc_html__( 'Check only the rows you intend to save. Existing manual values are shown. A blank field on a checked row clears that override; unchecked rows and records modified since this form opened are not changed. Review each description and image before saving. No fields are populated automatically.', 'sparksprint-seo' ) . '</p>';
        if ( self::competing_seo() || self::competing_social() ) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Another SEO or social preview provider is detected. Affected public SparkSprint output is suppressed; saved values remain available. Verify live HTML after any provider change.', 'sparksprint-seo' ) . '</p></div>';
        }
        if ( isset( $_GET['saved'], $_GET['skipped'] ) && is_scalar( $_GET['saved'] ) && is_scalar( $_GET['skipped'] ) ) {
            echo '<p role="status">' . esc_html( sprintf( 'Selected rows accepted: %d. Rejected or stale rows: %d.', absint( $_GET['saved'] ), absint( $_GET['skipped'] ) ) ) . '</p>';
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sparkseo_bulk_save"><input type="hidden" name="paged" value="' . esc_attr( $page ) . '">';
        wp_nonce_field( 'sparkseo_bulk_save', 'sparkseo_bulk_nonce' );
        echo '<table class="widefat striped"><thead><tr><th scope="col">Save?</th><th scope="col">Page</th><th scope="col">Search title</th><th scope="col">Search description</th><th scope="col">Social image URL</th></tr></thead><tbody>';
        foreach ( array_slice( $posts, 0, self::BULK_PAGE_SIZE ) as $post ) {
            $id = (int) $post->ID;
            if ( ! self::bulk_eligible_page( $post ) || ! current_user_can( 'edit_post', $id ) ) continue;
            $values = self::bulk_values( $id );
            $field = 'rows[' . $id . ']';
            echo '<tr><td><label><input type="checkbox" name="' . esc_attr( $field . '[apply]' ) . '" value="1"> Save</label><input type="hidden" name="' . esc_attr( $field . '[hash]' ) . '" value="' . esc_attr( self::metadata_hash( $id ) ) . '"></td>';
            echo '<th scope="row"><a href="' . esc_url( get_edit_post_link( $id, 'raw' ) ) . '">' . esc_html( $post->post_title ) . '</a><br><a href="' . esc_url( get_permalink( $id ) ) . '">View page</a></th>';
            echo '<td><input class="widefat" aria-label="Search title for page ' . esc_attr( $id ) . '" name="' . esc_attr( $field . '[title]' ) . '" maxlength="120" value="' . esc_attr( $values['title'] ) . '"></td>';
            echo '<td><textarea class="widefat" aria-label="Search description for page ' . esc_attr( $id ) . '" name="' . esc_attr( $field . '[description]' ) . '" maxlength="320" rows="3">' . esc_textarea( $values['description'] ) . '</textarea></td>';
            echo '<td><input class="widefat" aria-label="Social image URL for page ' . esc_attr( $id ) . '" type="url" name="' . esc_attr( $field . '[image]' ) . '" maxlength="2048" value="' . esc_attr( $values['image'] ) . '"></td></tr>';
        }
        echo '</tbody></table>';
        submit_button( 'Save selected metadata rows' );
        echo '</form><p>';
        if ( $page > 1 ) echo '<a href="' . esc_url( add_query_arg( 'paged', $page - 1, admin_url( 'options-general.php?page=sparksprint-seo-pages' ) ) ) . '">Previous page</a> ';
        if ( count( $posts ) > self::BULK_PAGE_SIZE ) echo '<a href="' . esc_url( add_query_arg( 'paged', $page + 1, admin_url( 'options-general.php?page=sparksprint-seo-pages' ) ) ) . '">Next page</a>';
        echo '</p></div>';
    }

    /** Caller must provide unslashed data; only explicitly selected, unchanged rows are accepted. */
    public static function save_bulk_rows( $rows ) {
        $result = array( 'saved' => 0, 'skipped' => 0 );
        if ( ! current_user_can( 'manage_options' ) || ! is_array( $rows ) ) return $result;
        foreach ( array_slice( $rows, 0, self::BULK_PAGE_SIZE, true ) as $raw_id => $row ) {
            if ( ! is_array( $row ) || '1' !== ( $row['apply'] ?? null ) ) continue;
            $id = ctype_digit( (string) $raw_id ) ? (int) $raw_id : 0;
            if ( ! $id || ! current_user_can( 'edit_post', $id ) || ! self::bulk_eligible_page( get_post( $id ) ) || ! is_string( $row['hash'] ?? null ) || ! hash_equals( self::metadata_hash( $id ), $row['hash'] ) ) {
                ++$result['skipped']; continue;
            }
            if ( ! is_string( $row['title'] ?? null ) || ! is_string( $row['description'] ?? null ) || ! is_string( $row['image'] ?? null ) ) {
                ++$result['skipped']; continue;
            }
            $image = self::clean_url( $row['image'] );
            if ( '' !== trim( $row['image'] ) && '' === $image ) {
                ++$result['skipped']; continue;
            }
            $values = array( self::TITLE => self::text_value( $row['title'], 120 ), self::DESCRIPTION => self::text_value( $row['description'] ), self::SOCIAL_IMAGE => $image );
            $persisted = true;
            foreach ( $values as $key => $value ) {
                // No write if already equal. Verify persistence rather than reporting attempted writes.
                if ( $value === get_post_meta( $id, $key, true ) ) continue;
                if ( '' === $value ) delete_post_meta( $id, $key );
                else update_post_meta( $id, $key, wp_slash( $value ) );
                if ( $value !== get_post_meta( $id, $key, true ) ) $persisted = false;
            }
            if ( $persisted ) ++$result['saved'];
            else ++$result['skipped'];
        }
        return $result;
    }

    public static function handle_bulk_save() {
        if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Permission required.', '', array( 'response' => 403 ) );
        check_admin_referer( 'sparkseo_bulk_save', 'sparkseo_bulk_nonce' );
        $rows = isset( $_POST['rows'] ) && is_array( $_POST['rows'] ) ? wp_unslash( $_POST['rows'] ) : array();
        $result = self::save_bulk_rows( $rows );
        $result['paged'] = isset( $_POST['paged'] ) && is_scalar( $_POST['paged'] ) ? max( 1, min( 10000, absint( $_POST['paged'] ) ) ) : 1;
        wp_safe_redirect( add_query_arg( $result, admin_url( 'options-general.php?page=sparksprint-seo-pages' ) ) );
        exit;
    }

    public static function render_settings_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $options = self::sanitize_settings( get_option( self::SETTINGS, array() ) );
        echo '<div class="wrap"><h1>' . esc_html__( 'SparkSprint SEO & Local SEO', 'sparksprint-seo' ) . '</h1>';
        echo '<p><a href="' . esc_url( admin_url( 'options-general.php?page=sparksprint-seo-pages' ) ) . '">Bulk edit published page metadata</a></p>';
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
        echo '<tr><th scope="row">Sitemap directory</th><td><label><input type="checkbox" name="' . esc_attr( self::SETTINGS ) . '[clean_sitemap]" value="1" ' . checked( 1, $options['clean_sitemap'] ?? 0, false ) . '> Exclude login, transactional and password-protected pages from native page sitemap</label><br><label><input type="checkbox" name="' . esc_attr( self::SETTINGS ) . '[hide_author_sitemap]" value="1" ' . checked( 1, $options['hide_author_sitemap'] ?? 0, false ) . '> Exclude native author sitemap after review</label><p>Place [sparksprint_sitemap] in an approved public Sitemap page. These settings do not remove pages or replace access control or noindex.</p></td></tr>';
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
                $title = self::text_value( get_post_meta( $post_id, self::TITLE, true ), 120 );
                self::render_og( 'og:title', '' !== $title ? $title : self::text_value( wp_specialchars_decode( wp_get_document_title(), ENT_QUOTES ) ) );
                self::render_og( 'og:description', $description );
                self::render_og( 'og:type', is_singular( 'post' ) ? 'article' : 'website' );
                self::render_og( 'og:url', self::clean_url( wp_get_canonical_url( $post_id ) ?: '' ) );
                $image = self::clean_url( get_post_meta( $post_id, self::SOCIAL_IMAGE, true ) );
                self::render_og( 'og:image', '' !== $image ? $image : self::clean_url( get_the_post_thumbnail_url( $post_id, 'full' ) ?: '' ) );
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
