<?php
/** Existing sales workspace: owner-approved references to authoritative private business records.
 * No duplicate contract or ledger data, notification, payment collection, or external lookup. */
defined('ABSPATH') || exit;

final class SparkSprint_Sales_Lifecycle {
    private static function field(array $input, string $key): string {
        return isset($input[$key]) && is_string($input[$key]) ? trim(wp_unslash($input[$key])) : '';
    }

    private static function id(string $value): int {
        return preg_match('/^[1-9][0-9]{0,9}$/D',$value) ? (int)$value : 0;
    }

    private static function permission(): bool {
        return current_user_can('manage_options') && current_user_can(SparkSprint_Sales::MANAGE_CAP)
            && SparkSprint_Sales::schema_ready();
    }

    private static function links($row): array {
        $base = ['audit_reference'=>'','audit_at'=>'','audit_actor'=>0,'audit_report'=>0,'business'=>0,'proposal'=>0,'contract'=>0,'order'=>0,'order_reviewed_version'=>0,'order_proposal_digest'=>'','order_contract_digest'=>''];
        $stored = json_decode((string)($row->lifecycle ?? ''),true);
        if(!is_array($stored))return $base;
        foreach($base as $key=>$default) {
            if(isset($stored[$key])&&gettype($stored[$key])===gettype($default))$base[$key]=$stored[$key];
        }
        return $base;
    }

    private static function business(int $id): bool {
        return $id>0 && class_exists('SparkSprint\\Commerce\\Plugin')
            && method_exists('SparkSprint\\Commerce\\Plugin','customer_business')
            && \SparkSprint\Commerce\Plugin::customer_business('CUSTOMER-'.$id)===$id;
    }

    private static function proposal(int $id,int $business): ?array {
        if(!$id||!$business||!class_exists('SparkSprint\\Proposals\\CustomerReview')
            ||!method_exists('SparkSprint\\Proposals\\CustomerReview','sales_review'))return null;
        return \SparkSprint\Proposals\CustomerReview::sales_review($id,$business);
    }

    private static function contract(int $id,int $business): ?array {
        if(!$id||!$business||!class_exists('SparkSprint\\Contracts\\Plugin')
            ||!method_exists('SparkSprint\\Contracts\\Plugin','sales_agreement'))return null;
        return \SparkSprint\Contracts\Plugin::sales_agreement($id,$business);
    }

    private static function order(int $root,int $business): ?array {
        if(!$root||!$business||!class_exists('SparkSprint\\Commerce\\Plugin')
            ||!method_exists('SparkSprint\\Commerce\\Plugin','delivery_order'))return null;
        $order=\SparkSprint\Commerce\Plugin::delivery_order($root);
        return $order&&$order['business_id']===$business?$order:null;
    }

    /** Owner-only current readback; every source is re-checked on each render. */
    public static function progress(int $id): ?array {
        if(!self::permission())return null;
        $row=SparkSprint_Sales::get_assignment($id);
        if(!$row||$row->source!=='leads')return null;
        $lead=SparkSprint_Sales::linked_lead($row->source,$row->lead_reference);
        $l=self::links($row);
        $business=self::business($l['business']);
        $proposal=$business?self::proposal($l['proposal'],$l['business']):null;
        $contract=$business?self::contract($l['contract'],$l['business']):null;
        $order=$business?self::order($l['order'],$l['business']):null;
        $audit=$l['audit_reference']!==''&&$l['audit_at']!==''&&$l['audit_actor']>0;
        if($l['audit_report']>0||strpos($l['audit_reference'],SparkSprint_Sales_Audit_Report::PREFIX)===0) {
            $audit=$audit&&$l['audit_report']>0&&$l['audit_reference']===SparkSprint_Sales_Audit_Report::PREFIX.$l['audit_report']
                &&SparkSprint_Sales_Audit_Report::eligible($l['audit_report'],$id);
        }
        $consultation=$row->appointment_status==='Completed'&&!empty($row->appointment_at)
            && $row->appointment_at<=current_time('mysql',true);
        $approved=$proposal&&$proposal['state']==='reviewed';
        $signed=$contract&&$contract['state']==='executed'&&$contract['kind']==='agreement';
        $same_terms=$order&&$approved&&$signed&&$order['total_cents']===$proposal['total_cents']
            &&$order['version_id']===$l['order_reviewed_version']
            &&$proposal['digest']===$l['order_proposal_digest']&&$contract['digest']===$l['order_contract_digest'];
        $blocked=!$lead || (int)($lead->opted_out??0)===1 || $row->permission_state==='opted_out';
        return ['links'=>$l,'revision'=>(int)$row->lifecycle_revision,'lead'=>(bool)$lead,
            'audit_requested'=>$lead&&$lead->service==='Website audit','audit_complete'=>$audit,
            'consultation_complete'=>$consultation,'customer_mapped'=>$business,
            'proposal_state'=>$proposal['state']??'Not linked / unavailable',
            'contract_state'=>$contract['state']??'Not linked / unavailable',
            'payment_recorded'=>(bool)$order,'payment_cents'=>$order['paid_cents']??0,
            'ready'=>!$blocked&&$audit&&$consultation&&$business&&$same_terms,
            'contact_blocked'=>$blocked];
    }

