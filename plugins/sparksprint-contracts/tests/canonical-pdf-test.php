<?php
define('ABSPATH',__DIR__);
require dirname(__DIR__).'/includes/canonical-pdf.php';
require dirname(__DIR__).'/includes/field-values.php';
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
// Preserve the preceding two-signature fixture; exercise every supported scalar type separately.
$scalarLayout=$layout;
$spec=[
 ['client-text','text','client','Project Alpha'],['client-number','number','client','12.5'],
 ['client-currency','currency','client','123.45'],['client-percent','percentage','client','15.5'],
 ['client-date','date','client','2026-11-30'],['client-time','time','client','12:30'],
 ['client-initials','initials','client','AB'],['client-check','checkbox','client',false],
 ['agency-text','text','agency','Approved'],['system-utc-date','system-date','system',null],
 ['system-utc-time','system-time','system',null],
];
$clientValues=[];$agencyValues=[];
foreach($spec as $i=>[$id,$type,$role,$value]){
    $scalarLayout['fields'][]=['id'=>$id,'type'=>$type,'name'=>$id,'role'=>$role,'required'=>true,'page'=>1,'x'=>$i%2===0?.05:.5,'y'=>.04+.1*intdiv($i,2),'width'=>.4,'height'=>.08];
    if($role==='client')$clientValues[$id]=$value;elseif($role==='agency')$agencyValues[$id]=$value;
}
$scalarFields=CanonicalPdf::signing_fields($scalarLayout,$base['geometry']);
$assert($scalarFields!==null&&count($scalarFields['scalars'])===11,'All supported scalar descriptors fit nonoverlapping canonical rectangles');
$assert(CanonicalPdf::scalar_values($scalarFields,'client',$clientValues)===$clientValues,'Required scalar formats, exact decimal and explicit false checkbox validated');
$assert(CanonicalPdf::scalar_values($scalarFields,'agency',$agencyValues)===$agencyValues,'Agency values separately scoped');
$badValues=$clientValues;unset($badValues['client-check']);$assert(CanonicalPdf::scalar_values($scalarFields,'client',$badValues)===null,'Required checkbox omission rejected');
$badValues=$clientValues+['agency-text'=>'Wrong actor'];$assert(CanonicalPdf::scalar_values($scalarFields,'client',$badValues)===null,'Other signer values rejected');
$badValues=$clientValues+['system-utc-date'=>'2001-01-01'];$assert(CanonicalPdf::scalar_values($scalarFields,'client',$badValues)===null,'Forged system time rejected');
$badValues=$clientValues;$badValues['client-text']='Unicode é';$assert(CanonicalPdf::scalar_values($scalarFields,'client',$badValues)===null,'Unrenderable Unicode rejected');
$badValues=$clientValues;$badValues['client-text']=str_repeat('A',90);$assert(CanonicalPdf::scalar_values($scalarFields,'client',$badValues)===null,'Oversized scalar text rejected');
$badValues=$clientValues;$badValues['client-date']='2026-02-30';$assert(CanonicalPdf::scalar_values($scalarFields,'client',$badValues)===null,'Impossible date rejected');
$badValues=$clientValues;$badValues['client-currency']='12.345';$assert(CanonicalPdf::scalar_values($scalarFields,'client',$badValues)===null,'Currency excessive precision rejected');
$clock='2026-11-30T18:07:00+00:00';$system=CanonicalPdf::system_values($scalarFields,$clock);
$assert($system===['system-utc-date'=>'2026-11-30','system-utc-time'=>'18:07:00'],'System values derived only from final UTC event');
$scalarOutput=CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$scalarLayout,$names,['client'=>$clientValues,'agency'=>$agencyValues],$clock);
$assert($scalarOutput!==null&&$scalarOutput===CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$scalarLayout,$names,['client'=>$clientValues,'agency'=>$agencyValues],$clock),'Deterministic signed output with scalar marks');
$assert(CanonicalPdf::recognize($scalarOutput['pdf'],$scalarOutput['geometry'])!==null,'Scalar output exact canonical static object graph');
$assert(CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$scalarLayout,$names,['client'=>$clientValues,'agency'=>$agencyValues],null)===null,'System fields cannot render without authoritative event time');
$unsupported=$scalarLayout;$unsupported['fields'][2]['type']='image';$unsupported['fields'][2]['role']='system';$assert(CanonicalPdf::signing_fields($unsupported,$base['geometry'])===null,'Image cannot be a system scalar');
$unsupported=$scalarLayout;$unsupported['fields'][2]['type']='dropdown';$assert(CanonicalPdf::signing_fields($unsupported,$base['geometry'])===null,'Option field unsupported');

// Isolated image preprocessing only. Image/stamp execution remains denied.
require_once dirname(__DIR__).'/includes/image-value.php';
$png=static function(int $w,int $h):string{
    $im=imagecreatetruecolor($w,$h);$green=imagecolorallocate($im,24,148,53);imagefill($im,0,0,$green);
    ob_start();imagepng($im);return ob_get_clean();
};
foreach([$png(120,80),$jpeg(120,80,24,148,53)]as $sample){
    $normalized=\SparkSprint\Contracts\ImageValue::normalize($sample);
    $assert($normalized!==null&&$normalized===\SparkSprint\Contracts\ImageValue::normalize($sample),'Independent deterministic PNG/JPEG normalization');
    $assert($normalized['source_sha256']===hash('sha256',$sample)&&$normalized['normalized_sha256']===hash('sha256',$normalized['jpeg']),'Exact image source and normalized hashes');
    $decoded=imagecreatefromstring($normalized['jpeg']);$pixel=imagecolorat($decoded,60,40);
    $assert(abs((($pixel>>16)&255)-24)<12&&abs((($pixel>>8)&255)-148)<12&&abs(($pixel&255)-53)<12,'Re-encoded RGB image pixel fidelity');
}
$assert(\SparkSprint\Contracts\ImageValue::normalize($png(513,80))===null,'Image dimensions bounded before decoding');
$assert(\SparkSprint\Contracts\ImageValue::normalize($png(8,8))===null,'Unusable small image denied');
$assert(\SparkSprint\Contracts\ImageValue::normalize(str_repeat('x',262145))===null,'Image input byte cap');
$assert(\SparkSprint\Contracts\ImageValue::normalize('<svg xmlns="http://www.w3.org/2000/svg"><rect width="200" height="200"/></svg>')===null,'Non-raster image format unsupported');

