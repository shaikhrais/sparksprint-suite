<?php
// Pure validation fixtures; no WordPress, storage or customer calls.
define('ABSPATH',__DIR__);
function add_action(...$args){}
require dirname(__DIR__).'/includes/pdf-drafts.php';
use SparkSprint\Contracts\PdfDrafts;
$assert=static function($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS: $label\n";};
$source="%PDF-1.4\nFictional validation fixture\n%%EOF\n";
$hash=hash('sha256',$source);
$base=['version'=>1,'pdfSha256'=>$hash,'pages'=>2,'fields'=>[['id'=>'fixture-1','type'=>'signature','name'=>'Client signature','role'=>'client','page'=>2,'x'=>.2,'y'=>.4,'width'=>.3,'height'=>.05,'required'=>true]]];
$validate=fn(array $d)=>PdfDrafts::validate_layout(json_encode($d),$hash);
$assert(PdfDrafts::plausible_pdf($source),'PDF format screen only');
$assert(!PdfDrafts::plausible_pdf('not a PDF')&&!PdfDrafts::plausible_pdf("%PDF-1.4\nmissing terminal marker"),'Non-PDF and truncated input denied');
$assert(!PdfDrafts::ready(),'Private storage disabled absent explicit key');
$assert($validate($base)===$base,'Exact normalized valid role-bound layout');
$bad=$base;$bad['pdfSha256']=str_repeat('0',64);$assert(!$validate($bad),'Wrong source SHA rejected');
$bad=$base;$bad['pages']=101;$assert(!$validate($bad),'Page cap enforced');
$bad=$base;$bad['fields'][0]['page']=3;$assert(!$validate($bad),'Field page outside declared range denied');
$bad=$base;$bad['fields'][0]['x']=.9;$assert(!$validate($bad),'Rectangle overflow denied');
$bad=$base;$bad['fields'][0]['required']='true';$assert(!$validate($bad),'Nonboolean required flag rejected');
$bad=$base;$bad['fields'][0]['role']='prefill';$assert(!$validate($bad),'Prefill cannot own signature');
$bad=$base;$bad['fields'][0]['type']='system-date';$assert(!$validate($bad),'System field assigned to human denied');
$bad['fields'][0]['role']='system';$assert($validate($bad)!==null,'System field assigned to system accepted as placement only');
$bad=$base;$bad['fields'][0]['extra']='anything';$assert(!$validate($bad),'Unknown field properties denied');
$bad=$base;$bad['fields'][]=$bad['fields'][0];$assert(!$validate($bad),'Duplicate field identifier denied');
$bad=$base;$bad['fields'][0]['name']="bad\nname";$assert(!$validate($bad),'Control character in field name denied');
$bad=$base;$bad['fields'][0]['name']=str_repeat('x',81);$assert(!$validate($bad),'Long field name denied');
$bad=$base;$bad['fields'][0]['width']='0.3';$assert(!$validate($bad),'Non-numeric geometry denied');
$bad=$base;$bad['fields']=[];$assert(!$validate($bad),'Empty layouts cannot become stored revisions');
$assert(!PdfDrafts::validate_layout(str_repeat('x',256001),$hash),'Layout size bound enforced');
$choice=$base;$choice['fields'][0]['type']='dropdown';$choice['fields'][0]['options']=['Basic','Premium'];
$assert($validate($choice)===$choice,'Choice options persist exact in normalized layout');
$bad=$choice;$bad['fields'][0]['options']=['Basic','Basic'];$assert(!$validate($bad),'Duplicate choices denied at layout boundary');
$bad=$choice;$bad['fields'][0]['options']=['Basic','No\nControl'];$bad['fields'][0]['options'][1]="No\nControl";$assert(!$validate($bad),'Choice control character denied');
$bad=$base;$bad['fields'][0]['options']=['Basic','Premium'];$assert(!$validate($bad),'Options cannot attach to signature');
$sum=$base;$sum['fields'][0]['type']='calculated';$sum['fields'][0]['role']='system';$sum['fields'][0]['inputs']=['units-a','units-b'];
$assert($validate($sum)===$sum,'Calculation operand IDs persist as placement schema');
$bad=$sum;$bad['fields'][0]['inputs']=['units-a','units-a'];$assert(!$validate($bad),'Duplicate calculation IDs denied');
