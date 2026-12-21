<?php
/** Owner-entered, lead-specific private report. No network requests, scan or remote changes. */
defined('ABSPATH') || exit;

final class SparkSprint_Sales_Audit_Report {
    const TYPE='ss_sales_audit';
    const META='_ss_sales_audit_record';
    const ASSIGNMENT_META='_ss_sales_audit_assignment';
    const PREFIX='SS-AUDIT-REPORT-';

    public static function boot(): void {
        add_action('init',[self::class,'register_type']);
        add_action('admin_post_ss_sales_audit_save',[self::class,'submit']);
        add_action('admin_post_ss_sales_audit_bind',[self::class,'bind']);
        add_action('admin_post_ss_sales_audit_print',[self::class,'print_report']);
    }
    public static function register_type(): void {
        $caps=array_fill_keys(['edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts',
            'read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts',
            'edit_private_posts','edit_published_posts','create_posts','read'],'manage_options');
        register_post_type(self::TYPE,['label'=>'Private sales audit reports','public'=>false,'publicly_queryable'=>false,
            'show_ui'=>false,'show_in_rest'=>false,'show_in_nav_menus'=>false,'exclude_from_search'=>true,
            'has_archive'=>false,'rewrite'=>false,'query_var'=>false,'can_export'=>false,'map_meta_cap'=>false,
            'capabilities'=>$caps,'supports'=>['title']]);
    }
    private static function allowed(): bool {
        return current_user_can('manage_options')&&current_user_can(SparkSprint_Sales::MANAGE_CAP)&&SparkSprint_Sales::schema_ready();
    }
    private static function field(array $input,string $key): string {
        return isset($input[$key])&&is_string($input[$key])?trim(wp_unslash($input[$key])):'';
    }
    private static function id(string $value): int {
        return preg_match('/^[1-9][0-9]{0,17}$/D',$value)?(int)$value:0;
    }
    public static function sections(): array {
        return ['seo'=>'Search appearance / SEO','speed'=>'Page speed','mobile'=>'Mobile usability',
            'contact'=>'Contact and inquiry usability','accessibility'=>'Accessibility spot check'];
    }
    public static function states(): array {
        return ['not_measured'=>'Not measured','observed_ok'=>'No issue observed in this spot check',
            'observed_issue'=>'Issue observed'];
    }
    /** Syntax only: no DNS, network or reachability check. Avoid copying credentials, tokens,
     * local hosts or query strings into a shareable report. */
    public static function website(string $url): bool {
        if($url===''||strlen($url)>500||preg_match('/[\x00-\x20\x7f]/',$url))return false;
        $p=wp_parse_url($url);
        if(!is_array($p)||!in_array(strtolower($p['scheme']??''),['https','http'],true)
            ||empty($p['host'])||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment']))return false;
        $host=strtolower(trim($p['host'],'[]'));
        if(filter_var($host,FILTER_VALIDATE_IP)!==false)
            return filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE)!==false;
        return strlen($host)<=253&&preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D',$host)
            &&!preg_match('/(?:^|\.)(?:local|localhost|invalid|test|internal|example)$/D',$host);
    }
    private static function source($row): ?array {
        if(!self::allowed()||!$row||$row->source!=='leads'||!class_exists('SparkSprint_Leads')
            ||!preg_match('/^[1-9][0-9]{0,17}$/D',(string)$row->lead_reference))return null;
        global $wpdb;
        $table=SparkSprint_Leads::table();
        // Only the same lead's business label and entered website; no contact fields copied.
        $lead=$wpdb->get_row($wpdb->prepare("SELECT id,business,website FROM {$table} WHERE id=%d",(int)$row->lead_reference));
        if(!$lead||!is_string($lead->website)||!self::website($lead->website))return null;
        return ['lead_id'=>(int)$lead->id,'business'=>(string)$lead->business,'website'=>$lead->website,
            'assignment_id'=>(int)$row->id];
    }
    private static function metric(string $value) {
        if($value==='')return null;
        if(!preg_match('/^[1-9][0-9]{0,5}$/D',$value)||(int)$value>120000)return false;
        return (int)$value;
    }
    /** Owner-reviewed observations, no computed SEO score or compliance certification. */
    public static function observation_data(array $input): ?array {
        $sections=[];$complete=true;
        foreach(self::sections() as $key=>$label){
            $state=self::field($input,$key.'_state')?:'not_measured';
            $note=sanitize_textarea_field(self::field($input,$key.'_notes'));
            if(!isset(self::states()[$state])||strlen($note)>4000||($state!=='not_measured'&&$note===''))return null;
            if($state==='not_measured')$complete=false;
            $sections[$key]=['state'=>$state,'notes'=>$note];
        }
        $lcp=self::metric(self::field($input,'lcp_ms'));$ttfb=self::metric(self::field($input,'ttfb_ms'));
        if($lcp===false||$ttfb===false)return null;
        if($sections['speed']['state']==='not_measured'&&($lcp!==null||$ttfb!==null))return null;
        if($sections['speed']['state']!=='not_measured'&&$lcp===null&&$ttfb===null)return null;
        return ['sections'=>$sections,'lcp_ms'=>$lcp,'ttfb_ms'=>$ttfb,'complete'=>$complete];
    }
    private static function digest(array $document): string {return hash('sha256',serialize($document));}
    public static function create(int $assignment,array $input): int {
        if(!self::allowed()||self::field($input,'confirm_observations')!=='1')return 0;
        $source=self::source(SparkSprint_Sales::get_assignment($assignment));
        $data=self::observation_data($input);
        if(!$source||!$data)return 0;
        // The form is bound to the exact lead + URL displayed at review time.
        if(!hash_equals(self::digest($source),self::field($input,'source_digest')))return 0;
        $document=$source+$data+['recorded_at_utc'=>gmdate('c'),'recorded_by'=>get_current_user_id(),
            'method'=>'manual_observation','version'=>1];
        $record=['document'=>$document,'digest'=>self::digest($document)];
        $id=wp_insert_post(wp_slash(['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>'Private lead audit report',
            'post_author'=>get_current_user_id(),'meta_input'=>[self::META=>$record,self::ASSIGNMENT_META=>(string)$assignment]]),true);
        if(is_wp_error($id)||!$id)return 0;
        if(!self::record((int)$id,$assignment)){wp_delete_post((int)$id,true);return 0;}
        return (int)$id;
    }
    public static function record(int $id,int $assignment): ?array {
        if(!self::allowed())return null;
        $p=get_post($id);
        if(!$p||$p->post_type!==self::TYPE||$p->post_status!=='private'||$p->post_password!=='')return null;
        $rows=get_post_meta($id,self::META,false);$links=get_post_meta($id,self::ASSIGNMENT_META,false);
        if(count($rows)!==1||count($links)!==1||$links[0]!== (string)$assignment||!is_array($rows[0]))return null;
        $r=$rows[0];$d=$r['document']??null;
        if(!is_array($d)||!is_string($r['digest']??null)||($d['assignment_id']??null)!==$assignment
            ||!hash_equals($r['digest'],self::digest($d))||!is_array($d['sections']??null)
            ||($d['method']??null)!=='manual_observation'||!is_bool($d['complete']??null))return null;
        if(!is_int($d['lead_id']??null)||$d['lead_id']<1||!is_string($d['business']??null)||!is_string($d['website']??null)
            ||!self::website($d['website'])||!is_string($d['recorded_at_utc']??null)||!is_int($d['recorded_by']??null)
            ||$d['recorded_by']<1||($d['version']??null)!==1)return null;
        $check_complete=true;
        foreach(self::sections() as $key=>$label){
            $section=$d['sections'][$key]??null;
            if(!is_array($section)||!is_string($section['state']??null)||!isset(self::states()[$section['state']])||!is_string($section['notes']??null)
                ||strlen($section['notes'])>4000||($section['state']!=='not_measured'&&$section['notes']===''))return null;
            if($section['state']==='not_measured')$check_complete=false;
        }
        if($check_complete!==$d['complete'])return null;
        foreach(['lcp_ms','ttfb_ms'] as $key)if(!array_key_exists($key,$d)
            ||($d[$key]!==null&&(!is_int($d[$key])||$d[$key]<1||$d[$key]>120000)))return null;
        $has_speed=$d['lcp_ms']!==null||$d['ttfb_ms']!==null;
        if($has_speed===($d['sections']['speed']['state']==='not_measured'))return null;
        return $r;
    }
    public static function eligible(int $report,int $assignment): bool {
        $r=self::record($report,$assignment);$s=self::source(SparkSprint_Sales::get_assignment($assignment));
        if(!$r||!$s||!$r['document']['complete'])return false;
        foreach($s as $key=>$value)if(($r['document'][$key]??null)!==$value)return false;
        return true;
    }
    private static function workspace_url(array $args=[]): string {
        $url=apply_filters('sparksprint_sales_workspace_url',add_query_arg('page',SparkSprint_Sales::PAGE,admin_url('admin.php')));
        return add_query_arg($args,$url).'#ss-portal-sales';
    }
    private static function authorize(string $method): void {
        if(!self::allowed())wp_die('Access denied.','',['response'=>403]);
        if(($_SERVER['REQUEST_METHOD']??'')!==$method)wp_die('Method unavailable.','',['response'=>405]);
    }
    public static function submit(): void {
        self::authorize('POST');
        $assignment=self::id(self::field($_POST,'assignment_id'));
        check_admin_referer('ss_sales_audit_save_'.$assignment);
        $id=self::create($assignment,$_POST);
        wp_safe_redirect(self::workspace_url(['ss_sales_result'=>$id?'audit_saved':'invalid']),303);exit;
    }
    public static function bind(): void {
        self::authorize('POST');
        $assignment=self::id(self::field($_POST,'assignment_id'));
        $report=self::id(self::field($_POST,'report_id'));
        check_admin_referer('ss_sales_audit_bind_'.$assignment.'_'.$report);
        $revision=self::field($_POST,'revision');
        $result=self::field($_POST,'confirm_bind')==='1'&&preg_match('/^(0|[1-9][0-9]{0,8})$/D',$revision)
            ?SparkSprint_Sales_Lifecycle::bind_audit_report($assignment,$report,(int)$revision):'invalid';
        wp_safe_redirect(self::workspace_url(['ss_sales_result'=>$result]),303);exit;
    }
    private static function print_url(int $id,int $assignment): string {
        return wp_nonce_url(add_query_arg(['action'=>'ss_sales_audit_print','report_id'=>$id,'assignment_id'=>$assignment],
            admin_url('admin-post.php')),'ss_sales_audit_print_'.$assignment.'_'.$id);
    }
    public static function print_report(): void {
        self::authorize('GET');
        $id=self::id(self::field($_GET,'report_id'));$assignment=self::id(self::field($_GET,'assignment_id'));
        check_admin_referer('ss_sales_audit_print_'.$assignment.'_'.$id);
        $html=self::html($id,$assignment);
        if($html===null)wp_die('Report unavailable.','',['response'=>404]);
        nocache_headers();header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('Content-Type: text/html; charset=UTF-8');header('X-Robots-Tag: noindex, nofollow, noarchive');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
        header('Referrer-Policy: no-referrer');header('X-Content-Type-Options: nosniff');
        echo $html;exit;
    }
    /** Self-contained HTML5 printable report; no external assets, requests or scripts. */
    public static function html(int $id,int $assignment): ?string {
        $r=self::record($id,$assignment);if(!$r)return null;$d=$r['document'];
        ob_start();
        ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive"><title>Private website audit report</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f2f5fa;color:#152238;font:15px/1.55 Arial,sans-serif}main{max-width:950px;margin:28px auto;padding:28px;background:#fff;border-radius:12px}h1{font-size:32px;margin:0 0 8px}h2{font-size:19px;margin:12px 0 6px}.eyebrow{font-weight:bold;color:#245d9d;text-transform:uppercase;letter-spacing:.06em}.meta{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin:20px 0}.meta div,.finding{padding:14px;border:1px solid #dce4ee;border-radius:8px;overflow-wrap:anywhere}.finding{margin:10px 0;break-inside:avoid}.metric{display:inline-block;margin:4px 12px 4px 0}.note{white-space:pre-wrap}.muted{color:#526176}.badge{font-weight:bold;color:#334969}.status-observed_issue{color:#983b25}.status-observed_ok{color:#176248}.digest{font:11px/1.4 monospace;overflow-wrap:anywhere}.footer{border-top:1px solid #dce4ee;margin-top:20px;padding-top:14px}@media print{body{background:#fff}main{margin:0;padding:0;max-width:none;border:none}h1{font-size:26px}.finding{break-inside:avoid}.footer{break-inside:avoid}}@media(max-width:640px){main{margin:0;padding:16px}h1{font-size:26px}}
</style></head><body><main><header><p class="eyebrow">Spark Sprint Media Inc. · private audit</p><h1>Website opportunity review</h1><p class="muted">Manual spot check · no automated score or certification</p></header>
<section class="meta" aria-label="Report details"><div><strong>Business</strong><br><?php echo esc_html($d['business']); ?></div><div><strong>Lead-reported website URL</strong><br><?php echo esc_html($d['website']); ?></div><div><strong>Report / lead</strong><br>#<?php echo esc_html((string)$id); ?> / #<?php echo esc_html((string)$d['lead_id']); ?></div><div><strong>Recorded UTC</strong><br><?php echo esc_html($d['recorded_at_utc']); ?></div></section>
<p><strong>Status:</strong> <?php echo esc_html($d['complete']?'All five observation categories entered':'Partial observations · unmeasured areas remain'); ?>. This records the owner's manual observations, not independent testing of the whole site. URL reachability was not checked by this plugin.</p>
<?php foreach(self::sections() as $key=>$label): $f=$d['sections'][$key]; ?>
<section class="finding"><h2><?php echo esc_html($label); ?></h2><p class="badge status-<?php echo esc_attr($f['state']); ?>"><?php echo esc_html(self::states()[$f['state']]); ?></p>
<?php if($key==='speed'): ?><p><span class="metric"><strong>LCP:</strong> <?php echo esc_html($d['lcp_ms']===null?'Not measured':$d['lcp_ms'].' ms'); ?></span><span class="metric"><strong>TTFB:</strong> <?php echo esc_html($d['ttfb_ms']===null?'Not measured':$d['ttfb_ms'].' ms'); ?></span></p><?php endif; ?>
<p class="note"><?php echo esc_html($f['notes']!==''?$f['notes']:'No manually verified observation supplied.'); ?></p></section>
<?php endforeach; ?>
<footer class="footer"><p>Use browser Print / Save as PDF for a reviewed copy. This report is private; sharing requires appropriate authorization. No accessibility, ranking, speed, conversion or legal-compliance guarantee is made.</p><p class="digest">Record SHA-256: <?php echo esc_html($r['digest']); ?></p></footer></main></body></html>
        <?php return (string)ob_get_clean();
    }
    public static function render($row): void {
        if(!self::allowed()||$row->source!=='leads')return;
        echo '<details class="ss-sales-lifecycle"><summary>Lead website audit · manual report builder</summary>';
        $source=self::source($row);
        if(!$source)echo '<p>Lead website unavailable, unsupported or contains query/fragment details. Update the existing lead with a clean public HTTP(S) website URL before creating a report. No network checking is performed.</p>';
        else {
            echo '<p>Lead #'.esc_html((string)$source['lead_id']).' · '.esc_html($source['website']).'. Record observations you have actually verified; leave everything else as Not measured.</p>';
            printf('<form method="post" action="%s"><input type="hidden" name="action" value="ss_sales_audit_save"><input type="hidden" name="assignment_id" value="%d"><input type="hidden" name="source_digest" value="%s">',
                esc_url(admin_url('admin-post.php')),(int)$row->id,esc_attr(self::digest($source)));
            wp_nonce_field('ss_sales_audit_save_'.(int)$row->id);
            foreach(self::sections() as $key=>$label){
                printf('<fieldset><legend>%s</legend><label>Manual observation status <select name="%s_state">',esc_html($label),esc_attr($key));
                foreach(self::states() as $state=>$text)printf('<option value="%s">%s</option>',esc_attr($state),esc_html($text));
                printf('</select></label><label>Verified observation and evidence/source (no personal information)<textarea name="%s_notes" rows="3" maxlength="4000"></textarea></label>',esc_attr($key));
                if($key==='speed')echo '<label>LCP (ms, optional) <input type="number" min="1" max="120000" name="lcp_ms"></label><label>TTFB (ms, optional) <input type="number" min="1" max="120000" name="ttfb_ms"></label><p>For an observed speed finding, enter at least one actual tool reading and its source/time in the notes. Missing metrics will be shown as Not measured.</p>';
                echo '</fieldset>';
            }
            echo '<label><input type="checkbox" name="confirm_observations" value="1" required> I checked this exact lead website and recorded only personally verified observations; all unknowns are marked Not measured.</label><button class="button">Save immutable private audit report</button></form>';
        }
        $ids=get_posts(['post_type'=>self::TYPE,'post_status'=>'private','numberposts'=>10,'fields'=>'ids','orderby'=>'ID','order'=>'DESC',
            'meta_key'=>self::ASSIGNMENT_META,'meta_value'=>(string)$row->id,'suppress_filters'=>true]);
        echo '<h4>Latest 10 private reports</h4>';
        if(!$ids)echo '<p>No audit report records.</p>';
        foreach($ids as $raw){
            $id=(int)$raw;$r=self::record($id,(int)$row->id);if(!$r)continue;
            $eligible=self::eligible($id,(int)$row->id);
            printf('<p>Report #%d · %s · %s <a class="button" href="%s" target="_blank" rel="noopener">Printable HTML / PDF</a></p>',
                $id,esc_html($r['document']['recorded_at_utc']),esc_html($eligible?'Complete current lead report':'Partial / historical report'),
                esc_url(self::print_url($id,(int)$row->id)));
            if($eligible){
                printf('<form method="post" action="%s"><input type="hidden" name="action" value="ss_sales_audit_bind"><input type="hidden" name="assignment_id" value="%d"><input type="hidden" name="report_id" value="%d"><input type="hidden" name="revision" value="%d">',
                    esc_url(admin_url('admin-post.php')),(int)$row->id,$id,(int)$row->lifecycle_revision);
                wp_nonce_field('ss_sales_audit_bind_'.(int)$row->id.'_'.$id);
                echo '<label><input type="checkbox" name="confirm_bind" value="1" required> I reviewed this report and approve it as the audit milestone evidence.</label><button class="button">Bind completed report</button></form>';
            }
        }
        echo '</details>';
    }
}
