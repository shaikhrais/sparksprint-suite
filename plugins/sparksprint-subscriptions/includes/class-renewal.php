<?php
namespace SparkSprint\Subscriptions;
defined('ABSPATH') || exit;

/** Customer-safe service review on the existing canonical subscription row; no billing action. */
final class Renewal {
    const ADMIN='ss_subscription_review_admin';
    const CUSTOMER='ss_subscription_review_customer';
    const LIMIT=48;
    public static function boot(): void {
        add_action('admin_post_'.self::ADMIN,[self::class,'admin_action']);
        add_action('admin_post_'.self::CUSTOMER,[self::class,'customer_action']);
        add_action('sparksprint_portal_dashboard',[self::class,'portal']);
        add_action('wp_enqueue_scripts',[self::class,'style']);
        add_action('template_redirect',[self::class,'private_headers'],0);
    }
    public static function style(): void {wp_enqueue_style('ss-subscription-review',plugin_dir_url(dirname(__DIR__).'/sparksprint-subscriptions.php').'assets/renewal.css',[],'0.2.0');}
    public static function private_headers(): void {
        if(is_user_logged_in()){if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);nocache_headers();}
    }
    private static function admin(): bool {return current_user_can('manage_options');}
    private static function customer(): int {
        if(!is_user_logged_in()||self::admin()||!in_array('sparksprint_customer',(array)wp_get_current_user()->roles,true)
            ||!is_callable(['SparkSprint_Customers','current_business_id'])) return 0;
        return (int)\SparkSprint_Customers::current_business_id();
    }
    private static function owner(int $business): int {
        if(!is_callable(['SparkSprint_Customers','exact_assigned_user'])||!is_callable(['SparkSprint_Customers','assigned_ids'])) return 0;
        $p=get_post($business);
        if(!$p||$p->post_type!==\SparkSprint_Customers::POST_TYPE||!in_array($p->post_status,['private','publish'],true)||$p->post_password!=='')return 0;
        $owner=\SparkSprint_Customers::exact_assigned_user($business);
        if(!$owner||!\SparkSprint_Customers::eligible_user($owner)) return 0;
        $ids=\SparkSprint_Customers::assigned_ids($owner,['publish','private'],2);$user=get_user_by('id',$owner);
        return count($ids)===1&&(int)$ids[0]===$business&&$user&&in_array('sparksprint_customer',(array)$user->roles,true)
            &&!user_can($user,'manage_options')&&\SparkSprint_Customers::valid_status(get_post_meta($business,\SparkSprint_Customers::STATUS_META,true))?$owner:0;
    }
    private static function owned($row): bool {
        $business=self::customer();
        return $business>0&&$row&&(int)$row->business_id===$business&&(int)$row->owner_id===(int)get_current_user_id()
            &&self::owner($business)===(int)$row->owner_id;
    }
    private static function current_mapping($row): bool {
        return $row&&(int)$row->business_id>0&&(int)$row->owner_id>0&&self::owner((int)$row->business_id)===(int)$row->owner_id;
    }
    private static function line($v,int $max): ?string {
        if(!is_string($v))return null;$clean=sanitize_textarea_field($v);
        return preg_match('/^.{0,'.$max.'}$/usD',$clean)===1?$clean:null;
    }
    private static function service($row): array {
        return ['plan'=>(string)$row->plan,'amount_cents'=>(int)$row->amount_cents,'cycle'=>(string)$row->cycle,
            'review_date'=>(string)$row->review_date,'service_status'=>(string)$row->status];
    }
    private static function service_valid($s): bool {
        if(!is_array($s)||array_keys($s)!==['plan','amount_cents','cycle','review_date','service_status']||!is_string($s['plan'])||trim($s['plan'])===''||strlen($s['plan'])>120
            ||!is_int($s['amount_cents'])||$s['amount_cents']<0||$s['amount_cents']>99999999||!is_string($s['cycle'])||!isset(Record::CYCLES[$s['cycle']])
            ||!is_string($s['review_date'])||!in_array($s['service_status'],['active','paused'],true))return false;
        try {return Record::date($s['review_date'])===$s['review_date'];}catch(\InvalidArgumentException $e){return false;}
    }
    public static function period($start,$end,$note): ?array {
        if(!is_string($start)||!is_string($end))return null;
        try {Record::date($start);Record::date($end);}catch(\InvalidArgumentException $e){return null;}
        $note=self::line($note,1600);if($start>$end||$note===null||trim($note)==='')return null;
        return ['start'=>$start,'end'=>$end,'note'=>$note];
    }
    private static function fingerprint($row,$review,$service,$period): string {
        return hash('sha256',wp_json_encode(['subscription'=>(int)$row->id,'business'=>(int)$row->business_id,'owner'=>(int)$row->owner_id,
            'review'=>$review,'service'=>$service,'period'=>$period]));
    }
    private static function ledger($row): ?array {
        if(!$row)return null;
        if($row->renewal_data===null||$row->renewal_data==='') return [];
        if(!is_string($row->renewal_data)||strlen($row->renewal_data)>800000)return null;
        $events=json_decode($row->renewal_data,true);
        if(!is_array($events)||!count($events)||count($events)>self::LIMIT||array_keys($events)!==range(0,count($events)-1)
            ||(int)$row->business_id<1||(int)$row->owner_id<1)return null;
        $prev=null;$confirmed_end='';
        foreach($events as $i=>$e) {
            if(!is_array($e)||($e['sequence']??null)!==$i+1||!is_int($e['review']??null)||$e['review']<1||!is_int($e['actor']??null)||$e['actor']<1
                ||!is_string($e['at']??null)||!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$e['at'])
                ||!self::service_valid($e['service']??null)||!is_array($e['period']??null)
                ||self::period($e['period']['start']??null,$e['period']['end']??null,$e['period']['note']??null)!==$e['period']
                ||($e['fingerprint']??null)!==self::fingerprint($row,$e['review'],$e['service'],$e['period'])
                ||!is_string($e['feedback']??null)||self::line($e['feedback'],1000)!==$e['feedback'])return null;
            $state=$e['state']??'';$role=$e['role']??'';
            if($prev===null){if($state!=='draft'||$role!=='admin'||$e['review']!==1||$e['feedback']!=='')return null;}
            else {
                if($e['at']<$prev['at'])return null;
                if($state==='draft'){
                    if($role!=='admin'||$e['review']!==$prev['review']+1||$e['feedback']!==''||($confirmed_end!==''&&$e['period']['start']<=$confirmed_end))return null;
                }else{
                    if($e['review']!==$prev['review']||$e['fingerprint']!==$prev['fingerprint'])return null;
                    if($state==='review'){if($role!=='admin'||$prev['state']!=='draft'||$e['feedback']!=='')return null;}
                    elseif(in_array($state,['continue','changes','decline'],true)){
                        if($role!=='customer'||$e['actor']!==(int)$row->owner_id||$prev['state']!=='review'||($state==='changes'&&trim($e['feedback'])===''))return null;
                    }elseif($state==='confirmed'){
                        if($role!=='admin'||$prev['state']!=='continue'||trim($e['feedback'])==='')return null;
                        $confirmed_end=$e['period']['end'];
                    }elseif($state==='not_renewing'){
                        if($role!=='admin'||$prev['state']!=='decline'||trim($e['feedback'])==='')return null;
                    }else return null;
                }
            }
            $prev=$e;
        }
        return $events;
    }
    private static function latest(array $events) {return $events?end($events):null;}
    private static function event($row,$events,$review,$service,$period,$state,$role,$feedback=''): array {
        return ['sequence'=>count($events)+1,'review'=>$review,'service'=>$service,'period'=>$period,'state'=>$state,'role'=>$role,
            'actor'=>(int)get_current_user_id(),'at'=>gmdate('Y-m-d H:i:s'),'fingerprint'=>self::fingerprint($row,$review,$service,$period),'feedback'=>$feedback];
    }
    private static function save_events($row,$events,$event): bool {
        if(count($events)>=self::LIMIT||($events&&$event['at']<self::latest($events)['at']))return false;
        $events[]=$event;$json=wp_json_encode($events);if(!is_string($json)||strlen($json)>800000)return false;
        global $wpdb;
        return $wpdb->update(Plugin::table(),['renewal_data'=>$json,'revision'=>(int)$row->revision+1,'updated_at'=>current_time('mysql',true),'updated_by'=>get_current_user_id()],
            ['id'=>(int)$row->id,'revision'=>(int)$row->revision],['%s','%d','%s','%d'],['%d','%d'])===1;
    }
    private static function row(int $id,int $version) {
        if(!Plugin::storage_ready()||$id<1||$version<1)return null;$row=Plugin::find($id);
        return $row&&(int)$row->revision===$version?$row:null;
    }
    public static function bind(int $id,int $version,int $business,bool $confirm): bool {
        if(!self::admin()||!$confirm||$business<1)return false;
        $row=self::row($id,$version);$owner=self::owner($business);
        if(!$row||!$owner||(int)$row->business_id!==0||(int)$row->owner_id!==0||$row->status==='cancelled'||self::ledger($row)!==[])return false;
        global $wpdb;
        return $wpdb->update(Plugin::table(),['business_id'=>$business,'owner_id'=>$owner,'revision'=>$version+1,'updated_at'=>current_time('mysql',true),'updated_by'=>get_current_user_id()],
            ['id'=>$id,'revision'=>$version,'business_id'=>0,'owner_id'=>0],['%d','%d','%d','%s','%d'],['%d','%d','%d','%d'])===1;
    }
    public static function draft(int $id,int $version,$start,$end,$note): bool {
        if(!self::admin())return false;$row=self::row($id,$version);if(!self::current_mapping($row))return false;
        $events=self::ledger($row);$period=self::period($start,$end,$note);$service=self::service($row);
        if($events===null||count($events)>=self::LIMIT-3||!$period||!self::service_valid($service))return false;
        foreach($events as $e) if($e['state']==='confirmed'&&$period['start']<=$e['period']['end'])return false;
        $last=self::latest($events);
        return self::save_events($row,$events,self::event($row,$events,$last?$last['review']+1:1,$service,$period,'draft','admin'));
    }
    public static function submit(int $id,int $version,string $digest): bool {
        if(!self::admin())return false;$row=self::row($id,$version);if(!self::current_mapping($row))return false;
        $events=self::ledger($row);$last=$events?self::latest($events):null;
        if(!$last||count($events)>=self::LIMIT-2||$last['state']!=='draft'||!hash_equals($last['fingerprint'],$digest)||$last['service']!==self::service($row))return false;
        return self::save_events($row,$events,self::event($row,$events,$last['review'],$last['service'],$last['period'],'review','admin'));
    }
    public static function decide(int $id,int $version,string $digest,string $decision,bool $confirm,$feedback): bool {
        $row=self::row($id,$version);if(!self::owned($row)||!in_array($decision,['continue','changes','decline'],true))return false;
        $events=self::ledger($row);$last=$events?self::latest($events):null;$feedback=self::line($feedback,1000);
        if(!$last||count($events)>=self::LIMIT-1||$last['state']!=='review'||!hash_equals($last['fingerprint'],$digest)||$last['service']!==self::service($row)
            ||$feedback===null||($decision==='continue'&&!$confirm)||($decision==='changes'&&trim($feedback)===''))return false;
        return self::save_events($row,$events,self::event($row,$events,$last['review'],$last['service'],$last['period'],$decision,'customer',$feedback));
    }
    public static function finalize(int $id,int $version,string $digest,string $decision,bool $confirm,$evidence): bool {
        if(!self::admin()||!$confirm||!in_array($decision,['confirmed','not_renewing'],true))return false;
        $row=self::row($id,$version);if(!self::current_mapping($row))return false;
        $events=self::ledger($row);$last=$events?self::latest($events):null;$evidence=self::line($evidence,1000);
        if(!$last||!hash_equals($last['fingerprint'],$digest)||$last['service']!==self::service($row)||$evidence===null||trim($evidence)===''
            ||($decision==='confirmed'&&$last['state']!=='continue')||($decision==='not_renewing'&&$last['state']!=='decline'))return false;
        // Records the admin-reviewed future service period only. Canonical amount, status and dates remain manually managed.
        return self::save_events($row,$events,self::event($row,$events,$last['review'],$last['service'],$last['period'],$decision,'admin',$evidence));
    }
    /** Narrow status projection for an owner/admin or exactly assigned account manager. */
    private static function account_summary_owner(int $business): int {
        if($business<1||!is_user_logged_in()||!current_user_can('read'))return 0;
        if(!self::admin()){
            if(!class_exists('SparkSprint_Account_Management')||
                (array)wp_get_current_user()->roles!==[\SparkSprint_Account_Management::ROLE]||
                !current_user_can(\SparkSprint_Account_Management::CAP)||
                !\SparkSprint_Account_Management::owns($business)||
                get_post_meta($business,\SparkSprint_Account_Management::OWNER,false)!==[(string)get_current_user_id()])return 0;
        }
        if(!class_exists('SparkSprint_Customers'))return 0;
        $states=get_post_meta($business,\SparkSprint_Customers::STATUS_META,false);
        if(count($states)!==1||!\SparkSprint_Customers::valid_status($states[0]))return 0;
        $owner=self::owner($business);$u=$owner?get_user_by('id',$owner):null;
        return $u&&(array)$u->roles===['sparksprint_customer']&&user_can($u,'read')?(int)$owner:0;
    }
    /**
     * Exact mapped canonical register only. Date means service review date, never
     * contract expiry, payment due, cancellation or authorization to renew.
     * No amount, plan, references, identifiers or ledger content leave this method.
     */
    public static function account_summary(int $business): ?array {
        if(!Plugin::storage_ready()||!($owner=self::account_summary_owner($business)))return null;
        global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT id,business_id,owner_id,status,review_date,plan,amount_cents,cycle,renewal_data FROM %i WHERE business_id=%d AND owner_id=%d ORDER BY id ASC LIMIT 101",
            Plugin::table(),$business,$owner));
        if(!is_array($rows)||$wpdb->last_error!=='')return null;
        $today=current_time('Y-m-d');
        $out=['as_of'=>$today,'services'=>array_fill_keys(['draft','active','paused','cancelled'],0),
            'reviews'=>array_fill_keys(['none','draft','review','continue','changes','decline','confirmed','not_renewing','historical','unknown'],0),
            'overdue'=>0,'due_today'=>0,'next_review'=>null,'partial'=>count($rows)>100];
        foreach(array_slice($rows,0,100) as $row){
            if((int)$row->business_id!==$business||(int)$row->owner_id!==$owner||!array_key_exists($row->status,$out['services'])){
                $out['partial']=true;continue;
            }
            $out['services'][$row->status]++;
            if(!in_array($row->status,['active','paused'],true))continue;
            $service=self::service($row);
            try{$date=Record::date($service['review_date']);}catch(\InvalidArgumentException $e){$date=null;$out['partial']=true;}
            if($date!==null){
                if($date<$today)$out['overdue']++;
                elseif($date===$today)$out['due_today']++;
                elseif($out['next_review']===null||$date<$out['next_review'])$out['next_review']=$date;
            }
            if(!self::service_valid($service)){$out['reviews']['unknown']++;$out['partial']=true;continue;}
            $events=self::ledger($row);
            if($events===null){$out['reviews']['unknown']++;$out['partial']=true;continue;}
            $last=self::latest($events);
            $state=$last===null?'none':($last['service']!==$service?'historical':$last['state']);
            if(array_key_exists($state,$out['reviews']))$out['reviews'][$state]++;
            else{$out['reviews']['unknown']++;$out['partial']=true;}
        }
        if($out['partial'])$out['next_review']=null;
        return self::account_summary_owner($business)===$owner?$out:null;
    }
    public static function read(int $id): ?array {
        if(!Plugin::storage_ready())return null;$row=Plugin::find($id);
        if(!$row||(!self::admin()&&!self::owned($row)))return null;
        $events=self::ledger($row);if($events===null)return null;
        $last=self::latest($events);$open=$last&&$last['state']==='review'&&$last['service']===self::service($row);
        if(!self::admin()){
            $events=array_values(array_filter($events,static function($e){return $e['state']!=='draft';}));
            if(!$events)return null;
        }
        return ['id'=>$id,'version'=>(int)$row->revision,'events'=>$events,'review_open'=>(bool)$open,'mapped'=>self::current_mapping($row),'service'=>self::service($row)];
    }
    private static function f($k): string {return isset($_POST[$k])&&is_string($_POST[$k])?wp_unslash($_POST[$k]):'';}
    private static function positive($v): int {
        return is_string($v)&&preg_match('/^[1-9][0-9]{0,18}$/D',$v)&&(string)(int)$v===$v?(int)$v:0;
    }
    private static function fail(): void {wp_die('Service review not saved. Reload the exact current record.','',['response'=>400]);}
    public static function admin_action(): void {
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::admin()||!wp_verify_nonce(self::f('renewal_nonce'),self::ADMIN))self::fail();
        $id=self::positive(self::f('id'));$v=self::positive(self::f('version'));$verb=self::f('verb');$ok=false;
        if($verb==='bind')$ok=self::bind($id,$v,self::positive(self::f('business')),self::f('confirm')==='1');
        elseif($verb==='draft')$ok=self::draft($id,$v,self::f('period_start'),self::f('period_end'),self::f('note'));
        elseif($verb==='submit')$ok=self::submit($id,$v,self::f('fingerprint'));
        elseif(in_array($verb,['confirmed','not_renewing'],true))$ok=self::finalize($id,$v,self::f('fingerprint'),$verb,self::f('confirm')==='1',self::f('feedback'));
        if(!$ok)self::fail();wp_safe_redirect(Plugin::url(['edit'=>$id,'review_saved'=>1]),303);exit;
    }
    public static function customer_action(): void {
        $id=self::positive(self::f('id'));$v=self::positive(self::f('version'));
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::customer()||!wp_verify_nonce(self::f('renewal_nonce'),self::CUSTOMER.'_'.$id.'_'.$v)
            ||!self::decide($id,$v,self::f('fingerprint'),self::f('verb'),self::f('confirm')==='1',self::f('feedback')))self::fail();
        wp_safe_redirect(home_url('/?ss_portal=1&ss_service_review='.$id.'#ss-portal-subscription-review'),303);exit;
    }
    private static function label($state): string {return ['draft'=>'Internal draft','review'=>'Awaiting customer service review','continue'=>'Customer wishes to continue','changes'=>'Customer requested changes','decline'=>'Customer prefers not to renew','confirmed'=>'Next service period recorded by administrator','not_renewing'=>'Non-renewal recorded by administrator'][$state];}
    private static function form($action,$id,$version,$last=null): void {
        printf('<form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="id" value="%d"><input type="hidden" name="version" value="%d">',esc_url(admin_url('admin-post.php')),esc_attr($action),$id,$version);
        if($last)printf('<input type="hidden" name="fingerprint" value="%s">',esc_attr($last['fingerprint']));
        wp_nonce_field($action===self::CUSTOMER?$action.'_'.$id.'_'.$version:$action,'renewal_nonce');
    }
    private static function display($event,$current): void {
        $s=$event['service'];$p=$event['period'];
        printf('<article><h3>%s</h3><p>Renewal review %d · %s</p><p><strong>Proposed next service period:</strong> %s to %s</p><p>%s</p>',
            esc_html($s['plan']),$event['review'],esc_html(self::label($event['state'])),esc_html($p['start']),esc_html($p['end']),nl2br(esc_html($p['note'])));
        printf('<p>Recorded service reference: CAD %s / %s; review date %s; service status %s. Informational only, not a charge or payment authorization.</p>',
            esc_html(Record::decimal($s['amount_cents'])),esc_html(Record::CYCLES[$s['cycle']]),esc_html($s['review_date']),esc_html(Record::STATUSES[$s['service_status']]));
        if($s!==$current)printf('<p>Service details changed since this review; this is a historical snapshot, not current authorization. Current register status: %s.</p>',esc_html(Record::STATUSES[$current['service_status']]??'Unknown'));
        printf('<p>Exact service-review fingerprint: <code>%s</code> · %s UTC</p>',esc_html($event['fingerprint']),esc_html($event['at']));
        if($event['feedback']!=='')printf('<p><strong>Recorded review feedback/evidence:</strong> %s</p>',nl2br(esc_html($event['feedback'])));
        echo '</article>';
    }
    public static function summary($row): string {
        $e=self::ledger($row);
        if($e===null)return 'Review unavailable';
        if(!(int)$row->business_id)return 'Not mapped';
        if(!$e)return 'No service review';
        $last=self::latest($e);return self::label($last['state']).($last['service']!==self::service($row)?' (historical service snapshot)':'')
            .' · '.$last['period']['start'].' to '.$last['period']['end'];
    }
    public static function admin_panel($row): void {
        if(!self::admin()||!$row)return;
        echo '<section class="ss-subscription-review"><h2>Mapped customer service renewal review</h2><p>Existing subscription reference remains unchanged. Record safe service evidence only. No automatic acceptance, contract signature, charging, status update or external message.</p>';
        if((int)$row->business_id===0&&(int)$row->owner_id===0&&$row->status!=='cancelled'){
            self::form(self::ADMIN,(int)$row->id,(int)$row->revision);
            echo '<label>Exact mapped customer business ID<input type="number" min="1" name="business" required></label><label><input type="checkbox" name="confirm" value="1" required> I verified that this exact service register row belongs to this customer business and existing owner.</label><button type="submit" name="verb" value="bind">Bind service to mapped customer</button></form></section>';return;
        }
        if(!(int)$row->business_id&&!(int)$row->owner_id){echo '<p>This cancelled legacy service record is not mapped; no customer review.</p></section>';return;}
        $r=self::read((int)$row->id);
        if(!$r){echo '<p>Review data unavailable. Existing service register is unchanged.</p></section>';return;}
        printf('<p>Business #%d · %s</p>',(int)$row->business_id,esc_html($r['mapped']?'Original owner mapping current':'Original mapping changed or unavailable; customer access revoked'));
        $events=$r['events'];$last=self::latest($events);
        if($last)self::display($last,$r['service']);
        if($r['mapped']&&in_array($row->status,['active','paused'],true)){
            if(count($events)<self::LIMIT-3){
                self::form(self::ADMIN,$r['id'],$r['version']);
                echo '<h3>Create a new private renewal draft (supersedes previous open review)</h3><label>Next service period start<input type="date" name="period_start" required></label><label>Next service period end (inclusive)<input type="date" name="period_end" required></label><label>Customer-facing service scope and review note<textarea name="note" maxlength="1600" required></textarea></label><button type="submit" name="verb" value="draft">Save new renewal draft</button></form>';
            }
            if($last&&$last['service']===$r['service']&&$last['state']==='draft'&&count($events)<self::LIMIT-2){
                self::form(self::ADMIN,$r['id'],$r['version'],$last);echo '<button type="submit" name="verb" value="submit">Submit exact service review</button></form>';
            }
            if($last&&$last['service']===$r['service']&&in_array($last['state'],['continue','decline'],true)&&count($events)<self::LIMIT){
                self::form(self::ADMIN,$r['id'],$r['version'],$last);
                echo '<label>Actual administrator review evidence (customer-safe)<textarea name="feedback" maxlength="1000" required></textarea></label><label><input type="checkbox" name="confirm" value="1" required> I reviewed this exact customer preference and manually verified the next service decision. This does not charge or send anything.</label>';
                printf('<button type="submit" name="verb" value="%s">%s</button></form>',esc_attr($last['state']==='continue'?'confirmed':'not_renewing'),esc_html($last['state']==='continue'?'Record next service period':'Record non-renewal'));
            }
        }
        if($events){echo '<details><summary>Immutable renewal review history</summary><ol>';
            foreach($events as $e)printf('<li>%s · %s to %s · review %d · %s actor #%d · %s UTC · <code>%s</code></li>',esc_html(self::label($e['state'])),esc_html($e['period']['start']),esc_html($e['period']['end']),$e['review'],esc_html($e['role']),$e['actor'],esc_html($e['at']),esc_html($e['fingerprint']));
            echo '</ol></details>';}
        if(count($events)>=self::LIMIT-3)echo '<p>Review retention limit near. Keep history; ask the administrator for a retention review before additional cycles.</p>';
        echo '</section>';
    }
    public static function portal($role): void {
        if($role!=='customer'||!self::customer()||!Plugin::storage_ready())return;
        echo '<section id="ss-portal-subscription-review" class="ss-portal__card ss-portal__workspace-card ss-subscription-review" aria-label="Service renewal reviews"><h2>Your service renewal reviews</h2><p>Record your service preference for the exact proposed period. No contract signature, payment, automatic service renewal or external message.</p>';
        $id=self::positive(isset($_GET['ss_service_review'])&&is_string($_GET['ss_service_review'])?wp_unslash($_GET['ss_service_review']):'');
        $r=$id?self::read($id):null;
        if($r){
            $last=self::latest($r['events']);self::display($last,$r['service']);
            if($r['review_open']&&$last['state']==='review'){
                self::form(self::CUSTOMER,$id,$r['version'],$last);
                echo '<label>Feedback (required for change requests)<textarea name="feedback" maxlength="1000"></textarea></label><label><input type="checkbox" name="confirm" value="1"> I reviewed the exact service and proposed period and wish to continue. This is a preference, not a payment authorization.</label><button type="submit" name="verb" value="continue">Wish to continue</button> <button type="submit" name="verb" value="changes">Request changes</button> <button type="submit" name="verb" value="decline">Prefer not to renew</button></form>';
            }
            echo '<details><summary>Submitted review history</summary><ol>';foreach($r['events'] as $e)printf('<li>%s · review %d · %s UTC</li>',esc_html(self::label($e['state'])),$e['review'],esc_html($e['at']));echo '</ol></details>';
        }
        global $wpdb;$table=Plugin::table();$page=max(1,min(200,self::positive(isset($_GET['ss_service_page'])&&is_string($_GET['ss_service_page'])?wp_unslash($_GET['ss_service_page']):'')));
        $rows=$wpdb->get_results($wpdb->prepare("SELECT id FROM $table WHERE business_id=%d AND owner_id=%d ORDER BY review_date ASC,id DESC LIMIT 26 OFFSET %d",self::customer(),get_current_user_id(),($page-1)*25));
        $n=0;echo '<ul>';foreach(array_slice($rows?:[],0,25) as $row){$view=self::read((int)$row->id);if(!$view)continue;$e=self::latest($view['events']);++$n;
            printf('<li><a href="%s">%s</a> · %s · %s to %s</li>',esc_url(home_url('/?ss_portal=1&ss_service_review='.(int)$row->id.'#ss-portal-subscription-review')),esc_html($e['service']['plan']),esc_html(self::label($e['state'])),esc_html($e['period']['start']),esc_html($e['period']['end']));}
        echo '</ul>';if(!$n)echo '<p>No submitted service renewal reviews on this page.</p>';
        if($page>1)printf('<a href="%s">Previous reviews</a> ',esc_url(home_url('/?ss_portal=1&ss_service_page='.($page-1).'#ss-portal-subscription-review')));
        if(count($rows?:[])>25&&$page<200)printf('<a href="%s">Next reviews</a>',esc_url(home_url('/?ss_portal=1&ss_service_page='.($page+1).'#ss-portal-subscription-review')));
        echo '</section>';
    }
}
