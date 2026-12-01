<?php
/**
 * Plugin Name: SparkSprint ERP Master
 * Description: Owner-only ERP module tree and installation placeholders. Install before functional modules.
 * Version: 0.3.7
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 */
defined('ABSPATH') || exit;
define('SPARKSPRINT_ERP_MASTER_VERSION','0.3.7');
require_once __DIR__.'/tabler-ui.php';
add_action('plugins_loaded', static function () {
    if (!class_exists('SparkSprint_Backend_Menu', false)) {
        require_once __DIR__.'/backend-menu.php';
        SparkSprint_Backend_Menu::boot();
    }
}, -100);
