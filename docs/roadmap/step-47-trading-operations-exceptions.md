# Step 47 — Trading operations exception management

## Goal

Create one operational queue for trading workflow blocks and evidence discrepancies that need human investigation.

## Automatically opened exceptions

- Pre-trade cash or holdings verification blocks.
- Pre-trade risk-limit or concentration blocks.
- Quarantined external execution-fill reports.
- Failed external settlement reports.
- Quarantined settlement reports.
- Official statement line mismatches.
- Quarantined official statement matches.
- Quarantined post-settlement portfolio reconciliations.

## Exception controls

- Idempotent source/category references prevent duplicate exceptions for the same source event.
- Severity, status, source reference, affected order/portfolio and structured details are retained.
- Management can assign an active user and move an exception into review.
- Resolution requires a documented note and records resolver/time.
- Exception source details cannot be edited or deleted.
- Every assignment and resolution creates an immutable event and governance audit record.
- Exceptions remain visible in the management operations register.

## Boundaries

- This is an internal workflow and evidence register; it does not send external alerts or notifications.
- Resolution records an internal investigation outcome. It does not automatically reverse trades, change cash/position records, release reservations, amend settlement or override a risk limit.
- Source events remain immutable; an exception cannot rewrite the underlying fill, settlement, statement, valuation or cash records.

## Hosting

Synchronous database-backed exception management. No queue worker, Redis, scheduler, WebSockets or VPS is required.
