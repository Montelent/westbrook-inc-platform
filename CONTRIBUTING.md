# Contributing

## Branching
- Keep `main` deployable and protected by review.
- Use short-lived branches named by purpose, such as `feature/investor-onboarding`, `fix/ledger-posting` or `docs/architecture`.
- Do not commit directly to `main`.

## Pull requests
Every pull request should include:
- the problem and intended outcome;
- affected domain/module and any data model changes;
- authorization and audit implications;
- migrations and rollback considerations;
- tests added or updated and their results;
- screenshots for user-interface changes;
- configuration changes documented in `.env.example` without real secrets.

Keep pull requests focused and reviewable. Do not merge a pull request until required checks pass and the owner approves.

## Engineering rules
- Enforce authorization on the server for every protected operation.
- Keep domain logic out of controllers and UI components.
- Use database transactions for multi-record business operations.
- Use decimal-safe monetary arithmetic; never use floating-point values for money.
- Financial postings must be balanced, idempotent, auditable and reversible.
- Do not edit or delete posted financial history.
- Add tests for both successful and forbidden access paths.
- Never add real customer/investor data or secrets to fixtures, logs or commits.

## Before requesting review
Run the available formatter, static analysis, automated tests and frontend build. Include the exact commands and results in the pull request description. If a check cannot be run locally, say so explicitly.
