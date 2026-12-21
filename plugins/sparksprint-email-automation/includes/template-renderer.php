<?php
/**
 * Offline, declarative responsive email compilation. No network, mailbox or sending API.
 * Use only a specific approved renderer result for any future transport integration.
 */
defined('ABSPATH') || exit;
require_once __DIR__.'/action-catalog.php';

final class SparkSprint_Email_Template_Renderer {
    const DESIGNS=array('minimal'=>'Minimal','executive'=>'Executive brief','hero'=>'Branded hero',
        'editorial'=>'Editorial','offer'=>'Offer spotlight','newsletter'=>'Newsletter');

    public static function design_presets(): array { return self::DESIGNS; }

    const MAX_BLOCKS=40;
    const MAX_TEXT=4000;
    // Fixed public design assets captured in the existing theme brand-reference.json.
    // Preview copies are rasterized/resized locally and never fetched from the network.
    const MEDIA=array(
        'spark-logo'=>array('file'=>'spark-logo.png','url'=>'https://sparksprint.ca/wp-content/uploads/2023/12/logo-1-3.png','alt'=>'SparkSprint logo'),
        'planning'=>array('file'=>'planning.png','url'=>'https://sparksprint.ca/wp-content/uploads/2023/12/Hero-Home-page-new.png','alt'=>'Illustrative photo of planning work around a whiteboard'),
        'workspace'=>array('file'=>'workspace.png','url'=>'https://sparksprint.ca/wp-content/uploads/2023/12/Intro-Home-page-new.png','alt'=>'Illustrative photo of collaborative project planning'),
        'web-review'=>array('file'=>'web-review.png','url'=>'https://sparksprint.ca/wp-content/uploads/2023/12/CTA-Home-page-New.png','alt'=>'Illustrative photo of people reviewing work at computers')
    );
    const SYMBOLS=array('check'=>'✓','search'=>'⌕','arrow'=>'→','calendar'=>'▦','document'=>'▤','spark'=>'✦','question'=>'?','offer'=>'%','cart'=>'＋','growth'=>'↗');
    const HOSTS=array('sparksprint.ca','www.sparksprint.ca');
    const TOKENS=array('first_name','last_name','business_name','approved_business_goal','approved_next_step',
        'account_manager','service_name','eligible_service','approved_discount','approved_coupon_code',
        'expiry_date','approved_offer_terms','renewal_date','approved_report_url','approved_checkout_url','unsubscribe_url');

