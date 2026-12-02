# SparkSprint sales automation architecture — 2026-11-28

## Objective
One CRM and three independently installable workspaces: Kanban, email automation, SMS/WhatsApp. No paid advertising or outbound campaigns until owner approval and tested consent, identity, provider, unsubscribe and delivery controls. Existing website and branding remain unchanged.

| Workstream | Reads from / writes to | Acceptance gate |
|---|---|---|
| Kanban | Existing Leads table and canonical stage names; don't duplicate contacts. Sales assignments remain authoritative for staff. | Authorized move, persisted stage, keyboard alternative, stale update rejected, role boundary, phone/tablet layout |
| Email automation | CRM event + immutable workflow version; queue references lead ID; check fresh opt-out and channel consent at execution. | Dry-run trigger, wait, branch and draft action; approval gate, retry/restart, no external transmission |
| SMS/WhatsApp | Dedicated channel consent, template approval, suppression records and outbound intent queue; provider delivery status separately tracked. | Exact-recipient checks, opted-out contact blocked, no credentials in source, approved template requirement, dry-run only in initial release |
| Meta Leads | Authenticated Page/form notifications and retrieval; durable ID queue imports into canonical CRM, no marketing consent inferred. | Meta app approval or authorized first-party test, signed test event, duplicate replay and delivery to CRM; live site unchanged until approval |

## Initial customer acquisition automation (drafts only)
1. Free website audit: new eligible inquiry → staff task → acknowledgement draft → wait for consultation → optional follow-up review; stop upon reply or opt-out.
2. Appointment: booking request → confirmation draft → reminder drafts at configured intervals; do not send without appropriate permission.
3. Proposal: quote sent/recorded → follow-up task after two business days → review/stop after decline or reply.
4. Customer onboarding: Won → create project checklist and service delivery tasks → welcome draft → regular performance reports.
5. Renewal: upcoming renewal → internal review → customer-approved service notice, no advertising by default.

## Shared guardrails
- No implied permission from a phone number, publicly listed email, form submission alone, or historic customer record. Preserve consent source, wording, timestamp, scope, and opt-out. A consent request itself can be a commercial message; use opt-in pages. Before a real commercial message, confirm sender/identity/contact information, actual unsubscribe mechanism, and valid consent under CASL. Do not treat software output as legal compliance certification.
- SMS and WhatsApp require separate documented opt-in. WhatsApp template approval is required for business-initiated messages outside the platform's customer-service window. Do not assume local template review is Meta/Twilio approval. Use a dedicated SparkSprint Twilio subaccount and least-privilege credentials; don't reuse PrimeCare credentials. Provider costs, quotas, and actual deliverability need approval and verification. Pause on ambiguous send outcome rather than retrying a potentially delivered message.
- Keep credentials in server-side secret management. Never print secret values in browser or commit them. Live dispatch initially disabled. No bulk send in initial candidate, no automated contact scraping.
- Admins retain access; staff access is bounded by existing role and lead assignment. Keep PII out of analytics and operational logs. Use synthetic fixtures only for QA.

## Research sources
- ActiveCampaign trigger model: https://help.activecampaign.com/hc/en-us/articles/218788707-Automation-triggers-explained
- CRTC CASL requirements: https://crtc.gc.ca/eng/internet/anti/reg.htm and https://crtc.gc.ca/eng/com500/guide.htm?wbdisable=true
- Twilio WhatsApp concepts and template restrictions: https://www.twilio.com/docs/whatsapp/key-concepts and https://www.twilio.com/docs/content/session-definitions
- Meta lead webhooks: https://developers.facebook.com/docs/graph-api/webhooks/getting-started/webhooks-for-leadgen/

## Current verification status
Meta corporation verification submitted; service estimates about 2 business days. Meta Leads candidate exists, 11 source checks, PHP 8.4 syntax and 10 isolated synthetic fixture checks passed; WordPress runtime still unverified. Hostinger staging provisioning completed but admin redirect currently fails. Test in isolated WordPress and require owner approval before production changes or external communication.
