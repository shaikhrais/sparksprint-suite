# SparkSprint Delivery Projects

Independent plugin version 0.1.0. WordPress 6.5+, PHP 8.0+. No paid dependencies or required companion plugin.

## Staging usage

Install the ZIP and activate on staging only. Select **Delivery projects** in wp-admin and create a named project with its internal scope, assigned WordPress user, due date and status. The **Delivery tasks** submenu provides related records. Copy the parent project's ID from the project list into each task. Task lists link back to their project. Manage task status, assignment and due date separately.

Only administrators (users with manage_options and the edit capability) may list or edit these private records. Assignment to a service delivery staff member is an administrative tracking field, not a role or permission grant. There is no public shortcode, REST access, upload or communication. A staff-only workspace and customer access are deferred until the role model, object ownership and cross-record authorization are tested. Do not enter PHI, financial credentials, payment details or confidential customer data in free-text project titles or scope.

Validation uses allowed status values, calendar-date checking, site-member assignment validation, parent-project existence/type check, nonce and explicit capability checks. Invalid details are not saved; standard WordPress title updates may still be saved. Private storage is forced for normal records; drafts and trash may occur through normal WordPress lifecycle. Deleting a project does not delete its tasks automatically; reassign tasks or review missing-parent rows before removal. No automatic outbound actions, progress calculation, approval, recurring tasks or customer integration. Site administrators must establish a data retention/backup policy; deactivating or deleting the plugin intentionally does not delete WordPress records.

## Acceptance checks

On a clean staging site, activate independently. Create project and task, verify valid due date, statuses and assignee appear in list. Attempt invalid calendar date, missing project, wrong post type, invalid user and invalid status; existing metadata must remain unchanged. Check non-admin/editor/subscriber access to admin list and direct edit is denied, public search and REST are not exposed, and no messages or external calendars are created. Delete/restore synthetic project and observe task's parent status. Confirm data survives deactivation/reactivation. Test with a non-SparkSprint theme.

No PHP/WordPress runtime in development environment; static checks executed and PHP date test included for future execution. Not production ready until staging runtime verification.

## 0.2.0 — Mapped customer onboarding and delivery acceptance
This is a separate, private client-facing workflow, not a legal signature, contract, payment authorization or publication. Existing project/task internal scope and assignments are preserved. Administrators open Delivery projects → Client reviews, enter an existing project ID and current explicitly mapped customer business ID, and draft safe customer-facing fields. The first review binds the project permanently to that exact business and original dedicated customer identity; conflicting mappings are refused. Reassignment revokes access and never transfers historical acceptance. Contact the administrator for a separately scoped project when the owner changes.

- **Onboarding:** record actual brief/scope, brand context (or documented reason not applicable), access plan without credentials, delivery/review path; submit only when these checklist items and scope/criteria/evidence are documented.
- **Delivery milestone:** document customer-safe delivered scope, explicit acceptance criteria, evidence reference and optional target date independently of the internal project.
- **Draft → submit:** only an explicit submission shows the customer-safe revision. Internal drafts and internal tasks never appear in the customer portal.
- **Customer review:** the signed-in, uniquely mapped dedicated customer sees the submitted text and SHA-256 exact revision fingerprint. Acceptance requires explicit confirmation; a change request requires feedback. Both are version-checked and nonce-checked. Changes permit a new draft revision and separate resubmission; accepted records cannot be rewritten.
- **Evidence:** append-only bounded event ledger (40 maximum, reserves room for actual customer decision) stores revision, timestamp, actor, state, exact payload and fingerprint; stale competing updates are refused. Near retention bound, use a separately scoped milestone rather than deleting history.
- Administrators retain management access; existing staff assignments do not confer review authority. The customer portal hook shows the workspace only to a genuine dedicated mapped customer; administrator preview and guest do not expose it. No external notifications, messaging, payment, contract signature, file attachments or public/REST endpoints.

Verify WordPress/CDN page-cache policies before live use. The new synthetic WordPress smoke covers onboarding completion, private draft/tenant isolation, exact fingerprint and version guards, request changes, final acceptance, new delivery milestone, reassignment, guest and administrator preview.

## 0.2.1 — Source-linked order-to-delivery assignment

In ERP → Delivery projects → Client reviews, preview the **root** of a canonical private Commerce order. The existing Commerce API accepts a current, positive, fully manually reconciled and closed order, not an invoice/open/void/unmapped order. The order must match an active/onboarding business and its unique dedicated customer owner. The administrator sees the exact order reference, current revision, recorded amount and scope, then explicitly confirms one eligible delivery staff member (or an administrator).

The bridge privately creates one planned project and one starter onboarding task for that assigned user. It preserves the root/revision, owner/business and scope digest, binds the existing project review mapping immediately, and does not copy internal order description or pricing to the staff task. Existing staff task dashboards can update assigned work to review and record time; administrators retain completion and customer-facing draft/review authority. A repeated request returns the existing intact project/task rather than overwriting assignments. A revised source order, deleted/trashed, conflicting or incomplete prior project fails closed for administrator reconciliation. Do not permanently delete historical order-linked projects as part of routine operations. No gateway call, email, publication or provider reconciliation is performed. This is an explicit owner-approved handoff, not an unattended automation.

Monthly reporting can now capture submitted, changed and accepted onboarding/delivery review events for the selected UTC month, bounded to 100 exact currently mapped records and marked partial when capped. These are internal service acceptance records, not legal signatures. Text, criteria, evidence references, feedback and private task logs are not copied into monthly reports. The existing report capture/share controls apply.

Developer references reviewed: WordPress capability checks (https://developer.wordpress.org/plugins/security/checking-user-capabilities/), action hooks (https://developer.wordpress.org/plugins/hooks/), and WooCommerce HPOS extension compatibility (https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/recipe-book/). No direct WooCommerce storage access is added; only the existing private Commerce ledger adapter is used.

Staging acceptance: run the disposable WordPress smoke suite for exact/repeated assignment, denial of stale or unrelated account, private task linkage, order correction after assignment, review/customer isolation, and the report runtime for exact monthly approval rows. Payment reconciliation or real customer communication must be independently authorized.

## 0.2.2 — Assigned account manager oversight

The existing account workspace can use `SparkSprint_Project_Acceptance::account_summary($business)` for current project status and latest review-state counts only (bounded to 100 projects and 100 review records, with an explicit partial indicator). It returns null for unavailable/denied/ambiguous customer or manager mappings, rather than implying zero work. Dedicated account managers must have the existing manager capability, be the exact single current assignment and pass `SparkSprint_Account_Management::owns()`; administrators may read the same scoped summary. Project or review payloads, IDs, titles, notes and evidence references are not returned. Historical records no longer matching the customer's current owner are excluded; a manager transfer immediately revokes the previous manager's summary access.
