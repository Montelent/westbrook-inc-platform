# Step 12 — Risk controls and exception management foundation

## Objective
Replace the placeholder Risk workspace with a controlled, auditable register for management-approved risk controls and observed exceptions. This is a policy and workflow foundation, not a portfolio risk calculator or live trading monitor.

## Included
- Risk control definitions with a stable key, description, measurement unit, comparison operator, exact decimal threshold, optional currency, scope, effective dates and lifecycle status.
- Maker-checker workflow: a control's creator cannot approve it; only an independently authorised risk reviewer may approve or reject it.
- Approved controls are immutable. Changes require a new control version; retiring a control is a separately audited action.
- Risk observations/exceptions record the control, observed decimal value, unit/currency, observation timestamp, source type/reference, verification status and explanatory notes.
- New observations always start unverified, except estimates which retain an estimated label. Only system-derived or external observations with a source reference may receive a separate, append-only independent verification record from a different authorised reviewer. Manual and estimated data can never be presented as independently verified.
- Risk dashboard summaries show approved controls, open observations, append-only observation review status and provenance. Observations move from open to under review, then resolved or dismissed; they cannot be reopened or silently edited. No invented risk scores or aggregated values across incompatible units/currencies.
- Fine-grained permissions, server-side authorization, audit events, validation, rate limits and database constraints.
- Responsive Risk workspace, empty states and clear data-source / methodology labels.

## Controls and non-goals
- No default limits, thresholds, risk appetite, escalation windows or approval thresholds are seeded. Management must define and approve the actual policy values.
- No automated risk calculation against portfolios, trades, leverage, liquidity or market prices until trusted portfolio/trading data sources and metric methodologies exist.
- No external broker, MT5, exchange, bank or market-data integration.
- No AI risk scoring or investment decisions.
- No automatic trading restrictions, liquidation, transaction holds or investor communication.
- No cross-currency comparisons or FX conversions.
- No investor balances, company ledger balances or financial statement figures are treated as portfolio risk data.
- No claim of regulatory compliance or suitability determination.

## Data and workflow rules
- Store numeric thresholds and observations in PostgreSQL exact decimal columns; never use PHP floats for financial/risk values.
- Each metric declares its measurement unit and optional currency; values are only comparable when metric key, unit, scope and currency agree.
- Observation provenance and verification status are mandatory.
- Draft controls are not active and cannot generate a risk breach.
- Only approved, currently effective controls can be used to classify an observation as an exception.
- Rejected observations remain auditable; corrections are new records, not silent edits.
- PostgreSQL guards enforce approved-control matching, exact threshold comparison, provenance consistency, valid observation review transitions and append-only observation/verification/review records even for direct SQL writes.
- Risk control approval is independent from creation. All review, approval, rejection and retirement actions are audited.
- Access is restricted to the Risk role and explicitly authorised management reviewers.

## Completion gate
- PHP 8.3 and 8.6 tests, Pint, frontend typecheck/build and PostgreSQL 18 constraint tests pass.
- Tests cover maker-checker, approved-control immutability/versioning, provenance, decimal precision, scope/unit/currency matching, effective dates, permissions and audit events.
- Compatible with Hostinger shared hosting and Supabase PostgreSQL; no Redis, Horizon, VPS or production Node runtime required.
- No deployment or real-money workflows are part of this step.

## Policy decisions required before live use
Management must provide the approved risk taxonomy, metric definitions and units, limits, scope semantics, effective dates, escalation rules, review authority and source-verification standards. Until then, the feature remains a controlled register and must not be represented as a live risk engine.
