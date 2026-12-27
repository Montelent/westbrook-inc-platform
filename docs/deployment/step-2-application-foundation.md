# Step 2 — Laravel application foundation

This branch introduces the first executable application layer. It does not implement investor onboarding, account funding, trading, investment orders, payment processing, or live ledger posting.

## Runtime baseline

- Laravel 13 and PHP 8.3+.
- PostgreSQL through Laravel's native PDO driver.
- Supabase shared Session pooler for the initial Hostinger test environment.
- Vue 3 + TypeScript + Inertia.
- Tailwind CSS 4 and Vite for build-time assets.
- Node.js is used by CI/build workflows only; it is not required by the PHP application at runtime.

## Environment

Copy .env.example to .env, generate a unique APP_KEY, then supply the database host, database name, username and password from the Supabase dashboard. Never commit .env or paste database credentials into pull requests or chat.

For Supabase Session pooler, use the exact host and username shown by the dashboard, port 5432, and DB_SSLMODE=require. Verify the provider's certificate-validation guidance before production. The require mode encrypts the connection but does not itself guarantee hostname identity verification.

## Initial setup

1. Install PHP 8.3+, Composer 2, Node.js 26 LTS and npm.
2. Enable pdo_pgsql; pdo_sqlite is needed for the current in-memory feature tests.
3. Generate and commit reviewed composer.lock and package-lock.json before a reproducible release.
4. Copy .env.example to .env and run php artisan key:generate.
5. Configure the Supabase credentials privately and run php artisan migrate.
6. Build assets with npm run build.
7. Run php artisan test and npm run typecheck.

## Hostinger deployment gates

Confirm the actual shared-hosting plan provides PHP 8.3+, pdo_pgsql, outbound TLS connections to the Supabase pooler on port 5432, Composer/SSH or a CI-built deployment artifact, writable storage and bootstrap/cache, and a document root pointed at Laravel's public directory.

Do not expose the project root as the web root. Do not put .env, vendor, source maps, or build tooling under a public document root. If Hostinger cannot supply the required PHP extension or outbound network access, stop and ask Hostinger support; do not silently switch the authoritative database to MySQL.

## Current limitations

- Authentication UI and full Fortify flows are not enabled in this foundation commit.
- Role and permission persistence is scaffolded, but policies and administrative role assignment are a later controlled step.
- Lockfiles must be generated using the exact dependency resolution environment, reviewed, and committed before a reproducible release. CI currently resolves dependencies for validation because no lockfiles have yet been committed.
- No production secrets, real customer records, identity documents or real-money features belong in the test environment.