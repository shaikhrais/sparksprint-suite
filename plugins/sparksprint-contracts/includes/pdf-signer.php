<?php
namespace SparkSprint\Contracts;
defined('ABSPATH') || exit;

/** Disposable-local candidate only. Production issue/sign endpoints remain closed. */
final class PdfSigner {
    const TYPE='ss_pdf_execution';
    const META='_ss_pdf_execution';
    const CUSTOMER='_ss_pdf_execution_customer';
    const CHUNK=131072;
    public static function ready(): bool {
        return defined('SPARKSPRINT_CONTRACT_PDF_TEST_SIGNING')&&SPARKSPRINT_CONTRACT_PDF_TEST_SIGNING===true&&wp_get_environment_type()==='local'&&in_array(wp_parse_url(home_url('/'),PHP_URL_HOST),['localhost.invalid','127.0.0.1'],true)&&PdfDrafts::ready()&&CanonicalPdf::ready();
    }
    public static function boot(): void {
        add_action('init',[self::class,'register']);
        add_action('admin_post_ss_pdf_sign_issue',[self::class,'issue_action']);
        add_action('admin_post_ss_pdf_sign_advance',[self::class,'advance_action']);
        add_action('admin_post_ss_pdf_sign_download',[self::class,'download_action']);
        add_action('admin_post_ss_pdf_image_stage',[self::class,'stage_image_action']);
        add_action('admin_post_ss_pdf_image_preview',[self::class,'preview_image_action']);
        add_action('admin_post_ss_pdf_text_stage',[self::class,'stage_attachment_action']);
        add_action('admin_post_ss_pdf_text_preview',[self::class,'preview_attachment_action']);
        add_action('admin_post_ss_pdf_text_download',[self::class,'download_attachment_action']);
        add_action('sparksprint_portal_dashboard',[self::class,'portal']);
    }
    public static function register(): void {
        $caps=array_fill_keys(['edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts','read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts','edit_private_posts','edit_published_posts','create_posts','read'],'manage_options');
        register_post_type(self::TYPE,['public'=>false,'publicly_queryable'=>false,'show_ui'=>false,'show_in_rest'=>false,'exclude_from_search'=>true,'has_archive'=>false,'rewrite'=>false,'query_var'=>false,'can_export'=>false,'map_meta_cap'=>false,'capabilities'=>$caps,'supports'=>['title']]);
    }
    private static function key(): ?string {
        if(!self::ready())return null;$raw=base64_decode(SPARKSPRINT_CONTRACT_STORAGE_KEY,true);return is_string($raw)&&strlen($raw)===32?$raw:null;
    }
    private static function aad(int $id,string $part): string {return 'sparksprint-test-pdf-execution-v1|'.get_current_blog_id().'|'.$id.'|'.$part;}
    private static function seal(int $id,string $part,string $bytes): ?string {
        $key=self::key();if(!$key)return null;$iv=random_bytes(12);$tag='';
        $cipher=openssl_encrypt($bytes,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,self::aad($id,$part),16);
        return is_string($cipher)&&strlen($tag)===16?base64_encode($iv.$tag.$cipher):null;
    }
    private static function unseal(int $id,string $part,string $data,int $limit): ?string {
        $key=self::key();if(!$key||strlen($data)>4*(int)ceil(($limit+28)/3))return null;
        $raw=base64_decode($data,true);if($raw===false||strlen($raw)<28)return null;
        $out=openssl_decrypt(substr($raw,28),'aes-256-gcm',$key,OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16),self::aad($id,$part));
        return is_string($out)&&strlen($out)<=$limit?$out:null;
    }
    private static function encode(array $data,int $flags=0): ?string {
        try{$out=json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR|$flags);}catch(\JsonException $e){return null;}
        return is_string($out)?$out:null;
    }
    private static function digest(array $data): ?string {$raw=self::encode($data);return $raw===null?null:hash('sha256',$raw);}
    private static function hash_value($s): bool {return is_string($s)&&preg_match('/^[a-f0-9]{64}$/D',$s)===1;}
    private static function one(int $id,string $key): ?string {$rows=get_post_meta($id,$key,false);return count($rows)===1&&is_string($rows[0])?$rows[0]:null;}
    private static function review_entry($item,array $descriptor,string $snapshot,string $role,int $actor): ?array {
        if(!is_array($item)||!is_array($item['review']??null)||!self::hash_value($item['review_sha256']??null)||!self::hash_value($item['preview_sha256']??null)||!ImageValue::matches($item['review'],$descriptor,$snapshot,$role,$actor))return null;
        $preview=ImageValue::preview($item['review']);return $preview&&$preview['review_sha256']===$item['review_sha256']&&$preview['preview_sha256']===$item['preview_sha256']?$preview:null;
    }
    private static function attachment_entry($item,array $descriptor,string $snapshot,string $role,int $actor): bool {
        return is_array($item)&&is_array($item['review']??null)&&self::hash_value($item['review_sha256']??null)&&TextAttachment::matches($item['review'],$descriptor,$snapshot,$role,$actor)&&TextAttachment::digest($item['review'])===$item['review_sha256']&&($item['preview_sha256']??null)===$item['review']['normalized_sha256'];
    }
    private static function record(int $id): ?array {
        if(!self::ready())return null;
        $p=get_post($id);if(!$p||$p->post_type!==self::TYPE||$p->post_status!=='private'||$p->post_password!=='')return null;
        $cipher=self::one($id,self::META);$raw=$cipher===null?null:self::unseal($id,'record',$cipher,128000);if(!$raw)return null;
        try{$r=json_decode($raw,true,30,JSON_THROW_ON_ERROR);}catch(\JsonException $e){return null;}
        $s=$r['snapshot']??null;$state=$r['state']??null;$events=$r['events']??null;
        if(!is_array($r)||($r['version']??null)!==1||!is_array($s)||!self::hash_value($r['snapshot_sha256']??null)||self::digest($s)!==$r['snapshot_sha256']||!in_array($state,['issued','client_signed','executed'],true)||!is_int($s['derivative_id']??null)||$s['derivative_id']<1||!is_array($s['owner']??null)||!is_int($s['owner']['business']??null)||Plugin::mapping($s['owner']['business'])!==$s['owner']||!self::hash_value($s['canonical_sha256']??null)||!self::hash_value($s['layout_sha256']??null)||!is_int($s['expires']??null)||!is_array($s['fields']??null)||!isset($s['fields']['client'],$s['fields']['agency'])||!is_array($s['geometry']??null)||!CanonicalPdf::valid_geometry($s['geometry'],count($s['geometry']))||!is_array($events)||array_values($events)!==$events||count($events)!==['issued'=>1,'client_signed'=>2,'executed'=>3][$state])return null;
        $hasReference=CanonicalPdf::has_reference($s['fields']);
        if($hasReference?(!isset($s['execution_id'])||$s['execution_id']!==$id||CanonicalPdf::reference($id)===null):array_key_exists('execution_id',$s))return null;
        $images=$s['fields']['images']??[];
        if(isset($s['fields']['images'])){
            if(!is_array($images)||!$images||count($images)>2||array_diff(array_keys($images),['client','agency'])||!array_key_exists('pending_image',$r))return null;
            $stage=$r['pending_image'];
            if($stage!==null){
                $role=$state==='issued'?'client':($state==='client_signed'?'agency':'');
                $actor=$stage['review']['actor']??null;
                if(!is_array($stage)||!is_int($actor)||!isset($images[$role])||!is_int($stage['expires']??null)||!is_bool($stage['viewed']??null)||($role==='client'&&$actor!==$s['owner']['user'])||($role==='agency'&&$actor===$s['owner']['user'])||!self::review_entry($stage,$images[$role],$r['snapshot_sha256'],$role,$actor))return null;
            }
        }elseif(array_key_exists('pending_image',$r))return null;
        $attachments=$s['fields']['attachments']??[];
        if(isset($s['fields']['attachments'])){
            if(!is_array($attachments)||!$attachments||count($attachments)>2||array_diff(array_keys($attachments),['client','agency'])||!array_key_exists('pending_attachment',$r))return null;
            $stage=$r['pending_attachment'];
            if($stage!==null){
                $role=$state==='issued'?'client':($state==='client_signed'?'agency':'');
                $actor=$stage['review']['actor']??null;
                if(!is_array($stage)||!is_int($actor)||!isset($attachments[$role])||!is_int($stage['expires']??null)||!is_bool($stage['viewed']??null)||($role==='client'&&$actor!==$s['owner']['user'])||($role==='agency'&&$actor===$s['owner']['user'])||!self::attachment_entry($stage,$attachments[$role],$r['snapshot_sha256'],$role,$actor))return null;
            }
        }elseif(array_key_exists('pending_attachment',$r))return null;
        $expected=['issued','client_signed','agency_signed'];
        foreach($events as $i=>$e){
            if(!is_array($e)||($e['event']??null)!==$expected[$i]||($e['snapshot_sha256']??null)!==$r['snapshot_sha256']||!is_int($e['actor']??null)||$e['actor']<1||!is_string($e['timestamp_utc']??null)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\+00:00$/D',$e['timestamp_utc'])||($i>0&&strcmp($e['timestamp_utc'],$events[$i-1]['timestamp_utc'])<0))return null;
            if($i===0){if(($e['reviewed']??null)!==true||$e['actor']===$s['owner']['user'])return null;continue;}
            $role=$i===1?'client':'agency';
            if(($e['field_id']??null)!==$s['fields'][$role]['field_id']||!is_string($e['typed_name']??null)||CanonicalPdf::signing_name($e['typed_name']??null,$s['fields'][$role])!==($e['typed_name']??null)||($e['reviewed']??null)!==true||($e['electronic_consent']??null)!==true||($e['authority_attested']??null)!==true||($role==='client'&&$e['actor']!==$s['owner']['user'])||($role==='agency'&&$e['actor']===$s['owner']['user']))return null;
            if(isset($s['fields']['placements'])){
                if(!is_array($e['placement_values']??null)||!CanonicalPdf::validate_placement_values($s['fields'],$role,$e['typed_name'],$e['placement_values']))return null;
            }elseif(array_key_exists('placement_values',$e))return null;
            if(isset($e['drawing_adoption'])){
                if(!is_array($e['drawing_adoption'])||!$e['drawing_adoption']||!isset($s['fields']['drawn_types'])||!CanonicalPdf::validate_drawings($s['fields'],$role,$e['placement_values']??[],$e['drawing_adoption']))return null;
            }
            if(isset($e['script_adoption'])){
                if(!is_array($e['script_adoption'])||!$e['script_adoption']||!isset($s['fields']['script_types'])||!CanonicalPdf::validate_scripts($s['fields'],$role,$e['placement_values']??[],$e['script_adoption'],$e['drawing_adoption']??[]))return null;
            }
            $image=$e['image_review']??null;$descriptor=$images[$role]??null;
            if($descriptor){
                if($image===null){if($descriptor['required']||array_key_exists('image_review',$e))return null;}
                elseif(($image['approved']??null)!==true||($image['preview_downloaded']??null)!==true||!self::review_entry($image,$descriptor,$r['snapshot_sha256'],$role,$e['actor']))return null;
            }elseif(array_key_exists('image_review',$e))return null;
            $attachment=$e['attachment_review']??null;$descriptor=$attachments[$role]??null;
            if($descriptor){
                if($attachment===null){if($descriptor['required']||array_key_exists('attachment_review',$e))return null;}
                elseif(($attachment['approved']??null)!==true||($attachment['preview_downloaded']??null)!==true||!self::attachment_entry($attachment,$descriptor,$r['snapshot_sha256'],$role,$e['actor']))return null;
            }elseif(array_key_exists('attachment_review',$e))return null;
            if(isset($s['fields']['scalars'])){
                if(!is_array($e['field_values']??null)||CanonicalPdf::scalar_values($s['fields'],$role,$e['field_values'])!==$e['field_values'])return null;
                $system=$role==='agency'?CanonicalPdf::system_values($s['fields'],$e['timestamp_utc'],$events[1]['field_values']+$e['field_values'],$events[1]['timestamp_utc'],$s['execution_id']??null):[];
                if($system===null||($system?($e['system_values']??null)!==$system:array_key_exists('system_values',$e)))return null;
            }elseif(array_key_exists('field_values',$e)||array_key_exists('system_values',$e))return null;
        }
        $copy=$r['copy']??null;
        if($state==='executed'){
            if(!is_array($copy)||!is_string($copy['slot']??null)||!preg_match('/^[a-f0-9]{32}$/D',$copy['slot'])||!is_int($copy['bytes']??null)||$copy['bytes']<32||$copy['bytes']>CanonicalPdf::MAX_OUTPUT_BYTES||!self::hash_value($copy['sha256']??null)||!is_array($copy['geometry']??null)||!CanonicalPdf::valid_geometry($copy['geometry'],count($s['geometry'])))return null;
            foreach($copy['geometry']as $i=>$g)if($g['width_px']!==$s['geometry'][$i]['width_px']||$g['height_px']!==$s['geometry'][$i]['height_px'])return null;
        }elseif($copy!==null)return null;
        return ['record'=>$r,'cipher'=>$cipher];
    }
    public static function access_descriptor(int $id): ?array {
        if(!self::ready()||!is_user_logged_in())return null;$entry=self::record($id);if(!$entry)return null;$r=$entry['record'];$s=$r['snapshot'];
        $admin=current_user_can('manage_options');
        if(!$admin&&(get_current_user_id()!==$s['owner']['user']||($r['state']==='issued'&&$s['expires']<time())))return null;
        return ['derivative_id'=>$s['derivative_id'],'owner'=>$s['owner'],'canonical_sha256'=>$s['canonical_sha256'],'layout_sha256'=>$s['layout_sha256'],'snapshot_sha256'=>$r['snapshot_sha256'],'state'=>$r['state']];
    }

    /** Owner-only exact readback eligibility, not authorization to issue. */
    public static function issue_metadata(int $id,array $draft): array {
        $m=$draft['manifest']??[];
        $base=['eligible'=>false,'reason'=>'Disposable test signing is disabled.','derivative_id'=>$id,'canonical_sha256'=>$m['source_sha256']??null,'layout_sha256'=>$m['layout_sha256']??null];
        if(!self::ready()||!is_user_logged_in()||!current_user_can('manage_options'))return $base;
        if(($m['variant']??null)!=='raster_derivative'){$base['reason']='Only a reviewed canonical derivative can be issued in this disposable test.';return $base;}
        if(!isset($m['owner']['user'])||$m['owner']['user']===get_current_user_id()){$base['reason']='Client and agency must be distinct accounts.';return $base;}
        $geometry=$m['normalization']['geometry']??null;
        if(!is_array($geometry)||!is_array($draft['layout']??null)||!CanonicalPdf::signing_fields($draft['layout'],$geometry)){$base['reason']='At least one required signature per role and only supported nonoverlapping adequately sized placements are required.';return $base;}
        if(!is_string($draft['source']??null)||!CanonicalPdf::recognize($draft['source'],$geometry)){$base['reason']='Canonical PDF recognition failed.';return $base;}
        $base['eligible']=true;$base['reason']='Eligible for disposable test issue after explicit review.';return $base;
    }
    public static function create(int $derivative,string $pdfHash,string $layoutHash,bool $reviewed): ?int {
        if(!self::ready()||!is_user_logged_in()||!current_user_can('manage_options')||!$reviewed)return null;
        $d=PdfDrafts::load($derivative);$m=$d['manifest']??null;
        if(!$m||$m['source_sha256']!==$pdfHash||$m['layout_sha256']!==$layoutHash||!self::issue_metadata($derivative,$d)['eligible'])return null;
        $geometry=$m['normalization']['geometry'];$fields=CanonicalPdf::signing_fields($d['layout'],$geometry);
        if(!$fields)return null;
        $snapshot=['derivative_id'=>$derivative,'owner'=>$m['owner'],'canonical_sha256'=>$pdfHash,'layout_sha256'=>$layoutHash,'origin_source_sha256'=>$m['normalization']['origin_source_sha256'],'geometry'=>$geometry,'fields'=>$fields,'issued_utc'=>gmdate('c'),'expires'=>time()+14*86400];
        $id=wp_insert_post(['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>'Disposable PDF signing test record'],true);if(is_wp_error($id)||!$id)return null;$id=(int)$id;
        if(CanonicalPdf::has_reference($fields)){
            if(CanonicalPdf::reference($id)===null){wp_delete_post($id,true);return null;}
            $snapshot['execution_id']=$id;
        }
        $digest=self::digest($snapshot);if(!$digest){wp_delete_post($id,true);return null;}
        $r=['version'=>1,'snapshot'=>$snapshot,'snapshot_sha256'=>$digest,'state'=>'issued','events'=>[['event'=>'issued','actor'=>get_current_user_id(),'timestamp_utc'=>gmdate('c'),'snapshot_sha256'=>$digest,'reviewed'=>true]],'copy'=>null];
        if(isset($fields['images']))$r['pending_image']=null;if(isset($fields['attachments']))$r['pending_attachment']=null;
        $raw=self::encode($r);$cipher=$raw===null||strlen($raw)>128000?null:self::seal($id,'record',$raw);
        if(!$cipher||!add_post_meta($id,self::META,$cipher,true)||!add_post_meta($id,self::CUSTOMER,(string)$m['owner']['user'],true)){wp_delete_post($id,true);return null;}
        return $id;
    }
    private static function copy_key(string $slot,int $i): string {return '_ss_pdf_test_copy_'.$slot.'_'.$i;}
    private static function discard_slot(int $id,string $slot,int $count): void {for($i=0;$i<$count;$i++)delete_post_meta($id,self::copy_key($slot,$i));}
    private static function store_output(int $id,array $output): ?array {
        $bytes=$output['pdf'];$slot=bin2hex(random_bytes(16));$chunks=str_split($bytes,self::CHUNK);$count=count($chunks);
        try{
            foreach($chunks as $i=>$chunk){$key=self::copy_key($slot,$i);$sealed=self::seal($id,$key,$chunk);if(!$sealed||!add_post_meta($id,$key,$sealed,true)){self::discard_slot($id,$slot,$count);return null;}}
        }catch(\Throwable $e){self::discard_slot($id,$slot,$count);return null;}
        return ['slot'=>$slot,'bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'geometry'=>$output['geometry']];
    }
    private static function stage_role(array $r,string $role,string $group='images'): bool {
        $s=$r['snapshot'];$actor=get_current_user_id();$admin=current_user_can('manage_options');
        return isset($s['fields'][$group][$role])&&$s['expires']>=time()&&(($role==='client'&&!$admin&&$actor===$s['owner']['user']&&$r['state']==='issued')||($role==='agency'&&$admin&&$actor!==$s['owner']['user']&&$r['state']==='client_signed'));
    }
    private static function replace_record(int $id,array $entry,array $next): bool {
        $raw=self::encode($next);$sealed=$raw===null||strlen($raw)>128000?null:self::seal($id,'record',$raw);
        return $sealed!==null&&(bool)update_post_meta($id,self::META,$sealed,$entry['cipher']);
    }
    public static function stage_image(int $id,string $role,string $digest,string $field,string $source): bool {
        if(!self::access_descriptor($id))return false;$entry=self::record($id);if(!$entry)return false;$r=$entry['record'];
        if(!self::stage_role($r,$role)||!hash_equals($r['snapshot_sha256'],$digest))return false;
        $descriptor=$r['snapshot']['fields']['images'][$role];if($descriptor['field_id']!==$field)return false;
        $existing=$r['pending_image']??null;if($existing&&$existing['expires']>=time()&&$existing['review']['actor']!==get_current_user_id())return false;
        $review=ImageValue::prepare($source,$descriptor,$digest,$role,get_current_user_id());$preview=$review?ImageValue::preview($review):null;
        if(!$preview)return false;
        $r['pending_image']=['review'=>$review,'review_sha256'=>$preview['review_sha256'],'preview_sha256'=>$preview['preview_sha256'],'expires'=>min(time()+900,$r['snapshot']['expires']),'viewed'=>false];
        return self::replace_record($id,$entry,$r);
    }
    public static function discard_image(int $id,string $role,string $digest): bool {
        if(!self::access_descriptor($id))return false;$entry=self::record($id);if(!$entry)return false;$r=$entry['record'];
        if(!self::stage_role($r,$role)||!hash_equals($r['snapshot_sha256'],$digest)||!$r['pending_image']||$r['pending_image']['review']['actor']!==get_current_user_id())return false;
        $r['pending_image']=null;return self::replace_record($id,$entry,$r);
    }
    public static function staged_image_descriptor(int $id,string $role): ?array {
        if(!self::access_descriptor($id))return null;$entry=self::record($id);if(!$entry)return null;$r=$entry['record'];$p=$r['pending_image']??null;
        if(!self::stage_role($r,$role)||!$p||$p['review']['actor']!==get_current_user_id())return null;
        return ['review_sha256'=>$p['review_sha256'],'preview_sha256'=>$p['preview_sha256'],'expires'=>$p['expires'],'viewed'=>$p['viewed']];
    }
    public static function preview_image(int $id,string $role,string $reviewHash,string $previewHash): ?string {
        if(!self::access_descriptor($id))return null;$entry=self::record($id);if(!$entry)return null;$r=$entry['record'];$p=$r['pending_image']??null;
        if(!self::stage_role($r,$role)||!$p||$p['expires']<time()||$p['review']['actor']!==get_current_user_id()||!hash_equals($p['review_sha256'],$reviewHash)||!hash_equals($p['preview_sha256'],$previewHash))return null;
        $preview=self::review_entry($p,$r['snapshot']['fields']['images'][$role],$r['snapshot_sha256'],$role,get_current_user_id());if(!$preview)return null;
        if(!$p['viewed']){$r['pending_image']['viewed']=true;if(!self::replace_record($id,$entry,$r))return null;}
        return $preview['png'];
    }
    public static function stage_attachment(int $id,string $role,string $digest,string $field,string $source): bool {
        if(!self::access_descriptor($id))return false;$entry=self::record($id);if(!$entry)return false;$r=$entry['record'];
        if(!self::stage_role($r,$role,'attachments')||!hash_equals($r['snapshot_sha256'],$digest))return false;
        $descriptor=$r['snapshot']['fields']['attachments'][$role];if($descriptor['field_id']!==$field)return false;
        $existing=$r['pending_attachment']??null;if($existing&&$existing['expires']>=time()&&$existing['review']['actor']!==get_current_user_id())return false;
        $review=TextAttachment::prepare($source,$descriptor,$digest,$role,get_current_user_id());$hash=$review?TextAttachment::digest($review):null;if(!$hash)return false;
        $r['pending_attachment']=['review'=>$review,'review_sha256'=>$hash,'preview_sha256'=>$review['normalized_sha256'],'expires'=>min(time()+900,$r['snapshot']['expires']),'viewed'=>false];
        return self::replace_record($id,$entry,$r);
    }
    public static function discard_attachment(int $id,string $role,string $digest): bool {
        if(!self::access_descriptor($id))return false;$entry=self::record($id);if(!$entry)return false;$r=$entry['record'];
        if(!self::stage_role($r,$role,'attachments')||!hash_equals($r['snapshot_sha256'],$digest)||!$r['pending_attachment']||$r['pending_attachment']['review']['actor']!==get_current_user_id())return false;
        $r['pending_attachment']=null;return self::replace_record($id,$entry,$r);
    }
    public static function staged_attachment_descriptor(int $id,string $role): ?array {
        if(!self::access_descriptor($id))return null;$entry=self::record($id);if(!$entry)return null;$r=$entry['record'];$p=$r['pending_attachment']??null;
        if(!self::stage_role($r,$role,'attachments')||!$p||$p['review']['actor']!==get_current_user_id())return null;
        return ['review_sha256'=>$p['review_sha256'],'preview_sha256'=>$p['preview_sha256'],'expires'=>$p['expires'],'viewed'=>$p['viewed']];
    }
    public static function preview_attachment(int $id,string $role,string $reviewHash,string $previewHash): ?string {
        if(!self::access_descriptor($id))return null;$entry=self::record($id);if(!$entry)return null;$r=$entry['record'];$p=$r['pending_attachment']??null;
        if(!self::stage_role($r,$role,'attachments')||!$p||$p['expires']<time()||$p['review']['actor']!==get_current_user_id()||!hash_equals($p['review_sha256'],$reviewHash)||!hash_equals($p['preview_sha256'],$previewHash)||!self::attachment_entry($p,$r['snapshot']['fields']['attachments'][$role],$r['snapshot_sha256'],$role,get_current_user_id()))return null;
        if(!$p['viewed']){$r['pending_attachment']['viewed']=true;if(!self::replace_record($id,$entry,$r))return null;}
        return $p['review']['text'];
    }
    public static function final_attachment(int $id,string $role): ?string {
        if(!in_array($role,['client','agency'],true)||!self::access_descriptor($id))return null;
        $entry=self::record($id);$r=$entry['record']??null;if(!$r||$r['state']!=='executed'||!PdfDrafts::execution_document($id))return null;
        $item=$r['events'][$role==='client'?1:2]['attachment_review']??null;
        return is_array($item)?$item['review']['text']:null;
    }
    public static function advance(int $id,string $role,string $digest,$name,bool $review,bool $consent,bool $authority,array $values=[],?array $imageApproval=null,?array $attachmentApproval=null,?array $placementApproval=null,array $drawingInputs=[],array $scriptInputs=[]): bool {
        if(!$review||!$consent||!$authority||!self::access_descriptor($id))return false;
        $entry=self::record($id);if(!$entry)return false;$r=$entry['record'];$s=$r['snapshot'];
        if(!hash_equals($r['snapshot_sha256'],$digest)||$s['expires']<time())return false;
        $admin=current_user_can('manage_options');$actor=get_current_user_id();
        if($role==='client'){if($admin||$actor!==$s['owner']['user']||$r['state']!=='issued')return false;}
        elseif($role==='agency'){if(!$admin||$actor===$s['owner']['user']||$r['state']!=='client_signed')return false;}
        else return false;
        $typed=CanonicalPdf::signing_name($name,$s['fields'][$role]);$clean=CanonicalPdf::scalar_values($s['fields'],$role,$values);if($typed===null||$clean===null)return false;
        $placements=null;
        if(isset($s['fields']['placements'])){
            if(!is_array($placementApproval)||!is_array($placementApproval['selected']??null)||count($placementApproval)!==2||!array_key_exists('initials',$placementApproval))return false;
            $placements=CanonicalPdf::placement_values($s['fields'],$role,$typed,$placementApproval['initials'],$placementApproval['selected']);
            if($placements===null)return false;
        }elseif($placementApproval!==null)return false;
        $drawings=CanonicalPdf::drawing_adoptions($s['fields'],$role,$placements??[],$drawingInputs);if($drawings===null)return false;
        $scripts=CanonicalPdf::script_adoptions($s['fields'],$role,$placements??[],$scriptInputs,$drawings);if($scripts===null)return false;
        $document=PdfDrafts::execution_document($id);if(!$document||CanonicalPdf::signing_fields($document['layout'],$s['geometry'])!==$s['fields'])return false;
        $image=null;$descriptor=$s['fields']['images'][$role]??null;$pending=$r['pending_image']??null;
        if($descriptor){
            if($pending){
                if($pending['expires']<time()||$pending['viewed']!==true||$pending['review']['actor']!==$actor||$imageApproval!==['review_sha256'=>$pending['review_sha256'],'preview_sha256'=>$pending['preview_sha256'],'approved'=>true]||!self::review_entry($pending,$descriptor,$digest,$role,$actor))return false;
                $image=['review'=>$pending['review'],'review_sha256'=>$pending['review_sha256'],'preview_sha256'=>$pending['preview_sha256'],'approved'=>true,'preview_downloaded'=>true];
            }elseif($descriptor['required']||$imageApproval!==null)return false;
        }elseif($imageApproval!==null)return false;
        $attachment=null;$descriptor=$s['fields']['attachments'][$role]??null;$pending=$r['pending_attachment']??null;
        if($descriptor){
            if($pending){
                if($pending['expires']<time()||$pending['viewed']!==true||$pending['review']['actor']!==$actor||$attachmentApproval!==['review_sha256'=>$pending['review_sha256'],'preview_sha256'=>$pending['preview_sha256'],'approved'=>true]||!self::attachment_entry($pending,$descriptor,$digest,$role,$actor))return false;
                $attachment=['review'=>$pending['review'],'review_sha256'=>$pending['review_sha256'],'preview_sha256'=>$pending['preview_sha256'],'approved'=>true,'preview_downloaded'=>true];
            }elseif($descriptor['required']||$attachmentApproval!==null)return false;
        }elseif($attachmentApproval!==null)return false;
        $next=$r;if(isset($s['fields']['images']))$next['pending_image']=null;if(isset($s['fields']['attachments']))$next['pending_attachment']=null;$next['state']=$role==='client'?'client_signed':'executed';$timestamp=gmdate('c');
        $event=['event'=>$role.'_signed','actor'=>$actor,'timestamp_utc'=>$timestamp,'snapshot_sha256'=>$digest,'field_id'=>$s['fields'][$role]['field_id'],'typed_name'=>$typed,'reviewed'=>true,'electronic_consent'=>true,'authority_attested'=>true];
        if(isset($s['fields']['scalars'])){
            $event['field_values']=$clean;
            if($role==='agency'){$system=CanonicalPdf::system_values($s['fields'],$timestamp,$r['events'][1]['field_values']+$clean,$r['events'][1]['timestamp_utc'],$s['execution_id']??null);if($system===null)return false;if($system)$event['system_values']=$system;}
        }
        if($placements!==null)$event['placement_values']=$placements;if($drawings)$event['drawing_adoption']=$drawings;if($scripts)$event['script_adoption']=$scripts;
        if($image)$event['image_review']=$image;if($attachment)$event['attachment_review']=$attachment;
        $next['events'][]=$event;
        $copy=null;
        if($role==='agency'){
            $imageReviews=[];
            if(isset($r['events'][1]['image_review']))$imageReviews['client']=$r['events'][1]['image_review']['review'];
            if($image)$imageReviews['agency']=$image['review'];
            $attachmentReviews=[];
            if(isset($r['events'][1]['attachment_review']))$attachmentReviews['client']=$r['events'][1]['attachment_review']['review'];
            if($attachment)$attachmentReviews['agency']=$attachment['review'];
            $output=CanonicalPdf::render_signed($document['source'],$s['geometry'],$document['layout'],['client'=>$r['events'][1]['typed_name'],'agency'=>$typed],['client'=>$r['events'][1]['field_values']??[],'agency'=>$clean],$timestamp,$r['events'][1]['timestamp_utc'],$s['execution_id']??null,$imageReviews,$attachmentReviews,isset($s['fields']['placements'])?['client'=>$r['events'][1]['placement_values'],'agency'=>$placements]:[],isset($s['fields']['drawn_types'])?['client'=>$r['events'][1]['drawing_adoption']??[],'agency'=>$drawings]:[],isset($s['fields']['script_types'])?['client'=>$r['events'][1]['script_adoption']??[],'agency'=>$scripts]:[]);
            if(!$output||$output['fields']!==$s['fields'])return false;
            $copy=self::store_output($id,$output);if(!$copy)return false;$next['copy']=$copy;
        }
        $raw=self::encode($next);$cipher=$raw===null||strlen($raw)>128000?null:self::seal($id,'record',$raw);
        if(!$cipher||!update_post_meta($id,self::META,$cipher,$entry['cipher'])){
            if($copy)self::discard_slot($id,$copy['slot'],(int)ceil($copy['bytes']/self::CHUNK));
            return false;
        }
        return true;
    }
    public static function signed_copy(int $id): ?array {
        if(!self::access_descriptor($id))return null;$entry=self::record($id);$r=$entry['record']??null;
        if(!$r||$r['state']!=='executed'||!PdfDrafts::execution_document($id))return null;$c=$r['copy'];$bytes='';
        for($i=0;$i<(int)ceil($c['bytes']/self::CHUNK);$i++){$key=self::copy_key($c['slot'],$i);$sealed=self::one($id,$key);$chunk=$sealed===null?null:self::unseal($id,$key,$sealed,self::CHUNK);if($chunk===null)return null;$bytes.=$chunk;}
        if(strlen($bytes)!==$c['bytes']||!hash_equals($c['sha256'],hash('sha256',$bytes))||!CanonicalPdf::recognize($bytes,$c['geometry']))return null;
        $auditEvents=$r['events'];
        foreach($auditEvents as &$auditEvent){
            if(isset($auditEvent['image_review']['review']['jpeg_base64']))unset($auditEvent['image_review']['review']['jpeg_base64']);
            if(isset($auditEvent['image_review']['review']['png_base64']))unset($auditEvent['image_review']['review']['png_base64']);
            if(isset($auditEvent['attachment_review']['review']['text']))unset($auditEvent['attachment_review']['review']['text']);
        }unset($auditEvent);
        $scriptUsed=false;foreach($auditEvents as $e)if(!empty($e['script_adoption']))$scriptUsed=true;
        $evidence=['schema'=>$scriptUsed?'sparksprint-disposable-allura-placement-v7':(isset($r['snapshot']['fields']['drawn_types'])?'sparksprint-disposable-drawn-placement-v6':(isset($r['snapshot']['fields']['placements'])?'sparksprint-disposable-explicit-placement-v5':(isset($r['snapshot']['fields']['attachments'])?'sparksprint-disposable-plain-text-attachment-v4':(isset($r['snapshot']['fields']['images'])?'sparksprint-disposable-decorative-raster-signature-v3':(isset($r['snapshot']['fields']['scalars'])?'sparksprint-disposable-raster-scalar-signature-v2':'sparksprint-disposable-raster-typed-signature-v1'))))),'record_id'=>$id,'snapshot'=>$r['snapshot'],'snapshot_sha256'=>$r['snapshot_sha256'],'events'=>$auditEvents,'final_pdf_sha256'=>$c['sha256'],'final_geometry'=>$c['geometry'],'limitations'=>'Disposable test only; lossy raster derivative; account-attested typed names, not certificate-based digital signatures or legal certification.'];
        $digest=self::digest($evidence);$json=$digest===null?null:self::encode(['evidence'=>$evidence,'evidence_sha256'=>$digest],JSON_PRETTY_PRINT);
        return $json===null?null:['pdf'=>$bytes,'json'=>$json."\n",'sha256'=>$c['sha256']];
    }
    public static function integrity_receipt(int $id): ?array {
        $access=self::access_descriptor($id);
        if(!$access||$access['state']!=='executed')return null;
        $copy=self::signed_copy($id);if(!$copy)return null;
        return DeliveryLifecycle::integrity_receipt($id,$access['snapshot_sha256'],$access['canonical_sha256'],$copy['pdf'],$copy['json']);
    }
    private static function scalar(string $k): string {return isset($_POST[$k])&&is_string($_POST[$k])?trim(wp_unslash($_POST[$k])):'';}
    private static function id(string $k): int {$s=self::scalar($k);return preg_match('/^[1-9][0-9]{0,9}$/D',$s)?(int)$s:0;}
    private static function require_request(string $nonce): void {
        if(!self::ready()||!is_user_logged_in()||($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('Disposable test signing disabled.','Contracts',['response'=>403]);
        check_admin_referer($nonce);
    }
    private static function redirect(): void {
        wp_safe_redirect(current_user_can('manage_options')?admin_url('admin.php?page='.Plugin::PAGE):add_query_arg('ss_portal','1',home_url('/')),303);exit;
    }
    public static function issue_action(): void {
        self::require_request('ss_pdf_sign_issue');if(!self::create(self::id('derivative'),self::scalar('canonical_sha256'),self::scalar('layout_sha256'),self::scalar('review')==='1'))wp_die('Test issue rejected. At least one required signature per role and supported nonoverlapping placements with exact reviewed bytes are required.','Contracts',['response'=>400]);self::redirect();
    }

    private static function submitted_values(int $id,string $role): ?array {
        if(!self::access_descriptor($id)||!in_array($role,['client','agency'],true))return null;
        $entry=self::record($id);if(!$entry)return null;
        $raw=$_POST['values']??[];if(!is_array($raw)||count($raw)>28)return null;
        $types=[];foreach($entry['record']['snapshot']['fields']['scalars']??[]as $field)if($field['role']===$role)$types[$field['field_id']]=$field['type'];
        $values=[];
        foreach($raw as $id=>$value){
            if(!is_string($id)||!isset($types[$id])||!is_string($value))return null;
            $value=wp_unslash($value);if($value==='')continue;
            if($types[$id]==='checkbox'){if(!in_array($value,['1','0'],true))return null;$values[$id]=$value==='1';}
            else $values[$id]=$value;
        }
        return $values;
    }
    public static function stage_image_action(): void {
        $id=self::id('execution');self::require_request('ss_pdf_image_'.$id);
        $role=self::scalar('role');$digest=self::scalar('snapshot_sha256');
        if(self::scalar('operation')==='discard'){
            if(!self::discard_image($id,$role,$digest))wp_die('Decorative image discard rejected.','Contracts',['response'=>409]);
            self::redirect();
        }
        if(self::scalar('operation')!==''&&self::scalar('operation')!=='stage')wp_die('Unknown decorative operation.','Contracts',['response'=>400]);
        $upload=$_FILES['image']??null;
        if(!is_array($upload)||($upload['error']??null)!==UPLOAD_ERR_OK||!is_int($upload['size']??null)||$upload['size']<32||$upload['size']>ImageValue::MAX_INPUT||!is_string($upload['tmp_name']??null)||!is_uploaded_file($upload['tmp_name']))wp_die('Choose a bounded local PNG or JPEG.','Contracts',['response'=>400]);
        $bytes=@file_get_contents($upload['tmp_name'],false,null,0,ImageValue::MAX_INPUT+1);
        if(!is_string($bytes)||strlen($bytes)!==$upload['size']||!self::stage_image($id,$role,$digest,self::scalar('field_id'),$bytes))wp_die('Decorative image staging rejected.','Contracts',['response'=>409]);
        self::redirect();
    }
    public static function preview_image_action(): void {
        $id=self::id('execution');self::require_request('ss_pdf_image_preview_'.$id);
        $png=self::preview_image($id,self::scalar('role'),self::scalar('review_sha256'),self::scalar('preview_sha256'));
        if($png===null)wp_die('Decorative review unavailable or expired.','Contracts',['response'=>404]);
        nocache_headers();header('Cache-Control: private, no-store, max-age=0');header('X-Content-Type-Options: nosniff');header('Content-Type: image/png');header('Content-Disposition: attachment; filename="sparksprint-decorative-test-preview.png"');echo $png;exit;
    }
    private static function text_download(string $bytes,string $filename): void {
        nocache_headers();header('Cache-Control: private, no-store, max-age=0');header('X-Content-Type-Options: nosniff');header('Content-Type: text/plain; charset=us-ascii');header('Content-Disposition: attachment; filename="'.$filename.'"');echo $bytes;exit;
    }
    public static function stage_attachment_action(): void {
        $id=self::id('execution');self::require_request('ss_pdf_text_'.$id);
        $role=self::scalar('role');$digest=self::scalar('snapshot_sha256');
        if(self::scalar('operation')==='discard'){
            if(!self::discard_attachment($id,$role,$digest))wp_die('Plain-text discard rejected.','Contracts',['response'=>409]);self::redirect();
        }
        $text=$_POST['attachment_text']??null;
        if(!is_string($text)||!empty($_FILES)||!in_array(self::scalar('operation'),['','stage'],true)||!self::stage_attachment($id,$role,$digest,self::scalar('field_id'),wp_unslash($text)))wp_die('Bounded plain-text staging rejected.','Contracts',['response'=>409]);self::redirect();
    }
    public static function preview_attachment_action(): void {
        $id=self::id('execution');self::require_request('ss_pdf_text_preview_'.$id);
        $text=self::preview_attachment($id,self::scalar('role'),self::scalar('review_sha256'),self::scalar('preview_sha256'));
        if($text===null)wp_die('Plain-text preview unavailable or expired.','Contracts',['response'=>404]);self::text_download($text,'sparksprint-disposable-text-preview.txt');
    }
    public static function download_attachment_action(): void {
        $id=self::id('execution');self::require_request('ss_pdf_text_download_'.$id);$role=self::scalar('role');
        $text=self::final_attachment($id,$role);
        if($text===null)wp_die('Plain-text attachment unavailable.','Contracts',['response'=>404]);self::text_download($text,'sparksprint-disposable-'.$role.'-attachment.txt');
    }
    public static function advance_action(): void {
        $id=self::id('execution');self::require_request('ss_pdf_sign_'.$id);$role=self::scalar('role');$values=self::submitted_values($id,$role);$imageApproval=null;
        if(isset($_POST['image_review_sha256'])||isset($_POST['image_preview_sha256'])||isset($_POST['image_approved']))$imageApproval=['review_sha256'=>self::scalar('image_review_sha256'),'preview_sha256'=>self::scalar('image_preview_sha256'),'approved'=>self::scalar('image_approved')==='1'];
        $attachmentApproval=null;
        if(isset($_POST['attachment_review_sha256'])||isset($_POST['attachment_preview_sha256'])||isset($_POST['attachment_approved']))$attachmentApproval=['review_sha256'=>self::scalar('attachment_review_sha256'),'preview_sha256'=>self::scalar('attachment_preview_sha256'),'approved'=>self::scalar('attachment_approved')==='1'];
        $placementApproval=null;
        if(isset($_POST['placement_ids'])||isset($_POST['initials_once'])){
            $selected=$_POST['placement_ids']??null;$initials=$_POST['initials_once']??null;
            if(!is_array($selected)||count($selected)>30||array_values($selected)!==$selected||($initials!==null&&!is_string($initials)))wp_die('Invalid placement selection.','Contracts',['response'=>400]);
            $ids=[];foreach($selected as $v){if(!is_string($v))wp_die('Invalid placement ID.','Contracts',['response'=>400]);$ids[]=wp_unslash($v);}
            $placementApproval=['selected'=>$ids,'initials'=>$initials===null?null:trim(wp_unslash($initials))];
        }
        $drawingInputs=[];
        foreach(['signature','initials']as $kind)if(isset($_POST['drawing_'.$kind])){
            $raw=$_POST['drawing_'.$kind];
            if(!is_string($raw)||strlen($raw)>12000)wp_die('Invalid drawn mark data.','Contracts',['response'=>400]);
            $raw=wp_unslash($raw);if($raw==='')continue;
            try{$pts=json_decode($raw,true,10,JSON_THROW_ON_ERROR);}catch(\JsonException $e){wp_die('Invalid drawn mark data.','Contracts',['response'=>400]);}
            if(!is_array($pts))wp_die('Invalid drawn mark data.','Contracts',['response'=>400]);$drawingInputs[$kind]=$pts;
        }
        $scriptInputs=[];
        foreach(['signature','initials']as $kind)if(isset($_POST['script_'.$kind])){
            $raw=$_POST['script_'.$kind];if(!is_string($raw)||strlen($raw)>32)wp_die('Invalid script style.','Contracts',['response'=>400]);$raw=wp_unslash($raw);
            if($raw==='')continue;if($raw!==ScriptValue::STYLE)wp_die('Unsupported script style.','Contracts',['response'=>400]);$scriptInputs[$kind]=$raw;
        }
        if($values===null||!self::advance($id,$role,self::scalar('snapshot_sha256'),self::scalar('name'),self::scalar('review')==='1',self::scalar('econsent')==='1',self::scalar('authority')==='1',$values,$imageApproval,$attachmentApproval,$placementApproval,$drawingInputs,$scriptInputs))wp_die('Test signature rejected. Check assigned fields, value format and fit, role, consent, exact document and expiry.','Contracts',['response'=>409]);self::redirect();
    }
    public static function download_action(): void {
        $id=self::id('execution');self::require_request('ss_pdf_download_'.$id);
        if(!self::access_descriptor($id))wp_die('Record unavailable.','Contracts',['response'=>404]);
        $kind=self::scalar('kind');
        if($kind==='canonical'){$d=PdfDrafts::execution_document($id);$bytes=$d['source']??null;$ext='canonical-test.pdf';$mime='application/pdf';}
        elseif(in_array($kind,['signed','audit'],true)){$d=self::signed_copy($id);$bytes=$d[$kind==='signed'?'pdf':'json']??null;$ext=$kind==='signed'?'signed-test.pdf':'audit-test.json';$mime=$kind==='signed'?'application/pdf':'application/json';}
        elseif($kind==='receipt'){$receipt=self::integrity_receipt($id);$bytes=$receipt===null?null:self::encode($receipt,JSON_PRETTY_PRINT);$ext='integrity-receipt-test.json';$mime='application/json';}
        else{$bytes=null;}
        if(!is_string($bytes))wp_die('Record unavailable.','Contracts',['response'=>404]);
        nocache_headers();header('Cache-Control: private, no-store, max-age=0');header('X-Content-Type-Options: nosniff');header('Content-Type: '.$mime);header('Content-Disposition: attachment; filename="sparksprint-pdf-'.$id.'-'.$ext.'"');echo $bytes;exit;
    }
    public static function issue_control(): void {
        if(!self::ready()||!current_user_can('manage_options'))return;
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" data-cd-test-issue hidden><h4>Disposable test only (not available in production)</h4><p>At least one required client signature and one agency signature, plus explicitly confirmed extra signature/initials placements and supported required or optional fields, all in nonoverlapping adequately sized rectangles. Other field types are rejected.</p><input type="hidden" name="action" value="ss_pdf_sign_issue"><input type="hidden" name="derivative" data-cd-sign-derivative><input type="hidden" name="canonical_sha256" data-cd-sign-pdfhash><input type="hidden" name="layout_sha256" data-cd-sign-layouthash">';
        wp_nonce_field('ss_pdf_sign_issue');echo '<label><input type="checkbox" name="review" value="1" required> I reviewed every page of this exact new canonical test PDF and its signature placements.</label><button>Issue disposable PDF signing test</button></form>';
    }
    private static function download_form(int $id,string $kind,string $label): void {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"'.($kind==='canonical'?' data-ss-canonical-download':'').'><input type="hidden" name="action" value="ss_pdf_sign_download"><input type="hidden" name="execution" value="'.esc_attr((string)$id).'"><input type="hidden" name="kind" value="'.esc_attr($kind).'">';
        wp_nonce_field('ss_pdf_download_'.$id);echo '<button>'.esc_html($label).'</button></form>';
    }

    private static function scalar_control(array $field): void {
        $name='values['.$field['field_id'].']';$required=$field['required']?' required':'';
        $caption=esc_html($field['name'].' ('.$field['type'].')'.($field['required']?' — required':''));
        echo $field['type']==='radio'?'<fieldset><legend>'.$caption.'</legend>':'<label>'.$caption.' ';
        if($field['type']==='checkbox')echo '<select name="'.esc_attr($name).'"'.$required.'><option value="">Choose</option><option value="1">Yes</option><option value="0">No</option></select>';
        elseif($field['type']==='dropdown'){
            echo '<select name="'.esc_attr($name).'"'.$required.'><option value="">Choose</option>';
            foreach($field['options']as $opt)echo '<option value="'.esc_attr($opt).'">'.esc_html($opt).'</option>';
            echo '</select>';
        }elseif($field['type']==='radio'){
            if(!$field['required'])echo '<label><input type="radio" name="'.esc_attr($name).'" value="" checked> Omit</label>';
            foreach($field['options']as $opt)echo '<label><input type="radio" name="'.esc_attr($name).'" value="'.esc_attr($opt).'"'.$required.'> '.esc_html($opt).'</label>';
        }elseif(in_array($field['type'],['address','multiline'],true)){
            echo '<textarea name="'.esc_attr($name).'" rows="4" maxlength="724"'.$required.'></textarea><span>Up to four nonempty lines, ASCII only, must fit approved rectangle.</span>';
        }else{
            $type=in_array($field['type'],['date','time','email'],true)?$field['type']:($field['type']==='phone'?'tel':'text');
            $max=['name'=>180,'company'=>180,'title'=>180,'email'=>254,'phone'=>32][$field['type']]??80;
            echo '<input type="'.esc_attr($type).'" name="'.esc_attr($name).'" maxlength="'.esc_attr((string)$max).'"'.$required.'>';
        }
        echo $field['type']==='radio'?'</fieldset>':'</label>';
    }
    private static function show(int $id): void {
        if(!self::access_descriptor($id))return;$entry=self::record($id);if(!$entry)return;$r=$entry['record'];$s=$r['snapshot'];$admin=current_user_can('manage_options');
        echo '<article class="ss-portal__card ss-pdf-signing-record"><h3>Disposable PDF signing test #'.esc_html((string)$id).'</h3><p>State: '.esc_html($r['state']).' · TEST ONLY, not legal certification or real obligation</p><p>Canonical PDF SHA-256: <code>'.esc_html($s['canonical_sha256']).'</code></p><p>Layout SHA-256: <code>'.esc_html($s['layout_sha256']).'</code></p><p>Execution snapshot SHA-256: <code>'.esc_html($r['snapshot_sha256']).'</code></p>';
        echo '<p>The downloaded canonical document is the exact frozen signing-test source, but is a raster image-only PDF. It is not an accessible-text document; the following captions describe field roles, locations and required status. Review with an appropriate accessible equivalent before any real-signing design.</p>';
        self::download_form($id,'canonical','Download exact frozen canonical test PDF');
        if(isset($s['execution_id']))echo '<p>System signing-test record reference: <code>'.esc_html(CanonicalPdf::reference($s['execution_id'])).'</code></p>';
        if(isset($s['fields']['placements']))foreach($s['fields']['placements']as $group)foreach($group as $f)echo '<p>'.esc_html($f['name'].' · '.$f['role'].' · '.$f['type'].' · '.($f['required']?'required':'optional').' · page '.$f['rect']['page'].'; x '.$f['rect']['x'].', y '.$f['rect']['y'].', width '.$f['rect']['width'].', height '.$f['rect']['height'].' pixels').'</p>';
        else foreach(['client','agency']as $role){$f=$s['fields'][$role];echo '<p>'.esc_html(ucfirst($role).' typed signature placement: page '.$f['rect']['page'].'; x '.$f['rect']['x'].', y '.$f['rect']['y'].', width '.$f['rect']['width'].', height '.$f['rect']['height'].' pixels at 144 DPI').'</p>';}
        foreach($s['fields']['script_types']??[]as $scriptRole=>$kinds)echo '<p>'.esc_html(ucfirst($scriptRole).' can optionally adopt the pinned Allura typed-script appearance for own fictional '.implode(' / ',array_keys($kinds)).' placements.').'</p>';
        foreach($s['fields']['drawn_types']??[]as $drawRole=>$kinds)echo '<p>'.esc_html(ucfirst($drawRole).' can adopt their own fictional drawn '.implode(' / ',array_keys($kinds)).' once in this disposable record; typed full name remains required.').'</p>';
        foreach($s['fields']['images']??[]as $f)echo '<p>'.esc_html($f['name'].' · '.$f['role'].' · decorative '.$f['type'].' (not signature) · '.($f['required']?'required':'optional').' · page '.$f['rect']['page'].'; x '.$f['rect']['x'].', y '.$f['rect']['y'].', width '.$f['rect']['width'].', height '.$f['rect']['height'].' pixels').'</p>';
        foreach($s['fields']['attachments']??[]as $f)echo '<p>'.esc_html($f['name'].' · '.$f['role'].' · plain-text attachment fingerprint · '.($f['required']?'required':'optional').' · page '.$f['rect']['page'].'; x '.$f['rect']['x'].', y '.$f['rect']['y'].', width '.$f['rect']['width'].', height '.$f['rect']['height'].' pixels').'</p>';
        $scalarById=[];
        foreach($s['fields']['scalars']??[]as $f){$scalarById[$f['field_id']]=$f;echo '<p>'.esc_html($f['name'].' · '.$f['role'].' · '.$f['type'].' · '.($f['required']?'required':'optional').' · page '.$f['rect']['page'].'; x '.$f['rect']['x'].', y '.$f['rect']['y'].', width '.$f['rect']['width'].', height '.$f['rect']['height'].' pixels').'</p>';if(isset($f['options']))echo '<p>Approved choices: '.esc_html(implode(' | ',$f['options'])).'</p>';if(isset($f['signer']))echo '<p>UTC signing event: '.esc_html($f['signer']).'</p>';if(isset($f['inputs']))echo '<p>Sum of required number IDs: '.esc_html(implode(' + ',$f['inputs'])).'</p>';}
        foreach($r['events']as $e)if(isset($e['typed_name'])){
            echo '<p>'.esc_html($e['event'].' · '.$e['typed_name'].' · '.$e['timestamp_utc']).'</p>';
            if(isset($e['script_adoption']))foreach($e['script_adoption']as $kind=>$mark)echo '<p>'.esc_html('Own Allura '.$kind.' style adoption SHA-256: '.$mark['sha256']).'</p>';
            if(isset($e['drawing_adoption']))foreach($e['drawing_adoption']as $kind=>$mark)echo '<p>'.esc_html('Own drawn '.$kind.' adoption SHA-256: '.$mark['sha256']).'</p>';
            if(isset($e['placement_values']))foreach($e['placement_values']as $fieldId=>$mark)echo '<p>'.esc_html('Explicitly confirmed '.$fieldId.': '.$mark).'</p>';
            if(isset($e['attachment_review']))echo '<p>Plain-text attachment approved; fingerprint '.esc_html(TextAttachment::reference($e['attachment_review']['review'])).'; SHA-256: <code>'.esc_html($e['attachment_review']['preview_sha256']).'</code></p>';
            if(isset($e['image_review']))echo '<p>Decorative preview approved (not signature); SHA-256: <code>'.esc_html($e['image_review']['preview_sha256']).'</code></p>';
            foreach(($e['field_values']??[])+($e['system_values']??[])as $fieldId=>$value){$f=$scalarById[$fieldId]??null;if(!$f)continue;echo '<p>'.esc_html($f['name'].': '.(is_bool($value)?($value?'Yes':'No'):$value).(in_array($f['type'],['system-date','system-time','signing-date','signing-time'],true)?' UTC':'')).'</p>';}
        }
        if($r['state']==='executed'){
            echo '<p>Signed test copy SHA-256: <code>'.esc_html($r['copy']['sha256']).'</code></p>';self::download_form($id,'signed','Download flattened signed test PDF');self::download_form($id,'audit','Download signed test evidence JSON');self::download_form($id,'receipt','Download exact-byte integrity receipt (test)');
            foreach(['client'=>1,'agency'=>2]as $role=>$i)if(isset($r['events'][$i]['attachment_review'])){
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" data-ss-text-download><input type="hidden" name="action" value="ss_pdf_text_download"><input type="hidden" name="execution" value="'.esc_attr((string)$id).'"><input type="hidden" name="role" value="'.esc_attr($role).'">';
                wp_nonce_field('ss_pdf_text_download_'.$id);echo '<button>Download '.esc_html($role).' immutable plain-text attachment</button></form>';
            }
        }elseif($s['expires']>=time()&&((!$admin&&$r['state']==='issued')||($admin&&$r['state']==='client_signed'))){
            $role=$admin?'agency':'client';
            $imageField=$s['fields']['images'][$role]??null;$staged=null;
            if($imageField){
                $staged=self::staged_image_descriptor($id,$role);
                echo '<section data-ss-decorative-review><h4>Decorative image / stamp (not a signature)</h4><p>Upload only fictional authorized decorative artwork. It will be flattened with an explicit not-signature label; no authority or authenticity is established. Max 256 KiB PNG/JPEG, 16–512 pixels each axis, 16 KiB normalized image. PNG retains alpha with bounded downscale if needed; JPEG remains opaque. Preview expires after 15 minutes.</p>';
                echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'" data-ss-image-stage><input type="hidden" name="action" value="ss_pdf_image_stage"><input type="hidden" name="execution" value="'.esc_attr((string)$id).'"><input type="hidden" name="role" value="'.esc_attr($role).'"><input type="hidden" name="snapshot_sha256" value="'.esc_attr($r['snapshot_sha256']).'"><input type="hidden" name="field_id" value="'.esc_attr($imageField['field_id']).'">';
                wp_nonce_field('ss_pdf_image_'.$id);
                echo '<label>'.esc_html($imageField['name']).' <input type="file" name="image" accept="image/png,image/jpeg" required></label><button>Stage decorative preview</button></form>';
                if($staged){
                    echo '<p>'.($staged['expires']<time()?'Expired: discard or replace before signing. ':'Preview valid until '.esc_html(gmdate('Y-m-d H:i:s',$staged['expires'])).' UTC. ').'Preview SHA-256: <code>'.esc_html($staged['preview_sha256']).'</code></p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'" data-ss-image-preview><input type="hidden" name="action" value="ss_pdf_image_preview"><input type="hidden" name="execution" value="'.esc_attr((string)$id).'"><input type="hidden" name="role" value="'.esc_attr($role).'"><input type="hidden" name="review_sha256" value="'.esc_attr($staged['review_sha256']).'"><input type="hidden" name="preview_sha256" value="'.esc_attr($staged['preview_sha256']).'">';
                    wp_nonce_field('ss_pdf_image_preview_'.$id);echo '<button>Download exact labelled decorative preview</button></form>';
                    wp_enqueue_script('ss-contract-image-preview',plugins_url('assets/image-preview.js',dirname(__DIR__).'/sparksprint-contracts.php'),[],'0.2.21',true);
                    wp_enqueue_style('ss-contract-image-preview',plugins_url('assets/image-preview.css',dirname(__DIR__).'/sparksprint-contracts.php'),[],'0.2.18');
                    echo '<button type="button" data-ss-image-viewer-load>View exact preview on transparency checkerboard</button><p role="status" data-ss-image-viewer-status></p><div data-ss-image-viewer hidden><canvas data-ss-image-viewer-canvas aria-label="Exact labelled decorative preview on checkerboard"></canvas></div>';
                    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" data-ss-image-discard><input type="hidden" name="action" value="ss_pdf_image_stage"><input type="hidden" name="operation" value="discard"><input type="hidden" name="execution" value="'.esc_attr((string)$id).'"><input type="hidden" name="role" value="'.esc_attr($role).'"><input type="hidden" name="snapshot_sha256" value="'.esc_attr($r['snapshot_sha256']).'">';
                    wp_nonce_field('ss_pdf_image_'.$id);echo '<button>Discard staged preview</button></form>';
                }elseif($imageField['required'])echo '<p>Required decorative preview must be staged and downloaded before signing.</p>';
                echo '</section>';
            }
            $attachmentField=$s['fields']['attachments'][$role]??null;$textStage=null;
            if($attachmentField){
                $textStage=self::staged_attachment_descriptor($id,$role);
                echo '<section data-ss-text-review><h4>Disposable plain-text attachment only</h4><p>Enter up to 4096 bytes of fictional printable ASCII text. LF line endings are normalized; markup/control bytes and arbitrary files/URLs are unsupported. Content is separately retained as plain text, never embedded in the PDF.</p>';
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" data-ss-text-stage><input type="hidden" name="action" value="ss_pdf_text_stage"><input type="hidden" name="execution" value="'.esc_attr((string)$id).'"><input type="hidden" name="role" value="'.esc_attr($role).'"><input type="hidden" name="snapshot_sha256" value="'.esc_attr($r['snapshot_sha256']).'"><input type="hidden" name="field_id" value="'.esc_attr($attachmentField['field_id']).'">';
                wp_nonce_field('ss_pdf_text_'.$id);echo '<label>'.esc_html($attachmentField['name']).' <textarea name="attachment_text" maxlength="4096" rows="6" required></textarea></label><button>Stage plain-text preview</button></form>';
                if($textStage){
                    echo '<p>'.($textStage['expires']<time()?'Expired: discard or replace before signing. ':'Preview valid until '.esc_html(gmdate('Y-m-d H:i:s',$textStage['expires'])).' UTC. ').'Text SHA-256: <code>'.esc_html($textStage['preview_sha256']).'</code></p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'" data-ss-text-preview><input type="hidden" name="action" value="ss_pdf_text_preview"><input type="hidden" name="execution" value="'.esc_attr((string)$id).'"><input type="hidden" name="role" value="'.esc_attr($role).'"><input type="hidden" name="review_sha256" value="'.esc_attr($textStage['review_sha256']).'"><input type="hidden" name="preview_sha256" value="'.esc_attr($textStage['preview_sha256']).'">';
                    wp_nonce_field('ss_pdf_text_preview_'.$id);echo '<button>Download exact plain-text preview</button></form>';
                    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" data-ss-text-discard><input type="hidden" name="action" value="ss_pdf_text_stage"><input type="hidden" name="operation" value="discard"><input type="hidden" name="execution" value="'.esc_attr((string)$id).'"><input type="hidden" name="role" value="'.esc_attr($role).'"><input type="hidden" name="snapshot_sha256" value="'.esc_attr($r['snapshot_sha256']).'">';
                    wp_nonce_field('ss_pdf_text_'.$id);echo '<button>Discard staged text</button></form>';
                }elseif($attachmentField['required'])echo '<p>Required plain-text preview must be staged and downloaded before signing.</p>';
                echo '</section>';
            }
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_pdf_sign_advance"><input type="hidden" name="execution" value="'.esc_attr((string)$id).'"><input type="hidden" name="role" value="'.esc_attr($role).'"><input type="hidden" name="snapshot_sha256" value="'.esc_attr($r['snapshot_sha256']).'">';
            wp_nonce_field('ss_pdf_sign_'.$id);
            if($staged){
                echo '<input type="hidden" name="image_review_sha256" value="'.esc_attr($staged['review_sha256']).'"><input type="hidden" name="image_preview_sha256" value="'.esc_attr($staged['preview_sha256']).'"><label><input type="checkbox" name="image_approved" value="1" required> I opened or downloaded and reviewed this exact labelled decorative preview, and explicitly approve its placement. It is not a signature or authority stamp.</label>';
            }
            if($textStage){
                echo '<input type="hidden" name="attachment_review_sha256" value="'.esc_attr($textStage['review_sha256']).'"><input type="hidden" name="attachment_preview_sha256" value="'.esc_attr($textStage['preview_sha256']).'"><label><input type="checkbox" name="attachment_approved" value="1" required> I downloaded and reviewed this exact plain-text attachment, and approve its separate immutable retention, sharing with both authorized signers and fingerprint in the PDF.</label>';
            }
            foreach($s['fields']['scalars']??[]as $field)if($field['role']===$role)self::scalar_control($field);
            echo '<label>Full typed test name (ASCII, must fit field) <input type="text" name="name" maxlength="80" required></label>';
            if(isset($s['fields']['placements'])){
                $group=$s['fields']['placements'][$role];$initials=array_filter($group,static fn($f)=>$f['type']==='initials');$requiredInitials=array_filter($initials,static fn($f)=>$f['required']);
                if($initials)echo '<label>Type your own initials once (ASCII, also required for adopted drawn initials) <input type="text" name="initials_once" maxlength="20"'.($requiredInitials?' required':'').'></label>';
                wp_enqueue_script('ss-contract-placement-review',plugins_url('assets/placement-review.js',dirname(__DIR__).'/sparksprint-contracts.php'),[],'0.2.21',true);
                wp_enqueue_style('ss-contract-placement-review',plugins_url('assets/placement-review.css',dirname(__DIR__).'/sparksprint-contracts.php'),[],'0.2.21');
                echo '<fieldset data-ss-placement-group><legend>Explicitly confirm your assigned name, signature and initials placements</legend><p>Review the exact frozen PDF in the locked viewer or separately download it and use the placement checklist. Select only the positions you intend to place your own typed mark. No placement is preselected or reused from another record.</p>';
                foreach($s['fields']['script_types'][$role]??[]as $kind=>$allowed)if($allowed===true){
                    echo '<section class="ss-script-pad" data-ss-script-kind="'.esc_attr($kind).'"><h4>'.esc_html('Type your '.$kind).' (Allura)</h4><p>Fictional test appearance only. Type your own identity first, adopt this appearance explicitly, then confirm each assigned field. No real signature or external font.</p><div class="ss-script-sample" data-ss-script-sample></div><input type="hidden" name="script_'.esc_attr($kind).'" data-ss-script-value><button type="button" data-ss-script-adopt>Adopt Allura script</button><button type="button" data-ss-script-reset>Use plain typed mark</button><p role="status" data-ss-script-status>Plain typed mark selected by default.</p></section>';
                }
                foreach($s['fields']['drawn_types'][$role]??[]as $kind=>$allowed)if($allowed===true){
                    echo '<section class="ss-draw-pad" data-ss-draw-kind="'.esc_attr($kind).'"><h4>'.esc_html('Draw your own '.$kind).'</h4><p>Draw once with your finger, mouse or stylus for this disposable test only. No real signature, upload or reuse. Adopt, then select each assigned placement explicitly. Reset to use typed marks instead.</p><canvas width="500" height="160" data-ss-draw-canvas aria-label="'.esc_attr('Draw fictional '.$kind).'"></canvas><input type="hidden" name="drawing_'.esc_attr($kind).'" data-ss-draw-value><button type="button" data-ss-draw-adopt>Adopt drawn mark</button><button type="button" data-ss-draw-reset>Clear / use typed mark</button><p role="status" data-ss-draw-status>Typed mark selected by default.</p></section>';
                }
                echo '<section class="ss-sign-viewer" data-ss-viewer data-sha256="'.esc_attr($s['canonical_sha256']).'" data-geometry="'.esc_attr(wp_json_encode($s['geometry'])).'"><button type="button" data-ss-viewer-load>Open exact locked PDF viewer</button><p role="status" data-ss-viewer-status>Viewer closed. Exact PDF download and checklist are available.</p><div data-ss-viewer-document hidden><div class="ss-sign-viewer-toolbar"><button type="button" data-ss-viewer-prev disabled>Previous PDF page</button><span data-ss-viewer-page>Page 0 of 0</span><button type="button" data-ss-viewer-next disabled>Next PDF page</button></div><div class="ss-sign-viewer-sheet"><canvas data-ss-viewer-canvas aria-label="Locked raster PDF page"></canvas><div class="ss-sign-viewer-overlay" data-ss-viewer-overlay></div></div></div></section>';
                echo '<button type="button" data-ss-next-placement>Next required placement</button><p role="status" data-ss-placement-status></p>';
                foreach($group as $f){
                    $caption=$f['name'].' · '.$f['type'].' · '.($f['required']?'required':'optional').' · page '.$f['rect']['page'].'; x '.$f['rect']['x'].', y '.$f['rect']['y'].', width '.$f['rect']['width'].', height '.$f['rect']['height'].' pixels';
                    echo '<label><input type="checkbox" name="placement_ids[]" value="'.esc_attr($f['field_id']).'" data-ss-mark-type="'.esc_attr($f['type']).'" data-ss-mark-name="'.esc_attr($f['name']).'" data-ss-mark-page="'.esc_attr((string)$f['rect']['page']).'" data-ss-mark-x="'.esc_attr((string)$f['rect']['x']).'" data-ss-mark-y="'.esc_attr((string)$f['rect']['y']).'" data-ss-mark-width="'.esc_attr((string)$f['rect']['width']).'" data-ss-mark-height="'.esc_attr((string)$f['rect']['height']).'"'.($f['required']?' required':'').'> '.esc_html($caption).'</label>';
                }echo '</fieldset>';
            }
            echo '<label><input type="checkbox" name="review" value="1" required> I opened and reviewed the exact frozen canonical test PDF and signature placement voluntarily.</label><label><input type="checkbox" name="econsent" value="1" required> I consent to this disposable electronic signing test.</label><label><input type="checkbox" name="authority" value="1" required> I attest authority for this fictional test role.</label><button>'.($admin?'Countersign disposable PDF test':'Sign disposable PDF test').'</button></form>';
        }
        echo '</article>';
    }
    public static function admin(): void {
        if(!self::ready()||!current_user_can('manage_options'))return;
        echo '<section><h2>Disposable PDF signing tests</h2>';
        foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>20,'fields'=>'ids','orderby'=>'ID','order'=>'DESC','update_post_meta_cache'=>false])as $id){self::show((int)$id);wp_cache_delete((int)$id,'post_meta');}
        echo '</section>';
    }
    public static function portal(string $role): void {
        if(!self::ready()||$role!=='customer'||!is_user_logged_in())return;
        echo '<section class="ss-portal__card"><h2>My disposable PDF signing tests</h2>';
        foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>50,'fields'=>'ids','meta_key'=>self::CUSTOMER,'meta_value'=>(string)get_current_user_id(),'orderby'=>'ID','order'=>'DESC','update_post_meta_cache'=>false])as $id){self::show((int)$id);wp_cache_delete((int)$id,'post_meta');}
        echo '</section>';
    }
}
PdfSigner::boot();
