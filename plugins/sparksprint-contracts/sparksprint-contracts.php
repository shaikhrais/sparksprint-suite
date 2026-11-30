<?php
/**
 * Plugin Name: SparkSprint Contracts
 * Description: Private agency offer and contract drafts, authenticated signature workflow and communication evidence.
 * Version: 0.2.24
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 */
namespace SparkSprint\Contracts;
defined('ABSPATH') || exit;
require_once __DIR__.'/includes/templates.php';
require_once __DIR__.'/includes/communications.php';
require_once __DIR__.'/includes/compliance.php';
require_once __DIR__.'/includes/designer.php';
require_once __DIR__.'/includes/pdf-drafts.php';
require_once __DIR__.'/includes/field-values.php';
require_once __DIR__.'/includes/execution-copy.php';
require_once __DIR__.'/includes/canonical-pdf.php';
require_once __DIR__.'/includes/image-value.php';
require_once __DIR__.'/includes/text-attachment.php';
require_once __DIR__.'/includes/drawn-value.php';
require_once __DIR__.'/includes/script-value.php';
require_once __DIR__.'/includes/delivery-lifecycle.php';
require_once __DIR__.'/includes/pdf-signer.php';

final class Plugin {
    const TYPE='ss_contract_record';
    const META='_ss_contract_record';
    const PAGE='sparksprint-contracts';
    public static function boot(): void {
        add_action('init',[self::class,'register']);
        add_action('admin_menu',[self::class,'menu'],40);
        add_action('admin_post_ss_contract_action',[self::class,'action']);
        add_action('admin_post_ss_contract_export',[self::class,'export_action']);
        add_action('sparksprint_portal_dashboard',[self::class,'portal']);
    }
    public static function register(): void {
        $caps=array_fill_keys(['edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts','read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts','edit_private_posts','edit_published_posts','create_posts','read'],'manage_options');
        register_post_type(self::TYPE,['public'=>false,'publicly_queryable'=>false,'show_ui'=>false,'show_in_rest'=>false,'exclude_from_search'=>true,'has_archive'=>false,'rewrite'=>false,'query_var'=>false,'can_export'=>false,'map_meta_cap'=>false,'capabilities'=>$caps,'supports'=>['title']]);
    }
    public static function menu(): void {
        add_submenu_page('sparksprint-proposals','Contracts and offers','Contracts and offers','manage_options',self::PAGE,[self::class,'admin']);
    }
    private static function scalar(string $key): string {
        return isset($_POST[$key])&&is_string($_POST[$key])?trim(wp_unslash($_POST[$key])):'';
    }
    private static function id(string $key): int {
        $s=self::scalar($key);return preg_match('/^[1-9][0-9]{0,9}$/D',$s)?(int)$s:0;
    }
    private static function deny(string $message,int $status=400): void {wp_die(esc_html($message),'Contracts',['response'=>$status]);}
    public static function mapping(int $business): ?array {
        if(!class_exists('SparkSprint_Customers')||!class_exists('SparkSprint_Portal'))return null;
        $p=get_post($business);
        if(!$p||$p->post_type!==\SparkSprint_Customers::POST_TYPE||!in_array($p->post_status,['private','publish'],true)||$p->post_password!=='')return null;
        $uid=(int)\SparkSprint_Customers::exact_assigned_user($business);
        $u=$uid?get_user_by('id',$uid):false;
        if(!$u||\SparkSprint_Portal::role($u)!=='customer'||array_map('intval',\SparkSprint_Customers::assigned_ids($uid,['private','publish'],2))!==[$business])return null;
        return ['business'=>$business,'user'=>$uid];
    }
    private static function record(int $id): ?array {
        $p=get_post($id);if(!$p||$p->post_type!==self::TYPE||$p->post_status!=='private'||$p->post_password!=='')return null;
        $m=get_post_meta($id,self::META,false);
        if(count($m)!==1||!is_array($m[0])||!is_array($m[0]['document']??null)||!is_array($m[0]['events']??null)||!isset($m[0]['document'],$m[0]['digest'],$m[0]['state'],$m[0]['owner'],$m[0]['events']))return null;
        $r=$m[0];return hash_equals((string)$r['digest'],self::digest($r['document']))?$r:null;
    }

