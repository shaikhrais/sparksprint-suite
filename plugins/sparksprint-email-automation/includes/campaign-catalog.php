<?php
/**
 * Curated B2B campaign draft catalog. Read-only, bounded, original copy.
 *
 * Catalog metadata is a planning checklist, not an executable trigger or a
 * sending authorization. A caller may copy draft subjects/bodies for editing,
 * but must not enroll recipients, issue coupons, or dispatch from this catalog.
 */
defined('ABSPATH') || exit;

final class SparkSprint_Email_Campaign_Catalog {
    const SCHEMA_VERSION = 1;
    const MAX_BYTES = 131072;
    const MAX_BLUEPRINTS = 40;
    const MAX_STEPS = 6;
    const MAX_DELAY_HOURS = 2160;
    const TOKENS = array(
        'first_name','last_name','business_name','approved_business_goal','approved_next_step',
        'account_manager','service_name','eligible_service','approved_discount','approved_coupon_code',
        'expiry_date','approved_offer_terms','renewal_date','approved_report_url','approved_checkout_url','unsubscribe_url'
    );

    public static function categories(): array {
        return array(
            'acquisition'=>'Lead acquisition and audits',
            'conversion'=>'Consultation and proposal conversion',
            'commerce'=>'Commerce and discounts',
            'onboarding'=>'Customer onboarding',
            'delivery'=>'Project delivery and ongoing support',
            'retention'=>'Customer retention and renewals',
            'growth'=>'Growth and partnerships',
            'education'=>'Education and newsletter'
        );
    }

    private static function exact($value,array $expected): bool {
        if (!is_array($value)||count($value)!==count($expected)) return false;
        foreach ($expected as $key) if (!array_key_exists($key,$value)) return false;
        return true;
    }

    private static function plain($value,int $max,bool $multiline=false): string {
        if (!is_string($value)||$value===''||strlen($value)>$max||trim($value)!==$value
            ||preg_match('//u',$value)!==1||preg_match($multiline?'/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/':'/[\x00-\x1F\x7F]/',$value)
            ||strpos($value,'<')!==false||strpos($value,'>')!==false) {
            throw new InvalidArgumentException('Invalid catalog text.');
        }
        return $value;
    }

    private static function placeholders(string $value): string {
        preg_match_all('/\{\{([a-z][a-z0-9_]{0,49})\}\}/',$value,$matches);
        foreach ($matches[1] as $token) {
            if (!in_array($token,self::TOKENS,true)) throw new InvalidArgumentException('Unknown draft placeholder.');
        }
        $remaining=preg_replace('/\{\{[a-z][a-z0-9_]{0,49}\}\}/','',$value);
        if (strpos($remaining,'{{')!==false||strpos($remaining,'}}')!==false) {
            throw new InvalidArgumentException('Malformed draft placeholder.');
        }
        return $value;
    }

    private static function text_list($value,int $max_count): array {
        if (!is_array($value)||array_values($value)!==$value||count($value)<1||count($value)>$max_count) {
            throw new InvalidArgumentException('Invalid catalog checklist.');
        }
        $out=array();
        foreach ($value as $entry) {
            $entry=self::plain($entry,200);
            if (strpos($entry,'{{')!==false||strpos($entry,'}}')!==false||in_array($entry,$out,true)) {
                throw new InvalidArgumentException('Invalid or duplicate checklist entry.');
            }
            $out[]=$entry;
        }
        return $out;
    }

