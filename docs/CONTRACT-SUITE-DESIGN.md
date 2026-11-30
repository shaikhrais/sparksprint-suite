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
