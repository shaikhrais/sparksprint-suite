<?php
/** Private contract-delivery policy. No network, scheduled sending, or public bearer access. */
namespace SparkSprint\Contracts;
defined('ABSPATH') || exit;
final class DeliveryLifecycle {
    const MAX_ATTEMPTS=5;
    const CODE_TTL=1800;
    const LINK_TTL=604800;
    const SESSION_TTL=1800;
    private static function valid_binding(array $b): bool {
        return is_int($b['execution']??null)&&$b['execution']>0&&is_string($b['recipient']??null)&&preg_match('/^[a-zA-Z0-9_-]{1,96}$/D',$b['recipient'])===1&&is_string($b['snapshot']??null)&&preg_match('/^[a-f0-9]{64}$/D',$b['snapshot'])===1&&is_int($b['expires']??null)&&in_array($b['purpose']??null,['sign','completed_copy'],true);
    }
    private static function key_material(string $key,array $b,string $nonce): string {
        return hash_hmac('sha256','spark-contract-invite-v1|'.$b['execution'].'|'.$b['recipient'].'|'.$b['snapshot'].'|'.$b['purpose'].'|'.$nonce,$key,true);
    }
    /** Raw credentials returned once for separate private delivery; persist only digest state. */
    public static function issue(array $binding,string $key,int $now): ?array {
        if(!self::valid_binding($binding)||strlen($key)!==32||$binding['expires']<=$now)return null;
        $token=bin2hex(random_bytes(32));$code=str_pad((string)random_int(0,99999999),8,'0',STR_PAD_LEFT);$nonce=bin2hex(random_bytes(16));
        $ledger=['version'=>1,'binding'=>$binding,'nonce'=>$nonce,'token_digest'=>hash('sha256',$token),'code_digest'=>hash_hmac('sha256',$code,self::key_material($key,$binding,$nonce)), 'issued_at'=>$now,'link_expires'=>min($binding['expires'],$now+self::LINK_TTL),'code_expires'=>min($binding['expires'],$now+self::CODE_TTL),'attempts'=>0,'redeemed_at'=>null,'revoked'=>false,'progress_count'=>0,'progress_at'=>null,'session_digest'=>null,'session_expires'=>null];
        return ['ledger'=>$ledger,'invitation_token'=>$token,'access_code'=>$code];
    }
    /** Caller must derive exact CRM recipient binding from the private record, rate-limit requests, and compare-and-swap state including failed attempts before emitting session cookie. */
    public static function redeem(array $ledger,array $binding,string $token,string $code,string $key,int $now): array {
        $fail=['accepted'=>false,'ledger'=>$ledger];
        if(!self::valid_binding($binding)||($ledger['binding']??null)!==$binding||strlen($key)!==32||$binding['expires']<=$now||($ledger['revoked']??true)||($ledger['redeemed_at']??null)!==null||!is_int($ledger['attempts']??null)||$ledger['attempts']>=self::MAX_ATTEMPTS||($ledger['link_expires']??0)<=$now||($ledger['code_expires']??0)<=$now)return $fail;
        // An unrelated link cannot consume the recipient's code attempts.
        if(!preg_match('/^[a-f0-9]{64}$/D',$token)||!is_string($ledger['token_digest']??null)||!hash_equals($ledger['token_digest'],hash('sha256',$token)))return $fail;
        $ledger['attempts']++;
        if(!preg_match('/^[0-9]{8}$/D',$code)||!is_string($ledger['code_digest']??null)||!hash_equals($ledger['code_digest'],hash_hmac('sha256',$code,self::key_material($key,$binding,$ledger['nonce']))))return ['accepted'=>false,'ledger'=>$ledger];
        $ledger['redeemed_at']=$now;
        // Consumed credentials cannot be replayed and their digests are no longer needed.
        $ledger['token_digest']=null;$ledger['code_digest']=null;
        $session=bin2hex(random_bytes(32));$ledger['session_digest']=hash('sha256',$session);$ledger['session_expires']=min($binding['expires'],$now+self::SESSION_TTL);
        return ['accepted'=>true,'ledger'=>$ledger,'guest_session'=>$session];
    }
    /** No general account privileges: authorize exact guest session, immutable snapshot and operation only. */
    public static function guest_allowed(array $ledger,array $binding,string $session,string $operation,int $now): bool {
        if(!self::valid_binding($binding)||($ledger['binding']??null)!==$binding||($ledger['revoked']??true)||($ledger['redeemed_at']??null)===null||($ledger['session_expires']??0)<=$now||$binding['expires']<=$now||!preg_match('/^[a-f0-9]{64}$/D',$session)||!is_string($ledger['session_digest']??null)||!hash_equals($ledger['session_digest'],hash('sha256',$session)))return false;
        return in_array($operation,$binding['purpose']==='sign'?['review_exact','save_progress','submit_own_fields']:['download_completed','download_integrity_receipt'],true);
    }
    /** Metadata only: explicit count of entered fields, never a claim that partial values were saved or signed. */
    public static function progress(array $ledger,array $binding,string $session,int $count,int $total,int $now): ?array {
        if(!self::guest_allowed($ledger,$binding,$session,'save_progress',$now)||$total<1||$total>200||$count<0||$count>$total)return null;
        $ledger['progress_count']=$count;$ledger['progress_at']=$now;return $ledger;
    }
    public static function status(string $state,?array $ledger,int $expires,int $now,int $required): string {
        if($state==='executed')return 'completed';
        if($state==='client_signed')return 'awaiting_agency';
        if($state!=='issued')return 'unavailable';
        if($expires<=$now)return 'expired';
        if(!$ledger||($ledger['revoked']??true))return 'not_invited';
        if(($ledger['redeemed_at']??null)===null)return 'not_opened';
        if(($ledger['progress_count']??0)>0)return ($ledger['progress_count']??0)>=$required?'ready_to_submit':'in_progress';
        return 'opened';
    }
    /** Draft plan only. A real queue must claim idempotency IDs and recheck status before external delivery. */
    public static function notice_plan(string $status,int $anchor,int $now,int $expires,string $snapshot,array $claimed=[]): array {
        if(!preg_match('/^[a-f0-9]{64}$/D',$snapshot)||$anchor<1||$anchor>$now)return [];
        if($status==='completed'){
            $out=[];foreach(['client','agency']as $recipient){$id=hash('sha256',$snapshot.'|completed|'.$recipient);if(!in_array($id,$claimed,true))$out[]=['id'=>$id,'kind'=>'completed_copy_notice','role'=>$recipient,'verification'=>'draft_only'];}return $out;
        }
        if(!in_array($status,['not_opened','opened','in_progress','ready_to_submit','awaiting_agency'],true)||$now>=$expires)return [];
        $role=$status==='awaiting_agency'?'agency':'client';
        $elapsed=$now-$anchor;$slot=$elapsed>=7*86400?7:($elapsed>=3*86400?3:($elapsed>=86400?1:0));if(!$slot)return [];
        $id=hash('sha256',$snapshot.'|reminder|'.$role.'|'.$anchor.'|'.$slot);
        return in_array($id,$claimed,true)?[]:[['id'=>$id,'kind'=>'reminder','role'=>$role,'day'=>$slot,'status'=>$status,'verification'=>'draft_only']];
    }
    /** Exact-byte integrity check; this is not a PKI certificate or proof of legal authority. */
    public static function integrity_receipt(int $id,string $snapshot,string $canonical,string $pdf,string $audit): ?array {
        if($id<1||!preg_match('/^[a-f0-9]{64}$/D',$snapshot)||!preg_match('/^[a-f0-9]{64}$/D',$canonical)||strncmp($pdf,'%PDF-',5)!==0)return null;
        try{$a=json_decode($audit,true,30,JSON_THROW_ON_ERROR);}catch(\JsonException $e){return null;}
        $e=$a['evidence']??null;if(!is_array($e)||($e['record_id']??null)!==$id||($e['snapshot_sha256']??null)!==$snapshot||($e['snapshot']['canonical_sha256']??null)!==$canonical||($e['final_pdf_sha256']??null)!==hash('sha256',$pdf)||!is_string($a['evidence_sha256']??null))return null;
        try{$encoded=json_encode($e,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);}catch(\JsonException $ex){return null;}
        if(!hash_equals($a['evidence_sha256'],hash('sha256',$encoded)))return null;
        $events=$e['events']??null;if(!is_array($events)||count($events)!==3||($events[1]['event']??null)!=='client_signed'||($events[2]['event']??null)!=='agency_signed')return null;
        return ['schema'=>'sparksprint-private-integrity-receipt-v1','execution'=>$id,'snapshot_sha256'=>$snapshot,'canonical_pdf_sha256'=>$canonical,'final_pdf_sha256'=>hash('sha256',$pdf),'audit_file_sha256'=>hash('sha256',$audit),'evidence_sha256'=>$a['evidence_sha256'],'client_signed_utc'=>$events[1]['timestamp_utc'],'agency_signed_utc'=>$events[2]['timestamp_utc'],'verification'=>'exact_bytes_only_not_certificate'];
    }
}
