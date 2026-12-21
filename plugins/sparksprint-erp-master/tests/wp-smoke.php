<?php
if (!defined('ABSPATH') || !defined('SPARKSPRINT_SYNTHETIC_CI')) exit;
if (!defined('SPARKSPRINT_ERP_MASTER_VERSION')) throw new RuntimeException('Master version unavailable');
if (!is_plugin_active('sparksprint-erp-master/sparksprint-erp-master.php')) throw new RuntimeException('Master not active');
if (!has_action('plugins_loaded')) throw new RuntimeException('Master startup hook unavailable');
