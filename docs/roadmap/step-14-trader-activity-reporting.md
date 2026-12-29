# Step 14 — Trader activity records and reporting

## Objective

Add a controlled, auditable register for manually reported trader activity under approved mandate assignments. This is an activity-recording and source-review feature, not a trading engine.

## Included scope

- Trader-submitted activity records linked to the trader's own approved profile and an active mandate assignment covering the activity date.
- Activity date/time, instrument label, instrument identifier, side, quantity, execution price, currency, broker/execution reference and source description.
- Exact PostgreSQL NUMERIC values; quantity and price are stored without binary floating-point conversion.
- Draft, in-review, verified and rejected lifecycle.
- Trader may update own draft only, with a required change note; submitted records are immutable.
- Independent management verification/rejection with a required note; maker cannot verify their own activity.
- Management activity register and source-labelled read-only summaries by trader, mandate, period, currency and verification status.
- Trader view restricted to own submitted activity and own assignments.
- Audit events for creation, draft update, submission and independent verification/rejection.
- Pagination and bounded date filters; no cross-currency aggregation.

## Data and governance rules

- Manual records are self-reported until independently verified. A verification status means an authorised reviewer reviewed the recorded source reference and details; it does not imply independent broker confirmation unless evidence and process support that conclusion.
- Each activity record must fall within an approved trader mandate assignment and the mandate's effective dates.
- Activity records are not investor instructions, trade orders, fills, settlements or proof of custody.
- No automatic P&L, returns, fees, commissions, exposure, leverage, drawdown, volatility, win-rate or performance ranking.
- No currency conversion or cross-currency totals.
- Quantity and execution price are descriptive trade attributes, not ledger postings or portfolio valuations.
- No investor account linkage, investor capital allocation, balance mutation or ledger posting.
- No broker, MT5, exchange, custodian or market-data API integration.
- No evidence upload until private storage, malware scanning, retention and backup controls are approved.
- No edits or deletion after submission; corrections require a separate linked record or controlled future amendment process, not mutation of a verified record.

## Excluded scope

- Trade order entry, routing, execution, modification, cancellation or settlement.
- Live broker/exchange integrations.
- Investor portfolio attribution, capital allocation or custody.
- Realised/unrealised P&L, return or performance analytics.
- Automated market-price retrieval or FX conversion.
- Formal regulatory reporting or audited performance claims.

## Completion gates

- PHP 8.3 and 8.6 tests and Pint pass.
- Frontend TypeScript checks and production build pass.
- PostgreSQL 18 tests prove exact decimal persistence, mandate-date validation, maker-checker, immutable submitted/verified records and cross-trader isolation.
- Authorization tests prove traders cannot read or review another trader's activity and cannot access finance/investor workflows through this feature.
- Shared-hosting compatibility without Redis, Horizon, VPS or production Node runtime.
- Hostinger/Supabase runtime testing remains a separate deployment verification gate.
