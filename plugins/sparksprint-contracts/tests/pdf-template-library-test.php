<?php
// Validate shipped blank templates through the production draft schema, not signing.
define('ABSPATH',__DIR__);
function add_action(...$args){}
require dirname(__DIR__).'/includes/pdf-drafts.php';
use SparkSprint\Contracts\PdfDrafts;
$base=dirname(__DIR__).'/assets/templates';
$index=json_decode(file_get_contents($base.'/index.json'),true,20,JSON_THROW_ON_ERROR);
$roles=['customer'=>0,'vendor'=>0,'service_provider'=>0,'business_partner'=>0];
$check=static function(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);};
$check(count($index)===59,'Expected 59 unique draft templates');
$seen=[];$fields=0;
foreach($index as $entry){
    $id=$entry['id'];
    $check(preg_match('/^[0-9]{2}-[a-z0-9-]+$/D',$id)===1&&!isset($seen[$id]),'Invalid or duplicate template ID');
    $seen[$id]=true;
    $source=file_get_contents($base.'/'.$id.'/source.pdf');
    $layout=file_get_contents($base.'/'.$id.'/layout.json');
    $check(is_string($source)&&is_string($layout)&&PdfDrafts::plausible_pdf($source),'Missing or invalid template assets: '.$id);
    $check(hash_equals($entry['sha256'],hash('sha256',$source))&&hash_equals($entry['layout_sha256'],hash('sha256',$layout)),'Template hash mismatch: '.$id);
    $normalized=PdfDrafts::validate_layout($layout,$entry['sha256']);
    $check($normalized!==null&&$normalized['pages']===$entry['pages']&&count($normalized['fields'])===$entry['fields'],'Invalid template draft field schema: '.$id);
    $check(is_string($entry['category'])&&$entry['category']!==''&&is_string($entry['subcategory'])&&$entry['subcategory']!=='','Missing classification: '.$id);
    $check(is_array($entry['entity_roles'])&&count($entry['entity_roles'])>0&&count(array_unique($entry['entity_roles']))===count($entry['entity_roles']),'Invalid role metadata: '.$id);
    foreach($entry['entity_roles'] as $role){$check(isset($roles[$role]),'Unknown role: '.$id);$roles[$role]++;}
    $fields+=count($normalized['fields']);
}
$check($fields===1263,'Field-placement count changed');
$check($roles===['customer'=>41,'vendor'=>15,'service_provider'=>18,'business_partner'=>16],'Relationship template counts changed');
echo "59 blank draft assets, 1263 placements, exact hashes and PHP schema verified. No sign or delivery operation performed.\n";
