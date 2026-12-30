# Step 23 — Institutional portfolio modelling foundation

## Goal

Introduce a governed portfolio registry and a source-preserving position snapshot layer that can support later valuation, performance, benchmark and risk modules without prematurely treating incomplete data as authoritative.

## Delivered

- Portfolio registry linked to an approved investor profile, with unique portfolio reference, mandate type, base currency and lifecycle status.
- Portfolio creation is permission-gated and starts in draft status.
- Dated position snapshots linked to a registered market instrument.
- Position snapshots retain source type, source reference, payload hash, recorder and received timestamp.
- PostgreSQL checks enforce non-negative quantities, valid source types, valid review states and payload hashes.
- Position snapshots are append-only at the model and PostgreSQL levels; corrections require a new source snapshot.
- Management portfolio register and snapshot capture screen.
- Investor users with the existing own-portfolio permission can view only portfolios belonging to their own investor profile.

## Data interpretation and boundaries

- A position snapshot is a source record, not a trade, order, settlement or accounting journal.
- A zero quantity may represent a fully exited holding in a particular source snapshot.
- Book cost is retained only when supplied; it is not derived from market prices.
- Portfolio base currency is metadata only. No currency conversion is performed.
- No market value, NAV, P&L, performance, allocation, exposure, fee, tax or risk metric is calculated.
- Snapshots begin as unreviewed. A later governance step must define independent review and reconciliation before they can feed authoritative analytics.
- No investor funding, custody, subscription, redemption, broker connection or execution is enabled.

## Shared-hosting compatibility

All operations are synchronous Laravel/database requests. No Redis, worker, scheduler, WebSocket or long-running process is required. PostgreSQL is used for stronger database-level integrity where available; Laravel validation and model guards remain in place for other supported database configurations.
