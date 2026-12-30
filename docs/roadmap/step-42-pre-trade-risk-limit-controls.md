# Step 42 — Pre-trade risk-limit and concentration checks

## Goal

Project an order's effect on the portfolio's two currently supported concentration metrics and require the projected result to remain within current approved portfolio-scoped limits.

## Workflow

- Requires the latest complete portfolio valuation with an independent accepted review.
- Blocks when the valuation is stale or when newer position snapshots exist than the accepted valuation.
- Uses the limit price for limit orders and a fresh accepted market observation for market orders.
- Converts the order notional into portfolio base currency using one directly matching, independently verified and sufficiently recent FX reference rate. No synthetic cross-rate is inferred.
- Projects post-order portfolio value, maximum single-instrument weight and instrument HHI.
- Requires a unique, currently effective, approved portfolio-scoped limit for each supported metric.
- Blocks if either metric breaches its limit or the valuation, FX, market price or policy evidence is missing, stale or ambiguous.
- Records an immutable passed/blocked risk assessment with valuation, market-price, FX and risk-limit provenance.

## Supported risk metrics

- Maximum single-instrument weight (percent).
- Instrument concentration Herfindahl-Hirschman Index (HHI).

The order assessment is based on a projected notional adjustment to the latest accepted valuation. It is not a full portfolio revaluation and does not model correlations, volatility, VaR, stress loss, liquidity, sector limits, issuer limits, duration, counterparty exposure or market impact.

## Configuration

- `PORTFOLIO_PRETRADE_VALUATION_MAX_AGE_DAYS` (default 1)
- `PORTFOLIO_PRETRADE_FX_MAX_AGE_HOURS` (default 24)
- Reuses `PORTFOLIO_PRETRADE_MARKET_MAX_AGE_MINUTES` for market-price freshness.

## Important limitations

- A limit order uses its limit price; a market order uses the latest accepted market observation.
- Cross-currency conversion requires a single direct verified FX pair; triangulation is not performed.
- The projection assumes the current accepted valuation is a usable baseline. It does not automatically reprice every holding at current market levels.
- Only the two configured portfolio concentration metrics are checked. Missing/ambiguous policies block approval.
- This step does not implement automated regulatory compliance, sanctions, cash-flow, settlement, liquidity, margin or execution checks.
- The internal approved status still does not transmit an order to a broker or exchange.

## Hosting

Synchronous database queries only; no Redis, queue worker, scheduler, WebSocket service or VPS dependency.
