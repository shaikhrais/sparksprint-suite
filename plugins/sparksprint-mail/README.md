# SparkSprint Mail Suite 0.2.0

WordPress 6.5+ / PHP 7.4+ module. Open **Mail** in wp-admin for the owner-only mail transport. Staff access is separate and read-only.

## Built interface
- Inbox and Sent: explicit user clicks initiate a read-only TLS IMAP query, showing the latest 20 messages. Sent is discovered only if exactly one conventional Sent folder is recognized.
- Read individual messages: bounded plain-text UTF-8 MIME preview, inert escaped text, no HTML, image loading, attachments, marking read, deletion, or mailbox mutation.
- Compose: editable single-recipient text email, internal business reference, subject and plain text. Preview shows the exact recipient and message.
- Reply / Forward: prepares an editable plain-text draft with an original excerpt. Reply prefills a single parseable From address; forward leaves the To field empty. These are new messages, not thread-preserving MIME replies, and attachments are not forwarded.
- Manual delivery only: enabled separately, exact preview expires after 15 minutes, requires a fresh administrator nonce and a checked consent/opt-out attestation plus explicit confirmation. Atomic compare-and-delete of the exact pending draft prevents replay or replacement. SMTP accepted means provider accepted the message, not proof of delivery. No automatic retry.
- Optional Notifications module: local email opt-outs checked on preview and immediately before confirmation. If not installed or another system holds the opt-out, the administrator must verify all suppression records manually. Do not use this workflow for unsolicited or bulk outreach.

Incoming mail stays at the provider. One pending draft per administrator is stored in a non-autoload WordPress option until confirmation/discard/replacement or the next page visit after expiry; do not include secrets or patient information. Discard previews before leaving. SMTP does not append to the IMAP Sent folder: if Hostinger does not save its own outgoing copy, a message may not be present in Sent. No delivery confirmation or mailbox-wide syncing.

## Provider setup intentionally not performed

The module loads its UI while unconfigured; no provider account, credentials or settings were changed. On the owner-approved isolated staging server only, the administrator can supply the following server constants **outside version control**, with secrets provided by their hosting secret mechanism; never enter passwords in wp-admin, code commits, chat or logs:

- `SPARKSPRINT_MAIL_USER`: owned Hostinger mailbox address
- `SPARKSPRINT_MAIL_PASSWORD`: secret mailbox password
- `SPARKSPRINT_MAIL_ENABLE_INBOX`: true only for explicitly authorized read access
- `SPARKSPRINT_MAIL_ENABLE_SEND`: true only after separately approved send testing

IMAP requires the supported PHP IMAP extension (may require separate installation on PHP 8.4+); disabled if absent. SMTP uses WordPress's bundled PHPMailer directly, SSL/TLS cert and hostname validation, no global WordPress mail interception. Fixed provider hosts and ports: imap.hostinger.com:993 and smtp.hostinger.com:465, as documented by [Hostinger](https://www.hostinger.com/support/1575756-how-to-get-email-account-configuration-details-for-hostinger-email/). Readiness indicator is not connection verification. If a host or folder cannot be reached or verified, no fallback plaintext transport occurs.

## Verification

`php -l sparksprint-mail.php` and `php tests/synthetic.php` passed with the isolated PHP CLI. Tests simulate WordPress administration, validation, escaped content, private pending previews, per-user access, nonce/role rejection, opt-out enforcement and disabled send path. There are no live mailbox calls, credentials or transport tests.

Before any live activation, restore an isolated WordPress staging copy and test all roles and direct POST authorization, fixed TLS endpoints using a dedicated synthetic mailbox, Inbox/Sent listing and read-only behavior, reply/forward preview, replay prevention and SMTP with only an owner-approved recipient. Verify provider's Sent behavior, no unintended WordPress mail filter changes, and deletion of expired/discarded drafts. Production mailbox setup and transport verification are pending.

## Assigned mailbox registry and staff workspace

Open **Mail → Mailboxes** to record a proposed `@sparksprint.ca` address for a specific eligible WordPress staff user. New local parts support 1–50 letters, digits and dots, without leading/trailing or consecutive dots. An existing member of this site with Sales Manager, Sales Agent, Account Manager, or Delivery Staff access may also submit one pending request for that same account in the staff portal. Customers, unrelated roles, and users outside the site are not eligible. Administrators cannot assign the owner SMTP/IMAP address to staff. Request records do **not** create, claim or reserve a mailbox at Hostinger.

1. The administrator opens [Hostinger mailbox management](https://hpanel.hostinger.com/email/sparksprint.ca/accounts?location=list). Create or identify the exact dedicated mailbox in hPanel yourself. A request is never shown as provider-confirmed unless the administrator manually attests the exact dedicated mailbox exists there, not an alias, forwarder or shared owner mailbox. No automatic provisioning or provider API calls are made by the registry.
2. Record confirmation, then separately assign an eligible staff user. The inventory of local request/confirmation records is available regardless of any configured secrets. Assignments may be removed or revoked locally; neither operation deletes anything at Hostinger. Revocation also clears the confirmation record and must not be mistaken for deletion or password rotation at Hostinger.
3. The staff portal displays only that user's own mailbox assignment and pending request status. Access is checked against the current site role and exact registry assignment before any IMAP connection and before rendering a response. No staff compose/SMTP action is added; the existing owner workspace remains separate.
4. For a dedicated **read-only** staging mailbox, configure `SPARKSPRINT_MAIL_ENABLE_ASSIGNED_INBOX` true and set `SPARKSPRINT_MAIL_ASSIGNED_PASSWORDS` to a server-side array mapping lowercase exact assigned addresses to their respective mailbox passwords. Keep the mapping outside version control using protected hosting secrets, never in WP options, UI, logs or public artifacts. This setting is independent of the owner's mailbox and the existing owner sending flag. No password or API token is collected by these screens. The readiness label means only that configuration and the PHP IMAP extension are present, not provider verification.
5. Clicking Inbox or Sent explicitly performs the existing fixed-host TLS IMAP read-only operation. Sent is used only when precisely one supported conventional folder is found. Message fetch is bounded plain-text and uses peek; no attachments, remote images, read/unread changes, or new dispatch. If provider or access fails, no detailed error/secret is displayed.

Run `php tests/mailboxes-synthetic.php` for isolated synthetic registry/role/nonce/assignment checks and mocked per-address IMAP selection (the mock is skipped safely on PHP builds with the native IMAP extension). The connected WordPress `tests/wp-smoke.php` also exercises actual private option CAS, roles and portal isolation with network disabled. These tests must pass in GitHub Actions before staging. No live mailbox creation, assignment, connection, or email was performed by this development change.
