<?php
namespace SparkSprint\Contracts;
defined('ABSPATH') || exit;

/** Test-only plain-text attachment value, never loaded/interpreted as markup or an embedded file. */
final class TextAttachment {
    const MAX_BYTES=4096;
    public static function prepare(string $source,array $descriptor,string $snapshot,string $role,int $actor): ?array {
        if(strlen($source)>2*self::MAX_BYTES||!preg_match('/^[a-f0-9]{64}$/D',$snapshot)||$actor<1||!in_array($role,['client','agency'],true)||($descriptor['role']??null)!==$role||($descriptor['type']??null)!=='attachment'||!is_string($descriptor['field_id']??null)||!preg_match('/^(?![0-9]+$)[A-Za-z0-9_-]{1,80}$/D',$descriptor['field_id']))return null;
        $text=str_replace(["\r\n","\r"],"\n",$source);
        if(!self::valid_text($text))return null;
        return ['schema'=>'disposable-plain-text-review-v1','snapshot_sha256'=>$snapshot,'field_id'=>$descriptor['field_id'],'role'=>$role,'actor'=>$actor,'rect'=>$descriptor['rect'],'source_sha256'=>hash('sha256',$source),'source_bytes'=>strlen($source),'normalized_sha256'=>hash('sha256',$text),'normalized_bytes'=>strlen($text),'text'=>$text];
    }
    private static function valid_text(string $s): bool {
        return trim($s)!==''&&strlen($s)<=self::MAX_BYTES&&preg_match('/^[\x20-\x7E\n]+$/D',$s)===1&&!str_contains($s,'<')&&!str_contains($s,'>');
    }
    public static function digest(array $review): ?string {
        if(count($review)!==11||($review['schema']??null)!=='disposable-plain-text-review-v1'||!is_string($review['snapshot_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$review['snapshot_sha256'])||!is_string($review['field_id']??null)||!preg_match('/^(?![0-9]+$)[A-Za-z0-9_-]{1,80}$/D',$review['field_id'])||!in_array($review['role']??null,['client','agency'],true)||!is_int($review['actor']??null)||$review['actor']<1||!is_array($review['rect']??null)||!is_string($review['text']??null)||!self::valid_text($review['text'])||($review['normalized_bytes']??null)!==strlen($review['text'])||($review['normalized_sha256']??null)!==hash('sha256',$review['text'])||!is_int($review['source_bytes']??null)||$review['source_bytes']<1||$review['source_bytes']>2*self::MAX_BYTES||!is_string($review['source_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$review['source_sha256']))return null;
        try{$raw=json_encode($review,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}catch(\JsonException $e){return null;}
        return hash('sha256',$raw);
    }
    public static function matches(array $review,array $descriptor,string $snapshot,string $role,int $actor): bool {
        return self::digest($review)!==null&&($descriptor['type']??null)==='attachment'&&($descriptor['role']??null)===$role&&$review['snapshot_sha256']===$snapshot&&$review['field_id']===($descriptor['field_id']??null)&&$review['role']===$role&&$review['actor']===$actor&&$review['rect']===($descriptor['rect']??null);
    }
    public static function reference(array $review): ?string {
        return self::digest($review)!==null?'TXT-'.substr($review['normalized_sha256'],0,12):null;
    }
}
