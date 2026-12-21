<?php
// Pure, offline email compilation tests: no WordPress boot, transport, recipient or network.
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/includes/template-renderer.php';
$assert=static function($condition,$label){if(!$condition)throw new RuntimeException($label);echo 'PASS: '.$label."\n";};
$reject=static function(callable $f,$label) use($assert) {
    try{$f();}catch(InvalidArgumentException $e){$assert(true,$label);return;}
    $assert(false,$label);
};
$spec=array('title'=>'Audit welcome','subject'=>'Welcome, {{first_name}}','preheader'=>'Your audit request',
    'brand'=>array('name'=>'SparkSprint','primary'=>'#173b55','background'=>'#eef3f7','text'=>'#172f42'),
    'sender'=>array('name'=>'Synthetic sender','address'=>'Synthetic test mailing address','email'=>'test@example.invalid'),
    'unsubscribe_url'=>'{{unsubscribe_url}}',
    'blocks'=>array(
        array('type'=>'heading','text'=>'Welcome {{first_name}}'),
        array('type'=>'text','text'=>"Your audit request\nReview recommendations <strong>as text</strong>."),
        array('type'=>'cta','label'=>'View report','url'=>'{{approved_report_url}}'),
        array('type'=>'image','url'=>'https://sparksprint.ca/demo.png','alt'=>'Illustrative audit report'),
        array('type'=>'separator'),
        array('type'=>'footer','text'=>'Your marketing preferences')));
$n=SparkSprint_Email_Template_Renderer::normalize($spec);
$assert($n===SparkSprint_Email_Template_Renderer::normalize($n),'Canonical spec is stable on normalization.');
$preview=SparkSprint_Email_Template_Renderer::render($spec);
$assert($preview['preview']===true&&$preview['unresolved']===array('approved_report_url','first_name','unsubscribe_url'),'Unresolved preview placeholders reported.');
$assert(strpos($preview['html'],'href=')===false&&strpos($preview['html'],'src=')===false,'Preview has no active links or remote image loads.');
$assert(strpos($preview['html'],'&lt;strong&gt;as text&lt;/strong&gt;')!==false,'Markup in content is escaped.');
$assert(strpos($preview['html'],'max-width:600px')!==false&&strpos($preview['html'],'[if mso]')!==false&&strpos($preview['html'],'role="presentation"')!==false,'Responsive tables and Outlook fallback present.');
$assert(strpos($preview['text'],'Review recommendations <strong>as text</strong>.')!==false&&strpos($preview['text'],'[Preview link disabled]')!==false,'Plain text alternative has actual text and inert preview links.');
$context=array('first_name'=>'Taylor & <demo>','approved_report_url'=>'https://sparksprint.ca/reports/a?x=1&y=2','unsubscribe_url'=>'https://sparksprint.ca/preferences/test-only');
$render=SparkSprint_Email_Template_Renderer::render($spec,$context,false);
$assert(!$render['preview']&&$render['unresolved']===array(),'All tokens resolve for prepared non-preview draft.');
$assert($render['subject']==='Welcome, Taylor & <demo>'&&strpos($render['html'],'Taylor &amp; &lt;demo&gt;')!==false,'Personalized text renders safely.');
$assert(strpos($render['html'],'href="https://sparksprint.ca/reports/a?x=1&amp;y=2"')!==false,'Trusted URL escaped for HTML attribute context.');
$assert(strpos($render['text'],'https://sparksprint.ca/reports/a?x=1&y=2')!==false&&strpos($render['text'],'Unsubscribe: https://sparksprint.ca/preferences/test-only')!==false,'Plain text contains CTA and unsubscribe URL.');
$assert(strpos($render['html'],'alt="Illustrative audit report"')!==false&&strpos($render['html'],'width="536"')!==false,'Images have alt text and fluid sizing.');
$reject(static function()use($spec){SparkSprint_Email_Template_Renderer::render($spec,array(),false);},'Unresolved final draft blocked.');
foreach(array('javascript:alert(1)','http://sparksprint.ca/','https://evil.example/','https://sparksprint.ca.evil.example/','https://sparksprint.ca@evil.example/','https://evil.example@sparksprint.ca/','https://sparksprint.ca:444/','https://sparksprint.ca/\\x','https://127.0.0.1/') as $url){
    $bad=$spec;$bad['blocks'][2]['url']=$url;
    $reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Unsafe or untrusted CTA rejected: '.$url);
}
$bad=$spec;$bad['blocks'][3]['alt']='';
$reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Image requires alt text.');
$bad=$spec;$bad['subject']="subject\r\nBcc: other@example.invalid";
$reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Header control characters rejected.');
$bad=$spec;$bad['subject']='Hello {{unknown_name}}';
$reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Unapproved placeholder rejected.');
$bad=$spec;$bad['blocks'][2]['url']='{{first_name}}';
$reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Personal-name substitution cannot become a link.');
$bad=$spec;$bad['brand']['primary']='red;display:none';
$reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Style injection blocked.');
$bad=$spec;$bad['blocks'][]=array('type'=>'script','text'=>'alert(1)');
$reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Unsupported raw executable block refused.');
$bad=$spec;unset($bad['sender']['address']);
$reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Sender address required.');
$bad=$spec;unset($bad['unsubscribe_url']);
$reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Unsubscribe URL required.');
$bad=$spec;$bad['blocks']=array_fill(0,41,array('type'=>'text','text'=>'a'));
$reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Block count bounded.');
$bad=$context;$bad['approved_report_url']='https://evil.example';
$reject(static function()use($spec,$bad){SparkSprint_Email_Template_Renderer::render($spec,$bad);},'Context URL checked even during preview.');
$bad=$context;$bad['first_name']='{{last_name}}';
$reject(static function()use($spec,$bad){SparkSprint_Email_Template_Renderer::render($spec,$bad);},'Nested substitutions rejected.');
$bad=$spec;$bad['blocks'][2]['url']='https://example.org/service';
$custom=SparkSprint_Email_Template_Renderer::normalize($bad,array('sparksprint.ca','example.org'));
$assert($custom['blocks'][2]['url']==='https://example.org/service','Explicit trusted host may be supplied by approved caller.');
$branded=$spec;
$branded['brand']['logo']='spark-logo';
array_splice($branded['blocks'],2,0,array(
    array('type'=>'visual','asset'=>'planning'),
    array('type'=>'feature','symbol'=>'check','label'=>'Review first','text'=>'Read the scope <before> deciding.')));
