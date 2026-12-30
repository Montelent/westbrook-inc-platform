# Step 22 — Market-data freshness controls

## Goal

Make the age of every market observation visible without confusing data freshness with data correctness, valuation or permission to trade.

## Delivered

- Configurable freshness windows by asset class in `config/market-data.php`.
- A dedicated `MarketDataFreshnessService` that classifies observations as fresh or stale for display.
- Freshness metadata exposed by the market-data management screen.
- A visible freshness status in the observation register.
- Environment overrides for operational thresholds without changing application code.

## Safety boundaries

- Freshness is an operational warning only.
- Fresh observations are not automatically accepted or treated as official prices.
- Stale observations are not deleted or modified.
- The service does not infer exchange holidays, trading sessions, provider outages or asset-specific valuation calendars.
- A human quality review remains separate from freshness classification.
- No portfolio valuation, FX conversion, execution, allocation or order routing is performed.

## Configuration

The default thresholds can be changed using environment variables:

- `MARKET_DATA_FRESHNESS_DEFAULT_MINUTES`
- `MARKET_DATA_FRESHNESS_EQUITY_MINUTES`
- `MARKET_DATA_FRESHNESS_FUND_MINUTES`
- `MARKET_DATA_FRESHNESS_BOND_MINUTES`
- `MARKET_DATA_FRESHNESS_INDEX_MINUTES`
- `MARKET_DATA_FRESHNESS_FX_MINUTES`
- `MARKET_DATA_FRESHNESS_COMMODITY_MINUTES`
- `MARKET_DATA_FRESHNESS_CRYPTO_MINUTES`
- `MARKET_DATA_FRESHNESS_OTHER_MINUTES`

These are initial operational defaults and must be calibrated against the relevant provider, exchange, instrument and reporting requirements before production use.

## Hosting

This feature is synchronous, configuration-driven and database-neutral. It does not require Redis, a queue worker, WebSockets or a scheduled process.
