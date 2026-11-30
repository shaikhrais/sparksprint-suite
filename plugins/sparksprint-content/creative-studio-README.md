# Private Creative Studio (native WordPress design workspace)

Administrators can open **Content Approval → Creative Studio** in WordPress, then select **Open private Creative Studio**. Dedicated service-delivery staff with the existing `sparksprint_delivery_work` capability and sole `sparksprint_delivery_staff` role can open the same private `/?ss_creative_studio=1` URL, or the capability-checked workspace link. Other WordPress roles, including customers, callers, sales managers and guests, are denied. This is not a login preview or a public landing page.

The controller exposes a read-only GET route; it serves a self-contained HTML5 document after role verification, sets no-store/no-cache, refuses framing, and applies a restrictive Content Security Policy: no network connections or form submissions. The guarded PHP view is not a publicly readable static page. Host/server page caching must respect the authenticated workspace query and no-store headers. No new database schema, record creation, approval data read, public media upload, automatic scheduling, API or posting is implemented.

## Design workspace

- Six original agency sample templates: website audit, monthly social calendar, local search visibility, brand design, campaign planning and agency partnership. Actual preview thumbs are rendered from the sample's canvas; these are fictional agency examples, not client campaigns, reviews, claims of results, or scheduled posts.
- Sixteen named example layout presets for Facebook, Instagram, TikTok, LinkedIn, YouTube, Pinterest, X and Threads, plus four general layouts and explicit custom dimensions. The size controls change the authored canvas on user request, not during export. Pin, X wide and YouTube landscape presets use explicit bounded custom dimensions compatible with the browser scene schema. Dimensions are illustrative starting templates, not guarantees of provider acceptance.
- Editable palette, typography, text/call-to-action, local logo/photo, layout, decorative shapes and motion entrance with preview timeline and user-initiated playback. Template choices replace the current scene and clear in-memory local assets; export first to preserve a design.
- Exports: full-resolution PNG; JPEG and WebP only if the installed browser actually returns the requested MIME type; separately downloadable editable Browser scene JSON and portable offline HTML5 replay; optional real-time WebM capture if the browser supports that encoder. The WebM capture can vary in timing and is silent; inspect the resulting file. No MP4/GIF browser generation or platform acceptance claim is made. The strict offline renderer is a separate local tool, with explicit adapter and independent final-file review.
- An exported JSON/HTML replay can contain the original chosen local image bytes and filename. Only use authorized metadata-stripped images; never include credentials, private patient data or unapproved third-party files. Browser-selected source files remain in memory, not sent to the server. Downloads are locally owned files. No automatic drafts or autosave: close/reload loses edits unless exported first.

The existing customer artwork workflow remains independent. An authorized agency administrator separately reviews eligible finished files, customer identity, brand revision, exact content fingerprint, approval and scheduling. Compact image limits in Content Approval still apply; an oversized studio export is not silently resized for approval. A changed asset must receive its own exact approval. Private motion storyboards and full-file review remain distinct.

## Verification

- `tests/creative-studio-static.py`: structural source checks (role, private route, no storage/outbound, gallery and export controls).
- `tests/creative-studio-fixture.php`: isolated PHP authorization/request-type fixtures.
- `tools/creative-studio-browser.cjs`: actual disposable WordPress/browser route permissions, administrator menu and dedicated service-delivery entry, actual sample visuals, named/custom dimensions, decoded PNG/JPEG/WebP and optional WebM, local asset JSON/HTML replay, no network during composition and responsive screenshot tests. This script is hard-bound to the synthetic CI origin and existing ss-demo accounts; never run against live WordPress.

This feature must pass exact reviewed GitHub Actions build and staging verification before installation. It neither enables external publication nor modifies customer approval records.
