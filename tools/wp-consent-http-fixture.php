<?php
/** Disposable CI HTTP positive control for the official WP Consent API. Never packaged. */
if (PHP_SAPI !== 'cli-server' || getenv('GITHUB_ACTIONS') !== 'true' ||
    ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') { http_response_code(404); exit; }
$root = realpath((string)getenv('SS_CI_WP_ROOT'));
if (!$root || $root !== realpath(__DIR__) || !file_exists($root . '/wp-config.php')) { http_response_code(404); exit; }
define('SPARKSPRINT_SYNTHETIC_CI', true);
require $root . '/wp-load.php';
if (!function_exists('wp_has_consent') || !SSCM_Local::enabled()) { http_response_code(500); exit; }
// A cooperating synthetic service, not a real tracker. Check official API before setting an optional cookie.
$statistics = wp_has_consent('statistics');
$marketing = wp_has_consent('marketing');
if ($statistics) setcookie('sscm_ci_statistics', 'synthetic', ['expires'=>time()+60,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
if ($marketing) setcookie('sscm_ci_marketing', 'synthetic', ['expires'=>time()+60,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
header('Content-Type: application/json');
echo wp_json_encode(['statistics'=>$statistics,'marketing'=>$marketing,'functional'=>wp_has_consent('functional')]);
