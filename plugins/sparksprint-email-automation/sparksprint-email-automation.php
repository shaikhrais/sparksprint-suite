<?php
/**
 * Plugin Name: SparkSprint Email Automation
 * Description: Independent private email workflow draft builder and consent-aware rehearsals. Never sends or schedules email.
 * Version: 0.2.8
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * Text Domain: sparksprint-email-automation
 */
defined('ABSPATH') || exit;
require_once __DIR__.'/includes/audience.php';
require_once __DIR__.'/includes/template-renderer.php';
require_once __DIR__.'/includes/campaign-catalog.php';
require_once __DIR__.'/includes/execution-planner.php';
require_once __DIR__.'/includes/campaign-reporting.php';
require_once __DIR__.'/includes/engagement-timeline.php';
require_once __DIR__.'/includes/open-signal-rehearsal.php';
require_once __DIR__.'/includes/preferences-store.php';
require_once __DIR__.'/includes/preferences-admin.php';
require_once __DIR__.'/includes/rehearsal-queue-store.php';
require_once __DIR__.'/includes/marketing-workspace.php';
require_once __DIR__.'/includes/newsletter.php';

final class SparkSprint_Email_Automation {
    const VERSION='0.2.8';
    const SCHEMA_VERSION='0.1.0';
    const CAP='manage_options';
    const PAGE='ss-email-automation';
    const SCHEMA='ss_email_automation_schema';
    const MAX_STEPS=12;
    const TTL=86400;

    public static function boot() {
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_enqueue_scripts',array(__CLASS__,'assets'));
        add_action('admin_post_ss_ea_save',array(__CLASS__,'save'));
        add_action('admin_post_ss_ea_rehearse',array(__CLASS__,'rehearse'));
        add_action('admin_post_ss_ea_approve',array(__CLASS__,'approve'));
        register_activation_hook(__FILE__,array(__CLASS__,'install'));
        SparkSprint_Email_Marketing_Workspace::boot();
        SparkSprint_Newsletter::boot();
        SparkSprint_Email_Preferences_Admin::boot();
        add_action('admin_post_ss_ea_preferences_setup',array(__CLASS__,'setup_preferences'));
    }
    public static function flows() { global $wpdb; return $wpdb->prefix.'ss_email_flows'; }
    public static function runs() { global $wpdb; return $wpdb->prefix.'ss_email_runs'; }

