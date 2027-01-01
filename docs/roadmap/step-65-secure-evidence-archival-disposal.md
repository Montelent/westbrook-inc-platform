# Step 65 — Secure evidence archival and disposal execution

## Delivered
- Added an explicit, separately permissioned disposal execution capability.
- Disposal can execute only after an independent retention reviewer has authorised the request, the retention date has expired, and no legal hold is active.
- The executor must be active, have the dedicated disposal permission, and not be an approved member of the subject organisation.
- Every private document version attached to the evidence record is deleted from its configured private storage disk. The service confirms the path is absent before recording the deletion.
- Document metadata is retained with a disposal timestamp and disposed state; file identity, original SHA-256, uploader and review provenance remain available for audit.
- Immutable document access logs and governance audit events record each deleted version. A final immutable retention event records completion.
- The disposal operation is retryable after partial storage failure: versions already recorded as deleted are skipped; a missing file with an unrecorded deletion timestamp is reconciled as deleted on retry.
- Archived evidence is no longer downloadable through the normal investor document route. New uploads were already blocked by Step 64 once lifecycle governance leaves the retained state.
- Added a restricted execution queue and irreversible-action confirmation in the retention workspace.

## Separation of duties
1. An organisation administrator requests disposal.
2. An independent retention reviewer authorises or rejects the request.
3. A separately permissioned disposal executor, who is not a member of the organisation, executes the authorised deletion.
4. The application records per-document deletion evidence and a final lifecycle event.

## Operational boundaries
- Physical deletion applies to files on the configured Laravel private storage disk. It cannot guarantee removal from provider backups, snapshots, replicas, disaster-recovery copies or external archives; those require separate storage-provider retention and purge controls.
- This step does not move archived files into a separate archive tier. Archival is a governed logical state, and normal investor downloads are blocked while archived.
- Evidence metadata, hashes, retention records, and audit logs are deliberately retained; disposal does not erase the audit trail.
- A legal hold or unexpired retention period blocks execution. No automated legal interpretation is performed.
- The executor must be assigned the new `investor.organisations.evidence.disposal.execute` permission. The management role receives it through the role-permission seeder; super-admin receives it through the complete permission set.
- No CI, automated tests, manual tests or build checks were run, per user instruction. This implementation is unverified and not production-certified.
