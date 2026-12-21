# SparkSprint calling system — architecture and release gates

**2026-11-28 | Status: design and dry-run only.** No live Twilio connection, number configuration, outbound calls, message delivery, or billing has been verified. The existing VoIP 0.1.1 plugin provides a manual permission-checked call preparation workflow; the Twilio provider is deliberately unavailable. This design does not change that behavior.

## Recommended first release

Start with human callbacks and an opt-in inbound AI receptionist, not bulk automated prospecting. An inbound caller can choose a human or an automated assistant, whose only jobs are explaining approved services, understanding requirements, and proposing a consultation request. A human handles quotations, disputes and sensitive matters. Do not promise that a consultation has been booked until availability and scheduling are verified.

| Component | Responsibility |
|---|---|
| SparkSprint Leads + Sales | Single lead identity, assigned caller, source, checked telephone permission, suppression, pipeline |
| VoIP | Manual preparation, scoped phone access, disposition, callback notes and follow-up |
| Twilio voice and browser device | Separate approved SparkSprint number, voice channel and authenticated provider access |
| Small independent voice service | Inbound routing; short-lived sessions; verified callbacks; bounded AI service; human fallback |
| AI receptionist | Approved public service facts only; no payment collection, no clinical or legal advice, no free-form external actions |
| Booking | Consultation request requiring confirmation; no automated external calendar/email send |
| Reporting | Actual call counts, durations, dispositions, opt-outs, human handoffs, appointment requests, verified cost |
| Audit | Policy decisions, permission version, provider event receipt and errors without raw secrets/content |

Twilio Conversation Relay is a possible managed speech/text bridge for the receptionist; the application still needs an authenticated, resilient WebSocket-capable backend. Conventional WordPress request handling does not itself prove support for long-running sockets. Start with native human voice and an inbound IVR before paying for the relay or a separate AI service. Do not claim a deployment until a test call and callback reconciliation succeed.

## Flow and safeguards

### Inbound
1. A customer calls the business number; disclose business name and the automated assistant option. Offer a human/unrecorded path, and collect an affirmative AI-processing choice before passing speech to a model.
2. Collect only business contact, business need and optional best callback time. Use existing authenticated customer identification for account-specific matters; never treat caller ID as proof of identity.
3. Offer approved services from the current catalog, never invent pricing, availability, guaranteed results, discounts or past clients.
4. Ask whether the caller wants a consultation request. Store a draft with source and permission evidence; let human staff confirm the actual appointment.
5. Transfer on request, uncertainty, sensitive data, complaints, account matters or technical failure. If nobody is available, offer a callback request, not an invented transfer or appointment.
6. Confirm what was requested; store minimal structured outcome. Disable recordings by default. No voiceprints or biometric recognition.

### Outbound
- Manual, individually reviewed callbacks to a consenting business contact first. No scraped lists, predictive dialing, random dialing, unsolicited AI calls or campaigns.
- Obtain auditable separate permission for a specific number, business identity and purpose. A website audit request, general marketing checkbox, email permission, referral, purchased contact list or a Facebook form alone does not establish permission to make automated voice calls.
- Treat synthesized AI sales calling conservatively under Canada's ADAD rules; require separate documented express authorization for automated calls to that exact number and a regulatory review before enabling any such feature. No autonomous promotional dialer in this release.
- Before every call, recheck latest permission, number changes, suppression, jurisdiction, assignment and verified provider. Uncertain timezone or permission means block. Configure narrower SparkSprint pilot hours: Mon–Fri 10:00–17:00 recipient local time, no weekends/holidays; local law may impose stricter restrictions. Limit one reviewed attempt per requested callback until staff reassess.
- A human must approve each call attempt and cost; a stale permission review or contact change invalidates approval. Reject automatic retries after ambiguous send/status results.
- An opt-out takes effect immediately across voice, CRM and appropriate messaging channel(s); do not suppress only a single lead ID if duplicates refer to the same number. Maintain audit evidence and required legal retention. CRM currently has manual reference-based suppression, not a verified global number-level policy engine.

Canadian legal baseline: CRTC requires prior express authorization for ADAD telemarketing, maintains internal do-not-call obligations and calling-hour limits. National DNCL registration/subscription and applicable exemptions need review before any telemarketing. Business-to-business exemptions do not remove every obligation. OPC requires purpose disclosure, meaningful permission and safeguards for call recordings; give a nonrecorded alternative. CASL applies separately to commercial SMS/email; no implicit voice-to-message consent. This is a conservative engineering design, not a legal determination.

