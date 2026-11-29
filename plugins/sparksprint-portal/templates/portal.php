<?php
defined('ABSPATH') || exit;
if (!is_user_logged_in()) {
    get_header();
    SparkSprint_Portal::render_view();
    get_footer();
    return;
}
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php echo esc_attr(get_bloginfo('charset')); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>SparkSprint Dashboard</title>
<?php wp_head(); ?>
</head>
<body <?php body_class('ss-portal-app'); ?>>
<?php wp_body_open(); SparkSprint_Portal::render_view(); wp_footer(); ?>
</body>
</html>
