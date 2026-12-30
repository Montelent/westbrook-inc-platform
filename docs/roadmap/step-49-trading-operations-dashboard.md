# Step 49 — Trading operations oversight dashboard

## Goal

Provide management with a consolidated view of internal trade order and post-trade evidence workflows.

## Dashboard metrics

- Orders awaiting independent review and approved internal instructions.
- Execution fill reports awaiting review and quarantined fills.
- Failed settlements and settlement reports awaiting review.
- Official statement mismatches and pending statement reviews.
- Post-settlement portfolio reconciliations awaiting review.
- Open and critical trading operations exceptions.

## Recent activity

- Open operations exceptions with severity, assignment and affected order.
- Recent external settlement reports with net cash amount and review state.
- Recent statement mismatches with explicit mismatch reasons.

## Boundaries

The dashboard reports current database workflow states; it does not independently validate external data, settle trades, change cash/position records or calculate investment performance. Counts are operational indicators, not audited financial metrics.

## Hosting

Read-only database queries and an Inertia page. No background worker, Redis, scheduler, WebSockets or VPS is required.
