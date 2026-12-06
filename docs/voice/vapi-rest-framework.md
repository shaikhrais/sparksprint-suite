# SparkSprint AI Call Centre — REST-first framework

## 1. Provider ownership
- Vapi REST API: https://api.vapi.ai, authenticated by the repository secret `VAPI_API_KEY` in a trusted runner.
- Twilio: retain the existing paid Canadian telephone number and its messaging settings. No number deletion, replacement or import.
- SparkSprint ERP: owns routing policy, staff directory, leads, bookings, support, workflow queue, consent evidence and audit history.
- No secret is included in this file. Never transfer the API key into the browser/client or CRM records.

## 2. Migration and release sequence
1. Run the existing manual Vapi connection check workflow and require HTTP 200.
2. Read the intended Vapi organization’s assistants, tools, squads and phone numbers. Review exact inventory and reconcile with the dashboard; never operate on a different organization.
3. Preserve existing phone assets and any historical records. Retire only the specifically approved old configurations after dependency review and verified replacement; no blanket delete operation.
4. Create seven detached SparkSprint QA assistant configurations and native end-call tool. Verify the saved IDs and prompts.
5. Deploy an isolated QA ERP callback with its own Vapi custom credential. Bind the nine approved function tools to that endpoint, not arbitrary destinations.
6. Configure the reception-to-specialist handoffs. Verify each saved squad member and the approved transfer directory.
7. Test with a fictional inquiry using an isolated browser voice call; verify exactly one CRM record and audit entry.
8. Test denial, duplicate callback, unknown extension, after hours, no answer, and provider failure. No outbound calls, promotional messages or real customer data during QA.
9. Only after verified QA and explicitly approved routing cutover attach the existing number. Retain original routing settings for rollback. Keep Canadian SMS separate.
10. Validate live carrier call and receipt in CRM before reporting operational.

## 3. Agent and tool register
| Assistant | Function tools |
|---|---|
| Reception | directory_lookup, request_callback |
| Sales | service_catalogue, create_lead_draft |
| Booking | availability_read, request_consultation |
| Support | create_ticket_draft |
| Billing | request_billing_callback |
| Technical | service_catalogue, create_ticket_draft |
| Callback | request_callback, contact_preference |

Native tools: endCall, handoff, transferCall. A human destination must be a verified number or SIP address, optionally with a supported extension.

## 4. Inquiry flow
Caller asks for service → AI explains it is an assistant → asks permission to record the inquiry → collects only needed contact and request details → calls approved function → ERP authenticates the provider request and checks allowed assistant/tool combination → validates inputs and consent → deduplicates by call/tool reference → writes the draft and audit event → returns confirmation.

| Tool | Target |
|---|---|
| directory_lookup | Staff directory, no private destination disclosed |
| service_catalogue | Approved public service details |
| availability_read | Approved calendar availability |
| create_lead_draft | CRM Leads |
| request_consultation | Booking request; not a confirmed appointment |
| create_ticket_draft | Support |
| request_billing_callback | Workflow review |
| request_callback | Workflow follow-up |
| contact_preference | Preference review; no marketing authorization by default |

Use a separate server credential in Vapi's server configuration (`credentialId`), never the Vapi account API key as webhook authentication. Reply synchronously with HTTP 200 and a results array matching each toolCallId. Each result or error must be a flat string. Do not return sensitive records or raw transcripts.

## 5. Current evidence
- Local candidate: seven planned profiles, nine function contracts, five synthetic CRM outcome mappings, 274/274 local automated tests.
- Direct API check workflow exists, but no verified run has been reported.
- No live SparkSprint assistants, provider tool attachments, authenticated QA webhook, or production calls verified. The last connector inventory disagreed with the dashboard; do not mutate until the direct API reconciles the account.

## Official references
- https://docs.vapi.ai/api-reference/assistants/create
- https://docs.vapi.ai/api-reference/tools/create
- https://docs.vapi.ai/api-reference/squads/list
- https://docs.vapi.ai/api-reference/phone-numbers/list
- https://docs.vapi.ai/tools/custom-tools
- https://docs.vapi.ai/server-url/server-authentication
- https://docs.vapi.ai/tools/transfer-call/setup
- https://docs.vapi.ai/assistants/quickstart
- https://docs.vapi.ai/phone-numbers/inbound-sms/
