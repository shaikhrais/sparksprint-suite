<?php
/**
 * Plugin Name: SparkSprint Campaign Planning
 * Description: Private customer campaign plans, owner approval, and manual performance records; no external launch.
 * Version: 0.2.2
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * Text Domain: sparksprint-campaigns
 */
defined('ABSPATH') || exit;
final class SparkSprint_Campaigns {
    const TYPE = 'ss_campaign_record';
    const SLUG = 'sparksprint-campaigns';
    const ACTION = 'ss_campaign_save';
    const CAP = 'manage_options';

    public static function boot() {
        add_action('init', array(__CLASS__, 'register'));
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_' . self::ACTION, array(__CLASS__, 'handle'));
    }

    public static function register() {
        // No public route, built-in editing, public REST, or feed.
        register_post_type(self::TYPE, array(
            'label' => 'SparkSprint Campaign Planning',
            'public' => false,
            'publicly_queryable' => false,
            'show_ui' => false,
            'show_in_rest' => false,
            'show_in_nav_menus' => false,
            'show_in_admin_bar' => false,
            'can_export' => false,
            'map_meta_cap' => false,
            'capabilities' => array_fill_keys(array(
                'edit_post','read_post','delete_post','edit_posts','edit_others_posts',
                'publish_posts','read_private_posts','delete_posts','delete_private_posts',
                'delete_published_posts','delete_others_posts','edit_private_posts',
                'edit_published_posts','create_posts'
            ), self::CAP),
            'exclude_from_search' => true,
            'rewrite' => false,
            'query_var' => false,
            'supports' => array('title', 'editor'),
        ));
    }

    public static function menu() {
        add_menu_page('SparkSprint Campaign Planning', 'Campaign Planning', self::CAP, self::SLUG, array(__CLASS__, 'screen'), 'dashicons-clipboard', 65);
    }

    private static function field($key) {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
    }
    private static function check_access() {
        if (!current_user_can(self::CAP)) wp_die('Access denied.', '', array('response' => 403));
    }
    private static function limit($s, $length) {
        return function_exists('mb_substr') ? mb_substr($s, 0, $length) : substr($s, 0, $length);
    }
    private static function record($id) {
        $post = get_post($id);
        if (!$post || $post->post_type !== self::TYPE || $post->post_status !== 'private') return null;
        $data = json_decode($post->post_content, true);
        if (!is_array($data) || !isset($data['version'], $data['status']) || !is_int($data['version'])) return null;
        $owner=$data['customer_id'] ?? 0;
        if(!is_int($owner) || $owner<0 || (int)$post->post_parent!==$owner) return null;
        return array($post,$data);
    }
    private static function customer_profile($id) {
        if (!is_int($id) || $id<=0 || !class_exists('SparkSprint_Customers')) return null;
        $post=get_post($id);
        if(!$post || $post->post_type!==SparkSprint_Customers::POST_TYPE
            || !in_array($post->post_status,array('publish','private'),true) || $post->post_password!=='' ||
            !SparkSprint_Customers::valid_status(get_post_meta($id,SparkSprint_Customers::STATUS_META,true))) return null;
        return $post;
    }
    private static function parse_id($raw) {
        if (!is_string($raw) || !preg_match('/\A(?:0|[1-9][0-9]*)\z/D',$raw)) return null;
        $id=filter_var($raw,FILTER_VALIDATE_INT,array('options'=>array('min_range'=>0)));
        return $id===false ? null : $id;
    }
    private static function url($args = array()) {
        return add_query_arg(array_merge(array('page' => self::SLUG), $args), admin_url('admin.php'));
    }
    private static function fail($message) {
        wp_die(esc_html($message), '', array('response' => 400, 'back_link' => true));
    }
    public static function statuses() {
        return array('draft'=>'Return to draft','review'=>'Submit for review','approved'=>'Record approval','tracking'=>'Start internal tracking','completed'=>'Record completion','archived'=>'Archive');
    }
    public static function transitions() {
        return array('draft'=>array('review'),'review'=>array('draft','approved'),'approved'=>array('draft','tracking'),'tracking'=>array('completed'),'completed'=>array('archived'),'archived'=>array());
    }
    public static function handle() {
        self::check_access();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('POST required.', '', array('response' => 405));
        check_admin_referer(self::ACTION);
        $id = absint(self::field('id'));
        $verb = self::field('verb');
        $record = $id ? self::record($id) : null;
        if ($id && !$record) self::fail('Record not found.');
        $actor = get_current_user_id();
        $time = current_time('mysql', true);
        if ($verb === 'save') {
            if ($record && $record[1]['status'] !== 'draft') self::fail('Return the record to draft before editing.');
            $title = self::limit(sanitize_text_field(self::field('title')), 160);
            if ($title === '') self::fail('Title is required.');
            $data = self::read_fields($record ? $record[1] : null);
            $data['status'] = 'draft';
            $data['version'] = $record ? $record[1]['version'] + 1 : 1;
            $data['history'] = $record ? ($record[1]['history'] ?? array()) : array();
        } elseif ($verb === 'measure') {
            if (!$record || !in_array($record[1]['status'],array('approved','tracking','completed'),true)) self::fail('Record actual measurements only on an approved, tracking or completed campaign.');
            $title=$record[0]->post_title;
            $data=$record[1];
            $data['measurement']=self::measurement_fields();
            $data['version']++;
        } else {
            if (!$record) self::fail('Record required.');
            $title = $record[0]->post_title;
            $data = $record[1];
            $allowed = self::transitions()[$data['status']] ?? array();
            if (!in_array($verb, $allowed, true)) self::fail('Invalid workflow transition.');
            self::validate_transition($verb, $data);
            $data['status'] = $verb;
            $data['version']++;
        }
        if ($record && (string)$record[1]['version'] !== self::field('version')) self::fail('This record changed; reload before saving.');
        $data['history'][] = array('actor' => $actor, 'time_utc' => $time, 'event' => $verb);
        $encoded = wp_json_encode($data);
        if (!$encoded || strlen($encoded) > 1000000) self::fail('Record exceeds storage limit.');
        $postarr = array('post_type' => self::TYPE, 'post_title' => $title, 'post_status' => 'private', 'post_content' => $encoded, 'post_parent'=>$data['customer_id'] ?? 0);
        if ($id) $postarr['ID'] = $id;
        $result = wp_insert_post(wp_slash($postarr), true);
        if (is_wp_error($result) || !$result) self::fail('Storage failed. No success is claimed.');
        $saved = self::record($result);
        if (!$saved || $saved[1] !== $data) self::fail('Stored record could not be verified. Inspect it before retrying.');
        wp_safe_redirect(self::url(array('ss_id' => $result, 'ss_saved' => '1')), 303);
        exit;
    }

