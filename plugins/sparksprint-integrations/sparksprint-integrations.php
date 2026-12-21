<?php
/**
 * Plugin Name: SparkSprint Social Media Integration Manager
 * Description: Private agency/customer marketing account connection registry and authorized provider onboarding workflow.
 * Version: 0.2.0
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 */
defined('ABSPATH') || exit;
require_once __DIR__.'/client-evidence.php';

final class SparkSprint_Integrations {
    const CAP='manage_options';
    const PAGE='sparksprint-integrations';
    const AGENCY='sparksprint_integrations_agency_v1';
    const META='_sparksprint_integrations_v1';
    const TYPE='ss_customer_business';

    static function providers() {
        return array(
            'meta'=>array('Meta Business Suite','https://business.facebook.com/','Invite SparkSprint as an authorized partner; select only the approved business assets.'),
            'facebook'=>array('Facebook Page','https://business.facebook.com/','Assign Page access through Business Suite; confirm the correct business Page.'),
            'instagram'=>array('Instagram Business','https://business.facebook.com/','Connect the professional Instagram account to the correct business portfolio.'),
            'meta_ads'=>array('Meta Ads','https://business.facebook.com/adsmanager/','Grant access to the client-owned ad account. Keep spend paused until budget is approved.'),
            'meta_leads'=>array('Meta Lead Forms','https://business.facebook.com/','Verify lead access and CRM consent; test with synthetic leads before enabling sync.'),
            'meta_pixel'=>array('Meta Pixel / Dataset','https://business.facebook.com/events_manager/','Review consent controls, allowed pages and conversion events; avoid personal information.'),
            'tiktok'=>array('TikTok Business Center','https://business.tiktok.com/','Use business partner access for authorized profile and assets.'),
            'tiktok_ads'=>array('TikTok Ads','https://ads.tiktok.com/','Verify the client-owned ad account, permissions, and approved budget.'),
            'linkedin'=>array('LinkedIn Company Page','https://www.linkedin.com/','Grant the appropriate Page role only.'),
            'linkedin_ads'=>array('LinkedIn Campaign Manager','https://www.linkedin.com/campaignmanager/','Confirm separately authorized ad account and budget.'),
            'youtube'=>array('YouTube Studio','https://studio.youtube.com/','Invite an appropriate channel manager; do not share passwords.'),
            'google_analytics'=>array('Google Analytics 4','https://analytics.google.com/','Select the existing property and stream; validate consent and real-time collection.'),
            'google_search'=>array('Google Search Console','https://search.google.com/search-console/','Verify ownership/authorized access to the correct website property.'),
            'bing_webmaster'=>array('Bing Webmaster Tools','https://www.bing.com/webmasters/','Verify the correct site and authorized reporting access; confirm imported sitemap status separately.'),
            'google_tags'=>array('Google Tag Manager','https://tagmanager.google.com/','Verify authorized container access and correct site; avoid duplicate tag sources.'),
            'google_business'=>array('Google Business Profile','https://business.google.com/','The business owner grants manager access to the correct location.'),
            'google_ads'=>array('Google Ads','https://ads.google.com/','Link the client-owned Ads account via agency manager access; no paid campaign without approval.'),
            'pinterest'=>array('Pinterest Business','https://business.pinterest.com/','Verify account and partner permissions if applicable.'),
            'x'=>array('X profile','https://x.com/','Verify authorized access to the exact client-owned profile and native organic posting permissions; never share credentials.'),
            'threads'=>array('Threads profile','https://www.threads.com/','Verify the exact client-owned profile, approved access and native organic posting permissions; business portfolio access alone is not proof.'),
            'whatsapp'=>array('WhatsApp Business','https://business.facebook.com/','Verify approved business account and sender before any messaging; obtain channel permissions.'),
        );
    }
    static function states(){
        return array('not_started'=>'Not started','requested'=>'Access requested by owner','authorized'=>'Authorized, not checked','manual_verified'=>'Access manually verified','needs_review'=>'Needs review / expired','revoked'=>'Access revoked','not_applicable'=>'Not applicable');
    }
    static function boot(){
        SparkSprint_Integration_Evidence::boot();
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_post_ss_integration_save',array(__CLASS__,'save'));
    }
    static function menu(){
        add_menu_page('SparkSprint Social Integrations','SS Integrations',self::CAP,self::PAGE,array(__CLASS__,'screen'),'dashicons-share');
    }
    static function target($raw){
        if (!is_string($raw) && !is_int($raw)) return false;
        if ((string)$raw==='0') return 0;
        if (!preg_match('/^[1-9][0-9]{0,10}$/D',(string)$raw)) return false;
        $id=filter_var($raw,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)));
        if (!$id) return false;
        $post=get_post($id);
        if (!$post || $post->post_type!==self::TYPE || !in_array($post->post_status,array('publish','private','draft','pending'),true)) return false;
        return $id;
    }
    static function normalize($in){
        if (!is_array($in)) return false;
        $provider=$in['provider']??'';
        $status=$in['status']??'';
        if(!is_string($provider)||!isset(self::providers()[$provider])||!is_string($status)||!isset(self::states()[$status]))return false;
        $id=$in['asset_id']??'';
        if(!is_string($id))return false;
        $id=trim($id);
        // Accept only simple business asset references; never credentials, URLs or authorization codes.
        if($id!==''&&!preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._:-]{0,99}$/D',$id))return false;
        if(strpos($id,'Bearer ')===0 || strpos($id,'EAAB')===0 || strpos($id,'ya29.')===0)return false;
        $scope=$in['scope']??'';
        if(!is_string($scope)||!in_array($scope,array('none','read_only','content','lead_access','ads_management','business_manager'),true))return false;
        $confirmed=isset($in['confirmed']) && $in['confirmed']==='1';
        if($status==='manual_verified'&&(!$confirmed||$id===''||$scope==='none'))return false;
        if(in_array($status,array('revoked','not_started','not_applicable'),true)){$id='';$scope='none';$confirmed=false;}
        return array('provider'=>$provider,'status'=>$status,'asset_id'=>$id,'scope'=>$scope,'manually_verified'=>$status==='manual_verified','checked_utc'=>$status==='manual_verified'?gmdate('c'):null,'updated_utc'=>gmdate('c'));
    }
    static function records($target){
        $r=$target===0?get_option(self::AGENCY,array()):get_post_meta($target,self::META,true);
        return is_array($r)?$r:array();
    }
    static function save(){
        if(!current_user_can(self::CAP))wp_die('Access denied.','',array('response'=>403));
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('POST required.','',array('response'=>405));
        check_admin_referer('ss_integration_save');
        $target=self::target(isset($_POST['target'])&&is_string($_POST['target'])?wp_unslash($_POST['target']):'');
        $in=isset($_POST['connection'])&&is_array($_POST['connection'])?wp_unslash($_POST['connection']):array();
        $record=self::normalize($in);
        if($target===false||!$record)wp_die('Invalid target, platform, permission or verification attestation.','',array('response'=>400));
        if($target===0){
            $all=self::records($target);$all[$record['provider']]=$record;update_option(self::AGENCY,$all,false);
        }else{
            $rev=$in['revision']??'';
            if(!is_string($rev)||!preg_match('/^(?:0|[1-9][0-9]{0,7})$/D',$rev)||!SparkSprint_Integration_Evidence::save_client($target,$in,(int)$rev))
                wp_die('Exact client evidence was not saved. Verify mapping, provider scope, identifier, expiry, evidence and current revision.','',array('response'=>400));
        }
        wp_safe_redirect(admin_url('admin.php?page='.self::PAGE.'&target='.$target.'&saved=1'));exit;
    }
    static function client_readiness($business,$provider,$required_scope){
        return SparkSprint_Integration_Evidence::client_readiness($business,$provider,$required_scope);
    }
    static function state_label($record){
        if(is_array($record)&&isset($record['evidence_version'],$record['business_id'],$record['provider'])){
            $v=SparkSprint_Integration_Evidence::verified_row($record,$record['business_id'],$record['provider']);
            if(!$v)return 'Needs review (invalid client evidence)';
            if(SparkSprint_Integration_Evidence::current_owner($record['business_id'])!==$v['owner_id'])return 'Needs review (customer owner changed)';
            return SparkSprint_Integration_Evidence::label($v);
        }
        $key=$record['status']??'not_started';
        if(!isset(self::states()[$key]))$key='not_started';
        if($key==='manual_verified'){
            $t=isset($record['checked_utc'])&&is_string($record['checked_utc'])?strtotime($record['checked_utc']):false;
            if(!$t || $t < time()-30*DAY_IN_SECONDS)return 'Needs reverification (older than 30 days)';
        }
        return self::states()[$key];
    }
    static function screen(){
        if(!current_user_can(self::CAP))wp_die('Access denied.','',array('response'=>403));
        $target=self::target(isset($_GET['target'])&&is_string($_GET['target'])?wp_unslash($_GET['target']):'0');
        if($target===false)wp_die('Unknown customer business.','',array('response'=>404));
        echo '<div class="wrap"><h1>SparkSprint Social Media Integration Manager</h1><p>Set up and verify agency and client-owned accounts with authorized provider access. No credentials, OAuth tokens, posting, lead retrieval or advertising activation are performed by this version. Manually verified is not equivalent to an API connection.</p>';
        echo '<form method="get"><input type="hidden" name="page" value="'.esc_attr(self::PAGE).'"><label>Manage account set <select name="target"><option value="0" '.selected($target,0,false).'>SparkSprint agency</option>';
        if(post_type_exists(self::TYPE)){
            $customers=get_posts(array('post_type'=>self::TYPE,'post_status'=>array('publish','private','draft','pending'),'numberposts'=>200,'orderby'=>'title','order'=>'ASC','suppress_filters'=>true));
            foreach($customers as $p)printf('<option value="%d" %s>%s</option>',(int)$p->ID,selected($target,$p->ID,false),esc_html(get_the_title($p)));
        }
        echo '</select></label> ';submit_button('Open account set','secondary','submit',false);echo '</form>';
        if($target!==0)printf('<h2>Customer: %s</h2>',esc_html(get_the_title($target)));else echo '<h2>Agency accounts</h2>';
        $records=self::records($target);
        $scopes=array('none'=>'Not confirmed','read_only'=>'Read-only reporting','content'=>'Content management','lead_access'=>'Authorized lead access','ads_management'=>'Ads management (no spend approval)','business_manager'=>'Business manager access');
        foreach(self::providers() as $key=>$p){
            $row=$records[$key]??array();if(!is_array($row))$row=array();
            $label=$target!==0&&$row&&!isset($row['evidence_version'])?'Legacy status only (current owner and expiry not reviewed)':self::state_label($row);
            printf('<details style="background:white;border:1px solid #ccd0d4;padding:12px;margin:8px 0"><summary><strong>%s</strong> — %s</summary><p>%s</p><p><a href="%s" target="_blank" rel="noopener noreferrer">Open authorized provider setup ↗</a></p>',esc_html($p[0]),esc_html($label),esc_html($p[2]),esc_url($p[1]));
            echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_integration_save"><input type="hidden" name="target" value="'.esc_attr((string)$target).'"><input type="hidden" name="connection[provider]" value="'.esc_attr($key).'">';
            wp_nonce_field('ss_integration_save');
            echo '<p><label>Connection status <select name="connection[status]">';
            foreach(self::states() as $st=>$label)printf('<option value="%s" %s>%s</option>',esc_attr($st),selected($row['status']??'not_started',$st,false),esc_html($label));
            echo '</select></label></p>';
            printf('<p><label>Business asset ID or short account label <input name="connection[asset_id]" maxlength="100" value="%s"></label> (no passwords, access tokens, email addresses or personal data)</p>',esc_attr($row['asset_id']??''));
            echo '<p><label>Approved permission scope <select name="connection[scope]">';
            foreach($scopes as $s=>$label){if($target!==0&&$s!=='none'&&!in_array($s,SparkSprint_Integration_Evidence::provider_scopes($key),true))continue;printf('<option value="%s" %s>%s</option>',esc_attr($s),selected($row['scope']??'none',$s,false),esc_html($label));}
            echo '</select></label></p><p><label><input type="checkbox" name="connection[confirmed]" value="1"> I checked the correct asset, authorized access, and provider permissions directly today.</label></p>';
            if(!empty($row['checked_utc']))printf('<p>Last verified: %s UTC</p>',esc_html($row['checked_utc']));
            if($target!==0) SparkSprint_Integration_Evidence::admin_fields($target,$key,$row);
            submit_button('Save connection record','secondary','submit',false);echo '</form></details>';
        }
        echo '<p>For actual automated account connections, each platform requires its official API authorization and applicable app registration/review. Keep client assets separate and obtain explicit permission before syncing lead data, publishing content or spending.</p></div>';
    }
}
SparkSprint_Integrations::boot();
