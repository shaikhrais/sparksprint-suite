---
name: sparksprint-wordpress-tracking-audit
description: Follow official documentation to configure and verify WordPress lead forms, consent, Google Site Kit and GA4, Meta Pixel, and Clarity for SparkSprint; diagnose failed audit checks without replacing working systems or repeating failed experiments.
---

# SparkSprint WordPress tracking and lead audit

Use this skill for a requested setup, correction, or evidence-based audit of this stack. Start with the official vendor's documented configuration for the installed version. Do not invent required settings, count configuration as delivery, or replace working plugins to chase a score.

## Workflow
1. Record the current plugin inventory, provider account/stream/Pixel ownership, live public routes, existing working lead capture, and approved scope. Preserve backups and historical analytics. Use an isolated staging site and separate test destinations for any tracking change. Never log tokens, credentials, contact-form values or visitor identifiers.
2. Read the relevant official instructions in [references/official-setup.md](references/official-setup.md). Compare the documented setup with the actual UI/installed version before making a change. Only use a custom integration if the documented method cannot meet the explicit requirement and the user approves the narrow change.
3. Keep one owner per provider. Preserve Site Kit reporting and native CF7 conversion integration where it works; keep optional trackers off until consent, scope and provider receipts are proven. Keep CRM/Flamingo/email delivery separate from tracking. Never turn on matching that sends form fields to advertising platforms without specific informed approval.
4. Verify from actual ordinary browser use on desktop and mobile: fresh visitor before choice, decline, each consent category, accept, withdrawal, a successful synthetic form submission and provider receipt. Test functional behavior, not intrusion or exploitation; honor privacy restrictions, browser blocking, and provider access decisions. Do not retry unchanged or use alternative delivery to bypass blocking. Keep staging test pages and trackers isolated and retire them after QA.
5. Report criteria separately: installed/configured, browser behavior, provider receipt, production release, and business workflow. Mark an audit item PASS only when its full criterion has evidence. Record exact changed settings, outcome, source link, date and relevant CI identifier. Report only meaningful progress; keep advertising paused until explicitly authorized and readiness is verified.

## Prior lessons
Read [references/lessons.md](references/lessons.md) when a check matches earlier failures. These are observed results on SparkSprint, not guarantees for every site. If the same failure returns, compare the changed evidence rather than repeating the old test.
