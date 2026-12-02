<?php
/**
 * Plugin Name: SparkSprint Commerce
 * Description: Private order and invoice ledger; optional owner-confirmed local WooCommerce reconciliation, no payment collection or external calls.
 * Version: 0.2.0
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Spark Sprint Media Inc.
 * License: GPL-2.0-or-later
 * Text Domain: sparksprint-commerce
 */
namespace SparkSprint\Commerce;

if (!defined('ABSPATH')) {
    exit;
}
require_once __DIR__ . '/includes/class-ledger.php';
require_once __DIR__ . '/includes/class-woo-reconciliation.php';

final class Plugin {
    private const TYPE = 'ss_ledger_version';
    private const DATA = '_ss_ledger_data';
    private const REF = '_ss_ledger_reference';
    private const WC_TX = '_ss_ledger_wc_transaction_hash';
    private const CAP = 'manage_options';
    private const PAGE = 'sparksprint-commerce';

    public static function boot(): void {
        add_action('init', [self::class, 'register_type']);
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_post_ss_ledger_save', [self::class, 'save']);
        add_action('admin_post_ss_wc_reconcile', [self::class, 'reconcile_woo']);
    }

    public static function register_type(): void {
        register_post_type(self::TYPE, [
            'label' => 'SparkSprint ledger versions',
            'public' => false,
            'publicly_queryable' => false,
            'show_ui' => false,
            'show_in_rest' => false,
            'show_in_nav_menus' => false,
            'exclude_from_search' => true,
            'has_archive' => false,
            'query_var' => false,
            'rewrite' => false,
            'can_export' => false,
            'supports' => ['title'],
            'map_meta_cap' => false,
            'capabilities' => array_fill_keys([
                'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts',
                'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts',
                'delete_published_posts', 'delete_others_posts', 'edit_private_posts',
                'edit_published_posts', 'create_posts', 'read',
            ], self::CAP),
        ]);
    }

    public static function menu(): void {
        add_menu_page('SparkSprint Commerce', 'Order / Invoice Ledger', self::CAP, self::PAGE,
            [self::class, 'screen'], 'dashicons-clipboard');
    }

    private static function require_admin(): void {
        if (!current_user_can(self::CAP)) {
            wp_die('Access denied.', '', ['response' => 403]);
        }
    }

    private static function id($value): int {
        return is_scalar($value) ? absint($value) : 0;
    }

    private static function record(int $id): ?array {
        $post = get_post($id);
        if (!$post || $post->post_type !== self::TYPE || $post->post_status !== 'private') {
            return null;
        }
        $data = get_post_meta($id, self::DATA, true);
        if (!is_array($data) || empty($data['version'])) {
            return null;
        }
        return ['post' => $post, 'data' => $data, 'root' => (int) ($post->post_parent ?: $post->ID)];
    }

    private static function find_root(string $reference): int {
        $roots = get_posts([
            'post_type' => self::TYPE, 'post_status' => 'private', 'post_parent' => 0,
            'meta_key' => self::REF, 'meta_value' => $reference,
            'numberposts' => 1, 'fields' => 'ids', 'suppress_filters' => true,
        ]);
        return $roots ? (int) $roots[0] : 0;
    }

    private static function latest(int $root): ?array {
        $children = get_posts([
            'post_type' => self::TYPE, 'post_status' => 'private', 'post_parent' => $root,
            'numberposts' => 1, 'orderby' => 'ID', 'order' => 'DESC', 'fields' => 'ids',
            'suppress_filters' => true,
        ]);
        return self::record($children ? (int) $children[0] : $root);
    }

    /** Read-only handoff for the owner. The canonical reference is an existing mapped business ID.
     * This is manually confirmed accounting evidence, never a payment-provider verification. */
    public static function customer_business(string $reference): int {
        if (!current_user_can(self::CAP) || !preg_match('/^CUSTOMER-([1-9][0-9]{0,9})$/D', $reference, $match)
            || !class_exists('SparkSprint_Customers') || !class_exists('SparkSprint_Portal')) return 0;
        $id = (int)$match[1];
        $p = get_post($id);
        if (!$p || $p->post_type !== \SparkSprint_Customers::POST_TYPE || !in_array($p->post_status, ['private','publish'], true)
            || $p->post_password !== '') return 0;
        $user = (int)\SparkSprint_Customers::exact_assigned_user($id);
        $u = $user ? get_user_by('id', $user) : false;
        if (!$u || \SparkSprint_Portal::role($u) !== 'customer'
            || array_map('intval', \SparkSprint_Customers::assigned_ids($user, ['private','publish'], 2)) !== [$id]) return 0;
        return $id;
    }

