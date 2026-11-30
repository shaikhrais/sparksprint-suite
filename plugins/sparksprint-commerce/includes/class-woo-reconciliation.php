<?php
namespace SparkSprint\Commerce;

/** Read-only WooCommerce evidence adapter. Never invokes a gateway or writes a Woo order. */
final class WooReconciliation {
    public static function available(): bool {
        return class_exists('WooCommerce') && class_exists('WC_Order') && function_exists('wc_get_order');
    }

    private static function decimal($raw): string {
        if(!is_string($raw)&&!is_int($raw)&&!is_float($raw))throw new \InvalidArgumentException('Unsupported amount.');
        $value=(string)$raw;
        if(!preg_match('/^(?:0|[1-9][0-9]{0,6})(?:\.[0-9]{1,12})?$/D',$value))throw new \InvalidArgumentException('Invalid amount.');
        // Storage may include trailing zero precision. Remove only zeroes, not any real fraction.
        if(strpos($value,'.')!==false)$value=rtrim(rtrim($value,'0'),'.');
        return $value;
    }

    /** Input from actual Woo CRUD getters, not from a user request. No WordPress dependency. */
    public static function normalize(array $f, int $now): ?array {
        foreach (['order_id','business_id','customer_id','paid_at','parent_id'] as $key) {
            if (!is_int($f[$key] ?? null)) return null;
        }
        if ($f['order_id']<1 || $f['business_id']<1 || $f['customer_id']<1 || $f['parent_id']!==0
            || $f['paid_at']<1 || $f['paid_at']>$now+300 || ($f['type']??null)!=='shop_order'
            || !in_array($f['status']??null,['processing','completed'],true)
            || ($f['is_paid']??null)!==true || ($f['currency']??null)!=='CAD'
            || ($f['gateway']??null)!=='stripe' || !is_string($f['transaction']??null)
            || !preg_match('/^(?:ch|pi)_[A-Za-z0-9]{4,100}$/D',$f['transaction'])) return null;
        try {
            $total=Ledger::cents(self::decimal($f['total']??null),200000000);
            $tax=Ledger::cents(self::decimal($f['tax']??null));
            $refunded=Ledger::cents(self::decimal($f['refunded']??null),200000000);
        } catch (\InvalidArgumentException $e) {return null;}
        if ($total<=0||$tax>$total||$refunded!==0) return null;
        $subtotal=$total-$tax;
        if($subtotal<=0||$subtotal>100000000)return null;
        // The existing ledger uses an integer basis point tax rate. Reject (rather than round)
        // a mixed/complex tax total that cannot be represented with exactly this arithmetic.
        $rate=0;
        if($tax>0){
            $approx=intdiv($tax*10000,$subtotal);
            $rate=null;
            for($r=max(0,$approx-1);$r<=min(10000,$approx+1);$r++){
                $t=Ledger::totals($subtotal,$r,0,'open');
                if($t['tax_cents']===$tax){$rate=$r;break;}
            }
            if($rate===null)return null;
        }
        $snapshot=['order_id'=>$f['order_id'],'business_id'=>$f['business_id'],'customer_id'=>$f['customer_id'],
            'currency'=>'CAD','gateway'=>'stripe','transaction'=>$f['transaction'],'paid_at'=>$f['paid_at'],
            'subtotal_cents'=>$subtotal,'tax_cents'=>$tax,'total_cents'=>$total,'tax_bps'=>$rate];
        return $snapshot+['status'=>$f['status'],'digest'=>hash('sha256',json_encode($snapshot,JSON_UNESCAPED_SLASHES))];
    }

    /** Require both an explicit owner capability and the exact current mapped account. */
    public static function preview(int $order_id,int $business): ?array {
        if(!current_user_can('manage_options')||!self::available()||$order_id<1||$business<1
            ||Plugin::customer_business('CUSTOMER-'.$business)!==$business)return null;
        try{
            $order=\wc_get_order($order_id);
            if(!($order instanceof \WC_Order)||(int)$order->get_id()!==$order_id)return null;
            $customer=(int)$order->get_customer_id('edit');
            if(!$customer||$customer!==(int)\SparkSprint_Customers::exact_assigned_user($business))return null;
            $date=$order->get_date_paid('edit');
            if(!($date instanceof \DateTimeInterface))return null;
            return self::normalize(['order_id'=>$order_id,'business_id'=>$business,'customer_id'=>$customer,
                'parent_id'=>(int)$order->get_parent_id('edit'),'type'=>$order->get_type(),
                'status'=>$order->get_status('edit'),'is_paid'=>$order->is_paid(),'currency'=>$order->get_currency('edit'),
                'gateway'=>$order->get_payment_method('edit'),'transaction'=>$order->get_transaction_id('edit'),
                'paid_at'=>$date->getTimestamp(),'total'=>$order->get_total('edit'),'tax'=>$order->get_total_tax('edit'),
                'refunded'=>$order->get_total_refunded()],time());
        }catch(\Throwable $e){return null;} // fail closed if Woo storage or an optional extension is unavailable.
    }

    /** Re-read the current Woo record; paid processing -> completed does not invalidate
     * the immutable payment evidence. Refund, remapping, changed amount or loss of source do. */
    public static function still_matches(array $evidence,int $business,int $total): bool {
        if(($evidence['business_id']??null)!==$business||($evidence['total_cents']??null)!==$total
            ||!is_int($evidence['order_id']??null)||!is_string($evidence['digest']??null))return false;
        $live=self::preview($evidence['order_id'],$business);
        if(!$live||!hash_equals($evidence['digest'],$live['digest']))return false;
        foreach(['order_id','business_id','customer_id','currency','gateway','transaction','paid_at','subtotal_cents','tax_cents','tax_bps','total_cents'] as $key)
            if(($evidence[$key]??null)!==$live[$key])return false;
        return $live['total_cents']===$total;
    }
}
