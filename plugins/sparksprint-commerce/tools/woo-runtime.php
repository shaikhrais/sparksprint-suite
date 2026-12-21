<?php
/** Optional genuine WooCommerce CRUD integration test. Disposable GitHub Actions only.
 * Run after activating WooCommerce 11.3.1 on the isolated ssci WordPress, using SS_CI_WP_ROOT. */
if(PHP_SAPI!=='cli'||getenv('GITHUB_ACTIONS')!=='true') throw new RuntimeException('Disposable CI only.');
if(!defined('ABSPATH')){
    $root=realpath((string)getenv('SS_CI_WP_ROOT'));
    if(!$root||!is_file($root.'/wp-load.php'))throw new RuntimeException('Missing isolated CI WordPress root.');
    define('SPARKSPRINT_SYNTHETIC_CI',true);define('WP_ADMIN',true);
    $_SERVER['HTTP_HOST']='localhost.invalid';$_SERVER['REQUEST_URI']='/';$_SERVER['REQUEST_METHOD']='GET';
    require $root.'/wp-load.php';
}
if(!defined('SPARKSPRINT_SYNTHETIC_CI')||!SPARKSPRINT_SYNTHETIC_CI||wp_get_environment_type()!=='local'
    ||!defined('DB_NAME')||DB_NAME!=='sparksprint_ci'||!defined('WP_HTTP_BLOCK_EXTERNAL')||!WP_HTTP_BLOCK_EXTERNAL)
    throw new RuntimeException('Not an isolated synthetic database with external HTTP blocked.');
foreach((array)get_option('active_plugins',[]) as $plugin)
    if(is_string($plugin)&&stripos($plugin,'stripe')!==false)throw new RuntimeException('Never activate a Stripe gateway for this fixture.');
add_filter('pre_wp_mail',static function(){return true;});
require_once ABSPATH.'wp-admin/includes/user.php';

