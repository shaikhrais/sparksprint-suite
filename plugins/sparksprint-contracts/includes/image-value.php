<?php
namespace SparkSprint\Contracts;
defined('ABSPATH') || exit;

/** Bounded decorative image normalization, used only by the disposable test-only signer. */
final class ImageValue {
    const MAX_INPUT=262144;
    const MAX_DIMENSION=512;
    const MAX_JPEG=32768;
    const QUALITY=82;
    // This smaller render bound permits future one-image-per-party atomic encrypted records.
    const MAX_REVIEW_JPEG=16384;
    const LABEL='DECORATIVE IMAGE - NOT SIGNATURE';

    public static function ready(): bool {
        if(!function_exists('gd_info')||!class_exists('finfo'))return false;$gd=gd_info();return !empty($gd['PNG Support'])&&!empty($gd['JPEG Support']);
    }
    public static function valid_rect(array $rect): bool {return self::rect($rect)===$rect;}
    public static function matches(array $review,array $descriptor,string $snapshot,string $role,int $actor): bool {
        return self::review_digest($review)!==null&&($review['snapshot_sha256']??null)===$snapshot&&($review['field_id']??null)===($descriptor['field_id']??null)&&($review['type']??null)===($descriptor['type']??null)&&($review['role']??null)===$role&&($descriptor['role']??null)===$role&&($review['actor']??null)===$actor&&($review['rect']??null)===($descriptor['rect']??null);
    }
    public static function normalize(string $source): ?array {
        if(strlen($source)<32||strlen($source)>self::MAX_INPUT||!function_exists('gd_info')||!class_exists('finfo'))return null;
        $gd=gd_info();
        if(empty($gd['PNG Support'])||empty($gd['JPEG Support']))return null;
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($source);
        if(!in_array($mime,['image/png','image/jpeg'],true))return null;
        // Dimensions bound decoder workload; header sniffing alone never authorizes an image.
        $info=@getimagesizefromstring($source);
        if(!$info||($info[2]??null)!==($mime==='image/png'?IMAGETYPE_PNG:IMAGETYPE_JPEG))return null;
        $w=$info[0];$h=$info[1];
        if($w<16||$h<16||$w>self::MAX_DIMENSION||$h>self::MAX_DIMENSION)return null;
        $decoded=@imagecreatefromstring($source);
        if(!$decoded||imagesx($decoded)!==$w||imagesy($decoded)!==$h)return null;
        $rgb=imagecreatetruecolor($w,$h);if(!$rgb)return null;
        $white=imagecolorallocate($rgb,255,255,255);
        if($white===false||!imagefill($rgb,0,0,$white)||!imagealphablending($rgb,true)||!imagecopy($rgb,$decoded,0,0,0,0,$w,$h))return null;
        unset($decoded);
        $level=ob_get_level();if(!ob_start())return null;
        try{$ok=@imagejpeg($rgb,null,self::QUALITY);$jpeg=ob_get_contents();}
        catch(\Throwable $e){$ok=false;$jpeg=false;}
        finally{if(ob_get_level()>$level)ob_end_clean();}
        if(!$ok||!is_string($jpeg)||strlen($jpeg)<32||strlen($jpeg)>self::MAX_JPEG)return null;
        $clean=@getimagesizefromstring($jpeg);
        if(!$clean||$clean[0]!==$w||$clean[1]!==$h||$clean[2]!==IMAGETYPE_JPEG||($clean['channels']??null)!==3||($clean['bits']??null)!==8)return null;
        return ['source_sha256'=>hash('sha256',$source),'source_mime'=>$mime,'source_bytes'=>strlen($source),'normalized_sha256'=>hash('sha256',$jpeg),'normalized_bytes'=>strlen($jpeg),'width'=>$w,'height'=>$h,'jpeg'=>$jpeg];
    }
    /** Prepare a candidate review object bound to one frozen document, field and actor.
     * This is not an authorization or receipt: no route may accept this object from a browser.
     */
    public static function prepare(string $source,array $descriptor,string $snapshot,string $role,int $actor): ?array {
        if(!preg_match('/^[a-f0-9]{64}$/D',$snapshot)||$actor<1||!in_array($role,['client','agency'],true)||($descriptor['role']??null)!==$role||!in_array($descriptor['type']??null,['image','stamp'],true)||!is_string($descriptor['field_id']??null)||!preg_match('/^(?![0-9]+$)[A-Za-z0-9_-]{1,80}$/D',$descriptor['field_id']))return null;
        $rect=self::rect($descriptor['rect']??null);
        if(!$rect)return null;
        $normalized=self::normalize($source);
        if(!$normalized||$normalized['normalized_bytes']>self::MAX_REVIEW_JPEG)return null;
        $jpeg=$normalized['jpeg'];unset($normalized['jpeg']);
        return ['schema'=>'decorative-raster-review-v1','snapshot_sha256'=>$snapshot,'field_id'=>$descriptor['field_id'],'type'=>$descriptor['type'],'role'=>$role,'actor'=>$actor,'rect'=>$rect,'image'=>$normalized,'jpeg_base64'=>base64_encode($jpeg)];
    }
    private static function rect($r): ?array {
        if(!is_array($r)||count($r)!==5)return null;
        foreach(['page','x','y','width','height']as $k)if(!is_int($r[$k]??null))return null;
        if($r['page']<1||$r['page']>12||$r['x']<0||$r['y']<0||$r['width']<220||$r['height']<80||$r['x']+$r['width']>1800||$r['y']+$r['height']>1800)return null;
        return ['page'=>$r['page'],'x'=>$r['x'],'y'=>$r['y'],'width'=>$r['width'],'height'=>$r['height']];
    }
    /** Check the entire server-private review object and return only verified normalized RGB bytes. */
    private static function verified_jpeg(array $review): ?string {
        $data=$review['image']??null;$b64=$review['jpeg_base64']??null;
        if(!is_array($data)||count($data)!==7||!is_string($b64)||strlen($b64)>4*(int)ceil(self::MAX_REVIEW_JPEG/3))return null;
        $jpeg=base64_decode($b64,true);if(!is_string($jpeg)||strlen($jpeg)<32||strlen($jpeg)>self::MAX_REVIEW_JPEG||base64_encode($jpeg)!==$b64||strlen($jpeg)!==($data['normalized_bytes']??null)||!is_string($data['normalized_sha256']??null)||!hash_equals($data['normalized_sha256'],hash('sha256',$jpeg)))return null;
        if(!is_string($data['source_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$data['source_sha256'])||!in_array($data['source_mime']??null,['image/png','image/jpeg'],true)||!is_int($data['source_bytes']??null)||$data['source_bytes']<32||$data['source_bytes']>self::MAX_INPUT)return null;
        $info=@getimagesizefromstring($jpeg);
        if(!$info||$info[2]!==IMAGETYPE_JPEG||($info['channels']??null)!==3||($info['bits']??null)!==8||$info[0]!==($data['width']??null)||$info[1]!==($data['height']??null)||$info[0]<16||$info[1]<16||$info[0]>self::MAX_DIMENSION||$info[1]>self::MAX_DIMENSION)return null;
        return $jpeg;
    }
    public static function review_digest(array $review): ?string {
        if(count($review)!==9||($review['schema']??null)!=='decorative-raster-review-v1'||!is_string($review['snapshot_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$review['snapshot_sha256'])||!is_string($review['field_id']??null)||!preg_match('/^(?![0-9]+$)[A-Za-z0-9_-]{1,80}$/D',$review['field_id'])||!in_array($review['type']??null,['image','stamp'],true)||!in_array($review['role']??null,['client','agency'],true)||!is_int($review['actor']??null)||$review['actor']<1||!self::rect($review['rect']??null)||!self::verified_jpeg($review))return null;
        try{$raw=json_encode($review,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}catch(\JsonException $e){return null;}
        return hash('sha256',$raw);
    }
    /** Render an isolated exact preview rectangle. No PDF execution or state change.
     * Label is burned above the image; no submitted pixels can cover it.
     */
    public static function preview(array $review): ?array {
        $digest=self::review_digest($review);if(!$digest)return null;
        $r=$review['rect'];$jpeg=self::verified_jpeg($review);
        $source=@imagecreatefromstring($jpeg);if(!$source)return null;
        $out=imagecreatetruecolor($r['width'],$r['height']);if(!$out)return null;
        $white=imagecolorallocate($out,255,255,255);$ink=imagecolorallocate($out,12,35,95);
        if($white===false||$ink===false||!imagefill($out,0,0,$white))return null;
        $font=2;$textWidth=imagefontwidth($font)*strlen(self::LABEL);$header=24;
        if($textWidth+8>$r['width']||!imagestring($out,$font,4,4,self::LABEL,$ink))return null;
        $w=imagesx($source);$h=imagesy($source);$areaW=$r['width']-8;$areaH=$r['height']-$header-4;
        $scale=min($areaW/$w,$areaH/$h,1.0);
        $dw=(int)floor($w*$scale);$dh=(int)floor($h*$scale);
        if($dw<1||$dh<1||!imagecopyresampled($out,$source,4+intdiv($areaW-$dw,2),$header+intdiv($areaH-$dh,2),0,0,$dw,$dh,$w,$h))return null;
        $level=ob_get_level();if(!ob_start())return null;
        try{$ok=@imagepng($out);$png=ob_get_contents();}catch(\Throwable $e){$ok=false;$png=false;}
        finally{if(ob_get_level()>$level)ob_end_clean();}
        if(!$ok||!is_string($png)||strlen($png)>262144)return null;
        return ['review_sha256'=>$digest,'preview_sha256'=>hash('sha256',$png),'png'=>$png];
    }
}
