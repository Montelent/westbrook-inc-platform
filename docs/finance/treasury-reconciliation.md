# Treasury bank reconciliation

This increment adds a controlled reconciliation workflow on top of private statement ingestion.

## Workflow

1. A finance user selects an active treasury account and a date range fully contained in exactly one open accounting period.
2. The system assigns previously unassigned imported statement lines in that range to a new draft reconciliation. Overlapping reconciliations for the same bank account are rejected.
3. The preparer matches each statement line to a posted journal line or excludes it with a documented reason.
4. Matching requires the same mapped cash ledger account, currency, exact signed amount, and a posted journal effective within the reconciliation date range. A journal line can only be matched once.
5. Every line must be matched or excluded before submission.
6. A different user with the review permission must approve or reject the submission with a rationale. A rejected reconciliation returns to draft; the preparer can correct it and submit again for a fresh independent review.
7. Approval locks the reconciliation and its statement-line metadata. Imported source values are immutable throughout.

## Data and controls

- Statement source data remains unchanged; matching, exclusion, and review are separate reconciliation metadata.
- Amount comparisons use PostgreSQL numeric values and decimal strings, never JavaScript floating-point arithmetic for authoritative matching.
- A unique constraint prevents a posted journal line from being matched to multiple statement lines.
- PostgreSQL triggers protect statement source fields, lock reconciliation lines after submission, enforce line-state consistency, and constrain reconciliation state transitions.
- Eloquent guards mirror the state rules for application workflows. Database triggers remain the authoritative protection against direct SQL updates.
- Reconciliation creation is capped at 5,000 statement lines to bound the work item and review payload.
- All creation, matching, unmatching, exclusion, re-inclusion, submission, and review decisions are audited transactionally.

## Deliberate limitations

- No bank API integration, payment initiation, automatic ledger posting, or journal creation is performed.
- This workflow does not calculate statement opening/closing balances, interest, fees, FX translation, or cash-flow forecasts.
- Exclusions are explicit exceptions, not proof that a bank-side transaction is immaterial or resolved. Reviewers must assess the rationale and supporting evidence.
- The current UI lists recent reconciliations and loads their bounded statement lines. Larger production workflows may require server-side pagination and document attachment/evidence handling.
- Local statement file storage remains a testing-only configuration. Production requires private durable storage, backups, malware scanning, retention controls, and access monitoring.
- PostgreSQL CI validates database triggers. Hostinger/Supabase deployment and real banking data have not been tested.

No real-money operations should be enabled from this increment alone. Obtain jurisdiction-specific legal, regulatory, accounting, and independent security review before production use.