    /** Explicit owner binding. Existing work state remains independent; no inferred lead conversion. */
    public static function save(array $input): string {
        if(!self::permission())return 'forbidden';
        $id=self::id(self::field($input,'assignment_id'));
        $row=SparkSprint_Sales::get_assignment($id);
        if(!$row||$row->source!=='leads'||!SparkSprint_Sales::linked_lead($row->source,$row->lead_reference))return 'invalid';
        $rev=self::field($input,'revision');
        if(!preg_match('/^(0|[1-9][0-9]{0,8})$/D',$rev)||(int)$rev!==(int)$row->lifecycle_revision)return 'conflict';
        $old=self::links($row);
        $new=$old;
        foreach(['business','proposal','contract','order'] as $key) {
            $value=self::field($input,$key);
            $new[$key]=$value===''?0:self::id($value);
            if($value!==''&&!$new[$key])return 'invalid';
        }
        $audit=self::field($input,'audit_reference');
        if($audit!==''&&!preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{0,79}$/D',$audit))return 'invalid';
        if($audit!==$old['audit_reference']) {
            if(strpos($audit,SparkSprint_Sales_Audit_Report::PREFIX)===0)return 'invalid';
            if($audit!==''&&self::field($input,'confirm_audit')!=='1')return 'invalid';
            $new['audit_report']=0;
            $new['audit_reference']=$audit;
            $new['audit_at']=$audit!==''?current_time('mysql',true):'';
            $new['audit_actor']=$audit!==''?get_current_user_id():0;
        }
        if($new['business'] && (!self::business($new['business'])||self::field($input,'confirm_business')!=='1'))return 'invalid';
        $proposal=self::proposal($new['proposal'],$new['business']);
        $contract=self::contract($new['contract'],$new['business']);
        $order=self::order($new['order'],$new['business']);
        if(($new['proposal']&&!$proposal)||($new['contract']&&!$contract)||($new['order']&&!$order))return 'invalid';
        if($new['order']) {
            if(!$proposal||$proposal['state']!=='reviewed'||!$contract||$contract['state']!=='executed'
                ||$contract['kind']!=='agreement'||$order['total_cents']!==$proposal['total_cents']
                ||self::field($input,'confirm_order_terms')!=='1')return 'invalid';
            $new['order_reviewed_version']=$order['version_id'];
            $new['order_proposal_digest']=$proposal['digest'];
            $new['order_contract_digest']=$contract['digest'];
        } else {
            $new['order_reviewed_version']=0;
            $new['order_proposal_digest']=$new['order_contract_digest']='';
        }
        global $wpdb;
        $stored=wp_json_encode($new);
        if(!is_string($stored))return 'invalid';
        $result=$wpdb->update(SparkSprint_Sales::table(),['lifecycle'=>$stored,'lifecycle_revision'=>(int)$rev+1],
            ['id'=>$id,'lifecycle_revision'=>(int)$rev]);
        return $result===1?'pipeline_saved':($result===0?'conflict':'invalid');
    }

    /** Explicit owner action: attach a complete exact report without altering other milestones. */
    public static function bind_audit_report(int $assignment,int $report,int $revision): string {
        if(!self::permission())return 'forbidden';
        $row=SparkSprint_Sales::get_assignment($assignment);
        if(!$row||$row->source!=='leads'||!SparkSprint_Sales_Audit_Report::eligible($report,$assignment))return 'invalid';
        if($revision!==(int)$row->lifecycle_revision)return 'conflict';
        $next=self::links($row);
        $next['audit_reference']=SparkSprint_Sales_Audit_Report::PREFIX.$report;
        $next['audit_report']=$report;
        $next['audit_at']=current_time('mysql',true);
        $next['audit_actor']=get_current_user_id();
        $stored=wp_json_encode($next);if(!is_string($stored))return 'invalid';
        global $wpdb;
        $result=$wpdb->update(SparkSprint_Sales::table(),['lifecycle'=>$stored,'lifecycle_revision'=>$revision+1],
            ['id'=>$assignment,'lifecycle_revision'=>$revision]);
        return $result===1?'audit_bound':($result===0?'conflict':'invalid');
    }

    public static function render($row): void {
        if(!self::permission()||$row->source!=='leads')return;
        $p=self::progress((int)$row->id);
        if(!$p)return;
        $l=$p['links'];
        echo '<details class="ss-sales-lifecycle"><summary>Lead to payment — owner evidence</summary><ol>';
        $items=[
            'Lead captured'=>$p['lead']?'Recorded in Leads':'Unavailable',
            'Free audit'=>$p['audit_complete']?($l['audit_report']?'Completed private report #'.$l['audit_report']:'Owner-confirmed manual audit reference'):($l['audit_report']?'Linked report incomplete or historical; review again':($p['audit_requested']?'Requested — completion pending':'Not recorded')),
            'Consultation'=>$p['consultation_complete']?'Manual completed appointment recorded':'Completion pending',
            'Customer account'=>$p['customer_mapped']?'Exact mapped business':'Not mapped',
            'Offer / proposal'=>$p['proposal_state'],
            'Executed agreement'=>$p['contract_state'],
            'Payment'=>$p['payment_recorded']?'Current closed order, manually reconciled CAD '.\SparkSprint\Commerce\Ledger::decimal($p['payment_cents']):'No eligible payment record linked'
        ];
        foreach($items as $label=>$state)printf('<li><strong>%s</strong> — %s</li>',esc_html($label),esc_html($state));
        echo '</ol><p>'.esc_html($p['ready']?'All recorded milestones ready for owner delivery handoff.':'Pipeline incomplete or contact blocked; review before handoff.').'</p>';
        if($p['ready'])printf('<p><a class="button" href="%s">Review delivery handoff</a></p>',
            esc_url(add_query_arg(['page'=>'ss-project-acceptance','ss_delivery_order'=>$l['order']],admin_url('admin.php'))));
        printf('<form method="post" action="%s"><input type="hidden" name="action" value="ss_sales_lifecycle"><input type="hidden" name="assignment_id" value="%d"><input type="hidden" name="revision" value="%d">',esc_url(admin_url('admin-post.php')),(int)$row->id,$p['revision']);
        wp_nonce_field('ss_sales_lifecycle');
        printf('<label>Completed audit evidence reference (manual or bound report) <input name="audit_reference" maxlength="80" value="%s"></label><label><input type="checkbox" name="confirm_audit" value="1"> I reviewed the audit completion evidence (no content or client details copied).</label>',esc_attr($l['audit_reference']));
        foreach(['business'=>'Customer business record ID','proposal'=>'Shared proposal version ID','contract'=>'Agreement record ID','order'=>'Closed reconciled order root ID'] as $key=>$label)
            printf('<label>%s <input type="number" name="%s" min="1" value="%s"></label>',esc_html($label),esc_attr($key),$l[$key]?esc_attr((string)$l[$key]):'');
        echo '<label><input type="checkbox" name="confirm_order_terms" value="1"> I verified the latest order covers the exact executed agreement and reviewed proposal total.</label>';
        echo '<label><input type="checkbox" name="confirm_business" value="1"> I verified this is the same business as the lead and that each linked source belongs to this customer.</label><button class="button">Save milestone references</button></form>';
        echo '<p>Use the existing Proposals, Contracts and Commerce screens to create and review source records. No quote acceptance, signing, payment collection, communication or automatic project is performed by this panel.</p></details>';
    }
}
