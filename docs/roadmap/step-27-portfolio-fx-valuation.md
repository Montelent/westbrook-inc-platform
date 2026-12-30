# Step 27 — Verified FX conversion in indicative valuation

## Goal

Extend indicative portfolio valuation to support foreign-currency instruments only when a directly matching, independently verified FX reference rate is available.

## Conversion convention

The FX register defines one unit of the stored base currency as the recorded number of quote-currency units.

For a source market value in currency S and portfolio base currency T:

- If the verified rate is stored as T/S, convert by dividing the source amount by the rate.
- If the verified rate is stored as S/T, convert by multiplying the source amount by the rate.
- If S and T are identical, retain the amount without an FX rate.

Calculations use database numeric arithmetic. No PHP floating-point conversion is used.

## Controls

- Only verified FX reference rates are eligible.
- The latest effective rate for the direct pair is considered; a newer unverified or rejected rate blocks use of an older verified rate.
- Multiple latest rates sharing the same effective timestamp are treated as ambiguous and block the line.
- FX effective time must be within PORTFOLIO_FX_MAX_AGE_HOURS (default 24 hours).
- No triangulation, cross-rate calculation, implicit rate inversion, interpolation or carry-forward is performed.
- The FX rate ID, pair, value and effective timestamp are retained on each valuation line.
- Source-currency market value and portfolio-base-currency converted value are stored separately.
- The run total is the sum of converted line values and is published only when every position is valued.

## Boundaries

- The result remains indicative recorded-securities market value, not NAV or an official accounting/investor valuation.
- This does not approve the underlying FX source hierarchy, accounting cut-off, bid/ask/mid convention, spread, fees, rounding or regulatory reporting policy.
- No cash, liabilities, accrued income, derivatives, corporate actions, unsettled trades, fees or taxes are included.
- A missing, stale, ambiguous, unverified or rejected FX rate produces an exception; the engine does not estimate a replacement.

## Hosting

The conversion is synchronous and uses database numeric arithmetic. No Redis, queue worker, scheduler or WebSocket process is required.
