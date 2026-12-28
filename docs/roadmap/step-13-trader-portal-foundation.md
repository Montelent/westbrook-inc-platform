# Step 13 — Trader profiles and mandate access foundation

## Objective

Begin the Phase 2 Trader Portal with controlled trader profiles, management-owned mandates and explicit assignment isolation. This step establishes identity and access boundaries before trade activity reporting is introduced in a later step.

## Included scope

- Trader profile linked to an existing active user with the trader role.
- Unique internal trader identifier, specialisation, experience summary and strategy description.
- Trader profile lifecycle: draft, in review, approved, rejected and suspended.
- Independent management approval; the trader cannot approve their own profile.
- Management-created mandate registry with mandate code, name, description, strategy reference and permitted instrument labels.
- Maker-checker mandate approval and immutable approved mandate definitions.
- Management-controlled mandate assignments with effective dates, assignment status and full assignment history.
- Independent assignment approval; the assignment maker cannot approve their own assignment.
- Trader dashboard showing only the trader's own profile and active assigned mandates.
- Management dashboard for trader profiles, mandate definitions and assignment review.
- Granular permissions for own profile access, mandate access, mandate management, assignment management and independent review.
- Audit events for profile creation/submission/review/suspension, mandate lifecycle and assignment lifecycle.

## Data and governance rules

- Traders can access only their own profile, active assignments and their own reports. Management access requires explicit permissions.
- A trader cannot assign themselves to a mandate, modify an assignment, approve their own report, administer investor accounts, or write to the financial ledger.
- Trade activity reporting, source verification and trader performance are deferred to Step 14. No trade activity is created in this step.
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
- Trade activity reports and performance analytics (planned for Step 14).

## Completion gates

- PHP 8.3 and 8.6 tests and Pint pass.
- Frontend TypeScript checks and production build pass.
- PostgreSQL 18 tests prove trader/mandate isolation, assignment integrity, immutable approved policies and maker-checker review.
- Authorization tests prove traders cannot read another trader's assignments or reports and cannot access finance or investor workflows without explicit permissions.
- Shared-hosting compatibility without Redis, Horizon, VPS or production Node runtime.
- Hostinger/Supabase runtime testing remains a separate deployment verification gate.
