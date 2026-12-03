<?php
define('ABSPATH',__DIR__);
define('SS_STAGE_GTM_ID','GTM-TEST1234');
define('SS_STAGE_GTM_REVIEWED',true);
define('SS_PROD_GTM_ID','GTM-P8FGFV2B');
define('SS_PROD_GTM_REVIEWED',true);
define('SS_PROD_GTM_PATHS',"/\n/contact-us/\n/register/\n/my-account/");
define('SS_STAGE_GTM_PATHS',"/\n/free-website-seo-audit/\n/wp-admin/\n/my-account/");
$host='ssstage.sparksprint.ca';$env='staging';$ssl=true;$conflicts=[];$active=[];$native=0;
function add_action(...$args){} function add_filter(...$args){}
function wp_get_environment_type(){global $env;return $env;}
function home_url($path){global $host;return 'https://'.$host.$path;}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function is_ssl(){global $ssl;return $ssl;}
function is_multisite(){return false;}
function get_option($key,$default=null){global $active;return $key==='active_plugins'?$active:$default;}
function wp_has_consent(){return false;} function wp_set_consent(){}
class SparkSprint_Analytics {
 static function active_conflicts(){global $conflicts;return $conflicts;}
 static function settings(){global $native;return ['enabled'=>$native];}
 static function paths($raw){return explode("\n",$raw);}
}
require __DIR__.'/../includes/sitekit-consent.php';
function check($expected,$actual,$message){if($expected!==$actual){fwrite(STDERR,"FAIL: $message\n");exit(1);}}
check('GTM-TEST1234',SparkSprint_SiteKit_Consent::staging_id(),'explicit staging');
check(true,SparkSprint_SiteKit_Consent::ready(),'independent of Site Kit');
check(['/','/free-website-seo-audit/'],SparkSprint_SiteKit_Consent::stage_paths(),'private routes excluded');
$host='sparksprint.ca';check('',SparkSprint_SiteKit_Consent::staging_id(),'production hostname blocked');
$host='ssstage.sparksprint.ca';$env='production';check('',SparkSprint_SiteKit_Consent::staging_id(),'environment mismatch blocked');
$env='staging';$ssl=false;check('',SparkSprint_SiteKit_Consent::staging_id(),'non-HTTPS blocked');
$ssl=true;$conflicts=['Site Kit by Google'];check('',SparkSprint_SiteKit_Consent::staging_id(),'parallel tag owner blocked');
$conflicts=[];$active=['facebook-for-woocommerce/facebook-for-woocommerce.php'];check('',SparkSprint_SiteKit_Consent::staging_id(),'parallel Meta plugin blocked');
$active=['facebook-messenger-customer-chat/facebook-messenger-customer-chat.php'];check('',SparkSprint_SiteKit_Consent::staging_id(),'parallel Facebook Chat integration blocked');
$active=[];$native=1;check('',SparkSprint_SiteKit_Consent::staging_id(),'native loader blocked');
$native=0;$host='sparksprint.ca';$env='production';
check('GTM-P8FGFV2B',SparkSprint_SiteKit_Consent::production_id(),'explicit production configuration');
check(['/','/contact-us/'],SparkSprint_SiteKit_Consent::production_paths(),'private and registration routes excluded');
$active=['facebook-for-woocommerce/facebook-for-woocommerce.php'];check('',SparkSprint_SiteKit_Consent::production_id(),'competing Meta integration blocked');
$active=['google-site-kit/google-site-kit.php'];check('',SparkSprint_SiteKit_Consent::production_id(),'competing Google integration blocked');
$active=[];
$conflicts=[];$host='ssstage.sparksprint.ca';check('',SparkSprint_SiteKit_Consent::production_id(),'staging cannot use production container');
echo "Staging and production GTM server-side isolation checks passed.\n";
