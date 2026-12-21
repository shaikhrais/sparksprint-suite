# SparkSprint Email Automation 0.2.7
Independent WordPress administrator-only automation **draft builder and dry-run reviewer**. No actual email delivery, contact enrollment listener, live timer, external provider, scheduled job, HTTP request, marketing campaign launch or task creation. This is not an ActiveCampaign account or a complete sending platform. The UI exposes reorderable trigger, condition, wait, draft-email and internal task suggestion cards, plus explicit yes/no branch, forward jump, and end nodes.

## Architecture

- A fresh immutable flow version stores title, selected start event, at most 12 ordered steps, parent revision, operator, UTC creation time and SHA-256 canonical content digest. Save-as-revision does not modify existing flows or earlier run audit.
- Event types are manually simulated start events: enrollment, lead created, lead status changed, consent recorded, consultation booked. No event listener activates these flows automatically.
- A condition compares one CRM stage; matching continues and nonmatching stops, showing a reason. An if/else branch may select distinct forward destinations or end; a jump moves only forward. The server rejects cycles, dangling targets, unreachable nodes and missing actions. The visual map shows branch destinations; drag or keyboard reorder keeps destination identities stable and requires repair of invalid destinations. Legacy linear flows keep their digests and existing storage schema. Wait steps display relative offsets only (1–720 hours each; total at most 90 days). Action steps prepare an email draft or an internal task suggestion; no external or workflow side effects.
- Draft emails require subject, body, sender identity, sender contact and unsubscribe instruction. No recipient email address is read, displayed or stored by this module. A placeholder instruction is NOT proof a real unsubscribe endpoint works.
- A run selects a single internal CRM lead ID (or synthetic sample ID zero), one simulated event and immutable flow. A sample works with no CRM but cannot be approved. A real lead is read through the optional SparkSprint Leads table adapter; only internal ID, status, current explicit marketing consent/version/date and opt-out flags are read. Reply-only or inferred implied consent does not qualify. If the Notifications module is available, its channel-specific suppression for reference `lead-<id>` is checked as an additional denial. Missing CRM/invalid evidence fails closed. Other suppression systems must be checked independently; the adapter does not automatically consolidate all third-party lists.
- Audit records capture flow/lead internal IDs, event, context hash, draft timeline, operator, UTC times, result, review status. No recipient address. This is normal database audit history, not a tamper-proof archive. Latest 50 displayed in the administrator UI.
- Approving a CRM run requires the same administrator, per-run nonce, explicit acknowledgement of sender/consent/unsubscribe review, age <=24 hours, matching immutable flow digest and unchanged current CRM context/draft plan. An atomic transition permits exactly one approval. Approval means **reviewed dry-run only**. It does not authorize or queue delivery. No integration with the SparkSprint Mail send action.

## Sources and consent design

Workflow concepts are inspired by ActiveCampaign's official descriptions of [automation triggers](https://help.activecampaign.com/hc/en-us/articles/20317088889372-Automation-triggers-explained) and [automation actions](https://help.activecampaign.com/hc/en-us/articles/218251828-Automation-actions-explained); this is original WordPress code and not a clone or commercial integration.

Canadian commercial electronic messages generally require prior consent, sender identification/contact details and a functioning unsubscribe mechanism. The burden of proving consent rests on the sender; express consent must be recorded and may be withdrawn. See CRTC's [CASL FAQ](https://crtc.gc.ca/eng/com500/faq500.htm), [consent guidance](https://crtc.gc.ca/eng/com500/guide.htm) and [requirements](https://web.crtc.gc.ca/eng/internet/anti/reg.htm). This candidate deliberately uses an express-opt-in-only rule and no outbound delivery. It is not legal certification. Before any separately authorized future delivery, verify up-to-date suppression lists, complete applicable identification/contact details and a working unsubscribe process, honor withdrawal promptly, confirm specific approved recipients/content at delivery, and run synthetic/sandbox acceptance. Never infer marketing consent from publicly listed business contact details. Do not paste customer personal or medical information into workflow templates.

## Test and stage

Activate only in disposable/test WordPress before considering an owner-approved staging install. Use administrator account. Create flow, simulate sample, view audit offsets and blocked conditions, review one synthetic CRM opted-in lead, withdraw its consent and verify existing approval is rejected. Verify nonce and ordinary user rejection and that no outgoing request occurs. Revisions remain separate and prior runs are not silently modified. Deactivation does not remove records. No automatic cleanup or destructive uninstall; retention policy and consent/opt-out consolidation need owner review before live customer data is entered.

