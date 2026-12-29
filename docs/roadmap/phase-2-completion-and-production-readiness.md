# Phase 2 completion and production-readiness gate

## Implementation status

The Phase 2 Advanced Management foundations have been consolidated into `main` through PR #28 on 29 December 2026. The merged implementation includes:

- Company revenue and expense controls.
- Company financial analytics and ledger reporting.
- Risk limits and manual risk-observation governance.
- Trader portal, mandate assignment and source-labelled activity reporting.
- Compliance case management.
- Persistent in-app workflow notifications.
- Multi-currency reference data and governed manual FX reference rates.
- Investor profile onboarding and management review.

The merge passed the repository's PHP 8.3 and 8.6 tests, Pint, frontend TypeScript and production build, and PostgreSQL 18 constraint tests.

## Production-readiness gates still outstanding

The code merge does not mean the platform is production-ready. Complete and document these checks before deployment:

1. **Hostinger shared hosting**
   - Confirm the selected PHP runtime meets the project's minimum version and required extensions.
   - Confirm the document root points to Laravel's `public/` directory and Apache rewrite rules work.
   - Build frontend assets in CI or another build environment; production must not require Node.js.
   - Verify writable storage and bootstrap/cache directories, permissions, symlinks and log rotation.
   - Verify cron scheduling for Laravel's scheduler. Do not assume a persistent queue worker is available.

2. **Supabase PostgreSQL**
   - Configure the Supabase Session pooler with TLS and the correct port/credentials from the project dashboard.
   - Run migrations against a clean test database and verify all PostgreSQL-specific triggers, constraints and indexes.
   - Exercise transaction rollback, row locking, idempotency and concurrent maker-checker actions.
   - Confirm backup/restore, retention and point-in-time recovery arrangements.

3. **Private files and evidence**
   - Replace testing-only local private storage with durable private object storage before storing production evidence.
   - Add malware scanning/quarantine, least-privilege access, retention/deletion policy and backup verification.
   - Keep evidence outside the public web root and preserve audited access.

4. **Mail and notifications**
   - Verify SMTP delivery, SPF, DKIM, DMARC and bounce handling before enabling email notifications.
   - In-app database notifications work without a queue worker; email, SMS and push delivery remain disabled.

5. **Security and operations**
   - Verify MFA enforcement, password reset, email verification, invitation expiry, rate limits and role/permission boundaries.
   - Verify audit-log retention, alerting, incident response, secrets rotation and staff offboarding.
   - Perform dependency, application security and access-control reviews in the deployed environment.

6. **Legal, regulatory and accounting**
   - Obtain Nigerian legal/regulatory advice on the exact services, permissions, disclosures and licensing required.
   - Approve accounting policies, investor-money segregation, fee/tax treatment, FX source and rate-selection methodology, valuation and reporting methodology, and delegation-of-authority limits.
   - Validate all policies with qualified accounting and compliance professionals before real investor funds or live financial records are accepted.

## Explicitly disabled / excluded

- No live investor deposits, withdrawals, subscriptions, redemptions or settlement.
- No trade execution, broker/MT5/exchange integration or automatic portfolio allocation.
- No FX conversion, revaluation, automatic rate selection or translated financial statements.
- No automated valuation, performance, fee, tax or AI investment decisions.
- No KYC/AML/sanctions screening or regulatory filing.
- No deployment has been performed by this implementation work.

## Deployment gate

Deployment requires a separate explicit user approval after the Hostinger/Supabase runtime checks and legal, accounting, security and operational reviews are completed. CI success alone is not a deployment approval.
