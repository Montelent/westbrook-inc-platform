# Step 33 — Portfolio concentration limit assessments

## Goal

Compare a small, explicitly defined set of concentration metrics with approved portfolio-scoped risk limits.

## Supported metrics

- portfolio.max_single_instrument_weight — percentage, unit %.
- portfolio.instrument_hhi — Herfindahl-Hirschman concentration index, unit hhi.

## Assessment rules

- The assessment uses only the latest complete valuation run with an accepted independent review.
- The risk limit must be approved, effective on the valuation date, scoped to portfolio, and reference the exact portfolio code.
- The latest effective limit is selected; multiple limits on the same latest effective date are treated as ambiguous.
- Unit mismatches and missing metrics/policies are reported rather than coerced.
- The comparison is an exact numeric comparison against a maximum threshold.

## Boundaries

- Assessments are read-only policy comparisons. A breach does not automatically create a risk observation, alert, trade block, order rejection or compliance case.
- No VaR, expected shortfall, volatility, beta, liquidity, duration, counterparty, stress or drawdown model is introduced.
- No risk limit is invented or automatically assigned; authorised staff must configure and approve limits using the existing risk-limit workflow.
- Metrics remain concentration indicators based on recorded securities-position value, not NAV or a full risk assessment.

## Hosting

Assessments are synchronous, database-backed and permission-scoped. No background worker or external risk engine is required.
