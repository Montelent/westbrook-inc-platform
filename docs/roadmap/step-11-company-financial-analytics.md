# Step 11 — Company financial analytics and ledger reporting

**Status:** In progress — reporting design and implementation boundary.

## Objective

Build read-only, ledger-derived company financial analytics for authorised management and finance users. Posted double-entry journal lines are the sole source for ledger balances. Company revenue/expense source-register aggregates remain operational workflow reports and must not be treated as posted financial results.

## First delivery slice

- Trial balance grouped by ledger account and currency, with debit, credit and net balances.
- General ledger account activity with journal reference, effective date, posting date, description, currency, debit and credit.
- Company income/expense analysis from posted journal lines and the approved ledger account classifications.
- Balance sheet category totals from posted asset, liability and equity accounts, only where the chart of accounts is appropriately classified.
- Date-range and accounting-period filters, currency-separated results, pagination and export-ready query boundaries.
- Explicit source, reporting period, currency and posted-only labels.

## Non-negotiable reporting rules

1. Only posted journal entries contribute to ledger reports. Draft, submitted, approved-not-posted, rejected and cancelled items must never affect balances.
2. Use exact decimal database arithmetic. Do not cast financial amounts to PHP/JavaScript floating point for aggregation or display calculations.
3. Never combine currencies. Each currency is a separate report partition until an approved FX source, timestamp, conversion methodology and rounding policy exist.
4. Opening balances must be derived from all posted journal activity before the selected start date, not from guessed or seeded amounts.
5. Period activity and as-of balances must be distinguished. Effective date and posted date must not be conflated.
6. Reversals remain visible as posted journal entries and must not be silently netted away.
7. Reports are management information, not audited statements, statutory accounts, tax returns or regulatory filings.
8. A profit-and-loss or balance-sheet presentation is only valid to the extent the chart of accounts uses approved classifications. Do not infer missing retained earnings, tax, FX, consolidation or accounting policy.
9. Investor capital, investor assets/liabilities, portfolio valuation and trading performance remain separate from company financial results.
10. Report endpoints require granular read permissions and must not expose private evidence or unrelated investor data.

## Security and performance

- Server-side authorisation on every report and export endpoint.
- Bound date/period/currency filters; reject invalid ranges.
- Query only posted journal headers and their lines.
- Paginate detailed account activity; cap aggregate dimensions.
- Use database-side decimal aggregation and grouping.
- Avoid loading all journal lines into application memory.
- Audit sensitive report exports, including actor, report type, filter range and timestamp.
- Keep exports private/no-store and avoid public storage URLs.

## Exclusions

- No FX conversion or consolidated multi-currency totals.
- No fee, tax, payroll, budget or forecasting calculations.
- No automated market valuations, investor portfolio reporting or trader performance metrics.
- No journal mutation or posting from the reporting module.
- No claim of IFRS/local statutory compliance or audited financial statement status.
- No production real-money use before accounting, legal, regulatory and independent security approval.

## Completion gate

PHP 8.3/8.6 tests, Pint, TypeScript, Vite production build and PostgreSQL 18 integration tests must pass. Include tests proving non-posted journals are excluded, currency partitions remain separate, opening balances use pre-range posted activity, reversals remain represented, permissions are enforced, and decimal totals are preserved. Shared-hosting compatibility must be maintained without Redis, Horizon, a VPS or a production Node runtime.
