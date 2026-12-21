<?php
defined('ABSPATH') || exit;
final class SparkSprint_Editorial_Planning_Data {
    const FORMATS=array('blog'=>'Blog/article','social'=>'Social caption','newsletter'=>'Newsletter draft','web'=>'Website copy');
    const RIGHTS=array('no-visual'=>'No visual planned','own'=>'Original / agency or customer owned','licensed'=>'Licensed with usage rights','permission'=>'Documented third-party permission');
    const CLAIMS=array('none'=>'No factual or promotional claims needing citation','sources'=>'Claims supported by reviewed sources');
    public static function text($v,$max,$required=false){
        if(!is_string($v)) throw new InvalidArgumentException('Invalid text field.');
        $v=trim($v);
        if(($required&&$v==='')||strlen($v)>$max)throw new InvalidArgumentException('Missing or oversized editorial field.');
        return $v;
    }
    public static function sources($raw){
        $raw=self::text($raw,12000);
        if($raw==='')return array();
        $lines=preg_split('/\r\n|\r|\n/',$raw);$rows=array();$seen=array();
        foreach($lines as $line){
            if(trim($line)==='')continue;
            if(count($rows)>=12)throw new InvalidArgumentException('Maximum 12 source evidence entries.');
            $parts=array_map('trim',explode('|',$line,3));
            if(count($parts)!==3)throw new InvalidArgumentException('Use URL | YYYY-MM-DD | evidence/claim in each source row.');
            list($url,$reviewed,$evidence)=$parts;
            $u=parse_url($url);
            if(strlen($url)>1500||!filter_var($url,FILTER_VALIDATE_URL)||!$u||!isset($u['host'],$u['scheme'])||!in_array(strtolower($u['scheme']),array('https','http'),true)||isset($u['user'])||isset($u['pass'])){
                throw new InvalidArgumentException('Source must be a public HTTP(S) URL without credentials.');
            }
            if(isset($u['query'])){
                parse_str($u['query'],$query);
                foreach(array_keys($query) as $k) if(preg_match('/(?:token|secret|password|auth|signature|api.?key)/i',$k))throw new InvalidArgumentException('Do not enter signed or credential-bearing source URLs.');
            }
            if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$reviewed,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])){
                throw new InvalidArgumentException('Use the actual source review date YYYY-MM-DD.');
            }
            $evidence=self::text($evidence,1000,true);
            $key=hash('sha256',$url.'|'.$reviewed.'|'.$evidence);
            if(isset($seen[$key]))throw new InvalidArgumentException('Duplicate source evidence row.');
            $seen[$key]=true;
            $rows[]=array('url'=>$url,'reviewed'=>$reviewed,'evidence'=>$evidence);
        }
        return $rows;
    }
    public static function normalize($input){
        if(!is_array($input))throw new InvalidArgumentException('Invalid brief.');
        $d=array();
        foreach(array('topic'=>160,'objective'=>1000,'audience'=>500,'copy'=>12000,'cta'=>500,'claims_note'=>2000,'accessibility'=>2000,'rights_note'=>2000)as $k=>$limit){
            $d[$k]=self::text($input[$k]??'',$limit,in_array($k,array('topic','objective'),true));
        }
        $d['format']=self::text($input['format']??'',32,true);
        if(!isset(self::FORMATS[$d['format']]))throw new InvalidArgumentException('Select a supported editorial format.');
        $d['claim_mode']=self::text($input['claim_mode']??'',16);
        if($d['claim_mode']!==''&&!isset(self::CLAIMS[$d['claim_mode']]))throw new InvalidArgumentException('Invalid claim mode.');
        $d['rights_mode']=self::text($input['rights_mode']??'',20);
        if($d['rights_mode']!==''&&!isset(self::RIGHTS[$d['rights_mode']]))throw new InvalidArgumentException('Invalid rights mode.');
        $d['sources_raw']=self::text($input['sources_raw']??'',12000);
        $d['sources']=self::sources($d['sources_raw']);
        return $d;
    }
    public static function readiness($d,$confirm,$review_note){
        if(!is_array($d)||!is_string($confirm)||$confirm!=='1')throw new InvalidArgumentException('Explicit readiness review required.');
        foreach(array('audience','copy','claims_note','accessibility','rights_note') as $key){
            if(!isset($d[$key])||self::text($d[$key],12000,true)==='')throw new InvalidArgumentException('Complete audience, copy, claims, accessibility and rights evidence.');
        }
        if(!isset(self::CLAIMS[$d['claim_mode']??''])||!isset(self::RIGHTS[$d['rights_mode']??'']))throw new InvalidArgumentException('Select claims and visual rights status.');
        if($d['claim_mode']==='sources'&&empty($d['sources']))throw new InvalidArgumentException('Provide evidence for source-supported claims.');
        return self::text($review_note,2000,true);
    }
}
