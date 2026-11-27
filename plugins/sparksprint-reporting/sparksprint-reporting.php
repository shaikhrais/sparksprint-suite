<?php
/**
 * Plugin Name: SparkSprint Reporting
 * Description: Private business KPI snapshots and calculations.
 * Version: 0.1.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 */
defined('ABSPATH') || exit;
final class SparkSprint_Reporting {
    const CAP = 'manage_options';
    const OPTION = 'sparksprint_kpi_snapshot_v1';
    const PAGE = 'sparksprint-reporting';
    public static function boot() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_post_sparksprint_save_kpis', array(__CLASS__, 'save'));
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
            $value = isset($record[$key]) && is_scalar($record[$key]) ? trim((string)$record[$key]) : '';
            $money = in_array($key, array('mrr','receipts','expenses','commissions','acquisition'), true);
            if ($value === '') { $out[$key] = null; continue; }
            if (!preg_match($money ? '/^\d{1,8}(?:\.\d{1,2})?$/' : '/^\d{1,8}$/D', $value)) { return false; }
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
    public static function save() {
        if (!current_user_can(self::CAP)) wp_die('Access denied.', '', array('response'=>403));
        check_admin_referer('sparksprint_save_kpis');
        $input = isset($_POST['kpi']) && is_array($_POST['kpi']) ? wp_unslash($_POST['kpi']) : array();
        $period = sanitize_text_field(isset($_POST['period']) && is_string($_POST['period']) ? wp_unslash($_POST['period']) : '');
        $source = sanitize_text_field(isset($_POST['source']) && is_string($_POST['source']) ? wp_unslash($_POST['source']) : '');
        $numbers = self::numbers($input);
        if (!$numbers || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $period) || $source === '') wp_die('Enter a valid reporting month, source and nonnegative numbers.', '', array('response'=>400));
        $row = array('period'=>$period,'source'=>$source,'values'=>$numbers,'saved_at'=>current_time('mysql',true));
        update_option(self::OPTION,$row,false);
        wp_safe_redirect(admin_url('admin.php?page='.self::PAGE.'&saved=1')); exit;
    }
    public static function screen() {
        if (!current_user_can(self::CAP)) wp_die('Access denied.');
        $record = get_option(self::OPTION, array());
        $value = array_merge(array_fill_keys(array_keys(self::fields()),null), isset($record['values']) && is_array($record['values']) ? $record['values'] : array());
        echo '<div class="wrap"><h1>SparkSprint business reporting</h1><p>Record verified period totals. Blank means unknown, not zero. No external data is fetched. Use source references, not personal customer information.</p>';
        if (isset($record['saved_at'])) printf('<p>Last recorded: %s UTC.</p>',esc_html($record['saved_at']));
        if (isset($_GET['saved'])) echo '<p role="status">Snapshot saved.</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="sparksprint_save_kpis">';
        wp_nonce_field('sparksprint_save_kpis');
        printf('<p><label>Month (YYYY-MM) <input name="period" type="month" required value="%s"></label></p>',esc_attr($record['period']??''));
        printf('<p><label>Source reference <input name="source" class="regular-text" required value="%s"></label></p>',esc_attr($record['source']??''));
        echo '<table class="form-table"><tbody>';
        foreach (self::fields() as $k=>$label) {
            $money=in_array($k,array('mrr','receipts','expenses','commissions','acquisition'),true);
            $shown=$value[$k]===null?'':($money?number_format($value[$k]/100,2,'.',''):$value[$k]);
            printf('<tr><th><label for="ss-%1$s">%2$s</label></th><td><input id="ss-%1$s" type="number" min="0" step="%3$s" name="kpi[%1$s]" value="%4$s"></td></tr>',esc_attr($k),esc_html($label),$money?'0.01':'1',esc_attr((string)$shown));
        }
        echo '</tbody></table>'; submit_button('Save snapshot'); echo '</form><h2>Calculated metrics</h2><ul>';
        foreach (self::metrics($value) as $name=>$metric) {
            $formatted=$metric===null?'Not available':(strpos($name,'(CAD)')!==false?'$'.number_format($metric/100,2):number_format($metric*100,1).'%');
            printf('<li>%s: <strong>%s</strong></li>',esc_html($name),esc_html($formatted));
        }
        echo '</ul><p>Planning targets: 5 paying customers in 30 days, $10,000 monthly recurring revenue in 90 days. Ratios use same-period totals, not cohort conversion. Cash contribution is not accrual net profit.</p></div>';
    }
}
SparkSprint_Reporting::boot();
