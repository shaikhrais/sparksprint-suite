<?php
/** Original editable B2B agreement and offer starter templates. No live terms or prices. */
namespace SparkSprint\Contracts;

final class Templates {
    /** Stable seed identifiers; templates are drafts, never approved contracts. */
    public static function catalog(): array {
        $common = <<<'TEXT'
DRAFT FOR REVIEW — NOT APPROVED FOR SIGNATURE
This draft must be completed, reviewed for the actual engagement, and approved before issue. Terms are proposed, not legal advice. This template is intended for business-to-business services only.

1. Parties and contacts
Service provider: Spark Sprint Media Inc. ("Agency").
Client legal business name: {{CLIENT_LEGAL_NAME}}.
Client authorized representative and title: {{CLIENT_SIGNER_AND_TITLE}}.
Agency authorized representative and title: {{AGENCY_SIGNER_AND_TITLE}}.
Client business communications: {{CLIENT_EMAIL}}.
Agency communications: {{AGENCY_EMAIL}}.
Effective date: {{EFFECTIVE_DATE}}.

2. Scope and boundaries
{{SERVICE_SCOPE}}
Deliverables, quantities, milestones and acceptance criteria: {{DELIVERABLES_AND_ACCEPTANCE}}.
Client inputs, access and approvals required: {{CLIENT_RESPONSIBILITIES}}.
Excluded work: {{EXCLUSIONS}}.
Changes or additional services require a mutually approved written change with price and timeline adjustments before work begins. Neither party is committed to unapproved changes.

3. Fees and payment
Currency: {{CURRENCY}}. Service fees, taxes, third-party costs and invoice due dates: {{FEES_AND_TAXES}}.
Payment schedule and billing method: {{BILLING_SCHEDULE}}.
No payment or third-party expenditure is authorized merely by viewing an offer. Any advertising or software expenditure requires an agreed budget, billing party and separate approval where needed.

4. Delivery and approvals
Proposed timing and dependencies: {{PROJECT_SCHEDULE}}.
Client review window, revision limits and approval process: {{REVIEW_AND_REVISIONS}}.
Delays caused by outstanding access, feedback, approvals or dependencies may require an agreed new schedule. Agency will not claim or guarantee specific rankings, sales, leads or platform outcomes.

5. Ownership, confidentiality and data
Rights in custom deliverables, pre-existing tools, licensed third-party material, source files and handover: {{INTELLECTUAL_PROPERTY_TERMS}}.
The parties will use confidential business information only for this engagement, with any necessary exceptions, permitted disclosures and retention/deletion arrangements described here: {{CONFIDENTIALITY_AND_DATA_TERMS}}.
Client must authorize access to its accounts and supplied material. Agency must use appropriate access controls and avoid sharing credentials in the agreement or ordinary email. Personal data, regulated information and provider access require a separately reviewed arrangement when applicable.

6. Term, cancellation and exit
Term, renewal (if any), notice, cancellation, completion charges, treatment of unused funds and transition: {{TERM_AND_EXIT_TERMS}}.
Rights and duties surviving completion or termination: {{SURVIVING_TERMS}}.

7. Disputes and legal review
Governing law, dispute process, remedies, liability allocation, indemnities and other mandatory terms: {{REVIEWED_LEGAL_TERMS}}.
The parties should seek appropriate legal advice and verify that the wording matches their actual rights, obligations and jurisdiction. Do not presume that this draft resolves either party's legal or regulatory obligations.

8. Signatures and document records
By signing the final agreed version, each signer confirms their authority to bind the relevant business, intention to sign, and agreement to the final displayed terms. Electronic signing must be voluntary; an alternative signing method and a retained, accessible copy should be available. Signing is distinct from reviewing or requesting revisions. The final signed version and evidence must be retained separately from later amendments.
TEXT;
        $offer = <<<'TEXT'
DRAFT OFFER — NOT APPROVED FOR ISSUE; NON-BINDING UNTIL FINAL AGREEMENT
Prepared by Spark Sprint Media Inc. for {{CLIENT_LEGAL_NAME}}.
Contact: {{CLIENT_CONTACT_AND_EMAIL}}.
Offer date: {{OFFER_DATE}}. Valid until: {{OFFER_EXPIRY}}.

Business need: {{BUSINESS_NEED}}.
Proposed service and outcome: {{SERVICE_SCOPE}}.
Included deliverables, quantities and review milestones: {{DELIVERABLES_AND_ACCEPTANCE}}.
Inputs, access, deadlines and exclusions: {{DEPENDENCIES_AND_EXCLUSIONS}}.
Price, currency and taxes: {{FEES_AND_TAXES}}.
Payment/billing schedule and duration: {{BILLING_SCHEDULE}}.
Third-party costs and approved budget, if applicable: {{THIRD_PARTY_COSTS}}.
Timing: {{PROJECT_SCHEDULE}}.
Next step: Review the offer, request changes or ask for a final written agreement. Viewing an offer, requesting a quote or receiving a communication is not acceptance of a binding service agreement, consent to electronic marketing or authorization to charge funds. No specific traffic, ranking, leads, revenue or platform outcomes are promised.
TEXT;
        $scopes = [
            'website' => [
                'Website development', 'one_time',
                'List exact pages, features, accessibility target, devices, forms, integrations, domain and hosting responsibility, backups and acceptance test. Identify migration, content entry, ongoing maintenance and any third-party subscriptions as included or excluded. Launch requires written approval; credentials must be exchanged securely.',
            ],
            'website-maintenance' => [
                'Website maintenance', 'recurring',
                'Specify sites covered, backup/restore scope, update schedule, monitoring, support hours and response targets, reporting, approved changes, expected client input and exclusions. Specify how major redesigns, emergency recovery and external service charges are handled.',
            ],
            'seo' => [
                'SEO and local visibility', 'recurring',
                'Specify audit frequency, pages, technical fixes, content deliverables, approved directories and reporting metrics. Identify responsibility for analytics and search console access and platform verification. No ranking, traffic, indexing or conversion guarantee; no purchased reviews or misleading business listings.',
            ],
            'social-media' => [
                'Social media management', 'recurring',
                'Specify platforms, post and creative quantities by format, calendar, revision rounds, approval deadlines, reporting period, and publishing responsibilities. Identify moderation, inbox response, ad spend and extra content as included or excluded. Obtain written approval for content and publication; client retains authority over account access.',
            ],
            'graphic-design' => [
                'Graphic design', 'one_time',
                'Specify design quantities, dimensions, formats, editable/source file delivery, accessibility or brand requirements, revision rounds, approval criteria and delivery dates. Identify client assets, stock licences, printing, fonts and third-party material as included or excluded.',
            ],
            'digital-advertising' => [
                'Digital advertising management', 'recurring',
                'Specify campaigns, platforms, creative and landing pages, monitoring/reporting frequency, attribution and management fee separate from media spending. Record platform billing party, currency, exact spend limit and approval process; no campaign launch, budget increase or financial commitment without appropriate approval. No lead, ROI or conversion guarantees.',
            ],
            'website-audit' => [
                'Website audit offer', 'one_time',
                'Specify pages, audit categories, access permitted, report contents, findings limitations and delivery date. Audit is informational, not a security penetration test or authorization to modify systems. One audit per business if that limitation is confirmed by the agency before issue; no obligation to purchase subsequent services.',
            ],
            'custom-project' => [
                'Custom agency project', 'custom',
                'Describe exact work, deliverables, dependencies, milestones, exclusions, recurring or one-time items, third-party costs, acceptance and approved change process. Use the agreement fields to document the actual arrangement.',
            ],
        ];
        $result = [];
        foreach ($scopes as $slug => [$title, $billing, $scope]) {
            $guidance = "\n\nService-specific drafting checklist (resolve in scope and remove before issue):\n" . $scope;
            $result[$slug . '-agreement'] = [
                'title' => $title . ' agreement', 'kind' => 'agreement', 'billing' => $billing,
                'status' => 'draft_legal_review', 'body' => $common . $guidance,
            ];
            $result[$slug . '-offer'] = [
                'title' => $title === 'Website audit offer' ? $title : $title . ' offer',
                'kind' => 'offer', 'billing' => $billing,
                'status' => 'draft_legal_review', 'body' => $offer . $guidance,
            ];
        }
        return $result;
    }

    public static function get(string $slug): ?array {
        return self::catalog()[$slug] ?? null;
    }

    /** Unique, stable list of unresolved placeholders in display order. */
    public static function placeholders(string $body): array {
        preg_match_all('/\{\{([A-Z][A-Z0-9_]{1,79})\}\}/', $body, $matches);
        return array_values(array_unique($matches[1] ?? []));
    }
}
