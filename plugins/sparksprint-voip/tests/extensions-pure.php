<?php
define('ABSPATH', __DIR__);
require __DIR__.'/../extensions.php';
function extension_assert($test,$msg){if(!$test)throw new RuntimeException($msg);echo "PASS $msg\n";}
extension_assert(SparkSprint_VoIP_Extensions::extension_for_id(1)==='101','First stable extension');
extension_assert(SparkSprint_VoIP_Extensions::extension_for_id(2)!==SparkSprint_VoIP_Extensions::extension_for_id(1),'Distinct users');
extension_assert(SparkSprint_VoIP_Extensions::extension_for_id(0)===''&&SparkSprint_VoIP_Extensions::extension_for_id(999900)==='','Invalid IDs rejected');
extension_assert(!in_array('customer',SparkSprint_VoIP_Extensions::ROLES,true),'Customers excluded');
$spec=SparkSprint_VoIP_Extensions::receptionist_spec();extension_assert(count($spec['routes'])===6&&strpos($spec['first_message'],'automated receptionist')!==false,'Transparent inbound draft and routes');
