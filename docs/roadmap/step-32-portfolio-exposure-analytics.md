# Step 32 — Portfolio concentration analytics

## Goal

Add a permission-scoped concentration view using only the latest complete portfolio valuation run with an accepted independent review.

## Delivered

- Top instrument holdings and their share of recorded position value.
- Asset-class mix.
- Source-currency mix, expressed in portfolio base currency.
- Largest single-instrument weight.
- Instrument-level Herfindahl-Hirschman concentration index (HHI).
- Exact database numeric aggregation and percentage calculations.
- Management/risk read permission; no exposure data is added to investor-facing screens.

## Interpretation limits

These are concentration indicators, not a complete risk model. They do not calculate VaR, expected shortfall, beta, volatility, tracking error, liquidity, duration, counterparty exposure, stress scenarios or drawdown.

The denominator is only the accepted recorded securities-position market value from the valuation run. Cash, liabilities, accrued income, derivatives, unsettled transactions, fees and taxes are not included. The output must not be treated as NAV or as a full portfolio-risk assessment.

## Hosting

The service uses bounded database aggregation and numeric arithmetic. No worker, scheduler, Redis or external analytics service is required.