$brand_preview=SparkSprint_Email_Template_Renderer::render($branded,$context,true);
preg_match_all('/<img src="([^"]+)"/',$brand_preview['html'],$preview_images);
$assert(count($preview_images[1])===2,'Offline preview displays approved logo and illustration.');
foreach($preview_images[1] as $src) {
    $assert(strpos($src,'data:image/png;base64,')===0&&substr(base64_decode(substr($src,22),true),0,8)==="\x89PNG\r\n\x1A\n",'Preview artwork is local packaged PNG only.');
}
$assert(strpos($brand_preview['html'],'href=')===false&&strpos($brand_preview['html'],'alt="SparkSprint logo"')!==false,'Logo has accessible text and preview has no links.');
$assert(strpos($brand_preview['html'],'aria-hidden="true"')!==false&&strpos($brand_preview['html'],'&lt;before&gt;')!==false&&strpos($brand_preview['text'],'Review first')!==false,'Feature icon has plain text fallback and escaped content.');
$brand_final=SparkSprint_Email_Template_Renderer::render($branded,$context,false);
$assert(strpos($brand_final['html'],'src="https://sparksprint.ca/wp-content/uploads/2023/12/logo-1-3.png"')!==false&&strpos($brand_final['html'],'src="https://sparksprint.ca/wp-content/uploads/2023/12/Hero-Home-page-new.png"')!==false&&strpos($brand_final['html'],'data:image/')===false,'Prepared non-preview draft uses vetted exact public image URLs.');
$bad=$branded;$bad['brand']['logo']='../outside.png';
$reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Unapproved logo asset blocked.');
$bad=$branded;$bad['blocks'][2]['asset']='https://evil.example/image.png';
$reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Unapproved illustration asset blocked.');
$bad=$branded;$bad['blocks'][3]['symbol']='<svg>';
$reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Unapproved icon markup blocked.');
$presets=SparkSprint_Email_Template_Renderer::design_presets();
$assert(array_keys($presets)===array('minimal','executive','hero','editorial','offer','newsletter'),'Stable reusable preset catalog has exactly six designs.');
$assert(!isset($n['design'])&&strpos($preview['html'],'data-ss-email-design="hero"')!==false,'Old specs normalize unchanged and render with default branded hero.');
$with_design=$spec;$with_design['design']='editorial';
$assert(SparkSprint_Email_Template_Renderer::normalize($with_design)['design']==='editorial','Preset selection survives canonical normalization.');
$bad=$spec;$bad['design']='custom-html';
$reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Unknown design name blocked.');
$bad=$spec;$bad['design']=array('hero');
$reject(static function()use($bad){SparkSprint_Email_Template_Renderer::normalize($bad);},'Non-scalar design value blocked.');
$matrix=0;$defaults=array();
$fixtures=glob(dirname(__DIR__).'/assets/email-templates/*.json');
$assert(count($fixtures)===12,'Twelve reusable draft templates shipped.');
foreach($fixtures as $fixture){
    $json=json_decode(file_get_contents($fixture),true);
    $assert(is_array($json),'Valid JSON template fixture: '.basename($fixture));
    $p=SparkSprint_Email_Template_Renderer::render($json,array(),true);
    preg_match_all('/<img src="([^"]+)"/',$p['html'],$sources);
    $offline=count($sources[1])===2;
    foreach($sources[1] as $src) $offline=$offline&&strpos($src,'data:image/png;base64,')===0;
    $assert($p['preview']&&in_array('unsubscribe_url',$p['unresolved'],true)&&strpos($p['html'],'href=')===false&&$offline,'Safe branded preview of '.basename($fixture));
    $assert($json['brand']['logo']==='spark-logo'&&count(array_filter($json['blocks'],static function($b){return $b['type']==='feature';}))>=2,'Meaningful feature callouts present: '.basename($fixture));
    $defaults[$json['design']]=true;
    $assert(isset($presets[$json['design']]),'Seed design is known: '.basename($fixture));
    $variants=array();
    foreach($presets as $design=>$label) {
        $variant=$json;$variant['design']=$design;
        $v=SparkSprint_Email_Template_Renderer::render($variant,array(),true);
        $assert(strpos($v['html'],'data-ss-email-design="'.$design.'"')!==false
            && strpos($v['html'],'[if mso]')!==false && strpos($v['html'],'max-width:600px')!==false,
            'Preset has responsive email layout: '.basename($fixture).' / '.$design);
        preg_match_all('/<img src="([^"]+)"/',$v['html'],$imgs);
        $offline_images=count($imgs[1])===2;
        foreach($imgs[1] as $source) $offline_images=$offline_images&&strpos($source,'data:image/png;base64,')===0;
        $assert($offline_images&&strpos($v['html'],'href=')===false&&strpos($v['html'],'alt="SparkSprint logo"')!==false,
            'Preset retains logo and inert local imagery: '.basename($fixture).' / '.$design);
        $assert($p['text']===$v['text']&&$p['subject']===$v['subject']&&$p['preheader']===$v['preheader']&&$p['unresolved']===$v['unresolved'],
            'Preset preserves content and unresolved tokens: '.basename($fixture).' / '.$design);
        $variants[]=hash('sha256',preg_replace('/data-ss-email-design="[^"]+"/','',$v['html']));
        $matrix++;
    }
    $assert(count(array_unique($variants))===6,'All six presets generate distinct HTML beyond design marker: '.basename($fixture));
}
$assert($matrix===72&&count($defaults)===6,'Full 12 template × 6 preset matrix and all default families covered.');
$actions=SparkSprint_Email_Action_Catalog::all();
foreach($actions as $id=>$action){
    $sample=$spec;$sample['blocks']=array(array('type'=>'action','action_id'=>$id));
    $compiled=SparkSprint_Email_Template_Renderer::render($sample,array(),true);
    $assert(strpos($compiled['html'],'href=')===false&&strpos($compiled['text'],$action['label'])!==false&&strpos($compiled['text'],$action['fallback_text'])!==false,'Inert action button with text fallback: '.$id);
}
$invalid=$spec;$invalid['blocks']=array(array('type'=>'action','action_id'=>'unknown'));
$reject(static function()use($invalid){SparkSprint_Email_Template_Renderer::normalize($invalid);},'Unknown action button rejected');
echo "PASS: no email API, recipients or delivery operation executed.\n";
