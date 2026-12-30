# Step 37 — Portfolio-bound trader mandate assignments

## Goal

Bind every newly created active trader mandate assignment to a specific active investment portfolio before the trader can use that mandate within the platform.

## Delivered

- Trader mandate assignments now reference an investment portfolio.
- Management can select only active portfolios when creating a new assignment.
- Assignment review requires the trader profile and trading mandate to be approved and the linked portfolio to remain active.
- PostgreSQL guard prevents new assignment activation without an active portfolio.
- Draft assignments remain bound to their originally selected portfolio; changing portfolio requires a new assignment.
- Trader portal displays only active assignments linked to active portfolios.
- Management assignment register shows the linked portfolio.
- Existing legacy assignments with no portfolio binding remain visible to management but are not exposed as active trader-usable assignments.

## Boundaries

- A portfolio-bound mandate assignment is an internal authorisation scope, not a broker account connection or external execution permission.
- No order entry, broker routing, market execution, settlement, custody or capital allocation is enabled.
- Existing unbound assignments are not silently backfilled to a portfolio; management must create a new reviewed assignment.

## Hosting

The workflow uses existing database transactions and permission controls. No queue worker, Redis or WebSocket service is required.
