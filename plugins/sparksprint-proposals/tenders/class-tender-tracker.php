<?php
namespace SparkSprint\Proposals\Tenders;
if (!defined('ABSPATH')) { exit; }
require_once __DIR__ . '/class-tender-data.php';
final class TenderTracker {
    private const TYPE = 'ss_tender_record';
    private const META = '_ss_tender_private';
    private const PAGE = 'sparksprint-tenders';
    private const CAP = 'manage_options';
    public static function boot(): void {
        add_action('init',[self::class,'register_type']);
        add_action('admin_menu',[self::class,'menu'],20);
        add_action('admin_post_ss_tender_save',[self::class,'save']);
    }
    public static function register_type(): void {
        $caps=array_fill_keys(['edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts','read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts','edit_private_posts','edit_published_posts','create_posts','read'],self::CAP);
        register_post_type(self::TYPE,['label'=>'Private tender records','public'=>false,'publicly_queryable'=>false,'show_ui'=>false,'show_in_rest'=>false,'show_in_menu'=>false,'exclude_from_search'=>true,'has_archive'=>false,'rewrite'=>false,'query_var'=>false,'supports'=>['title'],'map_meta_cap'=>false,'capabilities'=>$caps,'can_export'=>false]);
    }
    public static function menu(): void {
        add_submenu_page('sparksprint-proposals','Tender Readiness','Tender Readiness',self::CAP,self::PAGE,[self::class,'screen']);
    }
    private static function guard(): void {
        if (!current_user_can(self::CAP)) { wp_die('Access denied.','',['response'=>403]); }
    }
    private static function id($v): int { return is_scalar($v) ? absint($v) : 0; }
    private static function url(array $args=[]): string { return add_query_arg(array_merge(['page'=>self::PAGE],$args),admin_url('admin.php')); }
    private static function read(int $id): ?array {
        $p=get_post($id);
        if (!$p || $p->post_type!==self::TYPE || $p->post_status!=='private') { return null; }
        $d=get_post_meta($id,self::META,true);
        return is_array($d) && !empty($d['revision']) && isset($d['title'],$d['decision']) ? $d : null;
    }
    private static function input(): array {
        $out=[];
        foreach (['title','issuer','solicitation_id','source_url','scope','deadline_local','deadline_zone','budget_type','published_min','published_max','budget_source','estimate','qualifications','references','decision','decision_reason','next_action','proposal_reference','source_checked','questions_deadline_local','questions_deadline_zone','addenda_evidence','access_fee_type','access_fee','fee_evidence','insurance_evidence','submission_channel','submission_details'] as $name) {
            $value=$_POST['ss_tender_'.$name]??'';
            if (!is_string($value)) { throw new \InvalidArgumentException('Invalid field.'); }
            $value=wp_unslash($value);
            if ($name==='source_url') {
                $out[$name]=trim($value);
            } elseif (in_array($name,['scope','qualifications','references','decision_reason','next_action','addenda_evidence','fee_evidence','insurance_evidence','submission_details'],true)) {
                $out[$name]=sanitize_textarea_field($value);
            } else {
                $out[$name]=sanitize_text_field($value);
            }
        }
        return TenderData::normalize($out);
    }
    public static function save(): void {
        self::guard();
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') { wp_die('POST required.','',['response'=>405]); }
        check_admin_referer('ss_tender_save');
        $id=self::id($_POST['ss_tender_id']??0);
        $version=self::id($_POST['ss_tender_revision']??0);
        try {
            $d=self::input();
            $old=$id?self::read($id):null;
            if ($id && (!$old || (int)$old['revision']!==$version)) { throw new \InvalidArgumentException('Record missing or changed. Reload and review before saving.'); }
            if ($d['decision']==='go' && strtotime($d['deadline_utc'])<=time()) { throw new \InvalidArgumentException('Closing deadline is past. Internal go is not available.'); }
            $d['revision']=$old?(int)$old['revision']+1:1;
            $d['saved_by']=get_current_user_id();
            $d['saved_at_utc']=gmdate('c');
            if ($old) {
                if (!update_post_meta($id,self::META,wp_slash($d),$old) || self::read($id)!==$d) {
                    throw new \RuntimeException('Record changed or save could not be verified. Reload before retrying.');
                }
            } else {
                $id=wp_insert_post(['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>'Private tender opportunity','post_author'=>get_current_user_id()],true);
                if (is_wp_error($id)||!$id) { throw new \RuntimeException('Record was not created.'); }
                if (!add_post_meta($id,self::META,wp_slash($d),true) || self::read($id)!==$d) {
                    wp_delete_post($id,true);
                    throw new \RuntimeException('Private record storage could not be verified.');
                }
            }
        } catch (\InvalidArgumentException|\RuntimeException $ex) {
            wp_die(esc_html($ex->getMessage()),'Tender not saved',['response'=>400,'back_link'=>true]);
        }
        wp_safe_redirect(self::url(['edit'=>(int)$id,'saved'=>1]));exit;
    }
    private static function money($c): string { return $c===null?'':number_format($c/100,2,'.',''); }
    private static function field(string $name,string $label,array $d,string $type='text'): void {
        $v=$d[$name]??'';
        $n='ss_tender_'.$name;
        echo '<p><label for="'.esc_attr($n).'"><strong>'.esc_html($label).'</strong></label><br>';
        if ($type==='textarea') { echo '<textarea class="large-text" rows="4" id="'.esc_attr($n).'" name="'.esc_attr($n).'">'.esc_textarea($v).'</textarea>'; }
        else { echo '<input class="regular-text" type="'.esc_attr($type).'" id="'.esc_attr($n).'" name="'.esc_attr($n).'" value="'.esc_attr($v).'">'; }
        echo '</p>';
    }
    private static function options(string $name,string $label,array $options,array $d): void {
        $n='ss_tender_'.$name;
        echo '<p><label for="'.esc_attr($n).'"><strong>'.esc_html($label).'</strong></label><br><select id="'.esc_attr($n).'" name="'.esc_attr($n).'">';
        foreach ($options as $v=>$label) { echo '<option value="'.esc_attr($v).'" '.selected($d[$name]??'',$v,false).'>'.esc_html($label).'</option>'; }
        echo '</select></p>';
    }
    public static function screen(): void {
        self::guard();
        $edit=self::id($_GET['edit']??0);$d=$edit?self::read($edit):null;
        if ($edit&&!$d) { wp_die('Record not found.','',['response'=>404]); }
        $d=$d?:['decision'=>'review','budget_type'=>'unknown','revision'=>0,'access_fee_type'=>'unknown','submission_channel'=>'unknown'];
        foreach (['published_min','published_max','estimate','access_fee'] as $key) { $d[$key]=self::money($d[$key.'_cents']??null); }
        echo '<div class="wrap"><h1>Tender Readiness</h1><p>Private manual research and internal go/no-go only. No automatic retrieval, supplier registration, bid submission or outreach.</p>';
        if (!empty($_GET['saved']) && $edit) { echo '<p class="notice notice-info">Record loaded. Review saved details and source.</p>'; }
        echo '<p><a href="'.esc_url(self::url()).'">New opportunity</a> · <a href="'.esc_url(admin_url('admin.php?page=sparksprint-proposals')).'">Proposals</a></p><h2>Recent records (up to 100)</h2><table class="widefat striped"><thead><tr><th>Opportunity</th><th>Deadline (as recorded)</th><th>Internal decision</th><th>Next action</th></tr></thead><tbody>';
        foreach (get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>100,'orderby'=>'ID','order'=>'DESC','suppress_filters'=>true]) as $p) {
            $r=self::read((int)$p->ID);if (!$r) { continue; }
            $closing=$r['deadline_utc']?($r['deadline_local'].' '.$r['deadline_zone']):'Unknown; verify source';
            if ($r['deadline_utc'] && strtotime($r['deadline_utc'])<=time()) { $closing.=' (past)'; }
            echo '<tr><td><a href="'.esc_url(self::url(['edit'=>$p->ID])).'">'.esc_html($r['title']).'</a><br>'.esc_html($r['issuer']).'</td><td>'.esc_html($closing).'</td><td>'.esc_html($r['decision']).'</td><td>'.esc_html($r['next_action']).'</td></tr>';
        }
        echo '</tbody></table><h2>'.($edit?'Edit opportunity':'Add opportunity').'</h2>';
        if ($edit) { echo '<p>Recorded UTC deadline: '.esc_html($d['deadline_utc']??'Unknown').' · Revision '.esc_html((string)$d['revision']).'</p>'; }
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_tender_save"><input type="hidden" name="ss_tender_id" value="'.esc_attr((string)$edit).'"><input type="hidden" name="ss_tender_revision" value="'.esc_attr((string)$d['revision']).'">';
        wp_nonce_field('ss_tender_save');
        self::field('title','Opportunity title',$d); self::field('issuer','Issuing organization',$d);
        self::field('solicitation_id','Solicitation number',$d); self::field('source_url','Official notice/source URL (public, no credentials)',$d,'url');
        self::field('source_checked','Date source/amendments last checked',$d,'date');
        self::field('scope','Scope and document requirements',$d,'textarea');
        self::field('deadline_local','Source-confirmed local deadline (blank if unknown)',$d,'datetime-local');
        self::options('deadline_zone','Source deadline timezone',[''=>'Unknown']+array_combine(TenderData::ZONES,TenderData::ZONES),$d);
        self::field('questions_deadline_local','Buyer questions deadline (source local; blank if not listed)',$d,'datetime-local');
        self::options('questions_deadline_zone','Buyer questions deadline timezone',[''=>'Unknown']+array_combine(TenderData::ZONES,TenderData::ZONES),$d);
        if ($edit) {echo '<p>Recorded buyer questions deadline UTC: '.esc_html($d['questions_deadline_utc']??'Unknown').'</p>';}
        self::field('addenda_evidence','Addenda review evidence (IDs, dates and document/page; record none only if checked)',$d,'textarea');
        self::options('access_fee_type','Bid access fee status',['unknown'=>'Unknown / not checked','free'=>'No fee stated / confirmed free','paid'=>'Paid access fee stated'],$d);
        self::field('access_fee','Published bid access fee (CAD; paid only)',$d);
        self::field('fee_evidence','Bid access fee evidence (source/page; no payment action)',$d,'textarea');
        self::field('insurance_evidence','Insurance requirements and available evidence/gaps (or documented not required)',$d,'textarea');
        self::options('submission_channel','Documented submission channel',['unknown'=>'Unknown','portal'=>'Official procurement portal','email'=>'Documented email method','physical'=>'Physical delivery','other'=>'Other official method'],$d);
        self::field('submission_details','Submission instructions and prerequisites (manual notes only; no credentials)',$d,'textarea');

        echo '<p>Timezone not listed or ambiguous daylight-saving time? Use the source-confirmed equivalent in UTC. Recheck amendments before action.</p>';
        self::options('budget_type','Published CAD budget',['unknown'=>'Unknown / not published','published-fixed'=>'Fixed amount','published-range'=>'Range','published-ceiling'=>'Ceiling'],$d);
        self::field('published_min','Published minimum (range only; CAD)',$d);self::field('published_max','Published amount / maximum / ceiling (CAD)',$d);
        self::field('budget_source','Published budget evidence (document/page; not estimate)',$d); self::field('estimate','Internal CAD estimate (separate, optional)',$d);
        self::field('qualifications','Mandatory qualifications, eligibility and gaps',$d,'textarea');self::field('references','Required references and evidence gaps',$d,'textarea');
        self::options('decision','Internal decision',['review'=>'Review','go'=>'Go (internal preparation only)','no-go'=>'No-go','hold'=>'Hold','archived'=>'Archived'],$d);
        self::field('decision_reason','Decision rationale and blocker notes',$d,'textarea');self::field('next_action','Next manual action',$d,'textarea');
        self::field('proposal_reference','Optional existing internal proposal reference (manual label only)',$d);
        submit_button('Save private record');echo '</form></div>';
    }
}
