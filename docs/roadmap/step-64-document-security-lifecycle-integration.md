# Step 64 — Automated evidence security and lifecycle integration

## Delivered
- Added a provider-neutral `EvidenceMalwareScanner` contract and typed scan result.
- Added an HTTP scanner adapter using Laravel's HTTP client, bearer-token authentication, bounded connection/request timeouts and a strict JSON response contract.
- Uploads invoke the configured scanner synchronously after private storage. Supported scanner responses are `clean` and `infected`; unavailable configuration, transport failures and malformed responses remain non-clean.
- Scanner provenance (provider, reference, status, timestamp and safe message) is stored separately from the independent human release review.
- A document cannot be released or downloaded until the automated scanner reports clean, an independent reviewer records a clean decision, and the associated evidence metadata is accepted.
- Scanner attempts are written to immutable access history and governance audit events.
- Upload is blocked when evidence is under archival/disposal lifecycle governance. Downloads are blocked during disposal request/authorisation and after disposal state.
- No queue worker, Redis, cron or Supervisor dependency; this synchronous adapter is compatible with shared hosting subject to outbound HTTPS and PHP request limits.

## Scanner integration contract
Configure in the deployment environment:
```dotenv
EVIDENCE_SCANNER_ENDPOINT=https://your-approved-scanner.example/api/scan
EVIDENCE_SCANNER_TOKEN=replace-with-secret
EVIDENCE_SCANNER_PROVIDER=your-provider-name
EVIDENCE_SCANNER_TIMEOUT=20
```
The endpoint receives multipart field `file` and metadata fields `document_uuid`, `sha256`, and `mime_type`. It must return JSON with `status` set to `clean` or `infected`, and may include a string `reference`. The URL and provider must be supplied by the organisation's selected security vendor; no vendor, endpoint or credential is assumed by this repository.

Do not configure a scanner endpoint until its data-processing terms, data residency, authentication, TLS certificate, retention and privacy controls have been approved. Uploaded documents are transmitted to that endpoint. If scanner configuration is absent or a request fails, the file stays quarantined and cannot be released.

## Retention lifecycle safeguards
- New document uploads require evidence without an archive/disposal lifecycle state.
- Document downloads are blocked while disposal is requested/authorised and after a disposed state.
- This step does not physically delete files, create archival copies, or claim legal disposal. Existing retention approval remains an authorisation workflow; physical deletion and immutable proof-of-destruction remain separate work.

## Operational boundaries
- The scanner is synchronous. Large files or slow providers can exceed shared-hosting request time limits; configure conservative scanner timeouts and verify outbound HTTPS support.
- No scanner vendor has been connected or configured in this repository. Until configured, all new documents report scanner unavailable and remain quarantined.
- No OCR, content disarm/reconstruction, DLP, digital signature validation, document authenticity verification or automated legal-retention interpretation.
- Scanner output is not a legal or regulatory certification. Independent reviewer release remains mandatory.
- No CI, automated tests, manual tests or build checks were run, per user instruction. This implementation is unverified and not production-certified.
