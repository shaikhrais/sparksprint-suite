<?php
/**
 * Offline campaign reporting and offer-draft validation.
 * Caller supplies scoped and authenticated data; this class does not authenticate
 * provider callbacks, retrieve addresses, issue discounts, send mail or write data.
 */
defined('ABSPATH') || exit;

final class SparkSprint_Email_Campaign_Reporting {
    const VERSION=1;
    const MAX_EVENTS=10000;
    const MAX_ORDERS=2000;
    const MAX_AMOUNT=1000000000;
    const MAX_WINDOW=2592000; // 30 days
    const TYPES=array('sent','accepted','delivered','soft_bounce','hard_bounce','complaint','reply','unsubscribe','click','open');

    private static function bad($reason) { return array('ok'=>false,'errors'=>array($reason)); }
    private static function token($value) { return is_string($value)&&preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,79}$/D',$value); }
    private static function int_between($value,$min,$max) { return is_int($value)&&$value>=$min&&$value<=$max; }
    private static function currency($value) { return is_string($value)&&preg_match('/^[A-Z]{3}$/D',$value); }
    private static function keys($array,$allowed) {
        return is_array($array)&&count(array_diff(array_keys($array),$allowed))===0;
    }
    private static function provenance($row,$mode) {
        return ($row['provenance']??'')===$mode&&($mode==='synthetic'||($row['verified']??false)===true);
    }
    private static function pct($count,$denominator) {
        return array('numerator'=>$count,'denominator'=>$denominator,
            'basis_points'=>$denominator>0?intdiv($count*10000,$denominator):null);
    }
    private static function empty_group() {
        return array('messages'=>array(),'recipients'=>array(),'receipts'=>array(),'orders'=>0,'buyers'=>array(),'net_revenue_cents'=>0,'direct_cost_cents'=>0,'direct_cost_complete'=>true,'coupon_orders'=>0,'coupon_discount_cents'=>0,'known_automated_signals'=>array());
    }
    private static function add_event(&$group,$event) {
        $kind=$event['type'];
        $group['messages'][$kind][$event['message_id']]=true;
        $group['recipients'][$kind][$event['recipient_key']]=true;
        $group['receipts'][$kind]=($group['receipts'][$kind]??0)+1;
        if(in_array($event['origin'],array('privacy_proxy','link_scanner','bot'),true))
            $group['known_automated_signals'][$kind]=($group['known_automated_signals'][$kind]??0)+1;
    }
    private static function add_order(&$group,$row) {
        $group['orders']++;
        $group['buyers'][$row['recipient_key']]=true;
        $group['net_revenue_cents']+=$row['net_paid_cents'];
        if ($row['direct_cost_cents']===null) $group['direct_cost_complete']=false;
        else $group['direct_cost_cents']+=$row['direct_cost_cents'];
        if ($row['coupon_id']!==null) {
            $group['coupon_orders']++;
            $group['coupon_discount_cents']+=$row['coupon_discount_cents'];
        }
    }
    private static function finish_group($group) {
        $metrics=array();
        foreach (self::TYPES as $type) {
            $metrics[$type]=array(
                'unique_messages'=>count($group['messages'][$type]??array()),
                'unique_recipients'=>count($group['recipients'][$type]??array()),
                'receipts'=>$group['receipts'][$type]??0,
                'known_automated_signal_receipts'=>$group['known_automated_signals'][$type]??0,
            );
        }
        // Funnel rates measure intersections of actually observed events, not an
        // inferred progression. Missing provider types are not evidence of zero sends.
        $sent=$group['messages']['sent']??array();
        $accepted=$group['messages']['accepted']??array();
        $delivered=$group['messages']['delivered']??array();
        $delivered_recipients=$group['recipients']['delivered']??array();
        $clicked=$group['recipients']['click']??array();
        $replied=$group['recipients']['reply']??array();
        $buyers=$group['buyers'];
        $bounce=($group['messages']['hard_bounce']??array())+($group['messages']['soft_bounce']??array());
        $bounce_recipients=($group['recipients']['hard_bounce']??array())+($group['recipients']['soft_bounce']??array());
        $metrics['bounce']=array('unique_messages'=>count($bounce),'unique_recipients'=>count($bounce_recipients),
            'receipts'=>($group['receipts']['hard_bounce']??0)+($group['receipts']['soft_bounce']??0));
        return array(
            'events'=>$metrics,
            'funnel'=>array(
                'sent_to_accepted'=>self::pct(count(array_intersect_key($accepted,$sent)),count($sent)),
                'accepted_to_delivered'=>self::pct(count(array_intersect_key($delivered,$accepted)),count($accepted)),
                'delivered_to_click'=>self::pct(count(array_intersect_key($clicked,$delivered_recipients)),count($delivered_recipients)),
                'delivered_to_reply'=>self::pct(count(array_intersect_key($replied,$delivered_recipients)),count($delivered_recipients)),
                'delivered_to_reported_open'=>self::pct(count(array_intersect_key($group['recipients']['open']??array(),$delivered_recipients)),count($delivered_recipients)),
                'delivered_to_unsubscribe'=>self::pct(count(array_intersect_key($group['recipients']['unsubscribe']??array(),$delivered_recipients)),count($delivered_recipients)),
                'delivered_to_complaint'=>self::pct(count(array_intersect_key($group['recipients']['complaint']??array(),$delivered_recipients)),count($delivered_recipients)),
                'delivered_to_attributed_buyer'=>self::pct(count(array_intersect_key($buyers,$delivered_recipients)),count($delivered_recipients)),
                'sent_to_bounce'=>self::pct(count(array_intersect_key($bounce,$sent)),count($sent))
            ),
            'attributed_orders'=>$group['orders'],'attributed_buyers'=>count($buyers),
            'buyers_without_observed_delivery'=>count(array_diff_key($buyers,$delivered_recipients)),
            'net_revenue_cents'=>$group['net_revenue_cents'],
            'direct_cost_cents'=>$group['direct_cost_complete']?$group['direct_cost_cents']:null,
            'coupon_orders'=>$group['coupon_orders'],'coupon_discount_cents'=>$group['coupon_discount_cents']
        );
    }