// Additional isolated fixture: choices and fixed integer sum. Existing scalar fixture untouched.
$choiceLayout=$layout;
$spec=[
 ['client-choice','dropdown','client',['Standard','Premium'],null],
 ['agency-choice','radio','agency',['Accept','Decline'],null],
 ['client-units','number','client',null,null],
 ['agency-units','number','agency',null,null],
 ['total-units','calculated','system',null,['client-units','agency-units']]
];
foreach($spec as $i=>[$id,$type,$role,$opts,$inputs]){
    $f=['id'=>$id,'type'=>$type,'role'=>$role,'name'=>$id,'required'=>true,'page'=>1,'x'=>$i%2===0?.05:.5,'y'=>.05+.12*intdiv($i,2),'width'=>.4,'height'=>.08];
    if($opts!==null)$f['options']=$opts;if($inputs!==null)$f['inputs']=$inputs;$choiceLayout['fields'][]=$f;
}
$choiceFields=CanonicalPdf::signing_fields($choiceLayout,$base['geometry']);
$assert($choiceFields!==null,'Explicit choice and calculated descriptors validated');
$c=['client-choice'=>'Premium','client-units'=>'12'];$a=['agency-choice'=>'Accept','agency-units'=>'-3'];
$assert(CanonicalPdf::scalar_values($choiceFields,'client',$c)===$c,'Exact approved option and integer input retained');
$assert(CanonicalPdf::scalar_values($choiceFields,'agency',$a)===$a,'Separate agency choice and integer input retained');
$assert(CanonicalPdf::scalar_values($choiceFields,'client',['client-choice'=>'Unapproved','client-units'=>'12'])===null,'Unapproved choice rejected');
$assert(CanonicalPdf::scalar_values($choiceFields,'client',['client-choice'=>'Premium','client-units'=>'12.5'])===null,'Decimal calculation operand rejected');
$assert(CanonicalPdf::scalar_values($choiceFields,'client',$c+['total-units'=>'9'])===null,'Submitted calculation result rejected');
$assert(CanonicalPdf::system_values($choiceFields,$clock,$c+$a)===['total-units'=>'9'],'Fixed exact integer sum derived from signed role values');
$assert(CanonicalPdf::system_values($choiceFields,$clock,$c)===null,'Missing calculation operand rejected');
$bad=$choiceLayout;$bad['fields'][2]['options']=['Premium','Premium'];$assert(CanonicalPdf::signing_fields($bad,$base['geometry'])===null,'Duplicate options rejected');
$bad=$choiceLayout;$bad['fields'][6]['inputs']=['client-units','total-units'];$assert(CanonicalPdf::signing_fields($bad,$base['geometry'])===null,'Calculation cycle/non-number rejected');
$bad=$choiceLayout;$bad['fields'][4]['required']=false;$assert(CanonicalPdf::signing_fields($bad,$base['geometry'])===null,'Optional calculation operand rejected');
$res=CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$choiceLayout,$names,['client'=>$c,'agency'=>$a],$clock);
$assert($res!==null&&$res===CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$choiceLayout,$names,['client'=>$c,'agency'=>$a],$clock),'Deterministic choice and calculated marks on exact static PDF');

// Independent role-bound decorative preview, never a signer upload or signing state.
$descriptor=['field_id'=>'client-logo','role'=>'client','type'=>'image','rect'=>['page'=>1,'x'=>20,'y'=>50,'width'=>280,'height'=>150]];
$source=$png(120,80);$snapshot=str_repeat('a',64);
$review=\SparkSprint\Contracts\ImageValue::prepare($source,$descriptor,$snapshot,'client',123);
$assert($review!==null&&$review['image']['source_sha256']===hash('sha256',$source),'Decorative image review binds source hash, exact role, actor and field');
$assert(\SparkSprint\Contracts\ImageValue::prepare($source,$descriptor,$snapshot,'agency',123)===null,'Other-role image review rejected');
$assert(\SparkSprint\Contracts\ImageValue::prepare($source,$descriptor,$snapshot,'client',0)===null,'Unbound actor denied');
$bad=$descriptor;$bad['type']='signature';$assert(\SparkSprint\Contracts\ImageValue::prepare($source,$bad,$snapshot,'client',123)===null,'Decorative pipeline cannot handle signature field');
$preview=\SparkSprint\Contracts\ImageValue::preview($review);
$assert($preview!==null&&$preview===\SparkSprint\Contracts\ImageValue::preview($review),'Deterministic exact labelled decorative preview');
$assert($preview['preview_sha256']===hash('sha256',$preview['png']),'Preview SHA bound to exact PNG bytes');
$im=imagecreatefromstring($preview['png']);$assert(imagesx($im)===280&&imagesy($im)===150,'Exact review rectangle geometry');
$pixel=imagecolorat($im,140,87);$assert(abs((($pixel>>16)&255)-24)<12&&abs((($pixel>>8)&255)-148)<12&&abs(($pixel&255)-53)<12,'Bounded preview retains visible decorative image color');
$bad=$review;$bad['image']['normalized_sha256']=str_repeat('0',64);$assert(\SparkSprint\Contracts\ImageValue::preview($bad)===null,'Wrong normalized hash denied');
$bad=$review;$bad['rect']['width']=1810;$assert(\SparkSprint\Contracts\ImageValue::preview($bad)===null,'Invalid rectangle denied');
$other=\SparkSprint\Contracts\ImageValue::prepare($source,$descriptor,str_repeat('b',64),'client',123);
$assert(\SparkSprint\Contracts\ImageValue::review_digest($other)!==$preview['review_sha256'],'Different frozen snapshot changes review digest');

