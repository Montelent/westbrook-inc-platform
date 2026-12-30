# Step 28 — Indicative valuation review governance

## Goal

Separate generation of an indicative portfolio valuation run from its independent internal review.

## Delivered

- One immutable review record per valuation run.
- Accept/quarantine decision with mandatory review rationale.
- Maker-checker enforcement: the valuation-run creator cannot review their own run.
- Only complete runs can receive a final review.
- Reviewer identity and review timestamp retained.
- PostgreSQL update/delete protection and audit events.
- Management interface exposes the review state and controls separately from the generated run.

## Boundaries

- Acceptance means internal data-governance review only. It does not make the run NAV, an official investor statement, an accounting valuation or a regulatory report.
- Incomplete runs cannot be accepted; their source exceptions must be resolved and a new run generated.
- Review does not alter valuation inputs, lines, methodology version or the immutable run.
- No investor portal publication, fund accounting, custody, trading, funding, fee/tax calculation or regulatory filing is enabled.

## Hosting

The workflow is synchronous and database-backed. No queue worker, Redis, cron process or WebSocket service is required.
