# SparkSprint Campaign Planning 0.2.0

Private WordPress admin-only campaign plans, owner approval and manual performance tracking. Existing agency/unassigned records remain compatible. Activate on disposable staging, open **Campaign Planning** in WP admin. New campaigns can be bound to an existing published/private customer business (with configured status), or kept agency/unassigned. Ownership is fixed after creation and checked against both the private record and its parent. Filter records by customer; a customer-linked campaign includes a link to that customer's monthly artwork calendar for the campaign's start month.

Record the channel, proposed CAD budget, date range, audience, objectives and KPI goals. Submit for review, return to draft, then record actual owner authorization with evidence. Start internal tracking and eventually complete with measured outcomes and sources, or explicitly note no data. Archive is terminal. Artwork review and manual publishing queue are in Content Approval and require separate customer decisions and verified content permissions. Campaign approval does not approve the artwork, authorize advertising spend, or imply an actual launch.

No API integration, ad spend, messages, automatic publication, actual launch, fabricated performance or audience scraping. Approval is an administrator's record, not independent validation.

Storage: private custom post type, custom admin interface, disabled REST/UI/public routes and WordPress export, admin capability for every action; no automatic deletion on deactivate. Workflow history includes user ID and UTC time but is not immutable compliance evidence. Stale versions are detected before saving, not atomic concurrent locking. Keep regulated patient data, credentials and sensitive personal information out of the plan.

Staging tests include creation, invalid dates and budgets, approval without evidence rejection, valid approval, tracking (no external action), evidence/no-data completion, and customer-specific immutable association. Static checks and disposable WordPress runtime suite are provided; this development environment cannot execute PHP itself.