// Signer-specific UTC timestamp fixture, independent from earlier scalar and choice fixtures.
$timeLayout=$layout;
foreach([
 ['client-sign-date','signing-date','client'],['client-sign-time','signing-time','client'],
 ['agency-sign-date','signing-date','agency'],['agency-sign-time','signing-time','agency']
]as $i=>[$id,$type,$signer]){
    $timeLayout['fields'][]=['id'=>$id,'name'=>$id,'type'=>$type,'role'=>'system','signer'=>$signer,'required'=>true,'page'=>1,'x'=>$i%2===0?.05:.5,'y'=>.05+.12*intdiv($i,2),'width'=>.4,'height'=>.08];
}
$timeFields=CanonicalPdf::signing_fields($timeLayout,$base['geometry']);
$assert($timeFields!==null,'Signer-specific system descriptors require explicit assigned event');
$clientClock='2026-11-29T23:59:58+00:00';$agencyClock='2026-11-30T00:00:07+00:00';
$expected=['client-sign-date'=>'2026-11-29','client-sign-time'=>'23:59:58','agency-sign-date'=>'2026-11-30','agency-sign-time'=>'00:00:07'];
$assert(CanonicalPdf::system_values($timeFields,$agencyClock,[],$clientClock)===$expected,'Separate immutable signer event timestamps across UTC midnight');
$assert(CanonicalPdf::system_values($timeFields,$agencyClock)===null,'Missing client event timestamp denied');
$assert(CanonicalPdf::system_values($timeFields,$clientClock,[],$agencyClock)===null,'Out-of-order event timestamps denied');
$assert(CanonicalPdf::system_values($timeFields,$agencyClock,[],'2026-02-30T23:59:58+00:00')===null,'Impossible client UTC date rejected');
$assert(CanonicalPdf::scalar_values($timeFields,'client',['client-sign-time'=>'12:00:00'])===null,'Signer cannot supply system signing time');
$bad=$timeLayout;$bad['fields'][2]['signer']='system';$assert(CanonicalPdf::signing_fields($bad,$base['geometry'])===null,'Unknown event binding denied');
$bad=$timeLayout;unset($bad['fields'][2]['signer']);$assert(CanonicalPdf::signing_fields($bad,$base['geometry'])===null,'Legacy unbound signing field cannot issue');
$timeOutput=CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$timeLayout,$names,[],$agencyClock,$clientClock);
$assert($timeOutput!==null&&$timeOutput===CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$timeLayout,$names,[],$agencyClock,$clientClock),'Deterministic separate UTC date/time rendered on exact signed PDF');

// Identity/contact/detail fields are typed values, not proof of identity or verified contact.
$detailLayout=$layout;
$spec=[
 ['typed-name','name','client','Fictional Person'],
 ['typed-company','company','client','Example Company'],
 ['typed-title','title','agency','Account Lead'],
 ['typed-email','email','client','a@example.test'],
 ['typed-phone','phone','agency','+1 555 010 0200'],
 ['typed-address','address','client',"100 Example Road\nExample City"],
 ['typed-note','multiline','agency',"Line one\nLine two\nLine three\nLine four"]
];
$c=[];$a=[];
foreach($spec as $i=>[$id,$type,$role,$value]){
    $detailLayout['fields'][]=['id'=>$id,'type'=>$type,'name'=>$id,'role'=>$role,'required'=>true,'page'=>1,'x'=>$i%2===0?.04:.51,'y'=>.03+.15*intdiv($i,2),'width'=>.45,'height'=>.12];
    if($role==='client')$c[$id]=$value;else $a[$id]=$value;
}
$detailFields=CanonicalPdf::signing_fields($detailLayout,$base['geometry']);
$assert($detailFields!==null,'Explicit identity/contact/multiline descriptors approved with exact rectangles');
$assert(CanonicalPdf::scalar_values($detailFields,'client',$c)===$c&&CanonicalPdf::scalar_values($detailFields,'agency',$a)===$a,'Exact role-scoped detail values retained');
$crlf=$c;$crlf['typed-address']="100 Example Road\r\nExample City";$assert(CanonicalPdf::scalar_values($detailFields,'client',$crlf)===$c,'Native CRLF textarea normalization to LF');
$bad=$c;$bad['typed-email']='not-email';$assert(CanonicalPdf::scalar_values($detailFields,'client',$bad)===null,'Invalid email rejected');
$bad=$a;$bad['typed-phone']='abc 555';$assert(CanonicalPdf::scalar_values($detailFields,'agency',$bad)===null,'Invalid phone rejected');
$bad=$c;$bad['typed-name']='Example é';$assert(CanonicalPdf::scalar_values($detailFields,'client',$bad)===null,'Unrenderable Unicode denied');
$bad=$a;$bad['typed-note']="1\n2\n3\n4\n5";$assert(CanonicalPdf::scalar_values($detailFields,'agency',$bad)===null,'More than four lines rejected');
$bad=$a;$bad['typed-note']="Line one\n\nLine three";$assert(CanonicalPdf::scalar_values($detailFields,'agency',$bad)===null,'Blank interior line denied');
$bad=$a;$bad['typed-note']="Line\tone";$assert(CanonicalPdf::scalar_values($detailFields,'agency',$bad)===null,'Tab denied by fixed renderer');
$bad=$a;$bad['typed-note']=str_repeat('X',80);$assert(CanonicalPdf::scalar_values($detailFields,'agency',$bad)===null,'Line cannot overflow frozen rectangle');
$bad=$detailLayout;$bad['fields'][8]['height']=.04;$small=CanonicalPdf::signing_fields($bad,$base['geometry']);
$assert($small!==null&&CanonicalPdf::scalar_values($small,'agency',$a)===null,'Four-line value cannot fit short rectangle');
$bad=$detailLayout;$bad['fields'][2]['type']='reference';$bad['fields'][2]['role']='system';$assert(CanonicalPdf::signing_fields($bad,$base['geometry'])!==null,'System reference now uses allocated test record identity');
$res=CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$detailLayout,$names,['client'=>$c,'agency'=>$a]);
$assert($res!==null&&$res===CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$detailLayout,$names,['client'=>$c,'agency'=>$a]),'Deterministic visible identity/contact/multiline marks with exact audit values');

