<?php
/**
 * Plugin Name: SparkSprint CRM Kanban
 * Description: Private, administrator-only visual stage board over SparkSprint Leads. No duplicate lead records or external contact.
 * Version: 0.2.0
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Spark Sprint Media Inc.
 * Text Domain: sparksprint-kanban
 */
defined('ABSPATH') || exit;

final class SparkSprint_Kanban {
    const VERSION = '0.2.0';
    const PAGE = 'sparksprint-kanban';
    const ACTION = 'ss_kanban_move';
    const CAP = 'manage_options';
    const PER_STAGE = 20;

    public static function boot() {
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('admin_enqueue_scripts', array(__CLASS__, 'assets'));
        add_action('admin_post_' . self::ACTION, array(__CLASS__, 'handle'));
    }

    // Leads owns both the database schema and the stage names. No independent storage.
    public static function available() {
        return class_exists('SparkSprint_Leads') &&
            is_callable(array('SparkSprint_Leads', 'table')) &&
            is_callable(array('SparkSprint_Leads', 'statuses')) &&
            defined('SparkSprint_Leads::CAP');
    }

    public static function permitted() {
        return is_user_logged_in() && current_user_can(self::CAP) &&
            self::available() && current_user_can(SparkSprint_Leads::CAP);
    }

    public static function ready() {
        if (!self::permitted()) return false;
        global $wpdb;
        $table = SparkSprint_Leads::table();
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
    }

    public static function stages() {
        return self::available() ? SparkSprint_Leads::statuses() : array();
    }

    public static function menu() {
        add_menu_page('SparkSprint CRM Kanban', 'CRM Kanban', self::CAP, self::PAGE,
            array(__CLASS__, 'screen'), 'dashicons-screenoptions', 59);
    }

    public static function assets($hook) {
        if ($hook !== 'toplevel_page_' . self::PAGE || !is_user_logged_in() || !current_user_can(self::CAP)) return;
        if (self::demo_requested()) {
            wp_enqueue_style('sparksprint-kanban', plugin_dir_url(__FILE__) . 'assets/kanban.css', array(), self::VERSION);
            wp_enqueue_script('sparksprint-kanban-demo', plugin_dir_url(__FILE__) . 'assets/demo.js', array(), self::VERSION, true);
            return;
        }
        if (!self::permitted()) return;
        wp_enqueue_style('sparksprint-kanban', plugin_dir_url(__FILE__) . 'assets/kanban.css', array(), self::VERSION);
        wp_enqueue_script('sparksprint-kanban', plugin_dir_url(__FILE__) . 'assets/kanban.js', array(), self::VERSION, true);
    }

    private static function field($input, $key) {
        return isset($input[$key]) && is_string($input[$key]) ? wp_unslash($input[$key]) : '';
    }

