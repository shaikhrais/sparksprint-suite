<?php
defined('ABSPATH') || exit;
final class SparkSprint_Manual_Social_Readiness_Data {
    public static function sha($s){return is_string($s)&&preg_match('/\A[a-f0-9]{64}\z/D',$s)===1;}
    public static function timestamp($raw){
        if(!is_string($raw)||!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}\z/D',$raw))return null;
        $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,new DateTimeZone('UTC'));
        return $d&&$d->format('Y-m-d\TH:i')===$raw?$d->getTimestamp():null;
    }
    /** Exact permission, future UTC day/time and attestation expiry. This is not a provider grant lookup. */
    public static function time_valid($planned,$utc,$checked,$expires,$now){
        $at=self::timestamp($utc);
        if($at===null||!is_int($now)||$at<=$now||gmdate('Y-m-d',$at)!==$planned||!is_string($checked)||!is_string($expires))return false;
        $c=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$checked);
        $e=DateTimeImmutable::createFromFormat('!Y-m-d',$expires,new DateTimeZone('UTC'));
        if(!$c||$c->format('c')!==$checked||$c->getOffset()!==0||!$e||$e->format('Y-m-d')!==$expires)return false;
        $check=$c->getTimestamp();
        return $check<=$now&&$now-$check<=30*86400&&$at-$check<=30*86400&&gmdate('Y-m-d',$at)<=$expires;
    }
    public static function reference($raw,$max=600){
        if(!is_string($raw))return null;
        $raw=trim($raw);
        return $raw!==''&&strlen($raw)<=$max&&!preg_match('~(?:https?://|ftp://|www\.|data:|bearer\s+|\bpassword\b|\bsecret\b|\btoken\b|\bapi.?key\b|\bcredential\b)~i',$raw)?$raw:null;
    }
}
