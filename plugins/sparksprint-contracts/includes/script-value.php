<?php
namespace SparkSprint\Contracts;
defined('ABSPATH') || exit;

/** Pinned local Allura script appearance, never a font upload or verified signature. */
final class ScriptValue {
    const STYLE='allura-v1';
    const FONT_SHA256='9c142b2e515832c0dfc4ff8b8ea18f40314943bf937b72e2b23c4661bac14cc6';
    const LICENSE_SHA256='c8cb4c94a558b6cb82ac5dc981a73a0b8aee35a5c52c8a7832fc0280c289ad49';
    private static function font(): string {return dirname(__DIR__).'/assets/vendor/fonts/Allura-Regular.ttf';}
    public static function ready(): bool {
        $font=self::font();$license=dirname(__DIR__).'/assets/vendor/fonts/OFL-Allura.txt';
        return function_exists('imagettfbbox')&&function_exists('imagettftext')&&is_readable($font)&&is_readable($license)&&hash_file('sha256',$font)===self::FONT_SHA256&&hash_file('sha256',$license)===self::LICENSE_SHA256;
    }
    public static function adoption(string $text): ?array {
        if(!self::ready()||strlen($text)<1||strlen($text)>80||trim($text)!==$text||!preg_match("/^[A-Za-z0-9 .,'-]+$/D",$text)||!preg_match('/[A-Za-z]/',$text))return null;
        $v=['style'=>self::STYLE,'font'=>'Allura','font_sha256'=>self::FONT_SHA256,'text'=>$text];
        $json=json_encode($v,JSON_UNESCAPED_SLASHES);if(!is_string($json))return null;$v['sha256']=hash('sha256',$json);
        return $v;
    }
    public static function valid(array $adoption): bool {return is_string($adoption['text']??null)&&self::adoption($adoption['text'])===$adoption;}
    private static function fit(string $text,array $r): ?array {
        if(!self::ready()||!is_int($r['width']??null)||!is_int($r['height']??null)||$r['width']<100||$r['height']<38)return null;
        for($size=min(72,$r['height']);$size>=8;$size--){
            $box=@imagettfbbox($size,0,self::font(),$text);if(!is_array($box)||count($box)!==8)continue;
            $xs=[$box[0],$box[2],$box[4],$box[6]];$ys=[$box[1],$box[3],$box[5],$box[7]];
            $minX=min($xs);$minY=min($ys);$width=max($xs)-$minX;$height=max($ys)-$minY;
            if($width>0&&$height>0&&$width+16<=$r['width']&&$height+16<=$r['height'])return ['size'=>$size,'width'=>$width,'height'=>$height,'min_x'=>$minX,'min_y'=>$minY];
        }
        return null;
    }
    public static function fits(string $text,array $rect): bool {return self::adoption($text)!==null&&self::fit($text,$rect)!==null;}
    public static function render($im,array $rect,array $adoption): bool {
        if(!self::valid($adoption))return false;$text=$adoption['text'];$fit=self::fit($text,$rect);if(!$fit)return false;
        $x=$rect['x']+intdiv($rect['width']-$fit['width'],2)-$fit['min_x'];
        $y=$rect['y']+intdiv($rect['height']-$fit['height'],2)-$fit['min_y'];
        $ink=imagecolorallocate($im,12,35,95);if($ink===false||!imagealphablending($im,true))return false;
        // Render into a separate transparent mask so even antialiasing is clipped strictly to the frozen rectangle.
        $mask=imagecreatetruecolor($rect['width'],$rect['height']);if(!$mask)return false;
        if(!imagefill($mask,0,0,0xFFFFFF))return false;
        $maskInk=imagecolorallocate($mask,0,0,0);if($maskInk===false||@imagettftext($mask,$fit['size'],0,$x-$rect['x'],$y-$rect['y'],$maskInk,self::font(),$text)===false)return false;
        // Black glyph coverage over white mask; only blend ink coverage, never copy the white background.
        for($gy=0;$gy<$rect['height'];$gy++)for($gx=0;$gx<$rect['width'];$gx++){
            $coverage=255-(imagecolorat($mask,$gx,$gy)&255);if($coverage===0)continue;
            $dx=$rect['x']+$gx;$dy=$rect['y']+$gy;$old=imagecolorat($im,$dx,$dy);$rgb=0;
            foreach([16=>12,8=>35,0=>95]as $shift=>$channel){$c=intdiv($channel*$coverage+(($old>>$shift)&255)*(255-$coverage)+127,255);$rgb|=$c<<$shift;}
            if(!imagesetpixel($im,$dx,$dy,$rgb))return false;
        }
        return true;
    }
}