// Clear reference semantics: allocated signing-test record ID; not contract or invoice number.
$refLayout=$layout;$refLayout['fields'][]=['id'=>'test-ref','name'=>'Signing test reference','type'=>'reference','role'=>'system','required'=>true,'page'=>1,'x'=>.1,'y'=>.1,'width'=>.7,'height'=>.08];
$refFields=CanonicalPdf::signing_fields($refLayout,$base['geometry']);
$assert($refFields!==null&&CanonicalPdf::has_reference($refFields),'System record reference recognized');
$assert(CanonicalPdf::system_values($refFields,$clock,[],null,12345)===['test-ref'=>'SS-PDF-12345'],'Exact allocated reference derived from frozen ID');
$assert(CanonicalPdf::system_values($refFields,$clock)===null&&CanonicalPdf::reference(0)===null,'Missing invalid allocated reference rejected');
$assert(CanonicalPdf::scalar_values($refFields,'client',['test-ref'=>'SS-PDF-12345'])===null,'Human supplied reference rejected');
$bad=$refLayout;$bad['fields'][2]['role']='client';$assert(CanonicalPdf::signing_fields($bad,$base['geometry'])===null,'Reference is system-only');
$bad=$refLayout;$bad['fields'][2]['width']=.15;$assert(CanonicalPdf::signing_fields($bad,$base['geometry'])===null,'Worst-case reference string must fit approved rectangle');
$refOut=CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$refLayout,$names,[],$clock,null,12345);
$assert($refOut!==null&&$refOut===CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$refLayout,$names,[],$clock,null,12345),'Exact deterministic reference PDF');
$assert(CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$refLayout,$names,[],$clock,null,12346)['pdf']!==$refOut['pdf'],'Different allocated IDs produce different reference marks');

// Test-only image/stamp field renderer. Required decorative images do not replace typed signatures.
$imageLayout=$layout;
$imageLayout['fields'][]=['id'=>'client-art','name'=>'Fictional artwork','type'=>'image','role'=>'client','required'=>true,'page'=>1,'x'=>.05,'y'=>.1,'width'=>.4,'height'=>.15];
$imageLayout['fields'][]=['id'=>'agency-art','name'=>'Fictional decorative stamp','type'=>'stamp','role'=>'agency','required'=>false,'page'=>1,'x'=>.55,'y'=>.1,'width'=>.4,'height'=>.15];
$imageFields=CanonicalPdf::signing_fields($imageLayout,$base['geometry']);
$assert($imageFields!==null&&count($imageFields['images'])===2,'One decorative image/stamp per role; typed signatures remain mandatory');
$clientImage=\SparkSprint\Contracts\ImageValue::prepare($png(120,80),$imageFields['images']['client'],str_repeat('d',64),'client',123);
$agencyImage=\SparkSprint\Contracts\ImageValue::prepare($jpeg(100,80,190,60,30),$imageFields['images']['agency'],str_repeat('d',64),'agency',456);
$assert($clientImage&&$agencyImage,'Independent role-bound decorated image review objects');
$assert(CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$imageLayout,$names)===null,'Required decorative image cannot be missing');
$assert(CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$imageLayout,$names,[],null,null,null,['client'=>$agencyImage])===null,'Wrong-role image rejected');
$imgOut=CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$imageLayout,$names,[],null,null,null,['client'=>$clientImage,'agency'=>$agencyImage]);
$assert($imgOut!==null&&$imgOut===CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$imageLayout,$names,[],null,null,null,['client'=>$clientImage,'agency'=>$agencyImage]),'Exact deterministic decorative raster output');
$assert(CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$imageLayout,$names,[],null,null,null,['client'=>$clientImage])!==null,'Optional decorative stamp may be omitted');
$bad=$imageLayout;$bad['fields'][3]['role']='client';$assert(CanonicalPdf::signing_fields($bad,$base['geometry'])===null,'Multiple decorative fields for one role denied');
$pages=CanonicalPdf::recognize($imgOut['pdf'],$imgOut['geometry']);$im=imagecreatefromstring($pages[0]['jpeg']);$r=$imageFields['images']['client']['rect'];
$pixel=imagecolorat($im,$r['x']+intdiv($r['width'],2),$r['y']+intdiv($r['height'],2)+10);
$assert(abs((($pixel>>16)&255)-24)<20&&abs((($pixel>>8)&255)-148)<20&&abs(($pixel&255)-53)<20,'Final PDF contains visible client decorative pixels within exact rectangle');
$navy=0;
for($y=$r['y'];$y<$r['y']+24;$y++)for($x=$r['x'];$x<$r['x']+$r['width'];$x++){
    $rgb=imagecolorat($im,$x,$y);$red=($rgb>>16)&255;$green=($rgb>>8)&255;$blue=$rgb&255;
    if($red<100&&$green<130&&$blue>$red+15)$navy++;
}
$assert($navy>30,'Burned-in decorative not-signature caption visible above image pixels');