    /** Only the current, closed, positive fully reconciled order can be handed to delivery.
     * Historical versions, invoices, open/void orders and unmatched business references are excluded. */
    public static function delivery_order(int $root): ?array {
        if (!current_user_can(self::CAP) || $root < 1) return null;
        $first = self::record($root);
        if (!$first || $first['root'] !== $root || (int)$first['post']->post_parent !== 0 || $first['post']->post_password !== '') return null;
        $r = self::latest($root);
        if (!$r || $r['root'] !== $root || $r['post']->post_password !== '') return null;
        if (count(get_post_meta($root, self::DATA, false)) !== 1 || count(get_post_meta($root, self::REF, false)) !== 1
            || count(get_post_meta($r['post']->ID, self::DATA, false)) !== 1
            || count(get_post_meta($r['post']->ID, self::REF, false)) !== 1) return null;
        $d = $r['data'];
        foreach (['reference','customer_ref','description','status','kind'] as $key) if (!isset($d[$key]) || !is_string($d[$key])) return null;
        foreach (['subtotal_cents','tax_bps','total_cents','paid_cents','balance_cents','version'] as $key) if (!isset($d[$key]) || !is_int($d[$key])) return null;
        if (($first['data']['kind'] ?? null) !== 'order' || $d['kind'] !== 'order' || $d['status'] !== 'closed'
            || $d['reference'] !== ($first['data']['reference'] ?? null)
            || $d['customer_ref'] !== ($first['data']['customer_ref'] ?? null)
            || $d['reference'] !== get_post_meta($root, self::REF, true)
            || $d['reference'] !== get_post_meta($r['post']->ID, self::REF, true)
            || $d['paid_cents'] <= 0 || $d['total_cents'] !== $d['paid_cents'] || $d['balance_cents'] !== 0
            || !is_int($d['confirmed_by'] ?? null) || $d['confirmed_by'] < 1
            || !is_string($d['confirmed_at_gmt'] ?? null) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $d['confirmed_at_gmt'])
            || !isset(Ledger::CONFIRMATION_REASONS[$d['confirmation_reason'] ?? ''])) return null;
        try {
            $totals = Ledger::totals($d['subtotal_cents'], $d['tax_bps'], $d['paid_cents'], $d['status']);
        } catch (\InvalidArgumentException $e) { return null; }
        if ($totals['total_cents'] !== $d['total_cents'] || $totals['balance_cents'] !== $d['balance_cents']) return null;
        $business = self::customer_business($d['customer_ref']);
        if (!$business) return null;
        if (self::woo_reference($d['reference']) || isset($d['woo_evidence'])) {
            if ((int)$r['post']->ID!==$root || !is_array($d['woo_evidence']??null)
                || ($d['source']??null)!=='woocommerce_owner_reconciled'
                || $d['reference']!=='WC-ORDER-'.($d['woo_evidence']['order_id']??0)
                || ($d['woo_evidence']['subtotal_cents']??null)!==$d['subtotal_cents']
                || ($d['woo_evidence']['tax_bps']??null)!==$d['tax_bps']
                || !is_string($d['woo_evidence']['transaction']??null)
                || count(get_post_meta($root,self::WC_TX,false))!==1
                || get_post_meta($root,self::WC_TX,true)!==hash('sha256','stripe:'.$d['woo_evidence']['transaction'])
                || !WooReconciliation::still_matches($d['woo_evidence'],$business,$d['total_cents'])) return null;
        }
        return ['root'=>$root,'version_id'=>(int)$r['post']->ID,'business_id'=>$business,
            'reference'=>$d['reference'],'description'=>$d['description'],'paid_cents'=>$d['paid_cents'],
            'total_cents'=>$d['total_cents'],'status'=>$d['status']];
    }

    private static function woo_reference(string $reference): bool {
        return strpos($reference,'WC-ORDER-')===0;
    }

    private static function positive_id($value): int {
        return is_string($value)&&preg_match('/^[1-9][0-9]{0,9}$/D',$value)?(int)$value:0;
    }

    /** Import one already reconciled native order as a private ledger root. Owner must compare
     * exact live Stripe transaction outside this plugin; local Woo state alone is not settlement. */
    public static function reconcile_woo(): void {
        self::require_admin();
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST') wp_die('POST required.','',['response'=>405]);
        check_admin_referer('ss_wc_reconcile');
        $locks=[];$new_id=0;$error='';
        try {
            $order=self::positive_id($_POST['ss_wc_order']??null);
            $business=self::positive_id($_POST['ss_wc_business']??null);
            $digest=self::field('ss_wc_digest');
            $transaction=self::field('ss_wc_transaction');
            $scope=self::bounded(self::field('ss_wc_description',true),1,8000,'Reviewed scope');
            if (!$order||!$business||self::field('ss_wc_confirm')!=='1')
                throw new \InvalidArgumentException('Owner live-provider reconciliation confirmation is required.');
            $source=WooReconciliation::preview($order,$business);
            if (!$source||!hash_equals($source['digest'],$digest)||!hash_equals($source['transaction'],$transaction))
                throw new \InvalidArgumentException('Source order is not eligible or changed. Reopen and independently compare the exact transaction.');
            $reference='WC-ORDER-'.$order;
            $transaction_hash=hash('sha256','stripe:'.$source['transaction']);
            foreach (['ss_ledger_lock_'.hash('sha256',$reference),'ss_wc_transaction_lock_'.$transaction_hash] as $lock) {
                if (!add_option($lock,time(),'',false)) throw new \InvalidArgumentException('An order reconciliation is already in progress.');
                $locks[]=$lock;
            }
            $lookup=['post_type'=>self::TYPE,'post_status'=>array_values(get_post_stati()),'numberposts'=>1,'fields'=>'ids','suppress_filters'=>true];
            if (get_posts($lookup+['meta_key'=>self::REF,'meta_value'=>$reference])
                ||get_posts($lookup+['meta_key'=>self::WC_TX,'meta_value'=>$transaction_hash]))
                throw new \InvalidArgumentException('The source order or provider transaction is already linked to a ledger record.');
            // Re-read under locks. The provider reference, exact amount and mapping must still agree.
            $fresh=WooReconciliation::preview($order,$business);
            if (!$fresh||!hash_equals($source['digest'],$fresh['digest']))
                throw new \InvalidArgumentException('Source changed while reviewing. Reload.');
            $data=['reference'=>$reference,'kind'=>'order','customer_ref'=>'CUSTOMER-'.$business,'description'=>$scope,
                'status'=>'closed','tax_bps'=>$fresh['tax_bps'],'source'=>'woocommerce_owner_reconciled','woo_evidence'=>$fresh,
                'version'=>1,'saved_by'=>get_current_user_id(),'saved_at_gmt'=>current_time('mysql',true),
                'confirmed_by'=>get_current_user_id(),'confirmed_at_gmt'=>current_time('mysql',true),
                'confirmation_reason'=>'reconciled']+Ledger::totals($fresh['subtotal_cents'],$fresh['tax_bps'],$fresh['total_cents'],'closed');
            $new_id=wp_insert_post(wp_slash(['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>$reference,'post_parent'=>0,
                'post_author'=>get_current_user_id(),'meta_input'=>[self::DATA=>$data,self::REF=>$reference,self::WC_TX=>$transaction_hash]]),true);
            if (is_wp_error($new_id)||!$new_id)throw new \RuntimeException('Private reconciliation record was not saved.');
            if (!self::record((int)$new_id)||get_post_meta($new_id,self::WC_TX,true)!==$transaction_hash||!self::delivery_order((int)$new_id)) {
                wp_delete_post((int)$new_id,true);
                throw new \RuntimeException('Private reconciliation could not be verified. No linked record retained.');
            }
        }catch(\InvalidArgumentException|\RuntimeException $e){$error=$e->getMessage();}
        finally{foreach(array_reverse($locks) as $lock)delete_option($lock);}
        if($error!=='')wp_die(esc_html($error),'Order reconciliation not saved',['response'=>400,'back_link'=>true]);
        wp_safe_redirect(self::page(['saved'=>1,'base'=>(int)$new_id]),303);exit;
    }

    private static function render_woo(): void {
        if (!WooReconciliation::available()) {
            echo '<p>WooCommerce unavailable; standalone private ledger remains available.</p>';
            return;
        }
        echo '<details><summary>Reconcile existing WooCommerce Stripe order</summary><p>Local order data is not independent Stripe settlement evidence. Review the successful matching live transaction in the Stripe dashboard yourself (not test mode), including exact reference and CAD amount, before saving.</p>';
        printf('<form method="get" action="%s"><input type="hidden" name="page" value="%s">',esc_url(admin_url('admin.php')),esc_attr(self::PAGE));
        $order=self::positive_id($_GET['ss_wc_order']??null);$business=self::positive_id($_GET['ss_wc_business']??null);
        printf('<label>Native Woo order ID <input type="number" min="1" name="ss_wc_order" value="%s" required></label><label>Mapped business ID <input type="number" min="1" name="ss_wc_business" value="%s" required></label>',
            $order?esc_attr((string)$order):'',$business?esc_attr((string)$business):'');
        echo '<button class="button">Preview local order evidence</button></form>';
        if($order&&$business){
            $p=WooReconciliation::preview($order,$business);
            if(!$p){echo '<p role="status">Order not eligible: verify current mapped customer, paid status, CAD, stored paid date, unreversed amount and Stripe transaction reference.</p></details>';return;}
            printf('<p>Woo order #%d · %s · CAD %s · Stripe reference <code>%s</code> · paid UTC %s.</p>',
                $order,esc_html($p['status']),esc_html(Ledger::decimal($p['total_cents'])),esc_html($p['transaction']),esc_html(gmdate('Y-m-d H:i:s',$p['paid_at'])));
            printf('<form method="post" action="%s"><input type="hidden" name="action" value="ss_wc_reconcile"><input type="hidden" name="ss_wc_order" value="%d"><input type="hidden" name="ss_wc_business" value="%d"><input type="hidden" name="ss_wc_digest" value="%s">',
                esc_url(admin_url('admin-post.php')),$order,$business,esc_attr($p['digest']));
            wp_nonce_field('ss_wc_reconcile');
            echo '<label>Confirm independently reviewed transaction reference <input name="ss_wc_transaction" maxlength="103" required></label><label>Reviewed business scope (not payment or card details)<textarea name="ss_wc_description" rows="3" maxlength="8000" required></textarea></label>';
            echo '<p><label><input type="checkbox" name="ss_wc_confirm" value="1" required> I checked the matching successful live, non-test Stripe transaction for this order and amount, reconciled it against accounting, ruled out refunds and duplicate accounting, and confirm the order matches this business and scope.</label></p>';
            echo '<button class="button button-primary">Save private owner-reconciled ledger record</button></form>';
        }
        echo '</details>';
    }

    private static function field(string $name, bool $long = false): string {
        $value = $_POST[$name] ?? '';
        if (!is_string($value)) {
            throw new \InvalidArgumentException('Invalid form value.');
        }
        return trim($long ? sanitize_textarea_field(wp_unslash($value)) : sanitize_text_field(wp_unslash($value)));
    }

    private static function bounded(string $value, int $min, int $max, string $label): string {
        $length = function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
        if ($length < $min || $length > $max) {
            throw new \InvalidArgumentException($label . ' has an invalid length.');
        }
        return $value;
    }

    private static function page(array $args = []): string {
        return add_query_arg(array_merge(['page' => self::PAGE], $args), admin_url('admin.php'));
    }

    private static function validate(): array {
        $reference = Ledger::reference(self::field('ss_reference'));
        if (self::woo_reference($reference)) throw new \InvalidArgumentException('WC-ORDER references are reserved for owner reconciliation through the native order preview.');
        $kind = self::field('ss_kind');
        if (!isset(Ledger::KINDS[$kind])) {
            throw new \InvalidArgumentException('Choose a valid document type.');
        }
        $customer = Ledger::reference(self::field('ss_customer_ref'));
        $scope = self::bounded(self::field('ss_description', true), 1, 8000, 'Description');
        $status = self::field('ss_status');
        $subtotal = Ledger::cents(self::field('ss_subtotal'));
        $rate = Ledger::cents(self::field('ss_tax'), 10000);
        $paid = Ledger::cents(self::field('ss_paid'), 200000000);
        $reason = self::field('ss_confirmation_reason');
        $confirmed = self::field('ss_confirm_payment') === '1';
        return array_merge([
            'reference' => $reference,
            'kind' => $kind,
            'customer_ref' => $customer,
            'description' => $scope,
            'status' => $status,
            'tax_bps' => $rate,
            'manual_confirmation' => $confirmed,
            'confirmation_reason_input' => $reason,
        ], Ledger::totals($subtotal, $rate, $paid, $status));
    }

    public static function save(): void {
        self::require_admin();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            wp_die('POST required.', '', ['response' => 405]);
        }
        check_admin_referer('ss_ledger_save');
        $base_id = self::id($_POST['ss_base'] ?? 0);
        $lock = '';
        $error_message = '';
        $new_id = 0;
        try {
            $data = self::validate();
            $candidate = 'ss_ledger_lock_' . hash('sha256', $data['reference']);
            if (!add_option($candidate, time(), '', false)) {
                throw new \InvalidArgumentException('A writer holds the ledger reference. Reload before trying again.');
            }
            $lock = $candidate;
            $root = self::find_root($data['reference']);
            $version = 1;
            $previous = null;
            if ($base_id) {
                $base = self::record($base_id);
                if (!$base || !$root || $base['root'] !== $root ||
                    $base['data']['reference'] !== $data['reference'] || $base['data']['kind'] !== $data['kind'] ||
                    $base['data']['customer_ref'] !== $data['customer_ref']) {
                    throw new \InvalidArgumentException('Cannot change the document reference, type or customer reference of an existing record.');
                }
                if (isset($base['data']['woo_evidence'])) throw new \InvalidArgumentException('Imported Woo evidence is retained as an immutable reconciliation record.');
                $previous = self::latest($root);
                if (!$previous || (int) $previous['post']->ID !== $base_id) {
                    throw new \InvalidArgumentException('A newer version exists. Open the latest version.');
                }
                $version = (int) $previous['data']['version'] + 1;
            } elseif ($root) {
                throw new \InvalidArgumentException('The document reference already exists.');
            }
            $previous_paid = $previous ? (int) $previous['data']['paid_cents'] : 0;
            Ledger::check_payment_change($previous_paid, (int) $data['paid_cents'],
                $data['manual_confirmation'], $data['confirmation_reason_input']);
            if ($previous_paid !== $data['paid_cents']) {
                $data['confirmed_at_gmt'] = current_time('mysql', true);
                $data['confirmed_by'] = get_current_user_id();
                $data['confirmation_reason'] = $data['confirmation_reason_input'];
            } else {
                $data['confirmed_at_gmt'] = $previous['data']['confirmed_at_gmt'] ?? '';
                $data['confirmed_by'] = $previous['data']['confirmed_by'] ?? 0;
                $data['confirmation_reason'] = $previous['data']['confirmation_reason'] ?? '';
            }
            unset($data['manual_confirmation'], $data['confirmation_reason_input']);
            $data['version'] = $version;
            $data['saved_by'] = get_current_user_id();
            $data['saved_at_gmt'] = current_time('mysql', true);
            $new_id = wp_insert_post(wp_slash([
                'post_type' => self::TYPE, 'post_status' => 'private',
                'post_title' => $data['reference'],
                'post_parent' => $root, 'post_author' => get_current_user_id(),
                'meta_input' => [self::DATA => $data, self::REF => $data['reference']],
            ]), true);
            if (is_wp_error($new_id) || !$new_id) {
                throw new \RuntimeException('The record was not saved.');
            }
            if (!self::record((int) $new_id) || get_post_meta($new_id, self::REF, true) !== $data['reference']) {
                wp_delete_post($new_id, true);
                throw new \RuntimeException('The record could not be verified.');
            }
        } catch (\InvalidArgumentException | \RuntimeException $error) {
            $error_message = $error->getMessage();
        } finally {
            if ($lock !== '') {
                delete_option($lock);
            }
        }
        if ($error_message !== '') {
            wp_die(esc_html($error_message), 'Ledger not saved', ['response' => 400, 'back_link' => true]);
        }
        wp_safe_redirect(self::page(['saved' => 1, 'base' => (int) $new_id]));
        exit;
    }

    private static function input(string $name, string $label, string $value, int $max = 80, bool $readonly = false): void {
        echo '<p><label for="' . esc_attr($name) . '">' . esc_html($label) . '</label><br><input class="regular-text" id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" type="text" maxlength="' . esc_attr($max) . '" value="' . esc_attr($value) . '"' . ($readonly ? ' readonly' : '') . ' required></p>';
    }

    public static function screen(): void {
        self::require_admin();
        $base_id = self::id($_GET['base'] ?? 0);
        $base = $base_id ? self::record($base_id) : null;
        $latest = $base ? self::latest($base['root']) : null;
        $editable = !$base_id || ($latest && (int) $latest['post']->ID === $base_id
            && !self::woo_reference((string)($base['data']['reference']??'')) && !isset($base['data']['woo_evidence']));
        $defaults = [
            'reference' => '', 'kind' => 'invoice', 'customer_ref' => '', 'description' => '',
            'subtotal_cents' => 0, 'tax_bps' => 0, 'paid_cents' => 0, 'status' => 'draft',
        ];
        $d = $base ? array_merge($defaults, $base['data']) : $defaults;
        echo '<div class="wrap"><h1>SparkSprint Order / Invoice Ledger</h1><p>Private administrative ledger; no payment is collected, refunded, or sent by this plugin. Use only business references and non-sensitive notes. Do not enter card numbers, credentials or bank details.</p>';
        echo '<p>For a customer-linked order, use CUSTOMER-&lt;numeric business record ID&gt; as the immutable customer reference. Only a current closed order with a positive manually reconciled full payment is eligible for the delivery handoff.</p>';
        self::render_woo();
        echo '<p><a href="' . esc_url(self::page()) . '">Create a new record</a></p>';
        if (!empty($_GET['saved']) && $base) {
            echo '<div class="notice notice-success"><p>Private ledger version saved.</p></div>';
        }
        if ($base) {
            echo '<h2>Stored version summary</h2><p>' . esc_html($d['reference'] . ' / version ' . $d['version']) . '</p><p>Subtotal: CAD ' . esc_html(Ledger::decimal((int) $d['subtotal_cents'])) . ' | Tax: CAD ' . esc_html(Ledger::decimal((int) $d['tax_cents'])) . ' | Total: CAD ' . esc_html(Ledger::decimal((int) $d['total_cents'])) . ' | Confirmed amount: CAD ' . esc_html(Ledger::decimal((int) $d['paid_cents'])) . ' | Recorded balance: CAD ' . esc_html(Ledger::decimal((int) $d['balance_cents'])) . '</p>';
            echo '<p>Payment state: ' . esc_html($d['payment_state']) . '</p>';
            if(isset($d['woo_evidence'])&&is_array($d['woo_evidence'])) {
                echo '<p>Imported record: WooCommerce local evidence plus owner live-provider attestation. Source recheck: '.(self::delivery_order($base['root'])?'current valid local evidence':'unavailable or no longer eligible; review external reconciliation').'.</p>';
            }
            echo '<p>Order root ID: ' . esc_html((string)$base['root']) . '; delivery eligibility: ' . (self::delivery_order($base['root']) ? 'current order reconciled' : 'not eligible / unlinked') . '.</p>';
            if (self::delivery_order($base['root'])) echo '<p><a class="button" href="' . esc_url(add_query_arg(['page'=>'ss-project-acceptance','ss_delivery_order'=>$base['root']],admin_url('admin.php'))) . '">Review delivery handoff</a></p>';
            if (!empty($d['confirmed_at_gmt'])) {
                echo '<p>Manual reconciliation timestamp (UTC): ' . esc_html($d['confirmed_at_gmt']) . '; administrator ID: ' . esc_html((string) $d['confirmed_by']) . '</p><p>Last reason: ' . esc_html(Ledger::CONFIRMATION_REASONS[$d['confirmation_reason']] ?? 'Unknown') . '</p>';
            }
        }
        if ($editable) {
            echo '<h2>' . esc_html($base ? 'Create next record version' : 'New record') . '</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            wp_nonce_field('ss_ledger_save');
            echo '<input type="hidden" name="action" value="ss_ledger_save"><input type="hidden" name="ss_base" value="' . esc_attr($base_id) . '">';
            self::input('ss_reference', 'Unique order or invoice reference (immutable)', $d['reference'], 80, (bool) $base);
            echo '<p><label for="ss_kind">Document type (immutable)</label><br>';
            if ($base) {
                echo esc_html(Ledger::KINDS[$d['kind']]) . '<input type="hidden" name="ss_kind" value="' . esc_attr($d['kind']) . '">';
            } else {
                echo '<select id="ss_kind" name="ss_kind">';
                foreach (Ledger::KINDS as $k => $label) {
                    echo '<option value="' . esc_attr($k) . '"' . selected($d['kind'], $k, false) . '>' . esc_html($label) . '</option>';
                }
                echo '</select>';
            }
            echo '</p>';
            self::input('ss_customer_ref', 'Customer reference (business ID only, immutable)', $d['customer_ref'], 80, (bool) $base);
            echo '<p><label for="ss_description">Description</label><br><textarea id="ss_description" name="ss_description" rows="6" cols="75" maxlength="8000" required>' . esc_textarea($d['description']) . '</textarea></p>';
            self::input('ss_subtotal', 'Subtotal (CAD)', Ledger::decimal((int) $d['subtotal_cents']), 12);
            self::input('ss_tax', 'Tax rate (%) – entered manually', Ledger::decimal((int) $d['tax_bps']), 6);
            self::input('ss_paid', 'Total manually confirmed paid amount (CAD)', Ledger::decimal((int) $d['paid_cents']), 12);
            echo '<p><label><input type="checkbox" name="ss_confirm_payment" value="1"> I manually verified this change in recorded payment against the external accounting record.</label></p><p><label for="ss_confirmation_reason">Reconciliation reason (required for any paid amount change)</label><br><select id="ss_confirmation_reason" name="ss_confirmation_reason"><option value="">Select reason</option>';
            foreach (Ledger::CONFIRMATION_REASONS as $reason => $label) {
                echo '<option value="' . esc_attr($reason) . '">' . esc_html($label) . '</option>';
            }
            echo '</select></p>';
            echo '<p><label for="ss_status">Document status</label><br><select id="ss_status" name="ss_status">';
            foreach (Ledger::STATUSES as $k => $label) {
                echo '<option value="' . esc_attr($k) . '"' . selected($d['status'], $k, false) . '>' . esc_html($label) . '</option>';
            }
            echo '</select></p>';
            submit_button($base ? 'Save as next private version' : 'Save private record');
            echo '</form>';
        } elseif ($base && (self::woo_reference((string)($d['reference']??''))||isset($d['woo_evidence']))) {
            echo '<p>Imported Woo reconciliation evidence is immutable. Corrections/refunds are performed and reviewed in the native accounting system; changed or unavailable Woo evidence blocks handoff.</p>';
        } elseif ($latest) {
            echo '<p>Historical version. <a href="' . esc_url(self::page(['base' => $latest['post']->ID])) . '">Open latest version</a>.</p>';
        } else {
            echo '<p>Ledger record not found.</p>';
        }
        $page = max(1, self::id($_GET['paged'] ?? 1));
        $query = new \WP_Query(['post_type' => self::TYPE, 'post_status' => 'private',
            'posts_per_page' => 30, 'paged' => $page, 'orderby' => 'ID', 'order' => 'DESC']);
        echo '<h2>Version history</h2><p>Historical versions are not additional revenue. Orders and their corresponding invoices must not be summed as separate revenue.</p><table class="widefat striped"><thead><tr><th>Reference</th><th>Type</th><th>Customer ref.</th><th>Version</th><th>Status</th><th>Total (CAD)</th><th>Recorded payment state</th><th>Open</th></tr></thead><tbody>';
        foreach ($query->posts as $post) {
            $r = self::record((int) $post->ID);
            if (!$r) {
                continue;
            }
            $v = $r['data'];
            echo '<tr><td>' . esc_html($v['reference']) . '</td><td>' . esc_html(Ledger::KINDS[$v['kind']] ?? 'Unknown') . '</td><td>' . esc_html($v['customer_ref']) . '</td><td>' . esc_html((string) $v['version']) . '</td><td>' . esc_html(Ledger::STATUSES[$v['status']] ?? 'Unknown') . '</td><td>' . esc_html(Ledger::decimal((int) $v['total_cents'])) . '</td><td>' . esc_html($v['payment_state']) . '</td><td><a href="' . esc_url(self::page(['base' => $post->ID])) . '">Open</a></td></tr>';
        }
        if (!$query->have_posts()) {
            echo '<tr><td colspan="8">No records yet.</td></tr>';
        }
        echo '</tbody></table>';
        if ($page > 1) {
            echo '<p><a href="' . esc_url(self::page(['paged' => $page - 1])) . '">Previous page</a></p>';
        }
        if ($page < $query->max_num_pages) {
            echo '<p><a href="' . esc_url(self::page(['paged' => $page + 1])) . '">Next page</a></p>';
        }
        echo '</div>';
    }
}
Plugin::boot();
