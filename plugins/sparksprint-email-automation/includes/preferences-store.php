<?php
/**
 * Private, append-only consent preference ledger. No routes, recipient addresses,
 * external requests, mail, CRM writes or automatic grants.
 */
defined('ABSPATH') || exit;
final class SparkSprint_Email_Preferences_Store {
    const SCHEMA_VERSION = '1';
    const OPTION = 'sparksprint_email_preferences_schema';
    const MAX_EVENTS = 1000;

    public static function table() {
        global $wpdb;
        return $wpdb->prefix.'sparksprint_email_preferences';
    }
    public static function install($network_wide=false) {
        if ($network_wide && is_multisite()) return new WP_Error('preferences_multisite','Install preferences per site.');
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $table=self::table();
        $collation=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            lead_id bigint(20) unsigned NOT NULL,
            purpose varchar(56) NOT NULL,
            decision varchar(12) NOT NULL,
            evidence_kind varchar(24) NOT NULL,
            consent_version varchar(64) NOT NULL DEFAULT '',
            evidence_at datetime NOT NULL,
            recorded_at datetime NOT NULL,
            actor_id bigint(20) unsigned NOT NULL,
            evidence_digest char(64) NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY evidence_digest (evidence_digest),
            KEY lead_id (lead_id,id)
        ) {$collation};");
        $exists=$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)));
        if ($wpdb->last_error!==''||$exists!==$table) return new WP_Error('preferences_schema','Preference ledger unavailable.');
        // dbDelta may partially succeed. Verify every required column and the
        // evidence uniqueness invariant before declaring the schema ready.
        $columns=$wpdb->get_col($wpdb->prepare('SHOW COLUMNS FROM %i',$table));
        if ($wpdb->last_error!==''||!is_array($columns)||array_diff(array('id','lead_id','purpose','decision','evidence_kind','consent_version','evidence_at','recorded_at','actor_id','evidence_digest'),$columns))
            return new WP_Error('preferences_schema','Preference ledger schema incomplete.');
        $indexes=$wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i',$table),ARRAY_A);
        if ($wpdb->last_error!==''||!is_array($indexes)) return new WP_Error('preferences_schema','Preference ledger indexes unavailable.');
        $unique=array();
        foreach ($indexes as $index) if ($index['Key_name']==='evidence_digest') $unique[]=$index;
        if (count($unique)!==1||(string)$unique[0]['Non_unique']!=='0'||$unique[0]['Column_name']!=='evidence_digest'||$unique[0]['Sub_part']!==null)
            return new WP_Error('preferences_schema','Preference evidence uniqueness unavailable.');
        update_option(self::OPTION,self::SCHEMA_VERSION,false);
        return true;
    }
    private static function purpose($value) {
        return is_string($value)&&preg_match('/^(marketing|inquiry_reply|marketing:[a-z0-9][a-z0-9_-]{0,39})$/D',$value)===1;
    }
    private static function version($value) {
        return is_string($value)&&preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/D',$value)===1;
    }
    private static function stamp($value,$now) {
        if (!is_int($now)||$now<1||!is_string($value)||preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$value)!==1) return false;
        $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new DateTimeZone('UTC'));
        return $date&&$date->format('Y-m-d H:i:s')===$value&&$date->getTimestamp()>0&&$date->getTimestamp()<=$now;
    }
    private static function digest($lead_id,$purpose,$decision,$kind,$version,$at,$actor=0,$recorded='') {
        return hash('sha256',json_encode(array($lead_id,$purpose,$decision,$kind,$version,$at,$actor,$recorded)));
    }
    public static function crm_evidence($id,$crm,$purpose,$version,$now) {
        if (!is_int($id)||$id<1||!is_array($crm)||($crm['id']??null)!==$id||
            !in_array($purpose,array('marketing','inquiry_reply'),true)||!self::version($version)||
            ($crm['optout']??null)!==0||($crm['consent_version']??null)!==$version||
            !self::stamp($crm['consent_at']??null,$now)||($crm[$purpose==='marketing'?'marketing':'reply_consent']??null)!==1)
            return new WP_Error('preferences_no_evidence','No current affirmative CRM evidence for this purpose.');
        $at=$crm['consent_at'];
        return array('purpose'=>$purpose,'consent_version'=>$version,'evidence_at'=>$at,
            'evidence_digest'=>self::digest($id,$purpose,'grant','crm_explicit',$version,$at));
    }
    private static function event_valid($id,$event,$now) {
        if (!is_array($event)||($event['lead_id']??null)!==$id||!is_int($event['id']??null)||$event['id']<1||
            !is_int($event['actor_id']??null)||$event['actor_id']<1||!self::stamp($event['recorded_at']??null,$now)||
            !self::stamp($event['evidence_at']??null,$now)||$event['evidence_at']>$event['recorded_at']) return false;
        $purpose=$event['purpose']??null;$decision=$event['decision']??null;$kind=$event['evidence_kind']??null;
        $version=$event['consent_version']??null;$at=$event['evidence_at'];
        if ($decision==='grant') {
            if (!in_array($purpose,array('marketing','inquiry_reply'),true)||$kind!=='crm_explicit'||!self::version($version)) return false;
            $digest=self::digest($id,$purpose,$decision,$kind,$version,$at);
        } elseif ($decision==='revoke') {
            if (($purpose!=='global'&&!self::purpose($purpose))||!in_array($kind,array('withdrawal','complaint','conservative'),true)||
                $version!==''||$at!==$event['recorded_at']) return false;
            $digest=self::digest($id,$purpose,$decision,$kind,$version,$at,$event['actor_id'],$event['recorded_at']);
        } else return false;
        return is_string($event['evidence_digest']??null)&&hash_equals($digest,$event['evidence_digest']);
    }
    /** Current evidence only; no cross-purpose borrowing or clearing of global optout. */
    public static function reconcile($id,$events,$crm,$suppression,$purpose,$version,$now) {
        if (!is_int($id)||$id<1||!is_array($events)||count($events)>self::MAX_EVENTS||!self::purpose($purpose)||
            !self::version($version)||!is_int($now)||$now<1||!is_array($crm)||($crm['id']??null)!==$id)
            return new WP_Error('preferences_invalid','Cannot verify preference record.');
        $result=array('id'=>$id,'marketing'=>0,'reply_consent'=>0,'consent_version'=>'','consent_at'=>'',
            'optout'=>($crm['optout']??null)===0?0:1,'suppressed'=>$suppression!==false,'purposes'=>array());
        $seen=array();$grants=array();$revoked=array();
        foreach ($events as $event) {
            if (!self::event_valid($id,$event,$now)||isset($seen[$event['id']]))
                return new WP_Error('preferences_invalid_event','Preference ledger has unverified event evidence.');
            $seen[$event['id']]=true;
            $key=$event['purpose'];
            if ($event['decision']==='revoke') {
                if ($key==='global') $result['optout']=1;
                if (!isset($revoked[$key])||$revoked[$key]<$event['evidence_at']) $revoked[$key]=$event['evidence_at'];
            } elseif (!isset($grants[$key])||$grants[$key]['evidence_at']<$event['evidence_at']) $grants[$key]=$event;
        }
        if ($result['optout']!==0||$result['suppressed']) return $result;
        // A topic grant must come from an explicit topic-aware evidence source. CRM
        // currently records no topic evidence, so we never infer or activate one.
        if (!in_array($purpose,array('marketing','inquiry_reply'),true)) return $result;
        $evidence=self::crm_evidence($id,$crm,$purpose,$version,$now);
        $grant=$grants[$purpose]??null;
        if (is_wp_error($evidence)||!$grant||$grant['evidence_digest']!==$evidence['evidence_digest']||
            (isset($revoked[$purpose])&&$revoked[$purpose]>=$grant['evidence_at'])) return $result;
        $result[$purpose==='marketing'?'marketing':'reply_consent']=1;
        $result['consent_version']=$version;
        $result['consent_at']=$grant['evidence_at'];
        return $result;
    }
    private static function ready() { return get_option(self::OPTION,'')===self::SCHEMA_VERSION; }
    private static function live_version($version) {
        return defined('SparkSprint_Leads::CONSENT_VERSION')&&self::version($version)&&$version===SparkSprint_Leads::CONSENT_VERSION;
    }
    private static function crm($id) {
        if (!is_int($id)||$id<1||!class_exists('SparkSprint_Leads')||!is_callable(array('SparkSprint_Leads','table')))
            return new WP_Error('preferences_crm','CRM preference evidence unavailable.');
        global $wpdb;
        $row=$wpdb->get_row($wpdb->prepare('SELECT id,marketing_consent,reply_consent,consent_version,consent_at,opted_out FROM %i WHERE id=%d',SparkSprint_Leads::table(),$id),ARRAY_A);
        if ($wpdb->last_error!==''||!is_array($row)||(string)$row['id']!==(string)$id)
            return new WP_Error('preferences_crm','CRM preference evidence unavailable.');
        return array('id'=>$id,'marketing'=>$row['marketing_consent']===null?null:(int)$row['marketing_consent'],
            'reply_consent'=>$row['reply_consent']===null?null:(int)$row['reply_consent'],
            'consent_version'=>$row['consent_version'],'consent_at'=>$row['consent_at'],
            'optout'=>$row['opted_out']===null?null:(int)$row['opted_out']);
    }
    // Read the registered notification suppression store without relying on a cached
    // empty get_posts() result. Missing registration, query error, or malformed
    // result is unknown and therefore blocked.
    private static function suppression($id) {
        if (!class_exists('SparkSprint_Notifications')||!defined('SparkSprint_Notifications::SUPPRESS')||
            !post_type_exists(SparkSprint_Notifications::SUPPRESS)) return null;
        global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare(
            'SELECT p.ID FROM %i p INNER JOIN %i r ON r.post_id=p.ID INNER JOIN %i c ON c.post_id=p.ID WHERE p.post_type=%s AND p.post_status=%s AND r.meta_key=%s AND r.meta_value=%s AND c.meta_key=%s AND c.meta_value IN (%s,%s) LIMIT 1',
            $wpdb->posts,$wpdb->postmeta,$wpdb->postmeta,SparkSprint_Notifications::SUPPRESS,'private','_ssn_reference','lead-'.$id,'_ssn_channel','email','all'),ARRAY_A);
        if ($wpdb->last_error!==''||!is_array($rows)) return null;
        return count($rows)>0;
    }
    private static function events($id) {
        global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare('SELECT id,lead_id,purpose,decision,evidence_kind,consent_version,evidence_at,recorded_at,actor_id,evidence_digest FROM %i WHERE lead_id=%d ORDER BY id ASC LIMIT %d',self::table(),$id,self::MAX_EVENTS+1),ARRAY_A);
        if ($wpdb->last_error!==''||!is_array($rows)||count($rows)>self::MAX_EVENTS)
            return new WP_Error('preferences_read','Preference ledger could not be verified.');
        foreach ($rows as &$row) foreach (array('id','lead_id','actor_id') as $key) $row[$key]=(int)$row[$key];
        unset($row);
        return $rows;
    }
    public static function verified_crm_evidence($id,$purpose,$version,$now) {
        if (!current_user_can('manage_options')||!self::ready()||!self::live_version($version)) return new WP_Error('preferences_forbidden','Preference ledger or current consent version unavailable.');
        $crm=self::crm($id);
        if (is_wp_error($crm)) return $crm;
        return self::crm_evidence($id,$crm,$purpose,$version,$now);
    }
    public static function append_verified_crm_grant($id,$purpose,$version,$evidence_digest) {
        $evidence=self::verified_crm_evidence($id,$purpose,$version,time());
        if (is_wp_error($evidence)) return $evidence;
        if (!is_string($evidence_digest)||!hash_equals($evidence['evidence_digest'],$evidence_digest))
            return new WP_Error('preferences_evidence','Review the exact current affirmative CRM evidence.');
        $snapshot=self::read_snapshot($id,$purpose,$version,time());
        if (is_wp_error($snapshot)||$snapshot['optout']!==0||$snapshot['suppressed']!==false)
            return new WP_Error('preferences_suppressed','Global opt-out or suppression must not be overridden.');
        // Digest is unique by original evidence, not insertion time. A replay cannot
        // renew old consent, and read-time revocations win on equal timestamps.
        return self::append(array('lead_id'=>$id,'purpose'=>$purpose,'decision'=>'grant','evidence_kind'=>'crm_explicit',
            'consent_version'=>$version,'evidence_at'=>$evidence['evidence_at'],'recorded_at'=>gmdate('Y-m-d H:i:s'),
            'actor_id'=>get_current_user_id(),'evidence_digest'=>$evidence_digest));
    }
    public static function append_revocation($id,$purpose,$reason) {
        if (!current_user_can('manage_options')||!self::ready()||($purpose!=='global'&&!self::purpose($purpose))||
            !in_array($reason,array('withdrawal','complaint','conservative'),true)) return new WP_Error('preferences_forbidden','Invalid preference change.');
        $crm=self::crm($id);
        if (is_wp_error($crm)) return $crm;
        $at=gmdate('Y-m-d H:i:s');$actor=get_current_user_id();
        return self::append(array('lead_id'=>$id,'purpose'=>$purpose,'decision'=>'revoke','evidence_kind'=>$reason,
            'consent_version'=>'','evidence_at'=>$at,'recorded_at'=>$at,'actor_id'=>$actor,
            'evidence_digest'=>self::digest($id,$purpose,'revoke',$reason,'',$at,$actor,$at)));
    }
    private static function append($data) {
        global $wpdb;
        if (($data['actor_id']??0)<1) return new WP_Error('preferences_forbidden','Authenticated reviewer required.');
        $old=$wpdb->suppress_errors(true);
        $ok=$wpdb->insert(self::table(),$data,array('%d','%s','%s','%s','%s','%s','%s','%d','%s'));
        $wpdb->suppress_errors($old);
        if ($ok===1) return array('status'=>'recorded','id'=>(int)$wpdb->insert_id);
        $existing=$wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE evidence_digest=%s',self::table(),$data['evidence_digest']));
        if ($wpdb->last_error===''&&$existing) return array('status'=>'already_recorded','id'=>(int)$existing);
        return new WP_Error('preferences_storage','Preference ledger write failed.');
    }
    public static function read_snapshot($id,$purpose,$version,$now) {
        if (!current_user_can('manage_options')||!self::ready()||!self::live_version($version)) return new WP_Error('preferences_forbidden','Preference ledger or current consent version unavailable.');
        $crm=self::crm($id);
        if (is_wp_error($crm)) return $crm;
        $events=self::events($id);
        if (is_wp_error($events)) return $events;
        return self::reconcile($id,$events,$crm,self::suppression($id),$purpose,$version,$now);
    }
}