// Plain-text attachment only: reference is content fingerprint, never PDF embedded file.
require_once dirname(__DIR__).'/includes/text-attachment.php';
$attLayout=$layout;
$attLayout['fields'][]=['id'=>'client-notes','name'=>'Fictional plain text','type'=>'attachment','role'=>'client','required'=>true,'page'=>1,'x'=>.05,'y'=>.1,'width'=>.4,'height'=>.08];
$attLayout['fields'][]=['id'=>'agency-notes','name'=>'Fictional optional notes','type'=>'attachment','role'=>'agency','required'=>false,'page'=>1,'x'=>.55,'y'=>.1,'width'=>.4,'height'=>.08];
$attFields=CanonicalPdf::signing_fields($attLayout,$base['geometry']);
$assert($attFields!==null&&count($attFields['attachments'])===2,'One bounded plain-text attachment per role');
$source="Fictional instructions\r\nSecond line";$normalized="Fictional instructions\nSecond line";$att=\SparkSprint\Contracts\TextAttachment::prepare($source,$attFields['attachments']['client'],str_repeat('e',64),'client',123);
$assert($att!==null&&$att['text']===$normalized&&$att['source_sha256']===hash('sha256',$source)&&$att['normalized_sha256']===hash('sha256',$normalized),'Exact source and normalized plain-text SHA; CRLF normalization');
$assert(\SparkSprint\Contracts\TextAttachment::reference($att)==='TXT-'.substr(hash('sha256',$normalized),0,12),'Stable printable non-unique content fingerprint');
foreach(["<script>fictional</script>","Unicode é","A\tB",str_repeat('A',4097)," \n "]as $bad)$assert(\SparkSprint\Contracts\TextAttachment::prepare($bad,$attFields['attachments']['client'],str_repeat('e',64),'client',123)===null,'Invalid or over-limit attachment text rejected');
$assert(\SparkSprint\Contracts\TextAttachment::prepare($source,$attFields['attachments']['client'],str_repeat('e',64),'agency',123)===null,'Wrong role attachment denied');
$assert(CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$attLayout,$names)===null,'Required attachment cannot be omitted');
$attOut=CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$attLayout,$names,[],null,null,null,[],['client'=>$att]);
$assert($attOut!==null&&$attOut===CanonicalPdf::render_signed($base['pdf'],$base['geometry'],$attLayout,$names,[],null,null,null,[],['client'=>$att]),'Deterministic final PDF content fingerprint; optional attachment omitted');
$assert(CanonicalPdf::recognize($attOut['pdf'],$attOut['geometry'])!==null,'No extra PDF attachment objects; exact static graph');

// Ink-only marks preserve non-ink colored background inside former white patch.
$colored=CanonicalPdf::normalize([$jpeg(1000,1400,200,180,120)]);
$inkLayout=$layout;$inkLayout['fields'][]=['id'=>'ink-text','type'=>'text','role'=>'client','name'=>'Ink only','required'=>true,'page'=>1,'x'=>.1,'y'=>.1,'width'=>.7,'height'=>.08];
$inkFields=CanonicalPdf::signing_fields($inkLayout,$colored['geometry']);
$inkOut=CanonicalPdf::render_signed($colored['pdf'],$colored['geometry'],$inkLayout,$names,['client'=>['ink-text'=>'A B'],'agency'=>[]]);
$assert($inkOut!==null,'Ink-only colored signature and scalar rendering');
$coloredPage=CanonicalPdf::recognize($inkOut['pdf'],$inkOut['geometry']);$im=imagecreatefromstring($coloredPage[0]['jpeg']);
foreach([[$inkFields['client']['rect'],3],[$inkFields['scalars'][0]['rect'],1]] as [$r,$space]){
    $x=$r['x']+4+(2*$space+1)*imagefontwidth(5);$y=$r['y']+4+imagefontheight(5);
    $pixel=imagecolorat($im,$x,$y);
    $assert(abs((($pixel>>16)&255)-200)<32&&abs((($pixel>>8)&255)-180)<32&&abs(($pixel&255)-120)<32,'Space inside printed mark retains colored source background within JPEG tolerance');
}

// Explicit multi-placement signatures and initials on distinct pages, same typed values only.
$multiBase=CanonicalPdf::normalize([$jpeg(1000,1400,255,255,255),$jpeg(1000,1400,255,255,255)]);
$multiLayout=$layout;$multiLayout['pages']=2;
foreach([
 ['client-extra','signature','client',true,.05,.08,.7],
 ['agency-extra','signature','agency',false,.05,.22,.7],
 ['client-init-a','initials','client',true,.05,.36,.3],
 ['client-init-b','initials','client',true,.5,.36,.3],
 ['agency-init','initials','agency',true,.05,.5,.3],
]as [$id,$type,$role,$required,$x,$y,$w]){
    $multiLayout['fields'][]=['id'=>$id,'name'=>$id,'type'=>$type,'role'=>$role,'required'=>$required,'page'=>2,'x'=>$x,'y'=>$y,'width'=>$w,'height'=>.08];
}
$multiFields=CanonicalPdf::signing_fields($multiLayout,$multiBase['geometry']);
$assert($multiFields!==null&&count($multiFields['placements']['client'])===4&&count($multiFields['placements']['agency'])===3&&!isset($multiFields['scalars']),'Multiple signature and initials placements distinguished by role and frozen field IDs');
$cids=['client-sign','client-extra','client-init-a','client-init-b'];$aids=['agency-sign','agency-init'];
$cv=CanonicalPdf::placement_values($multiFields,'client',$names['client'],'FC',$cids);
$av=CanonicalPdf::placement_values($multiFields,'agency',$names['agency'],'FA',$aids);
$assert($cv===['client-sign'=>$names['client'],'client-extra'=>$names['client'],'client-init-a'=>'FC','client-init-b'=>'FC']&&$av===['agency-sign'=>$names['agency'],'agency-init'=>'FA'],'Same own typed name and initials per explicitly selected placement');
$assert(CanonicalPdf::placement_values($multiFields,'client',$names['client'],'FC',array_slice($cids,0,3))===null,'Missing required assigned placement denied');
$assert(CanonicalPdf::placement_values($multiFields,'client',$names['client'],'FC',array_merge($cids,['agency-extra']))===null,'Other role placement denied');
$assert(CanonicalPdf::placement_values($multiFields,'client',$names['client'],'FC',array_merge($cids,['client-sign']))===null,'Duplicate placement confirmation denied');
$bad=$cv;$bad['client-init-b']='FA';$assert(!CanonicalPdf::validate_placement_values($multiFields,'client',$names['client'],$bad),'Different initials within same signer record denied');
$assert(CanonicalPdf::render_signed($multiBase['pdf'],$multiBase['geometry'],$multiLayout,$names)===null,'No automatic multi-placement without explicit confirmations');
$multiOut=CanonicalPdf::render_signed($multiBase['pdf'],$multiBase['geometry'],$multiLayout,$names,[],null,null,null,[],[],['client'=>$cv,'agency'=>$av]);
$assert($multiOut!==null&&$multiOut===CanonicalPdf::render_signed($multiBase['pdf'],$multiBase['geometry'],$multiLayout,$names,[],null,null,null,[],[],['client'=>$cv,'agency'=>$av]),'Deterministic exact multi-page explicit placement result');
$legacy=$layout;$legacy['fields'][]=['id'=>'legacy-init-a','type'=>'initials','role'=>'client','name'=>'Initial A','required'=>true,'page'=>1,'x'=>.1,'y'=>.1,'width'=>.3,'height'=>.08];$legacy['fields'][]=['id'=>'legacy-init-b','type'=>'initials','role'=>'client','name'=>'Initial B','required'=>true,'page'=>1,'x'=>.5,'y'=>.1,'width'=>.3,'height'=>.08];
$legacyFields=CanonicalPdf::signing_fields($legacy,$base['geometry']);$assert($legacyFields!==null&&!isset($legacyFields['placements'])&&count($legacyFields['scalars'])===2,'Existing one-signature multiple-initial scalar layouts unchanged');
$legacy['fields'][3]['confirm_placement']=true;$opted=CanonicalPdf::signing_fields($legacy,$base['geometry']);$assert(isset($opted['placements'])&&!isset($opted['scalars']),'Explicit opt-in moves old placement design into new confirmation workflow only for new revision');

