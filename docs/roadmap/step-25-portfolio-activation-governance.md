# Step 25 — Portfolio mandate approval and activation

## Goal

Ensure a portfolio cannot accept position snapshots until its mandate has passed independent approval.

## Delivered

- Draft-to-review submission workflow for portfolio creators.
- Independent approval or rejection by a separately permissioned reviewer.
- Creator/reviewer separation enforced in the application service and PostgreSQL trigger.
- Mandatory approval rationale, reviewer identity and timestamps.
- Rejected portfolios can be resubmitted for another independent decision.
- Portfolio activation state and review details exposed in the management screen.
- Position snapshot capture is restricted to independently approved active portfolios.
- Governance audit events for submission and decision.

## Boundaries

- Activation is an internal platform workflow and does not establish legal authority, suitability, client consent, custody or discretionary-management permission.
- No investor funds, securities, custody accounts, subscriptions, redemptions or trades are moved.
- No NAV, valuation, performance, fee, tax, FX or exposure calculation is introduced.
- A portfolio's base currency remains metadata until a later, approved valuation methodology exists.

## Hosting

All workflow steps are synchronous and transaction-backed. No queue worker, Redis, cron process or WebSocket server is required.
