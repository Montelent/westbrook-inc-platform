# Step 29 — Historical valuation cut-off controls

## Goal

Allow authorised users to generate valuation runs for past business dates without accidentally using information that became available after the selected cut-off.

## Delivered

- Valuation dates may be historical but cannot be in the future.
- Market observations are selected only when observed at or before the selected date's end-of-day cut-off.
- Position snapshots must be dated on or before the selected date.
- Position snapshot reviews, market observation reviews and FX reference-rate reviews must also have occurred by the selected cut-off.
- Market-data freshness and position/FX age windows are evaluated relative to the selected valuation cut-off, not the current date.
- Methodology version is advanced to 1.2.0.
- Management UI includes an as-of date selector.

## Look-ahead protection

A record that was accepted or verified only after the selected valuation date is treated as unreviewed for that historical run. A later price, position correction or FX rate cannot silently enter an earlier valuation.

## Boundaries

- This supports reproducible historical indicative runs; it does not create official performance, NAV or investor-reporting outputs.
- No cash-flow-adjusted return, time-weighted return, money-weighted return, benchmark attribution, corporate-action adjustment or fee/tax treatment is calculated.
- Historical runs remain immutable; corrections require a new run with retained provenance.

## Hosting

Historical runs use synchronous database queries and exact numeric arithmetic. No scheduler, queue worker or external service is required.