// Repeat full own name ten times only after each explicitly locked placement.
$nameLayout=$layout;$nameLayout['pages']=2;
for($i=0;$i<10;$i++){
    $f=['id'=>'client-name-'.($i+1),'type'=>'name','role'=>'client','name'=>'Client name '.($i+1),'required'=>true,'page'=>2,'x'=>$i%2===0?.04:.53,'y'=>.03+.17*intdiv($i,2),'width'=>.43,'height'=>.08];
    if($i===9)$f['confirm_placement']=true;$nameLayout['fields'][]=$f;
}
$nameFields=CanonicalPdf::signing_fields($nameLayout,$multiBase['geometry']);
$assert($nameFields!==null&&count($nameFields['placements']['client'])===11&&!isset($nameFields['scalars']),'Ten repeated name placements enter same own-name confirmation group');
$nameIds=['client-sign'];for($i=1;$i<=10;$i++)$nameIds[]='client-name-'.$i;
$nv=CanonicalPdf::placement_values($nameFields,'client',$names['client'],null,$nameIds);$an=CanonicalPdf::placement_values($nameFields,'agency',$names['agency'],null,['agency-sign']);
$assert(count($nv)===11&&count(array_unique($nv))===1&&$nv['client-name-10']===$names['client'],'Same unprefixed own typed name value assigned only to selected name placements');
$assert(CanonicalPdf::placement_values($nameFields,'client',$names['client'],null,array_slice($nameIds,0,10))===null,'Missing tenth required name denied');
$bad=$nv;$bad['client-name-6']='Other person';$assert(!CanonicalPdf::validate_placement_values($nameFields,'client',$names['client'],$bad),'Different name cannot be supplied to one placement');
$nameOut=CanonicalPdf::render_signed($multiBase['pdf'],$multiBase['geometry'],$nameLayout,$names,[],null,null,null,[],[],['client'=>$nv,'agency'=>$an]);
$assert($nameOut!==null&&$nameOut===CanonicalPdf::render_signed($multiBase['pdf'],$multiBase['geometry'],$nameLayout,$names,[],null,null,null,[],[],['client'=>$nv,'agency'=>$an]),'Repeated full name marks render deterministically across pages');
$legacyNames=$nameLayout;unset($legacyNames['fields'][11]['confirm_placement']);$legacyNameFields=CanonicalPdf::signing_fields($legacyNames,$multiBase['geometry']);
$assert($legacyNameFields!==null&&!isset($legacyNameFields['placements'])&&count($legacyNameFields['scalars'])===10,'Legacy repeated names remain independent scalar fields until explicit new opt-in');

// Fictional normalized strokes: no actual signature, imported image or arbitrary code.
require_once dirname(__DIR__).'/includes/drawn-value.php';
$drawLayout=$layout;
$drawLayout['fields'][0]['allow_drawn']=true;
$drawLayout['fields'][]=['id'=>'draw-init','type'=>'initials','role'=>'client','name'=>'Fictional initials','required'=>true,'page'=>1,'x'=>.1,'y'=>.2,'width'=>.4,'height'=>.12,'allow_drawn'=>true];
$drawFields=CanonicalPdf::signing_fields($drawLayout,$colored['geometry']);
$assert($drawFields!==null&&$drawFields['drawn_types']===['client'=>['signature'=>true,'initials'=>true]]&&isset($drawFields['placements']),'Owner opted exact human role and kind into drawing adoption');
$strokes=[[[100,100],[200,250],[400,60],[600,230],[900,90]]];
$initialStrokes=[[[100,240],[250,40],[400,240]],[[500,50],[800,50],[650,250]]];
$mark=\SparkSprint\Contracts\DrawnValue::normalize($strokes);
$assert($mark!==null&&$mark['sha256']===hash('sha256',json_encode($strokes)),'Exact normalized finite integer stroke/hash evidence');
foreach([[],[[[1,1]]],[[[1,1],[2,2]]],[[[1,1],[1001,100]]],[[[1.5,1],[200,200]]],array_fill(0,13,[[100,100],[200,200]]),[array_fill(0,257,[100,100])]]as $bad)
    $assert(\SparkSprint\Contracts\DrawnValue::normalize($bad)===null,'Malformed, tiny or over-limit strokes rejected');
