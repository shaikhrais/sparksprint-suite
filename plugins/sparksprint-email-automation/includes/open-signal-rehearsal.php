<?php
/**
 * Local, synthetic-only rehearsal of an optional image-load measurement.
 * No route, image tag, image response, cookie, storage or network access.
 * A future provider integration requires separately verified consent,
 * disclosure, withdrawal, retention limits and controlled verification.
 */
defined('ABSPATH') || exit;

final class SparkSprint_Email_Open_Signal_Rehearsal {
    const MAX_TTL = 604800;
    const MAX_TIME = 2147483647;
    private static function bad($error) { return array('ok'=>false,'error'=>$error,'state'=>null); }
    private static function exact($value,$keys) {
        if (!is_array($value)) return false;
        $actual=array_keys($value);
        sort($actual); sort($keys);
        return $actual===$keys;
    }
    private static function fixture($value) {
        return is_string($value) && preg_match('/^fixture-[a-z0-9-]{1,48}$/D',$value)===1;
    }
    private static function timestamp($value) {
        return is_int($value)&&$value>0&&$value<=self::MAX_TIME;
    }
    private static function context($context) {
        if (!self::exact($context,array('mode','enabled','measurement_opt_in','campaign_id','message_id','recipient_key'))
            ||$context['mode']!=='synthetic'||!is_bool($context['enabled'])||!is_bool($context['measurement_opt_in'])) return false;
        foreach(array('campaign_id','message_id','recipient_key') as $key)
            if (!self::fixture($context[$key])) return false;
        return true;
    }
    private static function permitted($context) {
        return $context['enabled']===true && $context['measurement_opt_in']===true;
    }
    private static function scope($context) {
        return hash('sha256',json_encode(array($context['campaign_id'],$context['message_id'],$context['recipient_key'])));
    }
    private static function digest($value) {
        return is_string($value)&&preg_match('/^[a-f0-9]{64}$/D',$value)===1;
    }
    private static function state_valid($state) {
        return self::exact($state,array('scope_hash','token_hash','issued_at','expires_at','first_signal_at'))
            &&self::digest($state['scope_hash'])&&self::digest($state['token_hash'])
            &&self::timestamp($state['issued_at'])&&self::timestamp($state['expires_at'])
            &&$state['expires_at']>$state['issued_at']
            &&$state['expires_at']-$state['issued_at']<=self::MAX_TTL
            &&($state['first_signal_at']===null||(self::timestamp($state['first_signal_at'])
              &&$state['first_signal_at']>=$state['issued_at']&&$state['first_signal_at']<$state['expires_at']));
    }
    private static function outcome($state,$status) {
        return array('ok'=>true,'state'=>$state,'status'=>$status,
            'measurement'=>'synthetic_image_load_signal_only',
            'read_status'=>'unknown_not_proof_of_reading','action_candidate'=>false,
            'production_enabled'=>false);
    }

    /**
     * Issue a fixture token only when both test feature and separate measurement
     * opt-in are explicitly enabled. The raw token is returned once; the state
     * contains only hashed token and hashed synthetic opaque scope.
     */
    public static function issue($context,$now,$ttl) {
        if (!self::context($context)||!self::timestamp($now)||!is_int($ttl)||$ttl<1||$ttl>self::MAX_TTL||$now>self::MAX_TIME-$ttl)
            return self::bad('invalid_fixture_context_or_expiry');
        if (!self::permitted($context)) return self::outcome(null,'not_measured');
        try { $token=bin2hex(random_bytes(32)); }
        catch (Throwable $err) { return self::bad('randomness_unavailable'); }
        $state=array('scope_hash'=>self::scope($context),'token_hash'=>hash('sha256',$token),
            'issued_at'=>$now,'expires_at'=>$now+$ttl,'first_signal_at'=>null);
        $result=self::outcome($state,'no_signal_observed');
        $result['fixture_token']=$token;
        return $result;
    }

    /**
     * Rehearse one image-load observation, without metadata or IO. The caller
     * must retain the returned state for later observations. No event ID or
     * extra request metadata are accepted. Disabled/withdrawn discards state.
     */
    public static function observe($context,$state,$token,$now) {
        if (!self::context($context)||!self::timestamp($now))return self::bad('invalid_fixture_context_or_time');
        if (!self::permitted($context))return self::outcome(null,'not_measured_withdrawn_or_disabled');
        if (!self::state_valid($state)||!hash_equals(self::scope($context),$state['scope_hash'])
            ||!self::digest($token)||!hash_equals($state['token_hash'],hash('sha256',$token))
            ||$now<$state['issued_at']||($state['first_signal_at']!==null&&$now<$state['first_signal_at']))
            return self::bad('invalid_fixture_state_or_token');
        if ($now>=$state['expires_at'])return self::outcome(null,'expired_discard_state');
        if ($state['first_signal_at']!==null)return self::outcome($state,'duplicate_signal_ignored');
        $state['first_signal_at']=$now;
        return self::outcome($state,'image_load_signal_observed');
    }

    /** Static, transparent 1×1 PNG fixture only; returns bytes, never a network response. */
    public static function static_image_fixture() { return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNgYGBgAAAABQABeqhXUAAAAABJRU5ErkJggg==',true); }

    /** Deterministic offline display manifest. It does not emit a network image. */
    public static function descriptor() {
        return array('default_enabled'=>false,'synthetic_only'=>true,
            'width'=>1,'height'=>1,'production_enabled'=>false,
            'limitations'=>array(
                'An image load may be automated, prefetched, cached or proxied, and is not proof of reading.',
                'An absent signal may be caused by blocked images or offline viewing and is not proof of ignoring.',
                'No recipient action or consequential branch may be inferred.',
                'A future adapter must separately establish disclosure, current measurement opt-in, withdrawal and retention.',
                'A future adapter must be authenticated and independently verified; no public endpoint is provided.'
            ));
    }
}
