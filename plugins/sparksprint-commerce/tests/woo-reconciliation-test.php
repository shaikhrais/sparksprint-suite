<?php
/** Pure candidate fixtures; no Woo installation or transactions. */
require_once dirname(__DIR__).'/includes/class-ledger.php';
require_once dirname(__DIR__).'/includes/class-woo-reconciliation.php';
use SparkSprint\Commerce\WooReconciliation;
function assert_woo($value,$label){if(!$value)throw new RuntimeException('FAIL: '.$label);echo "PASS: $label\n";}
$now=1700000000;
$f=['order_id'=>10,'business_id'=>20,'customer_id'=>30,'parent_id'=>0,'paid_at'=>$now-60,'type'=>'shop_order',
    'status'=>'processing','is_paid'=>true,'currency'=>'CAD','gateway'=>'stripe','transaction'=>'ch_FICTIONAL1234',
    'total'=>'113.00000000','tax'=>'13.000000','refunded'=>'0.00000'];
$r=WooReconciliation::normalize($f,$now);
assert_woo($r!==null&&$r['total_cents']===11300&&$r['tax_cents']===1300&&$r['subtotal_cents']===10000&&$r['tax_bps']===1300,
    'Exact CAD amounts with trailing zero storage precision normalize to integer cents');
assert_woo(WooReconciliation::normalize(array_replace($f,['status'=>'completed']),$now)['digest']===$r['digest'],
    'Processing to completed preserves immutable payment evidence digest');
assert_woo(WooReconciliation::normalize(array_replace($f,['transaction'=>'pi_FICTIONAL1234']),$now)['digest']!==$r['digest'],
    'Different exact provider reference changes digest');
assert_woo(WooReconciliation::normalize(array_replace($f,['total'=>'113.00','tax'=>'0']),$now)['tax_bps']===0,'Zero-tax exact order');
foreach([
    'Missing customer'=>['customer_id'=>0], 'Unmapped business'=>['business_id'=>0], 'Malformed identifier'=>['order_id'=>'10'],
    'Not paid'=>['is_paid'=>false], 'Not completed or processing'=>['status'=>'pending'], 'Cancelled'=>['status'=>'cancelled'],
    'Refunded status'=>['status'=>'refunded'], 'Partially refunded amount'=>['refunded'=>'0.01'],
    'Unsupported currency'=>['currency'=>'USD'], 'Unsupported gateway'=>['gateway'=>'cod'],
    'Missing transaction'=>['transaction'=>''], 'Unsupported provider identifier'=>['transaction'=>'src_FAKE1234'],
    'Payment in future'=>['paid_at'=>$now+301], 'Missing paid date'=>['paid_at'=>0], 'Child order'=>['parent_id'=>1],
    'Refund record'=>['type'=>'shop_order_refund'], 'Zero amount'=>['total'=>'0','tax'=>'0'],
    'Sub-cent amount'=>['total'=>'113.001'], 'Scientific notation'=>['total'=>'1e2'], 'Negative amount'=>['total'=>'-1'],
    'Tax exceeds total'=>['tax'=>'114'], 'Non-representable tax under existing arithmetic'=>['total'=>'1000000.01','tax'=>'1.01']
] as $label=>$change)assert_woo(WooReconciliation::normalize(array_replace($f,$change),$now)===null,$label.' fails closed');
assert_woo(!WooReconciliation::available(),'No WooCommerce requirement for independently loaded pure class');
