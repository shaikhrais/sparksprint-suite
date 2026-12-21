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

    /** Recognize only our exact static PDF writer output and manifest-bound JPEG streams. */
    public static function recognize(string $pdf,array $geometry): ?array {
        if(strlen($pdf)>self::MAX_OUTPUT_BYTES||!self::valid_geometry($geometry,count($geometry)))return null;
        $pages=[];$cursor=0;
        foreach($geometry as $i=>$g){
            $id=4+3*$i;$w=$g['width_px'];$h=$g['height_px'];
            $prefix=$id." 0 obj\n<< /Type /XObject /Subtype /Image /Width ".$w." /Height ".$h." /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ";
            $pos=strpos($pdf,$prefix,$cursor);if($pos===false)return null;$start=$pos+strlen($prefix);
            if(!preg_match('/\A([1-9][0-9]{0,6}) >>\nstream\n/',substr($pdf,$start,32),$m))return null;
            $length=(int)$m[1];$start+=strlen($m[0]);
            if($length<32||$length>self::MAX_OUTPUT_BYTES||$start+$length>strlen($pdf))return null;
            $jpeg=substr($pdf,$start,$length);$cursor=$start+$length;
            if(!hash_equals($g['jpeg_sha256'],hash('sha256',$jpeg))||substr($pdf,$cursor,strlen("\nendstream\nendobj\n"))!=="\nendstream\nendobj\n")return null;
            $info=@getimagesizefromstring($jpeg);
            if(!$info||$info[0]!==$w||$info[1]!==$h||$info[2]!==IMAGETYPE_JPEG||($info['channels']??null)!==3||($info['bits']??null)!==8)return null;
            $pages[]=['width'=>$w,'height'=>$h,'jpeg'=>$jpeg];
        }
        // Reject even a one-byte difference, extra PDF object, alternate stream or altered xref.
        return hash_equals($pdf,self::write($pages))?$pages:null;
    }
    private static function rect(array $f,array $geometry): ?array {
        if(!is_int($f['page']??null)||$f['page']<1||$f['page']>count($geometry))return null;
        foreach(['x','y','width','height']as $k)if((!is_int($f[$k]??null)&&!is_float($f[$k]??null))||!is_finite((float)$f[$k])||$f[$k]<0||$f[$k]>1)return null;
        if($f['x']+$f['width']>1.000001||$f['y']+$f['height']>1.000001)return null;
        $g=$geometry[$f['page']-1];$pw=$g['width_px'];$ph=$g['height_px'];
        $x=(int)ceil($f['x']*$pw);$y=(int)ceil($f['y']*$ph);$endX=min($pw,(int)floor(($f['x']+$f['width'])*$pw));$endY=min($ph,(int)floor(($f['y']+$f['height'])*$ph));
        if($endX-$x<100||$endY-$y<38)return null;
        return ['page'=>$f['page'],'x'=>$x,'y'=>$y,'width'=>$endX-$x,'height'=>$endY-$y];
    }
    public static function signing_fields(array $layout,array $geometry): ?array {
        if(!self::valid_geometry($geometry,count($geometry))||($layout['pages']??null)!==count($geometry)||!is_array($layout['fields']??null)||count($layout['fields'])<2||count($layout['fields'])>30)return null;
        $fields=[];$scalars=[];$images=[];$attachments=[];$rects=[];$ids=[];$placementGroups=['client'=>[],'agency'=>[]];$signatureCounts=['client'=>0,'agency'=>0];$initialCounts=['client'=>0,'agency'=>0];$explicit=false;$namePlacementRoles=['client'=>false,'agency'=>false];$drawnTypes=[];$scriptTypes=[];
        foreach($layout['fields']as $f){
            if(!is_array($f)||!is_string($f['id']??null)||!preg_match('/^(?![0-9]+$)[A-Za-z0-9_-]{1,80}$/D',$f['id'])||isset($ids[$f['id']])||!is_bool($f['required']??null))return null;
            $ids[$f['id']]=true;$type=$f['type']??null;$role=$f['role']??null;
            if(array_key_exists('confirm_placement',$f)){
                if($f['confirm_placement']!==true||!in_array($type,['signature','initials','name'],true)||!in_array($role,['client','agency'],true))return null;
                $explicit=true;if($type==='name')$namePlacementRoles[$role]=true;
            }
            if(array_key_exists('allow_drawn',$f)){
                if($f['allow_drawn']!==true||!class_exists(DrawnValue::class)||!in_array($type,['signature','initials'],true)||!in_array($role,['client','agency'],true))return null;
                $explicit=true;$drawnTypes[$role][$type]=true;
            }
            if(array_key_exists('allow_script',$f)){
                if($f['allow_script']!==true||!class_exists(ScriptValue::class)||!ScriptValue::ready()||!in_array($type,['signature','initials'],true)||!in_array($role,['client','agency'],true))return null;
                $explicit=true;$scriptTypes[$role][$type]=true;
            }
            $rect=self::rect($f,$geometry);if(!$rect)return null;
            foreach($rects as $other)if($rect['page']===$other['page']&&$rect['x']<$other['x']+$other['width']&&$other['x']<$rect['x']+$rect['width']&&$rect['y']<$other['y']+$other['height']&&$other['y']<$rect['y']+$rect['height'])return null;
            $rects[]=$rect;
            if($type==='signature'){
                if(!in_array($role,['client','agency'],true)||!self::fits('/s/ AA',$rect))return null;
                $name=$f['name']??$type;if(!is_string($name)||trim($name)===''||strlen($name)>320)return null;
                $signatureCounts[$role]++;
                $placementGroups[$role][]=['field_id'=>$f['id'],'role'=>$role,'type'=>$type,'name'=>$name,'required'=>$f['required'],'rect'=>$rect];
                if($f['required']&&!isset($fields[$role]))$fields[$role]=['field_id'=>$f['id'],'rect'=>$rect];
                continue;
            }
            if(in_array($type,['image','stamp'],true)){
                if(!class_exists(ImageValue::class)||!ImageValue::ready()||!in_array($role,['client','agency'],true)||isset($images[$role])||!ImageValue::valid_rect($rect))return null;
                $name=$f['name']??$type;if(!is_string($name)||trim($name)===''||strlen($name)>320)return null;
                $images[$role]=['field_id'=>$f['id'],'role'=>$role,'type'=>$type,'name'=>$name,'required'=>$f['required'],'rect'=>$rect];continue;
            }
            if($type==='attachment'){
                if(!class_exists(TextAttachment::class)||!in_array($role,['client','agency'],true)||isset($attachments[$role])||!self::fits('TXT-000000000000',$rect))return null;
                $name=$f['name']??$type;if(!is_string($name)||trim($name)===''||strlen($name)>320)return null;
                $attachments[$role]=['field_id'=>$f['id'],'role'=>$role,'type'=>$type,'name'=>$name,'required'=>$f['required'],'rect'=>$rect];continue;
            }
            $system=in_array($type,['system-date','system-time','calculated','signing-date','signing-time','reference'],true);
            if($system){if($role!=='system')return null;}
            elseif(!in_array($role,['client','agency'],true)||!in_array($type,['text','number','currency','percentage','date','time','initials','checkbox','radio','dropdown','name','company','title','email','phone','address','multiline'],true))return null;
            $name=$f['name']??$type;
            if(!is_string($name)||trim($name)===''||strlen($name)>320)return null;
            $choice=in_array($type,['radio','dropdown'],true);
            $descriptor=['field_id'=>$f['id'],'role'=>$role,'type'=>$type,'name'=>$name,'required'=>$f['required'],'rect'=>$rect];
            if($choice){
                $opts=$f['options']??null;
                if(!is_array($opts)||array_values($opts)!==$opts||count($opts)<2||count($opts)>8)return null;
                foreach($opts as $opt)if(!is_string($opt)||strlen($opt)>40||trim($opt)!==$opt||!self::fits($opt,$rect))return null;
                if(count(array_unique($opts,SORT_STRING))!==count($opts))return null;
                $descriptor['options']=$opts;
            }elseif($type==='calculated'){
                $inputs=$f['inputs']??null;
                if(!is_array($inputs)||array_values($inputs)!==$inputs||count($inputs)<2||count($inputs)>5)return null;
                foreach($inputs as $input)if(!is_string($input)||!preg_match('/^(?![0-9]+$)[A-Za-z0-9_-]{1,80}$/D',$input))return null;
                if(count(array_unique($inputs,SORT_STRING))!==count($inputs))return null;
                $descriptor['inputs']=$inputs;
            }
            if(in_array($type,['signing-date','signing-time'],true)){
                if(!in_array($f['signer']??null,['client','agency'],true))return null;$descriptor['signer']=$f['signer'];
            }
            $minimal=['reference'=>'SS-PDF-9999999999','name'=>'A','company'=>'A','title'=>'A','email'=>'a@b.co','phone'=>'1234567','address'=>'A','multiline'=>'A','signing-date'=>'2000-01-01 UTC','signing-time'=>'00:00:00 UTC','radio'=>'A','dropdown'=>'A','calculated'=>'-5000000','text'=>'A','number'=>'0','currency'=>'0','percentage'=>'0%','date'=>'2000-01-01','time'=>'00:00','initials'=>'A','checkbox'=>'[ ]','system-date'=>'2000-01-01 UTC','system-time'=>'00:00:00 UTC'][$type];
            if(!self::fits($minimal,$rect))return null;
            if($type==='initials'){$initialCounts[$role]++;$placementGroups[$role][]=$descriptor;}elseif($type==='name')$placementGroups[$role][]=$descriptor;
            $scalars[]=$descriptor;
        }
        $numberIds=[];
        foreach($scalars as $f)if($f['type']==='number'&&$f['required'])$numberIds[$f['field_id']]=true;
        foreach($scalars as $f)if($f['type']==='calculated')foreach($f['inputs'] as $id)if(!isset($numberIds[$id]))return null;
        if(!isset($fields['client'],$fields['agency']))return null;
        $out=['client'=>$fields['client'],'agency'=>$fields['agency']];
        $multi=max($signatureCounts)>1||$explicit;
        if($multi){
            foreach(['client','agency']as $role)if(!$namePlacementRoles[$role])$placementGroups[$role]=array_values(array_filter($placementGroups[$role],static fn($f)=>$f['type']!=='name'));
            $out['placements']=$placementGroups;if($drawnTypes)$out['drawn_types']=$drawnTypes;if($scriptTypes)$out['script_types']=$scriptTypes;
            $scalars=array_values(array_filter($scalars,static fn($f)=>$f['type']!=='initials'&&($f['type']!=='name'||!$namePlacementRoles[$f['role']])));
        }
        if($scalars)$out['scalars']=$scalars;if($images)$out['images']=$images;if($attachments)$out['attachments']=$attachments; // Preserve existing two-signature snapshot format.
        return $out;
    }
    private static function fits(string $text,array $rect): bool {
        return $text!==''&&preg_match('/^[\x20-\x7E]+$/D',$text)===1&&2*imagefontwidth(5)*strlen($text)+8<=$rect['width']&&2*imagefontheight(5)+8<=$rect['height'];
    }
    /** Same fixed single-line geometry for legacy marks; bounded line breaks only for explicit multiline types. */
    /** Confirm each exact assigned placement explicitly; normalized map follows frozen field order. */
    public static function placement_values(array $fields,string $role,string $typed,$initials,array $selected): ?array {
        $group=$fields['placements'][$role]??null;
        if(!is_array($group)||!in_array($role,['client','agency'],true)||array_values($selected)!==$selected||count($selected)>30)return null;
        $ids=[];foreach($selected as $id){if(!is_string($id)||isset($ids[$id]))return null;$ids[$id]=true;}
        $out=[];$initialUsed=false;
        foreach($group as $field){
            $id=$field['field_id'];if(!isset($ids[$id])){if($field['required'])return null;continue;}
            unset($ids[$id]);
            if($field['type']==='signature'){$v=self::signing_name($typed,$field);if($v===null||$v!==$typed)return null;}
            elseif($field['type']==='name'){
                if(self::signing_name($typed,$fields[$role])!==$typed||!self::fits($typed,$field['rect']))return null;$v=$typed;
            }
            elseif($field['type']==='initials'){
                if(!is_string($initials)||strlen($initials)>20||trim($initials)!==$initials||!preg_match("/^[A-Za-z0-9 .'-]{1,20}$/D",$initials)||!preg_match('/[A-Za-z]/',$initials)||!self::fits($initials,$field['rect']))return null;
                $v=$initials;$initialUsed=true;
            }else return null;
            $out[$id]=$v;
        }
        if($ids||(!$initialUsed&&$initials!==null&&$initials!==''))return null;
        return $out;
    }
    public static function validate_placement_values(array $fields,string $role,string $typed,array $values): bool {
        $initials=null;
        foreach($fields['placements'][$role]??[]as $f)if($f['type']==='initials'&&array_key_exists($f['field_id'],$values)){$initials=$values[$f['field_id']];break;}
        return self::placement_values($fields,$role,$typed,$initials,array_keys($values))===$values;
    }
    /** Prepare strictly bounded own-drawn marks only for an owner-enabled kind and explicitly selected field. */
    public static function drawing_adoptions(array $fields,string $role,array $placementValues,array $inputs): ?array {
        if(!in_array($role,['client','agency'],true)||count($inputs)>2)return null;
        $allowed=$fields['drawn_types'][$role]??[];$used=[];
        foreach($fields['placements'][$role]??[]as $f)if(array_key_exists($f['field_id'],$placementValues))$used[$f['type']]=true;
        $out=[];
        foreach(['signature','initials']as $kind)if(array_key_exists($kind,$inputs)){
            if(($allowed[$kind]??null)!==true||!isset($used[$kind])||!is_array($inputs[$kind]))return null;
            $mark=DrawnValue::normalize($inputs[$kind]);if(!$mark)return null;$out[$kind]=$mark;
        }
        if(count($out)!==count($inputs))return null;
        return $out;
    }
    public static function validate_drawings(array $fields,string $role,array $placements,array $adoptions): bool {
        $raw=[];foreach($adoptions as $kind=>$mark){
            if(!is_array($mark)||!DrawnValue::valid($mark))return false;$raw[$kind]=$mark['strokes'];
        }
        return self::drawing_adoptions($fields,$role,$placements,$raw)===$adoptions;
    }
    /** Optional pinned script style, authorized by layout and bound to exact selected typed values. */
    public static function script_adoptions(array $fields,string $role,array $placements,array $inputs,array $drawings=[]): ?array {
        if(!in_array($role,['client','agency'],true)||count($inputs)>2)return null;$allowed=$fields['script_types'][$role]??[];$out=[];
        foreach(['signature','initials']as $kind)if(array_key_exists($kind,$inputs)){
            if(!class_exists(ScriptValue::class)||($allowed[$kind]??null)!==true||$inputs[$kind]!==ScriptValue::STYLE||isset($drawings[$kind]))return null;
            $text=null;$used=false;
            foreach($fields['placements'][$role]??[]as $f)if($f['type']===$kind&&array_key_exists($f['field_id'],$placements)){
                $v=$placements[$f['field_id']];if(!is_string($v)||($text!==null&&$v!==$text)||!ScriptValue::fits($v,$f['rect']))return null;
                $text=$v;$used=true;
            }
            if(!$used||$text===null)return null;$mark=ScriptValue::adoption($text);if(!$mark)return null;$out[$kind]=$mark;
        }
        return count($out)===count($inputs)?$out:null;
    }
    public static function validate_scripts(array $fields,string $role,array $placements,array $adoptions,array $drawings=[]): bool {
        $raw=[];foreach($adoptions as $kind=>$mark){
            if(!is_array($mark)||!ScriptValue::valid($mark))return false;$raw[$kind]=$mark['style'];
        }
        return self::script_adoptions($fields,$role,$placements,$raw,$drawings)===$adoptions;
    }
    private static function field_lines(string $text,array $rect,bool $multiline=false): ?array {
        if(!$multiline)return self::fits($text,$rect)?[$text]:null;
        $lines=explode("\n",$text);
        if(count($lines)>4||2*(count($lines)*imagefontheight(5)+2*(count($lines)-1))+8>$rect['height'])return null;
        foreach($lines as $line)if(!self::fits($line,$rect)||strlen($line)>180)return null;
        return $lines;
    }
    private static function display_scalar(string $type,$value): ?string {
        if($type==='checkbox')return is_bool($value)?($value?'[X]':'[ ]'):null;
        if(!is_string($value))return null;
        if($type==='percentage')return $value.'%';
        if(in_array($type,['system-date','system-time','signing-date','signing-time'],true))return $value.' UTC';
        return $value;
    }
    /** Normalize only submitted values owned by this signer and verify renderer fit. */
    public static function scalar_values(array $fields,string $role,array $submitted): ?array {
        if(!in_array($role,['client','agency'],true)||count($submitted)>28)return null;
        $descriptors=[];$schema=[];$whole=[];foreach($fields['scalars']??[]as $f)if($f['type']==='calculated')foreach($f['inputs']as $id)$whole[$id]=true;
        foreach($fields['scalars']??[]as $f)if($f['role']===$role){
            $id=$f['field_id'];$descriptors[$id]=$f;$schema[]=['id'=>$id,'type'=>$f['type'],'role'=>$role,'required'=>$f['required']]+(isset($f['options'])?['options'=>$f['options']]:[]);
        }
        if(!$schema)return $submitted===[]?[]:null;
        $clean=FieldValues::validate($schema,$role,$submitted);if($clean===null)return null;
        foreach($clean as $id=>$value){$f=$descriptors[$id];if(isset($whole[$id])&&(!is_string($value)||!preg_match('/^-?(?:0|[1-9][0-9]{0,5}|1000000)$/D',$value)))return null;$text=self::display_scalar($f['type'],$value);if($text===null||!self::field_lines($text,$f['rect'],in_array($f['type'],['address','multiline'],true)))return null;}
        return $clean;
    }
    public static function has_reference(array $fields): bool {
        foreach($fields['scalars']??[] as $f)if(($f['type']??null)==='reference')return true;
        return false;
    }
    public static function reference(int $id): ?string {
        return $id>0&&strlen((string)$id)<=10?'SS-PDF-'.$id:null;
    }
    private static function valid_utc(string $timestamp): bool {
        if(!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\+00:00$/D',$timestamp))return false;
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$timestamp);
        return $date&&$date->format('c')===$timestamp;
    }
    /** System values derive only from immutable signed event timestamps and values. */
    public static function system_values(array $fields,string $timestamp,array $signedValues=[],?string $clientTimestamp=null,?int $executionId=null): ?array {
        if(!self::valid_utc($timestamp)||($clientTimestamp!==null&&(!self::valid_utc($clientTimestamp)||strcmp($clientTimestamp,$timestamp)>0)))return null;
        $values=[];
        foreach($fields['scalars']??[]as $f)if($f['role']==='system'){
            $v=$f['type']==='system-date'?substr($timestamp,0,10):($f['type']==='system-time'?substr($timestamp,11,8):null);
            if(in_array($f['type'],['signing-date','signing-time'],true)){
                $event=($f['signer']??null)==='client'?$clientTimestamp:(($f['signer']??null)==='agency'?$timestamp:null);
                if($event===null)return null;
                $v=$f['type']==='signing-date'?substr($event,0,10):substr($event,11,8);
            }
            if($f['type']==='reference')$v=$executionId===null?null:self::reference($executionId);
            if($f['type']==='calculated'){
                $sum=0;foreach($f['inputs']as $id){$n=$signedValues[$id]??null;if(!is_string($n)||!preg_match('/^-?(?:0|[1-9][0-9]{0,5}|1000000)$/D',$n))return null;$sum+=(int)$n;}
                $v=(string)$sum;
            }
            if($v===null||!self::fits(in_array($f['type'],['calculated','reference'],true)?$v:$v.' UTC',$f['rect']))return null;
            $values[$f['field_id']]=$v;
        }
        return $values;
    }
    public static function signing_name($value,array $field): ?string {
        if(!is_string($value))return null;$name=trim($value);
        if(strlen($name)<2||strlen($name)>80||!preg_match("/^[A-Za-z0-9 .,'-]+$/D",$name)||!preg_match('/[A-Za-z]/',$name))return null;
        $rect=$field['rect']??null;
        if(!is_array($rect)||!isset($rect['width'],$rect['height'])||2*imagefontwidth(5)*strlen('/s/ '.$name)+8>$rect['width']||2*imagefontheight(5)+8>$rect['height'])return null;
        return $name;
    }
    /** Fixed visible ASCII marks and verified labelled decorative pixels; no arbitrary PDF, font, script or external URI. */
    public static function render_signed(string $canonical,array $geometry,array $layout,array $names,array $values=[],?string $systemTimestamp=null,?string $clientTimestamp=null,?int $executionId=null,array $imageReviews=[],array $attachmentReviews=[],array $placementValues=[],array $drawings=[],array $scripts=[]): ?array {
        if(!self::ready())return null;
        $fields=self::signing_fields($layout,$geometry);$pages=self::recognize($canonical,$geometry);
        if(!$fields||!$pages||count($names)!==2)return null;
        foreach(['client','agency']as $role){$value=self::signing_name($names[$role]??null,$fields[$role]);if($value===null)return null;$names[$role]=$value;}
        if(array_diff(array_keys($values),['client','agency']))return null;
        $normalized=[];
        foreach(['client','agency']as $role){$v=$values[$role]??[];if(!is_array($v))return null;$clean=self::scalar_values($fields,$role,$v);if($clean===null)return null;$normalized[$role]=$clean;}
        $hasSystem=(bool)array_filter($fields['scalars']??[],static fn($f)=>$f['role']==='system');
        $system=$hasSystem&&$systemTimestamp!==null?self::system_values($fields,$systemTimestamp,$normalized['client']+$normalized['agency'],$clientTimestamp,$executionId):[];
        if($system===null||($hasSystem&&$systemTimestamp===null))return null;$normalized['system']=$system;
        if(isset($fields['placements'])){
            if(array_diff(array_keys($placementValues),['client','agency']))return null;
            foreach(['client','agency']as $role)if(!is_array($placementValues[$role]??null)||!self::validate_placement_values($fields,$role,$names[$role],$placementValues[$role]))return null;
        }elseif($placementValues)return null;
        if(array_diff(array_keys($drawings),['client','agency']))return null;
        foreach($drawings as $role=>$adoptions)if(!is_array($adoptions)||!self::validate_drawings($fields,$role,$placementValues[$role]??[],$adoptions))return null;
        if(array_diff(array_keys($scripts),['client','agency']))return null;
        foreach($scripts as $role=>$adoptions)if(!is_array($adoptions)||!self::validate_scripts($fields,$role,$placementValues[$role]??[],$adoptions,$drawings[$role]??[]))return null;
        $previews=[];
        foreach($imageReviews as $role=>$review){
            $descriptor=$fields['images'][$role]??null;
            if(!$descriptor||!is_array($review)||!is_string($review['snapshot_sha256']??null)||!is_int($review['actor']??null)||!ImageValue::matches($review,$descriptor,$review['snapshot_sha256'],$role,$review['actor']))return null;
            $preview=ImageValue::preview($review);if(!$preview)return null;$previews[$role]=['png'=>$preview['png'],'alpha'=>($review['schema']??null)==='decorative-raster-review-v2-rgba'];
        }
        foreach($fields['images']??[]as $role=>$descriptor)if($descriptor['required']&&!isset($previews[$role]))return null;
        $attachmentMarks=[];
        foreach($attachmentReviews as $role=>$review){
            $descriptor=$fields['attachments'][$role]??null;
            if(!$descriptor||!is_array($review)||!is_string($review['snapshot_sha256']??null)||!is_int($review['actor']??null)||!TextAttachment::matches($review,$descriptor,$review['snapshot_sha256'],$role,$review['actor']))return null;
            $reference=TextAttachment::reference($review);if(!$reference||!self::fits($reference,$descriptor['rect']))return null;$attachmentMarks[$role]=$reference;
        }
        foreach($fields['attachments']??[]as $role=>$descriptor)if($descriptor['required']&&!isset($attachmentMarks[$role]))return null;
        foreach($pages as $i=>&$page){
            $marks=[];$imageMarks=[];$drawnMarks=[];$scriptMarks=[];foreach($previews as $role=>$preview){$f=$fields['images'][$role];if($f['rect']['page']===$i+1)$imageMarks[]=['rect'=>$f['rect'],'png'=>$preview['png'],'alpha'=>$preview['alpha']];}if(isset($fields['placements'])){
                foreach(['client','agency'] as $role)foreach($fields['placements'][$role]as $f)if($f['rect']['page']===$i+1&&array_key_exists($f['field_id'],$placementValues[$role])){
                    if(isset($scripts[$role][$f['type']]))$scriptMarks[]=['rect'=>$f['rect'],'adoption'=>$scripts[$role][$f['type']]];
                    elseif(isset($drawings[$role][$f['type']]))$drawnMarks[]=['rect'=>$f['rect'],'adoption'=>$drawings[$role][$f['type']]];
                    else $marks[]=['rect'=>$f['rect'],'text'=>($f['type']==='signature'?'/s/ ':'').$placementValues[$role][$f['field_id']]];
                }
            }else foreach(['client','agency']as $role){$f=$fields[$role];if($f['rect']['page']===$i+1)$marks[]=['rect'=>$f['rect'],'text'=>'/s/ '.$names[$role]];}
            foreach($fields['scalars']??[]as $f)if($f['rect']['page']===$i+1&&array_key_exists($f['field_id'],$normalized[$f['role']])){
                $text=self::display_scalar($f['type'],$normalized[$f['role']][$f['field_id']]);
                $lines=$text===null?null:self::field_lines($text,$f['rect'],in_array($f['type'],['address','multiline'],true));
                if(!$lines)return null;$marks[]=['rect'=>$f['rect'],'text'=>$text,'lines'=>$lines];
            }
            foreach($attachmentMarks as $role=>$reference){$f=$fields['attachments'][$role];if($f['rect']['page']===$i+1)$marks[]=['rect'=>$f['rect'],'text'=>$reference];}
            if(!$marks&&!$imageMarks&&!$drawnMarks&&!$scriptMarks)continue;
            $im=@imagecreatefromstring($page['jpeg']);if(!$im||imagesx($im)!==$page['width']||imagesy($im)!==$page['height'])return null;
            foreach($marks as $marked){
                $r=$marked['rect'];$lines=$marked['lines']??[$marked['text']];
                $tw=imagefontwidth(5)*max(array_map('strlen',$lines));$th=imagefontheight(5)*count($lines)+2*(count($lines)-1);
                $mark=imagecreatetruecolor($tw,$th);if(!$mark)return null;
                $white=imagecolorallocate($mark,255,255,255);$ink=imagecolorallocate($mark,12,35,95);
                if(!imagefill($mark,0,0,$white))return null;
                foreach($lines as $iLine=>$line)if(!imagestring($mark,5,0,$iLine*(imagefontheight(5)+2),$line,$ink))return null;
                // Composite the glyph mask only, preserving every untouched source pixel before JPEG encoding.
                $pageInk=imagecolorallocate($im,12,35,95);if($pageInk===false)return null;
                for($gy=0;$gy<$th;$gy++)for($gx=0;$gx<$tw;$gx++)if(imagecolorat($mark,$gx,$gy)===$ink){
                    $px=$r['x']+4+$gx*2;$py=$r['y']+4+$gy*2;
                    if(!imagefilledrectangle($im,$px,$py,$px+1,$py+1,$pageInk))return null;
                }
                unset($mark);
            }
            foreach($scriptMarks as $marked)if(!ScriptValue::render($im,$marked['rect'],$marked['adoption']))return null;
            foreach($drawnMarks as $marked)if(!DrawnValue::render($im,$marked['rect'],$marked['adoption']))return null;
            foreach($imageMarks as $marked){
                $r=$marked['rect'];
                if($marked['alpha']){if(!ImageValue::composite_rgba($im,$marked['png'],$r))return null;continue;}
                $img=@imagecreatefromstring($marked['png']);
                if(!$img||imagesx($img)!==$r['width']||imagesy($img)!==$r['height']||!imagecopy($im,$img,$r['x'],$r['y'],0,0,$r['width'],$r['height']))return null;
                unset($img);
            }
            $level=ob_get_level();if(!ob_start())return null;
            try{$ok=@imagejpeg($im,null,self::JPEG_QUALITY);$jpeg=ob_get_contents();}
            catch(\Throwable $e){$ok=false;$jpeg=false;}
            finally{if(ob_get_level()>$level)ob_end_clean();unset($im);}
            if(!$ok||!is_string($jpeg)||strlen($jpeg)<32)return null;
            $page['jpeg']=$jpeg;$geometry[$i]['jpeg_sha256']=hash('sha256',$jpeg);
        }unset($page);
        $pdf=self::write($pages);
        if(strlen($pdf)>self::MAX_OUTPUT_BYTES||!self::recognize($pdf,$geometry))return null;
        return ['pdf'=>$pdf,'geometry'=>$geometry,'fields'=>$fields];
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
