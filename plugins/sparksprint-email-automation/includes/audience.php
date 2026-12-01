<?php
/**
 * Pure audience preview, segment validation and purpose-specific consent gate.
 *
 * No storage, recipient addresses, network, sending or consent mutation. All record
 * adapters must supply current, authoritative suppression and consent snapshots.
 */
defined('ABSPATH') || exit;

final class SparkSprint_Email_Audience {
    const MAX_RECORDS = 1000;
    const MAX_LIMIT = 200;
    const MAX_DEPTH = 4;
    const MAX_RULES = 30;
    const MAX_TAGS = 32;

    public static function stages() {
        return array('New','Qualified','Contacted','Interested','Appointment Booked','Proposal Sent','Negotiation','Won','Lost');
    }

    private static function purpose_valid($purpose) {
        return is_string($purpose) && preg_match('/^(marketing|inquiry_reply|marketing:[a-z0-9][a-z0-9_-]{0,39})$/D',$purpose) === 1;
    }

    // Accept a normalized label, not an address, URL, arbitrary expression or executable operator.
    private static function label_valid($value,$max) {
        return is_string($value) && strlen($value)>0 && strlen($value)<=$max
            && trim($value)===$value && preg_match('/^[A-Za-z0-9][A-Za-z0-9 _.-]*$/D',$value)===1;
    }

    private static function keys_exact($value,$expected) {
        if (!is_array($value)||count($value)!==count($expected)) return false;
        foreach ($expected as $key) if (!array_key_exists($key,$value)) return false;
        return true;
    }

    private static function group($group,$depth,&$remaining) {
        if ($depth>self::MAX_DEPTH || !self::keys_exact($group,array('op','rules'))
            || !in_array($group['op'],array('all','any'),true) || !is_array($group['rules'])
            || array_values($group['rules'])!==$group['rules'])
            return new WP_Error('invalid_segment_group','Invalid or excessively nested segment group.');
        if (!$group['rules'] && ($depth!==1||$group['op']!=='all'))
            return new WP_Error('empty_segment_group','Only the top-level All group may be empty.');
        $result=array('op'=>$group['op'],'rules'=>array());
        foreach ($group['rules'] as $rule) {
            if (--$remaining<0) return new WP_Error('segment_rule_limit','Segment has too many rules.');
            if (is_array($rule)&&array_key_exists('op',$rule)) {
                $child=self::group($rule,$depth+1,$remaining);
                if (is_wp_error($child)) return $child;
                $result['rules'][]=$child;
                continue;
            }
            if (!self::keys_exact($rule,array('field','operator','value'))
                || !in_array($rule['field'],array('stage','source','tag'),true)
                || !in_array($rule['operator'],array('is','is_not'),true))
                return new WP_Error('invalid_segment_rule','Unknown segment field or operator.');
            $value=$rule['value'];
            if ($rule['field']==='stage' ? !in_array($value,self::stages(),true) : !self::label_valid($value,$rule['field']==='tag'?48:30))
                return new WP_Error('invalid_segment_value','Invalid CRM stage, source or tag.');
            $result['rules'][]=array('field'=>$rule['field'],'operator'=>$rule['operator'],'value'=>$value);
        }
        return $result;
    }

    /** Segment purpose and rules are explicit. Empty top-level AND = all otherwise eligible records. */
    public static function normalize_segment($segment) {
        if (!self::keys_exact($segment,array('purpose','rules')) || !self::purpose_valid($segment['purpose']))
            return new WP_Error('invalid_segment','Choose a known audience purpose and bounded rule group.');
        $budget=self::MAX_RULES;
        $rules=self::group($segment['rules'],1,$budget);
        if (is_wp_error($rules)) return $rules;
        return array('purpose'=>$segment['purpose'],'rules'=>$rules);
    }

