<?php
/**
 * Reversible WPCode Run Everywhere snippet 744 for the production GTM cutover.
 * Installed Meta for WooCommerce 3.7.9 checks this vendor filter before
 * constructing the event tracker and installing browser and CAPI hooks.
 * Do not disable product catalog sync. Runtime/provider verification required.
 */
if (!defined('ABSPATH')) { exit; }
add_filter( 'facebook_for_woocommerce_integration_pixel_enabled', '__return_false', PHP_INT_MAX );
