<?php
/**
 * Offline evaluator for a single scoped campaign/message/opaque recipient.
 *
 * Input verification and measurement coverage must be supplied by a trusted
 * first-party or authenticated provider adapter; this evaluator cannot verify
 * signatures, attribution, identity, consent or paid orders by itself. It
 * contains no tracking endpoint, pixel, delivery call, storage, or automation.
 */
defined('ABSPATH') || exit;

final class SparkSprint_Email_Engagement_Timeline {
    const MAX_EVENTS=2000;
    const MAX_WAIT=2592000;
    const MAX_TIME=4102444800;
    const TYPES=array('sent','accepted','delivered','soft_bounce','hard_bounce','open','click','reply','action','conversion','unsubscribe','complaint');
    const SOURCES=array('provider','first_party');
    const ORIGINS=array('not_applicable','unknown','privacy_proxy','link_scanner','bot','recipient_confirmed');
    const COVERAGE_STATES=array('not_measured','unknown','partial','complete');
    private static function bad($error){return array('ok'=>false,'errors'=>array($error));}
    private static function opaque($value){return is_string($value)&&preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,79}$/D',$value);}
    private static function keys($record,$allowed){return is_array($record)&&count(array_diff(array_keys($record),$allowed))===0;}
    private static function bounded($value,$min,$max){return is_int($value)&&$value>=$min&&$value<=$max;}

