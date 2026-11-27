# SparkSprint Mail Suite 0.1.0

Independent administrator-only WordPress 6.5+ / PHP 7.4+ module. Open **Mail** in wp-admin.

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
