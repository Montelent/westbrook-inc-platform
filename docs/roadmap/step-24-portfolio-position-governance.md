# Step 24 — Portfolio position review governance

## Goal

Separate the capture of position source records from their independent acceptance or quarantine, preserving the original snapshot unchanged.

## Delivered

- One immutable review record per position snapshot.
- Accept/quarantine decision with mandatory rationale.
- Maker-checker enforcement: the snapshot recorder cannot review their own submission.
- Reviewer identity and review timestamp retained.
- PostgreSQL constraints and update/delete protection for review records.
- Permission-gated management UI controls and audit events.
- Review state is presented separately from the immutable source snapshot.

## Boundaries

- Acceptance means internally reviewed for data governance; it is not a valuation approval, accounting posting or trade authorization.
- Review does not alter the source snapshot or its original quality marker.
- No automatic portfolio aggregation, market value, NAV, FX conversion, P&L, performance or risk calculation is performed.
- Quarantined records remain retained for audit and are not deleted.
- No investor funding, custody, broker integration, order routing or trade execution is enabled.

## Hosting

Review operations are synchronous and database-backed. No Redis, queue worker, scheduler or WebSocket service is required.
