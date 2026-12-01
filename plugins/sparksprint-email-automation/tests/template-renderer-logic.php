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
$fixtures=glob(dirname(__DIR__).'/assets/email-templates/*.json');
$assert(count($fixtures)===12,'Twelve reusable draft templates shipped.');
foreach($fixtures as $fixture){
    $json=json_decode(file_get_contents($fixture),true);
    $assert(is_array($json),'Valid JSON template fixture: '.basename($fixture));
    $p=SparkSprint_Email_Template_Renderer::render($json,array(),true);
    $assert($p['preview']&&in_array('unsubscribe_url',$p['unresolved'],true)&&strpos($p['html'],'href=')===false&&strpos($p['html'],'src=')===false,'Safe preview of '.basename($fixture));
}
echo "PASS: no email API, recipients or delivery operation executed.\n";
