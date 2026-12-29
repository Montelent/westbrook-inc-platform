# Step 20 — Market-data quality and freshness governance

## Purpose

Add independent quality review to the immutable market observations introduced in Step 19. An observation is not trusted merely because it was received from a provider.

## Included

- Independent accept/quarantine review by a user other than the observation recorder.
- Mandatory review reason and immutable reviewer attribution/timestamp.
- One final quality decision per observation; corrections require a new observation rather than rewriting history.
- PostgreSQL append-only review guard and audit event.
- Management screen controls for accepting or quarantining unreviewed observations.

## Boundaries

- Acceptance means the observation passed this internal data-quality review only; it is not a valuation approval.
- No automatic stale-price acceptance, valuation, FX conversion, portfolio calculations, order routing or trade execution.
- Provider adapters and market-session calendars remain later steps.

## Completion gate

PHP 8.3/8.6, Pint, TypeScript, production build, feature tests and PostgreSQL 18 review guard tests must pass.