    /**
     * Context:
     * campaign_id/message_id/recipient_key: opaque and exact; never email address.
     * mode: synthetic or verified. Verified mode additionally requires each row
     * to carry verified=true, supplied by an authenticated adapter.
     * observation_start/as_of: bounded epoch UTC; wait_seconds: 1..30 days.
     * consent_allowed: true only when trusted caller confirms current eligibility.
     * allowed_action_ids: explicitly reviewed first-party action IDs.
     * coverage: type => {state, from, through}. A declaration of complete
     * measurement covers the whole selected window when from <= start and
     * through >= as_of. Missing coverage = unknown. 'not_measured' is explicit.
     *
     * Event rows: campaign_id, message_id, recipient_key, source, source_id
     * (provider/first-party namespace), event_id, type, occurred_at, provenance,
     * verified (verified mode), optional origin; action/reply/conversion may
     * also carry recipient_verified, intent_verified and action_id. A provider
     * or a scanner can never become an explicit recipient-confirmed action.
     */
    public static function derive($rows,$context){
        if(PHP_INT_SIZE<8)return self::bad('64_bit_integer_runtime_required');
        if(!self::keys($context,array('campaign_id','message_id','recipient_key','mode','observation_start','as_of','wait_seconds','consent_allowed','allowed_action_ids','coverage')))return self::bad('invalid_context');
        foreach(array('campaign_id','message_id','recipient_key') as $k)if(!self::opaque($context[$k]??null))return self::bad('invalid_scope');
        $mode=$context['mode']??null;$start=$context['observation_start']??null;$end=$context['as_of']??null;$wait=$context['wait_seconds']??null;
        if(!in_array($mode,array('synthetic','verified'),true)||!self::bounded($start,1,self::MAX_TIME)||
            !self::bounded($end,$start,self::MAX_TIME)||!self::bounded($wait,1,self::MAX_WAIT)||
            !is_bool($context['consent_allowed']??null))return self::bad('invalid_observation_window_or_consent');
        $allow=$context['allowed_action_ids']??null;
        if(!is_array($allow)||count($allow)>100)return self::bad('invalid_action_scope');
        $allowed=array();
        foreach($allow as $action){if(!self::opaque($action)||isset($allowed[$action]))return self::bad('invalid_action_scope');$allowed[$action]=true;}
        $coverage=$context['coverage']??null;
        if(!is_array($coverage)||count(array_diff(array_keys($coverage),self::TYPES)))return self::bad('invalid_coverage');
        $measure=array();
        foreach(self::TYPES as $type){
            if(!isset($coverage[$type])){$measure[$type]='unknown';continue;}
            $claim=$coverage[$type];if(!is_array($claim))return self::bad('invalid_coverage_claim');$state=$claim['state']??null;
            if(!self::keys($claim,array('state','from','through'))||!in_array($state,self::COVERAGE_STATES,true))return self::bad('invalid_coverage_claim');
            if(in_array($state,array('complete','partial'),true)){
                if(!self::bounded($claim['from']??null,1,self::MAX_TIME)||!self::bounded($claim['through']??null,$claim['from']??0,self::MAX_TIME)||$claim['through']>$end)return self::bad('invalid_coverage_window');
                if($state==='complete'&&($claim['from']>$start||$claim['through']<$end))$state='partial';
            }elseif(array_key_exists('from',$claim)||array_key_exists('through',$claim))return self::bad('invalid_unmeasured_window');
            $measure[$type]=$state;
        }
        if(!is_array($rows)||count($rows)>self::MAX_EVENTS)return self::bad('invalid_event_bounds');
        $seen=array();$events=array();$observed=array();
        foreach($rows as $row){
            if(!self::keys($row,array('campaign_id','message_id','recipient_key','source','source_id','event_id','type','occurred_at','provenance','verified','origin','recipient_verified','intent_verified','action_id'))||
                ($row['campaign_id']??null)!==$context['campaign_id']||($row['message_id']??null)!==$context['message_id']||($row['recipient_key']??null)!==$context['recipient_key']||
                ($row['provenance']??null)!==$mode||($mode==='verified'&&($row['verified']??null)!==true))return self::bad('invalid_event_scope_or_provenance');
            foreach(array('source_id','event_id') as $k)if(!self::opaque($row[$k]??null))return self::bad('invalid_event_identifier');
            $type=$row['type']??null;$source=$row['source']??null;$time=$row['occurred_at']??null;
            if(!in_array($type,self::TYPES,true)||!in_array($source,self::SOURCES,true)||!self::bounded($time,$start,$end))return self::bad('invalid_event_type_source_or_time');
            $is_signal=in_array($type,array('open','click','reply'),true);
            $origin=$row['origin']??($is_signal?'unknown':'not_applicable');
            if(!in_array($origin,self::ORIGINS,true)||
                (!$is_signal&&!in_array($type,array('action','conversion'),true)&&$origin!=='not_applicable'))return self::bad('invalid_signal_origin');
            // A tracking pixel, redirect and inbound mail receipt are not proof of
            // reading or authentic action. Recipient intent requires a separate
            // explicit first-party action, identity + intent checked by adapter.
            $candidate=in_array($type,array('action','conversion','reply'),true)&&$source==='first_party'&&$origin==='recipient_confirmed'&&
                ($row['recipient_verified']??false)===true&&($row['intent_verified']??false)===true;
            $action_id=$row['action_id']??null;
            if($action_id!==null&&(!self::opaque($action_id)||!isset($allowed[$action_id])))return self::bad('unapproved_action_id');
            if(in_array($type,array('action','conversion'),true)&&(!$candidate||$action_id===null))return self::bad('unverified_action_or_conversion');
            if($type==='reply'&&$action_id!==null&&!$candidate)return self::bad('unverified_reply_action');
            if(!in_array($type,array('action','conversion','reply'),true)&&($action_id!==null||array_key_exists('recipient_verified',$row)||array_key_exists('intent_verified',$row)))return self::bad('unexpected_action_claim');
            if($type==='open'||$type==='click'){$candidate=false;}
            if($origin==='recipient_confirmed'&&($source==='provider'||!in_array($type,array('reply','action','conversion'),true)||!$candidate))return self::bad('signal_cannot_confirm_recipient_intent');
            if($measure[$type]==='not_measured')return self::bad('event_conflicts_with_not_measured');
            $key=json_encode(array($source,$row['source_id'],$row['event_id']));
            $event=array('type'=>$type,'occurred_at'=>$time,'source'=>$source,'origin'=>$origin,'confirmed_recipient_intent'=>$candidate,'action_id'=>$action_id);
            if(isset($seen[$key])){if($seen[$key]!==$event)return self::bad('conflicting_receipt_id');continue;}
            $seen[$key]=$event;$events[$key]=$event;$observed[$type]=true;
        }
        // Tie-break by receipt key deterministically; output no provider receipt,
        // recipient, or message IDs, never addresses, bodies, URLs, user agent/IP.
        uksort($events,static function($a,$b)use($events){return ($events[$a]['occurred_at']<=>$events[$b]['occurred_at'])?:strcmp($a,$b);});
        $timeline=array_values($events);
        $states=array();
        foreach(self::TYPES as $type){
            $coverage_state=$measure[$type];
            $states[$type]=array('measurement'=>$coverage_state,'status'=>isset($observed[$type])?'observed':($coverage_state==='complete'?'not_observed':($coverage_state==='not_measured'?'not_measured':'unknown')));
        }
        $delivery='unknown';
        foreach(array('hard_bounce','soft_bounce','delivered','accepted','sent') as $type)if(isset($observed[$type])){$delivery=$type.'_observed';break;}
        if($delivery==='unknown'){
            $transport=array($measure['sent'],$measure['accepted'],$measure['delivered'],$measure['hard_bounce'],$measure['soft_bounce']);
            if(count(array_unique($transport))===1&&$transport[0]==='not_measured')$delivery='not_measured';
            elseif(count(array_unique($transport))===1&&$transport[0]==='complete')$delivery='not_observed';
        }
        $suppression=array();
        if(!$context['consent_allowed'])$suppression[]='consent_missing_or_withdrawn';
        foreach(array('unsubscribe','complaint','hard_bounce') as $type)if(isset($observed[$type]))$suppression[]=$type.'_observed';
        if(isset($observed['soft_bounce']))$suppression[]='soft_bounce_review_required';
        $delivered_at=null;$confirmed=array();$possible_response=false;
        foreach($timeline as $e){
            if($e['type']==='delivered'&&$delivered_at===null)$delivered_at=$e['occurred_at'];
            if($e['confirmed_recipient_intent']){
                $confirmed[]=$e;
            }elseif(in_array($e['type'],array('click','reply'),true)&&!in_array($e['origin'],array('privacy_proxy','link_scanner','bot'),true))$possible_response=true;
        }
        $response='unknown';
        if($suppression)$response='suppressed';
        elseif($confirmed)$response='confirmed_recipient_response_observed';
        elseif($possible_response)$response='unconfirmed_response_signal';
        elseif($delivered_at===null)$response='unknown_delivery';
        elseif($end-$delivered_at<$wait)$response='waiting';
        elseif($measure['reply']==='complete'&&$measure['click']==='complete'&&$measure['action']==='complete'&&$measure['conversion']==='complete')$response='no_response_observed';
        $branch_candidates=array();
        if(!$suppression){
            // Only explicit approved first-party actions can become a branch
            // candidate. Repeated action_id receipts do not trigger twice here.
            $actions=array();
            foreach($confirmed as $e){
                if($e['action_id']!==null&&!isset($actions[$e['action_id']])){
                    $actions[$e['action_id']]=true;
                    $branch_candidates[]=array('action_id'=>$e['action_id'],'type'=>$e['type'],'occurred_at'=>$e['occurred_at']);
                }
            }
        }
        return array('ok'=>true,'errors'=>array(),'mode'=>$mode,'states'=>$states,'timeline'=>$timeline,
            'deduplicated_receipts'=>count($rows)-count($seen),
            'delivery_status'=>$delivery,'delivery_bounce_conflict'=>isset($observed['delivered'])&&(isset($observed['hard_bounce'])||isset($observed['soft_bounce'])),
            'read_status'=>'unknown_not_proof_of_reading','response_status'=>$response,'ignored_status'=>'not_inferred',
            'response_wait_seconds'=>$wait,'delivered_at'=>$delivered_at,'suppressed'=>!empty($suppression),'suppression_reasons'=>$suppression,
            'reviewable_action_candidates'=>$mode==='verified'?$branch_candidates:array(),
            'synthetic_action_candidates'=>$mode==='synthetic'?$branch_candidates:array(),
            'consequential_actions_executed'=>false,
            'evidence_limitations'=>array('tracking_open_is_not_read_receipt','privacy_proxy_bot_or_scanner_signals_are_not_personal_actions',
                'provider_delivery_is_not_inbox_placement','complete_coverage_claim_requires_trusted_adapter','no_response_does_not_mean_ignored',
                'reviewable_actions_require_revalidation_authorization_and_persistent_idempotency_before_use'));
    }
}
