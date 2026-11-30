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
    const MAX_REVIEW_PNG=16384;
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
    private static function transparent_canvas(int $w,int $h) {
        $im=imagecreatetruecolor($w,$h);if(!$im)return null;
        if(!imagealphablending($im,false)||!imagesavealpha($im,true)||!imagefill($im,0,0,0x7F000000))return null;
        return $im;
    }
    private static function png_bytes($im,int $cap): ?string {
        $level=ob_get_level();if(!ob_start())return null;
        try{$ok=@imagepng($im,null,9);$png=ob_get_contents();}catch(\Throwable $e){$ok=false;$png=false;}
        finally{if(ob_get_level()>$level)ob_end_clean();}
        return $ok&&is_string($png)&&strlen($png)>=32&&strlen($png)<=$cap?$png:null;
    }
    /** Canonicalize hidden RGB under completely transparent pixels; preserve GD alpha elsewhere. */
    private static function clean_alpha($im): array {
        $visible=false;$hasAlpha=false;
        for($y=0;$y<imagesy($im);$y++)for($x=0;$x<imagesx($im);$x++){
            $rgba=imagecolorat($im,$x,$y);$a=($rgba>>24)&127;
            if($a===127){if($rgba!==0x7F000000)imagesetpixel($im,$x,$y,0x7F000000);}
            else $visible=true;
            if($a!==0)$hasAlpha=true;
        }
        return [$visible,$hasAlpha];
    }
    public static function normalize_rgba(string $source): ?array {
        if(!self::ready()||strlen($source)<32||strlen($source)>self::MAX_INPUT||(new \finfo(FILEINFO_MIME_TYPE))->buffer($source)!=='image/png')return null;
        $info=@getimagesizefromstring($source);if(!$info||($info[2]??null)!==IMAGETYPE_PNG)return null;
        $w=$info[0];$h=$info[1];if($w<16||$h<16||$w>self::MAX_DIMENSION||$h>self::MAX_DIMENSION)return null;
        $decoded=@imagecreatefromstring($source);if(!$decoded||imagesx($decoded)!==$w||imagesy($decoded)!==$h)return null;
        $original=self::transparent_canvas($w,$h);if(!$original)return null;
        // Explicit RGBA pixel copy avoids palette transparency being omitted by imagecopy.
        for($y=0;$y<$h;$y++)for($x=0;$x<$w;$x++){
            $c=imagecolorsforindex($decoded,imagecolorat($decoded,$x,$y));$a=$c['alpha'];
            $color=$a===127?0x7F000000:($a<<24)|($c['red']<<16)|($c['green']<<8)|$c['blue'];
            if(!imagesetpixel($original,$x,$y,$color))return null;
        }
        unset($decoded);
        [$visible,$hasAlpha]=self::clean_alpha($original);if(!$visible)return null;
        // Deterministic bounded downscale from the canonical RGBA source; exact derivative is separately reviewed.
        $nw=$w;$nh=$h;
        for($attempt=0;$attempt<8;$attempt++){
            $candidate=$original;
            if($nw!==$w||$nh!==$h){
                $candidate=self::transparent_canvas($nw,$nh);
                if(!$candidate||!imagecopyresampled($candidate,$original,0,0,0,0,$nw,$nh,$w,$h))return null;
                [$v,$a]=self::clean_alpha($candidate);
                if(!$v||($hasAlpha&&!$a))return null;
            }
            $png=self::png_bytes($candidate,self::MAX_REVIEW_PNG);
            if($png!==null){
                $check=@getimagesizefromstring($png);
                if(!$check||$check[0]!==$nw||$check[1]!==$nh||$check[2]!==IMAGETYPE_PNG||($check['bits']??null)!==8||ord($png[25])!==6)return null;
                return ['source_sha256'=>hash('sha256',$source),'source_mime'=>'image/png','source_bytes'=>strlen($source),'source_width'=>$w,'source_height'=>$h,'normalized_mime'=>'image/png','normalized_sha256'=>hash('sha256',$png),'normalized_bytes'=>strlen($png),'width'=>$nw,'height'=>$nh,'png'=>$png];
            }
            $nw=(int)floor($nw*0.8);$nh=(int)floor($nh*0.8);
            if($nw<16||$nh<16)break;
        }
        return null;
    }
    /** Prepare a candidate review object bound to one frozen document, field and actor.
     * This is not an authorization or receipt: no route may accept this object from a browser.
     */
    public static function prepare(string $source,array $descriptor,string $snapshot,string $role,int $actor): ?array {
        if(!preg_match('/^[a-f0-9]{64}$/D',$snapshot)||$actor<1||!in_array($role,['client','agency'],true)||($descriptor['role']??null)!==$role||!in_array($descriptor['type']??null,['image','stamp'],true)||!is_string($descriptor['field_id']??null)||!preg_match('/^(?![0-9]+$)[A-Za-z0-9_-]{1,80}$/D',$descriptor['field_id']))return null;
        $rect=self::rect($descriptor['rect']??null);
        if(!$rect)return null;
        if(self::ready()&&strlen($source)<=self::MAX_INPUT&&strlen($source)>=32&&(new \finfo(FILEINFO_MIME_TYPE))->buffer($source)==='image/png'){
            $normalized=self::normalize_rgba($source);if(!$normalized)return null;
            $png=$normalized['png'];unset($normalized['png']);
            return ['schema'=>'decorative-raster-review-v2-rgba','snapshot_sha256'=>$snapshot,'field_id'=>$descriptor['field_id'],'type'=>$descriptor['type'],'role'=>$role,'actor'=>$actor,'rect'=>$rect,'image'=>$normalized,'png_base64'=>base64_encode($png)];
        }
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
    private static function verified_png(array $review): ?string {
        $data=$review['image']??null;$b64=$review['png_base64']??null;
        if(!is_array($data)||count($data)!==10||!is_string($b64)||strlen($b64)>4*(int)ceil(self::MAX_REVIEW_PNG/3))return null;
        $png=base64_decode($b64,true);
        if(!is_string($png)||strlen($png)<32||strlen($png)>self::MAX_REVIEW_PNG||base64_encode($png)!==$b64||strlen($png)!==($data['normalized_bytes']??null)||!is_string($data['normalized_sha256']??null)||!hash_equals($data['normalized_sha256'],hash('sha256',$png)))return null;
        if(($data['source_mime']??null)!=='image/png'||($data['normalized_mime']??null)!=='image/png'||!is_string($data['source_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$data['source_sha256'])||!is_int($data['source_bytes']??null)||$data['source_bytes']<32||$data['source_bytes']>self::MAX_INPUT)return null;
        foreach(['source_width','source_height','width','height']as $k)if(!is_int($data[$k]??null)||$data[$k]<16||$data[$k]>self::MAX_DIMENSION)return null;
        if($data['width']>$data['source_width']||$data['height']>$data['source_height'])return null;
        $info=@getimagesizefromstring($png);
        if(!$info||$info[2]!==IMAGETYPE_PNG||($info['bits']??null)!==8||ord($png[25])!==6||$info[0]!==$data['width']||$info[1]!==$data['height'])return null;
        return $png;
    }
    public static function review_digest(array $review): ?string {
        if(count($review)!==9||!in_array($review['schema']??null,['decorative-raster-review-v1','decorative-raster-review-v2-rgba'],true)||!is_string($review['snapshot_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$review['snapshot_sha256'])||!is_string($review['field_id']??null)||!preg_match('/^(?![0-9]+$)[A-Za-z0-9_-]{1,80}$/D',$review['field_id'])||!in_array($review['type']??null,['image','stamp'],true)||!in_array($review['role']??null,['client','agency'],true)||!is_int($review['actor']??null)||$review['actor']<1||!self::rect($review['rect']??null)||!($review['schema']==='decorative-raster-review-v1'?self::verified_jpeg($review):self::verified_png($review)))return null;
        try{$raw=json_encode($review,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}catch(\JsonException $e){return null;}
        return hash('sha256',$raw);
    }
    /** Render an isolated exact preview rectangle. No PDF execution or state change.
     * Label is burned above the image; no submitted pixels can cover it.
     */
    public static function preview(array $review): ?array {
        $digest=self::review_digest($review);if(!$digest)return null;
        if($review['schema']==='decorative-raster-review-v2-rgba')return self::preview_rgba($review,$digest);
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
    private static function preview_rgba(array $review,string $digest): ?array {
        $r=$review['rect'];$source=@imagecreatefromstring(self::verified_png($review));if(!$source)return null;
        $out=self::transparent_canvas($r['width'],$r['height']);if(!$out)return null;
        $font=2;$header=24;if(imagefontwidth($font)*strlen(self::LABEL)+8>$r['width'])return null;
        // Ink-only contrasting halo, not a white rectangle, above the separate submitted pixels.
        $white=imagecolorallocate($out,255,255,255);$ink=imagecolorallocate($out,12,35,95);
        foreach([[3,4],[5,4],[4,3],[4,5]]as [$x,$y])if(!imagestring($out,$font,$x,$y,self::LABEL,$white))return null;
        if(!imagestring($out,$font,4,4,self::LABEL,$ink))return null;
        $w=imagesx($source);$h=imagesy($source);$areaW=$r['width']-8;$areaH=$r['height']-$header-4;
        $scale=min($areaW/$w,$areaH/$h,1.0);$dw=(int)floor($w*$scale);$dh=(int)floor($h*$scale);
        if($dw<1||$dh<1||!imagecopyresampled($out,$source,4+intdiv($areaW-$dw,2),$header+intdiv($areaH-$dh,2),0,0,$dw,$dh,$w,$h))return null;
        self::clean_alpha($out);$png=self::png_bytes($out,262144);if($png===null)return null;
        return ['review_sha256'=>$digest,'preview_sha256'=>hash('sha256',$png),'png'=>$png];
    }
    /** Deterministic opaque-page compositing: exactly zero-alpha coverage leaves original RGB untouched. */
    public static function composite_rgba($dest,string $png,array $r): bool {
        $src=@imagecreatefromstring($png);if(!$src||imagesx($src)!==$r['width']||imagesy($src)!==$r['height'])return false;
        for($y=0;$y<$r['height'];$y++)for($x=0;$x<$r['width'];$x++){
            $s=imagecolorat($src,$x,$y);$a=($s>>24)&127;if($a===127)continue;
            $dx=$r['x']+$x;$dy=$r['y']+$y;
            if($a===0){if(!imagesetpixel($dest,$dx,$dy,$s&0xFFFFFF))return false;continue;}
            $d=imagecolorat($dest,$dx,$dy);$rgb=0;
            foreach([16,8,0]as $shift){$c=intdiv((($s>>$shift)&255)*(127-$a)+(($d>>$shift)&255)*$a+63,127);$rgb|=$c<<$shift;}
            if(!imagesetpixel($dest,$dx,$dy,$rgb))return false;
        }
        return true;
    }
}
