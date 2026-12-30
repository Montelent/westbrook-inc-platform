# Step 26 — Indicative portfolio valuation runs

## Goal

Create a reproducible, provenance-backed valuation run for approved portfolios while refusing to publish totals when source data is missing, stale, unreviewed or currency-incompatible.

## Methodology v1.0.0

For each instrument in an active portfolio, the run selects the latest position snapshot on or before the valuation date. It requires that snapshot to have an independent accepted review and to fall within the configured position age window.

The run then selects the latest market observation for the instrument on or before the valuation date. The observation must have an independent accepted review, a last-traded price, and a freshness classification of fresh. The instrument quote currency must match the portfolio base currency.

For an eligible line:

`Market value = accepted position quantity × accepted last-traded price`

Multiplication and aggregation are performed using database numeric arithmetic rather than PHP floating-point arithmetic.

## Delivered

- Immutable valuation run headers and line-level source provenance.
- Methodology identifier and version stored on every run.
- Position and market-observation references retained per line.
- Explicit exception states for unreviewed/quarantined positions or prices, stale inputs, missing prices, conflicting same-date position sources and currency mismatch.
- A run is complete only when every recorded instrument position is valued; incomplete runs do not publish a total.
- Portfolio management screen displays run status, valued/exception counts and totals only for complete runs.
- Configurable maximum age for position snapshots.

## Critical interpretation limits

- The displayed total is the indicative market value of recorded securities positions only. It is **not NAV**, fund value, client statement balance, accounting balance or official valuation.
- Cash, liabilities, accrued income, corporate actions, accrued interest, derivatives, fees, taxes and unsettled trades are not included.
- FX conversion is deliberately not performed. A quote-currency/base-currency mismatch creates an exception rather than an implicit conversion.
- A latest unreviewed or quarantined price blocks valuation; the engine does not silently fall back to an older accepted price.
- This first methodology is a technical calculation baseline, not an approved accounting or regulatory valuation policy.

## Hosting

Runs are synchronous and transaction-backed. Database numeric arithmetic is used to avoid PHP floating-point precision loss. No Redis, queue worker, scheduler or WebSocket process is required.
