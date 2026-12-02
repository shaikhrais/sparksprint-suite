<?php
// Pure fixtures; no WordPress, real provider, recipient or order.
define('ABSPATH',__DIR__.'/');
require dirname(__DIR__).'/includes/campaign-reporting.php';
$assert=static function($test,$label){if(!$test)throw new RuntimeException($label);echo 'PASS: '.$label."\n";};
$config=array('campaign_id'=>'demo-campaign','mode'=>'synthetic','currency'=>'CAD','as_of'=>5000,'attribution_window_seconds'=>300,'campaign_cost_cents'=>1000);
$event=static function($id,$message,$recipient,$variant,$type,$time){
 return array('campaign_id'=>'demo-campaign','provider'=>'demo-provider','event_id'=>$id,'message_id'=>$message,'recipient_key'=>$recipient,'variant_id'=>$variant,'type'=>$type,'occurred_at'=>$time,'provenance'=>'synthetic');
};
$order=static function($id,$recipient,$time,$price=8000,$cost=3000){
 return array('order_id'=>$id,'recipient_key'=>$recipient,'currency'=>'CAD','status'=>'paid','paid_at'=>$time,'net_paid_cents'=>$price,'direct_cost_cents'=>$cost,'provenance'=>'synthetic');
};
$events=array(
 $event('s1','m1','r1','a','sent',1000),$event('a1','m1','r1','a','accepted',1001),$event('d1','m1','r1','a','delivered',1002),
 $event('c1','m1','r1','a','click',1100),$event('c2','m1','r1','a','click',1105),$event('r1','m1','r1','a','reply',1110),
 $event('s2','m2','r2','b','sent',1000),$event('a2','m2','r2','b','accepted',1001),$event('b2','m2','r2','b','hard_bounce',1002),
 $event('b3','m2','r2','b','soft_bounce',1003),$event('u2','m2','r2','b','unsubscribe',1010),
 $event('d3','m3','r3','b','delivered',1000), // no accepted receipt; do not infer
 $event('c3','m3','r3','b','click',1010)
);
$events[]=$events[3]; // exact repeated provider receipt
$paid=$order('order-1','r1',1150);$paid['coupon_id']='coupon-fiction';$paid['coupon_discount_cents']=1000;$paid['coupon_verified']=true;
$orders=array($paid,$paid,$order('order-2','r3',2000),$order('order-3','r4',1200));
$r=SparkSprint_Email_Campaign_Reporting::summarize($events,$orders,$config);
$assert($r['ok'] && $r['mode']==='synthetic','Synthetic report never mislabeled live');
$s=$r['summary'];
$assert($s['deduplicated_receipts']===1&&$s['deduplicated_paid_orders']===1,'Repeated receipt/order IDs deduplicated');
$assert($s['events']['click']['receipts']===3&&$s['events']['click']['unique_messages']===2&&$s['events']['click']['unique_recipients']===2,'Separate unique clicks from deduplicated receipts');
$assert($s['events']['sent']['unique_messages']===2&&$s['events']['delivered']['unique_messages']===2,'Observed sent and delivered counts remain separate');
$assert($s['funnel']['accepted_to_delivered']['basis_points']===5000,'No inferred accepted receipt from delivery');
$assert($s['funnel']['sent_to_bounce']['basis_points']===5000&&$s['events']['bounce']['unique_messages']===1&&$s['events']['bounce']['receipts']===2,'Hard and soft bounce same message counted once in bounce rate and aggregate');
$assert($s['events']['reply']['unique_recipients']===1&&$s['events']['unsubscribe']['unique_recipients']===1,'Reply and unsubscribe separately measured');
$assert($s['attributed_orders']===1&&$s['unattributed_paid_orders']===2&&$s['coupon_orders']===1,'Only paid eligible last-click order attributed; old and absent clicks excluded');
$assert($s['net_revenue_cents']===8000&&$s['gross_contribution_cents']===4000&&$s['roi']['basis_points']===40000,'Discount not double subtracted; contribution and ROI from explicit actual costs');
$assert($r['variants']['a']['attributed_orders']===1&&$r['variants']['b']['attributed_orders']===0&&$r['experiment_comparison_eligible']===false,'A/B breakdown never claims winner/significance');
$bad=$events;$bad[0]['provenance']='verified';
$assert(!SparkSprint_Email_Campaign_Reporting::summarize($bad,$orders,$config)['ok'],'Mixed provenance blocked');
$bad=$events;$bad[0]['recipient_key']='person@example.test';
$assert(!SparkSprint_Email_Campaign_Reporting::summarize($bad,$orders,$config)['ok'],'Raw email identifier refused');
$bad=$events;$conflict=$bad[0];$conflict['type']='reply';$bad[]=$conflict;
$assert(!SparkSprint_Email_Campaign_Reporting::summarize($bad,$orders,$config)['ok'],'Conflicting duplicate receipt refused');
$bad=$events;$conflict=$bad[0];$conflict['event_id']='different';$conflict['variant_id']='b';$bad[]=$conflict;
$assert(!SparkSprint_Email_Campaign_Reporting::summarize($bad,$orders,$config)['ok'],'Conflicting message variant refused');
$bad=$orders;$bad[0]['coupon_verified']=false;
$assert(!SparkSprint_Email_Campaign_Reporting::summarize($events,$bad,$config)['ok'],'Coupon redemption requires evidence');
$bad=$orders;$bad[0]['status']='pending';
$assert(!SparkSprint_Email_Campaign_Reporting::summarize($events,$bad,$config)['ok'],'Unpaid order refused');
$bad=$orders;$bad[1]['net_paid_cents']=5000;
$assert(!SparkSprint_Email_Campaign_Reporting::summarize($events,$bad,$config)['ok'],'Conflicting repeated order refused');
$bad=$orders;$bad[0]['currency']='USD';
$assert(!SparkSprint_Email_Campaign_Reporting::summarize($events,$bad,$config)['ok'],'Mixed currency refused');
$scanner=$event('scanner','m3','r3','b','click',1900);$scanner['origin']='link_scanner';
$signals=$events;$signals[]=$scanner;
$r2=SparkSprint_Email_Campaign_Reporting::summarize($signals,array($order('scanner-order','r3',2000)),$config);
$assert($r2['ok']&&$r2['summary']['events']['click']['known_automated_signal_receipts']===1&&$r2['summary']['unattributed_paid_orders']===1,'Known scanner click counted as signal but not a revenue attribution candidate');
$bad=$events;$bad[3]['origin']='recipient_confirmed';
$assert(!SparkSprint_Email_Campaign_Reporting::summarize($bad,$orders,$config)['ok'],'Campaign tracking receipt cannot establish recipient intent');
$unknown=$paid;unset($unknown['direct_cost_cents']);
$r2=SparkSprint_Email_Campaign_Reporting::summarize($events,array($unknown),$config);
$assert($r2['summary']['gross_contribution_cents']===null&&$r2['summary']['roi']===null,'Unknown direct cost means unknown contribution/ROI');
$config2=$config;unset($config2['campaign_cost_cents']);
$r2=SparkSprint_Email_Campaign_Reporting::summarize($events,array($paid),$config2);
$assert($r2['summary']['gross_contribution_cents']===null,'Unknown campaign cost means unknown contribution');
$r2=SparkSprint_Email_Campaign_Reporting::summarize(array(),array(),$config);
$assert($r2['summary']['funnel']['sent_to_accepted']['basis_points']===null,'No denominator does not imply zero percent');
$overlap=$events;$overlap[]=$event('tie','m4','r1','b','click',1105);
$r2=SparkSprint_Email_Campaign_Reporting::summarize($overlap,array($paid),$config);
$assert($r2['summary']['attributed_orders']===0&&$r2['cross_variant_recipient_count']===1,'Conflicting latest timestamp variant not arbitrarily selected');
$config2=$config;$config2['mode']='verified';$ver_events=$events;$ver_orders=$orders;
foreach($ver_events as &$e){$e['provenance']='verified';$e['verified']=true;}unset($e);
foreach($ver_orders as &$o){$o['provenance']='verified';$o['verified']=true;}unset($o);
$assert(SparkSprint_Email_Campaign_Reporting::summarize($ver_events,$ver_orders,$config2)['ok'],'Verified evidence mode accepts explicit trust marker');
$ver_events[0]['verified']=false;
$assert(!SparkSprint_Email_Campaign_Reporting::summarize($ver_events,$ver_orders,$config2)['ok'],'Verified mode requires explicit trusted-adapter signal');
$draft=array('discount_type'=>'percentage','discount_value'=>1000,'currency'=>'CAD','starts_at'=>1000,'expires_at'=>2000,'max_total_uses'=>100,'max_uses_per_customer'=>1,'no_stack'=>true,'eligible_service_ids'=>array('service-web'),
'minimum_price_cents'=>59900,'maximum_direct_cost_cents'=>35000,'maximum_campaign_cost_per_sale_cents'=>1000,'minimum_contribution_cents'=>10000);
$c=SparkSprint_Email_Campaign_Reporting::validate_coupon_draft($draft,1000);
$assert($c['ok']&&$c['state']==='draft_only'&&$c['discount_at_minimum_price_cents']===5990&&$c['net_at_minimum_price_cents']===53910&&$c['contribution_at_minimum_price_cents']===17910,'10 percent off example, contribution safe, no actual issued coupon');
foreach(array('no_stack'=>false,'expires_at'=>999,'max_total_uses'=>0,'max_uses_per_customer'=>101,'discount_value'=>10000,'eligible_service_ids'=>array(),'minimum_contribution_cents'=>20000) as $key=>$value){
 $bad=$draft;$bad[$key]=$value;
 $assert(!SparkSprint_Email_Campaign_Reporting::validate_coupon_draft($bad,1000)['ok'],'Invalid coupon condition rejected: '.$key);
}
$fixed=$draft;$fixed['discount_type']='fixed';$fixed['discount_value']=5000;
$assert(SparkSprint_Email_Campaign_Reporting::validate_coupon_draft($fixed,1000)['discount_at_minimum_price_cents']===5000,'Fixed discount draft supported');
$extra=$draft;$extra['coupon_code']='should-not-issue';
$assert(!SparkSprint_Email_Campaign_Reporting::validate_coupon_draft($extra,1000)['ok'],'Unexpected data / issuance field refused');
