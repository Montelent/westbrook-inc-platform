# Step 57 — Institutional ownership and control register

## Delivered

- Organisation-level beneficial-owner, director, authorised-representative and controller declarations.
- Encrypted legal names and identifier references at rest using Laravel encrypted casts.
- Ownership percentages, country codes, control basis and effective dates.
- Optional linkage to accepted organisation evidence.
- Independent accept, quarantine or reject decisions with immutable review history.
- Maker-checker separation and organisation-member reviewer exclusion.
- Governance audit events and organisation-scoped investor workspace.

## Important boundaries

- These are organisation declarations, not independently verified facts.
- No identity document upload, identity verification, beneficial-ownership determination, sanctions/PEP screening, KYC/AML decision or regulatory filing is performed.
- Sensitive fields are encrypted by Laravel; APP_KEY protection and backup/key-rotation procedures are critical. Existing encrypted data cannot be decrypted if its key is lost.
- Do not expose raw declaration models in public APIs or logs. Restrict access to authorised organisation owners/administrators and designated independent reviewers.
- No automatic ownership-percentage aggregation or legal control conclusion is inferred.
- Changes should be submitted as new declarations; accepted history is retained.

## Hosting

Synchronous Laravel/database workflow; no Redis, queue worker, VPS or external provider required.
