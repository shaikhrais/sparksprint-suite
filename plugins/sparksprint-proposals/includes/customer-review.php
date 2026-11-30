<?php
namespace SparkSprint\Proposals;
/** Explicit share and review of an exact private quotation version; not a signature or payment. */
defined('ABSPATH') || exit;

final class CustomerReview {
    const KEY='_ss_proposal_customer_review';
    const PAGE='sparksprint-proposal-review';
    public static function boot(): void {
        add_action('admin_menu',[self::class,'menu'],30);
        add_action('admin_post_ss_quote_share',[self::class,'share']);
        add_action('admin_post_ss_quote_decide',[self::class,'decide']);
        add_action('sparksprint_portal_dashboard',[self::class,'portal']);
    }
    private static function input(string $key): string {
        return isset($_POST[$key])&&is_string($_POST[$key])?trim(wp_unslash($_POST[$key])):'';
    }
    private static function id(string $key): int {
        $v=self::input($key);
        return preg_match('/^[1-9][0-9]{0,9}$/D',$v)?(int)$v:0;
    }
    private static function quote(int $id): ?array {
        $p=get_post($id);
        if(!$p||$p->post_type!=='ss_quote_version'||$p->post_status!=='private'||$p->post_password!=='')return null;
        $values=get_post_meta($id,'_ss_proposal',false);
        $d=count($values)===1?$values[0]:null;
        if(!is_array($d)||!isset($d['version'],$d['title'],$d['scope'],$d['total_cents'],$d['tax_cents'],$d['subtotal_cents'])||!is_int($d['version']))return null;
        return $d;
    }
    private static function current(int $id): bool {
        $p=get_post($id);if(!$p||!self::quote($id))return false;
        $root=(int)($p->post_parent?:$id);
        $children=get_posts(['post_type'=>'ss_quote_version','post_status'=>'private','post_parent'=>$root,'numberposts'=>1,'orderby'=>'ID','order'=>'DESC','fields'=>'ids','suppress_filters'=>true]);
        return (int)($children[0]??$root)===$id;
    }
    private static function mapping(int $business): ?array {
        if(!class_exists('SparkSprint_Customers')||!class_exists('SparkSprint_Portal'))return null;
        $p=get_post($business);
        if(!$p||$p->post_type!==\SparkSprint_Customers::POST_TYPE||!in_array($p->post_status,['private','publish'],true)||$p->post_password!=='')return null;
        $uid=\SparkSprint_Customers::exact_assigned_user($business);
        $u=$uid?get_user_by('id',$uid):false;
        if(!$u||\SparkSprint_Portal::role($u)!=='customer'||array_map('intval',\SparkSprint_Customers::assigned_ids($uid,['private','publish'],2))!==[$business])return null;
        return ['business'=>$business,'user'=>(int)$uid];
    }
    private static function own(): ?array {
        if(!is_user_logged_in()||!class_exists('SparkSprint_Customer_Projects'))return null;
        $owner=\SparkSprint_Customer_Projects::owner();
        return is_array($owner)?self::mapping((int)$owner['business']):null;
    }
    private static function state(int $id): ?array {
        $values=get_post_meta($id,self::KEY,false);
        return count($values)===1&&is_array($values[0])?$values[0]:null;
    }
    private static function digest(array $quote): string {return hash('sha256',serialize($quote));}
    private static function valid(int $id,array $s,array $owner): bool {
        $d=self::quote($id);
        return $d&&self::current($id)&&($s['owner']??null)===$owner&&($s['digest']??null)===self::digest($d)&&($s['expires']??0)>=time();
    }
    /** Owner-only sales milestone evidence; a reviewed proposal is still non-binding.
     * An expired previously reviewed version remains historical evidence only while it is current and not revoked. */
    public static function sales_review(int $id,int $business): ?array {
        if(!current_user_can('manage_options')||!($owner=self::mapping($business)))return null;
        $d=self::quote($id);$s=self::state($id);
        if(!$d||!$s||!self::current($id)||($d['status']??null)!=='approved'||($s['owner']??null)!==$owner
            ||($s['digest']??null)!==self::digest($d)||!in_array($s['decision']??null,['pending','reviewed','revision_requested','revoked'],true)
            ||!is_int($s['expires']??null))return null;
        $state=$s['decision'];
        if($state==='reviewed'&&((int)($s['decided_by']??0)!==$owner['user']||!is_int($s['decided_at']??null)
            ||$s['decided_at']<($s['shared_at']??PHP_INT_MAX)||$s['decided_at']>$s['expires']))return null;
        if($state==='pending'&&$s['expires']<time())$state='expired';
        if(!is_int($d['total_cents']??null)||$d['total_cents']<0)return null;
        return ['state'=>$state,'digest'=>$s['digest'],'total_cents'=>$d['total_cents']];
    }
    private static function fail(string $text,int $code=400): void {wp_die(esc_html($text),'Proposal review',['response'=>$code]);}
    static function menu(): void {
        add_submenu_page('sparksprint-proposals','Customer proposal review','Customer proposal review','manage_options',self::PAGE,[self::class,'admin']);
    }
    static function admin(): void {
        if(!current_user_can('manage_options'))self::fail('Access denied.',403);
        echo '<div class="wrap"><h1>Customer proposal review</h1><p>Share only a customer-safe, internally approved exact version. Review is non-binding, not a payment, signature or contract.</p>';
        $quotes=get_posts(['post_type'=>'ss_quote_version','post_status'=>'private','numberposts'=>50,'orderby'=>'ID','order'=>'DESC']);
        echo '<table class="widefat striped"><thead><tr><th>Quote</th><th>Review</th><th>Share or revoke</th></tr></thead><tbody>';
        foreach($quotes as $p){
            $id=(int)$p->ID;$d=self::quote($id);if(!$d)continue;
            $s=self::state($id);
            echo '<tr><th>'.esc_html($d['title'].' / v'.$d['version'].' (#'.$id.')').'</th><td>'.esc_html($s['decision']??'Not shared');
            if($s)echo '<br>'.esc_html('Business '.$s['owner']['business'].' · Expires '.gmdate('Y-m-d H:i',$s['expires']).' UTC').'<br>'.esc_html($s['comment']??'');
            echo '</td><td>';
            if(self::current($id)&&($d['status']??'')==='approved'&&!$s){
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_quote_share"><input type="hidden" name="quote" value="'.esc_attr((string)$id).'">';
                wp_nonce_field('ss_quote_share_'.$id);
                echo '<label>Customer business ID <input type="number" name="business" min="1" required></label><label> Valid days <input type="number" name="days" min="1" max="90" value="14" required></label><p><label><input type="checkbox" name="confirm" value="1" required> I reviewed all proposal content for this specific customer.</label></p><button class="button button-primary" name="operation" value="share">Share exact version</button></form>';
            }
            if($s&&($s['decision']??'')!=='revoked'){
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_quote_share"><input type="hidden" name="quote" value="'.esc_attr((string)$id).'">';
                wp_nonce_field('ss_quote_share_'.$id);
                echo '<button class="button" name="operation" value="revoke">Revoke visibility</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    static function share(): void {
        if(!current_user_can('manage_options'))self::fail('Access denied.',403);
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')self::fail('POST required.',405);
        $id=self::id('quote');check_admin_referer('ss_quote_share_'.$id);
        $d=self::quote($id);if(!$d)self::fail('Quote not found.',404);
        $op=self::input('operation');$old=self::state($id);
        if($op==='revoke'&&$old&&($old['decision']??'')!=='revoked'){
            $next=$old;$next['prior_decision']=$old['decision'];$next['decision']='revoked';$next['revoked_at']=time();$next['revoked_by']=get_current_user_id();
            if(!update_post_meta($id,self::KEY,wp_slash($next),$old))self::fail('State changed; reload.',409);
        }elseif($op==='share'&&!$old&&self::current($id)&&($d['status']??'')==='approved'&&self::input('confirm')==='1'){
            $owner=self::mapping(self::id('business'));$days=self::id('days');
            if(!$owner||$days<1||$days>90)self::fail('Choose a valid mapped business and expiration.');
            $next=['owner'=>$owner,'digest'=>self::digest($d),'expires'=>time()+$days*86400,'decision'=>'pending','shared_at'=>time(),'shared_by'=>get_current_user_id()];
            if(!add_post_meta($id,self::KEY,wp_slash($next),true))self::fail('Already shared; reload.',409);
        }else self::fail('Share action unavailable. Create a new approved version if needed.');
        wp_safe_redirect(admin_url('admin.php?page='.self::PAGE));exit;
    }
    static function decide(): void {
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')self::fail('POST required.',405);
        $owner=self::own();if(!$owner)self::fail('Access denied.',403);
        $id=self::id('quote');check_admin_referer('ss_quote_decide_'.$id);
        $s=self::state($id);
        if(!$s||!self::valid($id,$s,$owner)||($s['decision']??null)!=='pending')self::fail('Proposal unavailable or changed.',403);
        $decision=self::input('decision');if(!in_array($decision,['reviewed','revision_requested'],true)||self::input('confirm')!=='1')self::fail('Choose and confirm the review decision.');
        $comment=sanitize_textarea_field(self::input('comment'));
        if(strlen($comment)>1000||($decision==='revision_requested'&&$comment===''))self::fail('Describe the requested changes in up to 1,000 bytes.');
        $next=$s;$next['decision']=$decision;$next['comment']=$comment;$next['decided_at']=time();$next['decided_by']=$owner['user'];
        if(!update_post_meta($id,self::KEY,wp_slash($next),$s))self::fail('Review already changed; reload.',409);
        wp_safe_redirect(add_query_arg('ss_portal','1',home_url('/')));exit;
    }
    static function portal(string $role): void {
        if($role!=='customer'||!($owner=self::own()))return;
        echo '<section class="ss-portal__card" id="ss-proposal-review"><h2>My proposal reviews</h2><p>Only currently shared exact versions appear. A review is not a signature, payment or contract.</p>';
        $quotes=get_posts(['post_type'=>'ss_quote_version','post_status'=>'private','numberposts'=>100,'meta_key'=>self::KEY,'orderby'=>'ID','order'=>'DESC']);
        $n=0;
        foreach($quotes as $p){
            $id=(int)$p->ID;$s=self::state($id);
            if(!$s||!self::valid($id,$s,$owner)||($s['decision']??'')==='revoked')continue;
            $d=self::quote($id);$n++;
            echo '<article><h3>'.esc_html($d['title']).'</h3><p>Version '.esc_html((string)$d['version']).' · CAD $'.esc_html(Quote::decimal((int)$d['total_cents'])).'</p><p style="white-space:pre-wrap">'.esc_html($d['scope']).'</p>';
            foreach(['item_text'=>'Itemized fees','milestones'=>'Milestones','ongoing'=>'Optional recurring fees','assumptions'=>'Assumptions and exclusions'] as $key=>$label)if(!empty($d[$key]))echo '<h4>'.esc_html($label).'</h4><p style="white-space:pre-wrap">'.esc_html($d[$key]).'</p>';
            echo '<p>Status: '.esc_html($s['decision']).'</p>';
            if($s['decision']==='pending'){
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_quote_decide"><input type="hidden" name="quote" value="'.esc_attr((string)$id).'">';
                wp_nonce_field('ss_quote_decide_'.$id);
                echo '<p><label>Comments <textarea name="comment" maxlength="1000"></textarea></label></p><p><label><input type="checkbox" name="confirm" value="1" required> I understand this is a non-binding review.</label></p><button name="decision" value="reviewed">Reviewed</button> <button name="decision" value="revision_requested">Request revision</button></form>';
            }else echo '<p>'.esc_html($s['comment']??'').'</p>';
            echo '</article>';
        }
        if(!$n)echo '<p>No current shared proposals.</p>';
        echo '</section>';
    }
}
