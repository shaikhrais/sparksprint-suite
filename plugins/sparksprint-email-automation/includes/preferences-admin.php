<?php
/** Internal, explicit preference review. No public routes or recipient information. */
defined('ABSPATH') || exit;
final class SparkSprint_Email_Preferences_Admin {
    const ACTION='ss_ea_preference_change';
    const PAGE='ss-email-automation';
    public static function boot() {
        add_action('admin_post_'.self::ACTION,array(__CLASS__,'change'));
    }
    private static function access() { return current_user_can('manage_options'); }
    private static function input($source,$key) {
        return isset($source[$key])&&is_string($source[$key])?wp_unslash($source[$key]):'';
    }
    private static function id($raw) { return preg_match('/^[1-9][0-9]{0,17}$/D',$raw)?(int)$raw:0; }
    private static function purpose($raw,$global=false) {
        return is_string($raw)&&($global&&$raw==='global'||preg_match('/^(marketing|inquiry_reply|marketing:[a-z0-9][a-z0-9_-]{0,39})$/D',$raw)===1);
    }
    private static function nonce($id,$purpose,$decision) {return self::ACTION.'_'.$id.'_'.$purpose.'_'.$decision;}
    private static function url($args=array()) {
        return add_query_arg(array_merge(array('page'=>self::PAGE,'workspace'=>'preferences'),$args),admin_url('admin.php'));
    }
    private static function redirect($id,$purpose,$result) {
        wp_safe_redirect(self::url(array('lead_id'=>$id,'purpose'=>$purpose,'result'=>$result)),303);
        exit;
    }
    public static function change() {
        if (!self::access()) wp_die('Access denied.','',array('response'=>403));
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_die('POST required.','',array('response'=>405));
        $id=self::id(self::input($_POST,'lead_id'));
        $purpose=self::input($_POST,'purpose');$decision=self::input($_POST,'decision');
        if (!$id||!self::purpose($purpose,true)||!in_array($decision,array('grant','revoke'),true))
            wp_die('Invalid preference change.','',array('response'=>400));
        check_admin_referer(self::nonce($id,$purpose,$decision));
        if (self::input($_POST,'confirm')!=='1') self::redirect($id,$purpose,'confirmation_required');
        if ($decision==='grant') {
            if (!defined('SparkSprint_Leads::CONSENT_VERSION')) self::redirect($id,$purpose,'unavailable');
            $result=SparkSprint_Email_Preferences_Store::append_verified_crm_grant($id,$purpose,SparkSprint_Leads::CONSENT_VERSION,self::input($_POST,'evidence_digest'));
        } else {
            $result=SparkSprint_Email_Preferences_Store::append_revocation($id,$purpose,self::input($_POST,'reason'));
        }
        self::redirect($id,$purpose,is_wp_error($result)?'blocked':$result['status']);
    }
    private static function change_form($id,$purpose,$decision,$evidence=null) {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="card card-body mb-3">';
        wp_nonce_field(self::nonce($id,$purpose,$decision));
        foreach(array('action'=>self::ACTION,'lead_id'=>(string)$id,'purpose'=>$purpose,'decision'=>$decision) as $key=>$value)
            echo '<input type="hidden" name="'.esc_attr($key).'" value="'.esc_attr($value).'">';
        if ($decision==='grant') {
            echo '<h3 class="card-title">Record existing CRM permission</h3><p>This is not a new consent grant. Only exact, existing, affirmative CRM evidence can be recorded.</p>';
            echo '<p>CRM evidence timestamp (UTC): '.esc_html($evidence['evidence_at']).'<br>Consent version: '.esc_html($evidence['consent_version']).'</p>';
            echo '<input type="hidden" name="evidence_digest" value="'.esc_attr($evidence['evidence_digest']).'">';
            $confirm='I reviewed the verified CRM evidence for this purpose.';
            $button='Record verified evidence';
        } else {
            echo '<h3 class="card-title">'.($purpose==='global'?'Global opt-out (permanent)':'Withdraw this purpose').'</h3>';
            echo '<label class="form-label">Reason<select class="form-select" name="reason" required><option value="">Choose reason</option><option value="withdrawal">Withdrawal request</option><option value="complaint">Complaint</option><option value="conservative">Conservative suppression</option></select></label>';
            $confirm=$purpose==='global'?'I understand this permanently blocks all marketing and inquiry previews for this CRM lead.':'I confirm withdrawal of this preference.';
            $button=$purpose==='global'?'Record global opt-out':'Record withdrawal';
        }
        echo '<label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="confirm" value="1" required> <span class="form-check-label">'.esc_html($confirm).'</span></label>';
        echo '<button class="btn '.($decision==='revoke'?'btn-outline-danger':'btn-primary').'" type="submit">'.esc_html($button).'</button></form>';
    }
    public static function screen() {
        if (!self::access()) wp_die('Access denied.','',array('response'=>403));
        $id=self::id(self::input($_GET,'lead_id'));
        $purpose=self::input($_GET,'purpose');
        if ($purpose==='') $purpose='marketing';
        echo '<div class="wrap"><h1>Consent &amp; preferences</h1><p>Review an existing CRM lead by its internal ID. No recipient address is loaded or displayed. Missing or uncertain evidence blocks preview.</p>';
        $notices=array('recorded'=>'Preference evidence recorded.','already_recorded'=>'This evidence was already recorded.','blocked'=>'No change: verified evidence or storage is unavailable.','confirmation_required'=>'Review and confirm before submitting.','unavailable'=>'CRM consent version unavailable.');
        $notice=self::input($_GET,'result');
        if(isset($notices[$notice])) echo '<p role="status">'.esc_html($notices[$notice]).'</p>';
        echo '<form method="get" action="'.esc_url(admin_url('admin.php')).'" class="card card-body mb-3">';
        echo '<input type="hidden" name="page" value="'.esc_attr(self::PAGE).'"><input type="hidden" name="workspace" value="preferences">';
        echo '<label class="form-label">Internal CRM lead ID<input class="form-control" type="number" min="1" name="lead_id" value="'.esc_attr($id?:'').'" required></label>';
        echo '<label class="form-label">Purpose<input class="form-control" name="purpose" value="'.esc_attr(self::purpose($purpose)?$purpose:'marketing').'" maxlength="50" required><small>marketing, inquiry_reply or marketing:topic-slug</small></label><button class="btn btn-primary" type="submit">Review lead</button></form>';
        if ($id&&self::purpose($purpose,true)&&defined('SparkSprint_Leads::CONSENT_VERSION')) {
            $version=SparkSprint_Leads::CONSENT_VERSION;
            $review=$purpose==='global'?'marketing':$purpose;
            $snapshot=SparkSprint_Email_Preferences_Store::read_snapshot($id,$review,$version,time());
            if (is_wp_error($snapshot)) echo '<p>CRM lead or preference ledger unavailable. No changes can be made here.</p>';
            else {
                $granted=($snapshot[$review==='inquiry_reply'?'reply_consent':'marketing']??0)===1;
                $active=$granted&&($snapshot['optout']??1)===0&&($snapshot['suppressed']??true)===false;
                echo '<div class="card card-body mb-3"><h3 class="card-title">Verified lead #'.esc_html((string)$id).'</h3><p>Purpose: '.esc_html($review).'<br>Preview status: '.($active?'Permission evidence present':'Blocked or evidence missing').'<br>Global opt-out: '.(($snapshot['optout']??1)===0?'Not recorded':'Blocked').'<br>Notification suppression: '.(($snapshot['suppressed']??true)===false?'Clear':'Blocked or unknown').'</p></div>';
                $evidence=SparkSprint_Email_Preferences_Store::verified_crm_evidence($id,$review,$version,time());
                if ($purpose!=='global'&&!is_wp_error($evidence)&&($snapshot['optout']??1)===0&&($snapshot['suppressed']??true)===false) self::change_form($id,$review,'grant',$evidence);
                if ($purpose!=='global') self::change_form($id,$review,'revoke');
                if (($snapshot['optout']??1)===0) self::change_form($id,'global','revoke');
            }
        }
        echo '<p>Topic-specific permission cannot be granted until an explicit topic-consent source is verified. This workspace does not send mail or enable delivery.</p></div>';
    }
}
