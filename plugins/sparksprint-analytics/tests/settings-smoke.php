<?php
/**
 * Standalone synthetic settings checks; no WordPress, database or network.
 * Run with: php tests/settings-smoke.php
 */
if ( 'cli' !== PHP_SAPI ) { exit; }
define( 'ABSPATH', __DIR__ );
$GLOBALS['opts'] = array();
$GLOBALS['network'] = array();
$GLOBALS['errors'] = array();
function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function get_option( $key, $default = false ) { return $GLOBALS['opts'][$key] ?? $default; }
function get_site_option( $key, $default = false ) { return $GLOBALS['network'][$key] ?? $default; }
function is_multisite() { return ! empty( $GLOBALS['network'] ); }
function wp_parse_args( $saved, $defaults ) { return array_merge( $defaults, $saved ); }
function __( $text, $domain = '' ) { return $text; }
function add_settings_error( ...$args ) { $GLOBALS['errors'][] = $args; }
require dirname( __DIR__ ) . '/sparksprint-analytics.php';

function expect( $result, $message ) {
    if ( ! $result ) {
        fwrite( STDERR, "FAIL: $message\n" );
        exit( 1 );
    }
    echo "PASS: $message\n";
}

expect( SparkSprint_Analytics::valid_id( 'G-ABC1234567' ), 'valid GA4 id accepted' );
foreach ( array( 'AW-123456789', 'GTM-ABC123', 'UA-123-4', 'G-<script>', 'G-ABC' ) as $invalid ) {
    expect( ! SparkSprint_Analytics::valid_id( $invalid ), 'invalid id rejected' );
}
expect( array( '/', '/services/' ) === SparkSprint_Analytics::paths( "/\n/services/\n/services/\n//bad\n/a?x=1\n/a#x\n/a/../b" ), 'static paths deduped and invalid paths rejected' );
$good = array( 'measurement_id' => 'G-ABC1234567', 'paths' => "/\n/services/", 'reviewed' => '1', 'enabled' => '1' );
expect( 0 === SparkSprint_Analytics::settings()['enabled'], 'disabled by default' );
expect( 1 === SparkSprint_Analytics::sanitize( $good )['enabled'], 'reviewed configuration accepted' );
$unreviewed = $good;
unset( $unreviewed['reviewed'] );
expect( 0 === SparkSprint_Analytics::sanitize( $unreviewed )['enabled'], 'missing privacy review blocks activation' );
$GLOBALS['opts']['active_plugins'] = array( 'google-site-kit/google-site-kit.php' );
expect( 0 === SparkSprint_Analytics::sanitize( $good )['enabled'], 'active Site Kit blocks activation' );
$GLOBALS['opts']['active_plugins'] = array();
$GLOBALS['network']['active_sitewide_plugins'] = array( 'google-site-kit/google-site-kit.php' => time() );
expect( 0 === SparkSprint_Analytics::sanitize( $good )['enabled'], 'network-active Site Kit blocks activation' );
expect( ! SparkSprint_SiteKit_Consent::enabled(), 'Site Kit consent bridge disabled when consent API unavailable' );
expect( 'existing' === SparkSprint_SiteKit_Consent::consent_type('existing'), 'disabled bridge leaves existing consent type untouched' );
echo "Synthetic settings checks complete. Full WordPress integration not tested.\n";


expect(SparkSprint_Elementor_Leads::route_map("website_contact|/contact-us/\nwebsite_audit|/free-website-seo-audit/\nwebsite_service|/social-media/")===['/contact-us/'=>'website_contact','/free-website-seo-audit/'=>'website_audit','/social-media/'=>'website_service'],'Exact public conversion routes accepted');
expect(SparkSprint_Elementor_Leads::route_map("website_contact|/contact-us/\nwebsite_audit|/contact-us/\nwebsite_service|/my-account/\nwebsite_service|/service/?email=x\nregistration|/register/")===[],'Ambiguous, private, query-bearing and unverified registration routes rejected');
$legacy=SparkSprint_Elementor_Leads::sanitize(['enabled'=>1,'widget'=>'old','path'=>'/contact-us/','audit_enabled'=>1,'meta_audit_enabled'=>1,'measurement_id'=>'G-ABC1234567','meta_pixel_id'=>'123456789']);
expect($legacy['transport']==='disabled' && $legacy['analytics_enabled']===0 && $legacy['marketing_enabled']===0,'Legacy flags cannot enable new conversion transport automatically');

