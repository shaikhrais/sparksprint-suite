<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
// Do not delete unrelated tracking settings. In multisite each site has its own settings;
// network-wide removal is intentionally left to the administrator.
delete_option( 'sparksprint_analytics_settings' );
