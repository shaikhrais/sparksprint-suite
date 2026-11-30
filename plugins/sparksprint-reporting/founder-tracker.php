<?php
/** Owner-only founder execution plan; existing KPI records remain the only actuals source. */
defined('ABSPATH') || exit;
final class SparkSprint_Founder_Tracker {
    const PLAN_OPTION='ss_reporting_founder_plan_v1';
    const WEEK_PREFIX='ss_reporting_founder_week_v1_';
    const SAVE_START='ss_founder_save_start';
    const SAVE_WEEK='ss_founder_save_week';
    const ANCHOR='ss-founder-tracker';

    public static function boot() {
        add_action('admin_post_'.self::SAVE_START,array(__CLASS__,'save_start'));
        add_action('admin_post_'.self::SAVE_WEEK,array(__CLASS__,'save_week'));
    }
    private static function admin() {
        if(!current_user_can(SparkSprint_Reporting::CAP))wp_die('Access denied.','',array('response'=>403));
    }
    private static function date($start) {
        return new DateTimeImmutable($start.'-01',new DateTimeZone('UTC'));
    }
    public static function valid_start($start) {
        return SparkSprint_Reporting::valid_month($start)&&SparkSprint_Reporting::valid_month(self::date($start)->modify('+5 months')->format('Y-m'));
    }
    /** First full reporting month on or after today; editable before/after saving. */
    public static function default_start($today=null) {
        $date=new DateTimeImmutable($today??gmdate('Y-m-d'),new DateTimeZone('UTC'));
        return $date->format('d')==='01'?$date->format('Y-m'):$date->modify('first day of next month')->format('Y-m');
    }
    private static function plan() {
        $saved=get_option(self::PLAN_OPTION,array());
        return is_array($saved)&&self::valid_start($saved['start']??null)?$saved:array();
    }
    public static function selected_start(){return self::plan()['start']??self::default_start();}
    public static function targets($start) {
        if(!self::valid_start($start))return array();
        $clients=array(2,4,6,8,10,12);
        $mrr=array(100000,250000,450000,650000,850000,1000000); // integer CAD cents
        $base=self::date($start);$rows=array();
        foreach($clients as $i=>$target){
            $month=$base->modify('+'.$i.' months');
            $rows[]=array('number'=>$i+1,'month'=>$month->format('Y-m'),'month_end'=>$month->modify('last day of this month')->format('Y-m-d'),'clients'=>$target,'mrr'=>$mrr[$i]);
        }
        return $rows;
    }
    private static function known_count($value) {
        return is_int($value)&&$value>=0;
    }
    public static function actuals($record) {
        $v=is_array($record['values']??null)?$record['values']:array();
        $retained=$v['retained']??null;$wins=$v['wins']??null;$opening=$v['opening_customers']??null;$mrr=$v['mrr']??null;
        $clients=self::known_count($retained)&&self::known_count($wins)&&(!self::known_count($opening)||$retained<=$opening)?$retained+$wins:null;
        return array('clients'=>$clients,'mrr'=>self::known_count($mrr)?$mrr:null);
    }
    public static function status($month,$actual,$target,$current,$saved_at=null) {
        if($actual===null)return 'Unknown';
        if($month>$current)return 'Future snapshot; not month-end';
        if($month===$current)return 'Current month; preliminary';
        $close=self::date($month)->modify('+1 month')->format('Y-m-d');
        if(!is_string($saved_at)||!preg_match('/^\d{4}-\d{2}-\d{2}/',$saved_at)||substr($saved_at,0,10)<$close)return 'Snapshot not confirmed after month close';
        return $actual >= $target?'Met target':'Below target';
    }
    public static function weeks($start) {
        if(!self::valid_start($start))return array();
        // One concrete owner-reviewed action weekly. No task automatically sends or publishes.
        $tasks=array(
            array('Define ideal customer, service offer and pricing; verify the public landing page.','services'),
            array('Audit the website and enquiry path; prepare a credible sample and free-audit offer.','website'),
            array('Build the first qualified local prospect list and organize follow-up stages.','leads'),
            array('Review first consultations, proposals and payments; prepare month 1 actuals, finalize after month close.','reporting'),
            array('Review missed leads and follow-up schedule; refine outreach message.','sales'),
            array('Prepare two tailored proposals for qualified opportunities; review scope and price.','proposals'),
            array('Onboard paying customers with written scope, access and delivery ownership.','customers'),
            array('Review recurring agreement and billing evidence; prepare month 2 actuals, finalize after month close.','subscriptions'),
            array('Build a repeatable campaign plan with deliverables and customer approval steps.','campaigns'),
            array('Review artwork quality, revisions and customer approvals before publication.','content'),
            array('Review project deadlines, workload and unresolved delivery issues.','projects'),
            array('Review retained customers and collected revenue; prepare month 3 actuals, finalize after month close.','reporting'),
            array('Review CRM pipeline and determine the most productive lead sources.','kanban'),
            array('Review consultation conversion and next steps for each opportunity.','booking'),
            array('Prepare a repeatable referral approach and review genuine referral opportunities.','partners'),
            array('Deliver current monthly customer service reports and review retention risks.','customer_reports'),
            array('Review month 4 progress and prepare final actuals after month close; adjust the next prospecting plan.','reporting'),
            array('Review customer onboarding checklist and outstanding access or approval items.','customers'),
            array('Review recurring package profitability and renewals using recorded evidence.','subscriptions'),
            array('Prepare the next content delivery calendar and capacity plan.','content'),
            array('Review month 5 progress, pipeline gaps and recurring revenue; finalize after month close.','reporting'),
            array('Review ongoing service execution and document handover responsibilities.','projects'),
            array('Review team capacity and identify when a new account manager is justified.','team'),
            array('Review reporting, customer satisfaction and renewal follow-ups.','customer_reports'),
            array('Prepare the next six-month pipeline and growth priorities using actual results.','leads'),
            array('Review six-month clients, MRR and checklist evidence; finalize month 6 actuals after month close.','reporting')
        );
        $base=self::date($start);$weeks=array();
        foreach($tasks as $i=>$task){
            $day=$base->modify('+'.($i*7).' days');
            $weeks[]=array('week'=>$i+1,'start'=>$day->format('Y-m-d'),'end'=>$day->modify('+6 days')->format('Y-m-d'),'task'=>$task[0],'module'=>$task[1]);
        }
        return $weeks;
    }
    private static function links() {
        return array(
            'services'=>array('Service packages','edit.php?post_type=ss_service_package','SparkSprint_Services'),
            'website'=>array('Website audit','tools.php?page=sparksprint-website-performance','SparkSprint_Website_Manager'),
            'leads'=>array('CRM leads','admin.php?page=sparksprint-leads','SparkSprint_Leads'),
            'sales'=>array('Sales follow-up','admin.php?page=sparksprint-sales','SparkSprint_Sales'),
            'proposals'=>array('Proposals','admin.php?page=sparksprint-proposals','SparkSprint\\Proposals\\Plugin'),
            'customers'=>array('Customer accounts','edit.php?post_type=ss_customer_business','SparkSprint_Customers'),
            'subscriptions'=>array('Recurring service register','admin.php?page=sparksprint-subscriptions','SparkSprint\\Subscriptions\\Plugin'),
            'campaigns'=>array('Campaign planning','admin.php?page=sparksprint-campaigns','SparkSprint_Campaigns'),
            'content'=>array('Content approval','admin.php?page=sparksprint-content','SparkSprint_Content'),
            'projects'=>array('Delivery projects','edit.php?post_type=ss_delivery_project','SparkSprint_Delivery_Projects'),
            'kanban'=>array('CRM Kanban','admin.php?page=sparksprint-kanban','SparkSprint_Kanban'),
            'booking'=>array('Consultations','edit.php?post_type=ss_consultation','SparkSprint_Booking'),
            'partners'=>array('Partners / referrals','admin.php?page=sparksprint-partners','SparkSprint\\Partners\\Plugin'),
            'team'=>array('Team','admin.php?page=sparksprint-team','SparkSprint_Team'),
            'customer_reports'=>array('Customer reports','admin.php?page=sparksprint-customer-reports','SparkSprint_Customer_Monthly_Reports'),
            'reporting'=>array('Monthly KPI entry','admin.php?page=sparksprint-reporting#ss-monthly-kpi-entry','SparkSprint_Reporting')
        );
    }
    private static function link($module) {
        $item=self::links()[$module]??null;
        if(!$item)return '';
        if(!class_exists($item[2]))return esc_html($item[0].' (module unavailable)');
        return '<a href="'.esc_url(admin_url($item[1])).'">'.esc_html($item[0]).'</a>';
    }
    public static function week_number($week) {
        if(!is_string($week)||!preg_match('/^(?:[1-9]|1[0-9]|2[0-6])$/D',$week))return 0;
        return (int)$week;
    }
    private static function week_key($start,$week){return self::WEEK_PREFIX.$start.'_'.(int)$week;}
    private static function week_done($start,$week){
        $value=get_option(self::week_key($start,$week),'');
        return is_string($value)&&preg_match('/^\\d{4}-\\d{2}-\\d{2}T\\d{2}:\\d{2}:\\d{2}\\+00:00$/D',$value)?$value:'';
    }
    private static function redirect($saved) {
        $url=SparkSprint_Reporting::portal_return_requested()?SparkSprint_Reporting::founder_url(array('founder_saved'=>$saved),self::ANCHOR):add_query_arg(array('page'=>SparkSprint_Reporting::PAGE,'founder_saved'=>$saved),admin_url('admin.php')).'#'.self::ANCHOR;
        wp_safe_redirect($url);exit;
    }
    public static function save_start(){
        self::admin();
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('POST required.','',array('response'=>405));
        check_admin_referer(self::SAVE_START);
        $start=isset($_POST['start_month'])&&is_string($_POST['start_month'])?wp_unslash($_POST['start_month']):'';
        if(!self::valid_start($start))wp_die('Invalid first reporting month.','',array('response'=>400));
        $old=self::plan();
        if(($old['start']??'')!==$start){
            $plan=array('start'=>$start,'saved_at'=>gmdate('c'));
            update_option(self::PLAN_OPTION,$plan,false);
            if(get_option(self::PLAN_OPTION)!==$plan)wp_die('Could not save plan.','',array('response'=>500));
        }
        self::redirect('plan');
    }
    public static function save_week(){
        self::admin();
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST')wp_die('POST required.','',array('response'=>405));
        $start=isset($_POST['start_month'])&&is_string($_POST['start_month'])?wp_unslash($_POST['start_month']):'';
        $week=self::week_number($_POST['week']??null);
        $completed=$_POST['completed']??null;
        if(!self::valid_start($start)||!$week||!in_array($completed,array('0','1'),true))wp_die('Invalid checklist request.','',array('response'=>400));
        check_admin_referer(self::SAVE_WEEK.'_'.$start.'_'.$week);
        if((self::plan()['start']??'')!==$start)wp_die('Active plan changed; reload before editing the checklist.','',array('response'=>409));
        $key=self::week_key($start,$week);
        if($completed==='1'){
            // Preserve the original timestamp if already complete. Independent week options avoid lost updates.
            if(!self::week_done($start,$week))update_option($key,gmdate('c'),false);
            if(!self::week_done($start,$week))wp_die('Could not save completion.','',array('response'=>500));
        }else{
            delete_option($key);
            if(get_option($key,false)!==false)wp_die('Could not clear completion.','',array('response'=>500));
        }
        self::redirect('week');
    }
    private static function display($value,$money=false){
        return $value===null?'Unknown':($money?'CAD $'.number_format($value/100,2):number_format($value));
    }
    public static function render($portal=false){
        self::admin();
        $plan=self::plan();$start=$plan['start']??self::default_start();$current=gmdate('Y-m');
        echo '<section id="'.self::ANCHOR.'"><h2>Six-month founder tracker</h2><p>Targets are planning goals, not forecasts. Actuals are read only from saved monthly KPI snapshots; no customer profile count or draft order is treated as paying-client evidence. Reporting months and checklist dates use UTC.</p>';
        if(isset($_GET['founder_saved'])&&in_array($_GET['founder_saved'],array('plan','week'),true))echo '<p role="status">Founder tracker saved.</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.self::SAVE_START.'">';
        if($portal)echo '<input type="hidden" name="ss_reporting_surface" value="portal">';
        wp_nonce_field(self::SAVE_START);
        echo '<label>First reporting month <input type="month" name="start_month" required min="1900-01" max="2199-07" value="'.esc_attr($start).'"></label> <button type="submit" class="button button-primary">Save plan start month</button></form>';
        echo '<p>'.($plan?'Changing the start month selects its separate checklist; previous completion records and KPI snapshots remain unchanged.':'Suggested first full reporting month; save to activate checklist completion. You can choose a different month.').'</p>';
        echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>Month-end (UTC)</th><th>Target clients</th><th>Actual clients (derived)</th><th>Client status</th><th>Target MRR</th><th>Actual MRR</th><th>MRR status</th><th>Snapshot evidence</th></tr></thead><tbody>';
        foreach(self::targets($start) as $row){
            $month=$row['month'];$record=SparkSprint_Reporting::month_record($month);$actual=self::actuals($record);
            $url=$portal?SparkSprint_Reporting::founder_url(array('edit_month'=>$month),'ss-monthly-kpi-entry'):add_query_arg(array('page'=>SparkSprint_Reporting::PAGE,'edit_month'=>$month),admin_url('admin.php')).'#ss-monthly-kpi-entry';
            $saved=isset($record['saved_at'])?'Saved '.$record['saved_at'].' UTC':'No saved snapshot';
            echo '<tr><th scope="row">'.esc_html('M'.$row['number'].' · '.$row['month_end']).'</th><td>'.esc_html(self::display($row['clients'])).'</td><td>'.esc_html(self::display($actual['clients'])).'</td><td>'.esc_html(self::status($month,$actual['clients'],$row['clients'],$current,$record['saved_at']??null)).'</td><td>'.esc_html(self::display($row['mrr'],true)).'</td><td>'.esc_html(self::display($actual['mrr'],true)).'</td><td>'.esc_html(self::status($month,$actual['mrr'],$row['mrr'],$current,$record['saved_at']??null)).'</td><td>'.esc_html($saved).' <a href="'.esc_url($url).'">Open month</a></td></tr>';
        }
        echo '</tbody></table></div><p>Actual clients = opening clients retained + new paying customers (derived from the same month; only when both counts are known). This is a proxy assuming new paying customers remain active at month end. Actual MRR is the owner-recorded month-end recurring revenue, in CAD. Blank or missing fields are Unknown; explicit zero is zero. Current/future snapshots or records saved before the month closed are not final month-end evidence.</p>';
        $weeks=self::weeks($start);$completed=0;
        foreach($weeks as $week)if($plan&&self::week_done($start,$week['week']))$completed++;
        echo '<details open><summary><strong>26-week execution checklist: '.(int)$completed.'/26 completed</strong></summary><p>Check a week only after personally reviewing the work. Completion is a manual owner checklist record, not proof of a sale, outreach, billing or publication. Weekly dates follow a 26-week cadence and may not align with calendar month-ends.</p><div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>Week</th><th>Dates (UTC)</th><th>Action</th><th>Existing workspace</th><th>Completion</th></tr></thead><tbody>';
        foreach($weeks as $week){
            $n=$week['week'];$done=$plan?self::week_done($start,$n):'';
            echo '<tr><th scope="row">'.(int)$n.'</th><td>'.esc_html($week['start'].' to '.$week['end']).'</td><td>'.esc_html($week['task']).'</td><td>'.self::link($week['module']).'</td><td>';
            if(!$plan){echo 'Save plan first';}
            else {
                echo $done?'<strong>Completed</strong><br>'.esc_html($done):'Not completed';
                echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="'.self::SAVE_WEEK.'"><input type="hidden" name="start_month" value="'.esc_attr($start).'"><input type="hidden" name="week" value="'.(int)$n.'">';
                if($portal)echo '<input type="hidden" name="ss_reporting_surface" value="portal">';
                wp_nonce_field(self::SAVE_WEEK.'_'.$start.'_'.$n);
                echo '<button type="submit" class="button button-small" name="completed" value="'.($done?'0':'1').'" aria-label="'.esc_attr(($done?'Reopen':'Complete').' week '.$n).'">'.($done?'Reopen':'Mark complete').'</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div></details></section>';
    }
}
