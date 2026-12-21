<?php
defined( 'ABSPATH' ) || exit;

/** Read-only per-document checklist. Never renders content or performs remote requests. */
final class SparkSprint_SEO_Editor_Sidebar {
    public static function boot() {
        add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ), 20, 2 );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
        add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'block_assets' ) );
        add_action( 'elementor/documents/register_controls', array( __CLASS__, 'elementor_controls' ) );
    }

    public static function allowed( $post ) {
        return $post instanceof WP_Post && in_array( $post->post_type, array( 'post', 'page', 'product' ), true )
            && current_user_can( 'edit_post', $post->ID );
    }

    public static function saved_data( $post ) {
        $id = (int) $post->ID;
        $title = SparkSprint_SEO::text_value( get_post_meta( $id, SparkSprint_SEO::TITLE, true ), 120 );
        $description = SparkSprint_SEO::text_value( get_post_meta( $id, SparkSprint_SEO::DESCRIPTION, true ) );
        $focus = SparkSprint_SEO::text_value( get_post_meta( $id, SparkSprint_SEO::FOCUS, true ), 160 );
        $canonical_raw = get_post_meta( $id, SparkSprint_SEO::CANONICAL, true );
        $builder = 'builder' === get_post_meta( $id, '_elementor_edit_mode', true ) || ! empty( get_post_meta( $id, '_elementor_data', true ) );
        $archive = (int) get_option( 'page_for_posts', 0 ) === $id || ( function_exists( 'wc_get_page_id' ) && (int) wc_get_page_id( 'shop' ) === $id );
        return array(
            'title' => '' !== $title ? $title : SparkSprint_SEO::text_value( $post->post_title, 320 ),
            'title_source' => '' !== $title ? 'Custom title' : 'Stored WordPress title; theme may append text',
            'description' => '' !== $description ? $description : SparkSprint_SEO::text_value( $post->post_excerpt ),
            'description_source' => '' !== $description ? 'Custom description' : 'Explicit excerpt fallback',
            'focus' => $focus,
            'slug' => str_replace( '-', ' ', rawurldecode( (string) $post->post_name ) ),
            'canonical' => SparkSprint_SEO::clean_url( $canonical_raw ),
            'canonical_raw' => $canonical_raw,
            'permalink' => SparkSprint_SEO::clean_url( get_permalink( $id ) ?: '' ),
            'eligible' => SparkSprint_SEO::bulk_eligible_page( $post ),
            'status' => $post->post_status,
            'site_public' => '0' !== (string) get_option( 'blog_public', '1' ),
            'competing' => SparkSprint_SEO::competing_seo(),
            'source' => $builder || $archive
                ? array( 'status' => 'not_measured', 'reason' => $builder ? 'Elementor rendered content is not available to this saved-content analysis. Open Website Audit for rendered checks.' : 'Generated archive; the stored page does not represent rendered content.' )
                : SparkSprint_SEO_Benchmarks::analyze_source( $post->post_content, wp_parse_url( home_url( '/' ), PHP_URL_HOST ), $focus ),
        );
    }

    /** Pure checklist; only pass/action rows affect score. Reviews and unknowns are separate. */
    public static function assess( $data ) {
        $rows = array();
        $add = static function ( $label, $status, $evidence, $action = '' ) use ( &$rows ) {
            $rows[] = array( 'label' => $label, 'status' => $status, 'evidence' => $evidence, 'action' => $action );
        };
        $len = SparkSprint_SEO_Benchmarks::characters( $data['title'] );
        $add( 'Search title', $len >= 30 && $len <= 60 ? 'pass' : 'action', $len . ' characters. ' . $data['title_source'], 'Write a unique descriptive title; 30–60 characters is an editorial target, not a Google limit.' );
        $len = SparkSprint_SEO_Benchmarks::characters( $data['description'] );
        $add( 'Search description', $len >= 120 && $len <= 160 ? 'pass' : 'action', $len . ' characters. ' . $data['description_source'], 'Write an accurate, distinct description; 120–160 characters is a practical editorial target.' );
        $focus = $data['focus'];
        if ( '' === $focus ) {
            $add( 'Focus phrase', 'review', 'No optional editorial focus phrase saved.', 'If useful, define one natural phrase in the existing SparkSprint SEO fields. Never stuff keywords.' );
        } else {
            $add( 'Focus phrase', 'pass', 'An editorial focus phrase is saved.' );
            foreach ( array( 'Search title' => $data['title'], 'Description' => $data['description'], 'URL slug' => $data['slug'] ) as $label => $value ) {
                $found = SparkSprint_SEO_Benchmarks::phrase_mentions( $value, $focus ) > 0;
                $add( 'Focus in ' . $label, $found ? 'pass' : 'review', $found ? 'Literal phrase found.' : 'Literal phrase not found.', 'Use naturally if relevant. Do not rename an existing URL solely for this check.' );
            }
        }
        if ( ! empty( $data['canonical_raw'] ) && '' === $data['canonical'] ) {
            $add( 'Canonical setting', 'action', 'Stored override is invalid.', 'Clear override or use an absolute valid HTTP(S) URL.' );
        } elseif ( '' !== $data['canonical'] ) {
            $add( 'Canonical setting', 'review', 'Valid configured override: ' . $data['canonical'], 'Confirm this page intentionally points to that preferred URL. Verify the live canonical in Website Audit.' );
        } else {
            $add( 'Canonical setting', '' !== $data['permalink'] ? 'pass' : 'unknown', 'WordPress default; rendered canonical not verified.', 'Verify the live canonical after publication.' );
        }
        $index_status = ! $data['site_public'] ? 'action' : ( $data['eligible'] ? 'pass' : 'review' );
        $index_evidence = ! $data['site_public'] ? 'Site discourages search engines.' : ( $data['eligible'] ? 'Eligible published public content by plugin rules.' : 'Not eligible under marketing-page rules: ' . $data['status'] . ' or protected/excluded page.' );
        $add( 'Indexing eligibility', $index_status, $index_evidence, 'Only index pages intended for public discovery. Live robots, noindex, and search-engine indexing are not verified here.' );
        $add( 'SEO ownership', $data['competing'] ? 'review' : 'pass', $data['competing'] ? 'Another SEO plugin detected; SparkSprint yields public metadata.' : 'No known competing SEO plugin detected.', 'Keep one source of public SEO metadata.' );
        $source = $data['source'];
        if ( 'measured' !== $source['status'] ) {
            foreach ( array( 'Headings', 'Internal links', 'Images and alt text', 'Focus in content' ) as $label ) {
                $add( $label, 'unknown', $source['reason'], 'Verify rendered output in Website Audit.' );
            }
        } else {
            $h = $source['headings'];
            $add( 'Headings', $h['h1'] > 1 ? 'action' : ( $h['h1'] === 1 ? 'pass' : 'review' ), $h['h1'] . ' H1; ' . $h['h2'] . ' H2 in saved HTML. Theme headings excluded.', 'Keep a clear main heading and logical subheadings; check actual rendered page.' );
            $add( 'Internal links', $source['internal_links'] > 0 ? 'pass' : 'review', $source['internal_links'] . ' internal; ' . $source['outbound_links'] . ' outbound links in saved HTML.', 'Add useful contextual links where appropriate. Link destinations were not fetched.' );
            $add( 'Images and alt text', $source['images'] === 0 ? 'review' : ( $source['alt_missing'] > 0 ? 'action' : 'pass' ), $source['images'] . ' images; ' . $source['alt_missing'] . ' missing alt attributes; ' . $source['alt_empty'] . ' empty alt attributes.', 'Describe meaningful images; keep intentional decorative alt empty. Review image purpose.' );
            $add( 'Focus in content', '' === $focus ? 'review' : ( $source['focus_in_content'] > 0 ? 'pass' : 'review' ), '' === $focus ? 'No focus phrase set.' : $source['focus_in_content'] . ' literal saved-content mentions.', 'Use relevant wording naturally; synonyms and intent are not measured.' );
        }
        $counts = array( 'pass' => 0, 'action' => 0, 'review' => 0, 'unknown' => 0 );
        foreach ( $rows as $row ) ++$counts[$row['status']];
        $measured = $counts['pass'] + $counts['action'];
        return array( 'rows' => $rows, 'counts' => $counts, 'measured' => $measured, 'score' => $measured ? (int) round( 100 * $counts['pass'] / $measured ) : null );
    }

    public static function add_box( $type, $post ) {
        if ( ! self::allowed( $post ) || ( function_exists( 'use_block_editor_for_post' ) && use_block_editor_for_post( $post ) ) ) return;
        add_meta_box( 'sparkseo-editor-checklist', 'SparkSprint SEO Checklist', array( __CLASS__, 'render' ), $type, 'side', 'high' );
    }

    public static function assets( $hook ) {
        if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) return;
        wp_enqueue_style( 'sparkseo-editor-checklist', plugins_url( 'assets/editor-sidebar.css', dirname( __DIR__ ) . '/sparksprint-seo.php' ), array(), SparkSprint_SEO::VERSION );
    }

    /**
     * Read saved Website Manager evidence only. Its v0.5.1 data has run-level timestamps
     * (not individual fetch times or content fingerprints); never claim freshness.
     */
    public static function rendered_evidence( $state, $id, $permalink, $modified ) {
        $unknown = array( 'status' => 'unknown', 'summary' => 'No matching measured rendered-page audit is available.' );
        if ( ! is_array( $state ) || ! $id || ! $permalink ) return $unknown;
        $row = $state['checked'][(string) $id] ?? null;
        if ( ! is_array( $row ) || ( $row['url'] ?? '' ) !== $permalink ) return $unknown;
        $start = is_string( $state['started'] ?? null ) ? strtotime( $state['started'] ) : false;
        $end = is_string( $state['updated'] ?? null ) ? strtotime( $state['updated'] ) : false;
        if ( false === $start || false === $end || $start > $end ) return $unknown;
        $last_mod = is_string( $modified ) ? strtotime( $modified . ' UTC' ) : false;
        $stale = false !== $last_mod && $last_mod >= $start;
        $stamp = gmdate( 'Y-m-d H:i', $start ) . ' to ' . gmdate( 'Y-m-d H:i', $end ) . ' UTC (audit run, not precise page fetch time).';
        $summary = 'Saved rendered HTML snapshot: ' . $stamp . ' ';
        $summary .= $stale ? 'Potentially stale: page modified at or after audit start. ' : 'Current freshness unverified; metadata or templates may have changed. ';
        $status = $stale ? 'stale' : 'historical';
        if ( 200 !== ( $row['status'] ?? null ) || ! is_array( $row['seo'] ?? null ) )
            return array( 'status' => $status, 'summary' => $summary . 'No successful HTTP 200 HTML analysis; run Website Audit again.' );
        $seo = $row['seo'];
        if ( ! is_int( $seo['h1'] ?? null ) || ! is_int( $seo['images'] ?? null ) || ! is_int( $seo['missing_alt'] ?? null )
            || ! is_int( $seo['blank_alt'] ?? null ) || ! is_bool( $seo['canonical'] ?? null ) || ! is_bool( $seo['noindex'] ?? null )
            || ! is_array( $seo['link_paths'] ?? null ) || (int) ( $row['bytes'] ?? 0 ) >= 1048576 )
            return array( 'status' => $status, 'summary' => $summary . 'Rendered HTML analysis incomplete; run Website Audit again.' );
        $summary .= sprintf(
            '%d H1 headings; %d images (%d missing alt, %d empty alt); %d distinct same-site link paths (maximum 150); canonical tag %s; noindex signal %s.',
            $seo['h1'], $seo['images'], $seo['missing_alt'], $seo['blank_alt'], count( $seo['link_paths'] ),
            $seo['canonical'] ? 'present' : 'missing or non-unique', $seo['noindex'] ? 'detected' : 'not detected'
        );
        return array( 'status' => $status, 'summary' => $summary );
    }

    /**
     * Supported Elementor Page Settings section; RAW_HTML is an editor-only UI control
     * with no stored value. Fail closed when the documented classes/methods are absent.
     */
    public static function elementor_controls( $document ) {
        if ( ! is_admin() || ! $document instanceof \Elementor\Core\DocumentTypes\PageBase
            || ! $document::get_property( 'has_elements' ) || ! is_callable( array( $document, 'get_main_id' ) )
            || ! defined( 'Elementor\Controls_Manager::RAW_HTML' ) || ! defined( 'Elementor\Controls_Manager::TAB_SETTINGS' ) ) return;
        $post = get_post( (int) $document->get_main_id() );
        if ( ! self::allowed( $post ) ) return;
        $report = self::editor_report( $post );
        $edit_url = get_edit_post_link( $post->ID, 'raw' );
        if ( ! $edit_url ) return;
        $html = '<p><strong>' . esc_html( null === $report['score'] ? 'Saved checklist: not measured' : 'Saved checklist: ' . $report['score'] . '/100 (' . $report['measured'] . ' scored checks)' ) . '</strong></p>';
        $html .= '<p>' . esc_html( $report['counts']['action'] . ' action; ' . $report['counts']['review'] . ' review; ' . $report['counts']['unknown'] . ' unknown. Saved data only, not live SEO rankings.' ) . '</p>';
        foreach ( $report['rows'] as $row ) {
            if ( 'action' === $row['status'] ) $html .= '<p><strong>' . esc_html( $row['label'] ) . '</strong>: ' . esc_html( $row['action'] ) . '</p>';
        }
        $html .= '<p>' . esc_html( $report['rendered']['summary'] ) . '</p>';
        $html .= '<p><strong>AI search visibility</strong><br>' . esc_html( $report['ai_search']['summary'] ) . '</p>';
        $html .= '<p>' . esc_html( $report['ai_search']['sitemap'] ) . '</p>';
        if ( current_user_can('manage_options') ) $html .= '<p><a href="' . esc_url(admin_url('options-general.php?page=sparksprint-seo#sparkseo-ai-search-visibility')) . '" target="_blank" rel="noopener noreferrer">AI search guidance and provider references</a></p>';
        // Use a separate tab to avoid navigating away from unsaved Elementor edits.
        $html .= '<p><a href="' . esc_url( $edit_url . '#sparkseo-meta' ) . '" target="_blank" rel="noopener noreferrer">Open WordPress SEO checklist &amp; metadata (new tab)</a></p>';
        foreach ( $report['links'] as $link ) {
            if ( $link['new_tab'] ) $html .= '<p><a href="' . esc_url( $link['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $link['label'] ) . '</a></p>';
        }
        $document->start_controls_section( 'sparkseo_document_checklist', array( 'label' => 'SparkSprint SEO Checklist', 'tab' => \Elementor\Controls_Manager::TAB_SETTINGS ) );
        $document->add_control( 'sparkseo_document_checklist_summary', array( 'type' => \Elementor\Controls_Manager::RAW_HTML, 'raw' => $html, 'show_label' => false ) );
        $document->end_controls_section();
    }

    private static function editor_report( $post ) {
        $report = self::assess( self::saved_data( $post ) );
        $report['ai_search'] = SparkSprint_SEO_AI_Search_Guidance::editor_summary();
        // Fragment points to the existing metadata box; never add a second save path.
        $report['rendered'] = array( 'status' => 'unknown', 'summary' => 'Rendered-page evidence unavailable here. Saved checklist is not a live audit.' );
        $report['links'] = array( array( 'url' => '#sparkseo-meta', 'label' => 'Edit this page’s SEO metadata', 'new_tab' => false ) );
        if ( class_exists( 'SparkSprint_Website_Manager' ) && current_user_can( 'manage_options' ) ) {
            $report['rendered'] = self::rendered_evidence( get_option( SparkSprint_Website_Manager::OPTION, array() ), $post->ID, get_permalink( $post->ID ), $post->post_modified_gmt );
            $report['links'][] = array(
                'url' => admin_url( 'tools.php?page=sparksprint-website-performance' ),
                'label' => 'Open rendered Website Audit (new tab)',
                'new_tab' => true,
            );
        }
        return $report;
    }

    public static function block_assets() {
        global $post;
        if ( ! self::allowed( $post ) ) return;
        wp_enqueue_script( 'sparkseo-editor-checklist', plugins_url( 'assets/editor-sidebar.js', dirname( __DIR__ ) . '/sparksprint-seo.php' ), array( 'wp-element', 'wp-plugins', 'wp-editor', 'wp-edit-post' ), SparkSprint_SEO::VERSION, true );
        wp_add_inline_script( 'sparkseo-editor-checklist', 'window.sparkseoSavedChecklist = ' . wp_json_encode( self::editor_report( $post ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
    }

    public static function render( $post ) {
        if ( ! self::allowed( $post ) ) return;
        $report = self::editor_report( $post );
        echo '<div class="sparkseo-editor-checklist"><p class="sparkseo-score">' . esc_html( null === $report['score'] ? 'Not measured' : $report['score'] . '/100' ) . '</p>';
        echo '<p><strong>Saved-content checklist</strong><br>' . esc_html( $report['measured'] . ' scored / ' . count( $report['rows'] ) . ' total checks' ) . '</p>';
        echo '<p>Editorial checklist only; not a ranking prediction. Save/update and reload to refresh. Edit values in the SparkSprint SEO metadata box.</p>';
        foreach ( $report['links'] as $link ) {
            echo '<p><a href="' . esc_url( $link['url'] ) . '"' . ( $link['new_tab'] ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . esc_html( $link['label'] ) . '</a></p>';
        }
        echo '<p><strong>Separate rendered audit evidence</strong><br>' . esc_html( $report['rendered']['summary'] ) . '</p><ul>';
        foreach ( $report['rows'] as $row ) {
            echo '<li class="sparkseo-check-' . esc_attr( $row['status'] ) . '"><strong>' . esc_html( ucfirst( $row['status'] ) . ' — ' . $row['label'] ) . '</strong><br>' . esc_html( $row['evidence'] );
            if ( 'pass' !== $row['status'] && $row['action'] ) echo '<p>' . esc_html( $row['action'] ) . '</p>';
            echo '</li>';
        }
        echo '</ul><details><summary><strong>AI search visibility</strong></summary><p>' . esc_html($report['ai_search']['summary']) . '</p><p>' . esc_html($report['ai_search']['sitemap']) . '</p>';
        if ( $report['ai_search']['audit_url'] ) echo '<p><a href="' . esc_url($report['ai_search']['audit_url']) . '" target="_blank" rel="noopener noreferrer">Review AI search crawler evidence</a></p>';
        echo SparkSprint_SEO_AI_Search_Guidance::providers_markup($report['ai_search']['providers']) . '</details></div>';
    }
}
