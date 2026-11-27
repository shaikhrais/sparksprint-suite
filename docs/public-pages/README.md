# SparkSprint public-site page plan and staging drafts

28 authored page drafts and a structured manifest. This content is intended for owner review, not live publication. Each HTML file maps to its own canonical page slug. The seed utility does not remove, publish, replace or assign existing authored pages, change navigation or site settings, enable registration, or invoke marketing/payment providers.

## Page map

| Group | Canonical paths |
| --- | --- |
| Main | home, about, services, pricing, portfolio, free-audit, consultation, partnerships, contact |
| Services | website-development, graphic-design, seo, social-media, digital-advertising, content-marketing, marketing-research, analytics-reporting |
| Account/ordering | register, login, account, order |
| Legal drafts | privacy-policy, terms |
| Industries | healthcare, restaurants, retail, real-estate, professional-services |

Every slug is listed in manifest.json. Internal page links resolve against the explicit staging site's home URL. Pretty permalink routing must be reviewed and verified before release. Home is only a draft; no static front-page option is changed. Account/login link to the actual Portal module's site home query route, ?ss_portal=1, using native WordPress authentication.

## Existing module contracts

- [sparksprint_services]: service catalogue, only configured/published package records, not checkout. Used on Services and Order.
- [sparksprint_lead_form]: collects required business inquiry details and separate optional marketing consent. Used on Free Audit, Register, Order, Contact. Existing form button is "Request a consultation"; the surrounding draft clarifies the request context. No patient or payment data expected. Confirm service selection and request routing in staging.
- [sparksprint_consultation]: business appointment request and contact permission; not appointment confirmation, not a marketing subscription. Used on Consultation.
- [sparksprint_customer]: signed-in business profile only, as currently implemented. Used on Account alongside the native login link.
- Portal native workspace: sign-in, reset password, assigned workspace and logout. There is no self-service account creation, actual checkout, automatic charge, confirmed booking or campaign launch in these drafts.

## Staging-only preparation

Use a backed-up disposable single-site WordPress installation, with isolated provider accounts/network, the relevant plugins active, and WP_ENVIRONMENT_TYPE explicitly local or staging. In an exclusive maintenance session:

    SPARKSPRINT_SEED_DRAFTS=YES SPARKSPRINT_SEED_HOST=staging.example.invalid wp --path=/path/to/disposable/wordpress --user=STAGING_ADMIN eval-file /path/to/sparksprint-suite/tools/seed-public-pages.php

Replace placeholders with the **actual approved staging** host, absolute workspace path and an administrator account on staging only. Both site and home host must match; sparksprint.ca and www.sparksprint.ca are denied even when environment is set incorrectly. The script does not accept a production environment. It blocks WordPress HTTP and mail transport during execution; host-level isolation is still necessary for third-party code that may bypass WP APIs. No external network integration is required.

Preflight reads all packaged content, validates references and shortcode registrations and verifies the Portal class. Existing pages matching a slug, title, prior seed marker or original trashed slug will be reconciled conservatively. Existing authored, modified or non-draft pages and multiple matches are skipped. Newly created drafts receive a provenance marker and title/body/slug/excerpt fingerprint; only an unchanged previously seeded draft can receive a revised seed. All writes specify draft status and verify saved content. Reruns leave identical drafts unchanged. Explicit skips and interrupted writes require manual review. This is not transactional concurrency locking; do not run in an active editing session. Never delete old pages to force a seed.

## Release review

1. Back up and verify restoration before making site changes. Review all skips and old URLs manually; map old page redirects without creating duplicates.
2. Preview and review all pages on desktop/mobile. Verify CTA, forms, service catalogue, privacy policy link, keyboard operation, role-scoped account page and routing with synthetic staging data. Confirm inquiries and booking requests store correct consent and have an actionable admin follow-up path.
3. Verify actual company/legal contact details and any public claims. No fake client names, logos, testimonials, reviews or performance outcomes. Ask for permission and evidence before including actual projects.
4. **Pricing needs owner approval**: proposed CAD $299 / $599 / $999 monthly is explicitly not final. Confirm service scope, delivery costs, pricing and provider expenses before quoting publicly or configuring billing.
5. **Legal pages must remain drafts** until actual data collection, retention, providers, cookies, privacy contact, legal terms, effective date, and applicable Canadian obligations are reviewed. Do not assign the draft as the site privacy policy yet.
6. **Healthcare and regulated claims** require profession-specific review and documented clinician approval; Ontario RMT ads must avoid testimonials, unverifiable/superiority claims, misleading specialty descriptions or CMTO logos. Confirm registered names and other factual information. Check physiotherapy and other regulator requirements separately. No patient information in marketing forms.
7. Confirm the actual intake/registration workflow and order/quote process. Only explicitly authorized changes may be published.
8. Configure static front page, navigation, redirects, indexing, and privacy page assignment only after separate release approval and acceptance tests.

Local verification: PHP 8.4 lint, 24 synthetic PHP assertions (staging guard, known live host refusal, missing shortcode preflight, authored page preservation, idempotent create/update and published-page skip). No live WordPress access or actual database writes occurred. Full WordPress staging acceptance remains pending.
