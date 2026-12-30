# Step 30 — Accepted valuation history and value movement

## Goal

Provide a historical view of independently accepted indicative valuation runs and a transparent comparison between the latest two accepted dates.

## Delivered

- Loads only complete valuation runs with an accepted independent review.
- Deduplicates accepted runs by valuation date and retains the latest generated run for each date.
- Displays up to 12 accepted valuation dates.
- Calculates exact base-currency value difference and percentage movement using database numeric arithmetic.
- Zero starting value produces no percentage rather than division by zero.
- Analytics are permission-scoped to management/risk valuation readers.

## Interpretation

The comparison is **change in accepted indicative recorded-position value**, not investment performance, total return, time-weighted return or money-weighted return.

It does not adjust for subscriptions, withdrawals, contributions, distributions, dividends, interest, fees, taxes, corporate actions or unsettled transactions. It must not be presented as an investor return or benchmark-relative performance.

## Hosting

The feature uses bounded database queries and exact numeric arithmetic. No background worker, scheduler, Redis or external analytics service is required.