    /**
     * Validates the document and returns normalized blueprint records.
     * Throws InvalidArgumentException on unknown fields, invalid metadata,
     * limits, executable-looking data, or malformed draft placeholders.
     */
    public static function validate(array $document): array {
        if (!self::exact($document,array('schema_version','status','blueprints'))
            ||$document['schema_version']!==self::SCHEMA_VERSION||$document['status']!=='draft_only'
            ||!is_array($document['blueprints'])||array_values($document['blueprints'])!==$document['blueprints']
            ||!count($document['blueprints'])||count($document['blueprints'])>self::MAX_BLUEPRINTS) {
            throw new InvalidArgumentException('Invalid catalog document.');
        }
        $out=array();$seen=array();$categories=self::categories();
        foreach ($document['blueprints'] as $item) {
            if (!self::exact($item,array('key','title','category','priority','purpose','channel','trigger','evidence','timing','stop_conditions','metric','steps','status'))
                ||!is_string($item['key'])||!preg_match('/^[a-z][a-z0-9_]{0,59}$/D',$item['key'])||isset($seen[$item['key']])
                ||!is_string($item['category'])||!isset($categories[$item['category']])
                ||!in_array($item['priority'],array('P0','P1','P2'),true)
                ||!in_array($item['purpose'],array('marketing','transactional'),true)
                ||$item['channel']!=='email'||$item['status']!=='draft_only'
                ||!is_array($item['steps'])||array_values($item['steps'])!==$item['steps']
                ||!count($item['steps'])||count($item['steps'])>self::MAX_STEPS) {
                throw new InvalidArgumentException('Invalid or duplicate campaign blueprint.');
            }
            $seen[$item['key']]=true;
            $steps=array();$total_delay=0;
            foreach ($item['steps'] as $step) {
                if (!self::exact($step,array('delay_hours','label','subject','body'))
                    ||!is_int($step['delay_hours'])||$step['delay_hours']<0||$step['delay_hours']>self::MAX_DELAY_HOURS) {
                    throw new InvalidArgumentException('Invalid draft sequence step.');
                }
                $total_delay+=$step['delay_hours'];
                if ($total_delay>self::MAX_DELAY_HOURS) throw new InvalidArgumentException('Catalog sequence exceeds the planning window.');
                $steps[]=array(
                    'delay_hours'=>$step['delay_hours'],
                    'label'=>self::plain($step['label'],80),
                    'subject'=>self::placeholders(self::plain($step['subject'],160)),
                    'body'=>self::placeholders(self::plain($step['body'],4000,true))
                );
            }
            $out[]=array(
                'key'=>$item['key'],'title'=>self::plain($item['title'],120),'category'=>$item['category'],
                'priority'=>$item['priority'],'purpose'=>$item['purpose'],'channel'=>'email',
                'trigger'=>self::plain($item['trigger'],200),
                'evidence'=>self::text_list($item['evidence'],10),
                'timing'=>self::plain($item['timing'],240),
                'stop_conditions'=>self::text_list($item['stop_conditions'],10),
                'metric'=>self::plain($item['metric'],120),
                'steps'=>$steps,'status'=>'draft_only'
            );
        }
        return $out;
    }

    /**
     * Load only the bundled, bounded library. Invalid data fails closed; no DB
     * or network reads, no recipient data, and no enrollment or scheduling.
     */
    public static function all(): array {
        $path=dirname(__DIR__).'/assets/campaign-blueprints.json';
        $size=is_file($path)?filesize($path):false;
        if ($size===false||$size<1||$size>self::MAX_BYTES) throw new InvalidArgumentException('Catalog file unavailable or oversized.');
        $json=file_get_contents($path,false,null,0,self::MAX_BYTES+1);
        if (!is_string($json)||strlen($json)>self::MAX_BYTES) throw new InvalidArgumentException('Catalog file unavailable or oversized.');
        $doc=json_decode($json,true,16);
        if (json_last_error()!==JSON_ERROR_NONE||!is_array($doc)) throw new InvalidArgumentException('Invalid catalog JSON.');
        return self::validate($doc);
    }

    public static function find(string $key): ?array {
        if (!preg_match('/^[a-z][a-z0-9_]{0,59}$/D',$key)) return null;
        foreach (self::all() as $item) if ($item['key']===$key) return $item;
        return null;
    }
}
