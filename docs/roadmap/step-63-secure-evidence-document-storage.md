# Step 63 — Institutional document storage and secure evidence access

## Delivered
- Private evidence document storage using Laravel's filesystem abstraction.
- Shared-hosting default: local private storage rooted at \`storage/app/private/evidence\`, outside the public web root and without a public storage symlink.
- Optional private S3-compatible disk configuration for deployments with object-storage credentials.
- Upload restrictions: PDF, JPEG and PNG only, maximum 10 MB per request; server-side MIME detection and SHA-256 content digest.
- Random storage object names, sanitised original filenames, organisation/evidence-scoped directories and immutable version records.
- New uploads are quarantined and cannot be downloaded while scan status is pending.
- Independent management review records clean/infected/review-required decisions. Releasing a document requires a scan method and external scan/report reference plus a reasoned note.
- Secure attachment download requires an active user, approved organisation membership, accepted evidence metadata and a clean/available document state.
- Upload and download actions are recorded in immutable access logs with actor, timestamp, IP address and hashed user-agent metadata; governance audit events are also recorded.
- New investor document workspace and navigation links.

## Shared-hosting configuration
Default:
\`\`\`dotenv
EVIDENCE_STORAGE_DISK=evidence_private
\`\`\`
The local private disk stores files under \`storage/app/private/evidence\`. Ensure the PHP/web application user can write to that directory and that it is not mapped to a public URL. Backups of this directory must be encrypted and access-controlled.

Optional object storage:
- Set \`EVIDENCE_STORAGE_DISK=evidence_s3\`.
- Configure the \`EVIDENCE_AWS_*\` values in the deployment environment.
- Use a private bucket with public access blocked and server-side encryption enabled.
- Do not commit credentials to the repository.

The PHP runtime and web server must allow uploads up to 10 MB plus multipart overhead. Hosting-level request limits may be lower than the application limit.

## Malware scanning and release control
No malware scanner is bundled or automatically invoked. New documents remain quarantined until an authorised independent reviewer records a clean result and its external scanner/report reference. This is a manual governance gate, not proof that malware scanning actually occurred. A production deployment should integrate a trusted scanning service and only allow release after receiving a verifiable clean result. Infected and review-required files remain quarantined.

## Security boundaries
- Downloads are forced as attachments and return private no-store headers with MIME sniffing disabled.
- No public document URL, public storage disk, inline preview or unauthenticated endpoint is created.
- Organisation membership and evidence acceptance are rechecked at download time.
- Document content identity, version, storage location, original name, size and SHA-256 are immutable after upload.
- Physical deletion is not exposed. The Step 62 retention/disposal workflow remains an authorisation record only; it does not delete files.
- This step does not provide OCR, document redaction, digital-signature validation, authenticity verification, virus scanning engine, DLP, or external document-management integration.
- Access logs include IP addresses and user-agent hashes; retention and privacy notices should be aligned with the organisation's applicable policy.

## Verification status
Per user instruction, no CI, automated tests, manual tests or build checks were run. This implementation is unverified and is not production-certified.
