<?php
if (!defined('SPARKSPRINT_SYNTHETIC_CI') || !SPARKSPRINT_SYNTHETIC_CI) throw new RuntimeException('Disposable CI only.');
if (!class_exists('SparkSprint_Meta_Leads') || !class_exists('SparkSprint_Leads')) throw new RuntimeException('Modules unavailable.');
if (SparkSprint_Meta_Leads::config() !== null) throw new RuntimeException('Unexpected provider configuration.');
global $wpdb;$table=SparkSprint_Meta_Leads::table();
if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table))) !== $table) throw new RuntimeException('Queue missing.');
rest_get_server();
$route=rest_get_server()->get_routes()['/sparksprint-meta/v1/leads']??null;
if (!$route) throw new RuntimeException('REST route not registered.');
$request=new WP_REST_Request('POST','/sparksprint-meta/v1/leads');
$r=rest_do_request($request);
if ($r->get_status() !== 503) throw new RuntimeException('Unconfigured integration must fail closed.');
echo "PASS: Meta Leads activation, queue, route and disabled configuration.\n";