    private static function text($value,$max,$required=true,$multiline=false) {
        if (!is_string($value) || strlen($value)>$max || !preg_match('//u',$value)
            || preg_match($multiline?'/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/':'/[\x00-\x1F\x7F]/',$value))
            throw new InvalidArgumentException('Invalid template text.');
        $value=trim(str_replace(array("\r\n","\r"),"\n",$value));
        if ($required && $value==='') throw new InvalidArgumentException('Required template text missing.');
        self::tokens($value);
        return $value;
    }
    private static function tokens($value) {
        preg_match_all('/\{\{([a-z][a-z0-9_]{0,49})\}\}/',$value,$matches);
        foreach($matches[1] as $token) if(!in_array($token,self::TOKENS,true)) throw new InvalidArgumentException('Unknown placeholder: '.$token);
        $rest=preg_replace('/\{\{[a-z][a-z0-9_]{0,49}\}\}/','',$value);
        if (strpos($rest,'{{')!==false||strpos($rest,'}}')!==false)
            throw new InvalidArgumentException('Malformed placeholder.');
    }
    private static function color($value) {
        if(!is_string($value)||!preg_match('/^#[0-9a-f]{6}$/iD',$value)) throw new InvalidArgumentException('Expected a six-digit hex color.');
        return strtolower($value);
    }
    private static function hosts($allowed) {
        if(!is_array($allowed)||count($allowed)>20||!count($allowed)) throw new InvalidArgumentException('Specify trusted website hosts.');
        $output=array();
        foreach($allowed as $host) {
            if(!is_string($host)||!preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\.[a-z]{2,63}$/iD',$host)||strpos($host,'..')!==false||filter_var($host,FILTER_VALIDATE_IP))
                throw new InvalidArgumentException('Invalid trusted hostname.');
            $output[]=strtolower($host);
        }
        return array_values(array_unique($output));
    }
    private static function url($value,$hosts,$tokens=array()) {
        if(!is_string($value)||strlen($value)>2048||preg_match('/[\x00-\x20\x7F\\\\]/',$value))
            throw new InvalidArgumentException('Invalid email URL.');
        if(preg_match('/^\{\{([a-z][a-z0-9_]{0,49})\}\}$/D',$value,$match)) {
            if (!in_array($match[1],$tokens,true)) throw new InvalidArgumentException('URL placeholder not allowed here.');
            return $value;
        }
        if(strpos($value,'{{')!==false||strpos($value,'}}')!==false||!filter_var($value,FILTER_VALIDATE_URL))
            throw new InvalidArgumentException('Invalid HTTPS URL.');
        $parts=parse_url($value);
        if(!$parts||strtolower($parts['scheme']??'')!=='https'||!in_array(strtolower($parts['host']??''),$hosts,true)
            ||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])&&$parts['port']!==443)
            throw new InvalidArgumentException('Only HTTPS links on trusted hosts are permitted.');
        return $value;
    }
    private static function email($value) {
        $value=self::text($value,254);
        if(!filter_var($value,FILTER_VALIDATE_EMAIL)||strpos($value,'{{')!==false) throw new InvalidArgumentException('Invalid sender contact email.');
        return $value;
    }
    /** Canonical immutable specification. User-controlled text is never rendered as HTML. */
    public static function normalize(array $spec,array $allowed_hosts=self::HOSTS): array {
        $hosts=self::hosts($allowed_hosts);
        $brand=$spec['brand']??null; $sender=$spec['sender']??null; $blocks=$spec['blocks']??null;
        if(!is_array($brand)||!is_array($sender)||!is_array($blocks)||count($blocks)<1||count($blocks)>self::MAX_BLOCKS)
            throw new InvalidArgumentException('Brand, sender and 1–40 blocks required.');
        $out=array(
            'title'=>self::text($spec['title']??null,160),
            'subject'=>self::text($spec['subject']??null,160),
            'preheader'=>self::text($spec['preheader']??'',160,false),
            'brand'=>array('name'=>self::text($brand['name']??null,100),
                'primary'=>self::color($brand['primary']??'#173b55'),
                'background'=>self::color($brand['background']??'#eef3f7'),
                'text'=>self::color($brand['text']??'#172f42')),
            'sender'=>array('name'=>self::text($sender['name']??null,160),
                'address'=>self::text($sender['address']??null,240),
                'email'=>self::email($sender['email']??null)),
            'unsubscribe_url'=>self::url($spec['unsubscribe_url']??null,$hosts,array('unsubscribe_url')),
            'blocks'=>array());
        if(strpos($out['sender']['name'],'{{')!==false||strpos($out['sender']['address'],'{{')!==false||strpos($out['brand']['name'],'{{')!==false)
            throw new InvalidArgumentException('Sender and brand identity must be explicitly configured, not personalized.');
        if(array_key_exists('design',$spec)) {
            if(!is_string($spec['design'])||!isset(self::DESIGNS[$spec['design']])) throw new InvalidArgumentException('Unsupported email design preset.');
            $out['design']=$spec['design'];
        }
        if(isset($brand['logo'])) {
            if($brand['logo']!=='spark-logo') throw new InvalidArgumentException('Unsupported brand logo.');
            self::url(self::MEDIA['spark-logo']['url'],$hosts);
            $out['brand']['logo']='spark-logo';
        }
        $footer=false; $content=false;
        foreach(array_values($blocks) as $index=>$b) {
            if(!is_array($b)||!isset($b['type'])||!is_string($b['type'])) throw new InvalidArgumentException('Invalid block.');
            $type=$b['type'];
            switch($type) {
                case 'heading':
                case 'text':
                case 'footer':
                    if($type==='footer') {
                        if($footer||$index!==count($blocks)-1) throw new InvalidArgumentException('Optional footer must be last.');
                        $footer=true;
                    } else $content=true;
                    $out['blocks'][]=array('type'=>$type,'text'=>self::text($b['text']??null,$type==='heading'?200:($type==='footer'?1000:self::MAX_TEXT),true,$type!=='heading'));
                    break;
                case 'cta':
                    $content=true;
                    $out['blocks'][]=array('type'=>$type,'label'=>self::text($b['label']??null,100),
                        'url'=>self::url($b['url']??null,$hosts,array('approved_report_url','approved_checkout_url')));
                    break;
                case 'action':
                    $content=true;
                    $action=$b['action_id']??null;
                    if(!SparkSprint_Email_Action_Catalog::find($action)) throw new InvalidArgumentException('Unsupported action button.');
                    $out['blocks'][]=array('type'=>$type,'action_id'=>$action);
                    break;
                case 'image':
                    $content=true;
                    $out['blocks'][]=array('type'=>$type,'alt'=>self::text($b['alt']??null,200),
                        'url'=>self::url($b['url']??null,$hosts));
                    break;
                case 'visual':
                    $content=true;
                    $asset=$b['asset']??null;
                    if(!is_string($asset)||$asset==='spark-logo'||!isset(self::MEDIA[$asset]))
                        throw new InvalidArgumentException('Unknown approved illustration.');
                    self::url(self::MEDIA[$asset]['url'],$hosts);
                    $out['blocks'][]=array('type'=>$type,'asset'=>$asset);
                    break;
                case 'feature':
                    $content=true;
                    $symbol=$b['symbol']??null;
                    if(!is_string($symbol)||!isset(self::SYMBOLS[$symbol])) throw new InvalidArgumentException('Unsupported feature symbol.');
                    $out['blocks'][]=array('type'=>$type,'symbol'=>$symbol,
                        'label'=>self::text($b['label']??null,120),
                        'text'=>self::text($b['text']??null,500,true,true));
                    break;
                case 'separator': $out['blocks'][]=array('type'=>$type);break;
                default: throw new InvalidArgumentException('Unsupported declarative block.');
            }
        }
        if(!$content) throw new InvalidArgumentException('At least one content block required.');
        return $out;
    }
    private static function expand($value,$context,&$unresolved,$max=4000,$multiline=true) {
        $out=preg_replace_callback('/\{\{([a-z][a-z0-9_]{0,49})\}\}/',static function($m) use($context,&$unresolved,$multiline) {
            $token=$m[1];
            if(!isset($context[$token])||$context[$token]==='') {$unresolved[$token]=true;return $m[0];}
            $replacement=self::text($context[$token],2048,true,$multiline);
            if(strpos($replacement,'{{')!==false||strpos($replacement,'}}')!==false)
                throw new InvalidArgumentException('Context values cannot contain nested placeholders.');
            return $replacement;
        },$value);
        if(strlen($out)>$max) throw new InvalidArgumentException('Rendered value too long.');
        return $out;
    }
    private static function expand_url($value,$context,&$unresolved,$hosts,$token_allow,$preview) {
        $expanded=self::expand($value,$context,$unresolved,2048,false);
        if($preview&&$expanded===$value&&strpos($expanded,'{{')===0) return $value;
        return self::url($expanded,$hosts,$preview?$token_allow:array());
    }
    private static function h($value) {return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    private static function paragraphs($value) {return nl2br(self::h($value),false);}
    private static function contrast_text($hex) {
        // WCAG relative luminance: choose the stronger of black or white.
        $r=hexdec(substr($hex,1,2))/255; $g=hexdec(substr($hex,3,2))/255; $b=hexdec(substr($hex,5,2))/255;
        $linear=static function($v){return $v<=.04045?$v/12.92:pow(($v+.055)/1.055,2.4);};
        $l=.2126*$linear($r)+.7152*$linear($g)+.0722*$linear($b);
        return $l>.179?'#000000':'#ffffff';
    }

    /**
     * Only the immutable, packaged assets may be displayed in the inert preview.
     * Never interpret arbitrary data URIs, paths or remote sources as preview assets.
     */
    private static function media_image($asset,$preview,$width) {
        $media=self::MEDIA[$asset];
        $alt=self::h($media['alt']);
        if($preview) {
            $file=dirname(__DIR__).'/assets/templates/media/'.$media['file'];
            if(!is_readable($file)||filesize($file)>100000) return '<span>'.$alt.'</span>';
            $bytes=file_get_contents($file);
            if($bytes===false||substr($bytes,0,8)!=="\x89PNG\r\n\x1A\n") return '<span>'.$alt.'</span>';
            $src='data:image/png;base64,'.base64_encode($bytes);
        } else $src=$media['url'];
        return '<img src="'.self::h($src).'" alt="'.$alt.'" width="'.$width.'" style="display:block;width:100%;max-width:'.$width.'px;height:auto;margin:0 auto;border:0;">';
    }

    // Email-safe layout tokens are fixed by the renderer, never interpreted from input.
    // Preserve block order and plain text across presets. Use tables and inline styles
    // for clients that discard CSS; each preset remains usable without decoration.
    private static function design_profile($design) {
        $profiles=array(
            // compact typography; unboxed list; white letterhead and understated button
            'minimal'=>array('gutter'=>36,'head'=>27,'body'=>15,'line'=>'1.65','font'=>'Arial,Helvetica,sans-serif','align'=>'left','visual'=>200,'feature'=>'line','button'=>'outline','header'=>'letter','footer'=>'left'),
            // structured briefing; small left emblem; two-tone section emphasis
            'executive'=>array('gutter'=>36,'head'=>30,'body'=>16,'line'=>'1.6','font'=>'Arial,Helvetica,sans-serif','align'=>'left','visual'=>240,'feature'=>'rail','button'=>'standard','header'=>'brief','footer'=>'left'),
            // familiar brand banner; large title and generous image/callout styling
            'hero'=>array('gutter'=>32,'head'=>32,'body'=>16,'line'=>'1.6','font'=>'Arial,Helvetica,sans-serif','align'=>'left','visual'=>320,'feature'=>'card','button'=>'standard','header'=>'banner','footer'=>'left'),
            // magazine-style centered serif heading, narrow readable paragraphs
            'editorial'=>array('gutter'=>44,'head'=>34,'body'=>17,'line'=>'1.7','font'=>'Georgia,Times New Roman,serif','align'=>'center','visual'=>280,'feature'=>'editorial','button'=>'outline','header'=>'masthead','footer'=>'center'),
            // emphasized offer headline and large, full-width CTA
            'offer'=>array('gutter'=>28,'head'=>36,'body'=>16,'line'=>'1.6','font'=>'Arial,Helvetica,sans-serif','align'=>'center','visual'=>320,'feature'=>'spotlight','button'=>'full','header'=>'spotlight','footer'=>'center'),
            // digest typography and compact, separated feature rows
            'newsletter'=>array('gutter'=>26,'head'=>29,'body'=>15,'line'=>'1.6','font'=>'Arial,Helvetica,sans-serif','align'=>'left','visual'=>300,'feature'=>'digest','button'=>'center','header'=>'digest','footer'=>'left')
        );
        return $profiles[$design];
    }

    private static function brand_header($brand,$profile,$preview,$primary,$header_text,$body_text) {
        $name=self::h($brand['name']);
        $logo=isset($brand['logo'])?self::media_image('spark-logo',$preview,120):'';
        switch($profile['header']) {
            case 'letter':
                return '<tr><td class="ss-pad" style="padding:18px 36px;border-top:4px solid '.$primary.';border-bottom:1px solid #d7e3ea;color:'.$body_text.';font-size:18px;font-weight:bold;">'
                    .($logo!==''?'<table role="presentation" cellspacing="0" cellpadding="0" border="0"><tr><td width="120">'.$logo.'</td><td style="padding-left:12px;">'.$name.'</td></tr></table>':$name).'</td></tr>';
            case 'brief':
                return '<tr><td class="ss-pad" bgcolor="'.$primary.'" style="background-color:'.$primary.';padding:16px 36px;color:'.$header_text.';font-size:19px;font-weight:bold;">'
                    .($logo!==''?'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr><td width="120">'.$logo.'</td><td align="right" style="padding-left:12px;color:'.$header_text.';">'.$name.'</td></tr></table>':$name).'</td></tr>'
                    .'<tr><td height="5" bgcolor="#06d9fa" style="font-size:1px;line-height:5px;">&nbsp;</td></tr>';
            case 'masthead':
                return '<tr><td class="ss-pad" align="center" style="padding:24px 44px 18px;color:'.$body_text.';font-family:Georgia,Times New Roman,serif;font-size:25px;font-weight:bold;border-bottom:3px double '.$primary.';">'
                    .$logo.'<div style="margin-top:8px;">'.$name.'</div></td></tr>';
            case 'spotlight':
                return '<tr><td class="ss-pad" align="center" bgcolor="'.$primary.'" style="padding:16px 28px 14px;background-color:'.$primary.';color:'.$header_text.';font-size:18px;font-weight:bold;border-bottom:8px solid #06d9fa;">'
                    .$logo.'<div style="margin-top:8px;">'.$name.'</div></td></tr>';
            case 'digest':
                return '<tr><td class="ss-pad" style="padding:16px 26px;background-color:#ffffff;color:'.$body_text.';font-size:20px;font-weight:bold;">'
                    .($logo!==''?'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr><td width="120">'.$logo.'</td><td align="right" style="padding-left:12px;">'.$name.'</td></tr></table>':$name).'</td></tr>'
                    .'<tr><td bgcolor="'.$primary.'" height="12" style="font-size:1px;line-height:12px;background-color:'.$primary.';">&nbsp;</td></tr>';
            default:
                return '<tr><td class="ss-pad" bgcolor="'.$primary.'" style="padding:24px 32px;background-color:'.$primary.';color:'.$header_text.';font-size:22px;font-weight:bold;">'
                    .(isset($brand['logo'])?'<div style="text-align:center;margin:0 0 10px;">'.self::media_image('spark-logo',$preview,160).'</div>':'')
                    .'<div style="text-align:center;">'.$name.'</div></td></tr>';
        }
    }

    /**
     * Returns subject, preheader, HTML, plain text, unresolved token names and preview flag.
     * Preview omits all clickable URLs and remote images (packaged visual assets only). Non-preview rejects unresolved tokens.
     * Compilation never verifies consent or authorizes a send; caller must independently verify.
     */
    public static function render(array $spec,array $context=array(),bool $preview=true,array $allowed_hosts=self::HOSTS): array {
        if(count($context)>count(self::TOKENS)) throw new InvalidArgumentException('Excessive context.');
        foreach($context as $key=>$value) if(!is_string($key)||!in_array($key,self::TOKENS,true)||!is_string($value)) throw new InvalidArgumentException('Unsupported merge context.');
        $hosts=self::hosts($allowed_hosts);
        foreach(array('approved_report_url','approved_checkout_url','unsubscribe_url') as $key) {
            if(isset($context[$key]) && $context[$key]!=='') self::url($context[$key],$hosts);
        }
        $s=self::normalize($spec,$hosts); $unresolved=array();
        $subject=self::expand($s['subject'],$context,$unresolved,160,false);
        $pre=self::expand($s['preheader'],$context,$unresolved,160,false);
        $brand=$s['brand']; $sender=$s['sender']; $bg=$brand['background'];$primary=$brand['primary'];
        $header_text=self::contrast_text($primary);
        $body_text=$brand['text']; // Reject unreadable text on a white content area by substituting dark ink.
        if(self::contrast_text($body_text)==='#000000') $body_text='#172f42';
        $design=$s['design']??'hero';
        $layout=self::design_profile($design);
        $gutter=$layout['gutter']; $heading_size=$layout['head']; $body_size=$layout['body'];
        $line=$layout['line']; $font=$layout['font']; $align=$layout['align'];
        $unsubscribe=self::expand_url($s['unsubscribe_url'],$context,$unresolved,$hosts,array('unsubscribe_url'),$preview);
        $html='<!doctype html><html lang="en" xmlns:o="urn:schemas-microsoft-com:office:office"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="x-apple-disable-message-reformatting"><title>'.self::h($subject).'</title>'
            .'<!--[if mso]><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml><![endif]-->'
            .'<style>@media screen and (max-width:600px){.ss-pad{padding-left:18px!important;padding-right:18px!important}.ss-heading{font-size:'.min($heading_size,30).'px!important;line-height:1.25!important}.ss-cta{display:block!important;text-align:center!important}}</style></head>'
            .'<body data-ss-email-design="'.$design.'" style="margin:0;padding:0;background-color:'.$bg.';font-family:'.$font.';color:'.$body_text.';">'
            .'<div style="display:none;max-height:0;overflow:hidden;opacity:0;">'.self::h($pre).'</div>'
            .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="'.$bg.'" style="width:100%;background-color:'.$bg.'"><tr><td align="center" style="padding:16px 8px;">'
            .'<!--[if mso]><table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0"><tr><td><![endif]-->'
            .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="#ffffff" style="width:100%;max-width:600px;background-color:#ffffff">'
            .self::brand_header($brand,$layout,$preview,$primary,$header_text,$body_text);
        if($preview) $html.='<tr><td class="ss-pad" style="padding:14px 32px;background-color:#fff3cd;color:#453500;font-size:14px;">Draft preview only. Links and remote image loads disabled.</td></tr>';
        $plain=$subject."\n".$brand['name']."\n\n"; $footer_extra='';
        foreach($s['blocks'] as $b) {
            switch($b['type']) {
                case 'heading':
                    $v=self::expand($b['text'],$context,$unresolved,200,false);
                    $heading_bg=$design==='offer'?'#f1f0fa':'#ffffff';
                    $heading_rule=$design==='executive'?'border-left:5px solid '.$primary.';':($design==='newsletter'?'border-bottom:2px solid '.$primary.';':'');
                    $html.='<tr><td class="ss-pad" align="'.$align.'" bgcolor="'.$heading_bg.'" style="padding:'.($design==='offer'?30:20).'px '.$gutter.'px 12px;background-color:'.$heading_bg.';'.$heading_rule.'"><h1 class="ss-heading" style="margin:0;color:'.$body_text.';font-family:'.$font.';font-size:'.$heading_size.'px;line-height:1.2;overflow-wrap:break-word;text-align:'.$align.';">'.self::h($v).'</h1></td></tr>';
                    $plain.=$v."\n\n";break;
                case 'text':
                    $v=self::expand($b['text'],$context,$unresolved,self::MAX_TEXT,true);
                    $html.='<tr><td class="ss-pad" style="padding:12px '.$gutter.'px;font-family:'.$font.';font-size:'.$body_size.'px;line-height:'.$line.';color:'.$body_text.';overflow-wrap:break-word;">'.self::paragraphs($v).'</td></tr>';
                    $plain.=$v."\n\n";break;
                case 'cta':
                    $label=self::expand($b['label'],$context,$unresolved,100,false);
                    $url=self::expand_url($b['url'],$context,$unresolved,$hosts,array('approved_report_url','approved_checkout_url'),$preview);
                    $cta_mode=$layout['button'];
                    $button_bg=$cta_mode==='outline'?'#ffffff':$primary;
                    $button_color=$cta_mode==='outline'?$body_text:$header_text;
                    $button='style="display:'.($cta_mode==='full'?'block':'inline-block').';padding:'.($cta_mode==='full'?'17px 22px':'14px 22px').';border:'.($cta_mode==='outline'?'2px':'1px').' solid '.$primary.';color:'.$button_color.';font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:22px;font-weight:bold;text-decoration:none;" class="ss-cta"';
                    $element=$preview?'<span '.$button.'>'.self::h($label).'</span>':'<a '.$button.' href="'.self::h($url).'">'.self::h($label).'</a>';
                    $centered=in_array($cta_mode,array('full','center'),true)||$design==='editorial';
                    $html.='<tr><td class="ss-pad" align="'.($centered?'center':'left').'" style="padding:12px '.$gutter.'px;"><table role="presentation" '.($cta_mode==='full'?'width="100%" ':'').'cellspacing="0" cellpadding="0" border="0"><tr><td align="'.($centered?'center':'left').'" bgcolor="'.$button_bg.'" style="background-color:'.$button_bg.';border-radius:'.($cta_mode==='outline'?0:5).'px;">'.$element.'</td></tr></table></td></tr>';
                    $plain.=$label.': '.($preview?'[Preview link disabled]':$url)."\n\n";break;
                case 'action':
                    $action=SparkSprint_Email_Action_Catalog::find($b['action_id']);
                    $label=$action['label'];$fallback=$action['fallback_text'];
                    // Labelled offline CTA only: no unverified link or click-side effect.
                    $html.='<tr><td class="ss-pad" align="center" style="padding:12px '.$gutter.'px;"><span style="display:inline-block;padding:14px 22px;border:2px solid '.$primary.';color:'.$body_text.';font-weight:bold;">'.self::h($label).'</span><p style="font-size:13px;color:'.$body_text.';">'.self::h($fallback).'</p></td></tr>';
                    $plain.=$label.': '.$fallback."\n\n";break;
                case 'image':
                    $alt=self::expand($b['alt'],$context,$unresolved,200,false);
                    $full_width=600-2*$gutter;
                    $element=$preview?'<p style="margin:0;background-color:#f1f5f8;padding:24px;text-align:center;color:#172f42;">Image preview disabled: '.self::h($alt).'</p>'
                        :'<img src="'.self::h($b['url']).'" alt="'.self::h($alt).'" width="'.$full_width.'" style="display:block;width:100%;max-width:'.$full_width.'px;height:auto;border:0;">';
                    $html.='<tr><td class="ss-pad" style="padding:12px '.$gutter.'px;">'.$element.'</td></tr>';
                    $plain.='Image: '.$alt."\n\n";break;
                case 'visual':
                    $image_frame=$design==='editorial'?'border-top:1px solid #d7e3ea;border-bottom:1px solid #d7e3ea;':($design==='offer'?'background-color:#f1f0fa;':'');
                    $html.='<tr><td class="ss-pad" align="center" style="padding:'.($design==='minimal'?8:16).'px '.$gutter.'px;'.$image_frame.'">'.self::media_image($b['asset'],$preview,$layout['visual']).'</td></tr>';
                    $plain.='Image: '.self::MEDIA[$b['asset']]['alt']."\n\n";break;
                case 'feature':
                    $label=self::expand($b['label'],$context,$unresolved,120,false);
                    $v=self::expand($b['text'],$context,$unresolved,500,true);
                    $symbol=self::h(self::SYMBOLS[$b['symbol']]);
                    $copy='<strong style="display:block;margin-bottom:4px;font-size:16px;">'.self::h($label).'</strong>'.self::paragraphs($v);
                    $mode=$layout['feature'];
                    if($mode==='line'||$mode==='digest') {
                        $rule=$mode==='digest'?'border-bottom:1px solid #d7e3ea;':'';
                        $html.='<tr><td class="ss-pad" style="padding:8px '.$gutter.'px;'.$rule.'"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr>'
                            .'<td width="28" valign="top" style="padding:4px 6px 4px 0;font-size:20px;font-weight:bold;color:'.$body_text.';"><span aria-hidden="true">'.$symbol.'</span></td>'
                            .'<td valign="top" style="padding:4px 0;font-family:'.$font.';font-size:15px;line-height:1.5;color:'.$body_text.';overflow-wrap:break-word;">'.$copy.'</td></tr></table></td></tr>';
                    } elseif($mode==='editorial') {
                        $html.='<tr><td class="ss-pad" style="padding:12px '.$gutter.'px;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr><td style="border-left:3px solid '.$primary.';padding:8px 12px;font-family:Georgia,Times New Roman,serif;font-size:17px;line-height:1.6;color:'.$body_text.';">'
                            .'<span aria-hidden="true" style="font-size:20px;font-weight:bold;">'.$symbol.'</span> '.$copy.'</td></tr></table></td></tr>';
                    } else {
                        $card_bg=$mode==='spotlight'?'#f1f0fa':'#f4f7fb';
                        $card_style=$mode==='rail'?'border-left:4px solid '.$primary.';':($mode==='spotlight'?'border:2px solid '.$primary.';border-radius:10px;':'border-radius:8px;');
                        $html.='<tr><td class="ss-pad" style="padding:8px '.$gutter.'px;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" bgcolor="'.$card_bg.'" style="background-color:'.$card_bg.';'.$card_style.'">'
                            .'<tr><td width="52" valign="top" style="padding:16px 5px 16px 16px;"><span aria-hidden="true" style="display:block;text-align:center;line-height:38px;width:38px;height:38px;background-color:'.$primary.';color:'.$header_text.';font-family:Arial,Helvetica,sans-serif;font-size:24px;font-weight:bold;border-radius:8px;">'.$symbol.'</span></td>'
                            .'<td valign="top" style="padding:16px;font-size:15px;line-height:1.5;color:'.$body_text.';overflow-wrap:break-word;">'.$copy.'</td></tr></table></td></tr>';
                    }
                    $plain.=$label."\n".$v."\n\n";break;
                case 'separator':
                    $html.='<tr><td style="padding:8px 32px;"><table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0"><tr><td height="1" bgcolor="#d7e3ea" style="font-size:1px;line-height:1px;background-color:#d7e3ea;">&nbsp;</td></tr></table></td></tr>';
                    $plain.="--------------------\n\n";break;
                case 'footer': $footer_extra=self::expand($b['text'],$context,$unresolved,1000,true);break;
            }
        }
        $html.='<tr><td class="ss-pad" align="'.$layout['footer'].'" bgcolor="#f4f7fb" style="padding:24px '.$gutter.'px;background-color:#f4f7fb;color:#354b5d;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.6;">'
            .($footer_extra!==''?self::paragraphs($footer_extra).'<br><br>':'')
            .self::h($sender['name']).'<br>'.self::h($sender['address']).'<br>'.self::h($sender['email']).'<br><br>'
            .($preview?'Unsubscribe link disabled in preview.':'<a style="text-decoration:underline;color:#1761a6;" href="'.self::h($unsubscribe).'">Unsubscribe</a>')
            .'</td></tr></table><!--[if mso]></td></tr></table><![endif]--></td></tr></table></body></html>';
        $plain.=($footer_extra!==''?$footer_extra."\n\n":'').$sender['name']."\n".$sender['address']."\n".$sender['email']."\nUnsubscribe: ".($preview?'[Preview disabled]':$unsubscribe)."\n";
        $unresolved=array_keys($unresolved);sort($unresolved);
        if(!$preview&&count($unresolved)) throw new InvalidArgumentException('Resolve every merge placeholder before compiling a non-preview draft.');
        return array('subject'=>$subject,'preheader'=>$pre,'html'=>$html,'text'=>$plain,'unresolved'=>$unresolved,'preview'=>$preview);
    }
}
