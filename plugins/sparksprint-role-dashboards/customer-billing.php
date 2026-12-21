<?php
/** Explicitly authorized, read-only views of existing billing records. */
defined('ABSPATH') || exit;
final class SparkSprint_Customer_Billing {
    const INDEX='_ssrd_billing_link';
    static function source($kind,$id) {
        if($kind==='invoice' && class_exists('SparkSprint\\Commerce\\Plugin')){
            $p=get_post($id);
            if(!$p||$p->post_type!=='ss_ledger_version'||$p->post_status!=='private'||$p->post_password!==''||(int)$p->post_parent!==0)return null;
            $root=get_post_meta($id,'_ss_ledger_data',true);
            $versions=get_posts(['post_type'=>'ss_ledger_version','post_status'=>'private','post_parent'=>$id,'numberposts'=>1,'orderby'=>'ID','order'=>'DESC']);
            $v=$versions?$versions[0]:$p;$d=get_post_meta($v->ID,'_ss_ledger_data',true);
            if(!is_array($root)||!is_array($d)||($root['kind']??null)!=='invoice'||($d['kind']??null)!=='invoice'||!is_string($root['reference']??null)||!is_string($root['customer_ref']??null)||($d['reference']??null)!==$root['reference']||($d['customer_ref']??null)!==$root['customer_ref']||!in_array($d['status']??null,['open','closed','void'],true))return null;
            foreach(['total_cents','paid_cents','balance_cents'] as $key)if(!isset($d[$key])||!is_int($d[$key])||$d[$key]<0)return null;
            return ['reference'=>$d['reference'],'customer_ref'=>$d['customer_ref'],'status'=>$d['status'],'amount'=>$d['total_cents'],'paid'=>$d['paid_cents'],'balance'=>$d['balance_cents']];
        }
        if($kind==='subscription'&&class_exists('SparkSprint\\Subscriptions\\Plugin')){
            global $wpdb;$t=$wpdb->prefix.'sparksprint_subscriptions';
            $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d",$id),ARRAY_A);
            if(!$r||!in_array($r['status'],['active','paused','cancelled'],true)||!in_array($r['cycle'],['monthly','quarterly','annual'],true))return null;
            return ['reference'=>$r['reference'],'customer_ref'=>$r['customer_ref'],'status'=>$r['status'],'amount'=>(int)$r['amount_cents'],'plan'=>$r['plan'],'cycle'=>$r['cycle'],'review'=>$r['review_date']];
        }
        return null;
    }
    static function key($kind,$id){return 'ssrd_bill_'.$kind.'_'.$id;}
    static function render_admin() {
        if(!SparkSprint_Dashboard_Users::allowed()||!current_user_can('manage_options'))return;
        echo '<section class="ssrd-card" id="ssrd-billing-admin"><h3>Share customer billing records</h3><p>Use the exact invoice root or subscription ID, reference and verified customer business ID. Review the original ledger first. An invoice must not be a draft. Enter business ID 0 to revoke access.</p>';
        if(isset($_GET['ssrd_bill_result'])&&is_string($_GET['ssrd_bill_result'])){ $k=sanitize_key(wp_unslash($_GET['ssrd_bill_result']));echo '<p role="status">'.esc_html($k==='saved'?'Billing permission saved.':'Billing permission was not changed.').'</p>'; }
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ssrd_billing_share">';wp_nonce_field('ssrd_billing_share');
        echo '<div class="ssrd-grid"><label>Record type<select name="kind"><option value="invoice">Invoice</option><option value="subscription">Subscription</option></select></label><label>Source record ID<input required type="number" min="1" name="record"></label><label>Exact record reference<input required name="reference" maxlength="80"></label><label>Customer business ID<input required type="number" min="0" name="business"></label></div><p><label><input type="checkbox" required name="confirm" value="1"> I verified this record belongs to the selected customer, or intend to revoke its sharing.</label></p><button type="submit">Save billing permission</button></form></section>';
    }
    static function share() {
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!SparkSprint_Dashboard_Users::allowed()||!current_user_can('manage_options'))wp_die('Access denied','',['response'=>403]);
        check_admin_referer('ssrd_billing_share');
        $kind=SparkSprint_Dashboard_Users::field('kind');$raw=SparkSprint_Dashboard_Users::field('record');$br=SparkSprint_Dashboard_Users::field('business');$ref=SparkSprint_Dashboard_Users::field('reference');
        if(!in_array($kind,['invoice','subscription'],true)||!preg_match('/^[1-9][0-9]*$/D',$raw)||!preg_match('/^(0|[1-9][0-9]*)$/D',$br)||SparkSprint_Dashboard_Users::field('confirm')!=='1')self::redirect('invalid');
        $id=(int)$raw;$business=(int)$br;$data=self::source($kind,$id);
        if(!$data||$data['reference']!==$ref)self::redirect('invalid');
        $key=self::key($kind,$id);$old=get_option($key,null);
        if($business===0){delete_option($key);if(is_array($old)&&isset($old['business']))delete_post_meta((int)$old['business'],self::INDEX,$key);self::redirect('saved');}
        if(!class_exists('SparkSprint_Customers'))self::redirect('invalid');
        $p=get_post($business);$uid=SparkSprint_Customers::exact_assigned_user($business);$u=$uid?get_user_by('id',$uid):null;
        if(!$p||$p->post_type!==SparkSprint_Customers::POST_TYPE||!in_array($p->post_status,['private','publish'],true)||!$u||SparkSprint_Portal::role($u)!=='customer'||array_map('intval',SparkSprint_Customers::assigned_ids($uid,['private','publish'],2))!==[$business])self::redirect('invalid');
        if(is_array($old)&&($old['business']??null)!==$business)self::redirect('invalid'); // Revoke before reassigning.
        $grant=['kind'=>$kind,'id'=>$id,'user'=>$uid,'business'=>$business,'reference'=>$ref,'customer_ref'=>$data['customer_ref']];
        update_option($key,$grant,false);
        if(get_option($key)!==$grant)self::redirect('invalid');
        if(!in_array($key,get_post_meta($business,self::INDEX,false),true))add_post_meta($business,self::INDEX,$key);
        if(!in_array($key,get_post_meta($business,self::INDEX,false),true)) {delete_option($key);self::redirect('invalid');}
        self::redirect('saved');
    }
    static function redirect($result){wp_safe_redirect(add_query_arg('ssrd_bill_result',$result,SparkSprint_Portal::url()).'#ssrd-billing-admin',303);exit;}
    static function amount($cents){return 'CAD '.number_format($cents/100,2,'.',',');}
    static function render_customer(){
        $owner=SparkSprint_Customer_Projects::owner();if(!$owner)return;
        $keys=array_unique(get_post_meta($owner['business'],self::INDEX,false));
        echo '<section class="ssrd-card" id="ssrd-billing"><h3>My invoices and subscriptions</h3><p>Read-only records explicitly shared by your administrator. No payment is collected here.</p><div class="ssrd-table-wrap"><table class="ssrd-table"><thead><tr><th>Reference</th><th>Type</th><th>Amount</th><th>Status / details</th></tr></thead><tbody>';
        $count=0;
        foreach(array_slice($keys,0,100) as $key){
            if(!is_string($key)||!preg_match('/^ssrd_bill_(invoice|subscription)_([1-9][0-9]*)$/D',$key,$m))continue;
            $g=get_option($key,null);
            if(!is_array($g)||($g['user']??null)!==$owner['user']||($g['business']??null)!==$owner['business']||($g['kind']??null)!==$m[1]||($g['id']??null)!==(int)$m[2])continue;
            $d=self::source($m[1],(int)$m[2]);if(!$d||$d['reference']!==($g['reference']??null)||$d['customer_ref']!==($g['customer_ref']??null))continue;
            $detail=$d['status'].($m[1]==='invoice'?' · Balance: '.self::amount($d['balance']):' · '.$d['plan'].' / '.$d['cycle'].' · Review: '.$d['review']);
            echo '<tr><th scope="row">'.esc_html($d['reference']).'</th><td>'.esc_html(ucfirst($m[1])).'</td><td>'.esc_html(self::amount($d['amount'])).'</td><td>'.esc_html($detail).'</td></tr>';$count++;
        }
        if(!$count)echo '<tr><td colspan="4">No authorized billing records in this view.</td></tr>';
        echo '</tbody></table></div></section>';
    }
}
add_action('admin_post_ssrd_billing_share',[SparkSprint_Customer_Billing::class,'share']);