    /** Owner-only minimal verified state for the existing sales lifecycle. PDF drafts are never agreements. */
    public static function sales_agreement(int $id,int $business): ?array {
        if(!is_user_logged_in()||!current_user_can('manage_options'))return null;
        $r=self::record($id);$owner=self::mapping($business);
        if(!$r||!$owner||$r['owner']!==$owner||($r['document']['business']??null)!==$business||($r['document']['customer_user']??null)!==$owner['user'])return null;
        $kind=$r['document']['kind']??null;
        if(!in_array($kind,['agreement','offer'],true))return null;
        if($r['state']==='executed'){
            if($kind!=='agreement')return null;
            $signatures=[];
            foreach($r['events'] as $event){
                if(!is_array($event)||!in_array($event['event']??null,['client_signed','owner_signed'],true))continue;
                if(($event['digest']??null)!==$r['digest']||($event['electronic_consent']??null)!==true||($event['authority_attested']??null)!==true||!is_string($event['typed_name']??null)||trim($event['typed_name'])===''||!is_int($event['actor']??null)||$event['actor']<1)return null;
                $signatures[]=$event;
            }
            if(count($signatures)!==2||$signatures[0]['event']!=='client_signed'||$signatures[0]['actor']!==$owner['user']||$signatures[1]['event']!=='owner_signed'||$signatures[1]['actor']===$owner['user'])return null;
        }
        return ['state'=>$r['state'],'kind'=>$kind,'digest'=>$r['digest']];
    }

