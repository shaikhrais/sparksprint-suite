# SparkSprint Delivery Projects

Independent plugin version 0.1.0. WordPress 6.5+, PHP 8.0+. No paid dependencies or required companion plugin.

## Staging usage

Install the ZIP and activate on staging only. Select **Delivery projects** in wp-admin and create a named project with its internal scope, assigned WordPress user, due date and status. The **Delivery tasks** submenu provides related records. Copy the parent project's ID from the project list into each task. Task lists link back to their project. Manage task status, assignment and due date separately.

Only administrators (users with manage_options and the edit capability) may list or edit these private records. Assignment to a service delivery staff member is an administrative tracking field, not a role or permission grant. There is no public shortcode, REST access, upload or communication. A staff-only workspace and customer access are deferred until the role model, object ownership and cross-record authorization are tested. Do not enter PHI, financial credentials, payment details or confidential customer data in free-text project titles or scope.

Validation uses allowed status values, calendar-date checking, site-member assignment validation, parent-project existence/type check, nonce and explicit capability checks. Invalid details are not saved; standard WordPress title updates may still be saved. Private storage is forced for normal records; drafts and trash may occur through normal WordPress lifecycle. Deleting a project does not delete its tasks automatically; reassign tasks or review missing-parent rows before removal. No automatic outbound actions, progress calculation, approval, recurring tasks or customer integration. Site administrators must establish a data retention/backup policy; deactivating or deleting the plugin intentionally does not delete WordPress records.

## Acceptance checks

On a clean staging site, activate independently. Create project and task, verify valid due date, statuses and assignee appear in list. Attempt invalid calendar date, missing project, wrong post type, invalid user and invalid status; existing metadata must remain unchanged. Check non-admin/editor/subscriber access to admin list and direct edit is denied, public search and REST are not exposed, and no messages or external calendars are created. Delete/restore synthetic project and observe task's parent status. Confirm data survives deactivation/reactivation. Test with a non-SparkSprint theme.

No PHP/WordPress runtime in development environment; static checks executed and PHP date test included for future execution. Not production ready until staging runtime verification.
