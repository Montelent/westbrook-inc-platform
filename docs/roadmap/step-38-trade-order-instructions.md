# Step 38 — Trade order instruction governance

## Goal

Provide an internal trade-order instruction register scoped to active portfolio-bound trader mandates, with maker-checker review and cancellation controls.

## Delivered

- Trader creates a draft buy/sell market or limit instruction for a permitted active instrument.
- Each instruction is bound to the trader profile, active mandate assignment, specific portfolio and instrument.
- Assignment, mandate, portfolio and instrument eligibility are checked in the service and PostgreSQL trigger.
- Mandate permissions support exact instrument symbols and approved asset-class names/aliases.
- Draft-to-review submission and independent approve/reject workflow.
- Maker-checker enforcement prevents the order creator from approving their own instruction.
- Trader or authorised management can cancel draft, in-review or approved instructions before any external execution.
- Management/risk review register and trader-owned instruction list.
- Audit events retain creation, submission, review and cancellation actions.

## Critical boundary

An approved status means an internal instruction passed the platform's review workflow. It does **not** mean the order was transmitted, accepted by a broker, executed, settled or allocated to investor capital.

There is deliberately no broker/MT5/exchange connector, order-routing endpoint, execution endpoint, settlement flow or automatic position update. No trade is placed by this feature.

## Risk controls not yet provided

This first instruction workflow does not perform pro-forma portfolio exposure checks, cash/available-balance checks, buying-power checks, liquidity checks, price collars, market-session controls or pre-trade compliance screening. Those require separately approved policies and additional controls before any execution integration.

## Hosting

The workflow is synchronous and database-backed. No queue worker, Redis, scheduler or WebSocket service is required.
