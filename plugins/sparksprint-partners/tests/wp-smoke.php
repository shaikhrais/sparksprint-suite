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
    $pt=$wpdb->prefix.'sparksprint_partners';
    $rt=$wpdb->prefix.'sparksprint_referrals';
    $assert((string)get_option('ss_partners_schema')==='2','Partner schema activated');
    $ref='CI-'.strtoupper($suffix); $referral=$ref.'-REF';
    $p=['id'=>'','revision'=>'','reference'=>$ref,'business'=>'Synthetic partner','status'=>'active','notes'=>'No contacts','owner_id'=>(string)$admin,'followup_due'=>'2026-12-01','next_action'=>'Review next internal step','onboarding'=>'ready','scope_evidence'=>'Synthetic scope reviewed','agreement_evidence'=>'Synthetic agreement review','privacy_evidence'=>'Synthetic privacy review'];
    $lookup=static function($table,$reference)use($wpdb){return $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE reference=%s",$reference));};
    try {
        $subscriber=$make_user();wp_set_current_user($subscriber);
        $assert($invoke('ss_partner_save',$p)[0]==='die','Subscriber denied by real partner callback');
        wp_set_current_user($admin);
        $assert($invoke('ss_partner_save',$p,false)[0]==='die' && !$lookup($pt,$ref),'Invalid nonce denied without persistence');
        $bad=$p;$bad['onboarding']='in-review';
        $assert($invoke('ss_partner_save',$bad)[0]==='die' && !$lookup($pt,$ref),'Active partner requires completed onboarding');
        $bad=$p;$bad['owner_id']=(string)$subscriber;
        $assert($invoke('ss_partner_save',$bad)[0]==='die' && !$lookup($pt,$ref),'Non-administrator owner rejected');
        $bad=$p;$bad['next_action']='';
        $assert($invoke('ss_partner_save',$bad)[0]==='die' && !$lookup($pt,$ref),'Follow-up due date requires next action');
        $pid=$identifier($invoke('ss_partner_save',$p),'edit');
        $assert($pid>0 && (int)$lookup($pt,$ref)->id===$pid,'Active partner persisted');
        $saved=$lookup($pt,$ref);
        $assert($saved->onboarding==='ready' && (int)$saved->owner_id===$admin && $saved->followup_due==='2026-12-01' && $saved->agreement_evidence==='Synthetic agreement review','Partner readiness and ownership saved');
        // Re-run the additive migration trigger with existing values on disposable CI only.
        update_option('ss_partners_schema','1');
        \SparkSprint\Partners\Plugin::upgrade();
        $assert((string)get_option('ss_partners_schema')==='2' && $lookup($pt,$ref)->scope_evidence==='Synthetic scope reviewed','Upgrade trigger preserves existing record evidence');
        $assert($invoke('ss_partner_save',$p)[0]==='die','Duplicate partner reference rejected');
        $r=['id'=>'','revision'=>'','reference'=>$referral,'partner_id'=>'999999999','lead_ref'=>'TEST-LEAD','status'=>'received','notes'=>'Synthetic only','owner_id'=>(string)$admin,'followup_due'=>'2026-12-02','next_action'=>'Review referral evidence','source_evidence'=>'Synthetic referral intake reference'];
        $assert($invoke('ss_referral_save',$r)[0]==='die' && !$lookup($rt,$referral),'Missing partner rejected');
        $r['partner_id']=(string)$pid;
        $bad=$r;$bad['source_evidence']='';
        $assert($invoke('ss_referral_save',$bad)[0]==='die' && !$lookup($rt,$referral),'New referral requires source evidence');
        $rid=$identifier($invoke('ss_referral_save',$r),'edit');
        $assert($rid>0 && (int)$lookup($rt,$referral)->partner_id===$pid,'Referral persisted linked to active partner');
        $saved=$lookup($rt,$referral);
        $assert($saved->source_evidence==='Synthetic referral intake reference' && (int)$saved->owner_id===$admin && $saved->followup_due==='2026-12-02','Referral source and ownership saved');
        $dup=$r;$dup['reference']=$referral.'-DUP';
        $assert($invoke('ss_referral_save',$dup)[0]==='die' && !$lookup($rt,$dup['reference']),'Duplicate partner / lead pair rejected');
        $r['id']=(string)$rid;$r['revision']='1';$r['status']='converted';
        $assert($invoke('ss_referral_save',$r)[0]==='die' && $lookup($rt,$referral)->status==='received','Direct conversion rejected');
        $r['status']='qualified';
        $assert($identifier($invoke('ss_referral_save',$r),'edit')===$rid && $lookup($rt,$referral)->status==='qualified','Referral qualified');
        $r['revision']='2';$r['status']='converted';
        $assert($identifier($invoke('ss_referral_save',$r),'edit')===$rid && $lookup($rt,$referral)->status==='converted','Referral converted');
        $r['revision']='3';$r['status']='qualified';
        $assert($invoke('ss_referral_save',$r)[0]==='die' && $lookup($rt,$referral)->status==='converted','Final conversion retained');
    } finally {
        $wpdb->delete($rt,['reference'=>$referral],['%s']);
        $wpdb->delete($rt,['reference'=>$referral.'-DUP'],['%s']);
        $wpdb->delete($pt,['reference'=>$ref],['%s']);
        wp_set_current_user($admin);
        foreach($users as $user){wp_delete_user($user);}
    }
})();
