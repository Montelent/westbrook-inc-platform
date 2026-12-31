# Step 62 — Institutional evidence retention and records governance

## Delivered
- Organisation-scoped retention policy register with policy code, description, retention duration and effective date.
- Independent approval or rejection of retention policies; policy terms are immutable after submission and must be versioned rather than edited.
- Retention schedules can be applied only to accepted evidence metadata belonging to the same organisation and using an active, effective policy.
- Retention deadlines are derived from evidence metadata creation time and the approved policy duration.
- Controlled archive and disposal-authorisation requests, with disposal blocked before the retention deadline and while a legal hold is active.
- Legal-hold placement and release requests with independent management review.
- Append-only lifecycle event history recording actors, timestamps, decisions, notes and status transitions.
- Organisation membership scoping, owner/administrator submission controls, dedicated review permission, governance audit events, Inertia workspace and navigation.
- Database-only design compatible with shared hosting; no Redis, queue worker, cron or external storage provider is required.

## Workflow
1. An approved organisation owner or administrator submits a retention policy.
2. An independent reviewer approves or rejects it. The submitter and members of the organisation cannot review it.
3. An owner or administrator applies an active policy to accepted evidence metadata for that organisation.
4. The platform records a fixed retention deadline and policy reference.
5. Archive, disposal, legal-hold and hold-release actions require a separate request and independent review.
6. Disposal authorisation is blocked until the retention deadline has elapsed and no legal hold is active.

## Boundaries
- The existing evidence register stores metadata and private-storage references only. This step does not upload, retrieve, archive, move, redact, erase or physically dispose of documents.
- The disposal_authorised state records internal approval only; it is not proof of file deletion or legal permission to dispose.
- Retention durations are entered by the organisation and are not legal advice or an automated determination of statutory requirements.
- Legal holds are internal workflow flags and do not replace counsel's advice or external litigation-hold procedures.
- There is no scheduled expiry scanner, automated notice, background retention job or external records-management integration. Eligibility is evaluated when a user submits an action.
- No CI, automated tests or manual tests were run, per user instruction. The implementation is unverified and is not production-certified.
