# Step 41 — Pre-trade cash and holdings verification

## Goal

Connect approved source records to the internal trade-order approval workflow so a buy instruction cannot be approved without sufficient accepted available cash, and a sell instruction cannot be approved without sufficient accepted holdings.

## Buy-side checks

- Requires at least one active cash account in the order currency.
- Uses the latest snapshot for every active cash account in that currency.
- Every latest snapshot must be independently accepted and within the configured freshness window.
- Market buys require a latest accepted market observation within the configured freshness window and in the instrument's quote currency.
- Limit buys use the order limit price as a conservative notional estimate.
- Existing approved buy instructions are treated as outstanding commitments and deducted from available cash before a further buy is approved. Limit buys reserve quantity × limit price; approved market buys reserve their stored passed-assessment notional. A legacy approved market buy without an assessment blocks additional buy approval until cancelled or reconciled.
- An unpriceable outstanding market-buy instruction blocks further buy approval until it is cancelled or reconciled.

## Sell-side checks

- Requires the latest portfolio position snapshot for the instrument.
- Conflicting latest-date position sources block approval.
- The latest snapshot must be independently accepted and within the configured age window.
- Existing approved sell instructions are treated as outstanding commitments and deducted from the accepted position quantity.

## Audit and concurrency

- Every approval attempt records an immutable passed/blocked assessment with reviewer, timestamp, reason code, source snapshot IDs and relevant order references.
- A blocked assessment is committed to the audit trail while the order remains in review.
- The portfolio row is locked during approval checks so concurrent approvals for the same portfolio serialize before considering existing approved order commitments.
- Existing approved instructions remain reserved until cancelled; no fill or execution lifecycle is implemented.

## Configuration

- `PORTFOLIO_PRETRADE_CASH_MAX_AGE_MINUTES` (default 1440)
- `PORTFOLIO_PRETRADE_MARKET_MAX_AGE_MINUTES` (default 60)
- `PORTFOLIO_PRETRADE_POSITION_MAX_AGE_DAYS` (default 1)

## Boundaries and limitations

This is a conservative internal control, not a complete pre-trade compliance engine or a broker's buying-power calculation.

- Cash and holdings are based on manually/provider/statement-recorded snapshots; the platform does not independently connect to custodians or banks.
- Fees, taxes, FX conversion, margin, credit facilities, unsettled trades, pending deposits/withdrawals, encumbrances, corporate actions, lot sizes, market-session rules and liquidity are not automatically calculated.
- Risk-limit, compliance/sanctions and settlement checklist items remain human attestations, not automated integrations.
- Limit-buy estimates use quantity × limit price and exclude fees/taxes.
- Approved orders are treated as full outstanding commitments until manually cancelled; there is no fill, partial-fill or broker acknowledgement state.
- No broker, MT5 or exchange order routing, execution, settlement, custody movement or investor capital allocation is enabled.

## Hosting

The checks are synchronous and database-backed. They do not require Redis, a queue worker, a scheduler, WebSockets or a VPS.