    public static function parse_id($value) {
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]*\z/D', $value)) return 0;
        $id = filter_var($value, FILTER_VALIDATE_INT, array('options'=>array('min_range'=>1)));
        return $id === false ? 0 : $id;
    }

    // Rechecks the capability at the actual data operation, not just the menu.
    // This is a bookkeeping update only. Do not modify consent, lead notes or contact data.
    public static function move_stage($id, $from, $to) {
        if (!self::permitted()) return 'denied';
        if (!self::ready()) return 'unavailable';
        if (!is_int($id) || $id < 1 || !in_array($from, self::stages(), true) || !in_array($to, self::stages(), true)) return 'invalid';
        global $wpdb;
        $table = SparkSprint_Leads::table();
        $row = $wpdb->get_row($wpdb->prepare("SELECT id, status FROM {$table} WHERE id = %d", $id));
        if (!$row || $wpdb->last_error) return 'invalid';
        if ($row->status !== $from) return 'conflict';
        if ($from === $to) return 'unchanged';
        // Compare-and-swap the status. A stale concurrent stage change is never overwritten.
        $updated = $wpdb->update($table,
            array('status'=>$to, 'updated_at'=>current_time('mysql', true)),
            array('id'=>$id, 'status'=>$from),
            array('%s','%s'), array('%d','%s'));
        if ($updated === false) return 'error';
        return $updated === 1 ? 'moved' : 'conflict';
    }

    public static function handle() {
        if (!self::permitted()) wp_die('Access denied.', '', array('response'=>403));
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('POST required.', '', array('response'=>405));
        $id = self::parse_id(self::field($_POST,'lead_id'));
        if (!$id || !wp_verify_nonce(self::field($_POST,'ss_kanban_nonce'), self::ACTION . '_' . $id)) {
            wp_die('Invalid request or expired security token.', '', array('response'=>403));
        }
        $result = self::move_stage($id, self::field($_POST,'from_status'), self::field($_POST,'to_status'));
        wp_safe_redirect(add_query_arg(array('page'=>self::PAGE, 'ss_kanban_result'=>$result), admin_url('admin.php')), 303);
        exit;
    }

    private static function stage_page($index, $pages) {
        $raw = self::field($_GET, 'ss_k_page_' . $index);
        $page = self::parse_id($raw);
        return min(max(1, $page), max(1, $pages));
    }

    private static function page_url($index, $page) {
        $args = array('page'=>self::PAGE);
        // Preserve only allowlisted, validated board pagination keys.
        foreach (self::stages() as $i=>$stage) {
            $value = self::parse_id(self::field($_GET, 'ss_k_page_' . $i));
            if ($value > 1) $args['ss_k_page_' . $i] = $value;
        }
        $args['ss_k_page_' . $index] = $page;
        return add_query_arg($args, admin_url('admin.php')) . '#ss-kanban-column-' . $index;
    }

    private static function permissions($row) {
        if ((int)$row->opted_out === 1) return 'Do not contact';
        $reply = (int)$row->reply_consent === 1 ? 'Inquiry reply recorded' : 'Inquiry reply unknown';
        $marketing = (int)$row->marketing_consent === 1 ? 'Marketing consent recorded' : 'Marketing consent not recorded';
        return $reply . '; ' . $marketing;
    }

    private static function card($row, $index) {
        $id = (int)$row->id;
        $stage = (string)$row->status;
        echo '<article class="ss-kanban-card" data-ss-lead="' . esc_attr((string)$id) . '" draggable="true">';
        printf('<h3>%s</h3><p class="ss-kanban-reference">Lead #%d</p>', esc_html($row->business), $id);
        if ($row->service !== '') printf('<p class="ss-kanban-service">%s</p>', esc_html($row->service));
        if (!empty($row->followup)) printf('<p>Follow-up: <time datetime="%s">%s</time></p>', esc_attr($row->followup), esc_html($row->followup));
        printf('<p class="ss-kanban-permission%s">%s</p>', (int)$row->opted_out === 1 ? ' is-opted-out' : '', esc_html(self::permissions($row)));
        printf('<form method="post" action="%s" class="ss-kanban-move-form"><input type="hidden" name="action" value="%s"><input type="hidden" name="lead_id" value="%d"><input type="hidden" name="from_status" value="%s">',
            esc_url(admin_url('admin-post.php')), esc_attr(self::ACTION), $id, esc_attr($stage));
        wp_nonce_field(self::ACTION . '_' . $id, 'ss_kanban_nonce');
        printf('<label for="ss-kanban-target-%d">Move lead #%d to</label><select id="ss-kanban-target-%d" name="to_status">', $id, $id, $id);
        foreach (self::stages() as $target) {
            printf('<option value="%s"%s>%s</option>', esc_attr($target), selected($stage,$target,false), esc_html($target));
        }
        echo '</select><button type="submit" class="button button-primary">Move stage</button></form></article>';
    }

    private static function demo_requested() {
        return self::field($_GET, 'ss_demo') === '1';
    }

    private static function demo_screen() {
        // Completely independent from Leads, database, contacts and external integrations.
        $stages=array('New','Qualified','Contacted','Interested','Appointment Booked','Proposal Sent','Negotiation','Won','Lost');
        $samples=array(
            array('demo-1','DEMO · Fictional bakery','Social media content','New'),
            array('demo-2','DEMO · Fictional clinic','Website audit','Qualified'),
            array('demo-3','DEMO · Fictional retailer','Local SEO','Contacted'),
            array('demo-4','DEMO · Fictional real estate office','Website development','Interested'),
            array('demo-5','DEMO · Fictional restaurant','Graphic design','Appointment Booked'),
            array('demo-6','DEMO · Fictional accounting office','Marketing package','Proposal Sent'),
            array('demo-7','DEMO · Fictional home services company','SEO package','Negotiation'),
            array('demo-8','DEMO · Fictional furniture shop','Website package','Won'),
            array('demo-9','DEMO · Fictional fitness studio','Social media package','Lost'),
        );
        echo '<div class="wrap ss-kanban"><h1>CRM Kanban — practice board</h1><p class="ss-kanban-message"><strong>DEMO ONLY:</strong> All sample businesses are fictional. Moves stay on this screen, are discarded on reload, and never create leads, alter reports or contact anyone.</p>';
        printf('<p><a class="button" href="%s">Return to real CRM board</a> <button class="button" id="ss-demo-reset" type="button">Reset practice board</button></p>',esc_url(add_query_arg('page',self::PAGE,admin_url('admin.php'))));
        echo '<details open><summary>How to work a lead</summary><ol><li>New: review the inquiry and check for duplicates.</li><li>Qualified: confirm fit, budget and contact permission.</li><li>Contacted: log an authorized outreach attempt.</li><li>Interested: note needs and agree on next steps.</li><li>Appointment Booked: record an agreed consultation.</li><li>Proposal Sent: record a delivered quotation.</li><li>Negotiation: document requested changes.</li><li>Won: record an actual accepted agreement; Lost: record why it closed.</li></ol><p>In this practice board, pick a target stage and press Move stage. In the real CRM, record actual outcomes in Leads; a stage change is never consent to contact.</p></details>';
        echo '<noscript><p>Enable JavaScript to practice moving cards. No live records are affected.</p></noscript><p id="ss-demo-status" aria-live="polite" role="status"></p><div id="ss-demo-board" class="ss-kanban-board" aria-label="Fictional practice stages">';
        foreach ($stages as $i=>$stage) {
            printf('<section class="ss-kanban-column" data-demo-stage="%s"><h2>%s <span data-demo-count>1</span></h2><div data-demo-cards>',esc_attr($stage),esc_html($stage));
            foreach ($samples as $sample) {
                if ($sample[3] !== $stage) continue;
                printf('<article class="ss-kanban-card ss-demo-card" data-demo-id="%s" data-demo-initial="%s"><h3>%s</h3><p>%s</p><p class="ss-kanban-reference">Practice only · No contact details</p><div class="ss-kanban-move-form"><label for="%s-target">Move practice card to</label><select id="%s-target" data-demo-target disabled>',esc_attr($sample[0]),esc_attr($stage),esc_html($sample[1]),esc_html($sample[2]),esc_attr($sample[0]),esc_attr($sample[0]));
                foreach ($stages as $target) printf('<option value="%s"%s>%s</option>',esc_attr($target),selected($stage,$target,false),esc_html($target));
                echo '</select><button class="button button-primary" type="button" data-demo-move disabled>Move stage</button></div></article>';
            }
            echo '</div></section>';
        }
        echo '</div></div>';
    }

    public static function screen() {
        if (!is_user_logged_in() || !current_user_can(self::CAP)) wp_die('Access denied.', '', array('response'=>403));
        if (self::demo_requested()) { self::demo_screen(); return; }
        echo '<div class="wrap ss-kanban"><h1>SparkSprint CRM Kanban</h1>';
        printf('<p><a class="button" href="%s">Open fictional practice board (demo)</a></p>',esc_url(add_query_arg(array('page'=>self::PAGE,'ss_demo'=>'1'),admin_url('admin.php'))));
        if (!self::ready()) {
            echo '<p>Activate and verify SparkSprint Leads storage first. This module does not create its own lead register.</p></div>';
            return;
        }
        $messages=array(
            'moved'=>'Lead stage moved.', 'unchanged'=>'No stage change needed.',
            'conflict'=>'Lead stage changed elsewhere. Reload the board before moving it.',
            'invalid'=>'Invalid lead or stage. No change made.', 'error'=>'Stage could not be saved.',
            'denied'=>'You do not have access.', 'unavailable'=>'Lead storage is unavailable.',
        );
        $result=self::field($_GET,'ss_kanban_result');
        if (isset($messages[$result])) printf('<p role="status" class="ss-kanban-message">%s</p>',esc_html($messages[$result]));
        echo '<p>One private board over the existing Leads register. Stage moves record internal progress only and do not grant contact permission, send messages, make calls, book meetings or charge anyone.</p>';
        printf('<p><a class="button" href="%s">Open detailed Leads register</a></p>', esc_url(add_query_arg('page',SparkSprint_Leads::PAGE,admin_url('admin.php'))));
        echo '<p id="ss-kanban-help">Use the stage selector and Move stage button. With a pointer, drag a card onto a column to select its new stage, then confirm with that card’s Move stage button. A drop alone does not save.</p><p id="ss-kanban-live" role="status" aria-live="polite"></p>';
        global $wpdb;
        $table=SparkSprint_Leads::table();
        $counts=$wpdb->get_results("SELECT status, COUNT(*) AS total FROM {$table} GROUP BY status");
        if ($wpdb->last_error || !is_array($counts)) {
            echo '<p>Could not load lead counts. No changes made.</p></div>';
            return;
        }
        $by_status=array();
        $unknown=0;
        foreach ($counts as $count) {
            if (in_array($count->status,self::stages(),true)) $by_status[$count->status]=(int)$count->total;
            else $unknown+=(int)$count->total;
        }
        if ($unknown) printf('<p>Review %d record(s) with unexpected stage values in the detailed Leads register.</p>', $unknown);
        echo '<div class="ss-kanban-board" aria-label="Lead stage columns" aria-describedby="ss-kanban-help">';
        foreach (self::stages() as $index=>$stage) {
            $count=$by_status[$stage] ?? 0;
            $pages=max(1,(int)ceil($count/self::PER_STAGE));
            $page=self::stage_page($index,$pages);
            $rows=$wpdb->get_results($wpdb->prepare(
                "SELECT id, business, service, status, followup, opted_out, reply_consent, marketing_consent FROM {$table} WHERE status = %s ORDER BY id DESC LIMIT %d OFFSET %d",
                $stage,self::PER_STAGE,($page-1)*self::PER_STAGE));
            printf('<section id="ss-kanban-column-%d" class="ss-kanban-column" data-ss-stage="%s" aria-labelledby="ss-kanban-heading-%d"><h2 id="ss-kanban-heading-%d">%s <span>%d</span></h2>',
                $index,esc_attr($stage),$index,$index,esc_html($stage),$count);
            if ($wpdb->last_error || !is_array($rows)) echo '<p>Could not load this column.</p>';
            elseif (!$rows) echo '<p class="ss-kanban-empty">No leads in this stage.</p>';
            else foreach ($rows as $row) self::card($row,$index);
            if ($pages > 1) {
                printf('<nav aria-label="%s pagination"><span>Page %d of %d</span>',esc_attr($stage),$page,$pages);
                if ($page > 1) printf('<a class="button" rel="prev" href="%s">Previous</a>',esc_url(self::page_url($index,$page-1)));
                if ($page < $pages) printf('<a class="button" rel="next" href="%s">Next</a>',esc_url(self::page_url($index,$page+1)));
                echo '</nav>';
            }
            echo '</section>';
        }
        echo '</div></div>';
    }
}
SparkSprint_Kanban::boot();
