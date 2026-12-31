# Step 56 — Institutional organisation evidence register

## Goal

Provide a governed register for organisation-level legal and operational evidence references, with independent review and retained decision history.

## Delivered

- Evidence categories for incorporation, registration, registered address, ownership register, board resolution, tax registration and other supporting material.
- Evidence description, optional private-storage reference, source reference, SHA-256 content hash, issue date and expiry date.
- Owner/administrator submission for an approved organisation.
- Independent accept, quarantine or reject review.
- Maker-checker separation; organisation members cannot review their own organisation's evidence.
- Immutable review decision record and governance audit event.
- Organisation-scoped investor evidence list and management review queue.

## Boundaries

- This step stores metadata and references only; it does not upload or serve files.
- A storage reference must point to an independently secured private storage system. Do not place sensitive evidence in the public web root.
- An accepted record means internally reviewed evidence metadata, not verified authenticity or legal sufficiency.
- No KYC, AML, sanctions, beneficial-ownership determination, tax validation or regulatory certification is performed.
- Expiry dates are recorded but do not automatically suspend an organisation or revoke access.

## Hosting

The workflow is synchronous and database-backed. It requires no queue worker, Redis, scheduler or VPS.
