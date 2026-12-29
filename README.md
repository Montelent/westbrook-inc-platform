# WESTBROOK INC. Platform

Institutional financial analytics and investment management platform covering the public corporate website, investor portal, management portal and trader portal.

## Technology direction — latest stable releases

Use the latest **stable, non-preview** releases available when the application is scaffolded. Keep dependency ranges compatible with the framework ecosystem and commit Composer/npm lockfiles so builds remain reproducible.

- **Backend:** Laravel 13, latest stable 13.x patch; PHP 8.6 latest security patch where the deployment host supports it (Laravel 13 supports PHP 8.3–8.6).
- **Database:** PostgreSQL, newest generally available major version offered by the selected managed provider; PostgreSQL 19 is the current upstream major release. Supabase's actual project version availability must be checked at project creation.
- **Initial test database provider:** Supabase PostgreSQL (external managed database).
- **Frontend:** Vue 3 latest stable release (not 3.6 prerelease), Inertia.js 3 latest stable compatible Laravel/Vue adapters, latest stable TypeScript release supported by the Vue SFC type-checker (currently TypeScript 5.9.x; TypeScript 7 is deferred until vue-tsc compatibility is confirmed).
- **Build tooling:** Vite 8 latest stable and Node.js 26 LTS for CI/builds; production Hostinger hosting does not need Node.js.
- **Styling:** Tailwind CSS 4 latest stable.
- **Queues/cache:** Laravel abstractions with database/file fallbacks; Redis when available.
- **Charts:** Latest stable Apache ECharts compatible with the selected frontend.
- **Testing:** Latest stable Pest compatible with Laravel 13, or PHPUnit if required by dependencies.

Do not blindly install beta, alpha, release-candidate, nightly or canary builds just because their version number is higher. Recheck current stable package releases when generating lockfiles. Use the latest security patch releases, not floating dependencies in production.

The system will begin as a modular monolith. The portals share one governed application and domain model, while access policies and layouts remain separated by user type. Supabase is a hosting choice for the initial test database, not a core application dependency; the application must remain compatible with standard PostgreSQL providers.

## Hosting strategy

Hostinger shared hosting is the initial application test environment. Since shared hosting does not provide PostgreSQL, Laravel will connect to Supabase PostgreSQL through the shared Session pooler using SSL (port 5432). The application must use Laravel's native PostgreSQL driver, not browser-side Supabase access for core business operations.

The application baseline will target the latest Laravel 13 patch and PHP 8.6 where possible. Hostinger must support at least PHP 8.3 plus pdo_pgsql and outbound connectivity to the Supabase pooler. If Hostinger does not offer the latest PHP runtime, we will use the newest PHP version it supports that satisfies Laravel 13, and run CI against the latest PHP version as an additional compatibility check. Do not downgrade Laravel or switch databases just to match an outdated hosting runtime.

See [Hostinger + Supabase test deployment](docs/deployment/hostinger-supabase.md).

Redis, persistent queue workers, WebSockets, Docker and Node.js on the production host will not be mandatory for core application workflows. Production financial operations will require stronger operational controls than shared hosting and a free database tier.

## Architecture documentation

- [Platform architecture](docs/architecture/README.md)
- [Hosting portability and deployment profiles](docs/architecture/hosting-portability.md)
- [Hostinger + Supabase test deployment](docs/deployment/hostinger-supabase.md)
- [Domain map and access boundaries](docs/architecture/domain-map.md)
- [PostgreSQL data conventions](docs/architecture/data-and-database.md)
- [Security and financial controls](docs/architecture/security-and-controls.md)
- [Delivery roadmap](docs/roadmap/step-1-foundation.md)

## Project status

- Step 1 architecture and repository foundation is merged into main.
- Laravel foundation, authentication/MFA, governance, secure staff invitations, ledger foundation and finance control centre are developed in stacked draft pull requests (#2, #3, #4, #5, #7 and #8).
- These implementation pull requests remain unmerged and undeployed. Review and explicit approval are required before merging.
- Step 7 CI passes PHP 8.3/8.6, Pint, Vue/TypeScript, Vite build and PostgreSQL 18 database-guard integration tests.
- Hostinger shared-hosting and Supabase runtime connectivity have not yet been validated.
- No real investor data, payments, investments, trading or live financial balances are enabled.

## Important financial and regulatory boundary

This repository is a software project, not evidence of regulatory authorization. Before enabling investment solicitation, accepting funds, custody, discretionary management or trading on behalf of clients, the business model and operating permissions must be reviewed by qualified legal, regulatory and accounting professionals in each relevant jurisdiction.

Never commit production credentials, private keys, real investor information, identity documents or payment secrets.
