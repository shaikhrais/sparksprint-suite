<?php
/** Fixed first-party CTA catalogue. No redirects, tracking handlers or writes. */
final class SparkSprint_Email_Action_Catalog {
    const ORIGIN = 'https://sparksprint.ca';
    private static function entry($label,$route,$source,$private,$confirmation,$event,$fallback) {
        return array(
            'label'=>$label,'route'=>$route,'route_source'=>$source,
            'requires_auth'=>$private,'requires_confirmation'=>$confirmation,
            'http_method'=>'GET','mutates_on_click'=>false,
            'completion_event'=>$event,'fallback_text'=>$fallback,
            'status'=>'draft_only','requires_route_verification'=>true
        );
    }
    public static function all(): array {
        $public='Public page draft manifest; verify live content and destination before use.';
        $portal='Canonical customer portal and section in SparkSprint Portal source; verify signed-in access, module and record assignment.';
        return array(
            'book_consultation'=>self::entry('Request a consultation','/consultation/',$public,false,true,'consultation_request_saved','Contact SparkSprint to request a consultation.'),
            'request_audit'=>self::entry('Request a website audit','/free-audit/',$public,false,true,'audit_request_saved','Contact SparkSprint to request a website audit.'),
            'view_audit'=>self::entry('View your audit',null,'No verified private audit report destination.',true,false,'audit_report_viewed','Sign in to your account or contact your account manager for your audit.'),
            'view_quote'=>self::entry('Review your quote','/?ss_portal=1#ss-proposal-review',$portal,true,false,'proposal_reviewed','Sign in to your account and open My proposal reviews.'),
            'place_order'=>self::entry('Request a service','/?ss_portal=1#ss-service-requests',$portal,true,true,'service_request_saved','Sign in to your account and open Request a service.'),
            'approve_artwork'=>self::entry('Review artwork','/?ss_portal=1#ss-portal-content-approval',$portal,true,true,'artwork_approval_saved','Sign in to your account and open Monthly artwork and approvals.'),
            'request_support'=>self::entry('Request support','/?ss_portal=1#ssrd-support',$portal,true,true,'support_request_saved','Sign in to your account and open Service requests and support.'),
            'manage_preferences'=>self::entry('Manage email preferences',null,'Preference store exists; no recipient-facing preference center verified.',false,true,'preference_update_saved','Contact SparkSprint to request a change to your communication preferences.'),
            'give_feedback'=>self::entry('Give feedback','/contact-us/','Live SEO baseline and contact page; verify feedback handling before use.',false,true,'feedback_saved','Contact SparkSprint to share feedback.'),
            'renew_service'=>self::entry('Review renewal options','/?ss_portal=1#ss-portal-subscription-review',$portal,true,true,'renewal_confirmation_saved','Sign in to your account and open Subscription renewal preferences.'),
            'view_offer'=>self::entry('View service options','/services/','Live SEO baseline; verify actual offer scope, eligibility and approval.',false,false,null,'Contact SparkSprint for the current service options.'),
            'view_contract'=>self::entry('Review contract',null,'No verified recipient-safe contract destination. Never place signing secrets in marketing CTAs.',true,true,'contract_signature_saved','Contact your account manager for the approved contract review process.'),
            'view_project'=>self::entry('View project updates','/?ss_portal=1#ssrd-projects',$portal,true,false,'project_update_viewed','Sign in to your account and open Project updates.')
        );
    }
    public static function find($id): ?array {
        if (!is_string($id)||strlen($id)>48) return null;
        return self::all()[$id]??null;
    }
    /**
     * $verified_routes is a server-supplied map of action ID => strict true from
     * an independent current verification, NEVER recipient/query/form input.
     * Only fixed catalogue routes are emitted. A boolean cannot authorize
     * dispatch, record disclosure or a mutation; destination enforces its own
     * role, ownership, CSRF and confirmation rules, irrespective of this map.
     */
    public static function destination($id,$verified_routes=array()): ?string {
        $entry=self::find($id);
        if (!$entry||!is_array($verified_routes)||($verified_routes[$id]??null)!==true||$entry['route']===null) return null;
        return self::ORIGIN.$entry['route'];
    }
    /** Plain-text accessible CTA. Missing routes explicitly remain unavailable. */
    public static function fallback($id,$verified_routes=array()): ?string {
        $entry=self::find($id);
        if (!$entry) return null;
        $url=self::destination($id,$verified_routes);
        return $url===null?$entry['fallback_text']:$entry['label'].': '.$url;
    }
}