$cp=CanonicalPdf::placement_values($drawFields,'client',$names['client'],'FC',['client-sign','draw-init']);
$ap=CanonicalPdf::placement_values($drawFields,'agency',$names['agency'],null,['agency-sign']);
$draws=CanonicalPdf::drawing_adoptions($drawFields,'client',$cp,['signature'=>$strokes,'initials'=>$initialStrokes]);
$assert($draws!==null&&count($draws)===2&&CanonicalPdf::validate_drawings($drawFields,'client',$cp,$draws),'Own authorized drawing adoption maps only selected signature/initial kinds');
$assert(CanonicalPdf::drawing_adoptions($drawFields,'agency',$ap,['signature'=>$strokes])===null,'Other role cannot adopt drawing without owner permission');
$assert(CanonicalPdf::drawing_adoptions($drawFields,'client',[],['signature'=>$strokes])===null,'Drawing cannot be adopted without explicit selected mark placements');
$bad=$draws;$bad['signature']['sha256']=str_repeat('0',64);$assert(!CanonicalPdf::validate_drawings($drawFields,'client',$cp,$bad),'Drawn stroke hash mismatch rejected');
$drawOut=CanonicalPdf::render_signed($colored['pdf'],$colored['geometry'],$drawLayout,$names,[],null,null,null,[],[],['client'=>$cp,'agency'=>$ap],['client'=>$draws,'agency'=>[]]);
$assert($drawOut!==null&&$drawOut===CanonicalPdf::render_signed($colored['pdf'],$colored['geometry'],$drawLayout,$names,[],null,null,null,[],[],['client'=>$cp,'agency'=>$ap],['client'=>$draws,'agency'=>[]]),'Deterministic ink-only fictional drawn output');
$drawPages=CanonicalPdf::recognize($drawOut['pdf'],$drawOut['geometry']);$im=imagecreatefromstring($drawPages[0]['jpeg']);
$r=$drawFields['client']['rect'];$pixel=imagecolorat($im,$r['x']+2,$r['y']+2);
$assert(abs((($pixel>>16)&255)-200)<32&&abs((($pixel>>8)&255)-180)<32&&abs(($pixel&255)-120)<32,'Drawn mark leaves source raster background outside strokes');
$navy=0;for($y=$r['y'];$y<$r['y']+$r['height'];$y++)for($x=$r['x'];$x<$r['x']+$r['width'];$x++){
    $rgb=imagecolorat($im,$x,$y);$red=($rgb>>16)&255;$green=($rgb>>8)&255;$blue=$rgb&255;
    if($red<100&&$green<130&&$blue>$red+15)$navy++;
}
$assert($navy>30,'Drawn fictional signature visible inside approved rectangle');
$assert(!isset($nameFields['drawn_types']),'Prior v5 placement records do not gain drawing permission silently');

// Exact transparent PNG alpha and backward-readable opaque preview schema.
$rgba=imagecreatetruecolor(120,80);imagealphablending($rgba,false);imagesavealpha($rgba,true);imagefill($rgba,0,0,0x7FABCDEF);
imagefilledrectangle($rgba,25,15,94,64,imagecolorallocatealpha($rgba,24,148,53,0));
imagefilledrectangle($rgba,50,30,69,49,imagecolorallocatealpha($rgba,200,40,20,64));
ob_start();imagepng($rgba);$alphaSource=ob_get_clean();
$alphaReview=\SparkSprint\Contracts\ImageValue::prepare($alphaSource,$imageFields['images']['client'],str_repeat('f',64),'client',123);
$assert($alphaReview!==null&&$alphaReview['schema']==='decorative-raster-review-v2-rgba'&&isset($alphaReview['png_base64'])&&!isset($alphaReview['jpeg_base64']),'New PNG review retains sanitized RGBA bytes');
$normPng=base64_decode($alphaReview['png_base64'],true);$normImage=imagecreatefromstring($normPng);
$assert(imagecolorat($normImage,0,0)===0x7F000000,'Fully transparent hidden RGB stripped');
$partial=imagecolorsforindex($normImage,imagecolorat($normImage,60,40));$assert(abs($partial['alpha']-64)<=1&&$partial['red']===200,'Partial alpha and visible RGB retained');
$alphaPreview=\SparkSprint\Contracts\ImageValue::preview($alphaReview);
$assert($alphaPreview!==null&&$alphaPreview===\SparkSprint\Contracts\ImageValue::preview($alphaReview),'Exact deterministic transparent labelled preview');
$alphaIm=imagecreatefromstring($alphaPreview['png']);$assert(((imagecolorat($alphaIm,0,0)>>24)&127)===127,'Transparent preview margin, no white rectangle');
$opaqueReview=\SparkSprint\Contracts\ImageValue::prepare($png(120,80),$imageFields['images']['client'],str_repeat('f',64),'client',123);
$assert($opaqueReview&&$opaqueReview['schema']==='decorative-raster-review-v2-rgba','Opaque PNG also has deterministic canonical RGBA schema');
$legacyNorm=\SparkSprint\Contracts\ImageValue::normalize($png(120,80));$legacyJpeg=$legacyNorm['jpeg'];unset($legacyNorm['jpeg']);
$legacyReview=['schema'=>'decorative-raster-review-v1','snapshot_sha256'=>str_repeat('f',64),'field_id'=>$imageFields['images']['client']['field_id'],'type'=>'image','role'=>'client','actor'=>123,'rect'=>$imageFields['images']['client']['rect'],'image'=>$legacyNorm,'jpeg_base64'=>base64_encode($legacyJpeg)];
$legacyPreview=\SparkSprint\Contracts\ImageValue::preview($legacyReview);
$assert($legacyPreview&&imagecolorat(imagecreatefromstring($legacyPreview['png']),0,0)===0xFFFFFF,'Legacy opaque PNG-as-JPEG review remains readable with original white preview');
$alphaOut=CanonicalPdf::render_signed($colored['pdf'],$colored['geometry'],$imageLayout,$names,[],null,null,null,['client'=>$alphaReview]);
$assert($alphaOut!==null,'Transparent RGBA composited into exact canonical raster PDF');
$alphaPages=CanonicalPdf::recognize($alphaOut['pdf'],$alphaOut['geometry']);$alphaFinal=imagecreatefromstring($alphaPages[0]['jpeg']);$ar=$imageFields['images']['client']['rect'];
$pixel=imagecolorat($alphaFinal,$ar['x']+5,$ar['y']+$ar['height']-5);
$assert(abs((($pixel>>16)&255)-200)<32&&abs((($pixel>>8)&255)-180)<32&&abs(($pixel&255)-120)<32,'Transparent image field margin retains exact original color within JPEG tolerance');
$noise=imagecreatetruecolor(303,184);imagealphablending($noise,false);imagesavealpha($noise,true);mt_srand(318);
for($y=0;$y<184;$y++)for($x=0;$x<303;$x++)imagesetpixel($noise,$x,$y,(mt_rand(0,126)<<24)|(mt_rand(0,255)<<16)|(mt_rand(0,255)<<8)|mt_rand(0,255));
ob_start();imagepng($noise);$noisePng=ob_get_clean();
$bounded=\SparkSprint\Contracts\ImageValue::normalize_rgba($noisePng);
$assert($bounded&&$bounded['source_width']===303&&$bounded['width']<303&&$bounded['normalized_bytes']<=16384,'Deterministic bounded downscale handles large transparent inputs');

