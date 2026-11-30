# SparkSprint Contracts: complete suite architecture
Draft design for internal review; not legal approval.

## Product workspaces
- Owner: template library, document composer, reviewer, field designer, issue queue, signer activity, completed records, export and retention.
- Account manager: prepare assigned customer drafts; send only after delegated authority and owner approval; view assigned customers only.
- Customer: My Contracts list; pending signature, completed, expired/declined; authenticated document viewer and assigned fields; download executed PDF and audit record.
- Provider and recipient are distinct signers; role assignment, explicit consent, authority, and independent sign-offs.

## Field designer
Local PDF viewer, page navigation, palette, click/drag placement, keyboard movement, normalized per-page rectangles, properties and recipient role. Draft export/import bound to SHA-256 of exact source bytes. No upload or issue from initial prototype. 
Palette: text, multiline, number, money, percentage, date/time, name, company, title, email, phone, address, signature, initials, checkbox, radio, dropdown, image, stamp, attachment, reference, system/signing date/time and calculated fields. Types are placements only until validated completion engine exists.

## Required next layers
1. Protected upload, size/page limits, file validation and malware handling; reject active PDF content and untrusted attachments; private encrypted storage and access checks.
2. Draft record and revision ledger, PDF source hash, layout hash, immutable frozen issue snapshot; field-specific validation (strict schema, bounds, required, dropdown options, numeric ranges, permitted formula grammar, safe raster image/attachment handling).
3. Prefill, independent customer and agency signer mapping; locks for system date/time (UTC server), exact document viewing and explicit intent; no signing by AI or on behalf of another party.
4. Contract-specific authenticated email link via Mail preview, suppression checks, single approved send, delivery/failure receipts and manual reminders. Never include contract terms or passwords in email.
5. Signing: server validates assigned required fields, exact document/layout hash, signer status, authority and consent; writes immutable events and guarded transitions; no arbitrary PDF JavaScript.
6. Output: deterministic flattened PDF with field values and signature marks, preserve original and completed bytes, audit log with identities and timestamps, hash both files; downloads restricted to authorized roles. Certificate-based signatures/trusted timestamps require separate qualified service and integration.
7. Retention and export after customer account closure, deletion/legal hold policy, backups, recovery and audit.
8. Browser acceptance: multiple pages, mobile placement, field placement roundtrip, recipient isolation, required validation, invalid source rejected, replay protection, signing/countersign, PDF hash, downloads, mail preview and approved test transport. Legal review before production signing.

## Evidence and limits
Ontario Electronic Commerce Act ss. 3, 8, 11, 12; https://www.ontario.ca/laws/statute/00e17
Canadian government e-signature guidance: https://www.canada.ca/en/government/system/digital-government/online-security-privacy/identity-credential-access-management/government-canada-guidance-using-electronic-signatures.html
Adobe field authoring concepts: https://helpx.adobe.com/sign/web/form-field-authors/form-field-reference/field-properties.html
DocuSign field types: https://developers.docusign.com/docs/esign-rest-api/reference/customtabs/customtabs

The existing text-record signing workflow remains separate from draft PDF field design. A layout export alone is not an executable contract or a certified digital signature.

## Implemented candidate and release boundaries (2026-11-30)
Build 153 verified the private owner draft/immutable revisions, canonical raster derivative review, separate authenticated customer/agency test signatures, scalar fields, final UTC date/time, exact PDF and evidence hashes, and backup/recovery in disposable WordPress. The existing text-record workflow remains separate. The uploaded-PDF execution gate remains disabled outside disposable loopback tests; this is not approval for production signing.

The 0.2.8 candidate extends the placement designer and disposable signer for radio/dropdown choices and a bounded whole-number sum. The owner defines 2–8 unique printable ASCII options (up to 40 characters each). The issued immutable snapshot freezes the approved options; signers select exact approved strings. The calculated field references 2–5 existing required number fields by ID, across the two independently authorized signers, with each operand limited to ±1,000,000 whole numbers. Final server computation occurs during countersign, is recorded in the immutable audit evidence, and cannot be supplied by a signer; no arbitrary expressions or code evaluation. Older layouts lacking choice/calculation metadata remain draft-only for those types. The new candidate requires CI and independent PDF readback verification before any readiness claim.

The 0.2.9 candidate adds explicit client/agency signing-date and signing-time fields derived from each actual signed event in UTC, frozen in the snapshot and finalized on agency countersign; independent synthetic CI is required. A disconnected decorative-image preview helper and fixtures are included but do not enable any upload or execution endpoint. Image/stamp and attachment execution and arbitrary formulas remain design-only pending separately verified authenticated preview, atomic encrypted evidence, accessibility and legal review. Before any production rollout: independent counsel review, accessible signing experience, staged end-to-end verification, owner approval, backup/recovery, and explicit production gate design. No real signatures, notifications or external transactions are generated by synthetic CI.

The 0.2.10 candidate also accepts role-owned name, company, title, email, phone, multiline notes and address. Values are validated and retained exactly after defined normalization; multiline/address accepts 1–4 nonempty printable ASCII lines, within field geometry. Email/phone are format checks only, not verified identity or delivery. No external requests. Reference remains design-only until its intended immutable meaning is defined. Uploaded PDF signing remains test-only, with no real signatures authorized.

The 0.2.11 candidate defines the reference field as a system-generated signing-test record reference, SS-PDF-<allocated private execution ID>. It is not a customer-entered reference or a certified identity; the exact allocated ID is included in and checked against the immutable snapshot and shown in final evidence. The review captions distinguish recipient and provider, required fields and the image-only nature of the source. This does not make the raster PDF accessible. Independent accessibility validation and legal review are still launch requirements.

0.2.12 adds one decorative image or stamp per signer in disposable signing tests only. Source may be PNG/JPEG, ≤256 KiB, 16–512 pixels per side; server decodes and normalizes to a bounded ≤16 KiB JPEG, retains no original source bytes, and binds the private encrypted staged review to the exact actor, role, field, rectangle, frozen snapshot and two review hashes. Signer downloads the exact server-generated preview with a burned-in “DECORATIVE IMAGE - NOT SIGNATURE” label, then explicitly approves it with the separate typed signature and consent. The state transition consumes the staged image atomically. Preview is valid for 15 minutes; expired encrypted stage data is not usable, and remains until replacement/discard/record cleanup. Audit export retains hashes and approval metadata but omits normalized raster bytes. This is not a verified seal or signature image, no real signer identity or authority guarantee. Generic attachments remain disabled; separately review malware scanning, access, deletion and backup policies before implementing them. CI and independent PDF verification required.

0.2.13 adds transparent design overlays with thin dashed outlines, and ink-only typed signature and scalar rendering so the original background is not replaced by an opaque white box. The final PDF remains a flattened raster with minimal JPEG recompression changes, not an editable transparency layer. The test-only plain-text attachment field accepts up to 4096 bytes of printable ASCII and normalized LF, entered as text (not an arbitrary file); it requires a separate exact private preview and hash-bound approval, secure authorized final download, full SHA-256 evidence, and a short printed TXT fingerprint. Text and image reviews are independent and consumed atomically with signing. Generic file attachments and production PDF signing remain disabled.
