# Hostinger Shared Hosting + Supabase PostgreSQL (Development)

## Decision

For the initial test environment, run the Laravel application on Hostinger shared hosting and use Supabase as the managed PostgreSQL provider.

This is a deployment choice, not an application dependency. Laravel must connect through its native PostgreSQL PDO driver and Laravel's database layer. Do not make Supabase Auth, the Supabase JavaScript client, Data API, Storage or Realtime mandatory for core application workflows. This keeps the application portable to any compatible PostgreSQL provider.

Supabase Free is acceptable for disposable development and early functional testing only. Do not store real investor records, identity documents, payment credentials or live financial data in this test project.

## Version policy — latest stable, not prerelease

At scaffold time, select the latest stable patch releases, recheck security advisories and commit lockfiles:

- Laravel 13 latest stable 13.x patch.
- PHP 8.6 latest security patch where available; Laravel 13 supports PHP 8.3–8.6. Hostinger must provide at least PHP 8.3. If it does not offer 8.6, use its newest supported compatible PHP version for deployment and run CI against PHP 8.6.
- Vue 3 latest stable release (do not select Vue 3.6 alpha/RC until stable).
- Inertia.js 3 latest stable Laravel and Vue adapters compatible with the selected Laravel release.
- TypeScript 7 latest stable.
- Vite 8 latest stable.
- Tailwind CSS 4 latest stable.
- Node.js 26 LTS for CI/building assets; Node is not needed on Hostinger at runtime.
- PostgreSQL newest generally available major offered by Supabase at project creation. PostgreSQL 19 is the current upstream major, but use it only if Supabase exposes it as a selectable supported version.

Do not use beta, alpha, release-candidate, nightly or canary versions in the production dependency graph. Keep dependencies reproducible with composer.lock and package-lock.json.

## Connection method

Use the **Supabase shared pooler — Session mode** initially:

- Host: copy the exact host from Supabase Dashboard → Connect → Session pooler.
- Port: 5432.
- Database: postgres unless deliberately configured otherwise.
- Username: copy the exact Session pooler username; it normally includes the project reference.
- Password: the database password set for the Supabase project.
- SSL: required.

Supabase documents Session mode as the IPv4-compatible option for persistent backends and confirms it supports prepared statements. Transaction mode is intended for short-lived/serverless connections and has different limitations. Use the exact connection string from the Supabase dashboard; never construct the pooler hostname or username manually.

## Hostinger prerequisites — verify before deployment

The Hostinger plan must provide all of the following:

1. PHP 8.3 or newer; prefer the latest security-patched release available on the plan.
2. The pdo_pgsql extension enabled for the same PHP version used by the website and CLI.
3. Outbound TCP connectivity from the hosting account to the Supabase Session pooler on port 5432.
4. TLS/SSL support in PHP's PostgreSQL driver.
5. A safe Laravel deployment layout where only Laravel's public directory is web-accessible.
6. Writable storage/ and bootstrap/cache/ directories.
7. SSH/Composer access, or a repeatable build-and-upload deployment process.
8. Cron access for scheduled tasks if the test requires scheduled jobs.

If pdo_pgsql or outbound PostgreSQL access is unavailable, stop and ask Hostinger support to confirm whether the plan can enable them. Do not work around the limitation by changing the application to MySQL.

## Laravel environment

Keep the provider-neutral Laravel connection name:

    DB_CONNECTION=pgsql
    DB_HOST=YOUR_EXACT_SESSION_POOLER_HOST
    DB_PORT=5432
    DB_DATABASE=postgres
    DB_USERNAME=YOUR_EXACT_SESSION_POOLER_USERNAME
    DB_PASSWORD=YOUR_DATABASE_PASSWORD
    DB_SSLMODE=require

Laravel's PostgreSQL connection configuration must pass the SSL mode through to PDO. Confirm the generated Laravel config/database.php includes the PostgreSQL sslmode option and reads DB_SSLMODE; if not, add that environment-backed option. Do not hardcode credentials or provider hostnames in source code.

Use the exact connection values shown in the Supabase dashboard. If the database password contains reserved URL characters, do not manually build a URL unless those characters are correctly percent-encoded; separate Laravel environment variables avoid that issue.

For stronger server identity verification, configure Supabase's downloaded root certificate and PostgreSQL verify-full mode when the Hostinger PHP/PDO environment supports it. require encrypts traffic but does not independently verify the server certificate.

## Database access and secrets

- Keep the Supabase database password only in Hostinger environment configuration or a non-public server-side .env file.
- Never commit .env, connection strings, service-role keys or database passwords.
- Never expose database credentials or Supabase secret keys to Vue, browser JavaScript, public pages or mobile clients.
- Do not connect browser clients directly to PostgreSQL.
- Use Laravel authentication, policies, validation and authorization for application access.
- Use a dedicated least-privilege database role for the Laravel runtime before staging; keep elevated schema/migration credentials separate from runtime credentials.
- Restrict database network access where feasible, but do not assume a shared-hosting outbound IP is static. Confirm the actual egress IP before applying allowlists.
- Use separate Supabase projects for development, staging and production. Never point local development or preview builds at production data.

Supabase Row Level Security can provide additional defense for Data API access, but it does not replace Laravel authorization. The application should not rely on Supabase's browser-facing Data API for core business operations.

## Operational limits and safe usage

- Supabase Free projects may pause after a period of inactivity and have limited resources. Treat this as a test convenience, not an uptime guarantee.
- Free-tier backups and recovery guarantees are not sufficient for financial production workloads.
- Use synthetic test data only.
- Keep database migrations in version control and run them deliberately against the intended environment.
- Do not run destructive migrations automatically on every web request or deploy.
- Export/backup test data before major schema changes if it is worth retaining.
- Shared hosting may not support persistent queue workers. Use database queues only for basic testing, and schedule bounded queue processing through cron if available. Core financial posting must not depend on a queue worker being continuously alive.
- Do not enable live payments, investment deposits, withdrawals, custody, discretionary trading or investor onboarding in this test environment.

## Connection smoke test

After deployment configuration is added, verify in this order:

1. Confirm the website PHP runtime reports pdo_pgsql as loaded.
2. Confirm the CLI PHP runtime (if used for Composer/artisan) reports the same extension.
3. Run a small Laravel database connectivity check from the server without printing credentials.
4. Run Laravel migrations against the intended development project.
5. Run automated tests for transaction rollback, decimal precision, foreign keys, unique constraints and concurrent/idempotent operations.
6. Confirm the app fails closed and logs a sanitized error if the database is unreachable.

Do not expose a public diagnostic route that prints environment variables, connection strings, PHP configuration or database details. Remove any temporary diagnostics immediately after use.

## Portability exit strategy

When moving away from Supabase, provision another PostgreSQL database, apply the same version-controlled migrations, transfer data using PostgreSQL-native backup/restore tooling, change only environment variables and validate the application. No core domain logic should import Supabase-specific SDKs or depend on Supabase-only database features.