    private static function hidden($id, $version, $verb = 'save') {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field(self::ACTION);
        printf('<input type="hidden" name="action" value="%s"><input type="hidden" name="id" value="%d"><input type="hidden" name="version" value="%d"><input type="hidden" name="verb" value="%s">', esc_attr(self::ACTION), $id, $version, esc_attr($verb));
    }

    private static function input($label, $name, $value, $type = 'text') {
        printf('<p><label>%s <input class="regular-text" type="%s" name="%s" value="%s"></label></p>', esc_html($label), esc_attr($type), esc_attr($name), esc_attr($value));
    }

    private static function textarea($label, $name, $value) {
        printf('<p><label>%s<br><textarea class="large-text" rows="5" name="%s">%s</textarea></label></p>', esc_html($label), esc_attr($name), esc_textarea($value));
    }

    private static function select_field($label, $name, $value, $choices) {
        printf('<p><label>%s <select name="%s">', esc_html($label), esc_attr($name));
        foreach ($choices as $key => $text) printf('<option value="%s" %s>%s</option>', esc_attr($key), selected($value, $key, false), esc_html($text));
        echo '</select></label></p>';
    }

    public static function screen() {
        self::check_access();
        $id = isset($_GET['ss_id']) && is_string($_GET['ss_id']) ? absint($_GET['ss_id']) : 0;
        $record = $id ? self::record($id) : null;
        if ($id && !$record) self::fail('Record unavailable.');
        $data = $record ? $record[1] : array('status'=>'draft','version'=>0);
        if($record && !isset($data['customer_id'])) $data['customer_id']=0;
        echo '<div class="wrap"><h1>SparkSprint Campaign Planning</h1>';
        echo '<p>Private customer campaign planning and tracking only. Artwork choices, exact customer selection, final asset review and scheduling are separate; no advertising spend, outbound communication or auto-publication.</p>';
        if (isset($_GET['ss_saved']) && $_GET['ss_saved'] === '1') echo '<p role="status">Record saved.</p>';
        printf('<p><a href="%s">New record</a></p>', esc_url(self::url()));
        if ($data['status'] === 'draft') {
            self::hidden($id, $data['version']);
            self::input('Title', 'title', $record ? $record[0]->post_title : '');
            self::form_fields($data);
            submit_button('Save draft'); echo '</form>';
        }
        if ($record) {
            printf('<h2>%s</h2><p>Status: %s; version %d.</p>', esc_html($record[0]->post_title), esc_html(self::statuses()[$data['status']] ?? $data['status']), $data['version']);
            self::summary_fields($data);
            self::measurement_panel($id,$data);
            foreach (self::transitions()[$data['status']] ?? array() as $verb) {
                self::hidden($id, $data['version'], $verb);
                self::transition_form($verb, $data);
                submit_button(self::statuses()[$verb], 'secondary'); echo '</form>';
            }
            echo '<h3>Workflow history (UTC)</h3><ul>';
            foreach (array_reverse($data['history'] ?? array()) as $event) printf('<li>%s — user #%d — %s</li>', esc_html($event['time_utc']), (int)$event['actor'], esc_html($event['event']));
            echo '</ul>';
        }
        $page = isset($_GET['ss_page']) && is_string($_GET['ss_page']) ? max(1, absint($_GET['ss_page'])) : 1;
        $raw=isset($_GET['ss_campaign_customer']) && is_string($_GET['ss_campaign_customer']) ? wp_unslash($_GET['ss_campaign_customer']) : '';
        $owner=$raw==='' ? null : self::parse_id($raw);
        if($raw!=='' && ($owner===null || ($owner && !self::customer_profile($owner)))) self::fail('Customer unavailable.');
        echo '<h2>Records</h2><form method="get"><input type="hidden" name="page" value="'.esc_attr(self::SLUG).'">';
        self::select_field('Customer business','ss_campaign_customer',$raw,array(''=>'All')+self::customers());
        submit_button('Filter records','secondary'); echo '</form>';
        $args=array('post_type'=>self::TYPE,'post_status'=>'private','posts_per_page'=>25,'paged'=>$page,'orderby'=>'modified','order'=>'DESC');
        if($owner!==null) $args['post_parent']=$owner;
        $query = new WP_Query($args);
        echo '<h2>Campaign performance board</h2><p>All campaigns are available via customer filters and pagination. Actuals are manually recorded cumulative snapshots; no provider connection is inferred. Draft budgets are plans, not expenses. Missing evidence is not zero. Leads and paid customers may overlap across campaigns; portfolio conversion and CAC are not summed.</p>';
        printf('<p>%d matching records; up to 25 on this page.</p>',(int)$query->found_posts);
        echo '<p><a class="button" href="'.esc_url(admin_url('admin.php?page=sparksprint-leads')).'">Open lead register</a> <a class="button" href="'.esc_url(admin_url('admin.php?page=sparksprint-kanban')).'">Open CRM Kanban</a> <a class="button" href="'.esc_url(admin_url('admin.php?page=ss-support-conversations')).'">Open customer conversations</a></p>';
        echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>Title</th><th>Customer</th><th>Status</th><th>Planned CAD</th><th>Actual expense CAD</th><th>Clicks</th><th>Leads</th><th>Conversations</th><th>Qualified</th><th>Won leads</th><th>Paid customers</th><th>Lead conversion</th><th>CPL CAD</th><th>CAC CAD</th><th>Evidence date</th><th>Last modified</th></tr></thead><tbody>';
        $page_planned=0;$page_expense=0;$measured=0;$shown=0;
        foreach ($query->posts as $item) {
            $rec = self::record($item->ID);
            if (!$rec) continue;
            if($owner!==null && ($rec[1]['customer_id'] ?? 0)!==$owner) continue;
            $customer=self::customer_profile($rec[1]['customer_id'] ?? 0);
            printf('<tr><td><a href="%s">%s</a></td><td>%s</td><td>%s</td><td>%s</td>', esc_url(self::url(array('ss_id'=>$item->ID,'ss_page'=>$page,'ss_campaign_customer'=>$raw))), esc_html($item->post_title),esc_html($customer ? $customer->post_title : 'Agency / unassigned'), esc_html(isset(self::statuses()[$rec[1]['status']])?ucfirst($rec[1]['status']):'Unknown'),esc_html(number_format(($rec[1]['budget_cents']??0)/100,2)));
            $cells=self::board_cells($rec[1]['measurement']??null);
            $shown++;$page_planned+=(int)($rec[1]['budget_cents']??0);
            if($cells[0]!=='Not measured'){$measured++;$page_expense+=$rec[1]['measurement']['expense_cents'];}
            foreach($cells as $value)printf('<td>%s</td>',esc_html($value));
            printf('<td>%s</td></tr>',esc_html($item->post_modified));
        }
        echo '</tbody></table></div>';
        printf('<p><strong>Current page subtotal:</strong> Planned CAD $%s. Actual recorded expenses: %s (%d/%d campaigns measured). Unmeasured expenses are excluded, not assumed zero.</p>',esc_html(number_format($page_planned/100,2)),$measured?esc_html('CAD 
        if ($page > 1) printf('<a href="%s">Previous</a> ', esc_url(self::url(array('ss_page'=>$page-1,'ss_campaign_customer'=>$raw))));
        if ($page < $query->max_num_pages) printf('<a href="%s">Next</a>', esc_url(self::url(array('ss_page'=>$page+1,'ss_campaign_customer'=>$raw))));
        echo '</p></div>';
    }

    private static function measured_count($key) {
        $raw=self::field($key);
        if(!preg_match('/\A(?:0|[1-9][0-9]{0,8})\z/D',$raw))self::fail('Measured counts must be whole nonnegative numbers; enter zero only when verified.');
        return (int)$raw;
    }
    private static function measurement_fields(){
        $reference=self::limit(sanitize_textarea_field(self::field('measurement_reference')),1000);
        if(self::field('measurement_confirm')!=='1'||$reference==='')self::fail('Confirm the actual evidence and enter a source reference.');
        $date=self::date_value(self::field('measurement_date'));
        if($date>current_time('Y-m-d',true))self::fail('Measurement date cannot be in the future.');
        if(self::field('measurement_spend')==='')self::fail('Enter actual recorded expense, not an empty estimate.');
        $m=array('date'=>$date,'expense_cents'=>self::amount(self::field('measurement_spend')),'reference'=>$reference,'actor'=>get_current_user_id(),'time_utc'=>current_time('mysql',true));
        foreach(array('clicks','leads','conversations','qualified','won','paid') as $key)$m[$key]=self::measured_count('measurement_'.$key);
        if($m['qualified']>$m['leads']||$m['won']>$m['leads']||$m['paid']>$m['won'])self::fail('Qualified and won leads cannot exceed leads; paid customers cannot exceed won leads.');
        return $m;
    }
    public static function board_cells($m){
        if(!is_array($m)||!isset($m['date'],$m['expense_cents'],$m['clicks'],$m['leads'],$m['conversations'],$m['qualified'],$m['won'],$m['paid']))return array_fill(0,11,'Not measured');
        foreach(array('expense_cents','clicks','leads','conversations','qualified','won','paid') as $key)if(!is_int($m[$key])||$m[$key]<0)return array_fill(0,11,'Not measured');
        $expense=$m['expense_cents']/100;
        return array(number_format($expense,2),(string)$m['clicks'],(string)$m['leads'],(string)$m['conversations'],(string)$m['qualified'],(string)$m['won'],(string)$m['paid'],
            $m['clicks']?number_format(100*$m['leads']/$m['clicks'],1).'%':'N/A',
            $m['leads']?number_format($expense/$m['leads'],2):'N/A',
            $m['paid']?number_format($expense/$m['paid'],2):'N/A',(string)$m['date']);
    }
    private static function measurement_panel($id,$data){
        $m=$data['measurement']??null;
        echo '<h3>Actual campaign performance</h3><p>Use source-confirmed cumulative results for this campaign only. Expense includes the costs you document in the reference; no auto-retrieval or spending occurs. Do not store names, message text, or credentials in the reference.</p>';
        if(is_array($m)&&isset($m['reference']))printf('<p>Latest evidence: %s (UTC). Source: %s</p>',esc_html($m['date']??''),esc_html($m['reference']));
        if(!in_array($data['status'],array('approved','tracking','completed'),true))return;
        self::hidden($id,$data['version'],'measure');
        self::input('Date of measurement (UTC)','measurement_date',$m['date']??'','date');
        self::input('Actual cumulative expense CAD','measurement_spend',isset($m['expense_cents'])?number_format($m['expense_cents']/100,2,'.',''):'');
        foreach(array('clicks'=>'Recorded clicks','leads'=>'Attributed leads','conversations'=>'Recorded conversations','qualified'=>'Qualified leads','won'=>'Won leads','paid'=>'Verified paying customers') as $key=>$label)self::input($label,'measurement_'.$key,isset($m[$key])?(string)$m[$key]:'','number');
        self::textarea('Evidence source / receipt or reporting reference','measurement_reference',$m['reference']??'');
        echo '<p><label><input type="checkbox" name="measurement_confirm" value="1" required> I verified the actual values and attribution (not estimates).</label></p>';
        submit_button('Save measured performance','secondary');echo '</form>';
    }
    private static function channels() {
        return array('seo'=>'SEO', 'social'=>'Organic social', 'search'=>'Paid search planning', 'paid_social'=>'Paid social planning', 'email'=>'Email planning', 'events'=>'Events', 'other'=>'Other');
    }
    private static function amount($raw) {
        if ($raw === '') return 0;
        if (!preg_match('/\A([0-9]{1,7})(?:\.([0-9]{1,2}))?\z/D', $raw, $m)) self::fail('Budget must be a valid nonnegative CAD amount.');
        return (int)$m[1]*100+(int)str_pad($m[2] ?? '', 2, '0');
    }
    private static function date_value($raw) {
        if (!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $raw)) self::fail('Enter a valid calendar date.');
        $date = date_create_immutable_from_format('!Y-m-d', $raw);
        if (!$date || $date->format('Y-m-d') !== $raw) self::fail('Enter a valid calendar date.');
        return $raw;
    }
    private static function customers() {
        $choices=array('0'=>'Agency / unassigned');
        if (class_exists('SparkSprint_Customers')) foreach(get_posts(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>array('publish','private'),'numberposts'=>200,'orderby'=>'title','order'=>'ASC')) as $post)
            if(self::customer_profile((int)$post->ID)) $choices[(string)$post->ID]=$post->post_title;
        return $choices;
    }
    private static function read_fields($previous=null) {
        $channel=self::field('channel');
        $start=self::date_value(self::field('start'));
        $end=self::date_value(self::field('end'));
        $objective=self::limit(sanitize_textarea_field(self::field('objective')), 4000);
        if (!isset(self::channels()[$channel]) || $end < $start || $objective === '') self::fail('Check channel, objective and date order.');
        $raw=self::field('customer_id');
        $id=self::parse_id($raw==='' ? '0' : $raw);
        if($id===null || ($id && !self::customer_profile($id))) self::fail('Choose an available customer business.');
        if($previous && ($previous['customer_id'] ?? 0)!==$id) self::fail('Customer ownership is fixed; create a new campaign for another client.');
        return array('customer_id'=>$id,'channel'=>$channel,'start'=>$start,'end'=>$end,'budget_cents'=>self::amount(self::field('budget')),
            'objective'=>$objective,'audience'=>self::limit(sanitize_textarea_field(self::field('audience')), 2000),
            'kpis'=>self::limit(sanitize_textarea_field(self::field('kpis')), 2000),'approval'=>null,'results'=>null);
    }
    private static function validate_transition($verb, &$data) {
        if ($verb === 'draft' || $verb === 'review') { $data['approval']=null; $data['results']=null; if(!empty($data['measurement']))self::fail('A campaign with measured performance cannot return to draft. Preserve attribution evidence.'); }
        if ($verb === 'approved') {
            if (!empty($data['customer_id']) && !self::customer_profile($data['customer_id'])) self::fail('Customer unavailable.');
            if (self::field('reviewed') !== '1') self::fail('Document review and authorization first.');
            $reference=self::limit(sanitize_textarea_field(self::field('reference')),1000);
            if ($reference === '') self::fail('Approval reference is required.');
            $data['approval']=array('actor'=>get_current_user_id(),'time_utc'=>current_time('mysql',true),'reference'=>$reference);
        }
        if ($verb === 'completed') {
            $results=self::limit(sanitize_textarea_field(self::field('results')),4000);
            if ($results === '') self::fail('Report verified outcomes with evidence, or explicitly state no measured data.');
            $data['results']=$results;
        }
    }
    private static function form_fields($data) {
        if(isset($data['customer_id'])) {
            $owner=self::customer_profile($data['customer_id']);
            printf('<p>Customer: %s (fixed)</p><input type="hidden" name="customer_id" value="%d">',esc_html($owner ? $owner->post_title : 'Agency / unassigned'),$data['customer_id']);
        } else self::select_field('Customer business (fixed after creation)','customer_id','0',self::customers());
        self::select_field('Channel', 'channel', $data['channel'] ?? 'seo', self::channels());
        self::input('Start date', 'start', $data['start'] ?? '', 'date');
        self::input('End date', 'end', $data['end'] ?? '', 'date');
        self::input('Proposed budget CAD (planning only)', 'budget', isset($data['budget_cents']) ? number_format($data['budget_cents']/100, 2, '.', '') : '');
        self::textarea('Objective', 'objective', $data['objective'] ?? '');
        self::textarea('Audience / scope (business data only)', 'audience', $data['audience'] ?? '');
        self::textarea('Measurement goals (not achieved results)', 'kpis', $data['kpis'] ?? '');
    }
    private static function summary_fields($data) {
        $owner=self::customer_profile($data['customer_id'] ?? 0);
        printf('<p>Customer: %s.</p>',esc_html($owner ? $owner->post_title : 'Agency / unassigned'));
        if($owner && class_exists('SparkSprint_Content') && !empty($data['start'])) {
            $url=add_query_arg(array('page'=>'sparksprint-content','ss_calendar_customer'=>$owner->ID,'ss_calendar_month'=>substr($data['start'],0,7)),admin_url('admin.php'));
            printf('<p><a href="%s">Open customer artwork calendar for campaign start month</a></p><p>Use the client’s current approved brand preferences, then prepare three creative options for each platform and planned date. Only the selected, finalized option may proceed to the separate artwork schedule; campaign approval does not authorize it.</p>',esc_url($url));
        }
        printf('<p>Channel: %s; %s to %s. Proposed budget CAD $%s.</p><p>Objective: %s</p><p>Audience: %s</p><p>Goals: %s</p>', esc_html(self::channels()[$data['channel']] ?? ''), esc_html($data['start'] ?? ''), esc_html($data['end'] ?? ''), esc_html(number_format(($data['budget_cents'] ?? 0)/100,2)), esc_html($data['objective'] ?? ''), esc_html($data['audience'] ?? ''), esc_html($data['kpis'] ?? ''));
        if (!empty($data['approval'])) printf('<p>Approval evidence: %s.</p>', esc_html($data['approval']['reference']));
        if (!empty($data['results'])) printf('<p>Manually recorded outcomes: %s</p>', esc_html($data['results']));
    }
    private static function transition_form($verb, $data) {
        if ($verb === 'approved') {
            echo '<p><label><input name="reviewed" type="checkbox" value="1" required> I have reviewed the plan and recorded actual owner authorization. No spend, messaging, or publication occurs here.</label></p>';
            self::textarea('Actual approval evidence/reference', 'reference', '');
        }
        if ($verb === 'completed') self::textarea('Measured outcomes with source references or no measured data', 'results', '');
        if ($verb === 'tracking') echo '<p>Internal tracking status only; no campaign is launched.</p>';
    }

}
SparkSprint_Campaigns::boot();
.number_format($page_expense/100,2)):'Not measured',$measured,$shown);
        echo '<p>';
        if ($page > 1) printf('<a href="%s">Previous</a> ', esc_url(self::url(array('ss_page'=>$page-1,'ss_campaign_customer'=>$raw))));
        if ($page < $query->max_num_pages) printf('<a href="%s">Next</a>', esc_url(self::url(array('ss_page'=>$page+1,'ss_campaign_customer'=>$raw))));
        echo '</p></div>';
    }

    private static function measured_count($key) {
        $raw=self::field($key);
        if(!preg_match('/\A(?:0|[1-9][0-9]{0,8})\z/D',$raw))self::fail('Measured counts must be whole nonnegative numbers; enter zero only when verified.');
        return (int)$raw;
    }
    private static function measurement_fields(){
        $reference=self::limit(sanitize_textarea_field(self::field('measurement_reference')),1000);
        if(self::field('measurement_confirm')!=='1'||$reference==='')self::fail('Confirm the actual evidence and enter a source reference.');
        $date=self::date_value(self::field('measurement_date'));
        if($date>current_time('Y-m-d',true))self::fail('Measurement date cannot be in the future.');
        if(self::field('measurement_spend')==='')self::fail('Enter actual recorded expense, not an empty estimate.');
        $m=array('date'=>$date,'expense_cents'=>self::amount(self::field('measurement_spend')),'reference'=>$reference,'actor'=>get_current_user_id(),'time_utc'=>current_time('mysql',true));
        foreach(array('clicks','leads','conversations','qualified','won','paid') as $key)$m[$key]=self::measured_count('measurement_'.$key);
        if($m['qualified']>$m['leads']||$m['won']>$m['leads']||$m['paid']>$m['won'])self::fail('Qualified and won leads cannot exceed leads; paid customers cannot exceed won leads.');
        return $m;
    }
    public static function board_cells($m){
        if(!is_array($m)||!isset($m['date'],$m['expense_cents'],$m['clicks'],$m['leads'],$m['conversations'],$m['qualified'],$m['won'],$m['paid']))return array_fill(0,11,'Not measured');
        foreach(array('expense_cents','clicks','leads','conversations','qualified','won','paid') as $key)if(!is_int($m[$key])||$m[$key]<0)return array_fill(0,11,'Not measured');
        $expense=$m['expense_cents']/100;
        return array(number_format($expense,2),(string)$m['clicks'],(string)$m['leads'],(string)$m['conversations'],(string)$m['qualified'],(string)$m['won'],(string)$m['paid'],
            $m['clicks']?number_format(100*$m['leads']/$m['clicks'],1).'%':'N/A',
            $m['leads']?number_format($expense/$m['leads'],2):'N/A',
            $m['paid']?number_format($expense/$m['paid'],2):'N/A',(string)$m['date']);
    }
    private static function measurement_panel($id,$data){
        $m=$data['measurement']??null;
        echo '<h3>Actual campaign performance</h3><p>Use source-confirmed cumulative results for this campaign only. Expense includes the costs you document in the reference; no auto-retrieval or spending occurs. Do not store names, message text, or credentials in the reference.</p>';
        if(is_array($m)&&isset($m['reference']))printf('<p>Latest evidence: %s (UTC). Source: %s</p>',esc_html($m['date']??''),esc_html($m['reference']));
        if(!in_array($data['status'],array('approved','tracking','completed'),true))return;
        self::hidden($id,$data['version'],'measure');
        self::input('Date of measurement (UTC)','measurement_date',$m['date']??'','date');
        self::input('Actual cumulative expense CAD','measurement_spend',isset($m['expense_cents'])?number_format($m['expense_cents']/100,2,'.',''):'');
        foreach(array('clicks'=>'Recorded clicks','leads'=>'Attributed leads','conversations'=>'Recorded conversations','qualified'=>'Qualified leads','won'=>'Won leads','paid'=>'Verified paying customers') as $key=>$label)self::input($label,'measurement_'.$key,isset($m[$key])?(string)$m[$key]:'','number');
        self::textarea('Evidence source / receipt or reporting reference','measurement_reference',$m['reference']??'');
        echo '<p><label><input type="checkbox" name="measurement_confirm" value="1" required> I verified the actual values and attribution (not estimates).</label></p>';
        submit_button('Save measured performance','secondary');echo '</form>';
    }
    private static function channels() {
        return array('seo'=>'SEO', 'social'=>'Organic social', 'search'=>'Paid search planning', 'paid_social'=>'Paid social planning', 'email'=>'Email planning', 'events'=>'Events', 'other'=>'Other');
    }
    private static function amount($raw) {
        if ($raw === '') return 0;
        if (!preg_match('/\A([0-9]{1,7})(?:\.([0-9]{1,2}))?\z/D', $raw, $m)) self::fail('Budget must be a valid nonnegative CAD amount.');
        return (int)$m[1]*100+(int)str_pad($m[2] ?? '', 2, '0');
    }
    private static function date_value($raw) {
        if (!preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D', $raw)) self::fail('Enter a valid calendar date.');
        $date = date_create_immutable_from_format('!Y-m-d', $raw);
        if (!$date || $date->format('Y-m-d') !== $raw) self::fail('Enter a valid calendar date.');
        return $raw;
    }
    private static function customers() {
        $choices=array('0'=>'Agency / unassigned');
        if (class_exists('SparkSprint_Customers')) foreach(get_posts(array('post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>array('publish','private'),'numberposts'=>200,'orderby'=>'title','order'=>'ASC')) as $post)
            if(self::customer_profile((int)$post->ID)) $choices[(string)$post->ID]=$post->post_title;
        return $choices;
    }
    private static function read_fields($previous=null) {
        $channel=self::field('channel');
        $start=self::date_value(self::field('start'));
        $end=self::date_value(self::field('end'));
        $objective=self::limit(sanitize_textarea_field(self::field('objective')), 4000);
        if (!isset(self::channels()[$channel]) || $end < $start || $objective === '') self::fail('Check channel, objective and date order.');
        $raw=self::field('customer_id');
        $id=self::parse_id($raw==='' ? '0' : $raw);
        if($id===null || ($id && !self::customer_profile($id))) self::fail('Choose an available customer business.');
        if($previous && ($previous['customer_id'] ?? 0)!==$id) self::fail('Customer ownership is fixed; create a new campaign for another client.');
        return array('customer_id'=>$id,'channel'=>$channel,'start'=>$start,'end'=>$end,'budget_cents'=>self::amount(self::field('budget')),
            'objective'=>$objective,'audience'=>self::limit(sanitize_textarea_field(self::field('audience')), 2000),
            'kpis'=>self::limit(sanitize_textarea_field(self::field('kpis')), 2000),'approval'=>null,'results'=>null);
    }
    private static function validate_transition($verb, &$data) {
        if ($verb === 'draft' || $verb === 'review') { $data['approval']=null; $data['results']=null; if(!empty($data['measurement']))self::fail('A campaign with measured performance cannot return to draft. Preserve attribution evidence.'); }
        if ($verb === 'approved') {
            if (!empty($data['customer_id']) && !self::customer_profile($data['customer_id'])) self::fail('Customer unavailable.');
            if (self::field('reviewed') !== '1') self::fail('Document review and authorization first.');
            $reference=self::limit(sanitize_textarea_field(self::field('reference')),1000);
            if ($reference === '') self::fail('Approval reference is required.');
            $data['approval']=array('actor'=>get_current_user_id(),'time_utc'=>current_time('mysql',true),'reference'=>$reference);
        }
        if ($verb === 'completed') {
            $results=self::limit(sanitize_textarea_field(self::field('results')),4000);
            if ($results === '') self::fail('Report verified outcomes with evidence, or explicitly state no measured data.');
            $data['results']=$results;
        }
    }
    private static function form_fields($data) {
        if(isset($data['customer_id'])) {
            $owner=self::customer_profile($data['customer_id']);
            printf('<p>Customer: %s (fixed)</p><input type="hidden" name="customer_id" value="%d">',esc_html($owner ? $owner->post_title : 'Agency / unassigned'),$data['customer_id']);
        } else self::select_field('Customer business (fixed after creation)','customer_id','0',self::customers());
        self::select_field('Channel', 'channel', $data['channel'] ?? 'seo', self::channels());
        self::input('Start date', 'start', $data['start'] ?? '', 'date');
        self::input('End date', 'end', $data['end'] ?? '', 'date');
        self::input('Proposed budget CAD (planning only)', 'budget', isset($data['budget_cents']) ? number_format($data['budget_cents']/100, 2, '.', '') : '');
        self::textarea('Objective', 'objective', $data['objective'] ?? '');
        self::textarea('Audience / scope (business data only)', 'audience', $data['audience'] ?? '');
        self::textarea('Measurement goals (not achieved results)', 'kpis', $data['kpis'] ?? '');
    }
    private static function summary_fields($data) {
        $owner=self::customer_profile($data['customer_id'] ?? 0);
        printf('<p>Customer: %s.</p>',esc_html($owner ? $owner->post_title : 'Agency / unassigned'));
        if($owner && class_exists('SparkSprint_Content') && !empty($data['start'])) {
            $url=add_query_arg(array('page'=>'sparksprint-content','ss_calendar_customer'=>$owner->ID,'ss_calendar_month'=>substr($data['start'],0,7)),admin_url('admin.php'));
            printf('<p><a href="%s">Open customer artwork calendar for campaign start month</a></p><p>Use the client’s current approved brand preferences, then prepare three creative options for each platform and planned date. Only the selected, finalized option may proceed to the separate artwork schedule; campaign approval does not authorize it.</p>',esc_url($url));
        }
        printf('<p>Channel: %s; %s to %s. Proposed budget CAD $%s.</p><p>Objective: %s</p><p>Audience: %s</p><p>Goals: %s</p>', esc_html(self::channels()[$data['channel']] ?? ''), esc_html($data['start'] ?? ''), esc_html($data['end'] ?? ''), esc_html(number_format(($data['budget_cents'] ?? 0)/100,2)), esc_html($data['objective'] ?? ''), esc_html($data['audience'] ?? ''), esc_html($data['kpis'] ?? ''));
        if (!empty($data['approval'])) printf('<p>Approval evidence: %s.</p>', esc_html($data['approval']['reference']));
        if (!empty($data['results'])) printf('<p>Manually recorded outcomes: %s</p>', esc_html($data['results']));
    }
    private static function transition_form($verb, $data) {
        if ($verb === 'approved') {
            echo '<p><label><input name="reviewed" type="checkbox" value="1" required> I have reviewed the plan and recorded actual owner authorization. No spend, messaging, or publication occurs here.</label></p>';
            self::textarea('Actual approval evidence/reference', 'reference', '');
        }
        if ($verb === 'completed') self::textarea('Measured outcomes with source references or no measured data', 'results', '');
        if ($verb === 'tracking') echo '<p>Internal tracking status only; no campaign is launched.</p>';
    }

}
SparkSprint_Campaigns::boot();
