# WESTBROOK INC. Platform

Institutional financial analytics and investment management platform covering the public corporate website, investor portal, management portal and trader portal.

## Technology direction

- **Backend:** Laravel (supported stable release selected when the runtime is provisioned)
- **Database:** PostgreSQL
- **Frontend:** Vue 3 + TypeScript + Inertia.js
- **Styling:** Tailwind CSS
- **Cache and queues:** Redis; Laravel Horizon where applicable
- **Charts:** Apache ECharts
- **Testing:** Pest or PHPUnit

The system will begin as a modular monolith. The portals share one governed application and domain model, while access policies and layouts remain separated by user type.

## Architecture documentation

- [Platform architecture](docs/architecture/README.md)
- [Domain map and access boundaries](docs/architecture/domain-map.md)
- [PostgreSQL data conventions](docs/architecture/data-and-database.md)
- [Security and financial controls](docs/architecture/security-and-controls.md)
- [Delivery roadmap](docs/roadmap/step-1-foundation.md)

## Project status

The repository is in Step 1: architecture and repository foundation. Application code has not yet been scaffolded. Work is being prepared on the `foundation/step-1-architecture` branch; the `main` branch is intentionally unchanged until review and approval.

## Important financial and regulatory boundary

This repository is a software project, not evidence of regulatory authorization. Before enabling investment solicitation, accepting funds, custody, discretionary management or trading on behalf of clients, the business model and operating permissions must be reviewed by qualified legal, regulatory and accounting professionals in each relevant jurisdiction.

Never commit production credentials, private keys, real investor information, identity documents or payment secrets.
