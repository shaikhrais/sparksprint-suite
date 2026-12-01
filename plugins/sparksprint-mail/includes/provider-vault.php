<?php
/** Local, owner-only secret storage outside the WordPress webroot. */
defined('ABSPATH') || exit;
final class SparkSprint_Mail_Vault {
    private static function directory($create=false) {
        if (!function_exists('is_ssl') || !is_ssl() || !is_string($_SERVER['DOCUMENT_ROOT']??null)) return '';
        $doc=realpath($_SERVER['DOCUMENT_ROOT']); $wp=realpath(ABSPATH);
        if (!$doc || !$wp || $doc!==$wp) return ''; // Explicitly support root installs only.
        $parent=dirname($doc); $path=$parent.'/.sparksprint-mail-vault';
        if ($create && !is_dir($path) && !@mkdir($path,0700)) return '';
        if (is_link($path)||!is_dir($path)||realpath($path)!==$path||(@fileperms($path)&0077)!==0) return '';
        return $path;
    }
    private static function file($address,$create=false) {
        if (!SparkSprint_Hostinger_Mail_API::address($address)) return '';
        $dir=self::directory($create);
        return $dir!==''?$dir.'/'.hash('sha256',$address).'.token':'';
    }
    public static function valid_token($t) {
        return is_string($t)&&strlen($t)>=16&&strlen($t)<=4096&&!preg_match('/[^\x21-\x7e]/',$t);
    }
    public static function get($address) {
        $path=self::file($address);
        if ($path===''||is_link($path)||!is_file($path)||(@fileperms($path)&0077)!==0||@filesize($path)>4096) return '';
        $t=@file_get_contents($path);
        return self::valid_token($t)?$t:'';
    }
    public static function put($address,$token) {
        if (!current_user_can('manage_options')||!self::valid_token($token)) return false;
        $path=self::file($address,true);
        if (!$path||file_exists($path)||is_link($path)) return false;
        // Exclusive new file only; never overwrite an existing secret.
        $old=umask(0077);
        try { $f=@fopen($path,'x'); } finally { umask($old); }
        if (!$f) return false;
        $ok=@chmod($path,0600)&&fwrite($f,$token)===strlen($token)&&fflush($f);
        fclose($f);
        if (!$ok||self::get($address)!==$token) { @unlink($path); return false; }
        return true;
    }
    public static function remove($address) {
        if(!current_user_can('manage_options'))return false;
        $path=self::file($address);
        return $path!==''&&!is_link($path)&&is_file($path)&&@unlink($path);
    }
    public static function eligible_addresses() {
        if(!current_user_can('manage_options'))return [];
        $out=[SparkSprint_Hostinger_Mail_API::SYSTEM_SENDER];
        $rows=SparkSprint_Mailboxes::records();
        if(is_array($rows))foreach($rows as $a=>$row)if($row['state']==='confirmed'&&$row['assigned_to']>0&&SparkSprint_Mailboxes::can_access_address($row['assigned_to'],$a))$out[]=$a;
        return array_values(array_unique($out));
    }
}
