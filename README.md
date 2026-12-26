# WESTBROOK INC. Platform

Institutional financial analytics and investment management platform covering the public corporate website, investor portal, management portal and trader portal.

## Technology direction

- **Backend:** Laravel 13 (PHP 8.3+) subject to Hostinger runtime verification
- **Database:** PostgreSQL via Laravel's native PostgreSQL driver
- **Initial test database provider:** Supabase PostgreSQL (external managed database)
- **Frontend:** Vue 3 + TypeScript + Inertia.js
- **Styling:** Tailwind CSS
- **Queues/cache:** Laravel abstractions with database/file fallbacks; Redis when available
- **Charts:** Apache ECharts
- **Testing:** Pest or PHPUnit

The system will begin as a modular monolith. The portals share one governed application and domain model, while access policies and layouts remain separated by user type. Supabase is a hosting choice for the initial test database, not a core application dependency; the application must remain compatible with standard PostgreSQL providers.

## Hosting strategy

Hostinger shared hosting is the initial application test environment. Since shared hosting does not provide PostgreSQL, Laravel will connect to Supabase PostgreSQL through the shared Session pooler using SSL (port 5432). The application must use Laravel's native PostgreSQL driver, not browser-side Supabase access for core business operations.

Before deployment, verify PHP 8.3+, pdo_pgsql, outbound connectivity to the pooler, SSH/Composer or an artifact deployment path, cron and a safe Laravel public document root. See [Hostinger + Supabase test deployment](docs/deployment/hostinger-supabase.md).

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

The repository is in Step 1: architecture and repository foundation. Application code has not yet been scaffolded. Work is being prepared on the foundation/step-1-architecture branch; the main branch is intentionally unchanged until review and approval.

## Important financial and regulatory boundary

This repository is a software project, not evidence of regulatory authorization. Before enabling investment solicitation, accepting funds, custody, discretionary management or trading on behalf of clients, the business model and operating permissions must be reviewed by qualified legal, regulatory and accounting professionals in each relevant jurisdiction.

Never commit production credentials, private keys, real investor information, identity documents or payment secrets.
