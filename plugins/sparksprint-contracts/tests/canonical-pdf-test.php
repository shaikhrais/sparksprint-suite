<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/canonical-pdf.php';
use SparkSprint\Contracts\CanonicalPdf;
$assert=static function($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";};
$assert(CanonicalPdf::ready(),'GD RGB JPEG support available in disposable CI');
$jpeg=static function(int $w,int $h,int $r,int $g,int $b): string {
    $im=imagecreatetruecolor($w,$h);$c=imagecolorallocate($im,$r,$g,$b);imagefill($im,0,0,$c);ob_start();imagejpeg($im,null,90);$out=ob_get_clean();unset($im);return $out;
};
$one=$jpeg(101,150,255,0,0);$two=$jpeg(120,185,0,0,255);
$result=CanonicalPdf::normalize([$one,$two]);$assert($result!==null,'Two bounded JPEG pages produce static PDF');
$assert($result===CanonicalPdf::normalize([$one,$two]),'Same image inputs deterministically generate exact same bytes');
$assert(CanonicalPdf::valid_geometry($result['geometry'],2),'Canonical geometry independently validated');
$assert($result['geometry'][0]['width_pt_x2']===101&&$result['geometry'][1]['height_pt_x2']===185,'Geometry uses exactly half-point per pixel');
$pdf=$result['pdf'];$assert(str_starts_with($pdf,"%PDF-1.4\n")&&str_ends_with($pdf,"%%EOF\n"),'Static PDF framing');
$assert(str_contains($pdf,'/Count 2')&&str_contains($pdf,'/MediaBox [0 0 50.5 75]')&&str_contains($pdf,'/MediaBox [0 0 60 92.5]'),'Fixed two-page tree and exact sizes');
preg_match('/startxref\n([0-9]+)\n%%EOF\n$/D',$pdf,$m);$xref=(int)$m[1];$assert(substr($pdf,$xref,5)==="xref\n",'Cross-reference offset exact');
$lines=explode("\n",substr($pdf,$xref));$assert($lines[1]==='0 9','Eight objects plus free entry');
for($i=1;$i<=8;$i++){$offset=(int)substr($lines[$i+2],0,10);$assert(substr($pdf,$offset,strlen($i.' 0 obj'))===$i.' 0 obj','Exact object offset '.$i);}
$assert(CanonicalPdf::normalize(['not JPEG'])===null,'Non-JPEG denied');
$assert(CanonicalPdf::normalize([$jpeg(1801,80,0,0,0)])===null,'Dimension bound denied');
$assert(CanonicalPdf::normalize(array_fill(0,13,$one))===null,'Page count bound denied');
$assert(CanonicalPdf::normalize([1=>$one])===null,'Noncontiguous page sequence denied');
$assert(CanonicalPdf::normalize([$jpeg(1800,1800,0,0,0)])===null,'Per-page pixel bound enforced');
$bad=$result['geometry'];$bad[0]['width_pt_x2']=100;$assert(!CanonicalPdf::valid_geometry($bad,2),'Geometry inconsistency denied');
$assert(CanonicalPdf::recognize($pdf,$result['geometry'])!==null,'Recognizes exact fixed static PDF bytes');
$assert(CanonicalPdf::recognize($pdf."\n",$result['geometry'])===null,'Noncanonical extra bytes denied');
$base=CanonicalPdf::normalize([$jpeg(1000,1400,255,255,255)]);
$layout=['pages'=>1,'fields'=>[
    ['id'=>'client-sign','type'=>'signature','role'=>'client','required'=>true,'page'=>1,'x'=>.1,'y'=>.7,'width'=>.8,'height'=>.08],
    ['id'=>'agency-sign','type'=>'signature','role'=>'agency','required'=>true,'page'=>1,'x'=>.1,'y'=>.82,'width'=>.8,'height'=>.08]
]];
$fields=CanonicalPdf::signing_fields($layout,$base['geometry']);
$assert($fields!==null,'Exactly two separately assigned adequate signature rectangles');
$names=['client'=>'Fictional Client','agency'=>'Fictional Agency'];
$rendered=CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$layout,$names);
$assert($rendered!==null&&$rendered['pdf']!==$base['pdf']&&$rendered===CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$layout,$names),'Deterministic visible typed signature output, original not altered');
$assert(CanonicalPdf::recognize($rendered['pdf'],$rendered['geometry'])!==null&&$rendered['geometry'][0]['width_px']===1000,'Final output exact geometry and JPEG validation');
$unsupported=$layout;$unsupported['fields'][0]['type']='text';$assert(CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$unsupported,$names)===null,'Unsupported field denied');
$overlap=$layout;$overlap['fields'][1]['y']=.72;$assert(CanonicalPdf::signing_fields($overlap,$base['geometry'])===null,'Overlapping signatures denied');
$assert(CanonicalPdf::signing_name(str_repeat('A',80),$fields['client'])===null,'Unrenderable long signature fails closed');
$assert(CanonicalPdf::signing_name('Fictional 😀',$fields['client'])===null,'Unsupported Unicode signature fails closed');
