<?php
namespace SparkSprint\Contracts;
defined('ABSPATH') || exit;

/** Owner-only, encrypted, immutable PDF design drafts. Not a PDF signing engine. */
final class PdfDrafts {
    const TYPE='ss_contract_pdf';
    const META='_ss_pdf_manifest';
    const MAX_BYTES=5242880;
    const MAX_LAYOUT=256000;
    const CHUNK=131072;
    const FIELD_TYPES=['text','multiline','number','currency','percentage','date','time','name','company','title','email','phone','address','signature','initials','checkbox','radio','dropdown','image','stamp','attachment','reference','system-date','system-time','signing-date','signing-time','calculated'];
    const ROLES=['client','agency','prefill','system'];
    public static function boot(): void {
        add_action('init',[self::class,'register']);
        add_action('admin_post_ss_contract_pdf_save',[self::class,'save_action']);
        add_action('admin_post_ss_contract_pdf_load',[self::class,'load_action']);
        add_action('admin_post_ss_contract_pdf_prefill',[self::class,'prefill_action']);
        add_action('admin_post_ss_contract_pdf_normalize',[self::class,'normalize_action']);
    }
    public static function register(): void {
        $caps=array_fill_keys(['edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts','read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts','edit_private_posts','edit_published_posts','create_posts','read'],'manage_options');
        register_post_type(self::TYPE,['public'=>false,'publicly_queryable'=>false,'show_ui'=>false,'show_in_rest'=>false,'exclude_from_search'=>true,'has_archive'=>false,'rewrite'=>false,'query_var'=>false,'can_export'=>false,'map_meta_cap'=>false,'capabilities'=>$caps,'supports'=>['title']]);
    }
    private static function key(): ?string {
        if(!defined('SPARKSPRINT_CONTRACT_STORAGE_KEY')||!is_string(SPARKSPRINT_CONTRACT_STORAGE_KEY)||!function_exists('openssl_encrypt')||!function_exists('openssl_decrypt')||!function_exists('openssl_get_cipher_methods')||!in_array('aes-256-gcm',openssl_get_cipher_methods(),true))return null;
        $raw=base64_decode(SPARKSPRINT_CONTRACT_STORAGE_KEY,true);return is_string($raw)&&strlen($raw)===32?$raw:null;
    }
    public static function ready(): bool {return self::key()!==null;}
    private static function aad(int $id,string $part): string {return 'sparksprint-contract-pdf-v1|'.get_current_blog_id().'|'.$id.'|'.$part;}
    private static function seal(string $bytes,int $id,string $part): ?string {
        $key=self::key();if($key===null)return null;
        $iv=random_bytes(12);$tag='';$ct=openssl_encrypt($bytes,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,self::aad($id,$part),16);
        return is_string($ct)&&strlen($tag)===16?base64_encode($iv.$tag.$ct):null;
    }
    private static function open(string $encoded,int $id,string $part,int $limit): ?string {
        $key=self::key();if($key===null||strlen($encoded)>4*(int)ceil(($limit+28)/3))return null;
        $raw=base64_decode($encoded,true);if($raw===false||strlen($raw)<28)return null;
        $out=openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),self::aad($id,$part));
        return is_string($out)&&strlen($out)<=$limit?$out:null;
    }
    private static function one(int $id,string $meta): ?string {
        $rows=get_post_meta($id,$meta,false);return count($rows)===1&&is_string($rows[0])?$rows[0]:null;
    }
    private static function permitted(): bool {return is_user_logged_in()&&current_user_can('manage_options');}
    private static function own(int $id): bool {
        $p=get_post($id);return $p&&$p->post_type===self::TYPE&&$p->post_status==='private'&&$p->post_password==='';
    }
    private static function json(string $json): ?array {
        try{$data=json_decode($json,true,20,JSON_THROW_ON_ERROR);}catch(\JsonException $e){return null;}
        return is_array($data)?$data:null;
    }
    private static function exact_keys(array $value,array $keys): bool {return count($value)===count($keys)&&!array_diff($keys,array_keys($value));}
    public static function validate_layout(string $json,string $sha): ?array {
        if(strlen($json)>self::MAX_LAYOUT||!preg_match('/^[a-f0-9]{64}$/D',$sha))return null;
        $layout=self::json($json);
        if(!$layout||!self::exact_keys($layout,['version','pdfSha256','pages','fields'])||$layout['version']!==1||!is_string($layout['pdfSha256'])||!hash_equals($sha,$layout['pdfSha256'])||!is_int($layout['pages'])||$layout['pages']<1||$layout['pages']>100||!is_array($layout['fields'])||array_values($layout['fields'])!==$layout['fields']||!count($layout['fields'])||count($layout['fields'])>200)return null;
        $fields=[];$ids=[];
        foreach($layout['fields'] as $f){
            if(!is_array($f))return null;
            $keys=['id','type','name','role','page','x','y','width','height','required'];
            $extra=in_array($f['type']??null,['radio','dropdown'],true)?'options':(($f['type']??null)==='calculated'?'inputs':(in_array($f['type']??null,['signing-date','signing-time'],true)?'signer':(in_array($f['type']??null,['signature','initials','name'],true)?'confirm_placement':null)));
            if($extra!==null&&array_key_exists($extra,$f))$keys[]=$extra;
            foreach(['allow_drawn','allow_script']as $flag)if(array_key_exists($flag,$f)&&in_array($f['type']??null,['signature','initials'],true))$keys[]=$flag;
            if(!self::exact_keys($f,$keys))return null;
            if(!is_string($f['id'])||!preg_match('/^(?![0-9]+$)[A-Za-z0-9_-]{1,80}$/D',$f['id'])||isset($ids[$f['id']])||!is_string($f['type'])||!in_array($f['type'],self::FIELD_TYPES,true)||!is_string($f['role'])||!in_array($f['role'],self::ROLES,true)||!is_string($f['name'])||trim($f['name'])===''||strlen($f['name'])>320||!preg_match('/^[^\p{C}]{1,80}$/uD',$f['name'])||!is_bool($f['required'])||!is_int($f['page'])||$f['page']<1||$f['page']>$layout['pages'])return null;
            $system=in_array($f['type'],['reference','system-date','system-time','signing-date','signing-time','calculated'],true);
            if(($system&&$f['role']!=='system')||(!$system&&$f['role']==='system')||(in_array($f['type'],['signature','initials'],true)&&!in_array($f['role'],['client','agency'],true)))return null;
            foreach(['x','y','width','height']as $k)if((!is_int($f[$k])&&!is_float($f[$k]))||!is_finite((float)$f[$k])||$f[$k]<0||$f[$k]>1)return null;
            if($f['width']<.01||$f['height']<.01||$f['x']+$f['width']>1.000001||$f['y']+$f['height']>1.000001)return null;
            $ids[$f['id']]=true;
            $normalized=['id'=>$f['id'],'type'=>$f['type'],'name'=>$f['name'],'role'=>$f['role'],'page'=>$f['page'],'x'=>$f['x'],'y'=>$f['y'],'width'=>$f['width'],'height'=>$f['height'],'required'=>$f['required']];
            if($extra!==null&&array_key_exists($extra,$f)){
                $v=$f[$extra];
                if($extra==='confirm_placement'){
                    if($v!==true||!in_array($f['role'],['client','agency'],true))return null;
                    $normalized[$extra]=true;
                }elseif($extra==='signer'){
                    if(!in_array($v,['client','agency'],true))return null;$normalized[$extra]=$v;
                }else{
                    if(!is_array($v)||array_values($v)!==$v||count($v)<2||count($v)>($extra==='options'?8:5))return null;
                    foreach($v as $item)if(!is_string($item)||($extra==='options'?(!preg_match('/^[ -~]{1,40}$/D',$item)||trim($item)!==$item):!preg_match('/^(?![0-9]+$)[A-Za-z0-9_-]{1,80}$/D',$item)))return null;
                    if(count(array_unique($v,SORT_STRING))!==count($v))return null;$normalized[$extra]=$v;
                }
            }
            foreach(['allow_drawn','allow_script']as $flag)if(array_key_exists($flag,$f)){
                if($f[$flag]!==true||!in_array($f['type'],['signature','initials'],true)||!in_array($f['role'],['client','agency'],true))return null;
                $normalized[$flag]=true;
            }
            $fields[]=$normalized;
        }
        return ['version'=>1,'pdfSha256'=>$sha,'pages'=>$layout['pages'],'fields'=>$fields];
    }
    public static function plausible_pdf(string $source): bool {
        // This is merely format screening; it is NOT a parser, malware scan, nor verification of page count.
        $n=strlen($source);return $n>=32&&$n<=self::MAX_BYTES&&preg_match('/^%PDF-[12]\.[0-9](?:\r|\n)/D',$source)===1&&preg_match('/%%EOF\s*$/D',substr($source,-1024))===1;
    }
    private static function save_record(int $business,int $parent,string $source,string $layout,?array $prefill=null,?array $normalization=null): ?int {
        if(!self::permitted()||!self::ready()||!self::plausible_pdf($source))return null;
        $owner=Plugin::mapping($business);if(!$owner)return null;
        if($parent){$p=self::manifest($parent);if(!$p||$p['owner']!==$owner||$p['variant']!=='source')return null;}
        if($normalization!==null&&(!$parent||$prefill!==null))return null;
        $sha=hash('sha256',$source);$clean=self::validate_layout($layout,$sha);if(!$clean)return null;
        $normalized=wp_json_encode($clean);if(!is_string($normalized))return null;
        $prefillJson=null;
        if($prefill!==null){$values=FieldValues::validate($clean['fields'],'prefill',$prefill);$prefillJson=$values===null?null:wp_json_encode($values);if(!is_string($prefillJson)||strlen($prefillJson)>self::MAX_LAYOUT)return null;}
        $id=wp_insert_post(['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>'Private PDF design draft'],true);
        if(is_wp_error($id)||!$id)return null;$id=(int)$id;
        $manifest=['version'=>3,'owner'=>$owner,'parent'=>$parent,'actor'=>get_current_user_id(),'created_utc'=>gmdate('c'),'state'=>'draft','source_sha256'=>$sha,'layout_sha256'=>hash('sha256',$normalized),'source_bytes'=>strlen($source),'chunks'=>(int)ceil(strlen($source)/self::CHUNK),'declared_pages'=>$clean['pages'],'fields'=>count($clean['fields']),'prefill_state'=>$prefillJson===null?'unfilled':'validated','prefill_sha256'=>$prefillJson===null?null:hash('sha256',$prefillJson),'variant'=>$normalization===null?'source':'raster_derivative','normalization'=>$normalization];
        $ok=true;
        try{
            foreach(str_split($source,self::CHUNK) as $i=>$chunk){$part='chunk_'.$i;$sealed=self::seal($chunk,$id,$part);if($sealed===null||!add_post_meta($id,'_ss_pdf_'.$part,$sealed,true)){$ok=false;break;}}
            $sealed=self::seal($normalized,$id,'layout');if(!$ok||$sealed===null||!add_post_meta($id,'_ss_pdf_layout',$sealed,true))$ok=false;
            if($prefillJson!==null){$sealed=self::seal($prefillJson,$id,'prefill');if(!$ok||$sealed===null||!add_post_meta($id,'_ss_pdf_prefill',$sealed,true))$ok=false;}
            $encoded=wp_json_encode($manifest);$sealed=is_string($encoded)?self::seal($encoded,$id,'manifest'):null;
            if(!$ok||$sealed===null||!add_post_meta($id,self::META,$sealed,true))$ok=false;
        }catch(\Throwable $e){$ok=false;}
        if(!$ok){wp_delete_post($id,true);return null;}
        return $id;
    }

    public static function save(int $business,int $parent,string $source,string $layout): ?int {
        // Ordinary design revisions deliberately do not carry forward prefill values.
        return self::save_record($business,$parent,$source,$layout);
    }
    public static function save_prefill(int $draft,array $submitted): ?int {
        // Only an owner-confirmed immutable revision may be prefilled; existing source and layout
        // are loaded and revalidated server-side, never accepted as new caller-supplied bytes.
        $r=self::load($draft);if(!$r||$r['manifest']['variant']!=='source')return null;
        if(!array_filter($r['layout']['fields'],static fn($f)=>$f['role']==='prefill'))return null;
        $values=FieldValues::validate($r['layout']['fields'],'prefill',$submitted);
        if($values===null)return null;
        $layout=wp_json_encode($r['layout']);if(!is_string($layout))return null;
        return self::save_record($r['manifest']['owner']['business'],$draft,$r['source'],$layout,$values);
    }

    public static function normalize_record(int $sourceId,array $jpegPages): ?int {
        if(!CanonicalPdf::ready())return null;
        $original=self::load($sourceId);
        if(!$original||$original['manifest']['variant']!=='source'||count($jpegPages)!==$original['manifest']['declared_pages'])return null;
        $canonical=CanonicalPdf::normalize($jpegPages);
        if(!$canonical||!CanonicalPdf::valid_geometry($canonical['geometry'],$original['manifest']['declared_pages']))return null;
        // This is a distinct new review-required document, not the original PDF or a faithful-conversion certificate.
        $layout=$original['layout'];$layout['pdfSha256']=hash('sha256',$canonical['pdf']);$layoutJson=wp_json_encode($layout);
        if(!is_string($layoutJson))return null;
        $provenance=['mode'=>'owner-rendered-static-raster-144dpi-v1','state'=>'review_required','origin_record'=>$sourceId,'origin_source_sha256'=>$original['manifest']['source_sha256'],'origin_layout_sha256'=>$original['manifest']['layout_sha256'],'geometry'=>$canonical['geometry']];
        return self::save_record($original['manifest']['owner']['business'],$sourceId,$canonical['pdf'],$layoutJson,null,$provenance);
    }
    private static function decode_manifest(int $id): ?array {
        if(!self::ready()||!self::own($id))return null;
        $sealed=self::one($id,self::META);$raw=$sealed===null?null:self::open($sealed,$id,'manifest',4096);$m=$raw===null?null:self::json($raw);
        if(!$m||!in_array($m['version']??null,[1,2,3],true)||($m['state']??null)!=='draft'||!is_array($m['owner']??null)||!is_int($m['owner']['business']??null)||!is_int($m['owner']['user']??null)||Plugin::mapping($m['owner']['business'])!==$m['owner']||!is_int($m['source_bytes']??null)||$m['source_bytes']<32||$m['source_bytes']>self::MAX_BYTES||!is_int($m['chunks']??null)||$m['chunks']!==(int)ceil($m['source_bytes']/self::CHUNK)||!is_string($m['source_sha256']??null)||!is_string($m['layout_sha256']??null)||!is_int($m['declared_pages']??null)||!is_int($m['fields']??null)||!is_string($m['created_utc']??null))return null;
        if($m['version']===1){$m['prefill_state']='unfilled';$m['prefill_sha256']=null;}
        elseif(!in_array($m['prefill_state']??null,['unfilled','validated'],true)||!array_key_exists('prefill_sha256',$m)||($m['prefill_state']==='validated'&&(!is_string($m['prefill_sha256'])||!preg_match('/^[a-f0-9]{64}$/D',$m['prefill_sha256'])))||($m['prefill_state']==='unfilled'&&$m['prefill_sha256']!==null))return null;
        if($m['version']<3){$m['variant']='source';$m['normalization']=null;}
        elseif(!in_array($m['variant']??null,['source','raster_derivative'],true)||!array_key_exists('normalization',$m))return null;
        if($m['variant']==='source'&&$m['normalization']!==null)return null;
        if($m['variant']==='raster_derivative'){
            $n=$m['normalization'];
            if(!is_array($n)||count($n)!==6||($n['mode']??null)!=='owner-rendered-static-raster-144dpi-v1'||($n['state']??null)!=='review_required'||!is_int($n['origin_record']??null)||$n['origin_record']<1||$n['origin_record']!==($m['parent']??null)||!is_string($n['origin_source_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$n['origin_source_sha256'])||!is_string($n['origin_layout_sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$n['origin_layout_sha256'])||!is_array($n['geometry']??null)||!CanonicalPdf::valid_geometry($n['geometry'],$m['declared_pages'])||$m['prefill_state']!=='unfilled')return null;
        }
        return $m;
    }
    private static function decode_record(int $id): ?array {
        $m=self::decode_manifest($id);if(!$m)return null;$source='';
        if($m['variant']==='raster_derivative'){
            $n=$m['normalization'];$origin=self::decode_manifest($n['origin_record']);
            if(!$origin||$origin['variant']!=='source'||$origin['owner']!==$m['owner']||$origin['source_sha256']!==$n['origin_source_sha256']||$origin['layout_sha256']!==$n['origin_layout_sha256']||$origin['declared_pages']!==$m['declared_pages'])return null;
        }
        for($i=0;$i<$m['chunks'];$i++){$part='chunk_'.$i;$sealed=self::one($id,'_ss_pdf_'.$part);$chunk=$sealed===null?null:self::open($sealed,$id,$part,self::CHUNK);if($chunk===null)return null;$source.=$chunk;}
        if(strlen($source)!==$m['source_bytes']||!hash_equals($m['source_sha256'],hash('sha256',$source))||!self::plausible_pdf($source))return null;
        $sealed=self::one($id,'_ss_pdf_layout');$layout=$sealed===null?null:self::open($sealed,$id,'layout',self::MAX_LAYOUT);
        if($layout===null||!hash_equals($m['layout_sha256'],hash('sha256',$layout)))return null;
        $clean=self::validate_layout($layout,$m['source_sha256']);if(!$clean||$clean['pages']!==$m['declared_pages']||count($clean['fields'])!==$m['fields'])return null;
        $prefill=null;
        if($m['prefill_state']==='validated'){
            $sealed=self::one($id,'_ss_pdf_prefill');$raw=$sealed===null?null:self::open($sealed,$id,'prefill',self::MAX_LAYOUT);
            if($raw===null||!hash_equals($m['prefill_sha256'],hash('sha256',$raw)))return null;
            $values=self::json($raw);$prefill=$values===null?null:FieldValues::validate($clean['fields'],'prefill',$values);
            if($prefill===null||$prefill!==$values)return null;
        }elseif(get_post_meta($id,'_ss_pdf_prefill',false))return null;
        return ['manifest'=>$m,'source'=>$source,'layout'=>$clean,'prefill'=>$prefill];
    }

    public static function manifest(int $id): ?array {return self::permitted()?self::decode_manifest($id):null;}
    public static function load(int $id): ?array {return self::permitted()?self::decode_record($id):null;}
    /** Customer access is available only through a separately authenticated frozen test execution record. */
    public static function execution_document(int $executionId): ?array {
        $d=PdfSigner::access_descriptor($executionId);if(!$d)return null;
        $r=self::decode_record($d['derivative_id']);$m=$r['manifest']??null;
        if(!$m||$m['variant']!=='raster_derivative'||$m['owner']!==$d['owner']||$m['source_sha256']!==$d['canonical_sha256']||$m['layout_sha256']!==$d['layout_sha256'])return null;
        if(!CanonicalPdf::recognize($r['source'],$m['normalization']['geometry']))return null;
        return $r;
    }
    private static function request(string $nonce): void {
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::permitted())wp_send_json_error(['message'=>'Access denied.'],403);
        check_admin_referer($nonce);nocache_headers();header('Cache-Control: private, no-store, max-age=0');header('X-Content-Type-Options: nosniff');
        if(!is_ssl()&&wp_get_environment_type()!=='local')wp_send_json_error(['message'=>'HTTPS is required for private draft storage.'],403);
        if(!self::ready())wp_send_json_error(['message'=>'Private PDF storage is not configured.'],503);
    }
    private static function scalar(string $key): string {return isset($_POST[$key])&&is_string($_POST[$key])?wp_unslash($_POST[$key]):'';}
    private static function number(string $key): int {$raw=self::scalar($key);return preg_match('/^[1-9][0-9]{0,9}$/D',$raw)?(int)$raw:0;}
    public static function save_action(): void {
        self::request('ss_contract_pdf_save');$f=$_FILES['pdf']??null;
        if(!is_array($f)||($f['error']??null)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name'])||!is_int($f['size']??null)||$f['size']>self::MAX_BYTES||self::scalar('confirm')!=='1')wp_send_json_error(['message'=>'Select a PDF up to 5 MiB and confirm private draft storage.'],400);
        $bytes=file_get_contents($f['tmp_name'],false,null,0,self::MAX_BYTES+1);
        $id=is_string($bytes)?self::save(self::number('business'),self::number('parent'),$bytes,self::scalar('layout')):null;
        if(!$id)wp_send_json_error(['message'=>'Draft rejected. Check the mapped customer, exact PDF, size and field roles.'],400);
        wp_send_json_success(['id'=>$id,'message'=>'Encrypted private draft revision saved. Not issued or signed.']);
    }
    public static function load_action(): void {
        self::request('ss_contract_pdf_load');$id=self::number('draft');$draft=$id?self::load($id):null;
        if(!$draft)wp_send_json_error(['message'=>'Draft unavailable.'],404);
        wp_send_json_success(['id'=>$id,'business'=>$draft['manifest']['owner']['business'],'source'=>base64_encode($draft['source']),'layout'=>$draft['layout'],'prefill'=>$draft['prefill'],'variant'=>$draft['manifest']['variant'],'normalization'=>$draft['manifest']['normalization'],'layout_sha256'=>$draft['manifest']['layout_sha256'],'test_signing'=>PdfSigner::issue_metadata($id,$draft)]);
    }

    public static function prefill_action(): void {
        self::request('ss_contract_pdf_prefill');$id=self::number('draft');$raw=self::scalar('values');
        $values=strlen($raw)<=self::MAX_LAYOUT?self::json($raw):null;
        if(!$id||$values===null||self::scalar('confirm')!=='1')wp_send_json_error(['message'=>'Confirm and provide valid prefill values.'],400);
        $revision=self::save_prefill($id,$values);
        if(!$revision)wp_send_json_error(['message'=>'Prefill rejected. Required, role and field-type validation must pass.'],400);
        wp_send_json_success(['id'=>$revision,'message'=>'Validated prefill saved as a new private draft revision. Not issued or signed.']);
    }

    public static function normalize_action(): void {
        self::request('ss_contract_pdf_normalize');
        if(!CanonicalPdf::ready())wp_send_json_error(['message'=>'Server GD JPEG normalization unavailable.'],503);
        $source=self::number('draft');$f=$_FILES['pages']??null;
        if(!$source||self::scalar('confirm')!=='1'||!is_array($f)||!is_array($f['tmp_name']??null)||!is_array($f['error']??null)||!is_array($f['size']??null))wp_send_json_error(['message'=>'Confirm the new derivative and provide rendered pages.'],400);
        $count=count($f['tmp_name']);
        if($count<1||$count>CanonicalPdf::MAX_PAGES||array_keys($f['tmp_name'])!==range(0,$count-1)||array_keys($f['error'])!==range(0,$count-1)||array_keys($f['size'])!==range(0,$count-1))wp_send_json_error(['message'=>'Invalid rendered page count.'],400);
        $pages=[];$total=0;
        foreach($f['tmp_name']as $i=>$path){
            $size=$f['size'][$i];if(!is_string($path)||$f['error'][$i]!==UPLOAD_ERR_OK||!is_int($size)||$size<32||($total+=$size)>CanonicalPdf::MAX_INPUT_BYTES||!is_uploaded_file($path))wp_send_json_error(['message'=>'Rendered pages exceed limits or upload failed.'],400);
            $bytes=file_get_contents($path,false,null,0,CanonicalPdf::MAX_INPUT_BYTES+1);
            if(!is_string($bytes)||strlen($bytes)!==$size)wp_send_json_error(['message'=>'Rendered page unavailable.'],400);
            $pages[]=$bytes;
        }
        $revision=self::normalize_record($source,$pages);
        if(!$revision)wp_send_json_error(['message'=>'Raster derivative rejected. Check saved source, dimensions, page count and size.'],400);
        wp_send_json_success(['id'=>$revision,'message'=>'New private raster derivative saved. Review required; not issued or signed.']);
    }
    public static function render(): void {
        if(!self::permitted())return;
        echo '<div class="ss-cd-toolbar" data-cd-storage data-cd-endpoint="'.esc_url(admin_url('admin-post.php')).'" data-cd-save-nonce="'.esc_attr(wp_create_nonce('ss_contract_pdf_save')).'" data-cd-load-nonce="'.esc_attr(wp_create_nonce('ss_contract_pdf_load')).'" data-cd-prefill-nonce="'.esc_attr(wp_create_nonce('ss_contract_pdf_prefill')).'" data-cd-normalize-nonce="'.esc_attr(wp_create_nonce('ss_contract_pdf_normalize')).'" data-cd-normalize-ready="'.(CanonicalPdf::ready()?'1':'0').'" data-cd-enabled="'.(self::ready()?'1':'0').'">';
        if(!self::ready()){echo '<p>Encrypted private draft storage is not configured. Local layout export remains available.</p></div>';return;}
        echo '<label>Choose mapped customer <select data-cd-business-picker><option value="">Select a customer</option>';
        if(class_exists('SparkSprint_Customers')){
            foreach(get_posts(['post_type'=>\SparkSprint_Customers::POST_TYPE,'post_status'=>['private','publish'],'numberposts'=>100,'fields'=>'ids','orderby'=>'ID','order'=>'DESC'])as $business){
                $business=(int)$business;if(!Plugin::mapping($business))continue;
                echo '<option value="'.esc_attr((string)$business).'">'.esc_html(get_the_title($business).' · #'.$business).'</option>';
            }
        }
        echo '</select></label><label>Mapped business ID (or enter older customer ID) <input data-cd-business type="number" min="1" step="1"></label><label><input data-cd-consent type="checkbox"> Save this source PDF and layout as an encrypted private draft</label><button data-cd-save type="button" class="button" disabled>Save private revision</button><span data-cd-revision>New revision</span><label>Reopen private revision <select data-cd-reopen><option value="">Choose a revision</option>';
        foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>20,'fields'=>'ids','orderby'=>'ID','order'=>'DESC','update_post_meta_cache'=>false])as $id){$m=self::manifest((int)$id);wp_cache_delete((int)$id,'post_meta');if(!$m)continue;echo '<option value="'.esc_attr((string)$id).'">'.esc_html('#'.$id.' · '.($m['variant']==='raster_derivative'?'Raster derivative, review required':'Source draft').' · business '.$m['owner']['business'].' · '.$m['created_utc']).'</option>';}
        echo '</select></label><button data-cd-load type="button" class="button">Reopen draft</button><p>Local viewer: 20 MiB. Server private storage: 5 MiB per source (hosting upload limits may be lower). Drafts cannot be issued or signed. Page count comes from the browser; source screening is not malware validation.</p></div><div class="ss-cd-panel" data-cd-normalize-panel hidden><h3>Create a new static raster derivative (review required)</h3><p>This converts an owner-rendered copy to a new image-only PDF; it may lose selectable text, annotations, accessibility and original page dimensions. Original bytes remain private and unchanged. No issue or signing.</p><p>Maximum 12 pages, 1800 pixels per dimension, 3 MP per page, 18 MP total, 5 MiB input and output. Server GD JPEG support required.</p><label><input type="checkbox" data-cd-normalize-confirm> I understand this is a distinct new review-required PDF, not the original.</label><button type="button" class="button" data-cd-normalize disabled>Create private raster derivative</button></div><div class="ss-cd-panel" data-cd-canonical-notice hidden><h3>New canonical raster derivative — review required</h3><p>Not a faithful-conversion certificate. Not issued or signed. The layout overlay is a read-only placement guide and is not included in the image-only PDF.</p><p data-cd-canonical-detail></p><p role="status" data-cd-issue-readiness></p><button type="button" class="button" data-cd-download-canonical>Download exact canonical PDF</button>';PdfSigner::issue_control();echo '</div><div class="ss-cd-panel" data-cd-prefill-panel hidden><h3>Owner prefill values (private draft)</h3><p>Save a new immutable revision of the exact stored layout. These are draft values, not signatures.</p><div data-cd-prefill-fields></div><label><input type="checkbox" data-cd-prefill-confirm> I confirm these values for the saved layout.</label><button type="button" class="button" data-cd-saveprefill disabled>Save validated prefill revision</button></div>';
    }
}
PdfDrafts::boot();
