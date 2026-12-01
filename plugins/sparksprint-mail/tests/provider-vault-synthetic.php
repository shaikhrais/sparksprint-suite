<?php
if(PHP_SAPI!=='cli')exit(2);
$base=sys_get_temp_dir().'/ss-vault-'.bin2hex(random_bytes(12));
mkdir($base,0700);mkdir($base.'/public_html',0700);
define('ABSPATH',$base.'/public_html/');$_SERVER['DOCUMENT_ROOT']=$base.'/public_html';
$GLOBALS['owner']=true;$GLOBALS['ssl']=true;
function current_user_can($x){return $x==='manage_options'&&$GLOBALS['owner'];}
function is_ssl(){return $GLOBALS['ssl'];}
class SparkSprint_Hostinger_Mail_API {
    const SYSTEM_SENDER='info@sparksprint.ca';
    public static function address($a){return $a==='fixture@sparksprint.ca'?$a:'';}
}
require dirname(__DIR__).'/includes/provider-vault.php';
$a='fixture@sparksprint.ca';$token='synthetic-token-123456789';$p=$base.'/.sparksprint-mail-vault/'.hash('sha256',$a).'.token';
function verify_vault($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS ".$label."\n";}
try {
    verify_vault(!SparkSprint_Mail_Vault::put($a,"short"),'Reject malformed token');
    verify_vault(SparkSprint_Mail_Vault::put($a,$token),'Create protected private token file');
    verify_vault(file_exists($p)&&(fileperms($p)&0777)===0600&&(fileperms(dirname($p))&0777)===0700,'Owner-only outside webroot');
    verify_vault(SparkSprint_Mail_Vault::get($a)===$token&&!SparkSprint_Mail_Vault::put($a,'different-synthetic-token'),'Read exact token; reject overwrites');
    $GLOBALS['owner']=false;
    verify_vault(!SparkSprint_Mail_Vault::remove($a),'Non-admin cannot remove credential');
    $GLOBALS['owner']=true;$GLOBALS['ssl']=false;
    verify_vault(SparkSprint_Mail_Vault::get($a)===''&&!SparkSprint_Mail_Vault::put($a,$token),'No access outside HTTPS');
    $GLOBALS['ssl']=true;chmod($p,0644);clearstatcache();
    verify_vault(SparkSprint_Mail_Vault::get($a)==='','Reject weak file permissions');
    chmod($p,0600);clearstatcache();
    verify_vault(SparkSprint_Mail_Vault::remove($a)&&SparkSprint_Mail_Vault::get($a)==='','Remove credential without provider operation');
} finally {
    if(is_file($p))unlink($p);
    if(is_dir(dirname($p)))rmdir(dirname($p));rmdir(ABSPATH);rmdir($base);
}