(function(){
    $assert=static function($value,$label){if(!$value)throw new RuntimeException('FAIL: '.$label);echo "PASS: $label\n";};
    $admin=get_user_by('login','ss_ci_admin');$assert($admin,'Isolated CI administrator exists');
    wp_set_current_user($admin->ID);
    $assert(\SparkSprint\Commerce\WooReconciliation::available()&&function_exists('wc_create_order'),'Genuine installed WooCommerce CRUD available');
    $assert(defined('WC_VERSION')&&WC_VERSION==='11.3.1'&&class_exists('WC_Install')
        &&method_exists('WC_Install','get_missing_base_tables'),'Fresh process loads exact WooCommerce vendor schema API');
    $missing=WC_Install::get_missing_base_tables();
    $safe=static function($v){return is_scalar($v)&&preg_match('/^[A-Za-z0-9._-]{1,40}$/D',(string)$v)?(string)$v:'unset-or-redacted';};
    $names=array_map(static function($name){return is_string($name)&&preg_match('/^ssci_[A-Za-z0-9_]{1,80}$/D',$name)?$name:'redacted-table';},array_values($missing));
    echo 'Fresh native schema; code='.$safe(WC_VERSION).'; installed='.$safe(get_option('woocommerce_version'))
        .'; db='.$safe(get_option('woocommerce_db_version')).'; hpos='.$safe(get_option('woocommerce_custom_orders_table_enabled'))
        .'; sync='.$safe(get_option('woocommerce_custom_orders_table_data_sync_enabled')).'; missing='.count($missing).' ['.implode(',',$names)."]\n";
    $assert(get_option('woocommerce_version')===WC_VERSION&&is_string(get_option('woocommerce_db_version'))
        &&get_option('woocommerce_db_version')!==''&&$missing===[],'Fresh independent process sees actual complete native WooCommerce schema');
    $suffix=substr(str_replace('-','',wp_generate_uuid4()),0,12);
    $users=[];$posts=[];$orders=[];
    $invoke=static function($action,array $fields){
        $prior=[$_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']??'GET'];$result=null;
        $redirect=static function($location)use(&$result){$result=['redirect',$location];throw new UnexpectedValueException('woo-terminal');};
        $die=static function()use(&$result){return static function()use(&$result){$result=['die',''];throw new UnexpectedValueException('woo-terminal');};};
        add_filter('wp_redirect',$redirect,PHP_INT_MAX);add_filter('wp_die_handler',$die,PHP_INT_MAX);
        $_SERVER['REQUEST_METHOD']='POST';$_POST=wp_slash($fields+['_wpnonce'=>wp_create_nonce($action)]);$_REQUEST=$_POST;
        try{do_action('admin_post_'.$action);}catch(UnexpectedValueException $e){if($e->getMessage()!=='woo-terminal')throw $e;}
        finally{remove_filter('wp_redirect',$redirect,PHP_INT_MAX);remove_filter('wp_die_handler',$die,PHP_INT_MAX);[$_POST,$_REQUEST,$_SERVER['REQUEST_METHOD']]=$prior;}
        return $result;
    };
    $id_from=static function($r){if(($r[0]??'')!=='redirect')return 0;parse_str((string)parse_url($r[1],PHP_URL_QUERY),$q);return (int)($q['base']??0);};
    try{
        foreach([0,1] as $n){
            $uid=wp_insert_user(['user_login'=>'woo-ci-'.$suffix.'-'.$n,'user_email'=>'woo-ci-'.$suffix.'-'.$n.'@example.invalid','user_pass'=>wp_generate_password(),'role'=>'sparksprint_customer']);
            $assert(!is_wp_error($uid)&&$uid,'Create fictional mapped customer');$users[]=(int)$uid;
            $biz=wp_insert_post(['post_type'=>SparkSprint_Customers::POST_TYPE,'post_status'=>'private','post_title'=>'Fictional Woo business '.$n],true);
            $assert(!is_wp_error($biz)&&$biz,'Create private fictional business');$posts[]=(int)$biz;
            add_post_meta($biz,SparkSprint_Customers::USER_META,(string)$uid,true);
            add_post_meta($biz,SparkSprint_Customers::STATUS_META,'active',true);
        }
        [$business,$other]=$posts;
        $transaction='ch_FICTIONAL'.$suffix; // Not a provider transaction: local synthetic CRUD evidence only.
        $make=static function()use(&$orders,$users,$transaction,$assert){
            $o=wc_create_order(['customer_id'=>$users[0],'status'=>'pending']);
            $assert($o instanceof WC_Order,'Create real WooCommerce order in local database');$orders[]=(int)$o->get_id();
            $o->set_currency('CAD');$o->set_transaction_id($transaction);$o->set_payment_method('stripe');
            $o->set_cart_tax('13.00');$o->set_shipping_tax('0.00');$o->set_total('113.00');$o->save();
            return $o;
        };
        $order=$make();$native=(int)$order->get_id();
        $assert(\SparkSprint\Commerce\WooReconciliation::preview($native,$business)===null,'Pending actual Woo order does not qualify');
        // Only local test properties, no gateway, payment_complete(), checkout or actual charge.
        $order->set_date_paid(time()-60);$order->set_status('processing');$order->save();
        $preview=\SparkSprint\Commerce\WooReconciliation::preview($native,$business);
        $assert($preview&&$preview['transaction']===$transaction&&$preview['total_cents']===11300,'Actual Woo CRUD order, amount, customer and stored paid date read');
        $assert(\SparkSprint\Commerce\WooReconciliation::preview($native,$other)===null,'Unrelated customer business is not a valid source');
        wp_set_current_user($users[0]);
        $assert(\SparkSprint\Commerce\WooReconciliation::preview($native,$business)===null,'Customer has no owner-only reconciliation preview');
        wp_set_current_user($admin->ID);
        $form=['ss_wc_order'=>(string)$native,'ss_wc_business'=>(string)$business,'ss_wc_digest'=>$preview['digest'],'ss_wc_transaction'=>$transaction,
            'ss_wc_description'=>'Fictional scope in synthetic CI only'];
        $assert(($invoke('ss_wc_reconcile',$form)[0]??null)==='die','No ledger import without explicit owner reconciliation attestation');
        $form['ss_wc_confirm']='1';
        $root=$id_from($invoke('ss_wc_reconcile',$form));$assert($root>0,'Explicit synthetic owner reconciliation creates existing private ledger root');$posts[]=$root;
        $evidence=get_post_meta($root,'_ss_ledger_data',true);
        $assert($evidence['source']==='woocommerce_owner_reconciled'&&$evidence['woo_evidence']['transaction']===$transaction&&$evidence['paid_cents']===11300,'Owner attested evidence and exact amount retained');
        $assert(\SparkSprint\Commerce\Plugin::delivery_order($root)['version_id']===$root,'Current exact local native source supports private delivery review');
        $assert(($invoke('ss_wc_reconcile',$form)[0]??null)==='die','Repeated source order does not create duplicate ledger');
        $dupe=$make();$dupe->set_date_paid(time()-60);$dupe->set_status('processing');$dupe->save();
        $p2=\SparkSprint\Commerce\WooReconciliation::preview((int)$dupe->get_id(),$business);
        $assert($p2!==null,'Second local Woo order with same provider reference is readable');
        $otherForm=array_replace($form,['ss_wc_order'=>(string)$dupe->get_id(),'ss_wc_digest'=>$p2['digest']]);
        $assert(($invoke('ss_wc_reconcile',$otherForm)[0]??null)==='die','Same provider evidence cannot be imported for another native order');
        $order->set_status('completed');$order->save();
        $assert(\SparkSprint\Commerce\Plugin::delivery_order($root)!==null,'Ordinary paid status update retains source evidence');
        $order->set_status('cancelled');$order->save();
        $assert(\SparkSprint\Commerce\Plugin::delivery_order($root)===null,'Nonpaid current Woo status removes handoff readiness');
    }finally{
        wp_set_current_user($admin->ID);
        foreach(array_reverse($posts)as $id)wp_delete_post($id,true);
        foreach($orders as $id){$o=wc_get_order($id);if($o instanceof WC_Order)$o->delete(true);}
        foreach($users as $uid)wp_delete_user($uid);
    }
})();
