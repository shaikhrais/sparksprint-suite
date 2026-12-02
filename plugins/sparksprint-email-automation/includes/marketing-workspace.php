<?php
defined('ABSPATH') || exit;

/** Administrator-only draft assets. The workspace never sends mail or automatically enrolls contacts. */
final class SparkSprint_Email_Marketing_Workspace {
    const POST_TYPE='ss_ea_asset';
    const MAX_JSON=60000;
    const PAGE='ss-email-automation';
    public static function boot(){
        add_action('init',array(__CLASS__,'register'));
        add_action('admin_post_ss_ea_asset_save',array(__CLASS__,'save'));
        add_action('admin_post_ss_ea_asset_preview',array(__CLASS__,'preview'));
    }
    public static function register(){
        $caps=array();
        foreach(array('edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts','read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts','edit_private_posts','edit_published_posts','create_posts') as $cap) $caps[$cap]='manage_options';
        register_post_type(self::POST_TYPE,array('public'=>false,'publicly_queryable'=>false,'exclude_from_search'=>true,'show_ui'=>false,'show_in_menu'=>false,'show_in_rest'=>false,'rewrite'=>false,'query_var'=>false,'map_meta_cap'=>false,'capabilities'=>$caps,'supports'=>array('title','editor'),'can_export'=>false));
    }
    private static function guard($action){
        if(!current_user_can('manage_options')||is_multisite())wp_die('Access denied','',array('response'=>403));
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('POST required','',array('response'=>405));
        check_admin_referer($action);
    }
    private static function input($key){
        return isset($_POST[$key])&&is_string($_POST[$key])?wp_unslash($_POST[$key]):'';
    }
    private static function id($value){
        return is_string($value)&&preg_match('/^[1-9][0-9]{0,17}$/D',$value)?(int)$value:0;
    }
    private static function line($value,$max=120){
        return is_string($value)&&strlen($value)<=$max&&!preg_match('/[\x00-\x1f\x7f]/',$value)?trim(sanitize_text_field($value)):'';
    }
    private static function url($args=array()){
        return add_query_arg(array_merge(array('page'=>self::PAGE,'workspace'=>'marketing'),$args),admin_url('admin.php'));
    }
    public static function digest($data){
        return hash('sha256',wp_json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE));
    }
    private static function parse($raw){
        if(!is_string($raw)||strlen($raw)>self::MAX_JSON)throw new InvalidArgumentException('Draft is too large.');
        $data=json_decode($raw,true,24);
        if(!is_array($data)||json_last_error()!==JSON_ERROR_NONE)throw new InvalidArgumentException('Enter valid bounded JSON.');
        return $data;
    }
    public static function normalize_asset($kind,$data){
        if($kind==='template'){
            return SparkSprint_Email_Template_Renderer::normalize($data);
        }
        if($kind==='segment'){
            $result=SparkSprint_Email_Audience::normalize_segment($data);
            if(is_wp_error($result)) throw new InvalidArgumentException($result->get_error_message());
            return $result;
        }
        if($kind==='coupon'){
            $quote=SparkSprint_Email_Campaign_Reporting::validate_coupon_draft($data,time());
            if(empty($quote['ok']))throw new InvalidArgumentException('Coupon proposal failed restrictions or margin validation.');
            return array('spec'=>$data,'quote'=>$quote);
        }
        if($kind==='campaign'){
            $title=self::line($data['title']??'');
            $template=self::id((string)($data['template']??''));
            $segment=self::id((string)($data['segment']??''));
            $flow=self::id((string)($data['flow']??''));
            $t=self::get($template,'template');$s=self::get($segment,'segment');
            $f=$flow?SparkSprint_Email_Automation::flow($flow):false;
            if(!$title||!$t||!$s||!$f)throw new InvalidArgumentException('Choose an existing immutable template, segment and workflow revision.');
            return array('title'=>$title,'template'=>$template,'template_digest'=>$t['digest'],'segment'=>$segment,'segment_digest'=>$s['digest'],'flow'=>$flow,'flow_digest'=>$f['digest'],'state'=>'draft_only');
        }
        throw new InvalidArgumentException('Unsupported draft type.');
    }
    public static function get($id,$kind=null){
        if(!is_int($id)||$id<1)return false;
        $post=get_post($id);
        if(!$post||$post->post_type!==self::POST_TYPE||$post->post_status!=='private')return false;
        $row=json_decode($post->post_content,true,24);
        if(!is_array($row)||!isset($row['kind'],$row['data'],$row['digest'],$row['title'],$row['created_by'])||($kind!==null&&$row['kind']!==$kind)||!in_array($row['kind'],array('template','segment','campaign','coupon'),true))return false;
        $payload=array('kind'=>$row['kind'],'title'=>$row['title'],'data'=>$row['data'],'parent'=>(int)($row['parent']??0),'created_by'=>(int)$row['created_by']);
        if(!is_string($row['digest'])||!hash_equals($row['digest'],self::digest($payload)))return false;
        $row['id']=(int)$post->ID;return $row;
    }
    public static function list_assets($kind=null){
        $out=array();
        $posts=get_posts(array('post_type'=>self::POST_TYPE,'post_status'=>'private','numberposts'=>100,'orderby'=>'ID','order'=>'DESC','suppress_filters'=>true));
        foreach($posts as $post){$rec=self::get((int)$post->ID,$kind);if($rec)$out[]=$rec;}
        return $out;
    }
    public static function save(){
        self::guard('ss_ea_asset_save');
        try{
            $kind=self::input('kind');$title=self::line(self::input('title'));
            $parent=self::id(self::input('parent')); 
            if(!$title||($parent&&!self::get($parent,$kind)))throw new InvalidArgumentException('Invalid title or parent revision.');
            if($kind==='campaign'){
                $data=array('title'=>$title,'template'=>self::input('template'),'segment'=>self::input('segment'),'flow'=>self::input('flow'));
            }else $data=self::parse(self::input('spec'));
            $normalized=self::normalize_asset($kind,$data);
            $payload=array('kind'=>$kind,'title'=>$title,'data'=>$normalized,'parent'=>$parent,'created_by'=>get_current_user_id());
            $row=$payload+array('digest'=>self::digest($payload));
            $json=wp_json_encode($row,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
            if(!is_string($json)||strlen($json)>self::MAX_JSON)throw new InvalidArgumentException('Draft too large.');
            $id=wp_insert_post(wp_slash(array('post_type'=>self::POST_TYPE,'post_status'=>'private','post_title'=>$title,'post_content'=>$json)),true);
            if(is_wp_error($id)||!$id||!self::get($id,$kind))throw new RuntimeException('Draft storage failed.');
            $redirect=array('result'=>'saved','asset'=>(int)$id);
        }catch(Throwable $e){
            $redirect=array('result'=>'invalid');
        }
        // Keep the native redirect outside the storage exception handler. Redirect hooks
        // may signal the completed navigation during the disposable WordPress smoke test.
        wp_safe_redirect(self::url($redirect),303);exit;
    }
    /** Preview only. This form never loads a recipient address or runs a delivery action. */
    public static function preview(){
        self::guard('ss_ea_asset_preview');$asset=self::get(self::id(self::input('asset')));
        if(!$asset)wp_die('Draft unavailable','',array('response'=>404));
        $kind=$asset['kind'];$result=array();
        try{
            if($kind==='template')$result=SparkSprint_Email_Template_Renderer::render($asset['data'],array(),true);
            elseif($kind==='segment'){
                $lead=self::id(self::input('lead'));
                if($lead){
                    if(!class_exists('SparkSprint_Notifications')||!is_callable(array('SparkSprint_Notifications','blocked'))||self::has_tag_rule($asset['data']['rules']))throw new InvalidArgumentException('Authoritative suppression or tag evidence unavailable.');
                    $ctx=SparkSprint_Email_Automation::read_context($lead,$asset['data']['purpose']);
                    if(is_wp_error($ctx))throw new InvalidArgumentException('Lead context unavailable.');
                    global $wpdb;
                    $record=$wpdb->get_row($wpdb->prepare('SELECT source FROM %i WHERE id=%d',SparkSprint_Leads::table(),$lead),ARRAY_A);
                    if(!$record)throw new InvalidArgumentException('Lead source unavailable.');
                    $ctx['source']=(string)$record['source'];$ctx['tags']=array();
                }else{
                    $ctx=SparkSprint_Email_Automation::sample_context(self::input('sample_stage'));$ctx['id']=1;$ctx['sample']=true;
                    $ctx['source']='Website request';$ctx['tags']=array('Synthetic');$ctx['reply_consent']=1;
                }
                $version=$lead&&defined('SparkSprint_Leads::CONSENT_VERSION')?SparkSprint_Leads::CONSENT_VERSION:'synthetic-v1';
                $result=SparkSprint_Email_Audience::preview(array($ctx),$asset['data'],$version,time(),1);
                if(is_wp_error($result))throw new InvalidArgumentException($result->get_error_message());
            }else throw new InvalidArgumentException('Use the linked flow rehearsal separately.');
        }catch(Throwable $e){wp_die(esc_html('Preview unavailable: '.$e->getMessage()),'',array('response'=>400));}
        // Render a minimal private screen, not user-controlled HTML in the admin DOM.
        nocache_headers();header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Draft preview</title><style>body{font:16px system-ui;background:#f0f4f8;margin:20px;color:#18334a}main{max-width:1100px;margin:auto}iframe{border:1px solid #bac9d8;width:100%;height:700px;display:block;margin:auto;background:white}pre{white-space:pre-wrap;overflow-wrap:anywhere;background:white;padding:16px}select{padding:8px}a{color:#1761a6}</style></head><body><main><a href="'.esc_url(self::url()).'">← Back to marketing workspace</a><h1>'.esc_html($asset['title']).'</h1><p>Draft preview only · no delivery</p>';
        if($kind==='template'){
            $html=(string)($result['html']??'');$text=(string)($result['text']??'');
            echo '<p><strong>Subject:</strong> '.esc_html($result['subject']??'').'</p><label>Device <select id="ss-device"><option value="320">Small phone (320 px)</option><option value="390">Phone (390 px)</option><option value="768">Tablet (768 px)</option><option value="960" selected>Desktop (960 px)</option></select></label>';
            echo '<iframe id="ss-preview" title="Sandboxed responsive email" sandbox="" referrerpolicy="no-referrer" style="max-width:960px" srcdoc="'.esc_attr($html).'"></iframe><h2>Plain text alternative</h2><pre>'.esc_html($text).'</pre>';
            echo '<script>document.getElementById("ss-device").addEventListener("change",function(){var n=Number(this.value);if([320,390,768,960].indexOf(n)>=0){document.getElementById("ss-preview").style.maxWidth=n+"px";}});</script>';
        }else echo '<h2>Audience eligibility rehearsal</h2><p>One internal lead or fictional sample only; no enrollment.</p><pre>'.esc_html(wp_json_encode($result,JSON_PRETTY_PRINT)).'</pre>';
        echo '</main></body></html>';exit;
    }
    private static function has_tag_rule($group){
        foreach($group['rules']??array() as $rule){
            if(isset($rule['op'])&&self::has_tag_rule($rule))return true;
            if(($rule['field']??'')==='tag')return true;
        }
        return false;
    }
    public static function example_template(){
        return array('title'=>'Audit welcome','subject'=>'Welcome, {{first_name}}','preheader'=>'Your audit request','brand'=>array('name'=>'SparkSprint','primary'=>'#173b55','background'=>'#eef3f7','text'=>'#172f42'),'sender'=>array('name'=>'Spark Sprint Media Inc.','address'=>'PREVIEW ONLY - replace with verified mailing address','email'=>'info@sparksprint.ca'),'unsubscribe_url'=>'{{unsubscribe_url}}','blocks'=>array(
            array('type'=>'heading','text'=>'Your website audit'),
            array('type'=>'text','text'=>'Hello {{first_name}}, thank you for requesting an audit.'),
            array('type'=>'cta','label'=>'View our services','url'=>'https://sparksprint.ca/services/'),
            array('type'=>'separator'),array('type'=>'footer','text'=>'Marketing preferences')
        ));
    }
    public static function nav($active='flows'){
        echo '<nav class="ss-ea-tabs" aria-label="Email marketing sections"><a class="button '.($active==='flows'?'button-primary':'').'" href="'.esc_url(admin_url('admin.php?page='.self::PAGE)).'">Visual automations</a> <a class="button '.($active==='marketing'?'button-primary':'').'" href="'.esc_url(self::url()).'">Marketing workspace</a> <a class="button '.($active==='preferences'?'button-primary':'').'" href="'.esc_url(self::url(array('workspace'=>'preferences'))).'">Consent &amp; preferences</a> <a class="button '.($active==='newsletter'?'button-primary':'').'" href="'.esc_url(self::url(array('workspace'=>'newsletter'))).'">Newsletter subscribers</a></nav>';
    }
    private static function field($name,$value,$label){
        echo '<label>'.esc_html($label).'<input type="text" name="'.esc_attr($name).'" maxlength="120" value="'.esc_attr($value).'" required></label>';
    }
    private static function json_form($kind,$spec,$edit=false){
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_ea_asset_save"><input type="hidden" name="kind" value="'.esc_attr($kind).'"><input type="hidden" name="parent" value="'.(int)($edit['id']??0).'">';
        wp_nonce_field('ss_ea_asset_save');
        self::field('title',$edit['title']??($kind==='template'?($spec['title']??''):''),ucfirst($kind).' revision name');
        echo '<div class="'.($kind==='coupon'?'ss-ea-coupon-spec':'ss-ea-spec-editor').'" data-kind="'.esc_attr($kind).'"><div class="ss-ea-editor-controls"></div><details class="ss-ea-json" open><summary>Advanced declarative specification</summary><label>JSON (no executable code)<textarea name="spec" rows="13" maxlength="'.self::MAX_JSON.'" required>'.esc_textarea(wp_json_encode($edit['data']??$spec,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)).'</textarea></label>'.($kind==='coupon'?'':'<button class="button ss-ea-reload-editor" type="button">Load JSON into editor</button>').'</details><p class="ss-ea-spec-status" role="status"></p></div><button class="button button-primary">Save immutable '.esc_html($kind).' draft</button></form>';
    }
    private static function choose($name,$rows,$label){
        echo '<label>'.esc_html($label).'<select name="'.esc_attr($name).'" required><option value="">Select revision</option>';
        foreach($rows as $row)echo '<option value="'.(int)$row['id'].'">#'.(int)$row['id'].' · '.esc_html($row['title']).'</option>';
        echo '</select></label>';
    }
    private static function synthetic_examples(){
        echo '<h2>Execution and reporting rehearsal (fictional)</h2><p>These calculations exercise the offline planner; there is no background worker, transport or live data.</p>';
        try{
            $now=time();
            $actions=array(array('type'=>'wait','seconds'=>3600),array('type'=>'draft_email','content_digest'=>hash('sha256','fictional welcome draft')),array('type'=>'end'));
            $approval=SparkSprint_Email_Execution_Planner::approval('demo-only',1,SparkSprint_Email_Execution_Planner::content_digest($actions),array(1),1,$now);
            $snap=array('campaign_id'=>'demo-only','version'=>1,'actions'=>$actions,'audience_digest'=>$approval['audience_digest']);
            $job=SparkSprint_Email_Execution_Planner::enqueue($approval,$snap,1,'demo-event',$now);
            $evidence=array('verified'=>true,'contact_id'=>1,'purpose'=>'marketing','observed_at'=>$now,'consent'=>true,'opt_out'=>false,'converted'=>false);
            $job=SparkSprint_Email_Execution_Planner::transition($job,array('op'=>'claim','expected_revision'=>$job['revision'],'worker'=>'demo-only'),$evidence,$now);
            $job=SparkSprint_Email_Execution_Planner::transition($job,array('op'=>'wait','expected_revision'=>$job['revision'],'lease'=>$job['lease']['token']),$evidence,$now);
            echo '<p><strong>Mock execution:</strong> '.esc_html($job['status']).' · next fictional action after 1 hour. No scheduled event created.</p>';
            $events=array();
            foreach(array('sent','accepted','delivered','click') as $j=>$kind)$events[]=array('campaign_id'=>'demo-only','provider'=>'synthetic','event_id'=>'event-'.$j,'message_id'=>'message-1','recipient_key'=>'sample-1','variant_id'=>'a','type'=>$kind,'occurred_at'=>$now-10+$j,'provenance'=>'synthetic');
            $config=array('campaign_id'=>'demo-only','mode'=>'synthetic','currency'=>'CAD','as_of'=>$now,'attribution_window_seconds'=>3600);
            $report=SparkSprint_Email_Campaign_Reporting::summarize($events,array(),$config);
            if(!empty($report['ok']))echo '<div class="ss-ea-metrics"><span>Fictional sent <b>'.(int)$report['summary']['events']['sent']['unique_messages'].'</b></span> <span>Fictional delivered <b>'.(int)$report['summary']['events']['delivered']['unique_messages'].'</b></span> <span>Fictional clicks <b>'.(int)$report['summary']['events']['click']['unique_messages'].'</b></span> <span>Fictional paid orders <b>'.(int)$report['summary']['attributed_orders'].'</b></span></div>';
        }catch(Throwable $e){echo '<p>Offline rehearsal is unavailable.</p>';}
    }
    private static function engagement_examples(){
        echo '<h2>Campaign activity timeline</h2><p><strong>Live telemetry: not measured.</strong> No mail provider delivery events or recipient tracking are connected. Opening is an estimate, not proof of reading; no response is not proof of ignoring.</p>';
        $now=time();$scope=array('campaign_id'=>'fictional-campaign','message_id'=>'fictional-message','recipient_key'=>'fictional-person');
        $context=$scope+array('mode'=>'synthetic','observation_start'=>$now-3600,'as_of'=>$now,'wait_seconds'=>172800,'consent_allowed'=>true,'allowed_action_ids'=>array('book_consultation'),'coverage'=>array());
        $events=array();$types=array('sent','accepted','delivered','open','click','action');
        foreach($types as $i=>$type){
            $event=$scope+array('source'=>$type==='action'?'first_party':'provider','source_id'=>'fictional','event_id'=>'sample-'.$i,'type'=>$type,'occurred_at'=>$now-300+$i*30,'provenance'=>'synthetic');
            if($type==='open')$event['origin']='privacy_proxy';
            if($type==='click')$event['origin']='link_scanner';
            if($type==='action')$event+=array('origin'=>'recipient_confirmed','recipient_verified'=>true,'intent_verified'=>true,'action_id'=>'book_consultation');
            $events[]=$event;
        }
        $result=SparkSprint_Email_Engagement_Timeline::derive($events,$context);
        if(!empty($result['ok'])){
            echo '<h3>Fictional demonstration only</h3><table class="widefat striped"><thead><tr><th>Event</th><th>Origin</th><th>Reviewed response</th></tr></thead><tbody>';
            foreach($result['timeline'] as $e)echo '<tr><td>'.esc_html(ucwords(str_replace('_',' ',$e['type']))).'</td><td>'.esc_html(str_replace('_',' ',$e['origin'])).'</td><td>'.($e['confirmed_recipient_intent']?'Explicit action (sample)':'Not proof of recipient action').'</td></tr>';
            echo '</tbody></table><p>Example branch: '.esc_html(str_replace('_',' ',$result['response_status'])).'. No action executed.</p>';
        }
        echo '<h3>Optional image-load signal (disabled)</h3><p>The local 1 × 1 pixel fixture can rehearse an estimated open after separate measurement opt-in. It is not delivered or hosted publicly, and no read, location, or device is inferred.</p>';
        echo '<h3>Approved action types</h3><p>Choose these in the template designer. Destinations require their own verification before any active links can be used.</p><div class="ss-ea-seeds" aria-label="Action button catalogue">';
        foreach(SparkSprint_Email_Action_Catalog::all() as $action)echo '<span class="button" aria-disabled="true">'.esc_html($action['label']).'</span> ';
        echo '</div>';
    }
    public static function screen(){
        if(!current_user_can('manage_options')||is_multisite())wp_die('Access denied','',array('response'=>403));
        echo '<div class="wrap ss-ea ss-ea-marketing"><h1>Marketing workspace</h1>';
        self::nav('marketing');
        echo '<aside class="ss-ea-workspace-notice" aria-label="Workspace limitations"><span class="ss-ea-state">Draft only</span><p><strong>Build and rehearse, without sending.</strong> No contacts are enrolled, no delivery provider is connected, and no mail is sent. All changes here save draft revisions only.</p></aside>';
        $result=isset($_GET['result'])&&is_string($_GET['result'])?sanitize_key(wp_unslash($_GET['result'])):'';
        if($result==='saved')echo '<div class="notice notice-success"><p>Immutable draft saved.</p></div>';
        if($result==='invalid')echo '<div class="notice notice-error"><p>Invalid draft or missing linked revision; no change saved.</p></div>';
        $edit=isset($_GET['edit_asset'])&&is_string($_GET['edit_asset'])?self::get(self::id(wp_unslash($_GET['edit_asset']))):false;
        $templates=self::list_assets('template');$segments=self::list_assets('segment');$campaigns=self::list_assets('campaign');$coupons=self::list_assets('coupon');
        echo '<div class="ss-ea-metrics"><span>Templates <b>'.count($templates).'</b></span> <span>Segments <b>'.count($segments).'</b></span> <span>Campaign drafts <b>'.count($campaigns).'</b></span></div>';
        global $wpdb;$flows=$wpdb->get_results($wpdb->prepare('SELECT id,title FROM %i ORDER BY id DESC LIMIT 100',SparkSprint_Email_Automation::flows()),ARRAY_A);
        $flow_url=admin_url('admin.php?page='.self::PAGE);
        $steps=array(
            array('ss-ea-template','1','Design email',count($templates)>0,'Create reusable content'),
            array('ss-ea-audience','2','Choose audience',count($segments)>0,'Consent and CRM filters'),
            array('ss-ea-flow','3','Build automation',!empty($flows),'Triggers, timing and branches'),
            array('ss-ea-campaign','4','Assemble campaign',count($campaigns)>0,'Link exact draft revisions'),
            array('ss-ea-review','5','Review and rehearse',false,'Check drafts and sample results')
        );
        echo '<nav class="ss-ea-wizard-nav" aria-label="Campaign preparation steps"><ol>';
        foreach($steps as $step)echo '<li><a href="#'.esc_attr($step[0]).'"><span class="ss-ea-step-number">'.esc_html($step[1]).'</span><span><strong>'.esc_html($step[2]).'</strong><small>'.esc_html($step[4]).'</small><span class="ss-ea-step-state">'.($step[3]?'Draft available':($step[1]==='5'?'Review required':'Not yet saved')).'</span></span></a></li>';
        echo '</ol></nav><nav class="ss-ea-workspace-secondary" aria-label="Optional marketing tools"><a href="#ss-ea-library">Campaign blueprint library</a><a href="#ss-ea-offer">Offer and discount proposal</a><a href="#ss-ea-activity">Activity and measurement rehearsal</a></nav>';
        self::section_start('ss-ea-template','1','Design your email','Responsive template designer: choose safe structured blocks. Save a draft, then preview the HTML and plain text at phone, tablet and desktop widths.');
        $example=self::example_template();
        $seed=isset($_GET['template_seed'])&&is_string($_GET['template_seed'])?sanitize_key(wp_unslash($_GET['template_seed'])):'';
        echo '<h3>Start with a template</h3><div class="ss-ea-seeds" aria-label="Template gallery">';
        foreach(glob(__DIR__.'/../assets/email-templates/*.json')?:array() as $file){
            $key=basename($file,'.json');$data=json_decode(file_get_contents($file),true);
            if(!is_array($data)||!isset($data['title']))continue;
            echo '<a class="button" href="'.esc_url(self::url(array('template_seed'=>$key)).'#ss-ea-template').'">'.esc_html($data['title']).'</a> ';
            if($key===$seed)$example=$data;
        }
        echo '</div>';
        self::json_form('template',$example,$edit&&$edit['kind']==='template'?$edit:false);
        self::section_end('ss-ea-audience','Next: choose audience');
        self::section_start('ss-ea-audience','2','Choose your audience','Define a purpose and CRM filter rules. Preview one lead before linking a campaign. Permission and opt-outs fail closed.');
        $segment=array('purpose'=>'marketing','rules'=>array('op'=>'all','rules'=>array(array('field'=>'stage','operator'=>'is','value'=>'New'))));
        self::json_form('segment',$segment,$edit&&$edit['kind']==='segment'?$edit:false);
        self::section_end('ss-ea-flow','Next: build automation');
        self::section_start('ss-ea-flow','3','Build automation','Use the visual flow editor to choose a trigger, wait, draft email and branching conditions. Workflows remain offline rehearsals.');
        echo '<a class="button button-primary" href="'.esc_url($flow_url).'">Open visual automation editor</a>';
        echo '<p>'.(!empty($flows)?'Available saved flow revisions: '.count($flows).'.':'No flow saved yet. Build and save one before assembling your campaign.').'</p>';
        self::section_end('ss-ea-campaign','Next: assemble campaign');
        self::section_start('ss-ea-campaign','4','Assemble a campaign','Freeze the exact template, audience and visual flow revisions. This does not authorize delivery.');
        if(!$templates||!$segments||!$flows)echo '<p class="ss-ea-help">Complete the first three steps to make each revision available in the selectors below.</p>';

        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_ea_asset_save"><input type="hidden" name="kind" value="campaign">';
        wp_nonce_field('ss_ea_asset_save');self::field('title','','Campaign title');
        self::choose('template',$templates,'Content revision');self::choose('segment',$segments,'Audience revision');self::choose('flow',$flows?:array(),'Workflow revision');
        echo '<button class="button button-primary"'.(!$templates||!$segments||!$flows?' disabled':'').'>Save campaign draft</button></form>';
        self::section_end('ss-ea-review','Next: review drafts');
        self::section_start('ss-ea-review','5','Review saved drafts','Review template, audience and campaign revisions. Use previews and complete a separate automation rehearsal. Draft availability does not mean a campaign is approved.');
        if(!$templates&&!$segments&&!$campaigns&&!$coupons)echo '<p class="ss-ea-help">No saved drafts yet. Start at step 1 to create your first email.</p>';
        foreach(array_merge($templates,$segments,$campaigns,$coupons) as $row){
            echo '<section class="ss-ea-record"><strong>#'.(int)$row['id'].' · '.esc_html($row['kind']).' · '.esc_html($row['title']).'</strong><p>Revision fingerprint: <code>'.esc_html(substr($row['digest'],0,16)).'</code></p>';
            if(in_array($row['kind'],array('template','segment'),true)){
                echo '<p><a class="button" href="'.esc_url(self::url(array('edit_asset'=>$row['id'])).($row['kind']==='template'?'#ss-ea-template':'#ss-ea-audience')).'">Edit as new revision</a></p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_ea_asset_preview"><input type="hidden" name="asset" value="'.(int)$row['id'].'">';
                wp_nonce_field('ss_ea_asset_preview');
                if($row['kind']==='segment'){echo '<label>CRM lead ID (0 = fictional sample)<input type="number" name="lead" value="0" min="0"></label><label>Sample stage<select name="sample_stage">';foreach(SparkSprint_Email_Automation::stages() as $stage)echo '<option>'.esc_html($stage).'</option>';echo '</select></label>';}
                echo '<button class="button">Preview only</button></form>';
            }elseif($row['kind']==='coupon'){
                $quote=$row['data']['quote'];
                echo '<p>Draft only. Minimum-price example: discount '.esc_html($quote['currency']).' '.number_format_i18n($quote['discount_at_minimum_price_cents']/100,2).'; contribution '.number_format_i18n($quote['contribution_at_minimum_price_cents']/100,2).'. No code issued.</p>';
            }else echo '<p>Content #'.(int)$row['data']['template'].' · Audience #'.(int)$row['data']['segment'].' · Workflow #'.(int)$row['data']['flow'].' · draft only</p>';
            echo '</section>';
        }
        self::section_end('ss-ea-activity','Review fictional activity');
        self::section_start('ss-ea-offer','Optional','Offer and discount proposal','Validate expiry, scope, use limits and minimum contribution. This does not generate a coupon code or activate a discount.');
        $now=time();
        $offer=array('discount_type'=>'percentage','discount_value'=>1000,'currency'=>'CAD','starts_at'=>$now+3600,'expires_at'=>$now+604800,'max_total_uses'=>10,'max_uses_per_customer'=>1,'no_stack'=>true,'eligible_service_ids'=>array('example-service'),'minimum_price_cents'=>59900,'maximum_direct_cost_cents'=>35000,'maximum_campaign_cost_per_sale_cents'=>1000,'minimum_contribution_cents'=>10000);
        self::json_form('coupon',$offer);
        self::section_end();
        self::section_start('ss-ea-activity','Optional','Activity and measurement','Only fictional events are shown. No provider connection or real recipient activity is enabled.');
        self::synthetic_examples();
        self::engagement_examples();
        self::section_end();
        self::section_start('ss-ea-library','Optional','Campaign blueprint library','Browse suggested lifecycle sequences. Copy and edit the subjects and body drafts; nothing is enrolled or sent.');
        echo '<div class="ss-ea-blueprints">';
        foreach(SparkSprint_Email_Campaign_Catalog::all() as $item){
            if(!is_array($item))continue;
            echo '<details class="ss-ea-record ss-ea-blueprint"><summary><strong>'.esc_html($item['title']??'Campaign blueprint').'</strong><span class="ss-ea-step-state">'.esc_html(ucfirst($item['purpose']??'draft')).' · '.count($item['steps']??array()).' draft emails</span></summary><p>'.esc_html(is_string($item['trigger']??null)?$item['trigger']:'').'</p><p>'.esc_html(is_string($item['timing']??null)?$item['timing']:'').'</p>';
            if(!empty($item['evidence'])&&is_array($item['evidence']))echo '<p><strong>Required evidence:</strong> '.esc_html(implode('; ',$item['evidence'])).'</p>';
            if(!empty($item['stop_conditions'])&&is_array($item['stop_conditions']))echo '<p><strong>Stop when:</strong> '.esc_html(implode('; ',$item['stop_conditions'])).'</p>';
            foreach($item['steps']??array() as $step){if(is_array($step))echo '<details><summary>'.esc_html($step['label']??'Email draft').' · '.(int)($step['delay_hours']??0).' hours</summary><p><strong>'.esc_html($step['subject']??'').'</strong></p><pre>'.esc_html($step['body']??'').'</pre></details>';}
            echo '</details>';
        }
        echo '</div>';
        self::section_end('ss-ea-template','Back to email design');
        echo '</div>';
    }
    private static function section_start($id,$number,$title,$description){
        echo '<section class="ss-ea-workspace-section" id="'.esc_attr($id).'" aria-labelledby="'.esc_attr($id).'-title"><header><span class="ss-ea-workspace-kicker">'.esc_html($number==='Optional'?'Optional tool':'Step '.$number).'</span><h2 id="'.esc_attr($id).'-title">'.esc_html($title).'</h2><p>'.esc_html($description).'</p></header>';
    }
    private static function section_end($target='',$label=''){
        if($target!=='')echo '<footer><a href="#'.esc_attr($target).'" class="button">'.esc_html($label).' ↓</a></footer>';
        echo '</section>';
    }
}

