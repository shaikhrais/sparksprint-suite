<?php
defined('ABSPATH') || exit;

/**
 * Optional UI feedback for the portal's own successful/failed form redirects.
 * The handlers still own authentication, capability checks, validation and
 * persistence. Never infer success from a submit event or URL parameter alone.
 */
final class SparkSprint_Portal_Feedback {
    private static function outcomes() {
        return array(
            'ss_sales_assign' => array('ss_sales_result', array(
                'created'=>array('success','Assignment created. Permission defaults to blocked.'),
                'duplicate'=>array('info','Already assigned. Update the existing record.'),
                'invalid'=>array('error','Invalid request or storage error.')
            )),
            'ss_sales_update' => array('ss_sales_result', array(
                'saved'=>array('success','Assignment saved.'),
                'invalid'=>array('error','Invalid request or storage error.'),
                'blocked'=>array('error','Outbound activity cannot be logged while permission is blocked.'),
                'conflict'=>array('error','Assignment changed; refresh and retry.')
            )),
            'ss_sales_log' => array('ss_sales_result', array(
                'logged'=>array('success','Manual activity log saved.'),
                'invalid'=>array('error','Invalid request or storage error.'),
                'blocked'=>array('error','Outbound activity cannot be logged while permission is blocked.'),
                'conflict'=>array('error','Assignment changed; refresh and retry.')
            )),
            'ssrd_create_user'=>array('ssrd_user_result',array(
                'created'=>array('success','Account created.'),
                'invalid'=>array('error','Invalid or duplicate account details.'),
                'failed'=>array('error','Account was not created.')
            )),
            'ssrd_billing_share'=>array('ssrd_bill_result',array(
                'saved'=>array('success','Billing permission saved.'),
                'invalid'=>array('error','Billing permission was not changed.')
            )),
            'ssrd_submit_request'=>array('ssrd_request',array(
                'saved'=>array('success','Request saved for the SparkSprint team. No message has been sent.'),
                'duplicate'=>array('info','This form was already processed.'),
                'invalid'=>array('error','Please select a request category and complete both text fields.'),
                'failed'=>array('error','Unable to store the request. No send attempted.'),
                'too-soon'=>array('info','Please wait briefly before submitting another request.')
            )),
            'ssrd_delivery_log'=>array('ssrd_delivery_result',array(
                'saved'=>array('success','Work log saved.'),
                'duplicate'=>array('info','This work log was already processed.'),
                'invalid'=>array('error','Enter 1–720 minutes and work notes.'),
                'unavailable'=>array('error','The task is no longer available for logging.'),
                'failed'=>array('error','The work log could not be saved. Refresh and retry.'),
                'limit'=>array('info','Work log limit reached; ask an administrator for assistance.')
            )),
            'ssrd_delivery_update'=>array('ssrd_delivery_result',array(
                'status-saved'=>array('success','Task status saved.')
            ))
        );
    }

    public static function boot() {
        add_filter('wp_redirect',array(__CLASS__,'capture'),99,2);
    }

    private static function query($location) {
        if (!is_string($location)) return array();
        $url=wp_parse_url($location);
        $home=wp_parse_url(home_url('/'));
        if (!$url || !$home) return array();
        foreach (array('scheme','host','port','path') as $part) {
            if (($url[$part]??null)!==($home[$part]??null)) return array();
        }
        $query=array();
        parse_str($url['query']??'',$query);
        return in_array($query['ss_portal']??null,array('1','admin'),true) ? $query : array();
    }

    private static function storage_key($uid,$token) {
        return 'sspf_'.(int)$uid.'_'.str_replace('-','',$token);
    }

    public static function capture($location,$status) {
        global $pagenow;
        if ($pagenow!=='admin-post.php' || (int)$status!==303 || ($_SERVER['REQUEST_METHOD']??'')!=='POST'
            || !is_user_logged_in() || ($_POST['ss_portal_feedback']??null)!=='1'
            || !isset($_POST['action']) || !is_string($_POST['action'])) return $location;
        $action=wp_unslash($_POST['action']);
        $current=self::outcomes()[$action]??null;
        if (!$current) return $location;
        $query=self::query($location);
        $result=$query[$current[0]]??null;
        if (!is_string($result) || !isset($current[1][$result])) return $location;
        $token=wp_generate_uuid4();
        $key=self::storage_key(get_current_user_id(),$token);
        // The transient contains only a fixed action/result, never user-entered data.
        // If feedback storage fails, preserve the original redirect and inline notice.
        if (!set_transient($key,array($action,$result),300)) return $location;
        return add_query_arg('ss_portal_feedback',$token,$location);
    }

    public static function consume() {
        if (!is_user_logged_in() || !SparkSprint_Portal::is_portal_request()
            || ($_SERVER['REQUEST_METHOD']??'')!=='GET') return null;
        $token=$_GET['ss_portal_feedback']??null;
        if (!is_string($token) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$token)) return null;
        $key=self::storage_key(get_current_user_id(),$token);
        $stored=get_transient($key);
        if (!is_array($stored) || count($stored)!==2 || !isset($stored[0],$stored[1])
            || !is_string($stored[0]) || !is_string($stored[1])) return null;
        $current=self::outcomes()[$stored[0]]??null;
        if (!$current || ($_GET[$current[0]]??null)!==$stored[1] || !isset($current[1][$stored[1]])) return null;
        if (!delete_transient($key)) return null;
        return $current[1][$stored[1]];
    }

    public static function render() {
        $event=self::consume();
        // Inline module notices are the no-JavaScript fallback. A second live region
        // is populated only by JS from this verified one-time server event.
        if ($event) printf('<span hidden data-ss-feedback="%s">%s</span>',esc_attr($event[0]),esc_html($event[1]));
    }
}
