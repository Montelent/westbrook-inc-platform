# Step 31 — Benchmark reference foundation

## Goal

Create a governed registry of benchmark definitions and source index-level observations for future benchmark analytics.

## Delivered

- Benchmark registry with unique code, name, type, currency, provider/publisher and methodology reference.
- Source observations with as-of date, exact decimal index level, source reference, payload hash and recorder.
- Immutable benchmark observations.
- One immutable accept/quarantine review per observation.
- Maker-checker enforcement: the observation recorder cannot review their own record.
- Permission-scoped management/risk access and audit events.
- Management screen for benchmark registration, observation capture and review.

## Boundaries

- Benchmark observations are reference data, not proof of executable investment returns.
- No benchmark return, annualisation, volatility, tracking error, attribution, portfolio comparison or investment recommendation is calculated.
- No benchmark provider API or automated market-data feed is connected.
- No index methodology is inferred; the benchmark's methodology reference and source must be supplied by authorised staff.
- Accepted observations are internal quality-reviewed records only.

## Hosting

All workflows are synchronous and database-backed. No Redis, queue worker, scheduler or WebSocket service is required.
