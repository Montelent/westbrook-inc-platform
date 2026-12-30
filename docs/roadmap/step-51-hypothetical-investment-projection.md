# Step 51 — Hypothetical investment projection calculator

## Goal

Provide a public calculator for exploring user-entered hypothetical investment assumptions without presenting projections as forecasts or guaranteed returns.

## Inputs

- Initial capital.
- Monthly contribution.
- Assumed annual return (positive or negative).
- Annual management fee rate.
- Profit-sharing rate.
- Duration in months.
- Active reporting currency.

## Calculation methodology

- Monthly compounding using the entered annual return divided by twelve.
- Monthly contributions are assumed at month-end.
- Management fees are charged monthly against the opening balance.
- Profit sharing is applied only to positive projected gain after management fees.
- Currency display uses the configured currency minor-unit precision.
- Yearly checkpoints show gross projected value, value after management fees and cumulative management fees.

## Outputs

- Total contributed capital.
- Gross projected value.
- Projected value before profit sharing.
- Estimated management fees and profit share.
- Total estimated fees.
- Final hypothetical value and estimated net gain/return percentage.

## Limitations and disclosures

- Results are hypothetical and are not forecasts, investment advice, offers, commitments or guarantees.
- The calculator does not use live market data or a user's actual investment records.
- Taxes, inflation, FX changes, liquidity, variable contributions, fee hurdles, fee caps and other unentered charges are excluded.
- The calculation is an illustrative model and should not be used as an accounting or investor-statement figure.
- No input or result is stored as an investment instruction or financial transaction.

## Hosting

Pure PHP calculation with an Inertia page. No external provider, database write, queue worker, Redis, scheduler or VPS dependency.
