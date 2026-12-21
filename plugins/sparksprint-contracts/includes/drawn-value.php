<?php
namespace SparkSprint\Contracts;
defined('ABSPATH') || exit;

/** Bounded integer stroke adoption for fictional disposable tests only. No file, image or code import. */
final class DrawnValue {
    const MAX_STROKES=12;
    const MAX_POINTS=256;
    const WIDTH=1000;
    const HEIGHT=320;
    public static function normalize(array $strokes): ?array {
        if(array_values($strokes)!==$strokes||!count($strokes)||count($strokes)>self::MAX_STROKES)return null;
        $points=0;$minX=self::WIDTH;$minY=self::HEIGHT;$maxX=0;$maxY=0;
        foreach($strokes as $stroke){
            if(!is_array($stroke)||array_values($stroke)!==$stroke||count($stroke)<2||($points+=count($stroke))>self::MAX_POINTS)return null;
            $last=null;$moved=false;
            foreach($stroke as $p){
                if(!is_array($p)||array_keys($p)!==[0,1]||!is_int($p[0])||!is_int($p[1])||$p[0]<0||$p[0]>self::WIDTH||$p[1]<0||$p[1]>self::HEIGHT)return null;
                $minX=min($minX,$p[0]);$maxX=max($maxX,$p[0]);$minY=min($minY,$p[1]);$maxY=max($maxY,$p[1]);
                if($last!==null&&$last!==$p)$moved=true;$last=$p;
            }
            if(!$moved)return null;
        }
        if($maxX-$minX<30||$maxY-$minY<10)return null;
        try{$raw=json_encode($strokes,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}catch(\JsonException $e){return null;}
        return ['strokes'=>$strokes,'sha256'=>hash('sha256',$raw)];
    }
    public static function valid(array $adoption): bool {
        return count($adoption)===2&&is_array($adoption['strokes']??null)&&self::normalize($adoption['strokes'])===$adoption;
    }
    /** Draw only ink into confirmed rectangle, preserving aspect and all other raster pixels. */
    public static function render($im,array $rect,array $adoption): bool {
        if(!self::valid($adoption))return false;
        $minX=self::WIDTH;$minY=self::HEIGHT;$maxX=0;$maxY=0;
        foreach($adoption['strokes']as $stroke)foreach($stroke as $p){$minX=min($minX,$p[0]);$maxX=max($maxX,$p[0]);$minY=min($minY,$p[1]);$maxY=max($maxY,$p[1]);}
        $w=$maxX-$minX;$h=$maxY-$minY;$scale=min(($rect['width']-12)/$w,($rect['height']-12)/$h);
        if(!is_finite($scale)||$scale<=0)return false;
        $ox=$rect['x']+($rect['width']-$w*$scale)/2;$oy=$rect['y']+($rect['height']-$h*$scale)/2;
        $ink=imagecolorallocate($im,12,35,95);if($ink===false||!imagesetthickness($im,3))return false;
        try{
            foreach($adoption['strokes']as $stroke)for($i=1;$i<count($stroke);$i++){
                $a=$stroke[$i-1];$b=$stroke[$i];
                if(!imageline($im,(int)round($ox+($a[0]-$minX)*$scale),(int)round($oy+($a[1]-$minY)*$scale),(int)round($ox+($b[0]-$minX)*$scale),(int)round($oy+($b[1]-$minY)*$scale),$ink))return false;
            }
        }finally{imagesetthickness($im,1);}
        return true;
    }
}
