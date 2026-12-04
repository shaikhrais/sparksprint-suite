<?php
/**
 * Plugin Name: SparkSprint CF7 Duplicate Guard
 * Description: Short-window exact duplicate protection for four approved SparkSprint enquiry forms.
 * Version: 0.1.0
 * Author: Spark Sprint Media Inc.
 */
defined('ABSPATH') || exit;

/**
 * Digest only defined form fields. Raw input is not retained or logged.
 * Restricted to the four approved production forms.
 */
final class SparkSprint_CF7_Duplicate_Guard {
    const FORM_IDS = array(748, 758, 759, 760);
    const WINDOW = 120;
    private static $pending = null;

    public static function active($form) {
        return home_url('/') === 'https://sparksprint.ca/' &&
            is_object($form) && method_exists($form, 'id') &&
            in_array((int) $form->id(), self::FORM_IDS, true);
    }

    public static function fingerprint($form, $submission) {
        if (!self::active($form) || !is_object($submission) ||
            !method_exists($submission, 'get_posted_data') ||
            !method_exists($form, 'scan_form_tags')) {
            return null;
        }
        $posted = $submission->get_posted_data();
        if (!is_array($posted)) return null;
        $fields = array();
        foreach ($form->scan_form_tags() as $tag) {
            if (!is_object($tag)) return null;
            if (($tag->basetype ?? '') === 'file') return null;
            $name = $tag->name ?? '';
            if (!is_string($name) || $name === '') continue;
            if (!preg_match('/\A[a-zA-Z0-9_-]{1,100}\z/D', $name)) return null;
            if (!array_key_exists($name, $posted)) continue;
            $value = $posted[$name];
            if (is_array($value)) {
                if (count($value) > 30) return null;
                foreach ($value as $v) if (!is_string($v) || strlen($v) > 8000) return null;
                $value = array_values($value);
            } elseif (!is_string($value) || strlen($value) > 8000) return null;
            $fields[$name] = $value;
        }
        if (!$fields) return null;
        ksort($fields, SORT_STRING);
        $json = wp_json_encode(array('form' => (int) $form->id(), 'fields' => $fields));
        if (!is_string($json)) return null;
        return 'ss_cf7_exact_' . hash_hmac('sha256', $json, wp_salt('nonce'));
    }

    public static function before_send($form, &$abort, $submission) {
        self::$pending = null;
        if ($abort || !self::active($form)) return;
        $key = self::fingerprint($form, $submission);
        if ($key === null) return;
        if (get_transient($key) === 'sent') {
            $abort = true;
            $submission->set_response('We already received this exact enquiry. If you have a new update, change your message and submit again.');
            return;
        }
        // Only completed prior requests are suppressed. Failure is not recorded.
        self::$pending = $key;
    }

    public static function mail_sent($form) {
        if (self::active($form) && self::$pending !== null) {
            set_transient(self::$pending, 'sent', self::WINDOW);
        }
        self::$pending = null;
    }

    public static function mail_failed() { self::$pending = null; }

    public static function boot() {
        add_action('wpcf7_before_send_mail', array(__CLASS__, 'before_send'), PHP_INT_MAX, 3);
        add_action('wpcf7_mail_sent', array(__CLASS__, 'mail_sent'), 10, 1);
        add_action('wpcf7_mail_failed', array(__CLASS__, 'mail_failed'), 10, 0);
    }
}
SparkSprint_CF7_Duplicate_Guard::boot();
