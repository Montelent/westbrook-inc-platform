# Step 13 — Trader portal and manual activity reporting foundation

## Objective

Begin the Phase 2 Trader Portal with restricted trader profiles, management-assigned mandates and attributable manual activity reports. This is a reporting and governance workflow only; it is not a trading execution system.

## Included scope

- Trader profile linked to an existing active user with the trader role.
- Unique internal trader identifier, specialisation, experience summary, strategy description and active/suspended status.
- Management-created mandate registry with mandate code, name, description, strategy reference and permitted instrument labels.
- Maker-controlled mandate assignments with effective dates, assignment status and full assignment history.
- Trader dashboard showing only the trader's own profile, active assigned mandates and own submitted reports.
- Manual trade activity reports linked to an active mandate assigned to the submitting trader.
- Report fields for instrument, direction, open/closed state, timestamps, quantity, entry/exit price, currency and optional trader-reported P&L.
- Explicit source and verification labels: trader-submitted/manual, pending review, verified or rejected. A trader-submitted value is never presented as independently verified.
- Independent management review of submitted reports with mandatory notes; the report author cannot verify their own submission.
- Immutable submitted/verified report facts; corrections use a new linked report revision or an audited rejection/re-submission path.
- Granular permissions for trader profile management, mandate management, assignment management, report creation, review and read access.
- Audit events for profile changes, assignments, submissions, reviews and status changes.

## Data and governance rules

- Traders can access only their own profile, active assignments and their own reports. Management access requires explicit permissions.
- A trader cannot assign themselves to a mandate, modify an assignment, approve their own report, administer investor accounts, or write to the financial ledger.
- Trade activity is manually reported unless a future authorised integration supplies verifiable source records.
- Trader-reported P&L is stored as a reported figure only; this step does not calculate profit/loss, fees, commissions, returns or performance metrics.
- Verified means an authorised reviewer checked the supporting source available to them; it does not imply broker, exchange or independent third-party confirmation unless that source is recorded.
- No capital allocation or investor portfolio linkage is created in this step.
- No leverage, drawdown, volatility, win rate, risk-to-reward or trader ranking is calculated.
- No automated trade execution, order routing, brokerage API, MT5 or exchange integration.
- No evidence upload until private storage, malware scanning, retention and backup controls are approved.

## Excluded scope

- Live trading, order creation, modification, cancellation or settlement.
- Investor portfolio or capital allocation management.
- P&L and performance calculations.
- Automated risk monitoring or enforcement.
- Broker/exchange integration or independent market data.
- Public trader rankings or performance claims.

## Completion gates

- PHP 8.3 and 8.6 tests and Pint pass.
- Frontend TypeScript checks and production build pass.
- PostgreSQL 18 tests prove trader/mandate isolation, assignment integrity, immutable submitted reports and maker-checker review.
- Authorization tests prove traders cannot read another trader's assignments or reports and cannot access finance or investor workflows without explicit permissions.
- Shared-hosting compatibility without Redis, Horizon, VPS or production Node runtime.
- Hostinger/Supabase runtime testing remains a separate deployment verification gate.
