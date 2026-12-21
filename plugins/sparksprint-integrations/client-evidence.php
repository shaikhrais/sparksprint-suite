<?php
defined('ABSPATH') || exit;

/** Manual evidence only on the canonical per-business integration register. */
final class SparkSprint_Integration_Evidence {
    const LIMIT=24;
    public static function boot() {
        add_action('sparksprint_portal_dashboard',array(__CLASS__,'portal'));
        add_action('wp_enqueue_scripts',array(__CLASS__,'style'));
        add_action('template_redirect',array(__CLASS__,'private_headers'),0);
    }
    public static function style(){wp_enqueue_style('ss-client-integrations',plugin_dir_url(__FILE__).'assets/client-evidence.css',array(),'0.2.0');}
    public static function private_headers(){if(is_user_logged_in()){if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);nocache_headers();}}
    public static function scopes() {
        return array('none'=>'Not confirmed','read_only'=>'Read-only reporting','content'=>'Content management','lead_access'=>'Authorized lead access',
            'ads_management'=>'Ads management (no spend approval)','business_manager'=>'Business manager access');
    }
    /** A broader unrelated permission never implies the requested narrower workflow. */
    public static function provider_scopes($provider) {
        $map=array(
            'meta'=>array('read_only','business_manager'),
            'facebook'=>array('read_only','content'),'instagram'=>array('read_only','content'),
            'meta_ads'=>array('read_only','ads_management'),'meta_leads'=>array('read_only','lead_access'),'meta_pixel'=>array('read_only','business_manager'),
            'tiktok'=>array('read_only','business_manager'),'tiktok_ads'=>array('read_only','ads_management'),
            'linkedin'=>array('read_only','content'),'linkedin_ads'=>array('read_only','ads_management'),
            'youtube'=>array('read_only','content'),'google_analytics'=>array('read_only','business_manager'),
            'google_search'=>array('read_only','business_manager'),'bing_webmaster'=>array('read_only','business_manager'),
            'google_tags'=>array('read_only','business_manager'),'google_business'=>array('read_only','content','business_manager'),
            'google_ads'=>array('read_only','ads_management'),'pinterest'=>array('read_only','content'),
            'x'=>array('read_only','content'),'threads'=>array('read_only','content'),'whatsapp'=>array('read_only','business_manager'));
        return $map[$provider]??array();
    }
    private static function credential_like($v) {
        return preg_match('/(?:^|\b)(?:bearer|password|access.?token|api.?key|secret|authorization.?code)(?:\b|[ _:-])/i',$v)
            ||preg_match('/^(?:EAAB|ya29\.|ghp_|github_pat_|sk-|eyJ)/i',$v);
    }
    private static function safe_id($v,$exact=false) {
        return is_string($v)&&($v===''||((bool)preg_match($exact?'/^[A-Za-z0-9][A-Za-z0-9._:-]{0,99}$/D':'/^[A-Za-z0-9][A-Za-z0-9 ._:-]{0,99}$/D',$v)&&!self::credential_like($v)));
    }
    private static function safe_ref($v) {
        return is_string($v)&&($v===''||((bool)preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._:#()\-]{0,159}$/D',$v)&&!self::credential_like($v)));
    }
    private static function date_valid($v) {
        if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v))return false;
        $d=DateTimeImmutable::createFromFormat('!Y-m-d',$v,new DateTimeZone('UTC'));
        return $d&&$d->format('Y-m-d')===$v;
    }
    private static function timestamp($v) {
        if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/D',$v))return null;$d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$v);
        return $d&&$d->format('c')===$v&&$d->getOffset()===0?$d:null;
    }
    public static function current_owner($business) {
        if(!is_int($business)||$business<1||!is_callable(array('SparkSprint_Customers','exact_assigned_user'))||!is_callable(array('SparkSprint_Customers','assigned_ids')))return 0;
        $p=get_post($business);
        if(!$p||$p->post_type!==SparkSprint_Customers::POST_TYPE||!in_array($p->post_status,array('publish','private'),true)||$p->post_password!=='')return 0;
        $owner=SparkSprint_Customers::exact_assigned_user($business);
        if(!$owner||!SparkSprint_Customers::eligible_user($owner))return 0;
        $ids=SparkSprint_Customers::assigned_ids($owner,array('publish','private'),2);$user=get_user_by('id',$owner);
        return count($ids)===1&&(int)$ids[0]===$business&&$user&&in_array('sparksprint_customer',(array)$user->roles,true)
            &&!user_can($user,'manage_options')&&SparkSprint_Customers::valid_status(get_post_meta($business,SparkSprint_Customers::STATUS_META,true))?$owner:0;
    }
    private static function owner_session() {
        if(!is_user_logged_in()||current_user_can('manage_options')||!in_array('sparksprint_customer',(array)wp_get_current_user()->roles,true)
            ||!is_callable(array('SparkSprint_Customers','current_business_id')))return 0;
        return (int)SparkSprint_Customers::current_business_id();
    }
    private static function authorized($business) {
        return current_user_can('manage_options')||(self::owner_session()===$business&&self::current_owner($business)===(int)get_current_user_id());
    }
    private static function keys() {
        return array('provider','status','asset_id','scope','manually_verified','checked_utc','updated_utc','business_id','owner_id','owner_confirmed','expires_on','evidence_ref','actor','revision');
    }
    private static function fingerprint($event) {return hash('sha256',wp_json_encode($event));}
    private static function event_valid($event,$business,$provider,$revision) {
        if(!is_array($event)||array_keys($event)!==array_merge(self::keys(),array('evidence_fingerprint')))return false;
        $status=$event['status'];$scope=$event['scope'];$checked=self::timestamp($event['checked_utc']);$updated=self::timestamp($event['updated_utc']);
        if($event['business_id']!==$business||$event['provider']!==$provider||$event['revision']!==$revision
            ||!is_int($event['owner_id'])||$event['owner_id']<1||!is_int($event['actor'])||$event['actor']<1
            ||!is_string($status)||!isset(SparkSprint_Integrations::states()[$status])||!is_string($scope)
            ||($scope!=='none'&&!in_array($scope,self::provider_scopes($provider),true))||!$updated
            ||!self::safe_id($event['asset_id'],$status==='manual_verified')||!self::safe_ref($event['evidence_ref'])||!is_bool($event['owner_confirmed'])
            ||$event['manually_verified']!==($status==='manual_verified'))return false;
        if($status==='manual_verified') {
            if(!$event['owner_confirmed']||$scope==='none'||$event['asset_id']===''||$event['evidence_ref']===''||!$checked||$checked>$updated
                ||!self::date_valid($event['expires_on'])||$event['expires_on']<$checked->format('Y-m-d')
                ||$event['expires_on']>$checked->modify('+30 days')->format('Y-m-d'))return false;
        }elseif($event['checked_utc']!==null||$event['expires_on']!==null||$event['owner_confirmed'])return false;
        if(in_array($status,array('revoked','not_started','not_applicable'),true)&&($event['asset_id']!==''||$scope!=='none'))return false;
        $fp=$event['evidence_fingerprint'];unset($event['evidence_fingerprint']);
        return is_string($fp)&&hash_equals(self::fingerprint($event),$fp);
    }
    /** Verify the complete protected canonical row. No legacy row becomes new proof automatically. */
    public static function verified_row($row,$business,$provider) {
        if(!is_int($business)||!is_string($provider)||!isset(SparkSprint_Integrations::providers()[$provider])||!is_array($row)||($row['evidence_version']??null)!==1||!is_array($row['history']??null)||!count($row['history'])
            ||count($row['history'])>self::LIMIT||array_keys($row['history'])!==range(0,count($row['history'])-1))return null;
        $last=null;
        foreach($row['history'] as $i=>$e){
            if(!self::event_valid($e,$business,$provider,$i+1)||($last&&($e['owner_id']!==$last['owner_id']||$e['updated_utc']<$last['updated_utc'])))return null;
            $last=$e;
        }
        foreach($last as $key=>$value)if(!array_key_exists($key,$row)||$row[$key]!==$value)return null;
        if(!array_key_exists('legacy_snapshot',$row))return null;
        return $last;
    }
    private static function legacy_ok($row) {
        return is_array($row)&&array_keys($row)===array('provider','status','asset_id','scope','manually_verified','checked_utc','updated_utc')
            &&self::safe_id($row['asset_id'])&&is_string($row['provider'])&&isset(SparkSprint_Integrations::providers()[$row['provider']])
            &&is_string($row['status'])&&isset(SparkSprint_Integrations::states()[$row['status']])
            &&is_string($row['scope'])&&isset(self::scopes()[$row['scope']])&&is_bool($row['manually_verified'])
            &&($row['checked_utc']===null||is_string($row['checked_utc']))&&is_string($row['updated_utc']);
    }
    /** Read single canonical metadata row; ambiguous duplicates never produce client readiness. */
    private static function all($business) {
        $rows=get_post_meta($business,SparkSprint_Integrations::META,false);
        if(!$rows)return array();
        return count($rows)===1&&is_array($rows[0])?$rows[0]:null;
    }
    public static function save_client($business,$in,$expected) {
        if(!current_user_can('manage_options')||!is_int($business)||!is_int($expected)||$expected<0||!is_array($in))return false;
        $owner=self::current_owner($business);
        $base=SparkSprint_Integrations::normalize($in);
        if(!$owner||!$base||($in['mapped_confirmed']??'')!=='1')return false;
        $provider=$base['provider'];$status=$base['status'];$scope=$base['scope'];$ref=$in['evidence_ref']??'';
        if(!self::safe_ref($ref)||!self::safe_id($base['asset_id'],$status==='manual_verified')
            ||($scope!=='none'&&!in_array($scope,self::provider_scopes($provider),true)))return false;
        $expires=null;$ownership=false;
        if($status==='manual_verified'){
            $expires=$in['expires_on']??null;$ownership=($in['owner_confirmed']??'')==='1';
            $checked=self::timestamp($base['checked_utc']);
            if(!$ownership||$ref===''||!$checked||!self::date_valid($expires)||$expires<$checked->format('Y-m-d')
                ||$expires>$checked->modify('+30 days')->format('Y-m-d'))return false;
        }
        $lock='_ss_integration_evidence_lock_'.$business;
        if(!add_option($lock,'1','','no'))return false;
        try{
            $all=self::all($business);if($all===null||self::current_owner($business)!==$owner)return false;
            $old=$all[$provider]??null;$legacy=null;$history=array();
            if(array_key_exists($provider,$all)&&$old===null)return false;
            if($old!==null){
                if(!is_array($old))return false;
                if(isset($old['evidence_version'])){
                    $last=self::verified_row($old,$business,$provider);
                    if(!$last||$last['owner_id']!==$owner||$last['revision']!==$expected)return false;
                    $history=$old['history'];$legacy=$old['legacy_snapshot'];
                }else{
                    if($expected!==0||!self::legacy_ok($old)||$old['provider']!==$provider)return false;
                    $legacy=$old;
                }
            }elseif($expected!==0)return false;
            if(count($history)>=self::LIMIT)return false;
            $event=array_merge($base,array('business_id'=>$business,'owner_id'=>$owner,'owner_confirmed'=>$ownership,'expires_on'=>$expires,'evidence_ref'=>$ref,
                'actor'=>(int)get_current_user_id(),'revision'=>$expected+1));
            $event['evidence_fingerprint']=self::fingerprint($event);
            if(!self::event_valid($event,$business,$provider,$expected+1))return false;
            if($history&&$event['updated_utc']<end($history)['updated_utc'])return false;
            $history[]=$event;
            $next=$all;$next[$provider]=array_merge($event,array('evidence_version'=>1,'legacy_snapshot'=>$legacy,'history'=>$history));
            if(!count(get_post_meta($business,SparkSprint_Integrations::META,false)))return (bool)add_post_meta($business,SparkSprint_Integrations::META,wp_slash($next),true);
            return (bool)update_post_meta($business,SparkSprint_Integrations::META,wp_slash($next),$all);
        }finally{delete_option($lock);}
    }
    public static function ready($event,$now=null) {
        if(!is_array($event)||($event['status']??'')!=='manual_verified'||!self::date_valid($event['expires_on']??null))return false;
        $checked=self::timestamp($event['checked_utc']??null);$now=$now??time();if(!is_int($now))return false;
        return $checked&&$checked->getTimestamp()<=$now&&$checked->getTimestamp()>=$now-30*86400&&gmdate('Y-m-d',$now)<=$event['expires_on'];
    }
    public static function read_client($business,$provider) {
        if(!is_int($business)||!is_string($provider)||!isset(SparkSprint_Integrations::providers()[$provider])||!self::authorized($business))return null;
        $owner=self::current_owner($business);if(!$owner)return null;
        $all=self::all($business);$row=$all[$provider]??null;
        $event=self::verified_row($row,$business,$provider);
        if(!$event||$event['owner_id']!==$owner)return null;
        // Customer-safe view never returns internal evidence locator or staff actor.
        if(!current_user_can('manage_options')){unset($event['evidence_ref'],$event['actor']);}
        return $event;
    }
    public static function client_readiness($business,$provider,$required_scope) {
        $r=self::read_client($business,$provider);
        return $r&&is_string($required_scope)&&$r['scope']===$required_scope&&self::ready($r)?$r:null;
    }
    public static function label($event) {
        if($event['status']==='manual_verified'&&!self::ready($event))return 'Needs reverification (expired or outdated manual evidence)';
        return SparkSprint_Integrations::states()[$event['status']];
    }
    public static function admin_fields($target,$provider,$row) {
        $event=self::verified_row($row,$target,$provider);$owner=self::current_owner($target);
        printf('<input type="hidden" name="connection[revision]" value="%d">',$event['revision']??0);
        if(!$owner){echo '<p><strong>No current unique dedicated customer mapping. Existing records retained; this form cannot save client evidence until mapping is valid.</strong></p>';return;}
        if($event&&$event['owner_id']!==$owner){echo '<p><strong>Original owner changed. Historical evidence retained, customer access revoked. Do not reassign this account record automatically.</strong></p>';return;}
        if(!$event&&$row)echo '<p>Legacy evidence retained; manually review the exact current account before claiming client readiness.</p>';
        if($event)printf('<p>Current evidence: %s · revision %d · expiry %s · <code>%s</code></p>',esc_html(self::label($event)),$event['revision'],esc_html($event['expires_on']??'Not applicable'),esc_html($event['evidence_fingerprint']));
        echo '<p><label><input type="checkbox" name="connection[mapped_confirmed]" value="1" required> I verified this register belongs to the exact currently mapped customer business and original owner.</label></p>';
        echo '<p><label><input type="checkbox" name="connection[owner_confirmed]" value="1"> For manually verified status, I verified the account is client-owned and the exact asset and permission match.</label></p>';
        printf('<p><label>Explicit verification expiry (UTC date, no more than 30 days) <input type="date" name="connection[expires_on]" min="%s" max="%s" value="%s"></label></p>',esc_attr(gmdate('Y-m-d')),esc_attr(gmdate('Y-m-d',time()+30*86400)),esc_attr($event['expires_on']??''));
        printf('<p><label>Actual internal evidence reference (no URL, credential or personal detail) <input maxlength="160" name="connection[evidence_ref]" value="%s"></label></p>',esc_attr($event['evidence_ref']??''));
        echo '<p>For verified status enter the exact provider account identifier without spaces, not a friendly nickname. Expiry and actual evidence reference are required. The customer sees the account ID, status, scope and dates, not this internal evidence reference or actor.</p>';
        if($event){
            echo '<details><summary>Immutable client verification history</summary><ol>';
            foreach($row['history'] as $e)printf('<li>%s · %s · %s · expiry %s · %s UTC · actor #%d · <code>%s</code></li>',esc_html($e['status']),esc_html($e['asset_id']),esc_html($e['scope']),esc_html($e['expires_on']??'none'),esc_html($e['updated_utc']),$e['actor'],esc_html($e['evidence_fingerprint']));
            echo '</ol></details>';
        }
    }
    public static function portal($role) {
        if($role!=='customer')return;$id=self::owner_session();if(!$id||self::current_owner($id)!==(int)get_current_user_id())return;
        echo '<section id="ss-portal-integrations" class="ss-portal__card ss-portal__workspace-card ss-client-integrations" aria-label="Connection readiness"><h2>Your marketing account readiness</h2><p>Manual account ownership and permission evidence only. This is not an API connection, authorization to publish, ad spend, lead retrieval or messaging.</p>';
        $records=array();$ready=0;$all=self::all($id);$owner=(int)get_current_user_id();
        // One canonical metadata fetch and one already-validated owner mapping.
        foreach(SparkSprint_Integrations::providers() as $key=>$provider){
            $r=self::verified_row($all[$key]??null,$id,$key);
            if(!$r||$r['owner_id']!==$owner)continue;
            unset($r['evidence_ref'],$r['actor']);$records[$key]=$r;if(self::ready($r))$ready++;
        }
        printf('<p><strong>%d current manually verified</strong> · %d reviewed records · %d without current customer evidence</p>',$ready,count($records),count(SparkSprint_Integrations::providers())-count($records));
        echo '<div class="ss-integration-table"><table><thead><tr><th>Provider</th><th>Exact account identifier</th><th>Permission scope</th><th>Readiness</th><th>Verified UTC</th><th>Expires UTC</th></tr></thead><tbody>';
        foreach($records as $key=>$r)printf('<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td></tr>',esc_html(SparkSprint_Integrations::providers()[$key][0]),esc_html($r['asset_id']!==''?$r['asset_id']:'Not recorded'),esc_html(self::scopes()[$r['scope']]),esc_html(self::label($r)),esc_html($r['checked_utc']??'Not verified'),esc_html($r['expires_on']??'Not applicable'));
        echo '</tbody></table></div>';if(!$records)echo '<p>No current customer connection evidence has been recorded. Ask your account administrator to review the appropriate asset.</p>';
        echo '</section>';
    }
}
