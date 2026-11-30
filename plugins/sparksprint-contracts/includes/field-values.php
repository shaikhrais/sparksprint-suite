<?php
namespace SparkSprint\Contracts;
defined('ABSPATH') || exit;

/**
 * Pure bounded validation of prospective signer/prefill values for an already validated layout.
 * This does not persist signatures, evidence or authorize execution. Unsupported options, uploads,
 * calculations and system-generated values remain disabled until their reviewed schemas exist.
 */
final class FieldValues {
    public static function validate(array $fields,string $role,array $submitted): ?array {
        if(!in_array($role,['client','agency','prefill'],true)||count($fields)>200||count($submitted)>200)return null;
        $owned=[];$result=[];
        foreach($fields as $f){
            if(!is_array($f)||!is_string($f['id']??null)||!is_string($f['role']??null)||!is_string($f['type']??null)||!is_bool($f['required']??null))return null;
            if($f['role']!==$role)continue;
            if(isset($owned[$f['id']]))return null;
            $owned[$f['id']]=$f;
        }
        foreach($submitted as $id=>$value){
            if(!is_string($id)||!isset($owned[$id]))return null;
        }
        foreach($owned as $id=>$f){
            if(!array_key_exists($id,$submitted)||$submitted[$id]===null||$submitted[$id]===''){
                if($f['required'])return null;
                continue;
            }
            if(in_array($f['type'],['radio','dropdown'],true)){
                if($role==='prefill')return null;
                $options=$f['options']??null;
                if(!is_array($options)||array_values($options)!==$options||count($options)<2||count($options)>8)return null;
                foreach($options as $opt)if(!is_string($opt)||!preg_match('/^[ -~]{1,40}$/D',$opt)||trim($opt)!==$opt)return null;
                if(count(array_unique($options,SORT_STRING))!==count($options)||!is_string($submitted[$id])||!in_array($submitted[$id],$options,true))return null;
                $clean=$submitted[$id];
            }else $clean=self::one($f['type'],$submitted[$id]);
            if($clean===null)return null;
            $result[$id]=$clean;
        }
        return $result;
    }
    private static function text($v,int $max,bool $multiline=false): ?string {
        if(!is_string($v)||strlen($v)>$max*4)return null;
        $v=trim($v);
        if($v===''||!preg_match('//u',$v))return null;
        if($multiline){$v=str_replace(["\r\n","\r"],"\n",$v);if(preg_match('/[^\P{C}\n\t]/u',$v))return null;}
        elseif(preg_match('/\p{C}/u',$v))return null;
        if(preg_match_all('/./us',$v)>$max)return null;
        return $v;
    }
    private static function decimal($v,int $scale=6): ?string {
        if(!is_string($v)||!preg_match('/^-?(?:0|[1-9][0-9]{0,11})(?:\.[0-9]{1,'.$scale.'})?$/D',$v))return null;
        // No IEEE rounding; preserve exact validated decimal strings.
        return $v;
    }
    private static function one(string $type,$v) {
        switch($type){
            case 'text':return self::text($v,1000);
            case 'multiline':return self::text($v,5000,true);
            case 'name':case 'company':case 'title':case 'signature':return self::text($v,180);
            case 'initials':return self::text($v,20);
            case 'address':return self::text($v,500,true);
            case 'number':return self::decimal($v);
            case 'currency':return self::decimal($v,2);
            case 'percentage':$n=self::decimal($v,3);return $n!==null&&(float)$n>=0&&(float)$n<=100?$n:null;
            case 'date':
                if(!is_string($v)||!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$v,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1]))return null;
                return $v;
            case 'time':return is_string($v)&&preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$v)?$v:null;
            case 'email':return is_string($v)&&strlen($v)<=254&&filter_var($v,FILTER_VALIDATE_EMAIL)!==false?$v:null;
            case 'phone':return is_string($v)&&strlen($v)<=32&&preg_match('/^\+?[0-9][0-9 ().-]{5,30}[0-9]$/D',$v)?$v:null;
            case 'checkbox':return is_bool($v)?$v:null;
            default:return null; // radio/dropdown need options; files/images need a separate safe pipeline.
        }
    }
}