    private static function timestamp_valid($input,$now) {
        if (!is_int($now)||$now<1||!is_string($input)||!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$input)) return false;
        $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$input,new DateTimeZone('UTC'));
        return $date && $date->format('Y-m-d H:i:s')===$input && $date->getTimestamp()>0 && $date->getTimestamp()<=$now;
    }

    private static function version_valid($version) {
        return is_string($version) && strlen($version)<=64 && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]*$/D',$version)===1;
    }

    private static function allowed_record_keys($record) {
        if (!is_array($record)) return false;
        $allowed=array('id','stage','source','tags','marketing','reply_consent','consent_version','consent_at','optout','suppressed','purposes','sample');
        foreach (array_keys($record) as $key) if (!in_array($key,$allowed,true)) return false;
        return true;
    }

    /** Purpose-specific, express, versioned evidence only. Missing suppression is NOT permission. */
    public static function eligible($record,$purpose,$consent_version,$now_utc) {
        if (!self::allowed_record_keys($record)||!self::purpose_valid($purpose)||!self::version_valid($consent_version)
            || !is_int($record['id']??null)||$record['id']<1
            || ($record['optout']??null)!==0||($record['suppressed']??null)!==false
            || ($record['consent_version']??null)!==$consent_version
            || !self::timestamp_valid($record['consent_at']??null,$now_utc)) return false;
        // Inquiry replies are not marketing consent. A generic marketing opt-in cannot
        // authorize a separately scoped topic if its preference is missing/withdrawn.
        if ($purpose==='inquiry_reply') return ($record['reply_consent']??null)===1;
        if (($record['marketing']??null)!==1) return false;
        if ($purpose==='marketing') return true;
        $preferences=$record['purposes']??null;
        if (!is_array($preferences)||count($preferences)>self::MAX_TAGS) return false;
        $preference=$preferences[$purpose]??null;
        return self::keys_exact($preference,array('granted','consent_version','consent_at'))
            && $preference['granted']===1
            && $preference['consent_version']===$consent_version
            && self::timestamp_valid($preference['consent_at'],$now_utc);
    }

    private static function record_valid($record) {
        if (!is_array($record)||!is_int($record['id']??null)||$record['id']<1
            || !in_array($record['stage']??null,self::stages(),true)
            || !self::label_valid($record['source']??null,30)
            || !isset($record['tags'])||!is_array($record['tags'])||array_values($record['tags'])!==$record['tags']
            || count($record['tags'])>self::MAX_TAGS) return false;
        // Reject accidental extra identifiers or unreviewed personal fields in the audience adapter.
        if (!self::allowed_record_keys($record)) return false;
        foreach ($record['tags'] as $tag) if (!self::label_valid($tag,48)) return false;
        return true;
    }

    private static function matches_group($record,$group) {
        $all=$group['op']==='all';
        foreach ($group['rules'] as $rule) {
            if (isset($rule['op'])) $matches=self::matches_group($record,$rule);
            else {
                $matches=$rule['field']==='tag'
                    ? in_array($rule['value'],$record['tags'],true)
                    : $record[$rule['field']]===$rule['value'];
                if ($rule['operator']==='is_not') $matches=!$matches;
            }
            if ($all&&!$matches) return false;
            if (!$all&&$matches) return true;
        }
        return $all;
    }

    /**
     * Deterministic, bounded preview returning internal integer IDs only.
     * Reject oversize inputs or ambiguous duplicate identities; malformed data is excluded.
     * Matches must already be eligible independently of AND/OR/negative rules.
     * Counters describe only the supplied snapshot, not the entire CRM.
     */
    public static function preview($records,$segment,$consent_version,$now_utc,$limit=100) {
        $normalized=self::normalize_segment($segment);
        if (is_wp_error($normalized)) return $normalized;
        if (!is_array($records)||count($records)>self::MAX_RECORDS||!is_int($limit)||$limit<1||$limit>self::MAX_LIMIT
            || !self::version_valid($consent_version)||!is_int($now_utc)||$now_utc<1)
            return new WP_Error('invalid_preview','Audience preview requires a bounded record snapshot, UTC instant and consent version.');
        $seen=array(); $matched=array(); $eligible=0; $blocked=0; $invalid=0;
        foreach ($records as $record) {
            $id=is_array($record)?($record['id']??null):null;
            if (is_int($id)&&$id>0) {
                if (isset($seen[$id])) return new WP_Error('duplicate_record','Duplicate CRM identity in audience snapshot; review before preview.');
                $seen[$id]=true;
            }
            if (!self::record_valid($record)) { $invalid++; continue; }
            if (!self::eligible($record,$normalized['purpose'],$consent_version,$now_utc)) { $blocked++; continue; }
            $eligible++;
            if (self::matches_group($record,$normalized['rules'])) $matched[]=$id;
        }
        sort($matched,SORT_NUMERIC);
        $ids=array_slice($matched,0,$limit);
        return array('status'=>'preview_only','purpose'=>$normalized['purpose'],
            'total_input'=>count($records),'eligible'=>$eligible,'blocked'=>$blocked,'invalid'=>$invalid,
            'matched'=>count($matched),'returned'=>count($ids),'truncated'=>count($matched)>count($ids),'matched_ids'=>$ids);
    }
}
