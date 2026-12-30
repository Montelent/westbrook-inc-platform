# Step 53 — Market and investment calendar foundation

## Goal

Provide an internally governed calendar for important market, economic and investment dates without implying that external event feeds are connected.

## Event types

- Economic releases.
- Central-bank announcements and policy events.
- Earnings events.
- Market holidays.
- Investment maturity dates.

## Controls

- Country/currency scope, scheduled timestamp, all-day flag and impact level.
- Source type, source reference and SHA-256 payload hash.
- Immutable event source details with status-only cancellation.
- Independent accept/quarantine review; event creator cannot review their own event.
- Traders see only scheduled events with an accepted review.
- Management can create, review, filter and cancel events.
- Audit records for event creation, review and cancellation.

## Boundaries

- Events are manually recorded or transcribed from public/provider notices; no live economic calendar, exchange, earnings or central-bank feed is connected.
- Event time, impact and source accuracy must be verified by staff.
- Calendar events do not trigger trades, rebalance portfolios, change valuations or send notifications.
- Cancellation does not delete the source record.

## Hosting

Synchronous database-backed calendar. No external provider API, queue worker, Redis, scheduler, WebSockets or VPS is required.
