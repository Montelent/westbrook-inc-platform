# Step 12 — Risk management control registry

## Objective

Create the governed foundation for the Phase 2 Risk Management Centre. This step establishes how risk limits and risk observations are recorded, reviewed, audited and displayed. It does not claim to calculate live portfolio risk where verified position, valuation and market-data sources are not yet implemented.

## Included scope

- Risk limit register with explicit metric key, scope type, optional scope reference, threshold value, unit, currency where applicable, effective dates, rationale and source/policy reference.
- Draft, submitted, approved, rejected and retired lifecycle for risk-limit changes.
- Maker-checker review: the author cannot approve or reject their own submission.
- Versioned/immutable approved limit history; changes create a new revision rather than silently overwriting an approved limit.
- Permission separation for viewing, creating/submitting, reviewing and retiring risk limits.
- Audited manual risk-observation register with source classification, observed date, scope, description, severity, supporting reference and lifecycle.
- Risk dashboard that distinguishes approved limits, manually recorded observations and any future calculated metrics.
- Filters by scope, severity, status and date; paginated registers.
- No default thresholds or assumed risk appetite. Initial limits must be supplied and approved by authorised management.
- Database constraints for lifecycle integrity, immutable approved history and maker-checker rules.
- Tests for authorization, maker-checker, immutable revisions, source labelling and audit events.

## Data and governance rules

- A configured threshold is policy data, not proof that a portfolio currently breaches it.
- No alert may be labelled automated, live or calculated unless it is produced from an identified, validated source and documented calculation method.
- Manual observations must remain labelled manual and must identify the actor, source, observed date and evidence reference.
- No inferred leverage, liquidity, exposure, volatility, drawdown, concentration or P&L.
- No investor or trader risk score/ranking based on incomplete or unverified data.
- No automatic trade blocking, portfolio liquidation, withdrawal restriction or other financial action.
- Risk-limit revisions retain the prior approved version, reviewer, effective date, rationale and audit trail.
- No cross-currency aggregation or FX conversion.
- Sensitive supporting files remain outside public storage and require a separate evidence security design before uploads are introduced.

## Excluded scope

- Live market data, MT5, exchange, broker or banking integrations.
- Portfolio valuation, position ingestion, leverage, liquidity, volatility, concentration, drawdown or stress-test calculations.
- Automated anomaly detection or notifications.
- Automatic enforcement or execution of risk actions.
- Investor portfolio or trader performance analytics.
- Legal/regulatory classification or policy thresholds.

## Completion gates

- PHP 8.3 and 8.6 tests and Pint pass.
- Frontend TypeScript checks and production build pass.
- PostgreSQL 18 constraints prove approved-limit immutability, revision integrity and maker-checker controls.
- Authorization tests prove risk users cannot access finance, investor or trader records outside granted permissions.
- Shared-hosting compatibility without Redis, Horizon, VPS or a production Node runtime.
- Hostinger/Supabase runtime testing remains a separate deployment verification gate.

## Policy decisions intentionally left open

Management must provide the risk appetite, metric definitions, units, scopes, thresholds, severity mapping, review authority, effective-date rules and escalation policy. The implementation must not invent these values.