    /**
     * Config: campaign_id, mode ('synthetic'|'verified'), currency, as_of (epoch
     * seconds), attribution_window_seconds (1..30 days), optional campaign_cost_cents.
     * Events are bounded records of opaque recipient/message/receipt IDs, provider,
     * campaign_id, variant_id, type, occurred_at, provenance, and (verified mode)
     * verified=true; click is a provider receipt, not a guaranteed human click.
     * Paid order rows must independently be verified by the caller: see validation
     * below; no amount or purchase is inferred from a click/open/status.
     *
     * Disallows mixed modes, conflicting IDs, other campaigns, mixed currencies,
     * unknown columns, future timestamps and missing paid evidence. Duplicate
     * provider receipt IDs and order IDs are deduped only if exact canonical rows
     * match; conflicts are rejected rather than selecting an arbitrary winner.
     */
    public static function summarize($event_rows,$order_rows,$config) {
        if (PHP_INT_SIZE<8) return self::bad('64_bit_integer_runtime_required');
        if (!self::keys($config,array('campaign_id','mode','currency','as_of','attribution_window_seconds','campaign_cost_cents'))||
            !self::token($config['campaign_id']??null)||!in_array($config['mode']??null,array('synthetic','verified'),true)||
            !self::currency($config['currency']??null)||!self::int_between($config['as_of']??null,1,4102444800)||
            !self::int_between($config['attribution_window_seconds']??null,1,self::MAX_WINDOW)||
            (isset($config['campaign_cost_cents'])&&!self::int_between($config['campaign_cost_cents'],0,self::MAX_AMOUNT))) return self::bad('invalid_config');
        if (!is_array($event_rows)||count($event_rows)>self::MAX_EVENTS||!is_array($order_rows)||count($order_rows)>self::MAX_ORDERS) return self::bad('invalid_input_bounds');
        $mode=$config['mode']; $campaign=$config['campaign_id'];$as_of=$config['as_of'];$window=$config['attribution_window_seconds'];
        $events=array(); $scope=array(); $groups=array(); $total=self::empty_group();$recipient_variants=array();$clicks=array();
        foreach ($event_rows as $row) {
            if (!self::keys($row,array('campaign_id','provider','event_id','message_id','recipient_key','variant_id','type','occurred_at','provenance','verified','origin'))||
                ($row['campaign_id']??null)!==$campaign||!self::provenance($row,$mode)) return self::bad('invalid_event_scope_or_provenance');
            foreach (array('provider','event_id','message_id','recipient_key','variant_id') as $key) if (!self::token($row[$key]??null)) return self::bad('invalid_event_identifier');
            if (!in_array($row['type']??null,self::TYPES,true)||!self::int_between($row['occurred_at']??null,1,$as_of)) return self::bad('invalid_event_type_or_time');
            // Length-prefix tuples avoid delimiter collision; store only canonical fields.
            $receipt_key=json_encode(array($row['provider'],$row['event_id']));
            $message_key=json_encode(array($row['provider'],$row['message_id']));
            $signal=in_array($row['type'],array('open','click','reply'),true);
            $origin=$row['origin']??($signal?'unknown':'not_applicable');
            if($signal?!in_array($origin,array('unknown','privacy_proxy','link_scanner','bot'),true):$origin!=='not_applicable')return self::bad('invalid_signal_origin');
            $event=array('message_id'=>$message_key,'recipient_key'=>$row['recipient_key'],'variant_id'=>$row['variant_id'],'type'=>$row['type'],'occurred_at'=>$row['occurred_at'],'origin'=>$origin);
            if (isset($events[$receipt_key])) {
                if ($events[$receipt_key]!==$event) return self::bad('conflicting_receipt_id');
                continue;
            }
            $identity=array($event['recipient_key'],$event['variant_id']);
            if (isset($scope[$message_key])&&$scope[$message_key]!==$identity) return self::bad('conflicting_message_identity');
            $scope[$message_key]=$identity;
            $events[$receipt_key]=$event;
            $variant=$event['variant_id'];
            if (!isset($groups[$variant]))$groups[$variant]=self::empty_group();
            self::add_event($groups[$variant],$event);
            self::add_event($total,$event);
            $recipient_variants[$event['recipient_key']][$variant]=true;
            if ($event['type']==='click'&&$event['origin']==='unknown') $clicks[$event['recipient_key']][]=array('time'=>$event['occurred_at'],'receipt'=>$receipt_key,'variant'=>$variant);
        }
        // Most recent observed click, before paid timestamp and within configured
        // window; deterministic receipt ordering resolves ties. This is attribution
        // evidence only and not proof that a campaign caused the order.
        foreach ($clicks as &$list) usort($list,static function($a,$b){return ($b['time']<=>$a['time'])?:strcmp($a['receipt'],$b['receipt']);});
        unset($list);
        $seen_orders=array();$unattributed=0;
        foreach ($order_rows as $row) {
            if (!self::keys($row,array('order_id','recipient_key','currency','status','paid_at','net_paid_cents','direct_cost_cents','coupon_id','coupon_discount_cents','coupon_verified','provenance','verified'))||
                !self::provenance($row,$mode)||($row['currency']??null)!==$config['currency']||
                !self::token($row['order_id']??null)||!self::token($row['recipient_key']??null)||
                ($row['status']??null)!=='paid'||!self::int_between($row['paid_at']??null,1,$as_of)||
                !self::int_between($row['net_paid_cents']??null,1,self::MAX_AMOUNT)) return self::bad('invalid_paid_order');
            $cost=$row['direct_cost_cents']??null;
            if ($cost!==null&&!self::int_between($cost,0,self::MAX_AMOUNT)) return self::bad('invalid_direct_cost');
            $coupon=$row['coupon_id']??null;$discount=$row['coupon_discount_cents']??0;
            if (!self::int_between($discount,0,self::MAX_AMOUNT)||
                ($coupon===null&&$discount!==0)||
                ($coupon!==null&&(!self::token($coupon)||$discount===0||($row['coupon_verified']??false)!==true))) return self::bad('invalid_coupon_redemption');
            $order=array('recipient_key'=>$row['recipient_key'],'paid_at'=>$row['paid_at'],'net_paid_cents'=>$row['net_paid_cents'],
                'direct_cost_cents'=>$cost,'coupon_id'=>$coupon,'coupon_discount_cents'=>$discount);
            if (isset($seen_orders[$row['order_id']])) {
                if ($seen_orders[$row['order_id']]!==$order) return self::bad('conflicting_paid_order');
                continue;
            }
            $seen_orders[$row['order_id']]=$order;
            $variant=null;$click_time=null;$tied=false;
            foreach ($clicks[$order['recipient_key']]??array() as $click) {
                if ($click['time']>$order['paid_at']) continue;
                if ($order['paid_at']-$click['time']>$window) break;
                if ($click_time===null) {$variant=$click['variant'];$click_time=$click['time'];}
                elseif ($click['time']===$click_time&&$click['variant']!==$variant) $tied=true;
                elseif ($click['time']<$click_time) break;
            }
            // Do not assign a variant arbitrarily when equal-time clicks conflict.
            if ($variant===null||$tied) {$unattributed++;continue;}
            self::add_order($groups[$variant],$order);self::add_order($total,$order);
        }
        $summary=self::finish_group($total);$campaign_cost=$config['campaign_cost_cents']??null;
        $margin=$summary['direct_cost_cents']===null?null:$summary['net_revenue_cents']-$summary['direct_cost_cents'];
        $gross=$margin===null||$campaign_cost===null?null:$margin-$campaign_cost;
        $summary['campaign_cost_cents']=$campaign_cost;
        $summary['gross_contribution_cents']=$gross;
        $summary['roi']=$gross===null||!$campaign_cost?null:self::pct($gross,$campaign_cost);
        $summary['unattributed_paid_orders']=$unattributed;
        $summary['deduplicated_receipts']=count($event_rows)-count($events);
        $summary['deduplicated_paid_orders']=count($order_rows)-count($seen_orders);
        $variants=array();ksort($groups,SORT_STRING);
        foreach ($groups as $id=>$group) $variants[$id]=self::finish_group($group);
        $overlap=0;foreach($recipient_variants as $set) if(count($set)>1)$overlap++;
        return array('ok'=>true,'errors'=>array(),'mode'=>$mode,'campaign_id'=>$campaign,'currency'=>$config['currency'],
            'as_of'=>$as_of,'attribution_window_seconds'=>$window,'attribution_method'=>'last_observed_click_same_campaign_before_paid; known automated signals excluded; unknown origin not proof of human intent; no causal guarantee; conflicting same-time variants excluded',
            'evidence_limitations'=>array('input_only_not_complete_provider_history','verified_provenance_requires_trusted_adapter','no_inbox_placement_or_human_engagement_inference','no_experiment_winner_or_significance_claim','refunds_and_chargebacks_require_net_order_reconciliation','cross_campaign_attribution_not_available'),
            'summary'=>$summary,'variants'=>$variants,'cross_variant_recipient_count'=>$overlap,'experiment_comparison_eligible'=>false);
    }