## Data and controls (proposed, not migrated)

- Consent record: CRM lead ID, normalized destination, purpose, channel, company name, AI/automated voice permission separately, timestamp, collection method, wording version, evidence reference and revocation time.
- Suppression: keyed normalized phone representation, channel/global scope, reason, originating lead, timestamp, retention deadline. Never publish raw contact lists.
- Call attempt: immutable internal request ID, lead/assignment, user, policy version, reviewed consent version, request time/timezone, safe status, provider call reference when available.
- Callback event: deduplication key, provider reference, event time, status, minimal metadata. No duplicate call creation from callback retries. Store only business-needed fields; restrict detail to authorized users.
- Consultation and handoff: structured purpose, customer-preferred contact channel, requested time, status, assigned employee, escalation reason.
- No recordings, full transcripts or sensitive customer information by default. If capture is later needed, require separate notice/choice, documented retention/deletion, authorized access and vendor/legal privacy review; do not collect payment cards, passwords, health conditions or voice biometrics in AI sessions.

Server-side roles: owner manages provider settings and approves budget; managers assign leads and review permission; caller accesses only own assignments; delivery/customer roles get no unrelated calling data. Audit all settings changes without secrets. Use a separately scoped SparkSprint credential/environment and business number, secure secret storage and short-lived browser access tokens. **Never reuse, retrieve, copy or rotate someone else's or PrimeCare's credentials.** Provider webhook/relay handshake must be authenticated with the supported Twilio validator and exact request context; fail closed. No public API accepting arbitrary phone destinations. Restrict geography, rate and duration, concurrency and spend; emergency kill switch and human-only fallback; billing and policy exceptions require alert and operator review.

## Implementation and release checklist

- [x] Existing module has assigned-lead preparation, permission rechecks, manual handoff default-off and a disabled Twilio adapter.
- [x] Architecture and official documentation review.
- [ ] Validate source and dry-run policy in isolated CI; no provider credentials needed.
- [ ] Add auditable voice/AI consent records and cross-duplicate suppression; migrate with backup and tests.
- [ ] Owner confirms SparkSprint Twilio number, separate credentials, verified caller identity, policy and privacy requirements.
- [ ] Owner approves pricing, small initial spend/concurrency limits, vendor AI terms and permitted test destination.
- [ ] Build and stage browser voice and inbound routing with signed callbacks, no recording, no outbound automation. Verify token expiry, role scope, invalid signature rejection, duplicate events, timeouts and fallback with mocked events first.
- [ ] Approved test call only to owner-controlled destination: confirm actual voice routing, disclosure, human alternative, call duration/status, cost, cancellation and opt-out.
- [ ] Introduce inbound AI, exercise explicit consent, uncertain answers, prohibited data, transfer/unavailable staff, timeout and hangup. Verify the CRM request and that no unauthorized actions occur.
- [ ] Enable customer-facing routes only after owner review; monitor and stop on abnormal charges/errors. No outbound AI activation from this document.

## Acceptance evidence

Record per-case actual result, timestamp, environment and redacted evidence. Simulations must be labeled synthetic and never count toward calls, leads, customers or revenue. Permission missing, revoked, changed number, unchecked jurisdiction, unknown timezone, out-of-hours, duplicate request, absent provider, absent budget approval and AI request for human must all fail closed. A passing dry-run test is not a provider test or a live release.

## Primary sources reviewed

- CRTC: [Current Unsolicited Telecommunications Rules](https://crtc.gc.ca/eng/trules-reglest.htm), [key obligations](https://crtc.gc.ca/eng/phone/telemarketing/tobligations/rules-regles.htm), [DNCL registration](https://crtc.gc.ca/eng/phone/telemarketing/tobligations/register-inscrire.htm), [CASL FAQ](https://crtc.gc.ca/eng/com500/faq500.htm).
- Office of the Privacy Commissioner: [Recording of customer telephone calls](https://www.priv.gc.ca/en/privacy-topics/surveillance/02_05_d_14/).
- Twilio: [Voice TwiML](https://www.twilio.com/docs/voice/twiml), [Conversation Relay](https://www.twilio.com/docs/voice/twiml/connect/conversationrelay), [Conversation Relay onboarding and authentication](https://www.twilio.com/docs/voice/conversationrelay/onboarding), [Voice JavaScript SDK](https://www.twilio.com/docs/voice/sdks/javascript).
