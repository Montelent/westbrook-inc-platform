# Step 19 — Market-data foundation

## Purpose

Establish a provider-neutral, read-only market-data layer as the first Phase 3 integration. It is a source of timestamped observations for later portfolio analytics; it is not an order-routing or execution system.

## Included

- Instrument registry with symbol, asset class, venue, quote currency and provider symbol mapping.
- Immutable market-data observations with provider provenance, provider reference, observation and receipt timestamps, payload hash, prices and volume.
- Decimal precision and database constraints for positive prices, non-negative volume and valid bid/ask spreads.
- Role-gated access and ingestion, audit records, duplicate provider-reference protection.
- A management read-only screen for instruments and recent observations.

## Deliberate boundaries

- No broker, MT5, exchange, market-data vendor or public API connection is enabled in this step.
- No API credentials or secrets are collected in the UI.
- No trading, order creation, portfolio valuation, FX conversion or financial posting.
- No observation is automatically accepted as an official valuation; records remain unreviewed.
- Provider adapters, scheduling, staleness policy, reconciliation and entitlement checks are follow-up steps.

## Completion gate

PHP 8.3 and 8.6, Pint, TypeScript, production build, feature tests and PostgreSQL 18 constraints must pass. Provider credentials and Hostinger/Supabase deployment are not part of this step.
