# Step 45 — Official broker/custodian statement matching

## Goal

Compare manually transcribed official broker/custodian statement lines against independently accepted external execution-fill and settlement reports.

## Delivered

- Statement institution, masked account reference, statement reference and line reference.
- Execution venue and external execution reference.
- Side, instrument, execution time, quantity, price, currency and gross amount.
- Fee, net cash movement, settlement state and settlement date.
- Automatic comparison against the accepted fill and accepted settlement evidence.
- Execution timestamps allow a narrow 60-second tolerance; numeric amounts use explicit decimal tolerances.
- Matched/mismatch outcome with immutable mismatch reason list.
- Independent accept/quarantine review with maker-checker separation.
- At most one accepted official statement line per execution fill.
- Audit events and trader/management views.

## Review rules

- A mismatched line cannot be accepted; it can only be quarantined.
- A matched line still requires an independent reviewer.
- A second statement line cannot be accepted once one match has been accepted for the same fill.
- Full bank/custody account numbers are not collected; only a masked reference is accepted.
- The source file itself is not uploaded by this workflow. The source reference and SHA-256 hash identify the evidence outside the platform.

## Boundaries

- This is manual line-level reconciliation, not automated statement file parsing or direct bank/broker connectivity.
- An accepted match means the internal reviewer accepted the submitted statement transcription and its matching result; it does not prove the external institution issued the statement.
- No accounting journal, cash balance, portfolio position, custody record or investor balance is automatically updated.
- No broker order execution, payment or settlement is initiated.

## Hosting

Synchronous database-backed matching and review. No external API, worker, Redis, scheduler, WebSockets or VPS is required.
