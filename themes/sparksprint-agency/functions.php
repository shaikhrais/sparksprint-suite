<?php
defined("ABSPATH") || exit;
add_action("wp_enqueue_scripts", static function () {
    wp_enqueue_style("sparksprint-agency", get_stylesheet_uri(), array(), wp_get_theme()->get("Version"));
});
