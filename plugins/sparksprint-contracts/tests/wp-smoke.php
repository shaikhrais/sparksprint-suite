<?php
if(PHP_SAPI!=='cli'||!defined('SPARKSPRINT_SYNTHETIC_CI')||!SPARKSPRINT_SYNTHETIC_CI||wp_get_environment_type()!=='local')throw new RuntimeException('Disposable CI only.');
(function(){
  $assert=static function($ok,$label){if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS: $label\n";};
  $admin=get_current_user_id();
  \SparkSprint\Contracts\Plugin::register();
  $type=get_post_type_object('ss_contract_record');
  $assert($type&&!$type->public&&!$type->show_in_rest&&$type->cap->read_post==='manage_options','Private contract record');
  $invoke=static function(array $f,bool $nonce=true){
    $saved=[$_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']??'GET'];$result=null;
    $redirect=static function($location)use(&$result){$result='redirect';throw new UnexpectedValueException('terminal');};
    $die=static function()use(&$result){return static function()use(&$result){$result='die';throw new UnexpectedValueException('terminal');};};
    add_filter('wp_redirect',$redirect,PHP_INT_MAX);add_filter('wp_die_handler',$die,PHP_INT_MAX);
    $_SERVER['REQUEST_METHOD']='POST';$_POST=wp_slash($f+['_wpnonce'=>$nonce?wp_create_nonce('ss_contract_'.($f['contract']??'0')):'invalid']);$_REQUEST=$_POST;
    try{do_action('admin_post_ss_contract_action');}catch(UnexpectedValueException $e){if($e->getMessage()!=='terminal')throw $e;}
    finally{remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);[$_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']]=$saved;}
    return $result;
  };
  $suffix=substr(str_replace('-','',wp_generate_uuid4()),0,12);
  $users=[];$posts=[];
  require_once ABSPATH.'wp-admin/includes/user.php';
  try{
    foreach(['one','two'] as $x){
      $u=wp_insert_user(['user_login'=>'contract-'.$x.'-'.$suffix,'user_pass'=>wp_generate_password(),'user_email'=>'contract-'.$x.'-'.$suffix.'@example.invalid','role'=>'sparksprint_customer']);
      $assert(!is_wp_error($u)&&$u,'Synthetic mapped customer created');$users[]=(int)$u;
      $p=wp_insert_post(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Fixture '.$x],true);
      $assert(!is_wp_error($p)&&$p,'Synthetic business created');$posts[]=(int)$p;
      add_post_meta($p,SparkSprint_Customers::USER_META,(string)$u,true);
      add_post_meta($p,SparkSprint_Customers::STATUS_META,'active',true);
    }
    $f=['operation'=>'create','contract'=>'0','business'=>(string)$posts[0],'template'=>'website-agreement','title'=>'Synthetic exact agreement','body'=>'Fictional completed B2B scope, no real obligation.'];
    $assert($invoke($f,false)==='die','Invalid nonce denied');
    $assert($invoke($f)==='redirect','Draft saved through actual owner action');
    $ids=get_posts(['post_type'=>'ss_contract_record','post_status'=>'private','numberposts'=>1,'fields'=>'ids','orderby'=>'ID','order'=>'DESC']);$id=(int)$ids[0];$posts[]=$id;
    $r=get_post_meta($id,'_ss_contract_record',true);$d=$r['digest'];$document=$r['document'];
    $assert($r['state']==='draft'&&count($document['legal_references'])===9,'Immutable legal reference snapshot');
    $base=['contract'=>(string)$id,'digest'=>$d];
    $assert($invoke($base+['operation'=>'issue','days'=>'14','confirm'=>'1'])==='redirect','Owner issues exact document');
    $sign=$base+['operation'=>'sign','name'=>'Fictional Client','confirm'=>'1','authority'=>'1','econsent'=>'1'];
    wp_set_current_user($users[1]);$assert($invoke($sign)==='die','Other customer cannot sign');
    wp_set_current_user($users[0]);$assert($invoke(array_replace($sign,['digest'=>str_repeat('0',64)]))==='die','Mismatch denied');
    $assert($invoke($sign)==='redirect','Mapped customer personally signs');
    $assert($invoke($sign)==='die','Duplicate signature rejected');
    wp_set_current_user($admin);$assert($invoke($base+['operation'=>'counter','name'=>'Fictional Owner','confirm'=>'1','authority'=>'1','econsent'=>'1'])==='redirect','Owner separately countersigns');
    $r=get_post_meta($id,'_ss_contract_record',true);
    $assert($r['state']==='executed'&&$r['document']===$document&&$r['digest']===$d&&count($r['events'])===4,'Original text and two signatures retained');
    $assert($invoke($base+['operation'=>'revoke'])==='die','Executed agreement cannot be revoked as unsigned');
    $assert(\SparkSprint\Contracts\Plugin::sales_agreement($id,$posts[0])===['state'=>'executed','kind'=>'agreement','digest'=>$d],'Sales gets exact executed agreement state');
    $ownerCopy=\SparkSprint\Contracts\Plugin::execution_copy($id);
    $assert($ownerCopy&&$ownerCopy['document_sha256']===$d&&str_contains($ownerCopy['text'],$document['body']),'Owner can download retained exact executed text evidence');
    wp_set_current_user($users[0]);$assert(\SparkSprint\Contracts\Plugin::execution_copy($id)===$ownerCopy,'Exact mapped client sees same deterministic copy');
    wp_set_current_user($users[1]);$assert(\SparkSprint\Contracts\Plugin::execution_copy($id)===null,'Unrelated client cannot obtain execution copy');wp_set_current_user($admin);

    $assert(\SparkSprint\Contracts\Plugin::sales_agreement($id,$posts[1])===null,'Sales cannot associate agreement to unrelated business');
    wp_set_current_user($users[0]);$assert(\SparkSprint\Contracts\Plugin::sales_agreement($id,$posts[0])===null,'Customer cannot access owner-only sales agreement summary');wp_set_current_user($admin);
    // PDF drafts are private, encrypted, and deliberately not executable agreements.
    if(!defined('SPARKSPRINT_CONTRACT_STORAGE_KEY'))define('SPARKSPRINT_CONTRACT_STORAGE_KEY',base64_encode(random_bytes(32)));
    \SparkSprint\Contracts\PdfDrafts::register();
    $pdfType=get_post_type_object('ss_contract_pdf');
    $assert($pdfType&&!$pdfType->public&&!$pdfType->show_in_rest&&$pdfType->cap->read_post==='manage_options','Private PDF record');
    $pdf="%PDF-1.4\n".str_repeat('FICTIONAL marker ',10000)."\n%%EOF\n";
    $sha=hash('sha256',$pdf);$layout=['version'=>1,'pdfSha256'=>$sha,'pages'=>1,'fields'=>[['id'=>'fixture','type'=>'signature','role'=>'client','name'=>'Fictional Signature','page'=>1,'required'=>true,'x'=>.1,'y'=>.2,'width'=>.3,'height'=>.05]]];
    $draft=\SparkSprint\Contracts\PdfDrafts::save($posts[0],0,$pdf,wp_json_encode($layout));
    $assert($draft!==null,'Encrypted mapped private PDF draft saved');$posts[]=$draft;
    $assert(\SparkSprint\Contracts\Plugin::sales_agreement($draft,$posts[0])===null,'PDF draft never appears as sales agreement');
    $loaded=\SparkSprint\Contracts\PdfDrafts::load($draft);
    $assert($loaded&&$loaded['source']===$pdf&&$loaded['manifest']['source_sha256']===$sha&&$loaded['layout']['fields'][0]['name']==='Fictional Signature','Exact PDF bytes and normalized layout reopen');
    $cipher=get_post_meta($draft,'_ss_pdf_chunk_0',true);
    $assert(is_string($cipher)&&!str_contains($cipher,'FICTIONAL marker')&&!str_contains($cipher,base64_encode(substr($pdf,0,25))),'Stored source chunk is ciphertext');
    $rev=\SparkSprint\Contracts\PdfDrafts::save($posts[0],$draft,$pdf,wp_json_encode($layout));
    $assert($rev&&$rev!==$draft,'New revision preserves previous record');$posts[]=$rev;
    $assert(\SparkSprint\Contracts\PdfDrafts::manifest($rev)['parent']===$draft&&\SparkSprint\Contracts\PdfDrafts::manifest($draft)['parent']===0,'Immutable revision ancestry');
    $assert(\SparkSprint\Contracts\PdfDrafts::save($posts[1],$draft,$pdf,wp_json_encode($layout))===null,'Cannot attach previous revision to another business');
    wp_set_current_user($users[0]);$assert(\SparkSprint\Contracts\PdfDrafts::load($draft)===null,'Mapped customer cannot read owner-only PDF draft');
    $assert(\SparkSprint\Contracts\PdfDrafts::save($posts[0],0,$pdf,wp_json_encode($layout))===null,'Customer cannot save owner-only PDF draft');
    wp_set_current_user($users[1]);$assert(\SparkSprint\Contracts\PdfDrafts::load($draft)===null,'Unrelated customer cannot read PDF draft');
    wp_set_current_user($admin);
    $otherCipher=get_post_meta($rev,'_ss_pdf_chunk_0',true);
    $assert($otherCipher!==$cipher,'Authenticated encryption uses independent nonces');
    update_post_meta($draft,'_ss_pdf_chunk_0',$otherCipher);
    $assert(\SparkSprint\Contracts\PdfDrafts::load($draft)===null,'Cross-record ciphertext substitution fails authentication');
    update_post_meta($draft,'_ss_pdf_chunk_0',$cipher);
    $assert(\SparkSprint\Contracts\PdfDrafts::load($draft)['source']===$pdf,'Original ciphertext restores exact record');
    $layout['fields'][]=['id'=>'owner-prefill','type'=>'text','role'=>'prefill','name'=>'Fictional reference','page'=>1,'required'=>true,'x'=>.1,'y'=>.4,'width'=>.3,'height'=>.05];
    $prefillBase=\SparkSprint\Contracts\PdfDrafts::save($posts[0],$rev,$pdf,wp_json_encode($layout));$assert($prefillBase>0,'Design revision with owner prefill assignment');$posts[]=$prefillBase;
    $assert(\SparkSprint\Contracts\PdfDrafts::save_prefill($prefillBase,[])===null,'Required prefill cannot be omitted');
    $assert(\SparkSprint\Contracts\PdfDrafts::save_prefill($prefillBase,['owner-prefill'=>'Valid','fixture'=>'Not my signature'])===null,'Owner prefill cannot write client signature fields');
    $prefill=\SparkSprint\Contracts\PdfDrafts::save_prefill($prefillBase,['owner-prefill'=>'  Fictional customer reference  ']);
    $assert($prefill>0&&$prefill!==$prefillBase,'Validated values create new immutable revision');$posts[]=$prefill;
    $baseRecord=\SparkSprint\Contracts\PdfDrafts::load($prefillBase);$preRecord=\SparkSprint\Contracts\PdfDrafts::load($prefill);
    $assert($baseRecord['prefill']===null&&$preRecord['prefill']===['owner-prefill'=>'Fictional customer reference'],'Stored prefill normalized; prior design remains unchanged');
    $assert($preRecord['manifest']['parent']===$prefillBase&&$preRecord['manifest']['source_sha256']===$baseRecord['manifest']['source_sha256']&&$preRecord['manifest']['layout_sha256']===$baseRecord['manifest']['layout_sha256'],'Prefill is bound to exact stored source and layout');
    $cipher=get_post_meta($prefill,'_ss_pdf_prefill',true);$assert(is_string($cipher)&&!str_contains($cipher,'Fictional customer reference'),'Prefill stored encrypted, not plaintext');
    wp_set_current_user($users[0]);$assert(\SparkSprint\Contracts\PdfDrafts::save_prefill($prefill,['owner-prefill'=>'Changed'])===null&&\SparkSprint\Contracts\PdfDrafts::load($prefill)===null,'Customer cannot prefill or access owner draft');wp_set_current_user($admin);
    $redesign=\SparkSprint\Contracts\PdfDrafts::save($posts[0],$prefill,$pdf,wp_json_encode($layout));$posts[]=$redesign;
    $assert($redesign>0&&\SparkSprint\Contracts\PdfDrafts::load($redesign)['prefill']===null,'Ordinary design revision clears stale prefill');
    $im=imagecreatetruecolor(101,150);imagefill($im,0,0,imagecolorallocate($im,100,120,140));ob_start();imagejpeg($im,null,90);$jpeg=ob_get_clean();unset($im);
    $derived=\SparkSprint\Contracts\PdfDrafts::normalize_record($prefill,[$jpeg]);$assert($derived>0,'Owner creates private review-required raster derivative from existing source');$posts[]=$derived;
    $canon=\SparkSprint\Contracts\PdfDrafts::load($derived);$original=\SparkSprint\Contracts\PdfDrafts::load($prefill);
    $assert($canon&&$canon['manifest']['variant']==='raster_derivative'&&$canon['manifest']['normalization']['state']==='review_required'&&$canon['manifest']['normalization']['origin_record']===$prefill&&$canon['manifest']['normalization']['origin_source_sha256']===$original['manifest']['source_sha256'],'Immutable derivative provenance points to exact source');
    $assert($canon['manifest']['source_sha256']!==$original['manifest']['source_sha256']&&$canon['layout']['pdfSha256']===$canon['manifest']['source_sha256']&&$canon['layout']['fields']===$original['layout']['fields']&&$canon['prefill']===null&&$original['source']===$pdf,'New canonical hash and placement layout; original and prefill remain separate');
    $assert(\SparkSprint\Contracts\PdfDrafts::normalize_record($prefill,[$jpeg,$jpeg])===null,'Rendered page count must equal saved layout declaration');
    $derived2=\SparkSprint\Contracts\PdfDrafts::normalize_record($prefill,[$jpeg]);$assert($derived2>0,'Repeated synthetic normalization');$posts[]=$derived2;
    $assert(\SparkSprint\Contracts\PdfDrafts::load($derived2)['source']===$canon['source'],'Repeated exact raster input produces same bytes');
    $assert(\SparkSprint\Contracts\PdfDrafts::save($posts[0],$derived,$pdf,wp_json_encode($layout))===null&&\SparkSprint\Contracts\PdfDrafts::save_prefill($derived,['owner-prefill'=>'Changed'])===null&&\SparkSprint\Contracts\PdfDrafts::normalize_record($derived,[$jpeg])===null,'Canonical derivative is read-only and cannot silently become a new design or prefill');
    $assert(\SparkSprint\Contracts\Plugin::sales_agreement($derived,$posts[0])===null,'Canonical raster is not an executed sales agreement');
    wp_set_current_user($users[0]);$assert(\SparkSprint\Contracts\PdfDrafts::load($derived)===null&&\SparkSprint\Contracts\PdfDrafts::normalize_record($prefill,[$jpeg])===null,'Mapped customer cannot access or create owner-only derivative');
    wp_set_current_user($admin);
    \SparkSprint\Contracts\PdfSigner::register();
    $assert(\SparkSprint\Contracts\PdfSigner::ready(),'Disposable loopback test signing gate enabled in CI only');
    $productionHost=static fn($url)=>'https://example.invalid/';
    add_filter('home_url',$productionHost,PHP_INT_MAX);
    $assert(!\SparkSprint\Contracts\PdfSigner::ready(),'Non-loopback host closes test signing even with fixture flag');
    remove_filter('home_url',$productionHost,PHP_INT_MAX);

    $assert(\SparkSprint\Contracts\PdfSigner::create($derived,$canon['manifest']['source_sha256'],$canon['manifest']['layout_sha256'],true)===null,'Unsupported prefill layout cannot issue signing test');
    $assert(\SparkSprint\Contracts\PdfSigner::issue_metadata($derived,$canon)['eligible']===false,'Server eligibility metadata rejects unsupported layout');
    $sigLayout=['version'=>1,'pdfSha256'=>$sha,'pages'=>1,'fields'=>[
        ['id'=>'client-sign','type'=>'signature','name'=>'Client signature','role'=>'client','page'=>1,'required'=>true,'x'=>.1,'y'=>.7,'width'=>.8,'height'=>.08],
        ['id'=>'agency-sign','type'=>'signature','name'=>'Agency signature','role'=>'agency','page'=>1,'required'=>true,'x'=>.1,'y'=>.82,'width'=>.8,'height'=>.08]
    ]];
    $sigSource=\SparkSprint\Contracts\PdfDrafts::save($posts[0],0,$pdf,wp_json_encode($sigLayout));$assert($sigSource>0,'Separate eligible source draft');$posts[]=$sigSource;
    $im=imagecreatetruecolor(1000,1400);imagefill($im,0,0,imagecolorallocate($im,255,255,255));ob_start();imagejpeg($im,null,90);$sigJpeg=ob_get_clean();unset($im);
    $sigDerived=\SparkSprint\Contracts\PdfDrafts::normalize_record($sigSource,[$sigJpeg]);$assert($sigDerived>0,'Separate eligible canonical derivative');$posts[]=$sigDerived;
    $sd=\SparkSprint\Contracts\PdfDrafts::load($sigDerived);$sh=$sd['manifest']['source_sha256'];$lh=$sd['manifest']['layout_sha256'];
    $eligible=\SparkSprint\Contracts\PdfSigner::issue_metadata($sigDerived,$sd);$assert($eligible['eligible']===true&&$eligible['derivative_id']===$sigDerived&&$eligible['canonical_sha256']===$sh&&$eligible['layout_sha256']===$lh,'Server eligibility binds exact supported canonical record');
    $assert(\SparkSprint\Contracts\PdfSigner::create($sigDerived,$sh,$lh,false)===null,'Owner exact review attestation required');
    $assert(\SparkSprint\Contracts\PdfSigner::create($sigDerived,str_repeat('0',64),$lh,true)===null,'Owner exact PDF hash required');
    $execution=\SparkSprint\Contracts\PdfSigner::create($sigDerived,$sh,$lh,true);$assert($execution>0,'Owner issues disposable mapped exact canonical test');$posts[]=$execution;
    $desc=\SparkSprint\Contracts\PdfSigner::access_descriptor($execution);$snapHash=$desc['snapshot_sha256'];
    $assert(\SparkSprint\Contracts\PdfSigner::advance($execution,'agency',$snapHash,'Fictional Agency',true,true,true)===false,'Cannot countersign before client');
    wp_set_current_user($users[1]);$assert(\SparkSprint\Contracts\PdfSigner::access_descriptor($execution)===null&&\SparkSprint\Contracts\PdfDrafts::execution_document($execution)===null,'Unrelated account cannot access frozen source');
    wp_set_current_user($users[0]);$assert(\SparkSprint\Contracts\PdfDrafts::load($sigDerived)===null&&\SparkSprint\Contracts\PdfDrafts::execution_document($execution)['source']===$sd['source'],'Client accesses only authorized frozen execution, not owner drafts');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($execution,'client',$snapHash,'Fictional Client',true,false,true)===false,'Client consent required');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($execution,'client',str_repeat('0',64),'Fictional Client',true,true,true)===false,'Wrong snapshot SHA rejected');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($execution,'client',$snapHash,'Fictional Client',true,true,true)===true,'Mapped client personally signs disposable test');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($execution,'client',$snapHash,'Fictional Client',true,true,true)===false,'Duplicate client signature rejected');
    wp_set_current_user($admin);$assert(\SparkSprint\Contracts\PdfSigner::advance($execution,'agency',$snapHash,'Fictional Agency',true,true,true)===true,'Owner separately countersigns and creates immutable flattened test copy');
    $signed=\SparkSprint\Contracts\PdfSigner::signed_copy($execution);$assert($signed&&$signed['sha256']===hash('sha256',$signed['pdf'])&&$signed['sha256']!==$sh,'Exact signed output hash differs from frozen canonical');
    $audit=json_decode($signed['json'],true);$assert($audit['evidence']['snapshot']['canonical_sha256']===$sh&&$audit['evidence']['snapshot_sha256']===$snapHash&&count($audit['evidence']['events'])===3,'Signed evidence binds exact snapshot and both actor events');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($execution,'agency',$snapHash,'Changed',true,true,true)===false,'Executed test cannot be overwritten');
    wp_set_current_user($users[0]);$assert(\SparkSprint\Contracts\PdfSigner::signed_copy($execution)===$signed,'Mapped client gets exact same signed copy');
    wp_set_current_user($users[1]);$assert(\SparkSprint\Contracts\PdfSigner::signed_copy($execution)===null,'Other account cannot download signed test');
    wp_set_current_user($admin);
    // Additional scalar execution fixture; original two-signature record remains independent.
    $scalarLayout=$sigLayout;
    $scalarLayout['fields'][]=['id'=>'client-check','type'=>'checkbox','name'=>'Client decision','role'=>'client','page'=>1,'required'=>true,'x'=>.1,'y'=>.1,'width'=>.7,'height'=>.07];
    $scalarLayout['fields'][]=['id'=>'agency-currency','type'=>'currency','name'=>'Agency amount','role'=>'agency','page'=>1,'required'=>true,'x'=>.1,'y'=>.2,'width'=>.7,'height'=>.07];
    $scalarLayout['fields'][]=['id'=>'system-date','type'=>'system-date','name'=>'Executed UTC date','role'=>'system','page'=>1,'required'=>true,'x'=>.1,'y'=>.3,'width'=>.7,'height'=>.07];
    $scalarLayout['fields'][]=['id'=>'system-time','type'=>'system-time','name'=>'Executed UTC time','role'=>'system','page'=>1,'required'=>true,'x'=>.1,'y'=>.4,'width'=>.7,'height'=>.07];
    $scalarSource=\SparkSprint\Contracts\PdfDrafts::save($posts[0],0,$pdf,wp_json_encode($scalarLayout));$assert($scalarSource>0,'Scalar source draft');$posts[]=$scalarSource;
    $scalarDerived=\SparkSprint\Contracts\PdfDrafts::normalize_record($scalarSource,[$sigJpeg]);$assert($scalarDerived>0,'Scalar canonical derivative');$posts[]=$scalarDerived;
    $sc=\SparkSprint\Contracts\PdfDrafts::load($scalarDerived);$assert(\SparkSprint\Contracts\PdfSigner::issue_metadata($scalarDerived,$sc)['eligible']===true,'Supported role-scoped scalar layout eligible');
    $scalarExecution=\SparkSprint\Contracts\PdfSigner::create($scalarDerived,$sc['manifest']['source_sha256'],$sc['manifest']['layout_sha256'],true);$assert($scalarExecution>0,'Owner issues distinct scalar test');$posts[]=$scalarExecution;
    $scalarHash=\SparkSprint\Contracts\PdfSigner::access_descriptor($scalarExecution)['snapshot_sha256'];
    wp_set_current_user($users[0]);
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($scalarExecution,'client',$scalarHash,'Fictional Client',true,true,true,[]),'Required client scalar missing');
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($scalarExecution,'client',$scalarHash,'Fictional Client',true,true,true,['client-check'=>false,'agency-currency'=>'12.00']),'Client cannot submit agency scalar');
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($scalarExecution,'client',$scalarHash,'Fictional Client',true,true,true,['client-check'=>false,'system-date'=>'2000-01-01']),'Client cannot submit system date');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($scalarExecution,'client',$scalarHash,'Fictional Client',true,true,true,['client-check'=>false]),'Explicit false client choice retained');
    wp_set_current_user($admin);
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($scalarExecution,'agency',$scalarHash,'Fictional Agency',true,true,true,['agency-currency'=>'12.345']),'Invalid currency rejected');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($scalarExecution,'agency',$scalarHash,'Fictional Agency',true,true,true,['agency-currency'=>'12.50']),'Agency scalar and signature accepted separately');
    $scalarCopy=\SparkSprint\Contracts\PdfSigner::signed_copy($scalarExecution);$sa=json_decode($scalarCopy['json'],true)['evidence'];$event=$sa['events'][2];
    $assert($sa['events'][1]['field_values']===['client-check'=>false]&&$event['field_values']===['agency-currency'=>'12.50'],'Exact Boolean and decimal retained in immutable evidence');
    $assert($event['system_values']===['system-date'=>substr($event['timestamp_utc'],0,10),'system-time'=>substr($event['timestamp_utc'],11,8)],'System values exactly derived from final UTC event');
    wp_set_current_user($users[0]);$assert(\SparkSprint\Contracts\PdfSigner::signed_copy($scalarExecution)===$scalarCopy,'Mapped client gets exact scalar signed copy');wp_set_current_user($admin);





    // Actual allocated reference bound to immutable snapshot and scoped evidence.
    $refLayout=$sigLayout;$refLayout['fields'][]=['id'=>'record-ref','type'=>'reference','name'=>'Signing test record reference','role'=>'system','page'=>1,'required'=>true,'x'=>.1,'y'=>.1,'width'=>.7,'height'=>.07];
    $refSource=\SparkSprint\Contracts\PdfDrafts::save($posts[0],0,$pdf,wp_json_encode($refLayout));$assert($refSource>0,'Reference source draft');$posts[]=$refSource;
    $refDerived=\SparkSprint\Contracts\PdfDrafts::normalize_record($refSource,[$sigJpeg]);$assert($refDerived>0,'Reference canonical derivative');$posts[]=$refDerived;
    $rd=\SparkSprint\Contracts\PdfDrafts::load($refDerived);$refExecution=\SparkSprint\Contracts\PdfSigner::create($refDerived,$rd['manifest']['source_sha256'],$rd['manifest']['layout_sha256'],true);$assert($refExecution>0,'Allocate private reference execution ID before snapshot hashing');$posts[]=$refExecution;
    $rh=\SparkSprint\Contracts\PdfSigner::access_descriptor($refExecution)['snapshot_sha256'];
    wp_set_current_user($users[0]);
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($refExecution,'client',$rh,'Fictional Client',true,true,true,['record-ref'=>'SS-PDF-123']),'Human cannot submit system record reference');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($refExecution,'client',$rh,'Fictional Client',true,true,true),'Reference source client accepted');
    wp_set_current_user($admin);
    $assert(\SparkSprint\Contracts\PdfSigner::advance($refExecution,'agency',$rh,'Fictional Agency',true,true,true),'Reference source agency accepted');
    $refCopy=\SparkSprint\Contracts\PdfSigner::signed_copy($refExecution);$refEvidence=json_decode($refCopy['json'],true)['evidence'];
    $assert($refEvidence['record_id']===$refExecution&&$refEvidence['snapshot']['execution_id']===$refExecution&&$refEvidence['snapshot_sha256']===$rh&&$refEvidence['events'][2]['system_values']===['record-ref'=>'SS-PDF-'.$refExecution],'Exact allocated execution ID frozen and rendered as system reference');
    wp_set_current_user($users[1]);$assert(\SparkSprint\Contracts\PdfSigner::signed_copy($refExecution)===null,'Unrelated account denied reference evidence');wp_set_current_user($admin);

    // Decorative image/stamp preview, exact approval and atomic state transition.
    $imageLayout=$sigLayout;
    $imageLayout['fields'][]=['id'=>'client-art','type'=>'image','name'=>'Fictional artwork','role'=>'client','page'=>1,'required'=>true,'x'=>.05,'y'=>.1,'width'=>.4,'height'=>.15];
    $imageLayout['fields'][]=['id'=>'agency-art','type'=>'stamp','name'=>'Fictional stamp','role'=>'agency','page'=>1,'required'=>false,'x'=>.55,'y'=>.1,'width'=>.4,'height'=>.15];
    $imageSource=\SparkSprint\Contracts\PdfDrafts::save($posts[0],0,$pdf,wp_json_encode($imageLayout));$assert($imageSource>0,'Decorative source draft');$posts[]=$imageSource;
    $imageDerived=\SparkSprint\Contracts\PdfDrafts::normalize_record($imageSource,[$sigJpeg]);$assert($imageDerived>0,'Decorative canonical derivative');$posts[]=$imageDerived;
    $imaged=\SparkSprint\Contracts\PdfDrafts::load($imageDerived);$imageExecution=\SparkSprint\Contracts\PdfSigner::create($imageDerived,$imaged['manifest']['source_sha256'],$imaged['manifest']['layout_sha256'],true);$assert($imageExecution>0,'Owner issues decorative test');$posts[]=$imageExecution;
    $ih=\SparkSprint\Contracts\PdfSigner::access_descriptor($imageExecution)['snapshot_sha256'];
    $makePng=static function($r,$g,$b){$im=imagecreatetruecolor(120,80);imagefill($im,0,0,imagecolorallocate($im,$r,$g,$b));ob_start();imagepng($im);return ob_get_clean();};
    $imgA=$makePng(24,148,53);$imgB=$makePng(180,60,30);
    wp_set_current_user($users[1]);$assert(!\SparkSprint\Contracts\PdfSigner::stage_image($imageExecution,'client',$ih,'client-art',$imgA),'Other account cannot stage decorative review');
    wp_set_current_user($users[0]);
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($imageExecution,'client',$ih,'Fictional Client',true,true,true),'Required decorative review missing');
    $assert(!\SparkSprint\Contracts\PdfSigner::stage_image($imageExecution,'client',$ih,'agency-art',$imgA),'Client cannot stage agency field');
    $assert(\SparkSprint\Contracts\PdfSigner::stage_image($imageExecution,'client',$ih,'client-art',$imgA),'Client stages exact private decorative review');
    $staged=\SparkSprint\Contracts\PdfSigner::staged_image_descriptor($imageExecution,'client');$approval=['review_sha256'=>$staged['review_sha256'],'preview_sha256'=>$staged['preview_sha256'],'approved'=>true];
    $assert(!$staged['viewed']&&!\SparkSprint\Contracts\PdfSigner::advance($imageExecution,'client',$ih,'Fictional Client',true,true,true,[],$approval),'Preview must be downloaded before approval');
    $preview=\SparkSprint\Contracts\PdfSigner::preview_image($imageExecution,'client',$staged['review_sha256'],$staged['preview_sha256']);
    $assert(is_string($preview)&&hash('sha256',$preview)===$staged['preview_sha256'],'Exact labelled preview downloaded and SHA verified');
    $assert(\SparkSprint\Contracts\PdfSigner::stage_image($imageExecution,'client',$ih,'client-art',$imgB),'Replacement staged without signature');
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($imageExecution,'client',$ih,'Fictional Client',true,true,true,[],$approval),'Stale reviewed image approval rejected');
    $staged=\SparkSprint\Contracts\PdfSigner::staged_image_descriptor($imageExecution,'client');$approval=['review_sha256'=>$staged['review_sha256'],'preview_sha256'=>$staged['preview_sha256'],'approved'=>true];
    $preview=\SparkSprint\Contracts\PdfSigner::preview_image($imageExecution,'client',$staged['review_sha256'],$staged['preview_sha256']);
    $assert(is_string($preview)&&\SparkSprint\Contracts\PdfSigner::advance($imageExecution,'client',$ih,'Fictional Client',true,true,true,[],$approval),'Exact preview consent atomically consumed with typed signature');
    wp_set_current_user($admin);
    $assert(\SparkSprint\Contracts\PdfSigner::stage_image($imageExecution,'agency',$ih,'agency-art',$imgA),'Agency stages optional decorative stamp');
    $assert(\SparkSprint\Contracts\PdfSigner::discard_image($imageExecution,'agency',$ih),'Agency may discard optional staged stamp');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($imageExecution,'agency',$ih,'Fictional Agency',true,true,true),'Optional discarded stamp omitted with agency signature');
    $imgCopy=\SparkSprint\Contracts\PdfSigner::signed_copy($imageExecution);$imgAudit=json_decode($imgCopy['json'],true)['evidence'];$imageEvent=$imgAudit['events'][1]['image_review'];
    $assert($imgAudit['schema']==='sparksprint-disposable-decorative-raster-signature-v3'&&$imageEvent['approved']===true&&$imageEvent['preview_downloaded']===true&&$imageEvent['review_sha256']===$approval['review_sha256']&&$imageEvent['preview_sha256']===$approval['preview_sha256']&&$imageEvent['review']['image']['source_sha256']===hash('sha256',$imgB)&&!isset($imageEvent['review']['jpeg_base64'])&&!isset($imageEvent['review']['png_base64'])&&!isset($imgAudit['events'][2]['image_review']),'Exact review audit hashes and approved role, no normalized binary exposed');
    wp_set_current_user($users[1]);$assert(\SparkSprint\Contracts\PdfSigner::signed_copy($imageExecution)===null,'Unrelated account cannot download decorative copy');
    wp_set_current_user($users[0]);$assert(\SparkSprint\Contracts\PdfSigner::signed_copy($imageExecution)===$imgCopy,'Mapped client gets exact signed decorative copy');wp_set_current_user($admin);

    // Plain-text attachment stage plus independent decorative image in the same atomic signature record.
    $attLayout=$sigLayout;
    $attLayout['fields'][]=['id'=>'client-text','type'=>'attachment','name'=>'Fictional text attachment','role'=>'client','page'=>1,'required'=>true,'x'=>.05,'y'=>.1,'width'=>.4,'height'=>.08];
    $attLayout['fields'][]=['id'=>'client-image','type'=>'image','name'=>'Fictional artwork','role'=>'client','page'=>1,'required'=>true,'x'=>.55,'y'=>.1,'width'=>.4,'height'=>.15];
    $attSource=\SparkSprint\Contracts\PdfDrafts::save($posts[0],0,$pdf,wp_json_encode($attLayout));$assert($attSource>0,'Combined attachment and image source draft');$posts[]=$attSource;
    $attDerived=\SparkSprint\Contracts\PdfDrafts::normalize_record($attSource,[$sigJpeg]);$assert($attDerived>0,'Combined attachment canonical derivative');$posts[]=$attDerived;
    $ad=\SparkSprint\Contracts\PdfDrafts::load($attDerived);$attExecution=\SparkSprint\Contracts\PdfSigner::create($attDerived,$ad['manifest']['source_sha256'],$ad['manifest']['layout_sha256'],true);$assert($attExecution>0,'Owner issues bounded attachment test');$posts[]=$attExecution;
    $ah=\SparkSprint\Contracts\PdfSigner::access_descriptor($attExecution)['snapshot_sha256'];
    $source="Fictional details\r\nLine two";$normalized="Fictional details\nLine two";
    wp_set_current_user($users[1]);$assert(!\SparkSprint\Contracts\PdfSigner::stage_attachment($attExecution,'client',$ah,'client-text',$source),'Unrelated account cannot stage attachment');
    wp_set_current_user($users[0]);
    $assert(!\SparkSprint\Contracts\PdfSigner::stage_attachment($attExecution,'client',$ah,'client-text','<b>markup</b>'),'Markup attachment rejected');
    $assert(\SparkSprint\Contracts\PdfSigner::stage_attachment($attExecution,'client',$ah,'client-text',$source),'Mapped client stages exact private attachment');
    $st=\SparkSprint\Contracts\PdfSigner::staged_attachment_descriptor($attExecution,'client');$ta=['review_sha256'=>$st['review_sha256'],'preview_sha256'=>$st['preview_sha256'],'approved'=>true];
    $assert(\SparkSprint\Contracts\PdfSigner::final_attachment($attExecution,'client')===null,'Unexecuted attachment cannot be downloaded as final');
    $assert(\SparkSprint\Contracts\PdfSigner::stage_image($attExecution,'client',$ah,'client-image',$imgA),'Independent image stage coexists with attachment');
    $imst=\SparkSprint\Contracts\PdfSigner::staged_image_descriptor($attExecution,'client');$ia=['review_sha256'=>$imst['review_sha256'],'preview_sha256'=>$imst['preview_sha256'],'approved'=>true];
    $assert(is_string(\SparkSprint\Contracts\PdfSigner::preview_image($attExecution,'client',$imst['review_sha256'],$imst['preview_sha256'])),'Image preview approved independently');
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($attExecution,'client',$ah,'Fictional Client',true,true,true,[],$ia,$ta),'Unviewed text cannot be approved');
    $assert(\SparkSprint\Contracts\PdfSigner::preview_attachment($attExecution,'client',$st['review_sha256'],$st['preview_sha256'])===$normalized,'Exact LF-normalized preview downloaded');
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($attExecution,'client',$ah,'Fictional Client',true,true,true,[],$ia),'Required attachment needs explicit review approval');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($attExecution,'client',$ah,'Fictional Client',true,true,true,[],$ia,$ta),'Both separately reviewed values atomically consumed with signature');
    wp_set_current_user($admin);
    $assert(\SparkSprint\Contracts\PdfSigner::advance($attExecution,'agency',$ah,'Fictional Agency',true,true,true),'Agency countersigns combined record');
    $atCopy=\SparkSprint\Contracts\PdfSigner::signed_copy($attExecution);$atAudit=json_decode($atCopy['json'],true)['evidence'];$ev=$atAudit['events'][1];
    $assert($atAudit['schema']==='sparksprint-disposable-plain-text-attachment-v4'&&$ev['attachment_review']['preview_downloaded']===true&&$ev['attachment_review']['approved']===true&&$ev['attachment_review']['review']['source_sha256']===hash('sha256',$source)&&$ev['attachment_review']['preview_sha256']===hash('sha256',$normalized)&&!isset($ev['attachment_review']['review']['text'])&&!isset($ev['image_review']['review']['jpeg_base64'])&&!isset($ev['image_review']['review']['png_base64']),'Combined audit hashes exact, attachment text and image binary redacted');
    $assert(\SparkSprint\Contracts\PdfSigner::final_attachment($attExecution,'client')===$normalized,'Agency authorized final attachment exact bytes');
    wp_set_current_user($users[0]);$assert(\SparkSprint\Contracts\PdfSigner::final_attachment($attExecution,'client')===$normalized,'Client authorized final attachment exact same bytes');
    wp_set_current_user($users[1]);$assert(\SparkSprint\Contracts\PdfSigner::final_attachment($attExecution,'client')===null,'Unrelated account cannot download final attachment');wp_set_current_user($admin);

    // Same-role extra signature and two initials require every explicit placement; no auto fill.
    $multiLayout=$sigLayout;
    $multiLayout['fields'][]=['id'=>'extra-client','type'=>'signature','name'=>'Second client signature','role'=>'client','page'=>1,'required'=>true,'x'=>.1,'y'=>.1,'width'=>.8,'height'=>.08];
    $multiLayout['fields'][]=['id'=>'initial-first','type'=>'initials','name'=>'Client initials first','role'=>'client','page'=>1,'required'=>true,'x'=>.1,'y'=>.3,'width'=>.3,'height'=>.08];
    $multiLayout['fields'][]=['id'=>'initial-second','type'=>'initials','name'=>'Client initials second','role'=>'client','page'=>1,'required'=>true,'x'=>.5,'y'=>.3,'width'=>.3,'height'=>.08,'confirm_placement'=>true];
    $multiSource=\SparkSprint\Contracts\PdfDrafts::save($posts[0],0,$pdf,wp_json_encode($multiLayout));$assert($multiSource>0,'Multi-placement source draft');$posts[]=$multiSource;
    $multiDerived=\SparkSprint\Contracts\PdfDrafts::normalize_record($multiSource,[$sigJpeg]);$assert($multiDerived>0,'Multi-placement canonical derivative');$posts[]=$multiDerived;
    $md=\SparkSprint\Contracts\PdfDrafts::load($multiDerived);$multiExecution=\SparkSprint\Contracts\PdfSigner::create($multiDerived,$md['manifest']['source_sha256'],$md['manifest']['layout_sha256'],true);$assert($multiExecution>0,'Owner issues explicit multi-placement test');$posts[]=$multiExecution;
    $mh=\SparkSprint\Contracts\PdfSigner::access_descriptor($multiExecution)['snapshot_sha256'];
    wp_set_current_user($users[0]);
    ob_start();\SparkSprint\Contracts\Designer::render();$customerDesigner=ob_get_clean();
    $assert($customerDesigner===''&&\SparkSprint\Contracts\PdfDrafts::save($posts[0],0,$pdf,wp_json_encode($multiLayout))===null,'Customer has no designer edit controls and cannot save a draft');
    ob_start();\SparkSprint\Contracts\PdfSigner::portal('customer');$customerSigning=ob_get_clean();
    $assert(str_contains($customerSigning,'data-ss-viewer')&&str_contains($customerSigning,'data-ss-canonical-download')&&str_contains($customerSigning,'data-sha256="'.esc_attr($md['manifest']['source_sha256']).'"')&&str_contains($customerSigning,'name="placement_ids[]" value="extra-client"')&&!str_contains($customerSigning,'name="placement_ids[]" value="agency-sign"')&&!str_contains($customerSigning,'data-cd-palette'),'Customer receives exact frozen viewer and only own locked placement inputs, never editable designer');

    $assert(!\SparkSprint\Contracts\PdfSigner::advance($multiExecution,'client',$mh,'Fictional Client',true,true,true),'No automatic multi-placement from typed name alone');
    $confirm=['selected'=>['client-sign','extra-client','initial-first','initial-second'],'initials'=>'FC'];
    $missing=$confirm;$missing['selected']=array_slice($confirm['selected'],0,3);
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($multiExecution,'client',$mh,'Fictional Client',true,true,true,[],null,null,$missing),'Missing exact required initials placement denied');
    $wrong=$confirm;$wrong['selected'][]='agency-sign';$assert(!\SparkSprint\Contracts\PdfSigner::advance($multiExecution,'client',$mh,'Fictional Client',true,true,true,[],null,null,$wrong),'Agency placement cannot be confirmed by client');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($multiExecution,'client',$mh,'Fictional Client',true,true,true,[],null,null,$confirm),'Client explicitly confirms every required placement using own typed name and initials once');
    wp_set_current_user($admin);
    ob_start();\SparkSprint\Contracts\PdfSigner::admin();$agencySigning=ob_get_clean();
    $assert(str_contains($agencySigning,'data-ss-viewer')&&str_contains($agencySigning,'name="placement_ids[]" value="agency-sign"')&&!str_contains($agencySigning,'name="placement_ids[]" value="extra-client"'),'Agency receives only own locked placement inputs after customer signs');
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($multiExecution,'agency',$mh,'Fictional Agency',true,true,true),'Agency own explicit placement confirmation required');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($multiExecution,'agency',$mh,'Fictional Agency',true,true,true,[],null,null,['selected'=>['agency-sign'],'initials'=>null]),'Agency explicitly confirms own placement');
    $mc=\SparkSprint\Contracts\PdfSigner::signed_copy($multiExecution);$me=json_decode($mc['json'],true)['evidence'];
    $assert($me['schema']==='sparksprint-disposable-explicit-placement-v5'&&$me['events'][1]['placement_values']===['client-sign'=>'Fictional Client','extra-client'=>'Fictional Client','initial-first'=>'FC','initial-second'=>'FC']&&$me['events'][2]['placement_values']===['agency-sign'=>'Fictional Agency'],'Exact confirmed field IDs and mark values in immutable evidence');
    wp_set_current_user($users[0]);$assert(\SparkSprint\Contracts\PdfSigner::signed_copy($multiExecution)===$mc,'Mapped signer receives identical multi-placement signed document');wp_set_current_user($admin);

    // Repeated name placement exact once-entry and role-specific locked viewer.
    $nameLayout=$sigLayout;
    $nameLayout['fields'][]=['id'=>'name-first','type'=>'name','name'=>'Client name first','role'=>'client','page'=>1,'required'=>true,'x'=>.1,'y'=>.1,'width'=>.7,'height'=>.08];
    $nameLayout['fields'][]=['id'=>'name-second','type'=>'name','name'=>'Client name second','role'=>'client','page'=>1,'required'=>true,'x'=>.1,'y'=>.3,'width'=>.7,'height'=>.08,'confirm_placement'=>true];
    $nameSource=\SparkSprint\Contracts\PdfDrafts::save($posts[0],0,$pdf,wp_json_encode($nameLayout));$assert($nameSource>0,'Repeated name source draft');$posts[]=$nameSource;
    $nameDerived=\SparkSprint\Contracts\PdfDrafts::normalize_record($nameSource,[$sigJpeg]);$assert($nameDerived>0,'Repeated name canonical derivative');$posts[]=$nameDerived;
    $nd=\SparkSprint\Contracts\PdfDrafts::load($nameDerived);$nameExecution=\SparkSprint\Contracts\PdfSigner::create($nameDerived,$nd['manifest']['source_sha256'],$nd['manifest']['layout_sha256'],true);$assert($nameExecution>0,'Owner issues once-entered name placement test');$posts[]=$nameExecution;
    $nh=\SparkSprint\Contracts\PdfSigner::access_descriptor($nameExecution)['snapshot_sha256'];
    wp_set_current_user($users[0]);ob_start();\SparkSprint\Contracts\PdfSigner::portal('customer');$namePortal=ob_get_clean();
    $assert(str_contains($namePortal,'value="name-first" data-ss-mark-type="name"')&&str_contains($namePortal,'value="name-second" data-ss-mark-type="name"')&&!str_contains($namePortal,'name="values[name-first]"'),'Repeated name appears as locked placement, not separate text input');
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($nameExecution,'client',$nh,'Fictional Client',true,true,true,[],null,null,['selected'=>['client-sign','name-first'],'initials'=>null]),'Required second name cannot be omitted');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($nameExecution,'client',$nh,'Fictional Client',true,true,true,[],null,null,['selected'=>['client-sign','name-first','name-second'],'initials'=>null]),'Mapped client types own name once and confirms both exact locations');
    wp_set_current_user($admin);$assert(\SparkSprint\Contracts\PdfSigner::advance($nameExecution,'agency',$nh,'Fictional Agency',true,true,true,[],null,null,['selected'=>['agency-sign'],'initials'=>null]),'Agency confirms own signature without client name placements');
    $nameCopy=\SparkSprint\Contracts\PdfSigner::signed_copy($nameExecution);$ne=json_decode($nameCopy['json'],true)['evidence'];
    $assert($ne['events'][1]['placement_values']===['client-sign'=>'Fictional Client','name-first'=>'Fictional Client','name-second'=>'Fictional Client'],'Repeated own name exact immutable audit field values');

    // Fictional drawn adoption, bound to own exact role and frozen explicit placements.
    $drawLayout=$sigLayout;$drawLayout['fields'][0]['allow_drawn']=true;
    $drawLayout['fields'][]=['id'=>'draw-init','type'=>'initials','name'=>'Fictional initials','role'=>'client','page'=>1,'required'=>true,'x'=>.1,'y'=>.2,'width'=>.4,'height'=>.12,'allow_drawn'=>true];
    $drawSource=\SparkSprint\Contracts\PdfDrafts::save($posts[0],0,$pdf,wp_json_encode($drawLayout));$assert($drawSource>0,'Drawn adoption source draft');$posts[]=$drawSource;
    $drawDerived=\SparkSprint\Contracts\PdfDrafts::normalize_record($drawSource,[$sigJpeg]);$assert($drawDerived>0,'Drawn adoption canonical derivative');$posts[]=$drawDerived;
    $dd=\SparkSprint\Contracts\PdfDrafts::load($drawDerived);$drawExecution=\SparkSprint\Contracts\PdfSigner::create($drawDerived,$dd['manifest']['source_sha256'],$dd['manifest']['layout_sha256'],true);$assert($drawExecution>0,'Owner issues exact drawing-permitted test');$posts[]=$drawExecution;
    $dh=\SparkSprint\Contracts\PdfSigner::access_descriptor($drawExecution)['snapshot_sha256'];
    $strokes=[[[100,100],[200,250],[400,60],[600,230],[900,90]]];$adoptions=['signature'=>$strokes,'initials'=>[[[100,240],[250,40],[400,240]],[[500,50],[800,50],[650,250]]]];
    wp_set_current_user($users[0]);ob_start();\SparkSprint\Contracts\PdfSigner::portal('customer');$drawPortal=ob_get_clean();
    $assert(str_contains($drawPortal,'data-ss-draw-kind="signature"')&&str_contains($drawPortal,'data-ss-draw-kind="initials"'),'Only owner-authorized own drawn pads displayed to mapped customer');
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($drawExecution,'client',$dh,'Fictional Client',true,true,true,[],null,null,null,$adoptions),'Drawn adoption cannot automatically place signature');
    $dp=['selected'=>['client-sign','draw-init'],'initials'=>'FC'];
    $bad=$adoptions;$bad['signature']=[[[1,1],[2000,200]]];$assert(!\SparkSprint\Contracts\PdfSigner::advance($drawExecution,'client',$dh,'Fictional Client',true,true,true,[],null,null,$dp,$bad),'Out-of-bound stroke denied');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($drawExecution,'client',$dh,'Fictional Client',true,true,true,[],null,null,$dp,$adoptions),'Typed identity plus own drawn adoption and explicit locked field confirmations');
    wp_set_current_user($admin);ob_start();\SparkSprint\Contracts\PdfSigner::admin();$drawAgency=ob_get_clean();
    $assert(!str_contains($drawAgency,'data-ss-draw-kind="signature"')&&!str_contains($drawAgency,'data-ss-draw-kind="initials"'),'Agency without drawing permission has no adoption pad');
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($drawExecution,'agency',$dh,'Fictional Agency',true,true,true,[],null,null,['selected'=>['agency-sign'],'initials'=>null],['signature'=>$strokes]),'Agency cannot reuse client drawing');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($drawExecution,'agency',$dh,'Fictional Agency',true,true,true,[],null,null,['selected'=>['agency-sign'],'initials'=>null]),'Agency independently uses own typed mark');
    $dc=\SparkSprint\Contracts\PdfSigner::signed_copy($drawExecution);$de=json_decode($dc['json'],true)['evidence'];
    $assert($de['schema']==='sparksprint-disposable-drawn-placement-v6'&&$de['events'][1]['drawing_adoption']['signature']['strokes']===$strokes&&$de['events'][1]['drawing_adoption']['signature']['sha256']===hash('sha256',json_encode($strokes))&&$de['events'][1]['typed_name']==='Fictional Client'&&!isset($de['events'][2]['drawing_adoption']),'Exact own drawn points, hash, typed identity and role event retained');

    // Explicit pinned handwritten-font appearance, no real signature.
    $styleLayout=$sigLayout;$styleLayout['fields'][0]['allow_script']=true;
    $styleLayout['fields'][]=['id'=>'style-init','type'=>'initials','name'=>'Fictional initials style','role'=>'client','page'=>1,'required'=>true,'x'=>.1,'y'=>.2,'width'=>.4,'height'=>.12,'allow_script'=>true];
    $styleSource=\SparkSprint\Contracts\PdfDrafts::save($posts[0],0,$pdf,wp_json_encode($styleLayout));$assert($styleSource>0,'Pinned script appearance source draft');$posts[]=$styleSource;
    $styleDerived=\SparkSprint\Contracts\PdfDrafts::normalize_record($styleSource,[$sigJpeg]);$assert($styleDerived>0,'Pinned script canonical derivative');$posts[]=$styleDerived;
    $sd2=\SparkSprint\Contracts\PdfDrafts::load($styleDerived);$styleExecution=\SparkSprint\Contracts\PdfSigner::create($styleDerived,$sd2['manifest']['source_sha256'],$sd2['manifest']['layout_sha256'],true);$assert($styleExecution>0,'Owner issues script-permitted record');$posts[]=$styleExecution;
    $sth=\SparkSprint\Contracts\PdfSigner::access_descriptor($styleExecution)['snapshot_sha256'];
    wp_set_current_user($users[0]);ob_start();\SparkSprint\Contracts\PdfSigner::portal('customer');$stylePortal=ob_get_clean();
    $assert(str_contains($stylePortal,'data-ss-script-kind="signature"')&&str_contains($stylePortal,'data-ss-script-kind="initials"'),'Mapped signer sees permitted script options');
    $pstyle=['selected'=>['client-sign','style-init'],'initials'=>'FC'];$styles=['signature'=>'allura-v1','initials'=>'allura-v1'];
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($styleExecution,'client',$sth,'Fictional Client',true,true,true,[],null,null,null,[],$styles),'Script style alone cannot place required mark');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($styleExecution,'client',$sth,'Fictional Client',true,true,true,[],null,null,$pstyle,[],$styles),'Own typed identity, style and explicit positions accepted together');
    wp_set_current_user($admin);
    $assert(!\SparkSprint\Contracts\PdfSigner::advance($styleExecution,'agency',$sth,'Fictional Agency',true,true,true,[],null,null,['selected'=>['agency-sign'],'initials'=>null],[],['signature'=>'allura-v1']),'Unapproved agency script denied');
    $assert(\SparkSprint\Contracts\PdfSigner::advance($styleExecution,'agency',$sth,'Fictional Agency',true,true,true,[],null,null,['selected'=>['agency-sign'],'initials'=>null]),'Agency independently confirms own plain typed mark');
    $styleCopy=\SparkSprint\Contracts\PdfSigner::signed_copy($styleExecution);$styleAudit=json_decode($styleCopy['json'],true)['evidence'];
    $receipt=\SparkSprint\Contracts\PdfSigner::integrity_receipt($styleExecution);
    $assert(is_array($receipt)&&$receipt['final_pdf_sha256']===hash('sha256',$styleCopy['pdf'])&&$receipt['audit_file_sha256']===hash('sha256',$styleCopy['json']),'Exact signed PDF and audit byte integrity receipt');

    $assert($styleAudit['schema']==='sparksprint-disposable-allura-placement-v7'&&$styleAudit['events'][1]['script_adoption']['signature']['text']==='Fictional Client'&&$styleAudit['events'][1]['script_adoption']['initials']['text']==='FC'&&$styleAudit['events'][1]['script_adoption']['signature']['font_sha256']===\SparkSprint\Contracts\ScriptValue::FONT_SHA256&&!isset($styleAudit['events'][2]['script_adoption']),'Exact adopted script text/font/hash evidence, actual role isolation');

  }finally{wp_set_current_user($admin);foreach(array_reverse($posts)as $p)wp_delete_post($p,true);foreach($users as $u)wp_delete_user($u);}
})();