    public static function execution_copy(int $id): ?array {
        if(!is_user_logged_in())return null;
        $r=self::record($id);if(!$r||!is_array($r['owner']??null)||!is_int($r['owner']['business']??null))return null;
        $owner=self::mapping($r['owner']['business']);
        if(!$owner||$owner!==$r['owner']||(!current_user_can('manage_options')&&get_current_user_id()!==$owner['user']))return null;
        return ExecutionCopy::build($id,$r);
    }
    public static function export_action(): void {
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!is_user_logged_in())self::deny('Authenticated POST required.',403);
        if(!is_ssl()&&wp_get_environment_type()!=='local')self::deny('HTTPS required.',403);
        $id=self::id('contract');check_admin_referer('ss_contract_export_'.$id);
        $copy=$id?self::execution_copy($id):null;
        if(!$copy)self::deny('Executed record unavailable.',404);
        if(!hash_equals($copy['document_sha256'],self::scalar('digest')))self::deny('Document changed; reload.',409);
        $format=self::scalar('format');if(!in_array($format,['text','json'],true))self::deny('Unknown copy format.');
        nocache_headers();header('Cache-Control: private, no-store, max-age=0');header('X-Content-Type-Options: nosniff');
        header('Content-Type: '.($format==='json'?'application/json':'text/plain').'; charset=UTF-8');
        header('Content-Disposition: attachment; filename="sparksprint-contract-'.$id.($format==='json'?'-evidence.json':'-signed.txt').'"');
        echo $copy[$format];exit;
    }
    private static function digest(array $document): string {return hash('sha256',serialize($document));}
    private static function evidence(string $event,array $extra=[]): array {
        return ['event'=>$event,'actor'=>get_current_user_id(),'timestamp_utc'=>gmdate('c')]+$extra;
    }
    private static function redirect(bool $admin): void {
        wp_safe_redirect($admin?admin_url('admin.php?page='.self::PAGE):add_query_arg('ss_portal','1',home_url('/')),303);exit;
    }
    public static function action(): void {
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!is_user_logged_in())self::deny('Authenticated POST required.',403);
        $op=self::scalar('operation');$id=self::id('contract');$admin=current_user_can('manage_options');
        check_admin_referer('ss_contract_'.$id);
        if($op==='create'&&$admin&&$id===0){
            $business=self::id('business');$owner=self::mapping($business);
            $title=sanitize_text_field(self::scalar('title'));$body=sanitize_textarea_field(self::scalar('body'));
            $slug=self::scalar('template');$template=Templates::get($slug);
            if(!$owner||!$template||$title===''||strlen($title)>180||$body===''||strlen($body)>40000)self::deny('Choose a mapped customer, template and complete draft.');
            $doc=['title'=>$title,'legal_references'=>Compliance::references(),'body'=>$body,'kind'=>$template['kind'],'template'=>$slug,'created_utc'=>gmdate('c'),'business'=>$business,'customer_user'=>$owner['user']];
            $r=['document'=>$doc,'owner'=>$owner,'digest'=>self::digest($doc),'state'=>'draft','expires'=>0,'events'=>[self::evidence('created')]];
            $new=wp_insert_post(['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>'Private contract record'],true);
            if(is_wp_error($new)||!$new||!add_post_meta($new,self::META,wp_slash($r),true)||!add_post_meta($new,'_ss_contract_customer',(string)$owner['user'],true))self::deny('Unable to save private draft.',500);
            self::redirect(true);
        }
        $r=self::record($id);if(!$r)self::deny('Record unavailable.',404);
        $owner=self::mapping((int)$r['owner']['business']);$client=$owner===$r['owner']&&get_current_user_id()===$owner['user'];
        if(!$admin&&!$client)self::deny('Access denied.',403);
        if(!hash_equals($r['digest'],self::scalar('digest')))self::deny('Document changed; reload.',409);
        $next=$r;
        if($op==='issue'&&$admin&&$owner===$r['owner']&&$r['state']==='draft'){
            if(self::scalar('confirm')!=='1'||Templates::placeholders($r['document']['body'])||preg_match('/DRAFT FOR REVIEW|DRAFT OFFER|NOT APPROVED FOR (?:ISSUE|SIGNATURE)|Service-specific drafting checklist|\{\{|\}\}/i',$r['document']['body']))self::deny('Complete all placeholders and independently review the exact terms first.');
            $days=self::id('days');if($days<1||$days>90)self::deny('Choose between 1 and 90 days.');
            $next['state']='issued';$next['expires']=time()+$days*86400;$next['events'][]=self::evidence('issued',['digest'=>$r['digest']]);
        }elseif($op==='sign'&&$client&&$r['state']==='issued'&&$r['expires']>=time()){
            if($r['document']['kind']!=='agreement'||self::scalar('confirm')!=='1'||self::scalar('econsent')!=='1'||self::scalar('authority')!=='1')self::deny('Review, electronic consent and authority are required.');
            $name=sanitize_text_field(self::scalar('name'));if($name===''||strlen($name)>180)self::deny('Enter your own full legal name.');
            $next['state']='client_signed';$next['events'][]=self::evidence('client_signed',['digest'=>$r['digest'],'typed_name'=>$name,'electronic_consent'=>true,'authority_attested'=>true]);
        }elseif($op==='counter'&&$admin&&$r['state']==='client_signed'&&$owner===$r['owner']){
            if(self::scalar('confirm')!=='1'||self::scalar('authority')!=='1'||self::scalar('econsent')!=='1')self::deny('Confirm signature authority and electronic consent.');
            $name=sanitize_text_field(self::scalar('name'));if($name===''||strlen($name)>180)self::deny('Enter your own legal name.');
            $next['state']='executed';$next['events'][]=self::evidence('owner_signed',['digest'=>$r['digest'],'typed_name'=>$name,'electronic_consent'=>true,'authority_attested'=>true]);
        }elseif($op==='review'&&$client&&$r['state']==='issued'&&$r['expires']>=time()&&$r['document']['kind']==='offer'&&self::scalar('confirm')==='1'){
            $next['state']='reviewed';$next['events'][]=self::evidence('nonbinding_offer_review',['digest'=>$r['digest']]);
        }elseif($op==='log'&&$admin){
            $entry=Communications::manual_log(['event'=>self::scalar('event'),'channel'=>self::scalar('channel'),'outcome'=>self::scalar('outcome'),'basis'=>self::scalar('basis'),'evidence_ref'=>self::scalar('evidence_ref'),'actor'=>get_current_user_id(),'recorded_at'=>time()]);
            if(!$entry||count($r['events'])>=250)self::deny('Invalid evidence or log limit reached.');
            $next['events'][]=self::evidence('communication_reported',['communication'=>$entry,'digest'=>$r['digest']]);
        }elseif($op==='revoke'&&$admin&&in_array($r['state'],['draft','issued','reviewed'],true)){
            $next['state']='revoked';$next['events'][]=self::evidence('revoked');
        }elseif($op==='decline'&&$client&&$r['state']==='issued'&&$r['expires']>=time()){
            $next['state']='declined';$next['events'][]=self::evidence('declined');
        }else self::deny('Action unavailable for this record.',409);
        // Compare-and-replace on the existing serialized record; an already signed copy is never overwritten by another document.
        if(!update_post_meta($id,self::META,wp_slash($next),$r))self::deny('State changed, reload before trying again.',409);
        self::redirect($admin);
    }
    private static function form(int $id,string $op,string $digest=''): void {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_contract_action"><input type="hidden" name="operation" value="'.esc_attr($op).'"><input type="hidden" name="contract" value="'.esc_attr((string)$id).'"><input type="hidden" name="digest" value="'.esc_attr($digest).'">';
        wp_nonce_field('ss_contract_'.$id);
    }
    private static function sign_fields(string $label): void {
        echo '<p><label>Full legal name <input type="text" name="name" maxlength="180" required></label></p><p><label><input type="checkbox" name="confirm" value="1" required> I reviewed this exact agreement and intend to sign it.</label></p><p><label><input type="checkbox" name="econsent" value="1" required> I consent to electronic signing and electronic records.</label></p><p><label><input type="checkbox" name="authority" value="1" required> I have authority to sign for the business.</label></p><button>'.esc_html($label).'</button></form>';
    }
    private static function show(int $id,array $r,bool $admin): void {
        $d=$r['document'];echo '<article class="ss-portal__card"><h3>'.esc_html($d['title']).'</h3><p>Record #'.esc_html((string)$id).' · '.esc_html($r['state']).'</p><div style="white-space:pre-wrap">'.esc_html($d['body']).'</div><p>Document SHA-256: <code>'.esc_html($r['digest']).'</code></p>';
        if(isset($d['legal_references'])){echo '<details open><summary>Legal reference and compliance framework</summary><p>These reference sources support the workflow where applicable; they do not replace the parties’ agreed terms or legal advice.</p><ul>';foreach($d['legal_references'] as [$name,$url,$summary])echo '<li>'.esc_html($name.' — '.$summary).'</li>';echo '</ul></details>';}
        foreach($r['events'] as $e){if(!in_array($e['event'],['client_signed','owner_signed'],true))continue;echo '<p>'.esc_html($e['event'].' · '.$e['typed_name'].' · '.$e['timestamp_utc']).'</p>';}
        if($admin&&$r['state']==='draft'){self::form($id,'issue',$r['digest']);echo '<p><label>Valid days <input type="number" name="days" min="1" max="90" value="14" required></label></p><p><label><input type="checkbox" name="confirm" value="1" required> I reviewed the completed exact terms and approve sharing them with the mapped customer.</label></p><button>Issue to customer portal</button></form>';}
        if($admin&&$r['state']==='client_signed'){self::form($id,'counter',$r['digest']);self::sign_fields('Countersign as authorized owner');}
        if($admin&&in_array($r['state'],['draft','issued','reviewed'],true)){self::form($id,'revoke',$r['digest']);echo '<button>Revoke unsigned record</button></form>';}
        if(!$admin&&$r['state']==='issued'&&$r['expires']>=time()){
            if($d['kind']==='agreement'){self::form($id,'sign',$r['digest']);self::sign_fields('Sign exact agreement');}
            else{self::form($id,'review',$r['digest']);echo '<label><input type="checkbox" name="confirm" value="1" required> I acknowledge review of this non-binding offer.</label> <button>Mark reviewed</button></form>';}
            self::form($id,'decline',$r['digest']);echo '<button>Decline</button></form>';
        }
        if($admin){
            echo '<details><summary>Communication drafts and reported activity</summary>';
            foreach(Communications::events() as $key=>$label){
                $draft=Communications::draft($key);
                if(!$draft)continue;
                echo '<h4>'.esc_html($label).'</h4><p>'.esc_html($draft['notice']).'</p><p>'.esc_html($draft['subject']).'</p><pre style="white-space:pre-wrap">'.esc_html($draft['body']).'</pre>';
                $allowed=($r['state']==='issued'&&$r['expires']>=time()&&in_array($key,$d['kind']==='agreement'?['review','signature_request','reminder']:['offer','review','reminder'],true))||($r['state']==='executed'&&$key==='signed_copy');
                $mapped=self::mapping((int)$r['owner']['business']);
                if($allowed&&$mapped===$r['owner']&&class_exists('SparkSprint_Mail')&&class_exists('SparkSprint_Notifications')){
                    $u=get_user_by('id',$mapped['user']);$to=$u?\SparkSprint_Mail::address($u->user_email):'';
                    $ref='business-'.$mapped['business'];
                    if($to!==''&&!\SparkSprint_Notifications::blocked($ref,'email')){
                        // Existing Mail Suite owns exact-message preview, suppression re-check, one-time send confirmation and transport.
                        $body=$draft['body']."\n\nCustomer portal: ".add_query_arg('ss_portal','1',home_url('/'));
                        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_mail_preview"><input type="hidden" name="to" value="'.esc_attr($to).'"><input type="hidden" name="reference" value="'.esc_attr($ref).'"><input type="hidden" name="subject" value="'.esc_attr($draft['subject']).'"><input type="hidden" name="body" value="'.esc_attr($body).'">';
                        wp_nonce_field('ss_mail_preview');
                        echo '<button>Prepare one email in Mail (not sent)</button></form>';
                    }
                }
            }
            self::form($id,'log',$r['digest']);
            foreach(['event'=>Communications::events(),'channel'=>Communications::channels(),'outcome'=>Communications::outcomes(),'basis'=>Communications::bases()] as $field=>$options){
                echo '<label>'.esc_html(ucfirst($field)).' <select name="'.esc_attr($field).'">';
                foreach($options as $key=>$label)echo '<option value="'.esc_attr(is_int($key)?$label:$key).'">'.esc_html($label).'</option>';
                echo '</select></label> ';
            }
            echo '<p><label>Internal evidence reference (no personal details) <input type="text" name="evidence_ref" maxlength="120" required></label></p><button>Record communication (reported, not verified)</button></form>';
            foreach($r['events'] as $e)if($e['event']==='communication_reported')echo '<p>'.esc_html($e['timestamp_utc'].' · '.wp_json_encode($e['communication'])).'</p>';
            echo '</details>';
        }
        if($r['state']==='executed'){
            echo '<p>Both signatures recorded. Print or save this record using your browser print dialog.</p>';
            $copy=self::execution_copy($id);
            if($copy){
                echo '<p>Execution evidence SHA-256: <code>'.esc_html($copy['evidence_sha256']).'</code></p>';
                foreach(['text'=>'Download signed text copy','json'=>'Download execution evidence JSON']as $format=>$label){
                    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_contract_export"><input type="hidden" name="contract" value="'.esc_attr((string)$id).'"><input type="hidden" name="format" value="'.esc_attr($format).'"><input type="hidden" name="digest" value="'.esc_attr($r['digest']).'">';
                    wp_nonce_field('ss_contract_export_'.$id);echo '<button>'.esc_html($label).'</button></form>';
                }
            }
        }
        echo '</article>';
    }
    public static function admin(): void {
        if(!current_user_can('manage_options'))self::deny('Access denied.',403);
        echo '<div class="wrap"><h1>Contracts and offers</h1><p>Drafts need independent review; offers are non-binding. No automatic email, signature or payment.</p><details><summary>Legal and compliance references (not legal advice)</summary><p>These laws inform the business-to-business workflow; applicability depends on jurisdiction and facts. Retaining a typed signature is not a certified digital signature or proof of legal enforceability.</p><ul>';
        foreach(Compliance::references() as [$name,$url,$summary])echo '<li><a href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer">'.esc_html($name).'</a> — '.esc_html($summary).'</li>';
        echo '</ul></details>';
        Designer::render();
        PdfSigner::admin();
        self::form(0,'create');
        echo '<p><label>Customer business ID <input type="number" min="1" name="business" required></label></p><p><label>Template <select name="template">';
        foreach(Templates::catalog() as $slug=>$t)echo '<option value="'.esc_attr($slug).'">'.esc_html($t['title']).'</option>';
        echo '</select></label></p><p><label>Title <input type="text" name="title" maxlength="180" required></label></p><p><label>Exact draft text <textarea name="body" rows="14" cols="80" maxlength="40000" required></textarea></label></p><button class="button button-primary">Save private immutable draft</button></form><details><summary>Seed template library (copy and customize)</summary>';
        foreach(Templates::catalog() as $t)echo '<h3>'.esc_html($t['title']).'</h3><pre style="white-space:pre-wrap">'.esc_html($t['body']).'</pre>';
        echo '</details>';
        foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>100,'orderby'=>'ID','order'=>'DESC']) as $p)if($r=self::record((int)$p->ID))self::show((int)$p->ID,$r,true);
        echo '</div>';
    }
    public static function portal(string $role): void {
        if($role!=='customer'||!is_user_logged_in())return;
        echo '<section class="ss-portal__card" id="ss-contracts"><h2>My contracts and offers</h2>';
        foreach(get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>-1,'meta_key'=>'_ss_contract_customer','meta_value'=>(string)get_current_user_id(),'orderby'=>'ID','order'=>'DESC']) as $p){
            $r=self::record((int)$p->ID);if(!$r||in_array($r['state'],['draft','revoked'],true)||($r['state']==='issued'&&$r['expires']<time()))continue;
            $o=self::mapping((int)$r['owner']['business']);if($o!==$r['owner']||$o['user']!==get_current_user_id())continue;
            self::show((int)$p->ID,$r,false);
        }echo '</section>';
    }
}
Plugin::boot();