function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
expect(SparkSprint_Elementor_Leads::same_origin_path('/contact-us/?utm_source=ads','https://fixture.invalid/')==='/contact-us/','WordPress nonce referer accepts exact site-root-relative route');
expect(SparkSprint_Elementor_Leads::same_origin_path('https://fixture.invalid/contact-us/','https://fixture.invalid/')==='/contact-us/','Absolute same-origin referer accepted');
foreach(['//evil.invalid/contact-us/','https://evil.invalid/contact-us/','http://fixture.invalid/contact-us/','contact-us/','https://fixture.invalid:444/contact-us/'] as $bad_ref)
    expect(SparkSprint_Elementor_Leads::same_origin_path($bad_ref,'https://fixture.invalid/')==='','Cross-origin/noncanonical referer rejected');

$GLOBALS['network'] = [];
$GLOBALS['opts']['active_plugins'] = ['facebook-for-woocommerce/facebook-for-woocommerce.php','microsoft-clarity/microsoft-clarity.php'];
expect(SparkSprint_Tracking_Ownership::conflicts('google')===[], 'non-Google sources do not change legacy Google-only inventory');
expect(SparkSprint_Tracking_Ownership::conflicts('gtm')===['Meta for WooCommerce','Microsoft Clarity'], 'central GTM inventory includes non-Google sources');
$GLOBALS['network']['active_sitewide_plugins'] = ['facebook-chat-plugin/facebook-chat-plugin.php'=>time()];
expect(SparkSprint_Tracking_Ownership::conflicts('gtm')===['Meta for WooCommerce','Microsoft Clarity','Facebook Chat'], 'central inventory includes network-active chat');

// Production-only reviewed source exceptions must fail closed on configuration drift.
define('SS_PROD_GTM_REVIEWED_SOURCES', true);
function wp_get_environment_type(){return $GLOBALS['env'] ?? 'production';}
function home_url($path){return 'https://'.($GLOBALS['host'] ?? 'sparksprint.ca').$path;}
function has_filter($hook,$callback){return $GLOBALS['pixel_filter'] ?? false;}
function apply_filters($hook,$value){return $GLOBALS['pixel_value'] ?? $value;}
$GLOBALS['network'] = [];
$GLOBALS['opts']['active_plugins']=['google-site-kit/google-site-kit.php','facebook-for-woocommerce/facebook-for-woocommerce.php'];
expect(count(SparkSprint_Tracking_Ownership::conflicts('gtm'))===2,'unverified source settings block GTM');
$GLOBALS['opts']['googlesitekit_analytics-4_settings']=['useSnippet'=>false];
$GLOBALS['opts']['googlesitekit_active_modules']=['site-verification','search-console','analytics-4','pagespeed-insights'];
$GLOBALS['opts']['googlesitekit_conversion_tracking']=['enabled'=>false];
$GLOBALS['pixel_filter']=PHP_INT_MAX; $GLOBALS['pixel_value']=false;
expect(SparkSprint_Tracking_Ownership::conflicts('gtm')===[],'reviewed reporting-only and explicitly suppressed sources accepted in production');
expect(SparkSprint_Tracking_Ownership::conflicts('google')===['Site Kit by Google'],'legacy Google mode stays blocked');
$GLOBALS['opts']['googlesitekit_active_modules'][]='adsense';
expect(SparkSprint_Tracking_Ownership::conflicts('gtm')===['Site Kit by Google'],'additional module blocks GTM');
array_pop($GLOBALS['opts']['googlesitekit_active_modules']);
$GLOBALS['pixel_value']=true;
expect(SparkSprint_Tracking_Ownership::conflicts('gtm')===['Meta for WooCommerce'],'filter output drift blocks GTM');
$GLOBALS['pixel_value']=false; $GLOBALS['env']='staging';
expect(count(SparkSprint_Tracking_Ownership::conflicts('gtm'))===2,'production exception cannot apply to staging');
