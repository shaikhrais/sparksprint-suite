<?php
defined('ABSPATH') || exit;
/** Immutable customer service report snapshots. No automatic delivery, provider metrics or business-wide KPI access. */
final class SparkSprint_Customer_Monthly_Reports {
    const TYPE='ss_customer_report';
    const MENU='sparksprint-customer-reports';
    const ACTION='ss_customer_report_admin';
    const EXPORT='ss_customer_report_export';
    const QUERY='ss_monthly_service_report';
    const OWNER='_ss_report_owner';
    const MONTH='_ss_report_month';
    const STATE='_ss_report_state';
    const MAX_SOURCE=100;
    const MAX_ROWS=250;

    public static function boot() {
        add_action('init',array(__CLASS__,'register'));
        add_action('admin_menu',array(__CLASS__,'menu'),20);
        add_action('admin_post_'.self::ACTION,array(__CLASS__,'admin_handle'));
        add_action('admin_post_'.self::EXPORT,array(__CLASS__,'export_handle'));
        add_action('template_redirect',array(__CLASS__,'view_response'),-18);
        add_shortcode('sparksprint_customer_monthly_reports',array(__CLASS__,'customer_shortcode'));
    }
    public static function register() {
        register_post_type(self::TYPE,array('label'=>'Private customer monthly reports','public'=>false,'publicly_queryable'=>false,
            'show_ui'=>false,'show_in_rest'=>false,'show_in_nav_menus'=>false,'show_in_admin_bar'=>false,'can_export'=>false,
            'query_var'=>false,'rewrite'=>false,'exclude_from_search'=>true,'map_meta_cap'=>false,'supports'=>array('title','editor'),
            'capabilities'=>array_fill_keys(array('edit_post','read_post','delete_post','edit_posts','edit_others_posts','publish_posts',
                'read_private_posts','delete_posts','delete_private_posts','delete_published_posts','delete_others_posts',
                'edit_private_posts','edit_published_posts','create_posts'),'manage_options')));
    }
    public static function menu() {
        add_submenu_page(SparkSprint_Reporting::PAGE,'Customer monthly service reports','Customer reports','manage_options',self::MENU,array(__CLASS__,'screen'));
    }
    public static function admin_allowed() {return is_user_logged_in() && current_user_can('read') && current_user_can('manage_options');}
    private static function fail($msg,$code=400) {wp_die(esc_html($msg),'',array('response'=>$code,'back_link'=>true));}
    private static function field($key) {return isset($_POST[$key])&&is_string($_POST[$key])?wp_unslash($_POST[$key]):'';}
    private static function id($raw) {
        if(!is_string($raw)||!preg_match('/\A[1-9][0-9]*\z/D',$raw))return 0;
        $n=filter_var($raw,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>1)));return $n===false?0:$n;
    }
    private static function sha($v) {return is_string($v)&&preg_match('/\A[a-f0-9]{64}\z/D',$v)===1;}
    private static function text($v,$max=1000) {
        if(!is_string($v))return '';
        $v=sanitize_textarea_field($v);
        if(function_exists('mb_strcut'))return mb_strcut($v,0,$max,'UTF-8');
        return wp_check_invalid_utf8(substr($v,0,$max));
    }
    private static function safe_manual_text($v,$max=1000) {
        return is_string($v)&&strlen($v)<=$max&&!preg_match('~(?:https?://|ftp://|www\.|data:|bearer\s+|\bpassword\b|\bsecret\b|\btoken\b)~i',$v);
    }
    /** Exact currently assigned dedicated customer. Never borrow administrator or role preview identity. */
    private static function owner($business) {
        if(!is_int($business)||$business<1||!class_exists('SparkSprint_Customers'))return 0;
        $p=get_post($business);
        if(!$p||$p->post_type!==SparkSprint_Customers::POST_TYPE||!in_array($p->post_status,array('private','publish'),true)||$p->post_password!==''
            ||!SparkSprint_Customers::valid_status(get_post_meta($business,SparkSprint_Customers::STATUS_META,true)))return 0;
        $uid=SparkSprint_Customers::exact_assigned_user($business);
        if(!$uid||!SparkSprint_Customers::eligible_user($uid))return 0;
        $u=get_user_by('id',$uid);
        if(!$u||(array)$u->roles!==array('sparksprint_customer')||!user_can($u,'read')||user_can($u,'manage_options'))return 0;
        $ids=SparkSprint_Customers::assigned_ids($uid,array('publish','private'),2);
        return count($ids)===1&&(int)$ids[0]===$business?(int)$uid:0;
    }
    public static function customer_context() {
        if(!is_user_logged_in()||!current_user_can('read')||current_user_can('manage_options')||!class_exists('SparkSprint_Customers')
            ||(array)wp_get_current_user()->roles!==array('sparksprint_customer'))return null;
        $business=(int)SparkSprint_Customers::current_business_id();$uid=(int)get_current_user_id();
        return $business>0&&self::owner($business)===$uid?array('business'=>$business,'owner'=>$uid):null;
    }
    public static function row($section,$metric,$value,$unit,$basis,$scope,$evidence) {
        return array((string)$section,(string)$metric,$value===null?'Not available':(string)$value,(string)$unit,(string)$basis,(string)$scope,(string)$evidence);
    }
    public static function headers() {return array('Section','Metric or item','Value','Unit','Evidence basis','Scope','Evidence / limitation');}
    public static function external_fields() {
        return array('reach'=>'Reach','impressions'=>'Impressions','engagements'=>'Engagements','clicks'=>'Link clicks','leads'=>'Leads',
            'ad_spend'=>'Advertising spend (CAD)');
    }
    /** Explicit source values are manual attestations, never connector or provider-verified here. */
    public static function manual_values($raw,$reference,$confirmed) {
        if(!is_array($raw)||!is_string($reference)||!self::safe_manual_text($reference,400))return null;
        $out=array();$any=false;
        foreach(self::external_fields() as $key=>$name) {
            $value=$raw[$key]??'';
            if(!is_string($value))return null;
            $value=trim($value);
            if($value===''){$out[$key]=null;continue;}
            $money=$key==='ad_spend';
            if(!preg_match($money?'/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/D':'/\A[0-9]{1,8}\z/D',$value))return null;
            if($money){$parts=explode('.',$value);$value=(string)(int)$parts[0].'.'.str_pad($parts[1]??'',2,'0');}
            else $value=(string)(int)$value;
            $out[$key]=$value;$any=true;
        }
        if($any&&($confirmed!==true||trim($reference)===''))return null;
        return array('values'=>$out,'source'=>$any?$reference:'');
    }
    public static function external_rows($manual,$month) {
        $rows=array();
        foreach(self::external_fields() as $key=>$name) {
            $v=$manual['values'][$key]??null;
            $rows[]=self::row('External performance',$name,$v,$key==='ad_spend'?'CAD':'count',
                $v===null?'Not measured here':'Administrator-entered source evidence','Selected UTC month '.$month,
                $v===null?'No verified provider dataset imported. Do not interpret as zero.':('Manual source: '.$manual['source'].'. Not independently imported or provider-verified here.'));
        }
        return $rows;
    }
    private static function content_rows($business,$month) {
        $scope='Current workflow status of content planned in UTC month '.$month;
        if(!class_exists('SparkSprint_Content')||!method_exists('SparkSprint_Content','customer_calendar_posts'))
            return array(self::row('Content delivery','Planned artwork records',null,'records','Source unavailable',$scope,'Activate the Content Approval module; no count inferred.'));
        $counts=array('review'=>0,'changes_requested'=>0,'customer_approved'=>0,'approved'=>0,'scheduled'=>0,'published'=>0);
        $labels=array('review'=>'Awaiting artwork review','changes_requested'=>'Changes requested','customer_approved'=>'Customer selected; final/admin review pending',
            'approved'=>'Admin-approved current workflow','scheduled'=>'Internally scheduled','published'=>'Manually recorded published');
        $platforms=array();$seen=array();$partial=false;$with_evidence=0;$held=0;$measured_schedule=0;
        for($page=1;$page<=9;$page++){
            $result=SparkSprint_Content::customer_calendar_posts($business,$month,$page,true);
            if(!is_array($result)||!is_array($result['rows']??null)||!is_int($result['pages']??null))
                return array(self::row('Content delivery','Planned artwork records',null,'records','Source unavailable',$scope,'Content adapter returned unavailable evidence.'));
            foreach($result['rows'] as $r) {
                $p=$r[0]??null;$d=$r[1]??null;
                if(!$p||!is_array($d)||($d['customer_id']??null)!==$business||(int)$p->post_parent!==$business
                    ||$p->post_type!==SparkSprint_Content::TYPE||$p->post_status!=='private'||$p->post_password!==''||!is_string($d['planned_date']??null)
                    ||substr($d['planned_date'],0,7)!==$month||!is_string($d['status']??null)||!isset($counts[$d['status']])){$partial=true;continue;}
                if(isset($seen[$p->ID]))continue;
                if(count($seen)>=self::MAX_SOURCE){$partial=true;break 2;}
                $seen[$p->ID]=true;$counts[$d['status']]++;
                if(is_string($d['platform']??null)&&preg_match('/\A[a-z0-9_-]{1,40}\z/D',$d['platform']))$platforms[$d['platform']]=($platforms[$d['platform']]??0)+1;
                if($d['status']==='published'&&is_string($d['publication']['reference']??null)&&trim($d['publication']['reference'])!=='')$with_evidence++;
                if($d['status']==='scheduled'&&method_exists('SparkSprint_Content','schedule_connection_current')){
                    ++$measured_schedule;
                    if(!SparkSprint_Content::schedule_connection_current($d))++$held;
                }
            }
            if($result['pages']<=$page)break;
            if($page===9)$partial=true;
        }
        $coverage=$partial?'Partial bounded observation (do not interpret as totals).':'Observed valid visible customer records; drafts and archives excluded.';
        $basis=$partial?'Partial local workflow snapshot':'Local workflow snapshot';
        $rows=array(self::row('Content delivery','Observed planned artwork records',count($seen),'records',$basis,$scope,$coverage));
        foreach($counts as $state=>$n)$rows[]=self::row('Content delivery',$labels[$state],$n,'records',$basis,$scope,
            $state==='published'?'Staff-recorded status only; no independent platform delivery confirmation.':$coverage);
        $rows[]=self::row('Content delivery','Manually recorded published with stored evidence reference',$with_evidence,'records','Manual publication records',$scope,'Counts the evidence-reference presence, not independently verified social posts.');
        $rows[]=self::row('Content delivery','Scheduled records currently held',$measured_schedule>0?$held:($counts['scheduled']===0?0:null),'records','Local current approval/connection check',$scope,
            'A manual integration permission check is not actual posting proof; evaluated for '.$measured_schedule.' scheduled records.');
        ksort($platforms);
        foreach($platforms as $platform=>$n)$rows[]=self::row('Content by platform',ucfirst($platform),$n,'records',$basis,$scope,$coverage);
        return $rows;
    }
    private static function month_dates($month) {
        $start=$month.'-01 00:00:00';
        $end=(new DateTimeImmutable($start,new DateTimeZone('UTC')))->modify('+1 month')->format('Y-m-d H:i:s');
        $last=(new DateTimeImmutable($end,new DateTimeZone('UTC')))->modify('-1 second')->format('Y-m-d H:i:s');
        return array($start,$end,array(array('column'=>'post_date_gmt','after'=>$start,'before'=>$last,'inclusive'=>true)));
    }
    private static function support_rows($business,$owner,$month) {
        $scope='Support requests opened in UTC month '.$month.'; status at capture';
        if(!class_exists('SparkSprint_Support')||!post_type_exists(SparkSprint_Support::POST_TYPE))
            return array(self::row('Support','Support records',null,'records','Source unavailable',$scope,'Support module not available.'));
        list($start,$end,$dates)=self::month_dates($month);
        $rows=array();
        if(class_exists('SparkSprint_Support_Conversations')&&method_exists('SparkSprint_Support_Conversations','read')){
            $posts=get_posts(array('post_type'=>SparkSprint_Support::POST_TYPE,'post_status'=>'private','post_parent'=>$business,
                'meta_key'=>SparkSprint_Support_Conversations::META,'numberposts'=>self::MAX_SOURCE+1,'date_query'=>$dates,'orderby'=>'ID','order'=>'ASC',
                'suppress_filters'=>true));$partial=count($posts)>self::MAX_SOURCE;$count=0;$responded=0;$resolved=0;$times=array();
            foreach(array_slice($posts,0,self::MAX_SOURCE) as $p){
                $v=SparkSprint_Support_Conversations::read((int)$p->ID);
                if(!$v||($v['business']??null)!==$business||($v['owner']??null)!==$owner||(int)$p->post_parent!==$business){$partial=true;continue;}
                $ev=SparkSprint_Support_Conversations::response_evidence($v);
                if(!is_string($ev['created']??null)||$ev['created']<$start||$ev['created']>=$end){$partial=true;continue;}
                ++$count;if(in_array($v['status'],array('closed','resolved'),true))++$resolved;
                if(is_int($ev['elapsed_seconds']??null)&&$ev['elapsed_seconds']>=0){++$responded;$times[]=$ev['elapsed_seconds'];}
            }
            $coverage=$partial?'Partial validated sample, at most 100 candidates.':'Exact owner-linked validated conversation ledgers in selected range.';
            $basis=$partial?'Partial local ledger evidence':'Local conversation ledger';
            $rows[]=self::row('Support','Observed conversation requests opened',$count,'records',$basis,$scope,$coverage);
            $rows[]=self::row('Support','Observed conversations currently resolved/closed',$resolved,'records',$basis,$scope,$coverage);
            $rows[]=self::row('Support','Observed conversations with a recorded support reply',$responded,'records',$basis,$scope,'Nonempty support message in validated ledger; not an external delivery receipt.');
            sort($times,SORT_NUMERIC);$n=count($times);$median=$n?($n%2?$times[(int)floor($n/2)]:($times[intdiv($n,2)-1]+$times[intdiv($n,2)])/2):null;
            $rows[]=self::row('Support','Median first recorded response (responded subset)',$median===null?null:number_format($median/3600,2,'.',''),'calendar hours','Local measured timestamps',$scope,
                'Only '.$n.' observed conversations with an actual recorded support reply; not a service SLA, business-hours metric or delivery receipt. '.$coverage);
        }else $rows[]=self::row('Support','Conversation ledger evidence',null,'records','Source unavailable',$scope,'Conversation module unavailable; no response metrics inferred.');
        if(class_exists('SparkSprint_Dashboard_Requests')&&method_exists('SparkSprint_Dashboard_Requests','exact')){
            $posts=get_posts(array('post_type'=>SparkSprint_Support::POST_TYPE,'post_status'=>'private','author'=>$owner,
                'meta_query'=>array('relation'=>'AND',array('key'=>SparkSprint_Dashboard_Requests::OWNER,'value'=>(string)$owner),
                    array('key'=>SparkSprint_Dashboard_Requests::BUSINESS,'value'=>(string)$business)),
                'numberposts'=>self::MAX_SOURCE+1,'date_query'=>$dates,'orderby'=>'ID','order'=>'ASC','suppress_filters'=>true));
            $count=0;$partial=count($posts)>self::MAX_SOURCE;
            foreach(array_slice($posts,0,self::MAX_SOURCE) as $p){
                if($p->post_type!==SparkSprint_Support::POST_TYPE||$p->post_status!=='private'||$p->post_password!==''||(int)$p->post_author!==$owner
                    ||!SparkSprint_Dashboard_Requests::exact($p->ID,SparkSprint_Dashboard_Requests::OWNER,$owner)
                    ||!SparkSprint_Dashboard_Requests::exact($p->ID,SparkSprint_Dashboard_Requests::BUSINESS,$business)
                    ||$p->post_date_gmt<$start||$p->post_date_gmt>=$end){$partial=true;continue;}
                if(class_exists('SparkSprint_Support_Conversations')&&SparkSprint_Support_Conversations::has_ledger($p->ID))continue;
                ++$count;
            }
            $rows[]=self::row('Support','Observed legacy owner-linked portal requests',$count,'records',$partial?'Partial local request records':'Local request records',$scope,
                'Separate legacy request records; no response timing inferred. '.($partial?'Bounded partial sample.':'Explicit user and business ownership verified.'));
        }else $rows[]=self::row('Support','Legacy portal requests',null,'records','Source unavailable',$scope,'Legacy portal adapter unavailable.');
        return $rows;
    }
    private static function project_rows($business,$owner) {
        $scope='Current explicitly shared project summaries at capture; not monthly totals';
        if(!class_exists('SparkSprint_Customer_Projects')||!method_exists('SparkSprint_Customer_Projects','valid')||!post_type_exists('ss_delivery_project'))
            return array(self::row('Projects','Shared project summaries',null,'records','Source unavailable',$scope,'Customer project sharing adapter unavailable.'));
        $posts=get_posts(array('post_type'=>'ss_delivery_project','post_status'=>'private','meta_key'=>SparkSprint_Customer_Projects::KEY,
            'numberposts'=>self::MAX_SOURCE+1,'orderby'=>'ID','order'=>'DESC','suppress_filters'=>true));
        $partial=count($posts)>self::MAX_SOURCE;$items=array();$context=array('business'=>$business,'user'=>$owner);
        foreach(array_slice($posts,0,self::MAX_SOURCE) as $p) {
            $values=get_post_meta($p->ID,SparkSprint_Customer_Projects::KEY,false);
            if($p->post_type!=='ss_delivery_project'||$p->post_status!=='private'||$p->post_password!==''||count($values)!==1||
                !SparkSprint_Customer_Projects::valid($values[0],$context))continue;
            $v=$values[0];$title=self::text($v['title'],160);
            if($title==='')continue;
            $status=is_string($v['status']??null)?(SparkSprint_Customer_Projects::statuses()[$v['status']]??'Not provided'):'Not provided';
            $progress=is_int($v['progress']??null)&&$v['progress']>=0&&$v['progress']<=100?$v['progress']:null;
            $items[]=self::row('Projects',$title,$progress,'%','Administrator-shared project summary',$scope,'Status: '.$status.'. Progress is an admin-entered customer-visible value, not inferred.');
        }
        array_unshift($items,self::row('Projects','Observed shared project summaries',count($items),'records',$partial?'Partial customer-shared snapshot':'Customer-shared snapshot',$scope,
            $partial?'Site-wide share records capped; matching count is partial.':'Only explicit exact customer and user shares; no private scope or project tasks exposed.'));
        return $items;
    }
    private static function review_rows(int $business,int $owner,string $month): array {
        $scope=$month.' UTC; recorded project review events, not private tasks or legal signatures';
        $data=is_callable(['SparkSprint_Project_Acceptance','monthly_summary'])?
            SparkSprint_Project_Acceptance::monthly_summary($business,$owner,$month):null;
        $rows=[];
        foreach(['submitted'=>'Project review revisions submitted','onboarding_accepted'=>'Onboarding milestones accepted',
            'delivery_accepted'=>'Delivery milestones accepted','changes'=>'Project review change requests'] as $key=>$label) {
            $rows[]=self::row('Project approvals',$label,$data===null?null:$data[$key],'events',
                $data===null?'Source unavailable':($data['partial']?'Partial local review history':'Exact local review history'),$scope,
                $data===null?'Mapped project review source unavailable.':($data['partial']?'Bounded or inconsistent matching source rows; counts may be incomplete.':
                    'Current exact customer mapping and submitted revision event history verified; no draft text or feedback copied.'));
        }
        return $rows;
    }
    public static function capture_rows($business,$month,$manual) {
        if(!self::admin_allowed()||!SparkSprint_Reporting::valid_month($month)||!($owner=self::owner($business))||!is_array($manual))return null;
        $rows=array_merge(self::content_rows($business,$month),self::support_rows($business,$owner,$month),self::project_rows($business,$owner),self::review_rows($business,$owner,$month),self::external_rows($manual,$month));
        return count($rows)<=self::MAX_ROWS?$rows:null;
    }
    public static function digest($payload) {
        $encoded=wp_json_encode($payload);return is_string($encoded)?hash('sha256',$encoded):'';
    }
    private static function exact_meta($id,$key,$value) {
        $v=get_post_meta($id,$key,false);return count($v)===1&&is_string($v[0])&&$v[0]===(string)$value;
    }
    private static function valid_payload($p) {
        if(!is_array($p)||!is_int($p['business']??null)||$p['business']<1||!is_int($p['owner']??null)||$p['owner']<1
            ||!SparkSprint_Reporting::valid_month($p['month']??null)||!is_int($p['revision']??null)||$p['revision']<1
            ||!is_string($p['customer']??null)||trim($p['customer'])===''||strlen($p['customer'])>160
            ||!is_string($p['captured_utc']??null)||!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/D',$p['captured_utc'])
            ||!is_array($p['rows']??null)||!count($p['rows'])||count($p['rows'])>self::MAX_ROWS)return false;
        foreach($p['rows'] as $row){
            if(!is_array($row)||array_keys($row)!==range(0,6))return false;
            foreach($row as $cell)if(!is_string($cell)||strlen($cell)>1500)return false;
        }
        return true;
    }
    private static function record($id) {
        if(!is_int($id)||$id<1)return null;
        $post=get_post($id);
        if(!$post||$post->post_type!==self::TYPE||$post->post_status!=='private'||$post->post_password!=='')return null;
        $r=json_decode($post->post_content,true);
        if(!is_array($r)||!is_int($r['version']??null)||$r['version']<1||!in_array($r['state']??'',array('draft','shared','withdrawn'),true)
            ||!self::valid_payload($r['payload']??null)||!self::sha($r['digest']??null)||!hash_equals(self::digest($r['payload']),$r['digest'])
            ||(int)$post->post_parent!==$r['payload']['business']||!self::exact_meta($id,self::OWNER,$r['payload']['owner'])
            ||!self::exact_meta($id,self::MONTH,$r['payload']['month'])||!self::exact_meta($id,self::STATE,$r['state']))return null;
        if(in_array($r['state'],array('shared','withdrawn'),true)){
            $s=$r['review']??null;
            if(!is_array($s)||!is_int($s['actor']??null)||$s['actor']<1||!is_string($s['at_utc']??null)||($s['digest']??null)!==$r['digest'])return null;
        }
        return $r;
    }
    /** Exact currently assigned manager (or administrator) and unique current customer identity. */
    private static function account_summary_owner(int $business): int {
        if($business<1||!is_user_logged_in()||!current_user_can('read'))return 0;
        if(!self::admin_allowed()){
            if(!class_exists('SparkSprint_Account_Management')||
                (array)wp_get_current_user()->roles!==[SparkSprint_Account_Management::ROLE]||
                !current_user_can(SparkSprint_Account_Management::CAP)||
                !SparkSprint_Account_Management::owns($business)||
                get_post_meta($business,SparkSprint_Account_Management::OWNER,false)!==[(string)get_current_user_id()])return 0;
        }
        if(!class_exists('SparkSprint_Customers'))return 0;
        $states=get_post_meta($business,SparkSprint_Customers::STATUS_META,false);
        if(count($states)!==1||!SparkSprint_Customers::valid_status($states[0]))return 0;
        return (int)self::owner($business);
    }

    /** Counts of exact report versions and latest state for a UTC month; no titles, IDs or report payloads. */
    public static function account_summary(int $business,string $month=''): ?array {
        if($month==='')$month=gmdate('Y-m');
        if(!SparkSprint_Reporting::valid_month($month)||!($owner=self::account_summary_owner($business)))return null;
        $out=['month'=>$month,'versions'=>['draft'=>0,'shared'=>0,'withdrawn'=>0],'latest'=>'none','partial'=>false];
        $ids=get_posts(['post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$business,'numberposts'=>101,
            'orderby'=>'ID','order'=>'DESC','fields'=>'ids','suppress_filters'=>true,'meta_query'=>[
                ['key'=>self::OWNER,'value'=>(string)$owner,'compare'=>'='],
                ['key'=>self::MONTH,'value'=>$month,'compare'=>'=']]]);
        if(count($ids)>100)$out['partial']=true;
        $revisions=[];$latest=0;
        foreach(array_slice($ids,0,100) as $id) {
            $r=self::record((int)$id);
            if(!$r||$r['payload']['business']!==$business||$r['payload']['owner']!==$owner||$r['payload']['month']!==$month){
                $out['partial']=true;continue;
            }
            $revision=$r['payload']['revision'];
            if(isset($revisions[$revision])){$out['partial']=true;continue;}
            $revisions[$revision]=true;
            $out['versions'][$r['state']]++;
            if($revision>$latest){$latest=$revision;$out['latest']=$r['state'];}
        }
        if($out['partial'])$out['latest']='unknown';
        return self::account_summary_owner($business)===$owner?$out:null;
    }

    /** Exact current role/assignment and immutable reviewed version, or administrator review. */
    public static function read_report($id) {
        $r=self::record($id);
        if(!$r)return null;
        if(self::admin_allowed())return $r;
        $context=self::customer_context();
        return $context&&$r['state']==='shared'&&$r['payload']['owner']===$context['owner']&&$r['payload']['business']===$context['business']?$r:null;
    }
    private static function admin_url($args=array()) {return add_query_arg(array_merge(array('page'=>self::MENU),$args),admin_url('admin.php'));}
    public static function view_url($id) {return add_query_arg(array(self::QUERY=>'1','report_id'=>(int)$id),home_url('/'));}
    private static function lock($key) {if(!add_option($key,'locked','','no'))self::fail('Another report write is in progress. Reload and retry.');}
    private static function write($id,$r) {
        $payload=$r['payload'];$encoded=wp_json_encode($r);
        if(!is_string($encoded)||strlen($encoded)>300000)return 0;
        $post=array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$payload['business'],
            'post_title'=>'Private service report '.$payload['month'].' v'.$payload['revision'],'post_content'=>$encoded,
            'meta_input'=>array(self::OWNER=>(string)$payload['owner'],self::MONTH=>$payload['month'],self::STATE=>$r['state']));
        if($id)$post['ID']=$id;
        $result=wp_insert_post(wp_slash($post),true);
        if(is_wp_error($result)||!$result)return 0;
        clean_post_cache($result);
        return self::record((int)$result)===$r?(int)$result:0;
    }
    private static function create($business,$month,$manual,$note) {
        $owner=self::owner($business);
        if(!$owner||!SparkSprint_Reporting::valid_month($month)||!self::safe_manual_text($note,1000))self::fail('Choose a valid assigned customer and month, with a customer-safe note.');
        $lock='_ss_cr_month_'.$business.'_'.$month;self::lock($lock);$error='';$id=0;
        try{
            $old=get_posts(array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$business,'meta_key'=>self::MONTH,
                'meta_value'=>$month,'numberposts'=>101,'fields'=>'ids','suppress_filters'=>true));
            if(count($old)>=100)$error='This month has reached the bounded 100-version history.';
            $revision=0;
            foreach($old as $n){$r=self::record((int)$n);if(!$r){$error='Existing report history cannot be verified.';break;}$revision=max($revision,$r['payload']['revision']);}
            if($error===''){
                $rows=self::capture_rows($business,$month,$manual);
                if(!is_array($rows)||self::owner($business)!==$owner)$error='Customer assignment or source evidence changed; no report saved.';
                else{
                    if($note!=='')$rows[]=self::row('Service review','Customer-safe summary',$note,'text','Administrator-authored service note',
                        'Selected UTC month '.$month,'Manual narrative reviewed separately, not a measured value.');
                    $customer=self::text(get_the_title($business),160);
                    $payload=array('business'=>$business,'owner'=>$owner,'customer'=>$customer,'month'=>$month,'revision'=>$revision+1,
                        'captured_utc'=>current_time('mysql',true),'rows'=>$rows);
                    $r=array('version'=>1,'state'=>'draft','payload'=>$payload,'digest'=>self::digest($payload),'review'=>null,'withdrawal'=>null);
                    if(!self::valid_payload($payload)||!self::sha($r['digest'])||!($id=self::write(0,$r)))$error='Report draft could not be saved and verified.';
                }
            }
        }finally{delete_option($lock);}
        if($error!=='')self::fail($error);
        return $id;
    }
    public static function admin_handle() {
        if(!self::admin_allowed())self::fail('Access denied.',403);
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')self::fail('POST required.',405);
        check_admin_referer(self::ACTION);
        $verb=self::field('verb');
        if($verb==='capture'){
            $business=self::id(self::field('business'));$month=self::field('month');
            $raw=isset($_POST['external'])&&is_array($_POST['external'])?wp_unslash($_POST['external']):array();
            $manual=self::manual_values($raw,self::text(self::field('source'),400),self::field('external_confirm')==='1');
            $note=self::text(self::field('note'),1000);
            if(!$manual)self::fail('Manual metrics require nonnegative valid values and a confirmed customer-specific source.');
            $id=self::create($business,$month,$manual,$note);
        }else{
            $id=self::id(self::field('id'));$version=self::id(self::field('version'));
            if(!$id||!$version)self::fail('Report unavailable.');
            $lock='_ss_cr_write_'.$id;self::lock($lock);$error='';
            try{
                clean_post_cache($id);$r=self::record($id);
                if(!$r||$r['version']!==$version||!hash_equals($r['digest'],self::field('digest'))||self::field('confirm')!=='1')
                    $error='Report changed. Review the exact saved version before confirming.';
                elseif($verb==='share'&&$r['state']==='draft'){
                    if(self::owner($r['payload']['business'])!==$r['payload']['owner'])$error='Exact customer assignment changed. Capture a new report.';
                    else{$r['state']='shared';$r['review']=array('actor'=>(int)get_current_user_id(),'at_utc'=>current_time('mysql',true),'digest'=>$r['digest']);}
                }elseif($verb==='withdraw'&&$r['state']==='shared'){
                    $r['state']='withdrawn';$r['withdrawal']=array('actor'=>(int)get_current_user_id(),'at_utc'=>current_time('mysql',true));
                }else $error='Invalid report transition.';
                if($error===''){$r['version']++;if(!self::write($id,$r))$error='Report state could not be saved and verified.';}
            }finally{delete_option($lock);}
            if($error!=='')self::fail($error);
        }
        wp_safe_redirect(self::admin_url(array('report_id'=>$id)),303);exit;
    }
    private static function page($key) {
        $raw=isset($_GET[$key])&&is_string($_GET[$key])?wp_unslash($_GET[$key]):'1';
        return max(1,min(500,self::id($raw)));
    }
    public static function customer_shortcode() {
        $c=self::customer_context();
        if(!$c)return '';
        $page=self::page('ss_report_page');
        $q=new WP_Query(array('post_type'=>self::TYPE,'post_status'=>'private','post_parent'=>$c['business'],
            'meta_query'=>array('relation'=>'AND',array('key'=>self::OWNER,'value'=>(string)$c['owner']),array('key'=>self::STATE,'value'=>'shared')),
            'posts_per_page'=>20,'paged'=>$page,'orderby'=>'ID','order'=>'DESC','suppress_filters'=>true));
        ob_start();
        echo '<section class="ss-customer-monthly-reports" id="ss-customer-monthly-reports"><h2>Monthly service reports</h2><p>Only administrator-reviewed versions shared with your exact customer account are available. Reports are captured evidence, not live provider analytics.</p><ul>';
        $n=0;
        foreach($q->posts as $post){
            $r=self::read_report((int)$post->ID);
            if(!$r||$r['state']!=='shared')continue;
            ++$n;
            printf('<li><a href="%s">Service report %s · version %d</a> · approved %s UTC · HTML, Print / Save as PDF and CSV</li>',
                esc_url(self::view_url($post->ID)),esc_html($r['payload']['month']),$r['payload']['revision'],esc_html($r['review']['at_utc']));
        }
        if(!$n)echo '<li>No shared reports yet.</li>';
        echo '</ul><p>';
        if($page>1)printf('<a href="%s">Previous reports</a> ',esc_url(add_query_arg('ss_report_page',$page-1)));
        if($page<$q->max_num_pages)printf('<a href="%s">More reports</a>',esc_url(add_query_arg('ss_report_page',$page+1)));
        echo '</p></section>';
        return ob_get_clean();
    }
    public static function csv_literal($value) {
        $v=(string)$value;
        return preg_match('/^[\s\x{FEFF}]*[=+@-]/u',$v)||preg_match('/^[\t\r\n]/',$v)?"'".$v:$v;
    }
    public static function csv_rows($r) {
        if(!is_array($r)||!self::valid_payload($r['payload']??null)||!self::sha($r['digest']??null)||!hash_equals(self::digest($r['payload']),$r['digest']))return array();
        $p=$r['payload'];$head=array_merge(array('Customer','UTC month','Report revision','Captured UTC','Reviewed UTC','Report state','Exact report SHA-256'),self::headers());
        $out=array($head);
        foreach($p['rows'] as $row)$out[]=array_map(array(__CLASS__,'csv_literal'),array_merge(array($p['customer'],$p['month'],(string)$p['revision'],
            $p['captured_utc'],$r['review']['at_utc']??'',(string)($r['state']??'draft'),$r['digest']),$row));
        return $out;
    }
    public static function write_csv($stream,$r) {
        if(!is_resource($stream)||!($rows=self::csv_rows($r)))return false;
        foreach($rows as $row)if(fputcsv($stream,$row,',','"','')===false)return false;
        return true;
    }
    private static function report_body($r) {
        $p=$r['payload'];$summary=array();
        foreach($p['rows'] as $row){
            if(in_array($row[1],array('Observed planned artwork records','Manually recorded published','Observed conversation requests opened','Observed shared project summaries'),true))$summary[]=$row;
        }
        printf('<header class="report-header"><p class="kicker">Spark Sprint Media Inc. · Service reporting</p><h1>%s</h1><p>Monthly service report · %s UTC · Version %d</p><p>Captured %s UTC · %s</p></header>',
            esc_html($p['customer']),esc_html($p['month']),$p['revision'],esc_html($p['captured_utc']),
            esc_html($r['state']==='shared'?'Administrator-reviewed shared version':($r['state']==='withdrawn'?'Withdrawn historical version':'Private unshared draft')));
        echo '<main><p class="disclaimer">This is a fixed report snapshot. Local workflow records, administrator-entered values and measured timestamp evidence are labeled separately. Unknown metrics are not zero; no independent social publishing or provider result is inferred.</p>';
        if($summary){
            echo '<section class="cards" aria-label="Service evidence summary">';
            foreach($summary as $row)printf('<article class="card"><h2>%s</h2><strong>%s</strong><small>%s · %s</small></article>',
                esc_html($row[1]),esc_html($row[2]),esc_html($row[4]),esc_html($row[5]));
            echo '</section>';
        }
        $sections=array();foreach($p['rows'] as $row)$sections[$row[0]][]=$row;
        foreach($sections as $name=>$items){
            printf('<section class="report-section"><h2>%s</h2><div class="table-wrap"><table><thead><tr><th scope="col">Metric / item</th><th scope="col">Value</th><th scope="col">Evidence basis and scope</th><th scope="col">Evidence / limitation</th></tr></thead><tbody>',esc_html($name));
            foreach($items as $row)printf('<tr><th scope="row">%s</th><td><strong>%s</strong><small>%s</small></td><td>%s<small>%s</small></td><td>%s</td></tr>',
                esc_html($row[1]),esc_html($row[2]),esc_html($row[3]),esc_html($row[4]),esc_html($row[5]),esc_html($row[6]));
            echo '</tbody></table></div></section>';
        }
        printf('<footer><p>Exact report SHA-256: <code>%s</code></p>',esc_html($r['digest']));
        if(!empty($r['review']['at_utc']))printf('<p>Exact version reviewed %s UTC. This review is not a guarantee of provider results.</p>',esc_html($r['review']['at_utc']));
        echo '</footer></main>';
    }
    public static function render_document($r,$id=0,$live=false) {
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;;style-src &apos;unsafe-inline&apos;;script-src &apos;unsafe-inline&apos;;form-action '.($live?'&apos;self&apos;':'&apos;none&apos;').';base-uri &apos;none&apos;"><title>Private monthly service report</title><style>*{box-sizing:border-box}body{margin:0;font:15px system-ui,-apple-system,sans-serif;color:#1c2946;background:#f5f6fb}.report-header{padding:38px max(22px,calc((100vw - 1120px)/2));background:linear-gradient(130deg,#1b2340,#4632da);color:white}.report-header h1{font-size:32px;margin:5px 0}.report-header p{margin:7px 0}.kicker{color:#a5efff;text-transform:uppercase;letter-spacing:1px;font-size:12px;font-weight:700}main,.actions{max-width:1160px;margin:auto;padding:22px}.actions{display:flex;gap:10px;flex-wrap:wrap;padding-bottom:0}button{background:#4632da;color:white;border:none;border-radius:8px;padding:9px 14px;font-weight:700;font-size:14px;cursor:pointer}.disclaimer{border-left:4px solid #06b5d7;background:#eef8fc;padding:14px;line-height:1.5}.cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:13px;margin:20px 0}.card,.report-section{background:white;border:1px solid #dde3ef;border-radius:12px;padding:18px;box-shadow:0 4px 16px #1d254405}.card h2{font-size:13px;margin:0 0 8px}.card strong{font-size:29px;color:#4632da;display:block}.card small,td small{display:block;color:#68758e;margin-top:4px}.report-section{margin:16px 0}.report-section h2{font-size:20px;margin:0 0 13px}.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;text-align:left;table-layout:fixed}th,td{padding:11px;border-bottom:1px solid #e4e7f0;vertical-align:top;overflow-wrap:anywhere}thead th{background:#eef0fa;color:#37436a;font-size:13px}th:nth-child(1){width:25%}th:nth-child(2){width:15%}th:nth-child(3){width:26%}footer{font-size:12px;color:#63708b;overflow-wrap:anywhere}@media(max-width:760px){.cards{grid-template-columns:repeat(2,minmax(0,1fr))}main,.actions{padding:12px}.report-header{padding:20px}.card,.report-section{padding:12px}table{font-size:12px;table-layout:auto}}@media print{body{background:#fff;font-size:11pt;color:#111}.actions{display:none}main{max-width:none;padding:0}.report-header{background:#fff;color:#111;padding:0 0 12pt;border-bottom:2pt solid #4632da}.kicker{color:#4632da}.cards{grid-template-columns:repeat(2,minmax(0,1fr))}.card,.report-section{box-shadow:none;border:1pt solid #ddd}.card{break-inside:avoid}.report-section{break-inside:auto;page-break-inside:auto}thead{display:table-header-group}tr{break-inside:avoid;page-break-inside:avoid}td,th{font-size:9pt}.table-wrap{overflow:visible}@page{size:A4;margin:15mm}}</style></head><body>';
        echo '<nav class="actions" aria-label="Report actions"><button type="button" onclick="window.print()">Print / Save as PDF</button>';
        if($live){
            foreach(array('html'=>'Download HTML','csv'=>'Download CSV') as $fmt=>$label){
                printf('<form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="report_id" value="%d"><input type="hidden" name="format" value="%s">',
                    esc_url(admin_url('admin-post.php')),esc_attr(self::EXPORT),$id,esc_attr($fmt));
                wp_nonce_field(self::EXPORT.'_'.$id);printf('<button type="submit">%s</button></form>',esc_html($label));
            }
        }
        echo '</nav>';self::report_body($r);echo '</body></html>';
    }
    private static function private_headers() {
        if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
        nocache_headers();header('Cache-Control: private, no-store, max-age=0, must-revalidate',true);
        header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; script-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
    }
    public static function view_response() {
        if(!isset($_GET[self::QUERY])||!is_string($_GET[self::QUERY])||$_GET[self::QUERY]!=='1')return;
        self::private_headers();
        if(($_SERVER['REQUEST_METHOD']??'')!=='GET'){status_header(405);exit;}
        $id=self::id(isset($_GET['report_id'])&&is_string($_GET['report_id'])?wp_unslash($_GET['report_id']):'');
        $r=self::read_report($id);
        if(!$r){status_header(403);header('Content-Type: text/plain; charset=UTF-8');echo 'Private report unavailable.';exit;}
        status_header(200);header('Content-Type: text/html; charset=UTF-8');self::render_document($r,$id,true);exit;
    }
    public static function export_handle() {
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')self::fail('POST required.',405);
        $id=self::id(self::field('report_id'));$r=self::read_report($id);
        if(!$r)self::fail('Private report unavailable.',403);
        check_admin_referer(self::EXPORT.'_'.$id);
        $fmt=self::field('format');
        if(!in_array($fmt,array('csv','html'),true))self::fail('Unsupported report export.');
        $name='service-report-'.$r['payload']['month'].'-v'.$r['payload']['revision'].'.'.$fmt;
        self::private_headers();header('Content-Type: '.($fmt==='csv'?'text/csv':'text/html').'; charset=UTF-8');
        header('Content-Disposition: attachment; filename="'.$name.'"');
        if($fmt==='csv'){$stream=fopen('php://output','w');self::write_csv($stream,$r);if(is_resource($stream))fclose($stream);}
        else self::render_document($r,0,false);
        exit;
    }
    public static function screen() {
        if(!self::admin_allowed())self::fail('Access denied.',403);
        echo '<div class="wrap"><h1>Customer monthly service reports</h1><p>Capture one immutable customer-scoped evidence version and review it before sharing. Sharing makes only that report visible to the exact currently assigned customer account; no message is sent.</p>';
        $id=self::id(isset($_GET['report_id'])&&is_string($_GET['report_id'])?wp_unslash($_GET['report_id']):'');
        if($id){
            $r=self::record($id);
            if(!$r)echo '<p>Report unavailable.</p>';
            else{
                printf('<h2>Report #%d · %s · version %d · %s</h2><p>Exact fingerprint: <code>%s</code></p><p><a href="%s" target="_blank" rel="noopener noreferrer">Open exact HTML report / print preview</a></p>',
                    $id,esc_html($r['payload']['month']),$r['payload']['revision'],esc_html($r['state']),esc_html($r['digest']),esc_url(self::view_url($id)));
                $current=self::owner($r['payload']['business'])===$r['payload']['owner'];
                if(!$current)echo '<p>Current customer assignment differs. Customer access fails closed; this historical payload is not rewritten.</p>';
                if(($r['state']==='draft'&&$current)||$r['state']==='shared'){
                    $verb=$r['state']==='draft'?'share':'withdraw';
                    printf('<form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="verb" value="%s"><input type="hidden" name="id" value="%d"><input type="hidden" name="version" value="%d"><input type="hidden" name="digest" value="%s">',
                        esc_url(admin_url('admin-post.php')),esc_attr(self::ACTION),esc_attr($verb),$id,$r['version'],esc_attr($r['digest']));
                    wp_nonce_field(self::ACTION);
                    echo '<p><label><input name="confirm" type="checkbox" value="1" required> '.esc_html($verb==='share'?'I reviewed the exact saved report and its evidence/limitations; I authorize this version for the assigned customer account only.':'Withdraw customer access to this exact version; keep the historical record.').'</label></p>';
                    printf('<button type="submit" class="button button-primary">%s</button></form>',esc_html($verb==='share'?'Share reviewed version internally':'Withdraw this version'));
                }
                echo '<p>Report content is immutable. Capture a new draft to change evidence, notes or values.</p><table class="widefat"><thead><tr>';
                foreach(self::headers() as $h)printf('<th scope="col">%s</th>',esc_html($h));
                echo '</tr></thead><tbody>';
                foreach($r['payload']['rows'] as $row){echo '<tr>';foreach($row as $cell)printf('<td>%s</td>',esc_html($cell));echo '</tr>';}
                echo '</tbody></table>';
            }
        }
        echo '<h2>Capture new report draft</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.esc_attr(self::ACTION).'"><input type="hidden" name="verb" value="capture">';
        wp_nonce_field(self::ACTION);
        echo '<p><label>Customer business <select name="business" required><option value="">Choose assigned customer</option>';
        if(class_exists('SparkSprint_Customers'))foreach(get_posts(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>array('private','publish'),'numberposts'=>200,'orderby'=>'title','order'=>'ASC')) as $p)
            if(self::owner((int)$p->ID))printf('<option value="%d">%s (#%d)</option>',$p->ID,esc_html($p->post_title),$p->ID);
        echo '</select></label></p>';
        printf('<p><label>Selected UTC month <input type="month" name="month" required value="%s"></label></p>',esc_attr(gmdate('Y-m')));
        echo '<h3>Optional external source values</h3><p>Leave blank when unknown. These are manual customer-specific values from reviewed source evidence, not connected provider results.</p>';
        foreach(self::external_fields() as $key=>$label)printf('<p><label>%s <input type="text" inputmode="%s" name="external[%s]" maxlength="12"></label></p>',
            esc_html($label),esc_attr($key==='ad_spend'?'decimal':'numeric'),esc_attr($key));
        echo '<p><label>Short source/report reference (no URLs or credentials) <input type="text" name="source" maxlength="400"></label></p>';
        echo '<p><label><input type="checkbox" name="external_confirm" value="1"> Values entered are actual reviewed source values for the selected customer and month; blanks are unknown.</label></p>';
        echo '<p><label>Optional customer-safe service note (not measured data)<br><textarea name="note" maxlength="1000" rows="4" class="large-text"></textarea></label></p><button type="submit" class="button button-primary">Capture immutable draft</button></form>';
        $page=self::page('report_page');
        $q=new WP_Query(array('post_type'=>self::TYPE,'post_status'=>'private','posts_per_page'=>25,'paged'=>$page,'orderby'=>'ID','order'=>'DESC','suppress_filters'=>true));
        echo '<h2>Private report versions</h2><table class="widefat"><thead><tr><th>Customer</th><th>Month</th><th>Revision</th><th>State</th><th>Report</th></tr></thead><tbody>';
        foreach($q->posts as $post){
            $r=self::record((int)$post->ID);if(!$r)continue;
            $p=$r['payload'];
            printf('<tr><td>%s</td><td>%s</td><td>%d</td><td>%s</td><td><a href="%s">Review exact version</a></td></tr>',
                esc_html($p['customer']),esc_html($p['month']),$p['revision'],esc_html($r['state']),esc_url(self::admin_url(array('report_id'=>$post->ID,'report_page'=>$page))));
        }
        echo '</tbody></table><p>';
        if($page>1)printf('<a href="%s">Previous</a> ',esc_url(self::admin_url(array('report_page'=>$page-1))));
        if($page<$q->max_num_pages)printf('<a href="%s">Next</a>',esc_url(self::admin_url(array('report_page'=>$page+1))));
        echo '</p></div>';
    }
}
