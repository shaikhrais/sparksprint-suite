<?php
defined('ABSPATH') || exit;

/** Provider boundary: no server-side dialing is implemented. */
interface SparkSprint_Call_Provider {
    public function status();
    public function handoff($number);
}

final class SparkSprint_Native_Call_Provider implements SparkSprint_Call_Provider {
    private $ready;
    public function __construct($ready) { $this->ready = $ready === true; }
    public function status() {
        return array('ready'=>$this->ready,'provider'=>'native','message'=>$this->ready ? 'Device/softphone handoff enabled. Confirm in your device.' : 'Device handoff disabled until provider setup and separate administrator authorization.');
    }
    public function handoff($number) {
        return $this->ready && is_string($number) && preg_match('/^\+[1-9][0-9]{7,14}$/D',$number) ? 'tel:' . $number : '';
    }
}

/** Planned browser voice integration: deliberately unavailable until separately approved. */
final class SparkSprint_Twilio_Call_Provider implements SparkSprint_Call_Provider {
    public function status() {
        return array('ready'=>false,'provider'=>'twilio','message'=>'Twilio browser voice is not connected. Account, approved caller ID, signed short-lived access and isolated testing are required.');
    }
    public function handoff($number) { return ''; }
}

final class SparkSprint_Unavailable_Call_Provider implements SparkSprint_Call_Provider {
    public function status() { return array('ready'=>false,'provider'=>'none','message'=>'No authorized calling provider is configured.'); }
    public function handoff($number) { return ''; }
}
