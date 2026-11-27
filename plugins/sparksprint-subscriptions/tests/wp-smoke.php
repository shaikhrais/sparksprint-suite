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

    global $wpdb;
    $table=$wpdb->prefix.'sparksprint_subscriptions';
    $assert((string)get_option('ss_subscriptions_schema')==='1','Subscription schema activated');
    $ref='CI-'.strtoupper($suffix);
    $f=['id'=>'','revision'=>'','reference'=>$ref,'customer_ref'=>'TEST-CUSTOMER',
        'plan'=>'Synthetic monthly plan','amount'=>'299.95','cycle'=>'monthly','review_date'=>'2028-02-29','status'=>'draft'];
    $lookup=static function() use($wpdb,$table,$ref){return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE reference=%s",$ref));};
    try {
        $subscriber=$make_user();
        wp_set_current_user($subscriber);
        $assert($invoke('ss_subscription_save',$f)[0]==='die','Subscriber denied by real subscription callback');
        wp_set_current_user($admin);
        $assert($invoke('ss_subscription_save',$f,false)[0]==='die','Invalid nonce denied');
        $invalid=$f; $invalid['review_date']='2027-02-29';
        $assert($invoke('ss_subscription_save',$invalid)[0]==='die','Impossible date rejected');
        $assert(!$lookup(),'Rejected requests write no subscription');
        $id=$identifier($invoke('ss_subscription_save',$f),'edit'); $row=$lookup();
        $assert($id>0 && $row && (int)$row->id===$id && (int)$row->amount_cents===29995 && $row->status==='draft','Save callback writes exact initial recurring record');
        $f['id']=(string)$id; $f['revision']='1';$f['status']='active';
        $assert($identifier($invoke('ss_subscription_save',$f),'edit')===$id && $lookup()->status==='active','Activate persisted subscription');
        $assert($invoke('ss_subscription_save',$f)[0]==='die' && (int)$lookup()->revision===2,'Stale revision rejected');
        $f['revision']='2';$f['status']='paused';
        $assert($identifier($invoke('ss_subscription_save',$f),'edit')===$id && $lookup()->status==='paused','Pause persisted subscription');
        $f['revision']='3';$f['status']='cancelled';
        $assert($identifier($invoke('ss_subscription_save',$f),'edit')===$id && $lookup()->status==='cancelled','Cancel persisted subscription');
        $f['revision']='4';$f['status']='active';
        $assert($invoke('ss_subscription_save',$f)[0]==='die' && $lookup()->status==='cancelled','Cancelled terminal state stays intact');
    } finally {
        $wpdb->delete($table,['reference'=>$ref],['%s']);
        wp_set_current_user($admin);
        foreach ($users as $user) {wp_delete_user($user);}
    }
})();
