# Step 36 — Accepted valuation audit export

## Goal

Provide an auditable CSV export for complete indicative valuation runs that have received independent acceptance.

## Delivered

- Permission-gated CSV export from the portfolio management screen.
- Export is limited to a run belonging to the requested portfolio, with complete status and accepted independent review.
- Includes portfolio/run identifiers, valuation methodology version, instrument and position snapshot references, market observation provenance, FX rate provenance and converted amounts.
- Text fields are protected against spreadsheet formula injection.
- Private/no-store response headers and content-type sniffing protection.
- Export action is recorded in the governance audit log.

## Boundaries

- Export is an internal audit/reconciliation artifact, not an investor statement, NAV certificate, accounting report or regulatory filing.
- Only accepted indicative securities-position valuations are exported; incomplete or quarantined runs are not available.
- No investor-facing download route is added.

## Hosting

The CSV is streamed directly from the application using existing database records. No file-generation worker or object-storage service is required.