    public static function install($network=false) {
        if ($network || is_multisite()) wp_die('Single-site activation only.');
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $f=self::flows(); $r=self::runs(); $charset=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE $f (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
            title varchar(160) NOT NULL,
            trigger_key varchar(40) NOT NULL,
            steps_json longtext NOT NULL,
            digest char(64) NOT NULL,
            created_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY parent_id (parent_id)
        ) $charset;");
        dbDelta("CREATE TABLE $r (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            flow_id bigint(20) unsigned NOT NULL,
            flow_digest char(64) NOT NULL,
            crm_id bigint(20) unsigned NOT NULL DEFAULT 0,
            event_key varchar(40) NOT NULL,
            context_digest char(64) NOT NULL,
            plan_json text NOT NULL,
            status varchar(32) NOT NULL,
            reason varchar(120) NOT NULL DEFAULT '',
            created_by bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            approved_by bigint(20) unsigned NOT NULL DEFAULT 0,
            approved_at datetime NULL,
            PRIMARY KEY  (id),
            KEY flow_id (flow_id),
            KEY status (status)
        ) $charset;");
        foreach (array($f,$r) as $table) {
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))!==$table)
                wp_die('Could not initialize private email automation storage.');
        }
        update_option(self::SCHEMA,self::SCHEMA_VERSION,false);
        $prefs=SparkSprint_Email_Preferences_Store::install($network);
        if(is_wp_error($prefs))wp_die('Could not initialize private preference ledger.');
    }

    public static function triggers() { return array('manual'=>'Manual enrollment (rehearsal)','lead_created'=>'Lead created','lead_status_changed'=>'Lead status changed','consent_recorded'=>'Marketing consent recorded','consultation_booked'=>'Consultation booked'); }
    public static function stages() { return array('New','Qualified','Contacted','Interested','Appointment Booked','Proposal Sent','Negotiation','Won','Lost'); }
    public static function types() { return array('condition'=>'If lead stage matches','branch'=>'If / else: CRM stage','jump'=>'Go to step','end'=>'End path','wait'=>'Wait (hours)','draft_email'=>'Prepare email draft','internal_task'=>'Internal task suggestion'); }
    private static function line($value,$max) {
        if (!is_string($value) || strlen($value)>$max || preg_match('/[\x00-\x1F\x7F]/',$value)) return '';
        return trim(sanitize_text_field($value));
    }
    private static function body($value,$max) {
        if (!is_string($value) || strlen($value)>$max || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$value)) return '';
        return trim(sanitize_textarea_field($value));
    }
    // Forward-only targets; zero means stop. Stable legacy flows retain their original digest.
    private static function target($value) {
        if (!is_scalar($value)||!preg_match('/^(0|[1-9][0-9]?)$/D',(string)$value)) return null;
        return (int)$value;
    }
    public static function normalize($rows) {
        if (!is_array($rows) || count($rows)>self::MAX_STEPS) return new WP_Error('invalid_steps','Choose at most twelve automation steps.');
        $out=array(); $delay=0; $action=false;
        foreach ($rows as $row) {
            if (!is_array($row) || !isset($row['type']) || !is_string($row['type'])) return new WP_Error('invalid_steps','Invalid step.');
            $type=$row['type']; if ($type==='') continue;
            if (!isset(self::types()[$type])) return new WP_Error('invalid_steps','Unknown step type.');
            if ($type==='condition') {
                $stage=$row['stage']??null;
                if (!is_string($stage)||!in_array($stage,self::stages(),true)) return new WP_Error('invalid_condition','Choose a known CRM stage.');
                $out[]=array('type'=>$type,'stage'=>$stage);
            } elseif ($type==='branch') {
                $stage=$row['branch_stage']??($row['stage']??null);
                $yes=self::target($row['yes']??null); $no=self::target($row['no']??null);
                if (!is_string($stage)||!in_array($stage,self::stages(),true)||$yes===null||$no===null||$yes===$no)
                    return new WP_Error('invalid_branch','Choose a stage and two distinct branch destinations.');
                $out[]=array('type'=>$type,'stage'=>$stage,'yes'=>$yes,'no'=>$no);
            } elseif ($type==='jump') {
                $target=self::target($row['target']??null);
                if ($target===null||$target===0) return new WP_Error('invalid_jump','Choose a later step.');
                $out[]=array('type'=>$type,'target'=>$target);
            } elseif ($type==='end') {
                $out[]=array('type'=>$type);
            } elseif ($type==='wait') {
                $hours=$row['hours']??null;
                if (!is_scalar($hours)||!preg_match('/^[0-9]{1,3}$/D',(string)$hours)||(int)$hours<1||(int)$hours>720)
                    return new WP_Error('invalid_wait','Wait must be 1 to 720 hours.');
                $delay+=(int)$hours;
                if ($delay>2160) return new WP_Error('invalid_wait','Combined waits exceed 90 days.');
                $out[]=array('type'=>$type,'hours'=>(int)$hours);
            } elseif ($type==='draft_email') {
                $subject=self::line($row['subject']??null,160);
                $body=self::body($row['body']??null,4000);
                $sender=self::line($row['sender']??null,160);
                $contact=self::line($row['contact']??null,240);
                $unsubscribe=self::line($row['unsubscribe']??null,240);
                if (!$subject || !$body || !$sender || !$contact || !$unsubscribe)
                    return new WP_Error('missing_draft','Email draft requires subject, body, sender identity, contact and unsubscribe instruction. Review that a real unsubscribe works separately before sending.');
                $out[]=array('type'=>$type,'subject'=>$subject,'body'=>$body,'sender'=>$sender,'contact'=>$contact,'unsubscribe'=>$unsubscribe);
                $action=true;
            } else {
                $task=self::line($row['task']??null,240);
                if (!$task) return new WP_Error('missing_task','Enter an internal task suggestion.');
                $out[]=array('type'=>$type,'task'=>$task); $action=true;
            }
        }
        if (!$action || !$out) return new WP_Error('missing_action','Add at least one draft email or internal task suggestion.');
        $count=count($out);
        $graph=false;
        foreach ($out as $index=>$step) {
            $position=$index+1; $targets=array();
            if ($step['type']==='branch') { $targets=array($step['yes'],$step['no']); $graph=true; }
            elseif ($step['type']==='jump') { $targets=array($step['target']); $graph=true; }
            elseif ($step['type']==='end') $graph=true;
            foreach ($targets as $to) {
                if ($to!==0 && ($to<=$position || $to>$count)) return new WP_Error('invalid_target','Branches must point to a later active step or end. Loops and missing targets are refused.');
            }
        }
        if ($graph) {
            $reachable=array(); $queue=array(1); $reachable_action=false;
            while ($queue) {
                $pos=array_pop($queue);
                if (!$pos||$pos>$count||isset($reachable[$pos])) continue;
                $reachable[$pos]=true; $step=$out[$pos-1];
                if (in_array($step['type'],array('draft_email','internal_task'),true)) $reachable_action=true;
                if ($step['type']==='end') continue;
                if ($step['type']==='branch') { $queue[]=$step['yes']; $queue[]=$step['no']; }
                elseif ($step['type']==='jump') $queue[]=$step['target'];
                else $queue[]=$pos+1;
            }
            if (!$reachable_action||count($reachable)!==$count) return new WP_Error('unreachable_step','Every step must be reachable through a branch and at least one draft action must be reachable.');
        }
        return $out;
    }
    public static function digest($value) { return hash('sha256',wp_json_encode($value)); }
    private static function now() { return gmdate('Y-m-d H:i:s'); }

    public static function setup_preferences(){
        if(!current_user_can(self::CAP)||is_multisite()||($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('Access denied.','',array('response'=>403));
        check_admin_referer('ss_ea_preferences_setup');
        if(!isset($_POST['confirm'])||$_POST['confirm']!=='1')wp_die('Confirmation required.','',array('response'=>400));
        $r=SparkSprint_Email_Preferences_Store::install(false);
        wp_safe_redirect(add_query_arg(array('page'=>self::PAGE,'workspace'=>'preferences','result'=>is_wp_error($r)?'unavailable':'recorded'),admin_url('admin.php')),303);exit;
    }
    // CRM adapter reads only the internal ID, stage and consent evidence. No email/contact address
    // ever enters this module; no third-party or outbound API is used.
    public static function read_context($id,$purpose='marketing') {
        if (!is_int($id)||$id<1||!class_exists('SparkSprint_Leads')||!defined('SparkSprint_Leads::CONSENT_VERSION'))
            return new WP_Error('crm_missing','CRM module or lead unavailable.');
        global $wpdb;
        $row=$wpdb->get_row($wpdb->prepare('SELECT id,status FROM %i WHERE id=%d',SparkSprint_Leads::table(),$id),ARRAY_A);
        if ($wpdb->last_error!==''||!$row||(int)$row['id']!==$id) return new WP_Error('crm_missing','CRM module or lead unavailable.');
        $snapshot=SparkSprint_Email_Preferences_Store::read_snapshot($id,$purpose,SparkSprint_Leads::CONSENT_VERSION,time());
        if(is_wp_error($snapshot))return $snapshot;
        $snapshot['stage']=(string)$row['status'];$snapshot['sample']=false;
        return $snapshot;
    }
    public static function sample_context($stage='New') {
        if (!in_array($stage,self::stages(),true)) $stage='New';
        return array('id'=>0,'stage'=>$stage,'marketing'=>1,'consent_version'=>'synthetic-v1',
            'consent_at'=>'2026-01-01 00:00:00','optout'=>0,'suppressed'=>false,'sample'=>true);
    }
    public static function consent($context) {
        if (!is_array($context)||($context['marketing']??null)!==1||($context['optout']??null)!==0||($context['suppressed']??true)!==false) return false;
        $version=$context['consent_version']??'';
        $at=$context['consent_at']??'';
        if (!is_string($version)||$version===''||!is_string($at)||!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$at)) return false;
        $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$at,new DateTimeZone('UTC'));
        if (!$date||$date->format('Y-m-d H:i:s')!==$at||$date->getTimestamp()>time()) return false;
        // Require current known express marketing consent evidence; never infer permission from reply consent,
        // manual research, a relationship, or other implied-consent assumptions.
        if (($context['sample']??false)===true) return $version==='synthetic-v1';
        return class_exists('SparkSprint_Leads') && defined('SparkSprint_Leads::CONSENT_VERSION')
            && $version===SparkSprint_Leads::CONSENT_VERSION;
    }
    public static function simulate($trigger,$steps,$event,$context) {
        if (!isset(self::triggers()[$trigger])||$trigger!==$event) return array('status'=>'blocked','reason'=>'Trigger does not match rehearsal event.','timeline'=>array());
        if (is_wp_error($context)||!self::consent($context)) return array('status'=>'blocked','reason'=>'Marketing consent missing, unverified or withdrawn; no action planned.','timeline'=>array());
        if (!in_array($context['stage']??'',self::stages(),true)) return array('status'=>'blocked','reason'=>'Unknown CRM stage.','timeline'=>array());
        $checked=self::normalize($steps);
        if (is_wp_error($checked)) return array('status'=>'blocked','reason'=>'Invalid flow.','timeline'=>array());
        $hours=0; $timeline=array(); $actions=0;
        $position=1;
        while ($position>0 && $position<=count($checked)) {
            $step=$checked[$position-1];
            if ($step['type']==='condition') {
                $pass=$context['stage']===$step['stage'];
                $timeline[]=array('step'=>$position,'after_hours'=>$hours,'type'=>'condition','result'=>$pass?'continue':'stop','stage'=>$step['stage']);
                // A failing condition stops downstream steps. Prior draft actions are still only previewed.
                if (!$pass) return array('status'=>'blocked','reason'=>'Condition not met; rehearsal stopped.','timeline'=>$timeline);
            } elseif ($step['type']==='branch') {
                $pass=$context['stage']===$step['stage']; $next=$pass?$step['yes']:$step['no'];
                $timeline[]=array('step'=>$position,'after_hours'=>$hours,'type'=>'branch','result'=>$pass?'yes':'no','next'=>$next);
                $position=$next; continue;
            } elseif ($step['type']==='jump') {
                $timeline[]=array('step'=>$position,'after_hours'=>$hours,'type'=>'jump','result'=>'jump','next'=>$step['target']);
                $position=$step['target']; continue;
            } elseif ($step['type']==='end') {
                $timeline[]=array('step'=>$position,'after_hours'=>$hours,'type'=>'end','result'=>'complete');
                break;
            } elseif ($step['type']==='wait') {
                $hours+=$step['hours'];
                $timeline[]=array('step'=>$position,'after_hours'=>$hours,'type'=>'wait','result'=>'simulated');
            } else {
                $timeline[]=array('step'=>$position,'after_hours'=>$hours,'type'=>$step['type'],'result'=>'draft_only');
                $actions++;
            }
            $position++;
        }
        if (!$actions) return array('status'=>'blocked','reason'=>'No draft actions reached.','timeline'=>$timeline);
        return array('status'=>!empty($context['sample'])?'sample_only':'review_pending','reason'=>'Dry-run only. No email, task delivery, or timer scheduled.','timeline'=>$timeline);
    }
    private static function guard($action) {
        if (!current_user_can(self::CAP)) wp_die('Access denied.','',array('response'=>403));
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_die('POST required.','',array('response'=>405));
        check_admin_referer($action);
        if (get_option(self::SCHEMA)!==self::SCHEMA_VERSION||is_multisite()) wp_die('Automation storage unavailable.','',array('response'=>503));
    }
    private static function input($key) { return isset($_POST[$key])&&is_string($_POST[$key])?wp_unslash($_POST[$key]):''; }
    private static function id($raw) { return is_string($raw)&&preg_match('/^[0-9]{1,18}$/D',$raw)?(int)$raw:0; }
    private static function back($code) {
        wp_safe_redirect(add_query_arg(array('page'=>self::PAGE,'result'=>$code),admin_url('admin.php')),303);
        exit;
    }
    public static function flow($id) {
        global $wpdb;
        if (!$id) return false;
        $row=$wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d',self::flows(),$id),ARRAY_A);
        if (!$row) return false;
        $steps=json_decode($row['steps_json'],true);
        $canonical=self::normalize($steps);
        if (is_wp_error($canonical)||!isset(self::triggers()[$row['trigger_key']])
            ||!hash_equals($row['digest'],self::digest(array($row['title'],$row['trigger_key'],$canonical)))) return false;
        $row['steps']=$canonical; return $row;
    }
    public static function run($id) {
        global $wpdb;
        if (!$id) return false;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id=%d',self::runs(),$id),ARRAY_A);
    }
    public static function save() {
        self::guard('ss_ea_save');
        $title=self::line(self::input('title'),160); $trigger=self::input('trigger');
        $parent=self::id(self::input('parent'));
        $steps=self::normalize(isset($_POST['steps'])&&is_array($_POST['steps'])?wp_unslash($_POST['steps']):array());
        if (!$title||!isset(self::triggers()[$trigger])||is_wp_error($steps)||($parent&&!self::flow($parent))) self::back('invalid');
        global $wpdb;
        $saved=$wpdb->insert(self::flows(),array('parent_id'=>$parent,'title'=>$title,'trigger_key'=>$trigger,'steps_json'=>wp_json_encode($steps),
            'digest'=>self::digest(array($title,$trigger,$steps)),'created_by'=>get_current_user_id(),'created_at'=>self::now()));
        self::back($saved===1?'saved':'error');
    }
    public static function rehearse() {
        self::guard('ss_ea_rehearse');
        $flow=self::flow(self::id(self::input('flow')));
        $event=self::input('event'); $lead_raw=self::input('lead');
        if (!$flow||!isset(self::triggers()[$event])||!preg_match('/^[0-9]{1,18}$/D',$lead_raw)) self::back('invalid');
        $lead=self::id($lead_raw);
        $context=$lead?self::read_context($lead):self::sample_context(self::input('sample_stage'));
        $plan=self::simulate($flow['trigger_key'],$flow['steps'],$event,$context);
        global $wpdb;
        $saved=$wpdb->insert(self::runs(),array('flow_id'=>(int)$flow['id'],'flow_digest'=>$flow['digest'],'crm_id'=>$lead,'event_key'=>$event,
            'context_digest'=>is_wp_error($context)?str_repeat('0',64):self::digest($context),'plan_json'=>wp_json_encode($plan['timeline']),
            'status'=>$plan['status'],'reason'=>$plan['reason'],'created_by'=>get_current_user_id(),'created_at'=>self::now()));
        self::back($saved===1?'rehearsed':'error');
    }
    public static function approve() {
        $id=self::id(self::input('run'));
        self::guard('ss_ea_approve_'.$id);
        if (self::input('confirm')!=='1'||self::input('permission_review')!=='1') self::back('invalid');
        $run=self::run($id);
        if (!$run||$run['status']!=='review_pending'||(int)$run['crm_id']<1||(int)$run['created_by']!==get_current_user_id()
            ||strtotime($run['created_at'].' UTC')<time()-self::TTL) self::back('expired');
        $flow=self::flow((int)$run['flow_id']);
        $context=self::read_context((int)$run['crm_id']);
        if (!$flow||is_wp_error($context)||!hash_equals($run['flow_digest'],$flow['digest'])
            ||!hash_equals($run['context_digest'],self::digest($context))) self::back('changed');
        $plan=self::simulate($flow['trigger_key'],$flow['steps'],$run['event_key'],$context);
        if ($plan['status']!=='review_pending'||!hash_equals($run['plan_json'],wp_json_encode($plan['timeline']))) self::back('changed');
        global $wpdb;
        // Atomic once-only state transition; no execution or send action exists.
        $updated=$wpdb->update(self::runs(),array('status'=>'approved_rehearsal','approved_by'=>get_current_user_id(),'approved_at'=>self::now()),
            array('id'=>$id,'status'=>'review_pending','flow_digest'=>$run['flow_digest'],'context_digest'=>$run['context_digest']));
        self::back($updated===1?'approved':'expired');
    }
    public static function menu() { add_menu_page('SparkSprint Email Automation','Email Automation',self::CAP,self::PAGE,array(__CLASS__,'screen'),'dashicons-randomize',66); }
    public static function assets($hook) {
        if ($hook!=='toplevel_page_'.self::PAGE) return;
        wp_enqueue_style('ss-email-automation',plugins_url('assets/admin.css',__FILE__),array(),self::VERSION);
        wp_enqueue_script('ss-email-automation',plugins_url('assets/admin.js',__FILE__),array(),self::VERSION,true);
        wp_enqueue_script('ss-email-marketing-workspace',plugins_url('assets/marketing-workspace.js',__FILE__),array(),self::VERSION,true);
    }
    private static function select($name,$options,$value) {
        echo '<select name="'.esc_attr($name).'">';
        foreach ($options as $key=>$label) echo '<option value="'.esc_attr($key).'" '.selected((string)$value,(string)$key,false).'>'.esc_html($label).'</option>';
        echo '</select>';
    }
    private static function field($name,$label,$max,$value='',$multiline=false) {
        echo '<label>'.esc_html($label).' ';
        if ($multiline) echo '<textarea name="'.esc_attr($name).'" maxlength="'.(int)$max.'" rows="4">'.esc_textarea($value).'</textarea>';
        else echo '<input type="text" name="'.esc_attr($name).'" maxlength="'.(int)$max.'" value="'.esc_attr($value).'">';
        echo '</label>';
    }
    private static function step($i,$step) {
        $p='steps['.(int)$i.']'; $type=$step['type']??'';
        echo '<fieldset class="ss-ea-step" data-node-id="'.((int)$i+1).'"><legend>Step '.((int)$i+1).'</legend><div class="ss-ea-controls"><button type="button" class="ss-ea-handle" draggable="true" aria-label="Drag to reorder">☰ Move</button><button type="button" class="button ss-ea-up">↑</button><button type="button" class="button ss-ea-down">↓</button><button type="button" class="button ss-ea-remove">Remove</button></div><div class="ss-ea-type"><label>Step type ';
        self::select($p.'[type]',array(''=>'Unused')+self::types(),$type);
        echo '</label></div>';
        echo '<div class="ss-ea-fields" data-type="condition"><label>Continue if CRM stage is '; self::select($p.'[stage]',array_combine(self::stages(),self::stages()),$step['stage']??'New'); echo '</label><p>Otherwise stop the rehearsal.</p></div>';
        echo '<div class="ss-ea-fields" data-type="branch"><label>If CRM stage is ';
        self::select($p.'[branch_stage]',array_combine(self::stages(),self::stages()),$type==='branch'?($step['stage']??'New'):'New');
        echo '</label><div class="ss-ea-branches"><label class="ss-ea-yes">Yes → <input type="number" min="0" max="'.self::MAX_STEPS.'" class="ss-ea-target" name="'.esc_attr($p.'[yes]').'" value="'.(int)($step['yes']??0).'" data-target="'.(int)($step['yes']??0).'"></label><label class="ss-ea-no">No → <input type="number" min="0" max="'.self::MAX_STEPS.'" class="ss-ea-target" name="'.esc_attr($p.'[no]').'" value="'.(int)($step['no']??0).'" data-target="'.(int)($step['no']??0).'"></label></div><p>Choose a later step or end. Both paths must be distinct.</p></div>';
        echo '<div class="ss-ea-fields" data-type="jump"><label>Go to later step <input type="number" min="1" max="'.self::MAX_STEPS.'" class="ss-ea-target" name="'.esc_attr($p.'[target]').'" value="'.(int)($step['target']??0).'" data-target="'.(int)($step['target']??0).'"></label></div>';
        echo '<div class="ss-ea-fields" data-type="end"><p>Finish this path without sending anything.</p></div>';
        echo '<div class="ss-ea-fields" data-type="wait"><label>Wait hours (simulation) <input type="number" min="1" max="720" name="'.esc_attr($p.'[hours]').'" value="'.(int)($step['hours']??24).'"></label></div>';
        echo '<div class="ss-ea-fields" data-type="draft_email">';
        self::field($p.'[subject]','Email subject',160,$step['subject']??'');
        self::field($p.'[body]','Draft email text',4000,$step['body']??'',true);
        self::field($p.'[sender]','Sender/business identity',160,$step['sender']??'');
        self::field($p.'[contact]','Sender contact information',240,$step['contact']??'');
        self::field($p.'[unsubscribe]','Unsubscribe instruction (must be independently functional before any sending)',240,$step['unsubscribe']??'');
        echo '</div><div class="ss-ea-fields" data-type="internal_task">';
        self::field($p.'[task]','Private task suggestion',240,$step['task']??'');
        echo '</div></fieldset>';
    }
    private static function show_plan($flow,$row) {
        $plan=json_decode($row['plan_json'],true);
        if (!is_array($plan)||count($plan)>self::MAX_STEPS) return;
        echo '<ol class="ss-ea-timeline">';
        foreach ($plan as $item) {
            if (!is_array($item)||!isset($item['step'],$item['after_hours'],$item['type'],$item['result'])) continue;
            $step=$flow['steps'][(int)$item['step']-1]??null;
            printf('<li><strong>+%d hours · %s</strong> — %s', (int)$item['after_hours'],esc_html(self::types()[$item['type']]??'Step'),esc_html($item['result']));
            if (isset($item['next'])) echo ' → '.((int)$item['next']===0?'End':'Step '.(int)$item['next']);
            if (is_array($step)&&$item['result']==='draft_only') {
                if ($step['type']==='draft_email') {
                    echo '<details><summary>View draft (not sent)</summary><p><strong>'.esc_html($step['subject']).'</strong></p><pre>'.esc_html($step['body']).'</pre><p>'.esc_html($step['sender']).' · '.esc_html($step['contact']).'</p><p>'.esc_html($step['unsubscribe']).'</p></details>';
                } else echo '<p>'.esc_html($step['task']).'</p>';
            }
            echo '</li>';
        }
        echo '</ol>';
    }
    public static function screen() {
        if (!current_user_can(self::CAP)) wp_die('Access denied.','',array('response'=>403));
        if (get_option(self::SCHEMA)!==self::SCHEMA_VERSION||is_multisite()) {echo '<div class="wrap"><h1>Email Automation</h1><p>Private storage unavailable.</p></div>';return;}
        if(isset($_GET['workspace'])&&is_string($_GET['workspace'])&&wp_unslash($_GET['workspace'])==='preferences'){SparkSprint_Email_Marketing_Workspace::nav('preferences');if(get_option(SparkSprint_Email_Preferences_Store::OPTION)!==SparkSprint_Email_Preferences_Store::SCHEMA_VERSION){echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="ss_ea_preferences_setup">';wp_nonce_field('ss_ea_preferences_setup');echo '<label><input type="checkbox" name="confirm" value="1" required> Set up private preference storage</label> <button class="button button-primary">Initialize storage</button></form>';}SparkSprint_Email_Preferences_Admin::screen();return;}
        if(isset($_GET['workspace'])&&is_string($_GET['workspace'])&&wp_unslash($_GET['workspace'])==='newsletter'){SparkSprint_Newsletter::screen();return;}
        if(isset($_GET['workspace'])&&is_string($_GET['workspace'])&&wp_unslash($_GET['workspace'])==='marketing'){SparkSprint_Email_Marketing_Workspace::screen();return;}
        global $wpdb;
        $flows=$wpdb->get_results($wpdb->prepare('SELECT id,title,trigger_key,parent_id,created_at FROM %i ORDER BY id DESC LIMIT 50',self::flows()),ARRAY_A);
        $runs=$wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY id DESC LIMIT 50',self::runs()),ARRAY_A);
        $edit=isset($_GET['edit'])&&is_string($_GET['edit'])?self::flow(self::id(wp_unslash($_GET['edit']))):false;
        $action=esc_url(admin_url('admin-post.php'));
        echo '<div class="wrap ss-ea"><h1>Email Automation Builder</h1><p>Build trigger → condition → yes/no branch → wait → draft workflows. Run a consent-aware rehearsal with a synthetic sample or one CRM lead ID. No real email, tasks, recurring enrollment, event listeners, timers or provider integrations are enabled. Use generic draft templates; do not paste recipient personal or medical details.</p>';
        SparkSprint_Email_Marketing_Workspace::nav();
        $message=isset($_GET['result'])&&is_string($_GET['result'])?sanitize_key(wp_unslash($_GET['result'])):'';
        $messages=array('saved'=>'New immutable flow draft saved.','rehearsed'=>'Rehearsal logged; nothing sent.','approved'=>'Rehearsal reviewed once; nothing sent.','invalid'=>'Invalid fields or confirmation.','changed'=>'Flow or CRM consent/context changed; create a new rehearsal.','expired'=>'Rehearsal is expired, already reviewed or not eligible.','error'=>'Could not save record.');
        if (isset($messages[$message])) echo '<p role="status">'.esc_html($messages[$message]).'</p>';
        echo '<h2>'.($edit?'Save a new flow revision':'Create a flow').'</h2><form method="post" action="'.$action.'"><input type="hidden" name="action" value="ss_ea_save"><input type="hidden" name="parent" value="'.(int)($edit['id']??0).'">';
        wp_nonce_field('ss_ea_save');
        self::field('title','Flow title',160,$edit['title']??'');
        echo '<div class="ss-ea-start"><label>Enrolling trigger ';self::select('trigger',self::triggers(),$edit['trigger_key']??'manual');echo '</label><p>Events are simulated manually; no automatic enrollment.</p></div>';
        echo '<section class="ss-ea-board" aria-label="Visual flow builder"><div class="ss-ea-map" aria-live="polite"></div><div class="ss-ea-cards">';
        for ($i=0;$i<self::MAX_STEPS;$i++) self::step($i,$edit['steps'][$i]??array());
        echo '</div><button class="button ss-ea-add" type="button">+ Add workflow step</button><p class="ss-ea-feedback" role="status"></p></section>';
        submit_button('Save new immutable draft');echo '</form><h2>Saved flows (latest 50)</h2>';
        foreach ($flows?:array() as $row) {
            echo '<section class="ss-ea-record"><h3>#'.(int)$row['id'].' '.esc_html($row['title']).'</h3><p>'.esc_html(self::triggers()[$row['trigger_key']]??'Unknown').' · '.esc_html($row['created_at']).' UTC · parent #'.(int)$row['parent_id'].'</p>';
            echo '<a href="'.esc_url(add_query_arg(array('page'=>self::PAGE,'edit'=>(int)$row['id']),admin_url('admin.php'))).'">Edit as new revision</a>';
            echo '<form method="post" action="'.$action.'"><input type="hidden" name="action" value="ss_ea_rehearse"><input type="hidden" name="flow" value="'.(int)$row['id'].'">';
            wp_nonce_field('ss_ea_rehearse');
            echo '<label>CRM lead ID (0 = synthetic sample) <input type="number" min="0" name="lead" value="0" required></label> <label>Sample CRM stage ';
            self::select('sample_stage',array_combine(self::stages(),self::stages()),'New'); echo '</label> <label>Simulated event ';
            self::select('event',self::triggers(),$row['trigger_key']); echo '</label> <button class="button">Rehearse only</button></form></section>';
        }
        $counts=array_count_values(array_column($runs?:array(),'status'));
        echo '<section class="ss-ea-metrics"><h2>Rehearsal analytics (latest 50, not delivery)</h2><div><span>Reviewed <b>'.(int)($counts['approved_rehearsal']??0).'</b></span><span>Pending <b>'.(int)($counts['review_pending']??0).'</b></span><span>Blocked <b>'.(int)($counts['blocked']??0).'</b></span><span>Samples <b>'.(int)($counts['sample_only']??0).'</b></span></div></section>';
        echo '<h2>Rehearsal audit history (latest 50)</h2><p>Only a CRM-linked eligible rehearsal can be individually approved; approval is a dry-run review, not authorization to send. Waits are displayed as relative offsets solely for planning.</p>';
        foreach ($runs?:array() as $run) {
            $flow=self::flow((int)$run['flow_id']);
            echo '<section class="ss-ea-record"><h3>Rehearsal #'.(int)$run['id'].' — '.esc_html($run['status']).'</h3><p>Flow #'.(int)$run['flow_id'].' | CRM lead #'.(int)$run['crm_id'].' | '.esc_html($run['created_at']).' UTC | actor #'.(int)$run['created_by'].'</p><p>'.esc_html($run['reason']).'</p>';
            if ($flow) self::show_plan($flow,$run);
            if ($run['status']==='review_pending' && (int)$run['created_by']===get_current_user_id()) {
                echo '<form method="post" action="'.$action.'"><input type="hidden" name="action" value="ss_ea_approve"><input type="hidden" name="run" value="'.(int)$run['id'].'">';
                wp_nonce_field('ss_ea_approve_'.(int)$run['id']);
                echo '<p><label><input type="checkbox" value="1" name="permission_review" required> I reviewed current explicit CRM marketing consent, separate opt-outs, sender identification, contact details and unsubscribe requirements.</label></p><p><label><input type="checkbox" value="1" name="confirm" required> Approve this rehearsal only. No message will be sent.</label></p><button class="button button-primary">Approve rehearsal</button></form>';
            }
            if ($run['status']==='approved_rehearsal') echo '<p>Reviewed by #'.(int)$run['approved_by'].' at '.esc_html($run['approved_at']).' UTC.</p>';
            echo '</section>';
        }
        echo '</div>';
    }
}
SparkSprint_Email_Automation::boot();
