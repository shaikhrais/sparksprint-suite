<?php
/** Integration smoke test: run only in the isolated SparkSprint CI WordPress. */
if (PHP_SAPI !== 'cli' || !defined('SPARKSPRINT_SYNTHETIC_CI') || !SPARKSPRINT_SYNTHETIC_CI ||
    !defined('ABSPATH') || wp_get_environment_type() !== 'local') {
    throw new RuntimeException('Refusing non-disposable WordPress execution.');
}
(function () {
    $assert = static function ($condition, $description) {
        if (!$condition) { throw new RuntimeException('FAIL: ' . $description); }
        echo "PASS: $description\n";
    };
    $admin = get_current_user_id();
    $assert(current_user_can('manage_options'), 'Synthetic administrator available');
    $suffix = substr(str_replace('-', '', wp_generate_uuid4()), 0, 12);
    $posts = [];
    $users = [];
    require_once ABSPATH . 'wp-admin/includes/user.php';
    $make_user = static function () use (&$users, $suffix, $assert) {
        $login = 'ss-' . $suffix . '-' . count($users);
        $id = wp_insert_user(['user_login'=>$login,'user_pass'=>wp_generate_password(),'user_email'=>$login.'@example.invalid','role'=>'subscriber']);
        $assert(!is_wp_error($id) && $id, 'Create synthetic subscriber');
        $users[]=(int)$id;
        return (int)$id;
    };

    // Real WordPress nonce validation and admin_post callback. Intercept only terminal
    // redirect/die transport in this CLI process so assertions can inspect storage.
    $invoke = static function ($action, $fields, $valid_nonce=true) {
        $previous = [$_POST, $_REQUEST, $_SERVER['REQUEST_METHOD'] ?? 'GET'];
        $terminal = null;
        $redirect = static function ($location) use (&$terminal) {
            $terminal=['redirect',$location];
            throw new UnexpectedValueException('ss-test-terminal');
        };
        $die_handler = static function () use (&$terminal) {
            return static function ($message, $title='', $args=[]) use (&$terminal) {
                $terminal=['die',is_array($args)?($args['response']??0):$args];
                throw new UnexpectedValueException('ss-test-terminal');
            };
        };
        add_filter('wp_redirect',$redirect,PHP_INT_MAX);
        add_filter('wp_die_handler',$die_handler,PHP_INT_MAX);
        $_SERVER['REQUEST_METHOD']='POST';
        $_POST=wp_slash(array_merge($fields,['action'=>$action,'_wpnonce'=>$valid_nonce?wp_create_nonce($action):'invalid-test-nonce']));
        $_REQUEST=$_POST;
        try {
            do_action('admin_post_'.$action);
        } catch (UnexpectedValueException $e) {
            if ($e->getMessage()!=='ss-test-terminal' || $terminal===null) {throw $e;}
        } finally {
            remove_filter('wp_redirect',$redirect,PHP_INT_MAX);
            remove_filter('wp_die_handler',$die_handler,PHP_INT_MAX);
            [$_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']]=$previous;
        }
        if ($terminal===null) {throw new RuntimeException('Handler did not reach terminal response.');}
        return $terminal;
    };
    $identifier = static function ($terminal,$key) {
        if ($terminal[0]!=='redirect') {return 0;}
        parse_str((string)parse_url($terminal[1],PHP_URL_QUERY),$query);
        return (int)($query[$key]??0);
    };

    \SparkSprint\Commerce\Plugin::register_type();
    $type=get_post_type_object('ss_ledger_version');
    $assert($type && !$type->public && !$type->show_in_rest && $type->cap->edit_posts==='manage_options','Commerce records are private and administrator-only');
    $ref='CI-'.$suffix;
    $fields=['ss_reference'=>$ref,'ss_kind'=>'invoice','ss_customer_ref'=>'TEST-CUSTOMER',
        'ss_description'=>'Synthetic invoice only','ss_subtotal'=>'100.00','ss_tax'=>'13.00',
        'ss_paid'=>'0.00','ss_status'=>'open','ss_base'=>'0'];
    $lookup = static function() use($ref) {
        return get_posts(['post_type'=>'ss_ledger_version','post_status'=>'private','numberposts'=>-1,
            'meta_key'=>'_ss_ledger_reference','meta_value'=>strtoupper($ref),'fields'=>'ids']);
    };
    try {
        $user=$make_user();
        wp_set_current_user($user);
        $assert($invoke('ss_ledger_save',$fields)[0]==='die','Subscriber denied by real commerce callback');
        wp_set_current_user($admin);
        $assert($invoke('ss_ledger_save',$fields,false)[0]==='die','Invalid nonce denied');
        $assert(count($lookup())===0,'Rejected requests write no ledger rows');
        $root=$identifier($invoke('ss_ledger_save',$fields),'base');
        $assert($root>0 && get_post($root)->post_status==='private','Save callback writes a private invoice');
        $posts[]=$root;
        $data=get_post_meta($root,'_ss_ledger_data',true);
        $assert($data['total_cents']===11300 && $data['balance_cents']===11300 && $data['version']===1,'Real persisted invoice amounts and version');
        $assert($invoke('ss_ledger_save',$fields)[0]==='die','Duplicate reference rejected');
        $fields['ss_base']=(string)$root; $fields['ss_paid']='50.00';
        $assert($invoke('ss_ledger_save',$fields)[0]==='die','Unconfirmed manual payment rejected');
        $fields['ss_confirm_payment']='1'; $fields['ss_confirmation_reason']='reconciled';
        $second=$identifier($invoke('ss_ledger_save',$fields),'base');
        $assert($second>0 && $second!==$root,'Authorized manual reconciliation creates next version');
        $posts[]=$second;
        $data=get_post_meta($second,'_ss_ledger_data',true);
        $assert($data['version']===2 && $data['paid_cents']===5000 && $data['balance_cents']===6300 && (int)$data['confirmed_by']===$admin,'Updated ledger version and actor persisted');
        $assert(get_post_meta($root,'_ss_ledger_data',true)['paid_cents']===0,'Original version unchanged');
        $assert($invoke('ss_ledger_save',$fields)[0]==='die' && count($lookup())===2,'Stale update rejected without additional version');
        $reserved=array_replace($fields,['ss_base'=>'0','ss_reference'=>'WC-ORDER-12345']);
        $assert($invoke('ss_ledger_save',$reserved)[0]==='die','Native order reference cannot be manually fabricated in ledger form');
        if(!\SparkSprint\Commerce\WooReconciliation::available()) {
            $assert(\SparkSprint\Commerce\WooReconciliation::preview(12345,12345)===null,'Missing WooCommerce is safely optional');
            $woo=['ss_wc_order'=>'12345','ss_wc_business'=>'12345','ss_wc_digest'=>str_repeat('a',64),
                'ss_wc_transaction'=>'ch_FICTIONAL1234','ss_wc_confirm'=>'1','ss_wc_description'=>'Synthetic no-Woo fixture'];
            $assert($invoke('ss_wc_reconcile',$woo)[0]==='die','Absent WooCommerce cannot generate an owner-imported payment');
        }

    } finally {
        wp_set_current_user($admin);
        foreach (array_reverse($posts) as $post) {wp_delete_post($post,true);}
        foreach ($users as $user) {wp_delete_user($user);}
    }
})();
