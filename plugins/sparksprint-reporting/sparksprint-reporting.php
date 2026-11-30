<?php
/**
 * Plugin Name: SparkSprint Reporting
 * Description: Private business KPI snapshots and calculations.
 * Version: 0.3.2
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 */
defined('ABSPATH') || exit;
final class SparkSprint_Reporting {
    const CAP = 'manage_options';
    const OPTION = 'sparksprint_kpi_snapshot_v1';
    const PAGE = 'sparksprint-reporting';
    const MONTH_PREFIX = 'sparksprint_kpi_month_v2_';
    public static function boot() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_sparksprint_save_kpis', array(__CLASS__, 'save'));
        add_action('admin_post_sparksprint_export_kpis', array(__CLASS__, 'export'));
    }
    public static function menu() {
        add_menu_page('SparkSprint Reporting', 'SS Reporting', self::CAP, self::PAGE, array(__CLASS__, 'screen'), 'dashicons-chart-bar');
    }
    public static function fields() {
        return array(
            'leads'=>'New unique leads','calls'=>'Completed calls','qualified'=>'Qualified leads','appointments'=>'Appointments booked','proposals'=>'Proposals sent','wins'=>'New paying customers',
            'mrr'=>'Active month-end recurring revenue (CAD)','opening_customers'=>'Opening active customers','retained'=>'Opening customers retained',
            'receipts'=>'Collected revenue for period (CAD, before tax)','expenses'=>'Operating expenses (CAD, excluding commissions and acquisition below)',
            'commissions'=>'Sales commissions (CAD)','acquisition'=>'Acquisition spend (CAD, not included in expenses/commissions)',
        );
    }
    public static function numbers($record) {
        $out = array();
        foreach (self::fields() as $key => $label) {
            if (isset($record[$key]) && !is_scalar($record[$key])) return false;
            $value = isset($record[$key]) ? trim((string)$record[$key]) : '';
            $money = in_array($key, array('mrr','receipts','expenses','commissions','acquisition'), true);
            if ($value === '') { $out[$key] = null; continue; }
            if (!preg_match($money ? '/^\d{1,8}(?:\.\d{1,2})?$/D' : '/^\d{1,8}$/D', $value)) { return false; }
            $out[$key] = $money ? (int)round((float)$value * 100) : (int)$value;
        }
        if ($out['retained'] !== null && $out['opening_customers'] !== null && $out['retained'] > $out['opening_customers']) return false;
        return $out;
    }
    public static function metrics($v) {
        $ratio = static function($a,$b) use($v) { return $v[$a] !== null && $v[$b] !== null && $v[$b] > 0 ? $v[$a]/$v[$b] : null; };
        $profit = null;
        if (isset($v['receipts'],$v['expenses'],$v['commissions'],$v['acquisition'])) $profit = $v['receipts']-$v['expenses']-$v['commissions']-$v['acquisition'];
        return array('Lead-to-customer ratio (same reporting period)' => $ratio('wins','leads'),'Retention ratio'=>$ratio('retained','opening_customers'),'Acquisition spend per new paying customer (CAD)'=>$ratio('acquisition','wins'),'Net cash contribution before tax (CAD)'=>$profit);
    }
    private static function require_admin() {
        if (!current_user_can(self::CAP)) wp_die('Access denied.', '', array('response'=>403));
    }

    public static function valid_month($period) {
        return is_string($period) && preg_match('/^(?:19|20|21)\d{2}-(0[1-9]|1[0-2])$/D', $period) === 1;
    }

    private static function request_month($input, $key) {
        $value = isset($input[$key]) && is_string($input[$key]) ? wp_unslash($input[$key]) : '';
        if ((isset($input[$key]) && !is_string($input[$key])) || ($value !== '' && !self::valid_month($value))) {
            wp_die('Invalid reporting month.', '', array('response'=>400));
        }
        return $value;
    }

    private static function month_range($input) {
        $from = self::request_month($input, 'from');
        $to = self::request_month($input, 'to');
        if ($from !== '' && $to !== '' && $from > $to) wp_die('Start month must precede end month.', '', array('response'=>400));
        return array($from, $to);
    }

    private static function valid_row($row) {
        return is_array($row) && self::valid_month($row['period'] ?? null) && isset($row['values']) && is_array($row['values']);
    }

    private static function store_month($row) {
        if (!self::valid_row($row)) return false;
        $key = self::MONTH_PREFIX . $row['period'];
        update_option($key, $row, false);
        return get_option($key) === $row;
    }

    public static function records($from = '', $to = '') {
        self::require_admin();
        if (($from !== '' && !self::valid_month($from)) || ($to !== '' && !self::valid_month($to)) || ($from !== '' && $to !== '' && $from > $to)) {
            wp_die('Invalid reporting range.', '', array('response'=>400));
        }
        global $wpdb;
        $lower = self::MONTH_PREFIX . ($from === '' ? '1900-01' : $from);
        $upper = self::MONTH_PREFIX . ($to === '' ? '2199-12' : $to);
        $names = $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name >= %s AND option_name <= %s ORDER BY option_name DESC", $wpdb->esc_like(self::MONTH_PREFIX).'%', $lower, $upper));
        if ($wpdb->last_error) wp_die('Report history storage unavailable.', '', array('response'=>500));
        $rows = array();
        foreach ($names as $name) {
            $month = substr($name, strlen(self::MONTH_PREFIX));
            if (!self::valid_month($month)) continue;
            $row = get_option($name);
            if (self::valid_row($row) && $row['period'] === $month) $rows[$month] = $row;
        }
        $legacy = get_option(self::OPTION, array());
        if (self::valid_row($legacy)) {
            $month = $legacy['period'];
            if (!isset($rows[$month]) && ($from === '' || $month >= $from) && ($to === '' || $month <= $to)) $rows[$month] = $legacy;
        }
        krsort($rows, SORT_STRING);
        return $rows;
    }

    public static function month_record($month) {
        self::require_admin();
        if (!self::valid_month($month)) return array();
        $row = get_option(self::MONTH_PREFIX.$month, array());
        if (self::valid_row($row) && $row['period'] === $month) return $row;
        $legacy = get_option(self::OPTION, array());
        return self::valid_row($legacy) && $legacy['period'] === $month ? $legacy : array();
    }

    private static function value_map($record) {
        return array_intersect_key(array_merge(array_fill_keys(array_keys(self::fields()), null), $record['values'] ?? array()), self::fields());
    }

    private static function is_money($key) {
        return in_array($key, array('mrr','receipts','expenses','commissions','acquisition'), true);
    }

    private static function format_value($key, $value, $unknown = 'Not available') {
        if ($value === null) return $unknown;
        return self::is_money($key) ? number_format($value/100, 2, '.', '') : (string)$value;
    }

    public static function csv_rows($records) {
        self::require_admin();
        $rows = array(array_merge(array('Month','Source reference','Saved UTC'), array_values(self::fields()), array_keys(self::metrics(self::value_map(array())))));
        foreach ($records as $record) {
            if (!self::valid_row($record)) continue;
            $source = (string)($record['source'] ?? '');
            // Spreadsheet cells from user input must remain literal text.
            if (preg_match('/^[\s\x{FEFF}]*[=+@-]/u', $source) || preg_match('/^[\t\r\n]/', $source)) $source = "'".$source;
            $values = self::value_map($record);
            $line = array($record['period'], $source, (string)($record['saved_at'] ?? ''));
            foreach ($values as $key=>$value) $line[] = self::format_value($key, $value, '');
            foreach (self::metrics($values) as $key=>$value) {
                $line[] = $value === null ? '' : (strpos($key, '(CAD)') !== false ? number_format($value/100, 2, '.', '') : number_format($value*100, 2, '.', '').'%');
            }
            $rows[] = $line;
        }
        return $rows;
    }

    public static function write_csv($stream, $records) {
        self::require_admin();
        if (!is_resource($stream)) return false;
        foreach (self::csv_rows($records) as $row) {
            if (fputcsv($stream, $row, ',', '"', '') === false) return false;
        }
        return true;
    }

    public static function export() {
        self::require_admin();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('POST required.', '', array('response'=>405));
        check_admin_referer('sparksprint_export_kpis');
        list($from, $to) = self::month_range($_POST);
        nocache_headers();
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="sparksprint-kpi-report.csv"');
        $stream = fopen('php://output', 'w');
        self::write_csv($stream, self::records($from,$to));
        if (is_resource($stream)) fclose($stream);
        exit;
    }

    private static function count_table($table, $column, $start, $end) {
        global $wpdb;
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) return null;
        // Table and column are fixed adapter constants, not request values.
        $value = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE {$column} >= %s AND {$column} < %s", $start, $end));
        return $value === null ? null : (int)$value;
    }

    private static function count_posts($type, $key, $value) {
        if (!post_type_exists($type)) return null;
        $query = new WP_Query(array('post_type'=>$type, 'post_status'=>array('publish','private'), 'posts_per_page'=>1, 'fields'=>'ids', 'no_found_rows'=>false, 'meta_key'=>$key, 'meta_value'=>$value));
        return (int)$query->found_posts;
    }

    public static function module_metrics($month) {
        self::require_admin();
        if (!self::valid_month($month)) return array();
        $start = $month.'-01 00:00:00';
        $end = (new DateTimeImmutable($start, new DateTimeZone('UTC')))->modify('+1 month')->format('Y-m-d H:i:s');
        return array(
            'New unique CRM records (selected UTC month)' => class_exists('SparkSprint_Leads') ? self::count_table(SparkSprint_Leads::table(),'created_at',$start,$end) : null,
            'Logged sales calls (selected UTC month; all outcomes)' => class_exists('SparkSprint_Sales') ? self::count_table(SparkSprint_Sales::logs(),'occurred_at',$start,$end) : null,
            'Current active customer profiles (not paying customer proof)' => self::count_posts('ss_customer_business','_ss_customer_service_status','active'),
            'Current scheduled consultations' => self::count_posts('ss_consultation','_ss_book_status','scheduled'),
            'Current active delivery projects' => self::count_posts('ss_delivery_project','_ss_delivery_status','active'),
            'Current completed delivery tasks' => self::count_posts('ss_delivery_task','_ss_delivery_status','completed'),
        );
    }

    public static function save() {
        self::require_admin();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('POST required.', '', array('response'=>405));
        check_admin_referer('sparksprint_save_kpis');
        if (!isset($_POST['kpi']) || !is_array($_POST['kpi'])) wp_die('Missing reporting values.', '', array('response'=>400));
        $input = wp_unslash($_POST['kpi']);
        $period = sanitize_text_field(isset($_POST['period']) && is_string($_POST['period']) ? wp_unslash($_POST['period']) : '');
        $source = sanitize_text_field(isset($_POST['source']) && is_string($_POST['source']) ? wp_unslash($_POST['source']) : '');
        $numbers = self::numbers($input);
        if (!$numbers || !self::valid_month($period) || $source === '' || strlen($source) > 240) wp_die('Enter a valid reporting month, source and nonnegative numbers.', '', array('response'=>400));
        $row = array('period'=>$period,'source'=>$source,'values'=>$numbers,'saved_at'=>current_time('mysql',true));
        // Preserve the v1 latest record before replacing it, including on upgrades.
        $legacy = get_option(self::OPTION, array());
        if (self::valid_row($legacy) && get_option(self::MONTH_PREFIX.$legacy['period'], false) === false && !self::store_month($legacy)) {
            wp_die('Cannot preserve the existing report; no replacement saved.', '', array('response'=>500));
        }
        if (!self::store_month($row)) wp_die('Could not save monthly snapshot.', '', array('response'=>500));
        update_option(self::OPTION,$row,false); // legacy compatibility; history is canonical
        $destination=self::portal_return_requested() ? self::founder_url(array('saved'=>'1','edit_month'=>$period),'ss-monthly-kpi-entry') : add_query_arg(array('page'=>self::PAGE,'saved'=>1,'edit_month'=>$period),admin_url('admin.php'));
        wp_safe_redirect($destination); exit;
    }
    // A fixed, same-origin owner portal return route; never accept request URLs.
    public static function founder_url($args=array(),$anchor='ss-founder-workspace') {
        $base=class_exists('SparkSprint_Portal') ? SparkSprint_Portal::admin_entrance() : home_url('/');
        $params=array_merge(array('ss_portal'=>'admin','ss_workspace'=>'founder'),$args);
        return add_query_arg($params,$base).'#'.$anchor;
    }
    public static function portal_return_requested() {
        return class_exists('SparkSprint_Portal') && isset($_POST['ss_reporting_surface']) && is_string($_POST['ss_reporting_surface']) && $_POST['ss_reporting_surface']==='portal';
    }
    public static function render_founder_workspace() {
        self::require_admin();
        // Render only for an authenticated owner on the canonical portal. No shortcode or public route.
        if (!class_exists('SparkSprint_Portal') || !is_user_logged_in() || !SparkSprint_Portal::is_portal_request() || SparkSprint_Portal::admin_view()!=='admin' || !isset($_GET['ss_workspace']) || $_GET['ss_workspace']!=='founder') return;
        $month=self::request_month($_GET,'edit_month');
        if ($month==='') $month=SparkSprint_Founder_Tracker::selected_start();
        $record=self::month_record($month);$value=self::value_map($record);
        echo '<div class="ss-founder-native" id="ss-founder-workspace"><header><p class="ss-founder-kicker">BUSINESS PLAN · OWNER ONLY</p><h2>Founder performance and monthly close</h2><p>Work against the six-month plan. Actual numbers come from your existing private monthly KPI records; targets are never written as actuals.</p><a href="'.esc_url(SparkSprint_Portal::admin_entrance()).'">Return to owner overview</a> · <a href="'.esc_url(add_query_arg('page',self::PAGE,admin_url('admin.php'))).'">Advanced reporting administration</a></header>';
        SparkSprint_Founder_Tracker::render(true);
        echo '<section class="ss-founder-panel" id="ss-monthly-kpi-entry"><h2>Record actual monthly business performance</h2><p>Choose the reporting month and record only verified totals. Blank is unknown; zero is a confirmed zero.</p>';
        echo '<form method="get" action="'.esc_url(home_url('/')).'" class="ss-founder-month"><input type="hidden" name="ss_portal" value="admin"><input type="hidden" name="ss_workspace" value="founder"><label>Reporting month <input type="month" name="edit_month" value="'.esc_attr($month).'" required></label><button type="submit">Open month</button></form>';
        if (isset($record['saved_at'])) echo '<p>Last saved: '.esc_html($record['saved_at']).' UTC</p>';
        if (isset($_GET['saved']) && $_GET['saved']==='1') echo '<p role="status">Snapshot saved.</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="sparksprint_save_kpis"><input type="hidden" name="ss_reporting_surface" value="portal">';
        wp_nonce_field('sparksprint_save_kpis');
        echo '<div class="ss-founder-fields"><label>Month (YYYY-MM)<input type="month" name="period" value="'.esc_attr($month).'" required readonly></label><label>Source reference<input name="source" maxlength="240" required value="'.esc_attr($record['source']??'').'" placeholder="Reviewed CRM and billing records"></label>';
        foreach(self::fields() as $k=>$label){
            $money=self::is_money($k);$shown=$value[$k]===null?'':self::format_value($k,$value[$k]);
            echo '<label>'.esc_html($label).'<input type="number" min="0" max="'.($money?'99999999.99':'99999999').'" step="'.($money?'0.01':'1').'" name="kpi['.esc_attr($k).']" value="'.esc_attr($shown).'"></label>';
        }
        echo '</div><p><button type="submit">Save snapshot</button></p></form><h3>Calculated metrics</h3><dl class="ss-founder-metrics">';
        foreach(self::metrics($value) as $label=>$metric){
            $shown=$metric===null?'Not available':(strpos($label,'(CAD)')!==false?'CAD $'.number_format($metric/100,2):number_format($metric*100,1).'%');
            echo '<div><dt>'.esc_html($label).'</dt><dd>'.esc_html($shown).'</dd></div>';
        }
        echo '</dl><h3>Existing module evidence</h3><p>Internal counts are read-only, not automatic verified revenue.</p><dl class="ss-founder-metrics">';
        foreach(self::module_metrics($month) as $label=>$count) echo '<div><dt>'.esc_html($label).'</dt><dd>'.esc_html($count===null?'Module unavailable':(string)$count).'</dd></div>';
        echo '</dl><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="sparksprint_export_kpis"><input type="hidden" name="from" value="'.esc_attr($month).'"><input type="hidden" name="to" value="'.esc_attr($month).'">';
        wp_nonce_field('sparksprint_export_kpis');echo '<button type="submit">Export selected month CSV</button></form></section></div>';
    }
    public static function screen() {
        self::require_admin();
        list($from,$to) = self::month_range($_GET);
        $history = self::records($from,$to);
        $month = self::request_month($_GET, 'edit_month');
        if ($month === '') {
            $all = self::records();
            $month = !empty($all) ? array_key_first($all) : gmdate('Y-m');
        }
        $record = self::month_record($month);
        $value = self::value_map($record);
        echo '<div class="wrap"><h1>SparkSprint business reporting</h1><p>Record verified period totals. Blank means unknown, not zero. Monthly records are preserved independently. Re-entering an existing month updates that month, not other months. Use source references, not personal customer information.</p>';
        SparkSprint_Founder_Tracker::render();
        echo '<form method="get" action="'.esc_url(admin_url('admin.php')).'"><input type="hidden" name="page" value="'.esc_attr(self::PAGE).'"><label>Open reporting month <input type="month" name="edit_month" required value="'.esc_attr($month).'"></label> <button class="button">Open month</button></form><h2 id="ss-monthly-kpi-entry">Monthly data entry</h2>';
        if (isset($record['saved_at'])) printf('<p>Last recorded: %s UTC.</p>',esc_html($record['saved_at']));
        if (isset($_GET['saved'])) echo '<p role="status">Snapshot saved.</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="sparksprint_save_kpis">';
        wp_nonce_field('sparksprint_save_kpis');
        printf('<p><label>Month (YYYY-MM) <input name="period" type="month" required readonly value="%s"></label></p>',esc_attr($month));
        printf('<p><label>Source reference <input name="source" class="regular-text" maxlength="240" required value="%s"></label></p>',esc_attr($record['source']??''));
        echo '<table class="form-table"><tbody>';
        foreach (self::fields() as $k=>$label) {
            $money=in_array($k,array('mrr','receipts','expenses','commissions','acquisition'),true);
            $shown=$value[$k]===null?'':($money?number_format($value[$k]/100,2,'.',''):$value[$k]);
            printf('<tr><th><label for="ss-%1$s">%2$s</label></th><td><input id="ss-%1$s" type="number" min="0" max="99999999.99" step="%3$s" name="kpi[%1$s]" value="%4$s"></td></tr>',esc_attr($k),esc_html($label),$money?'0.01':'1',esc_attr((string)$shown));
        }
        echo '</tbody></table>'; submit_button('Save snapshot'); echo '</form><h2>Calculated metrics</h2><ul>';
        foreach (self::metrics($value) as $name=>$metric) {
            $formatted=$metric===null?'Not available':(strpos($name,'(CAD)')!==false?'$'.number_format($metric/100,2):number_format($metric*100,1).'%');
            printf('<li>%s: <strong>%s</strong></li>',esc_html($name),esc_html($formatted));
        }
        echo '</ul><h2>Available module evidence</h2><p>Read-only, internal record counts for the selected month or current state. These are evidence, not automatic verified billing or cohort metrics. No external data is fetched.</p><ul>';
        foreach (self::module_metrics($month) as $label=>$count) printf('<li>%s: <strong>%s</strong></li>', esc_html($label), esc_html($count===null?'Module unavailable':(string)$count));
        echo '</ul><h2>Monthly report history</h2><form method="get" action="'.esc_url(admin_url('admin.php')).'"><input type="hidden" name="page" value="'.esc_attr(self::PAGE).'"><label>From <input name="from" type="month" value="'.esc_attr($from).'"></label> <label>To <input name="to" type="month" value="'.esc_attr($to).'"></label> <button class="button">Filter</button> <a href="'.esc_url(add_query_arg('page',self::PAGE,admin_url('admin.php'))).'">Clear filter</a></form>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="sparksprint_export_kpis"><input type="hidden" name="from" value="'.esc_attr($from).'"><input type="hidden" name="to" value="'.esc_attr($to).'">';
        wp_nonce_field('sparksprint_export_kpis');
        submit_button('Export filtered history (CSV)', 'secondary');
        echo '</form><table class="widefat striped"><thead><tr><th>Month</th><th>Source</th><th>Leads</th><th>New paying customers</th><th>MRR (CAD)</th><th>Saved UTC</th><th>Action</th></tr></thead><tbody>';
        foreach ($history as $row) {
            $v = self::value_map($row);
            $url = add_query_arg(array('page'=>self::PAGE,'edit_month'=>$row['period'],'from'=>$from,'to'=>$to),admin_url('admin.php'));
            printf('<tr><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td>%s</td><td><a href="%s">View / edit</a></td></tr>', esc_html($row['period']),esc_html($row['source']??''),esc_html(self::format_value('leads',$v['leads'])),esc_html(self::format_value('wins',$v['wins'])),esc_html(self::format_value('mrr',$v['mrr'])),esc_html($row['saved_at']??''),esc_url($url));
        }
        if (!$history) echo '<tr><td colspan="7">No recorded snapshots in this range.</td></tr>';
        echo '</tbody></table><p>Founder tracker targets are planning goals for the selected six-month window. Ratios use same-period totals, not cohort conversion. Cash contribution is not accrual net profit.</p></div>';
    }
}
SparkSprint_Reporting::boot();
require_once __DIR__.'/founder-tracker.php';
SparkSprint_Founder_Tracker::boot();

require_once __DIR__.'/customer-monthly-reports.php';
SparkSprint_Customer_Monthly_Reports::boot();
