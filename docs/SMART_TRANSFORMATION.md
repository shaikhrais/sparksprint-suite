# SparkSprint smart transformation and release gates

Purpose: convert the existing SparkSprint WordPress installation into the new revenue-first agency site, without destroying the working site or copying a stale staging database over production. The current site remains available until the replacement passes review.

## Phase 1 — Preserve and verify

- Keep the current production WordPress site, database, domain, DNS, SSL, email, and hosting settings unchanged while developing.
- Preserve a dated off-site backup and host-level snapshot. Verify remote file availability, integrity, and a private restore rehearsal. Do not treat an archive creation or synthetic CI run as a live-site recovery guarantee.
- Capture the current active theme, homepage selection, menu settings, published URL inventory, canonical URLs, forms, and active plugins before cutover. Record version and rollback target without exporting credentials.
- Take a fresh backup immediately before any authorized production change. Keep it until the owner accepts the replacement.

## Phase 2 — Build in protected staging

- Confirm a separate database, exact staging hostname, password-protected root and no public indexing. Disable real outbound marketing, payment and communication integrations before testing. Use synthetic records only.
- Install the SparkSprint Manager and verify its inventory. Install missing modules one at a time from the reviewed immutable package manifest. Activate only after review and validation; keep existing plugin identities intact.
- Install the new theme separately and preview without switching the production theme.
- Build truthful public pages, clear service navigation, pricing proposal, free website audit and consultation flows. Do not publish sample prices, invented employees, customer logos, testimonials or case studies. Keep actual portfolio claims tied to approved evidence.
- Test representative layouts on mobile, tablet and desktop, keyboard navigation, visible focus, form validation, confirmation messages and SEO metadata. Avoid duplicate analytics tags and ensure consent gates.

## Phase 3 — Map and verify URLs

Existing public routes must not be removed before a reviewed redirect map is ready. Preserve working URLs where possible, or use a 301 to the equivalent replacement page after publication.

| Existing navigation | Replacement intent |
|---|---|
| Home | New agency homepage |
| About | About SparkSprint and founder experience |
| Services | Clear service overview |
| Social Media | Social media management |
| SEO | SEO and local SEO |
| PPC | Digital advertising |
| Strategy / Research | Consultation and website/marketing audit |
| Web Design | Website development |
| Content Marketing | Content and creative support |
| Graphic Design | Graphic design |
| Clients | Portfolio (approved evidence only) |
| Contact Us | Contact and consultation |
| Privacy Policy / Terms and Conditions | Reviewed legal pages |

This is a navigation-level draft mapping, not a confirmed redirect configuration. Resolve exact current slugs and verify all destination routes before production.

## Phase 4 — Acceptance and release

A release candidate needs all of the following:

1. Exact source commit and green CI; note synthetic tests separately from installed staging and live checks.
2. Protected staging and working homepage, service pages, audit and contact routes; no placeholder claims, broken links or unintended third-party calls.
3. Role-based access verified using synthetic administrators, staff and customers. No anonymous access to private records.
4. Verified backup and documented rollback steps; account and environment confirmation before any write.
5. Owner reviews the replacement, proposed pricing and production cutover scope, and explicitly approves publication.

Prefer a targeted release: install reviewed plugin/theme versions, copy approved content as drafts, verify content and route mapping, then update production homepage/theme/menu settings in a deliberate cutover. Do not use a generic staging publish operation that overwrites the live database and all files. During cutover, preserve existing content and orders, and verify homepage, admin, forms, account pages, SEO redirects, SSL and working contact details. Never test with real payments or send customer messages without authorization.

## Phase 5 — Rollback and retirement

- If any required check fails, stop the rollout. Revert the specific theme, homepage, menu, plugin activation or route changes until the old site is functional. Do not repeatedly retry a partial release.
- Retain the old theme, content, known previous settings and remote backup until a deliberate retirement decision after the new site has operated successfully. Remove only confirmed obsolete items; never delete the hosting account, domain, database, mailboxes or the only rollback copy.
- Report exact release timestamp, source commit, public URL, verification evidence, elapsed time, problems and next action. Source publication or a staging installation is not a production launch.
