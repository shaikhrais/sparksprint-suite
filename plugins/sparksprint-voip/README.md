# SparkSprint VoIP 0.1.1

Independent WordPress 6.5+ / PHP 7.4+ module. Administrators use **VoIP** in wp-admin. Version 0.1.1 adds a responsive, keyboard-friendly calling preparation popup for authenticated Sales staff and managers. Portal can render `SparkSprint_VoIP::render_call_preparation()` in actual staff workspace; administrator previews must not display customer data. The existing private manual log and provider readiness checklist are retained.

## Calling workflow

1. Choose a CRM-linked Sales assignment within the signed-in user's scope.
2. The server rechecks active assignment, manager-reviewed telephone permission, CRM consent/opt-out, local VoIP do-not-call and any general Notifications suppression. Manual assignments without a linked CRM record cannot dial. CRM edits after the phone permission review require re-review. The stored number must form a valid international E.164 number.
3. Once the authorized provider is ready, a short-lived preview displays the exact business and number. The operator must check applicable National DNCL/internal opt-out obligations and confirm permission for this exact call. A server-signed per-user preview expires in two minutes and is invalidated if the linked record changed.
4. On separate confirmation, the server repeats checks and releases a brief manual device handoff link. The browser never auto-opens the link, never places a server-side call and never records audio. The user must click the link, review, and initiate the call in their configured external device/softphone. SparkSprint has no ability to verify external call completion or billing; record completed calls manually.

**Device handoff is disabled by default.** It requires separate owner/provider authorization, a properly configured device registered to handle telephone links, a complete admin checklist, and the explicitly named server-side boolean `SPARKSPRINT_VOIP_ENABLE_NATIVE_HANDOFF` set to true by the authorized deployment administrator. The plugin does not provision a number or provider, request a microphone, enable recording, or contain/store credentials. Changing the selected provider resets the checklist.

**Twilio browser voice is a fail-closed adapter skeleton, not a live connection.** A future owner-approved integration requires a Twilio account, approved business caller ID, server-side secrets, short-lived user-scoped access token, authenticated voice webhook and verified isolated test call. See official [Twilio Voice JavaScript SDK documentation](https://www.twilio.com/docs/voice/sdks/javascript). No Twilio SDK, access token, webhook, outbound call endpoint or credential fields are loaded here. Never put credentials in plugin settings, public assets, code commits, or chat.

## Manual records and privacy

The administrator can manually log completed calls with business reference, direction, outcome, duration, permission evidence summary and business notes. Missing outbound evidence is flagged unverified; a preexisting opt-out is flagged blocked. An opt-out outcome creates persistent do-not-call storage. Records preserve historical facts; logging a blocked call does not authorize it. Use the linked CRM numeric reference consistently across Sales, VoIP and Notifications. No phone numbers entered in manual log, patient data, recordings or secret fields. Independent systems and statutory suppression checks still require human review, and a device handoff cannot independently verify compliance or delivery.

## Tests and deployment

Run `php -l sparksprint-voip.php`, `php -l class-call-provider.php`, `node --check assets/call.js`, `php tests/call-pure.php`, and `python tests/static_check.py` for isolated local checks. Disposable local WordPress CI `tests/wp-smoke.php` additionally verifies stored linked lead/assignment scope, opt-out, stale review, popup data boundaries and unavailable provider. Neither tests nor install place calls. Browser responsive/keyboard behavior and authorized provider connection must be verified on isolated staging before activation.

No live configuration, external calls, provider spending or production activation have occurred.

## AI receptionist roadmap

See [Twilio AI calling design](../../docs/TWILIO-AI-CALLING.md) in the suite source. The proposed pilot is inbound opt-in assistance plus individually reviewed human callbacks. There is no AI receptionist or live Twilio dialer in this version; no provider credentials or activation are included.

A separate synthetic acceptance model can be exercised with `python tests/ai_policy_simulation.py`. It is not loaded by WordPress and cannot call a provider. Passing this model does not establish PHP implementation or live provider readiness.

### 0.1.3
Right-side dialer launcher, reviewed CRM number display, local numeric keypad and exact-number confirmation. The unchanged server-bound token and current consent/opt-out checks remain authoritative. Native device handoff still requires the existing separate provider authorization; Twilio browser voice is unavailable until configured. No arbitrary-number dialing, automatic calls or recording.

0.1.4: eligible caller and manager assignment rows include a phone button; clicking preselects that assignment and requests current review only if the existing provider is ready. The manual keypad is optional and collapsed. No recipient number is rendered before server review, and actual handoff remains explicit and provider-gated.

0.1.5: owner-only designated existing Twilio number setting. Selection does not alter provider routing, make calls, or grant permissions. A mismatched server-side number stops the read-only verification, and changing the designated number clears old evidence. Credential and compliance requirements remain unchanged.

0.1.6: owner-only deterministic internal extensions for eligible staff and administrator accounts, excluding customers. Extension IDs are not live carrier routes. AI receptionist setup shows proposed greeting, intent routing and safety requirements; no external agent is created, attached to a number, or authorized to call until provider prerequisites are resolved.
