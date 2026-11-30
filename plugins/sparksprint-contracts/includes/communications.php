<?php
/**
 * Contract communication drafts and manually recorded activity.
 * No sending, scheduling, recipient discovery, token creation, or network access.
 */
namespace SparkSprint\Contracts;

defined('ABSPATH') || exit;

final class Communications {
    private const TEMPLATES = [
        'offer' => [
            'label' => 'Requested offer',
            'classification' => 'requested_offer',
            'subject' => 'Your SparkSprint offer is ready for review',
            'body' => 'Hello,\n\nThank you for your interest in SparkSprint. Your requested offer is ready for review in your account. Please sign in to the SparkSprint customer portal to review it and contact us if you have questions. This message does not confirm an agreement.\n\nThank you,\nSpark Sprint Media Inc.',
        ],
        'review' => [
            'label' => 'Contract review',
            'classification' => 'contract_transaction',
            'subject' => 'Please review your SparkSprint document',
            'body' => 'Hello,\n\nA document is ready for your review in the SparkSprint customer portal. Please sign in and read the complete document. You can request changes or ask questions before giving any approval.\n\nThank you,\nSpark Sprint Media Inc.',
        ],
        'signature_request' => [
            'label' => 'Signature request',
            'classification' => 'contract_transaction',
            'subject' => 'Your SparkSprint document is ready for signature',
            'body' => 'Hello,\n\nPlease sign in to the SparkSprint customer portal to review the complete document. If you agree to the terms and are authorized to sign, use the signature action in your account. You may decline or request changes instead. Do not share your account credentials.\n\nThank you,\nSpark Sprint Media Inc.',
        ],
        'reminder' => [
            'label' => 'Review or signature reminder',
            'classification' => 'contract_transaction',
            'subject' => 'A SparkSprint document is awaiting your attention',
            'body' => 'Hello,\n\nA document may still require your attention in your SparkSprint account. Please sign in to check its current status. If you have already acted or no longer wish to proceed, no further action is required. Contact us if you need assistance.\n\nThank you,\nSpark Sprint Media Inc.',
        ],
        'signed_copy' => [
            'label' => 'Signed copy available',
            'classification' => 'contract_transaction',
            'subject' => 'Your signed SparkSprint document is available',
            'body' => 'Hello,\n\nYour signed document is available in your SparkSprint customer portal. Please sign in to view or download your copy and keep it for your records. Contact us if you cannot access it.\n\nThank you,\nSpark Sprint Media Inc.',
        ],
        'cancellation' => [
            'label' => 'Cancellation acknowledgement',
            'classification' => 'contract_transaction',
            'subject' => 'SparkSprint cancellation request received',
            'body' => 'Hello,\n\nWe received your cancellation request. Please check the SparkSprint customer portal or contact us to discuss its status. This acknowledgement does not itself cancel an existing agreement or waive its terms.\n\nThank you,\nSpark Sprint Media Inc.',
        ],
        'change_request' => [
            'label' => 'Change request acknowledgement',
            'classification' => 'contract_transaction',
            'subject' => 'SparkSprint change request received',
            'body' => 'Hello,\n\nWe received your request for changes. Please check the SparkSprint customer portal for next steps. A change request does not amend an existing agreement unless the parties separately approve the revised terms.\n\nThank you,\nSpark Sprint Media Inc.',
        ],
        'marketing_offer' => [
            'label' => 'Marketing offer (opt-in only)',
            'classification' => 'marketing',
            'subject' => 'SparkSprint services and offers',
            'body' => 'Hello,\n\nIf you are interested in discussing SparkSprint services, please visit sparksprint.ca to learn more or contact our team.\n\nThank you,\nSpark Sprint Media Inc.',
        ],
    ];
    private const CHANNELS = ['email', 'phone', 'sms', 'portal', 'other'];
    private const OUTCOMES = ['sent_reported', 'received_reported', 'contact_attempted', 'delivery_failed_reported', 'declined_reported'];
    private const BASES = ['explicit_opt_in', 'requested_by_customer', 'contract_related'];

    /** Key => label. Templates are generic drafts; no caller-supplied document data enters them. */
    public static function events(): array {
        return array_map(static fn(array $event): string => $event['label'], self::TEMPLATES);
    }
    public static function channels(): array { return self::CHANNELS; }
    public static function outcomes(): array { return self::OUTCOMES; }
    public static function bases(): array { return self::BASES; }

    public static function draft(string $event): ?array {
        $draft = self::TEMPLATES[$event] ?? null;
        if (!$draft) return null;
        $draft['body'] = str_replace('\\n', "\n", $draft['body']);
        $draft['event'] = $event;
        $draft['status'] = 'draft_only';
        $draft['notice'] = match ($draft['classification']) {
            'marketing' => 'Marketing: requires recorded valid explicit opt-in, sender identification, contact details, functional unsubscribe and current suppression checks. No sending from this plugin.',
            'requested_offer' => 'Requested offer: verify customer request, sender identification, contact details, applicable unsubscribe and suppression requirements before any external delivery. No sending from this plugin.',
            default => 'Contract-related: verify recipient, current document status, authority, communication purpose, applicable consent and suppression requirements. Never include promotional content, a signature token, or contract/financial/personal details in this notice. No sending from this plugin.',
        };
        return $draft;
    }

    /** Normalizes a manual account of external activity, not a verified delivery.
     * An enclosing authenticated handler must derive actor and timestamp server-side,
     * bind the record to its document/version/customer, and authorize the operation.
     * Evidence references are opaque internal identifiers, not free text, links, or messages.
     */
    public static function manual_log(array $input): ?array {
        $keys = ['event', 'channel', 'outcome', 'basis', 'evidence_ref', 'actor', 'recorded_at'];
        if (array_diff(array_keys($input), $keys) || array_diff($keys, array_keys($input))) return null;
        foreach (['event','channel','outcome','basis','evidence_ref'] as $key) {
            if (!is_string($input[$key])) return null;
        }
        $draft = self::draft($input['event']);
        if (!$draft || !in_array($input['channel'], self::CHANNELS, true) ||
            !in_array($input['outcome'], self::OUTCOMES, true) || !in_array($input['basis'], self::BASES, true)) return null;
        if ($draft['classification'] === 'marketing' && $input['basis'] !== 'explicit_opt_in') return null;
        if ($draft['classification'] === 'requested_offer' && $input['basis'] !== 'requested_by_customer') return null;
        if ($draft['classification'] === 'contract_transaction' && $input['basis'] !== 'contract_related') return null;
        if (!preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]{0,63}\z/D', $input['evidence_ref'])) return null;
        if (!is_int($input['actor']) || $input['actor'] < 1 || !is_int($input['recorded_at']) || $input['recorded_at'] < 1) return null;
        return [
            'event' => $input['event'],
            'classification' => $draft['classification'],
            'channel' => $input['channel'],
            'outcome' => $input['outcome'],
            'basis' => $input['basis'],
            'evidence_ref' => $input['evidence_ref'],
            'actor' => $input['actor'],
            'recorded_at' => $input['recorded_at'],
            'verification' => 'manual_report_unverified',
        ];
    }
}