    /**
     * Quote-only coupon validation: fixed amount or integer percent basis points.
     * Scope references explicit service IDs. Amounts must be nonnegative integer
     * cents in a single currency; discount is applied to the declared minimum
     * price, rounded down, and the minimum contribution floor is checked there.
     * No WooCommerce calls, no redemption or generated coupon code.
     */
    public static function validate_coupon_draft($draft,$now) {
        if (PHP_INT_SIZE<8) return self::bad('64_bit_integer_runtime_required');
        if (!self::keys($draft,array('discount_type','discount_value','currency','starts_at','expires_at','max_total_uses','max_uses_per_customer','no_stack','eligible_service_ids','minimum_price_cents','maximum_direct_cost_cents','maximum_campaign_cost_per_sale_cents','minimum_contribution_cents'))||
            !self::int_between($now,1,4102444800)||!self::currency($draft['currency']??null)||
            !in_array($draft['discount_type']??null,array('fixed','percentage'),true)||
            !self::int_between($draft['starts_at']??null,$now,4102444800)||
            !self::int_between($draft['expires_at']??null,($draft['starts_at']??0)+1,min(4102444800,$now+31536000))||
            !self::int_between($draft['max_total_uses']??null,1,10000)||
            !self::int_between($draft['max_uses_per_customer']??null,1,$draft['max_total_uses']??0)||
            ($draft['no_stack']??null)!==true) return self::bad('invalid_coupon_terms');
        $services=$draft['eligible_service_ids']??null;
        if (!is_array($services)||count($services)<1||count($services)>100) return self::bad('missing_service_scope');
        $unique=array();
        foreach($services as $service){if (!self::token($service)||isset($unique[$service]))return self::bad('invalid_service_scope');$unique[$service]=true;}
        foreach(array('minimum_price_cents','maximum_direct_cost_cents','maximum_campaign_cost_per_sale_cents','minimum_contribution_cents') as $key)
            if(!self::int_between($draft[$key]??null,$key==='minimum_price_cents'?1:0,self::MAX_AMOUNT))return self::bad('invalid_offer_cost');
        $price=$draft['minimum_price_cents'];$value=$draft['discount_value']??null;
        $percent=$draft['discount_type']==='percentage';
        if(!self::int_between($value,1,$percent?10000:$price))return self::bad('invalid_discount');
        $discount=$percent?intdiv($price*$value,10000):$value;
        $net=$price-$discount;$contribution=$net-$draft['maximum_direct_cost_cents']-$draft['maximum_campaign_cost_per_sale_cents'];
        if($discount<=0||$net<=0||$contribution<$draft['minimum_contribution_cents']) return self::bad('minimum_contribution_not_met');
        return array('ok'=>true,'errors'=>array(),'state'=>'draft_only','currency'=>$draft['currency'],
            'discount_at_minimum_price_cents'=>$discount,'net_at_minimum_price_cents'=>$net,'contribution_at_minimum_price_cents'=>$contribution,
            'eligible_service_ids'=>array_values($services),'starts_at'=>$draft['starts_at'],'expires_at'=>$draft['expires_at'],
            'max_total_uses'=>$draft['max_total_uses'],'max_uses_per_customer'=>$draft['max_uses_per_customer'],'no_stack'=>true,
            'requires_owner_approval'=>true,'requires_checkout_revalidation'=>true);
    }
}
