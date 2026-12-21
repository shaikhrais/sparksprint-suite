<?php
/** Pure editorial sidebar assessments (no WordPress database, network or renderer). */
define( 'ABSPATH', __DIR__ );
function add_action( ...$args ) {}
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
require dirname( __DIR__ ) . '/benchmarks.php';
require dirname( __DIR__ ) . '/includes/editor-seo-sidebar.php';
$checks = 0;
$assert = static function ( $result, $label ) use ( &$checks ) {
    if ( ! $result ) throw new RuntimeException( 'Editor sidebar: ' . $label );
    ++$checks;
};
$data = array(
    'title' => 'Local SEO for Hamilton small business',
    'title_source' => 'Custom title',
    'description' => str_repeat( 'SEO for Hamilton business. ', 5 ),
    'description_source' => 'Custom description',
    'focus' => 'SEO for Hamilton',
    'slug' => 'local seo for hamilton',
    'canonical_raw' => '', 'canonical' => '', 'permalink' => 'https://example.invalid/local/',
    'site_public' => true, 'eligible' => true, 'competing' => false, 'status' => 'publish',
    'source' => SparkSprint_SEO_Benchmarks::analyze_source(
        '<h1>SEO for Hamilton</h1><h2>Services</h2><h2>Contact</h2><p>SEO for Hamilton.</p>'
        . '<img src="a.jpg" alt=""><img src="b.jpg" alt="Sample">'
        . '<a href="/a">A</a><a href="/b">B</a><a href="https://other.invalid/">C</a>',
        'example.invalid', 'SEO for Hamilton'
    ),
);
$assert( $data['source']['status'] === 'measured' && $data['source']['focus_in_content'] === 2 && $data['source']['alt_empty'] === 1 && $data['source']['internal_links'] === 2, 'real benchmark array and source measurement' );
$good = SparkSprint_SEO_Editor_Sidebar::assess( $data );
$assert( $good['score'] === 100 && $good['counts']['action'] === 0, 'all scored editorial checks pass' );
$assert( $good['counts']['unknown'] === 0, 'measured static source' );
$data['title'] = '';
$data['site_public'] = false;
$data['source']['alt_missing'] = 1;
$bad = SparkSprint_SEO_Editor_Sidebar::assess( $data );
$assert( $bad['counts']['action'] === 3 && $bad['score'] < 100, 'missing title, discouraged indexing and missing alt lower checklist' );
$data['source'] = array( 'status' => 'not_measured', 'reason' => 'Elementor source not assessed' );
$data['focus'] = '';
$builder = SparkSprint_SEO_Editor_Sidebar::assess( $data );
$assert( $builder['counts']['unknown'] === 4, 'four unknown checks for builder source' );
$assert( $builder['measured'] === $builder['counts']['pass'] + $builder['counts']['action'], 'unknown and review excluded from score' );
$assert( count( $builder['rows'] ) === array_sum( $builder['counts'] ), 'all checks accounted for' );
$data['canonical_raw'] = 'javascript:example';
$invalid = SparkSprint_SEO_Editor_Sidebar::assess( $data );
$canonical = array_values( array_filter( $invalid['rows'], static function ( $r ) { return $r['label'] === 'Canonical setting'; } ) )[0];
$assert( $canonical['status'] === 'action', 'invalid canonical flagged' );
$data['canonical_raw'] = $data['canonical'] = 'https://example.invalid/other/';
$overridden = SparkSprint_SEO_Editor_Sidebar::assess( $data );
$canonical = array_values( array_filter( $overridden['rows'], static function ( $r ) { return $r['label'] === 'Canonical setting'; } ) )[0];
$assert( $canonical['status'] === 'review', 'valid explicit canonical requires intent review' );
$evidence_state = array( 'started' => '2026-11-28T00:00:00Z', 'updated' => '2026-11-28T00:10:00Z',
    'checked' => array( '42' => array( 'url' => 'https://example.invalid/local/', 'status' => 200, 'bytes' => 2000,
        'seo' => array( 'h1' => 1, 'images' => 4, 'missing_alt' => 1, 'blank_alt' => 2, 'canonical' => true, 'noindex' => false, 'link_paths' => array( '/one/', '/two/' ) ) ) ) );
$ev = SparkSprint_SEO_Editor_Sidebar::rendered_evidence( $evidence_state, 42, 'https://example.invalid/local/', '2026-11-27 00:00:00' );
$assert( $ev['status'] === 'historical' && strpos( $ev['summary'], '4 images' ) !== false && strpos( $ev['summary'], 'freshness unverified' ) !== false, 'matching historical measured audit' );
$ev = SparkSprint_SEO_Editor_Sidebar::rendered_evidence( $evidence_state, 42, 'https://example.invalid/local/', '2026-11-28 00:05:00' );
$assert( $ev['status'] === 'stale' && strpos( $ev['summary'], 'Potentially stale' ) !== false, 'modified within audit interval flagged' );
$ev = SparkSprint_SEO_Editor_Sidebar::rendered_evidence( $evidence_state, 42, 'https://example.invalid/new/', '2026-11-27 00:00:00' );
$assert( $ev['status'] === 'unknown', 'changed URL rejects evidence' );
$ev = SparkSprint_SEO_Editor_Sidebar::rendered_evidence( $evidence_state, 99, 'https://example.invalid/local/', '2026-11-27 00:00:00' );
$assert( $ev['status'] === 'unknown', 'different page ID rejects evidence' );
echo "SEO editor sidebar: $checks assertions passed.\n";
