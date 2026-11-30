<?php
namespace SparkSprint\Contracts;
defined('ABSPATH') || exit;

/** Deterministic, portable copy of an already retained text agreement and its signature evidence. */
final class ExecutionCopy {
    private static function timestamp($value): bool {
        if(!is_string($value)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}\+00:00$/D',$value))return false;
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$value);
        return $date!==false&&$date->format('c')===$value;
    }
    private static function encode(array $data,int $flags=0): ?string {
        try{$json=json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR|$flags);}catch(\JsonException $e){return null;}
        return is_string($json)?$json:null;
    }
    public static function build(int $id,array $record): ?array {
        $d=$record['document']??null;$owner=$record['owner']??null;$digest=$record['digest']??null;
        if($id<1||($record['state']??null)!=='executed'||!is_array($d)||($d['kind']??null)!=='agreement'||!is_string($d['title']??null)||!is_string($d['body']??null)||!is_array($d['legal_references']??null)||!is_array($owner)||!is_int($owner['business']??null)||!is_int($owner['user']??null)||$owner['user']<1||$owner['business']<1||($d['business']??null)!==$owner['business']||($d['customer_user']??null)!==$owner['user']||!is_string($digest)||!hash_equals(hash('sha256',serialize($d)),$digest)||!is_array($record['events']??null))return null;
        foreach($d['legal_references']as $ref)if(!is_array($ref)||count($ref)!==3||!is_string($ref[0]??null)||!is_string($ref[1]??null)||!is_string($ref[2]??null))return null;
        $sequence=['created','issued','client_signed','owner_signed'];$events=[];
        foreach($record['events']as $event){
            if(!is_array($event)||!in_array($event['event']??null,$sequence,true))continue;
            $type=$event['event'];$expected=$sequence[count($events)]??null;
            if($type!==$expected||!is_int($event['actor']??null)||$event['actor']<1||!self::timestamp($event['timestamp_utc']??null)||($events&&strcmp($event['timestamp_utc'],$events[count($events)-1]['timestamp_utc'])<0))return null;
            $e=['event'=>$type,'actor_user_id'=>$event['actor'],'timestamp_utc'=>$event['timestamp_utc']];
            if($type!=='created'){if(($event['digest']??null)!==$digest)return null;$e['document_sha256']=$digest;}
            if(in_array($type,['client_signed','owner_signed'],true)){
                if(($event['electronic_consent']??null)!==true||($event['authority_attested']??null)!==true||!is_string($event['typed_name']??null)||trim($event['typed_name'])===''||strlen($event['typed_name'])>180||($type==='client_signed'&&$event['actor']!==$owner['user'])||($type==='owner_signed'&&$event['actor']===$owner['user']))return null;
                $e+=['typed_name'=>$event['typed_name'],'electronic_consent'=>true,'authority_attested'=>true];
            }
            $events[]=$e;
        }
        if(count($events)!==4)return null;
        $evidence=['schema'=>'sparksprint-text-execution-evidence-v1','record_id'=>$id,'state'=>'executed','document_digest_algorithm'=>'sha256(php_serialize(document))','document_sha256'=>$digest,'document'=>$d,'execution_events'=>$events,'limitations'=>'Account-authenticated typed-name signatures and recorded attestations; not certificate-based digital signatures or independent proof of identity.'];
        $canonical=self::encode($evidence);if($canonical===null)return null;
        $auditHash=hash('sha256',$canonical);
        $envelope=['evidence'=>$evidence,'evidence_digest_algorithm'=>'sha256(UTF-8 compact JSON; PHP JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)','evidence_sha256'=>$auditHash];
        $json=self::encode($envelope,JSON_PRETTY_PRINT);if($json===null)return null;
        $text="SPARKSPRINT CONTRACT RECORD #".$id."\n".$d['title']."\nState: executed\n\nEXACT RETAINED AGREEMENT TEXT\n".$d['body']."\n\nLEGAL REFERENCE SNAPSHOT (not legal advice)\n";
        foreach($d['legal_references']as [$name,$url,$summary])$text.=$name." — ".$summary."\n".$url."\n";
        $text.="\nEXECUTION EVIDENCE\n";
        foreach($events as $e){$text.=$e['event']." · ".$e['timestamp_utc']." · account #".$e['actor_user_id']."\n";if(isset($e['typed_name']))$text.="Typed name: ".$e['typed_name']."\nElectronic consent: true\nAuthority attested: true\n";}
        $text.="\nDocument SHA-256: ".$digest."\nExecution evidence SHA-256: ".$auditHash."\n".$evidence['limitations']."\n";
        return ['document_sha256'=>$digest,'evidence_sha256'=>$auditHash,'json'=>$json."\n",'text'=>$text];
    }
}
