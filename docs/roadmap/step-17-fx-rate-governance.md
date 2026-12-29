# Step 17 — Multi-currency and FX reference-rate governance

## Objective

Establish the currency reference set and a controlled, auditable register of manually sourced exchange-rate observations. This is a prerequisite for future multi-currency reporting; it is not an FX conversion engine.

## Included scope

- Seed the four specification currencies: NGN, USD, GBP and EUR.
- Read-only currency reference registry using ISO currency codes and minor-unit metadata.
- Exchange-rate observations with base currency, quote currency, positive exact decimal rate, effective timestamp, source type/reference and source description.
- Explicit quote convention: one unit of the base currency equals the stored number of quote-currency units.
- Draft, in-review, verified and rejected workflow.
- Maker-checker approval; maker cannot verify their own rate.
- Draft edits require an update reason; submitted and verified rates are immutable.
- Rate history searchable by currency pair, effective date and verification status.
- Finance can create and submit observations; management independently verifies/rejects.
- PostgreSQL NUMERIC storage; no binary floating-point conversion.
- Audit events for rate creation, draft update, submission and review.

## Data and governance rules

- Rates are manually entered reference observations and must retain their stated source and effective timestamp.
- A verified rate means an authorised reviewer reviewed the recorded source/reference; it is not proof of live market execution or an executable quote.
- No rate is automatically selected as an accounting, valuation, investor reporting or settlement rate.
- No automatic rate inversion, interpolation, carry-forward, daily close selection or cross-rate calculation.
- No converted monetary amounts are generated or stored.
- No FX conversion is applied to ledger journals, investor balances, portfolio values, fees, company financials or trader performance.
- No spread, markup, transaction fee or rounding policy is assumed.
- Before using rates for accounting or investor reporting, management must approve source hierarchy, rate-selection timing, bid/ask or mid-rate convention, staleness limits, rounding, currency minor-unit treatment, correction/reversal policy and permitted use cases.
- Historical verified rate records are immutable; corrections require a new record and must not overwrite prior observations.

## Excluded scope

- Automated FX provider or bank API integrations.
- Currency conversion calculations or translated balances.
- FX gains/losses, revaluation, hedging or settlement.
- Automatic accounting or portfolio valuation.
- Exchange-rate alert thresholds or trading decisions.

## Completion gates

- PHP 8.3 and 8.6 tests and Pint pass.
- Frontend TypeScript checks and production build pass.
- PostgreSQL 18 tests prove exact rate precision, currency-pair validity, maker-checker review and immutable verified rates.
- Authorization tests prove only finance can create/submit and management can independently review.
- Shared-hosting compatibility without Redis, Horizon, VPS or production Node runtime.
- Hostinger/Supabase runtime testing remains a separate deployment verification gate.
