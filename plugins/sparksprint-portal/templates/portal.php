<?php
defined('ABSPATH') || exit;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php echo esc_attr(get_bloginfo('charset')); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo is_user_logged_in()?'SparkSprint Dashboard':'SparkSprint Sign in'; ?></title>
<?php wp_head(); ?>
</head>
<body <?php body_class('ss-portal-app'); ?>>
<?php wp_body_open(); SparkSprint_Portal::render_view(); wp_footer(); ?>
</body>
</html>
