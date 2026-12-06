# SparkSprint Vapi clean start — 40 acceptance checkpoints

Rules: Use the official REST API. Never log secrets, caller details, recordings or full provider responses to this public repository. Keep the paid Twilio number and SMS settings. No blanket deletion, no outbound calls or real personal data in QA. The source of truth for the intended organization is the direct API inventory reviewed against the owner’s dashboard. Treat cleanup and activation as separate release stages.

## A. Authentication and inventory (6)
- [ ] A01 Run the GitHub Vapi connection check; require HTTP 200 for assistants, tools, squads and phone numbers.
- [ ] A02 Confirm the API key belongs to the intended organization and rotate any exposed credential.
- [ ] A03 Obtain the complete paginated assistant, tool and squad inventory, privately.
- [ ] A04 Confirm the number ID, ownership, voice settings, SMS settings and current routing privately.
- [ ] A05 Review dependencies and preserve required configuration and historical records securely.
- [ ] A06 Approve the exact retirement list, excluding phone numbers, billing, recordings, logs, credentials and provider connections unless separately authorized.

## B. Clean start and retirement (5)
- [ ] B01 Verify an approved rollback procedure before detaching old routing.
- [ ] B02 Review old squads and their member dependencies.
- [ ] B03 Review old assistants and phone/squad dependencies.
- [ ] B04 Review reusable tools and dependencies.
- [ ] B05 Verify retirement of the individually approved old configurations, preserve the number, and re-list resources. No claim of deletion without provider confirmation.

## C. Seven detached SparkSprint agents (7)
- [ ] C01 Reception: disclose AI, classify calls, ask name or extension.
- [ ] C02 Sales: service info and consented inquiry draft.
- [ ] C03 Booking: read availability and capture preferred consultation time.
- [ ] C04 Support: issue intake and ticket draft.
- [ ] C05 Billing: no account disclosure; human review request.
- [ ] C06 Technical: website issue triage; no passwords.
- [ ] C07 Callback: consented callback request and preference handling.

Each saved assistant must have a verified ID, reviewed prompt, approved voice/model, native Hang Up tool, and no telephone assignment in QA.

## D. Nine reusable ERP functions (9)
- [ ] D01 directory_lookup — exact staff name/extension; no private destination disclosure.
- [ ] D02 service_catalogue — reviewed service facts.
- [ ] D03 availability_read — actual calendar only; never invent availability.
- [ ] D04 create_lead_draft — CRM lead with separate contact consent.
- [ ] D05 request_consultation — booking request, not confirmation.
- [ ] D06 create_ticket_draft — support record.
- [ ] D07 request_billing_callback — authorized billing review task.
- [ ] D08 request_callback — follow-up task; no outbound call.
- [ ] D09 contact_preference — records preference independently from marketing permission.

Every function has a narrow input schema, dedicated authenticated ERP callback, verified matching assistant, bounded response, timeout and idempotency test.

## E. Native routing and ERP integration (6)
- [ ] E01 Native endCall tool and closing conditions.
- [ ] E02 Native squad handoffs: receptionist to six specialists.
- [ ] E03 Native human transfer to verified, owner-approved directory destinations only.
- [ ] E04 Deploy isolated authenticated QA callback and verify separate server credential.
- [ ] E05 Verify CRM persistence and audit event for a consented caller request.
- [ ] E06 Verify denied permission, duplicate retry, invalid data, after hours and transfer failure handling.

## F. QA and controlled activation (7)
- [ ] F01 Browser Talk test without a phone number: receive a fictional inquiry.
- [ ] F02 Verify one lead/booking record and its audit event in QA.
- [ ] F03 Verify each specialist route and call ending.
- [ ] F04 Verify approved staff directory, name ambiguity and unavailable fallback.
- [ ] F05 Verify no unintended messages, outbound calls, billing or customer disclosure.
- [ ] F06 Approve carrier routing change and verify existing number/SMS remain intact.
- [ ] F07 Place an owner-approved live test call; verify actual inquiry delivery and record ID. Confirm rollback and report production verification separately.

## Evidence status
Local suite: 274/274 automated tests passed (not live provider verification). The 40 release checkpoints remain unmarked until exact evidence is obtained. Do not conflate local tests with this checklist. Connected plugin previously returned 11 old assistants, 9 tools, and one number; direct API counts and exact organization still need verification. No live SparkSprint agent creation or route cutover confirmed.

## Official sources
- https://docs.vapi.ai/api-reference/assistants/create
- https://docs.vapi.ai/api-reference/tools/create
- https://docs.vapi.ai/api-reference/squads/list
- https://docs.vapi.ai/api-reference/phone-numbers/list
- https://docs.vapi.ai/tools/custom-tools
- https://docs.vapi.ai/server-url/server-authentication
- https://docs.vapi.ai/tools/transfer-call/setup
- https://docs.vapi.ai/tools/hang-up/configuration
- https://docs.vapi.ai/assistants/quickstart
- https://docs.vapi.ai/phone-numbers/inbound-sms/
