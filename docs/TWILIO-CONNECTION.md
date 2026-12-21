# Twilio connection phase 1: read-only
The existing VoIP plugin now contains an owner-only connection check. The
Messaging plugin remains dry-run only; Voice remains non-dialing. No new system.
Use a dedicated Twilio account/subaccount for SparkSprint. Prefer a Restricted
API key scoped to read owned phone numbers; use a Standard key if required.
Do not use the account master auth token in the application. Do not put secrets
in public source control, WordPress options or chat. Configure private hosting
environment variables or wp-config constants:

- SS_TWILIO_ACCOUNT_SID
- SS_TWILIO_API_KEY
- SS_TWILIO_API_SECRET
- SS_TWILIO_PHONE_NUMBER (E.164)

The account owner enters credentials via the secure hosting configuration.
Check the number via the existing VoIP admin screen. Only status, capability
booleans, and check time are persisted. A successful check is not call/message
delivery evidence. Live voice needs an approved number and TwiML application,
short-lived server-issued access tokens, signed provider callbacks, a permitted
test destination and cost authorization. Messaging needs an approved sender,
channel consent, suppression, templates, and an isolated test. Keep external
sends disabled pending separately approved implementation and verification.

Official references:
https://www.twilio.com/docs/iam/api-keys
https://www.twilio.com/docs/phone-numbers/api/incomingphonenumber-resource
https://www.twilio.com/docs/iam/test-credentials
https://www.twilio.com/docs/voice/sdks/javascript
