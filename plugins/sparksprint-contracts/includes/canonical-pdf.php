<?php
namespace SparkSprint\Contracts;
defined('ABSPATH') || exit;

/**
 * Constrained static raster PDF writer. It NEVER parses uploaded PDF bytes.
 * Input is untrusted owner-submitted JPEG render pages, re-decoded and re-encoded by GD.
 * This does not certify fidelity to an original PDF or perform signing.
 */
final class CanonicalPdf {
    const MAX_PAGES=12;
    const MAX_DIMENSION=1800;
    const MAX_PAGE_PIXELS=3000000;
    const MAX_TOTAL_PIXELS=18000000;
    const MAX_INPUT_BYTES=5242880;
    const MAX_OUTPUT_BYTES=5242880;
    const JPEG_QUALITY=82;
    const DPI=144;
    public static function ready(): bool {
        return function_exists('gd_info')&&function_exists('getimagesizefromstring')&&function_exists('imagecreatefromstring')&&function_exists('imagecreatetruecolor')&&function_exists('imagejpeg')&&!empty(gd_info()['JPEG Support']);
    }
    public static function normalize(array $input): ?array {
        if(!self::ready()||!count($input)||count($input)>self::MAX_PAGES||array_values($input)!==$input)return null;
        $pixels=0;$inputBytes=0;$encodedBytes=0;$pages=[];$geometry=[];
        foreach($input as $bytes){
            if(!is_string($bytes)||strlen($bytes)<32||($inputBytes+=strlen($bytes))>self::MAX_INPUT_BYTES||substr($bytes,0,2)!=="\xFF\xD8")return null;
            // Header dimensions bound the decoder workload, but this check alone is not a validator.
            $info=@getimagesizefromstring($bytes);if(!$info||($info[2]??null)!==IMAGETYPE_JPEG)return null;
            $w=(int)$info[0];$h=(int)$info[1];
            if($w<72||$h<72||$w>self::MAX_DIMENSION||$h>self::MAX_DIMENSION||$w*$h>self::MAX_PAGE_PIXELS||($pixels+=$w*$h)>self::MAX_TOTAL_PIXELS)return null;
            $decoded=@imagecreatefromstring($bytes);
            if(!$decoded||imagesx($decoded)!==$w||imagesy($decoded)!==$h)return null;
            $rgb=@imagecreatetruecolor($w,$h);if(!$rgb)return null;
            $white=imagecolorallocate($rgb,255,255,255);
            if($white===false||!imagefill($rgb,0,0,$white)||!imagecopy($rgb,$decoded,0,0,0,0,$w,$h))return null;
            unset($decoded);
            // Encode fresh RGB JPEG data, discarding uploaded filenames and metadata.
            $level=ob_get_level();if(!ob_start())return null;
            try{$ok=@imagejpeg($rgb,null,self::JPEG_QUALITY);$jpeg=ob_get_contents();}
            catch(\Throwable $e){$ok=false;$jpeg=false;}
            finally{if(ob_get_level()>$level)ob_end_clean();unset($rgb);}
            if(!$ok||!is_string($jpeg)||strlen($jpeg)<32||($encodedBytes+=strlen($jpeg))>self::MAX_OUTPUT_BYTES)return null;
            $verified=@getimagesizefromstring($jpeg);
            if(!$verified||$verified[0]!==$w||$verified[1]!==$h||$verified[2]!==IMAGETYPE_JPEG||($verified['channels']??null)!==3||($verified['bits']??null)!==8)return null;
            $pages[]=['width'=>$w,'height'=>$h,'jpeg'=>$jpeg];
            // Geometry is explicitly derived from output pixels at 144 DPI, not certified original dimensions.
            $geometry[]=['width_px'=>$w,'height_px'=>$h,'width_pt_x2'=>$w,'height_pt_x2'=>$h,'jpeg_sha256'=>hash('sha256',$jpeg)];
        }
        $pdf=self::write($pages);if(strlen($pdf)>self::MAX_OUTPUT_BYTES)return null;
        return ['pdf'=>$pdf,'geometry'=>$geometry];
    }

    public static function valid_geometry(array $geometry,int $pages): bool {
        if($pages<1||$pages>self::MAX_PAGES||count($geometry)!==$pages||array_values($geometry)!==$geometry)return false;
        $pixels=0;
        foreach($geometry as $g){
            if(!is_array($g)||count($g)!==5||!is_int($g['width_px']??null)||!is_int($g['height_px']??null)||($g['width_pt_x2']??null)!==$g['width_px']||($g['height_pt_x2']??null)!==$g['height_px']||!is_string($g['jpeg_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$g['jpeg_sha256']))return false;
            $w=$g['width_px'];$h=$g['height_px'];if($w<72||$h<72||$w>self::MAX_DIMENSION||$h>self::MAX_DIMENSION||$w*$h>self::MAX_PAGE_PIXELS||($pixels+=$w*$h)>self::MAX_TOTAL_PIXELS)return false;
        }
        return true;
    }
    private static function half(int $pixels): string {return (string)intdiv($pixels,2).($pixels%2?'.5':'');}
    private static function stream(string $dict,string $bytes): string {
        return '<< '.$dict.' /Length '.strlen($bytes)." >>\nstream\n".$bytes."\nendstream";
    }
    private static function write(array $pages): string {
        // Fixed object graph: catalog, page tree, and exactly one RGB JPEG XObject and drawing stream per page.
        $objects=[1=>'<< /Type /Catalog /Pages 2 0 R >>'];$kids=[];
        foreach($pages as $i=>$page){$pageId=3+3*$i;$kids[]=$pageId.' 0 R';}
        $objects[2]='<< /Type /Pages /Count '.count($pages).' /Kids ['.implode(' ',$kids).'] >>';
        foreach($pages as $i=>$page){
            $pageId=3+3*$i;$imageId=$pageId+1;$contentId=$pageId+2;$w=self::half($page['width']);$h=self::half($page['height']);
            $objects[$pageId]='<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.$w.' '.$h.'] /Resources << /XObject << /Im0 '.$imageId.' 0 R >> >> /Contents '.$contentId.' 0 R >>';
            $objects[$imageId]=self::stream('/Type /XObject /Subtype /Image /Width '.$page['width'].' /Height '.$page['height'].' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode',$page['jpeg']);
            $objects[$contentId]=self::stream('',"q\n".$w.' 0 0 '.$h." 0 0 cm\n/Im0 Do\nQ\n");
        }
        $pdf="%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";$offsets=[];
        foreach($objects as $id=>$body){$offsets[$id]=strlen($pdf);$pdf.=$id." 0 obj\n".$body."\nendobj\n";}
        $xref=strlen($pdf);$size=count($objects)+1;
        $pdf.="xref\n0 ".$size."\n0000000000 65535 f \n";
        foreach($offsets as $offset)$pdf.=sprintf('%010d 00000 n ', $offset)."\n";
        return $pdf."trailer\n<< /Size ".$size." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