// Pinned offline Allura style adoption for fictional own typed marks only.
require_once dirname(__DIR__).'/includes/script-value.php';
$assert(\SparkSprint\Contracts\ScriptValue::ready(),'Pinned bundled Allura TTF, OFL and GD FreeType available');
$scriptLayout=$layout;$scriptLayout['fields'][0]['allow_script']=true;$scriptLayout['fields'][0]['allow_drawn']=true;
$scriptLayout['fields'][]=['id'=>'script-init','type'=>'initials','role'=>'client','name'=>'Fictional initials style','required'=>true,'page'=>1,'x'=>.1,'y'=>.2,'width'=>.4,'height'=>.12,'allow_script'=>true];
$scriptFields=CanonicalPdf::signing_fields($scriptLayout,$colored['geometry']);
$assert($scriptFields!==null&&$scriptFields['script_types']===['client'=>['signature'=>true,'initials'=>true]],'Owner explicitly allows pinned style only for own role and mark kind');
$sp=CanonicalPdf::placement_values($scriptFields,'client',$names['client'],'FC',['client-sign','script-init']);
$sa=CanonicalPdf::placement_values($scriptFields,'agency',$names['agency'],null,['agency-sign']);
$style=CanonicalPdf::script_adoptions($scriptFields,'client',$sp,['signature'=>'allura-v1','initials'=>'allura-v1']);
$assert($style!==null&&$style['signature']['text']===$names['client']&&$style['initials']['text']==='FC'&&$style['signature']['font_sha256']===\SparkSprint\Contracts\ScriptValue::FONT_SHA256,'Pinned script style binds exact own typed value and font digest');
$assert(CanonicalPdf::script_adoptions($scriptFields,'agency',$sa,['signature'=>'allura-v1'])===null,'Other role cannot adopt unapproved script style');
$assert(CanonicalPdf::script_adoptions($scriptFields,'client',$sp,['signature'=>'arbitrary-font'])===null,'Arbitrary style or font denied');
$assert(CanonicalPdf::script_adoptions($scriptFields,'client',[],['signature'=>'allura-v1'])===null,'No script adoption without explicit selected placement');
$drawConflict=CanonicalPdf::drawing_adoptions($scriptFields,'client',$sp,['signature'=>$strokes]);
$assert($drawConflict&&CanonicalPdf::script_adoptions($scriptFields,'client',$sp,['signature'=>'allura-v1'],$drawConflict)===null,'Drawn and script appearance are mutually exclusive for same kind');
$bad=$style;$bad['signature']['font_sha256']=str_repeat('0',64);$assert(!CanonicalPdf::validate_scripts($scriptFields,'client',$sp,$bad),'Changed pinned font digest denied');
$bad=$style;$bad['signature']['sha256']=str_repeat('0',64);$assert(!CanonicalPdf::validate_scripts($scriptFields,'client',$sp,$bad),'Changed adoption digest denied');
$scriptOut=CanonicalPdf::render_signed($colored['pdf'],$colored['geometry'],$scriptLayout,$names,[],null,null,null,[],[],['client'=>$sp,'agency'=>$sa],[],['client'=>$style,'agency'=>[]]);
$assert($scriptOut!==null&&$scriptOut===CanonicalPdf::render_signed($colored['pdf'],$colored['geometry'],$scriptLayout,$names,[],null,null,null,[],[],['client'=>$sp,'agency'=>$sa],[],['client'=>$style,'agency'=>[]]),'Deterministic pinned FreeType script rendering');
$scriptPages=CanonicalPdf::recognize($scriptOut['pdf'],$scriptOut['geometry']);$im=imagecreatefromstring($scriptPages[0]['jpeg']);$r=$scriptFields['client']['rect'];
$pixel=imagecolorat($im,$r['x']+2,$r['y']+2);$assert(abs((($pixel>>16)&255)-200)<32&&abs((($pixel>>8)&255)-180)<32&&abs(($pixel&255)-120)<32,'Script mark preserves untouched colored background');
$navy=0;for($y=$r['y'];$y<$r['y']+$r['height'];$y++)for($x=$r['x'];$x<$r['x']+$r['width'];$x++){$rgb=imagecolorat($im,$x,$y);$red=($rgb>>16)&255;$green=($rgb>>8)&255;$blue=$rgb&255;if($red<100&&$green<130&&$blue>$red+15)$navy++;}
$assert($navy>30,'Visible anti-aliased Allura ink inside approved rectangle');
$assert(!isset($drawFields['script_types']),'Previously issued drawn records do not gain script permission');
