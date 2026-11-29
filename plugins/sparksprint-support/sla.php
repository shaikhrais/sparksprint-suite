<?php
defined('ABSPATH') || exit;

/** Local business-hours response target, immutable per newly opened conversation. */
final class SparkSprint_Support_SLA {
    const OPTION='ss_support_business_hours_v1';
    const ACTION='ss_support_save_sla';
    public static function boot() {
        add_action('admin_menu',array(__CLASS__,'menu'));
        add_action('admin_post_'.self::ACTION,array(__CLASS__,'save'));
    }
    public static function defaults() {
        return array('enabled'=>false,'timezone'=>'America/Toronto','days'=>array(1,2,3,4,5),
            'open'=>'09:00','close'=>'17:00','minutes'=>array('low'=>480,'normal'=>240,'high'=>120,'urgent'=>60));
    }
    private static function time_valid($t) {return is_string($t)&&preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$t)===1;}
    public static function normalize($value) {
        if(!is_array($value)||array_keys($value)!==array('enabled','timezone','days','open','close','minutes')
            ||!is_bool($value['enabled'])||!is_string($value['timezone'])||!in_array($value['timezone'],DateTimeZone::listIdentifiers(DateTimeZone::ALL),true)
            ||!is_array($value['days'])||count($value['days'])<1||count($value['days'])>7||!self::time_valid($value['open'])
            ||!self::time_valid($value['close'])||$value['open']>=$value['close']||!is_array($value['minutes'])
            ||array_keys($value['minutes'])!==array('low','normal','high','urgent')) return null;
        $days=$value['days'];
        foreach($days as $d) if(!is_int($d)||$d<1||$d>7) return null;
        sort($days,SORT_NUMERIC);
        if(array_values(array_unique($days))!==$days) return null;
        foreach($value['minutes'] as $minutes) if(!is_int($minutes)||$minutes<1||$minutes>10080) return null;
        $value['days']=$days;
        return $value;
    }
    public static function config() {
        return self::normalize(get_option(self::OPTION,self::defaults()));
    }
    public static function snapshot($priority) {
        $c=self::config();
        return $c&&$c['enabled']&&isset($c['minutes'][$priority])
            ?array('schedule'=>$c,'opening_priority'=>$priority,'target_minutes'=>$c['minutes'][$priority]):null;
    }
    public static function valid_snapshot($s) {
        return is_array($s)&&array_keys($s)===array('schedule','opening_priority','target_minutes')
            &&is_array($s['schedule'])&&self::normalize($s['schedule'])===$s['schedule']&&$s['schedule']['enabled']===true
            &&is_string($s['opening_priority'])&&isset($s['schedule']['minutes'][$s['opening_priority']])
            &&$s['target_minutes']===$s['schedule']['minutes'][$s['opening_priority']];
    }
    private static function utc_date($v) {
        if(!is_string($v)) return null;
        $d=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$v,new DateTimeZone('UTC'));
        return $d&&$d->format('Y-m-d H:i:s')===$v?$d:null;
    }
    /** Actual elapsed open-shift seconds. Holidays are not inferred. No fabricated timestamps. */
    public static function elapsed_business_seconds($start,$end,$schedule) {
        $a=self::utc_date($start);$b=self::utc_date($end);
        if(!$a||!$b||$a>$b||self::normalize($schedule)!==$schedule) return null;
        $tz=new DateTimeZone($schedule['timezone']);$local_a=$a->setTimezone($tz);$local_b=$b->setTimezone($tz);
        $day=$local_a->setTime(0,0,0);$last=$local_b->setTime(0,0,0);
        $seconds=0;$iterations=0;
        while($day<=$last) {
            if(++$iterations>3660) return null; // Historic calculation bound; no unverified guess.
            if(in_array((int)$day->format('N'),$schedule['days'],true)) {
                // Interpret schedule in its local timezone, including applicable UTC offsets.
                $open=new DateTimeImmutable($day->format('Y-m-d').' '.$schedule['open'].':00',$tz);
                $close=new DateTimeImmutable($day->format('Y-m-d').' '.$schedule['close'].':00',$tz);
                $lo=max($a->getTimestamp(),$open->getTimestamp());$hi=min($b->getTimestamp(),$close->getTimestamp());
                if($hi>$lo) $seconds+=$hi-$lo;
            }
            $day=$day->modify('+1 day');
        }
        return $seconds;
    }
    public static function indicator($record,$evidence,$now=null) {
        $snapshot=$record['sla']??null;
        if(!self::valid_snapshot($snapshot)) return null;
        $effective_end=$evidence['first_response']??$now??gmdate('Y-m-d H:i:s');
        $seconds=self::elapsed_business_seconds($evidence['created'],$effective_end,$snapshot['schedule']);
        return array('target_minutes'=>$snapshot['target_minutes'],'business_seconds'=>$seconds,
            'opening_priority'=>$snapshot['opening_priority'],'timezone'=>$snapshot['schedule']['timezone'],
            'received'=>$evidence['first_response']!==null,
            'state'=>$seconds===null?'unavailable':($seconds>$snapshot['target_minutes']*60?'exceeded':'within'));
    }
    public static function render($record,$evidence) {
        $i=self::indicator($record,$evidence);
        if(!$i) {echo '<p class="ss-support-target">No business-hour response target was captured when this ticket opened.</p>';return;}
        $label=$i['state']==='unavailable'?'Calculation unavailable':($i['state']==='exceeded'?'Target exceeded':'Within target');
        printf('<div class="ss-support-target"><strong>%s</strong><p>%d business-minute target at opening (%s priority, %s). %s.</p><p>Elapsed business time: %s. Local internal planning target only; no guarantee or external delivery receipt. Holidays are not automatically excluded.</p></div>',
            esc_html($label),$i['target_minutes'],esc_html(SparkSprint_Support::severity_options()[$i['opening_priority']]),esc_html($i['timezone']),
            esc_html($i['received']?'First support reply recorded':'Awaiting first support reply'),
            esc_html($i['business_seconds']===null?'Unavailable':number_format($i['business_seconds']/60,1).' minutes'));
    }
    public static function menu() {
        add_submenu_page('edit.php?post_type='.SparkSprint_Support::POST_TYPE,'Response targets','Response targets','manage_options','ss-support-sla',array(__CLASS__,'page'));
    }
    public static function page() {
        if(!current_user_can('manage_options')) return;
        $c=self::config();echo '<div class="wrap"><h1>Business-hour support response targets</h1><p>Internal planning targets, not contractual response guarantees. Settings apply only to new customer tickets. A status change is not a reply. Weekday schedule excludes non-working weekdays, not holidays. No external messages.</p>';
        if(!$c){echo '<p>Invalid stored settings. Saving valid settings replaces them for future tickets only.</p>';$c=self::defaults();}
        if(isset($_GET['ss_saved'])&&$_GET['ss_saved']==='1') echo '<p>Settings saved for future tickets.</p>';
        printf('<form action="%s" method="post"><input type="hidden" name="action" value="%s">',esc_url(admin_url('admin-post.php')),esc_attr(self::ACTION));wp_nonce_field(self::ACTION,'sla_nonce');
        printf('<p><label><input type="checkbox" name="enabled" value="1" %s> Enable internal targets</label></p>',checked($c['enabled'],true,false));
        echo '<p><label>Business timezone <select name="timezone">';
        foreach(DateTimeZone::listIdentifiers(DateTimeZone::ALL) as $z) printf('<option value="%s" %s>%s</option>',esc_attr($z),selected($c['timezone'],$z,false),esc_html($z));
        echo '</select></label></p><fieldset><legend>Working weekdays</legend>';
        foreach(array(1=>'Monday',2=>'Tuesday',3=>'Wednesday',4=>'Thursday',5=>'Friday',6=>'Saturday',7=>'Sunday') as $day=>$label)
            printf('<label><input type="checkbox" name="days[]" value="%d" %s> %s</label> ', $day,checked(in_array($day,$c['days'],true),true,false),esc_html($label));
        printf('</fieldset><p><label>Opening time <input type="time" name="open" value="%s" required></label> <label>Closing time <input type="time" name="close" value="%s" required></label></p>',esc_attr($c['open']),esc_attr($c['close']));
        foreach($c['minutes'] as $p=>$n) printf('<p><label>%s priority target (business minutes) <input type="number" min="1" max="10080" name="minutes[%s]" value="%d" required></label></p>',esc_html(SparkSprint_Support::severity_options()[$p]),esc_attr($p),$n);
        echo '<p><button class="button button-primary" type="submit">Save future response targets</button></p></form></div>';
    }
    public static function save() {
        if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!current_user_can('manage_options')||!isset($_POST['sla_nonce'])||!is_string($_POST['sla_nonce'])
            ||!wp_verify_nonce(wp_unslash($_POST['sla_nonce']),self::ACTION)) wp_die('Support target settings not saved.','',array('response'=>403));
        $input=wp_unslash($_POST);$days=array();$mins=array();
        foreach(is_array($input['days']??null)?$input['days']:array() as $d) {
            if(!is_string($d)||!preg_match('/^[1-7]$/D',$d)) wp_die('Invalid working day.','',array('response'=>400));
            $days[]=(int)$d;
        }
        foreach(array('low','normal','high','urgent') as $p) {
            $v=is_array($input['minutes']??null)?($input['minutes'][$p]??null):null;
            if(!is_string($v)||!preg_match('/^[1-9][0-9]{0,4}$/D',$v)) wp_die('Invalid response target.','',array('response'=>400));
            $mins[$p]=(int)$v;
        }
        $c=self::normalize(array('enabled'=>($input['enabled']??'')==='1','timezone'=>$input['timezone']??'','days'=>$days,
            'open'=>$input['open']??'','close'=>$input['close']??'','minutes'=>$mins));
        if(!$c) wp_die('Invalid business-hour schedule.','',array('response'=>400));
        update_option(self::OPTION,$c,false);
        if(self::config()!==$c) wp_die('Support settings could not be saved.','',array('response'=>500));
        wp_safe_redirect(admin_url('admin.php?page=ss-support-sla&ss_saved=1'),303);exit;
    }
}