The rehearsal analytics panel counts latest 50 sample, reviewed, blocked and pending runs. It is not send/open/click analytics. A separate consent-safe delivery release must implement and verify enrollment events, actual timers, unsubscribe endpoint and suppression reconciliation, approved recipients/content, provider idempotency and delivery analytics; no campaign transport is enabled by this revision.


## Marketing workspace (0.2.0 candidate)

The existing Email Automation module now includes a separate Marketing workspace tab. It stores private immutable revisions for responsive templates, audience segment rules, linked campaign drafts and discount proposals. It has a structured block editor and advanced JSON view, a 12-template gallery, 18 campaign blueprints and 32 sample email steps, nested AND/OR audience rules, sandboxed desktop/tablet/mobile previews, and HTML/plain-text compilation. Draft assets are private, admin-only WordPress records. No real recipients, marketing lists or personal address fields are imported by the workspace. CRM stage/source one-lead previews and synthetic previews use explicit consent and suppression evidence; tags and topic preferences require authoritative source data and are not fabricated.

The offline execution planner models immutable approvals, deterministic keys, lease/compare-and-swap requirements, waits, pause/resume/cancel, retries and synthetic receipts. It is intentionally not a durable WordPress queue or transport. The synthetic reporting engine deduplicates provider receipts and paid orders, calculates attribution/funnel and contribution from explicit evidence, and validates restricted discount drafts. Coupon proposals never generate WooCommerce coupon codes. All public template links/images are inert in the sandbox preview; HTML rendering does not establish mail-client compatibility.

**Release gates remain open:** durable event enrollment and scheduling, real consent/preference endpoint and suppressions across sources, approved exact audience and message delivery, sender authentication, provider bounce/reply/complaint feedback, live conversion attribution, actual Gmail/Outlook/Apple Mail tests, multi-brand isolation and advanced experiments. Do not claim full 142-feature parity, actual sending, or production activation. The feature matrix is the backlog, not a completion report.


### Branded templates (0.2.1 candidate)
All 12 seeds use the official SparkSprint logo and brand palette, approved website illustrations and accessible symbol feature blocks. The structured editor can select or remove the logo and add/edit illustrated and icon blocks. Preview images are bundled (no remote network); delivery draft rendering uses only exact approved website media URLs. Actual delivery is not enabled.

### Reusable design presets (0.2.2 candidate)
Select Minimal, Executive brief, Branded hero, Editorial, Offer spotlight or Newsletter without losing content. The 12 seeded content types provide suggested defaults, and all 72 combinations are covered by the template logic matrix.

### Action buttons and activity timeline (0.2.3 candidate)
Thirteen first-party business action types are available in the structured template editor. They are labelled, inert previews with text fallback until each route is independently verified and authorized. No active action link, tracking pixel, public endpoint or mail is created. The activity timeline distinguishes provider receipts, uncertain open/click signals, explicit actions and unmeasured data; only a trusted verified event can become a reviewable candidate, never an automatic action.

### Consent ledger and rehearsal persistence (0.2.4 candidate)
New installs initialize the preference ledger; upgrades can explicitly initialize it under Consent & preferences. Real lead rehearsals fail closed until explicit CRM evidence is recorded, and withdraw/global opt-out controls are purpose-scoped. The queue store is for authorized synthetic local fixtures only, never production dispatch.

### Open estimate (0.2.5 candidate)
A static transparent 1 × 1 PNG fixture and synthetic opt-in signal rehearsal are implemented. Raw token is not persisted; the local state stores hashes, expiry and first signal. Disabled by default; no public image endpoint, email tagging, provider calls, IP/user-agent data, or real recipient tracking.

### Guided workspace (0.2.6 candidate)

The marketing workspace is organized into five accessible steps, showing only saved draft availability and linking to the native automation editor. Optional offer, library, and rehearsal tools are grouped separately. No delivery or tracking is enabled.

### 0.2.7
Newsletter subscribers is a private, separately initialized register and editorial draft. Opt-ins require explicit unchecked consent and a configured Elementor action; duplicates preserve prior withdrawal. No historical import or delivery.
