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

- The architecture, Laravel foundation, authentication/MFA, governance, secure staff invitations, double-entry ledger, finance controls, treasury statement ingestion/reconciliation, company revenue and expense controls, financial analytics, risk management, trader portal/activity reporting, compliance case management, in-app notifications, FX reference-rate governance and investor profile onboarding are implemented in the consolidated Phase 2 integration.
- The Phase 2 implementation was consolidated into `main` through [PR #28](https://github.com/Montelent/westbrook-inc-platform/pull/28) on 29 December 2026 after PHP 8.3/8.6, Pint, TypeScript, production build and PostgreSQL 18 checks passed.
- Phase 2 foundations do not enable real-money operations. Investor funding, deposits/withdrawals, subscriptions/redemptions, trade execution, FX conversion, automated valuation, fee/tax calculations and settlement remain excluded.
- Phase 3 is in progress. Steps 19–54 have implementation branches covering provider-neutral market data and quality governance, portfolio modelling and valuation, benchmarks and risk analytics, investor disclosures, trader mandates and order governance, cash and pre-trade controls, execution and settlement reconciliation, compliance clearance, hypothetical projections, financial intelligence, market calendar governance institutional investor organisation accounts (Step 54), semiannual institutional membership access recertification (Step 55), institutional organisation evidence metadata/review governance (Step 56), ownership/control declarations and change management (Steps 57–58), obligation tracking (Step 59), compliance monitoring/exception oversight (Step 60), and organisation-scoped compliance reporting/audit exports (Step 61), and evidence retention schedules, legal holds and disposal authorisation governance (Step 62), secure private evidence document storage (Step 63), and automated malware scanner integration with independent release and retention lifecycle gates (Step 64), and controlled private evidence disposal with legal-hold/retention checks and immutable deletion records (Step 65). The work remains stacked in draft pull requests and requires integration/merge; no claim of production verification is made.
- Hostinger shared-hosting and Supabase PostgreSQL runtime connectivity, private object storage, backups, mail delivery, malware scanning and production operational controls have not yet been validated.
- No deployment has been performed. Do not use real investor data or live financial balances until legal/regulatory/accounting, security and operational reviews are complete.

### Phase 2 implementation roadmap

- [Step 10 — Company revenue and expense controls](docs/roadmap/step-10-company-revenue-expense-controls.md)
- [Step 11 — Company financial analytics](docs/roadmap/step-11-company-financial-analytics.md)
- [Step 12 — Risk management controls](docs/roadmap/step-12-risk-management-controls.md)
- [Step 13 — Trader portal foundation](docs/roadmap/step-13-trader-portal-foundation.md)
- [Step 14 — Trader activity reporting](docs/roadmap/step-14-trader-activity-reporting.md)
- [Step 15 — Compliance case management](docs/roadmap/step-15-compliance-case-management.md)
- [Step 16 — In-app notifications](docs/roadmap/step-16-in-app-notifications.md)
- [Step 17 — FX reference-rate governance](docs/roadmap/step-17-fx-rate-governance.md)
- [Step 18 — Investor account foundation](docs/roadmap/step-18-investor-account-foundation.md)
- [Phase 2 completion and production-readiness gate](docs/roadmap/phase-2-completion-and-production-readiness.md)

### Phase 3 — Institutional expansion

- [Step 19 — Market-data foundation](docs/roadmap/step-19-market-data-foundation.md)
- [Step 20 — Market-data quality and freshness governance](docs/roadmap/step-20-market-data-quality-governance.md)
- [Step 21 — Provider adapter contract and import orchestration](docs/roadmap/step-21-provider-adapter-contract.md)
- [Step 22 — Market-data freshness controls](docs/roadmap/step-22-market-data-freshness-controls.md)
- [Step 23 — Institutional portfolio modelling foundation](docs/roadmap/step-23-portfolio-modelling-foundation.md)
- [Step 24 — Portfolio position review governance](docs/roadmap/step-24-portfolio-position-governance.md)
- [Step 25 — Portfolio activation governance](docs/roadmap/step-25-portfolio-activation-governance.md)
- [Step 26 — Indicative portfolio valuation runs](docs/roadmap/step-26-indicative-portfolio-valuation.md)
- [Step 27 — Verified FX conversion for portfolio valuation](docs/roadmap/step-27-portfolio-fx-valuation.md)
- [Step 28 — Indicative valuation review governance](docs/roadmap/step-28-valuation-review-governance.md)
- [Step 29 — Historical valuation cut-off controls](docs/roadmap/step-29-historical-valuation-controls.md)
- [Step 30 — Accepted valuation history and value movement](docs/roadmap/step-30-valuation-history-analytics.md)
- [Step 31 — Benchmark reference foundation](docs/roadmap/step-31-benchmark-reference-foundation.md)
- [Step 32 — Portfolio concentration analytics](docs/roadmap/step-32-portfolio-exposure-analytics.md)
- [Step 33 — Portfolio concentration limit assessments](docs/roadmap/step-33-portfolio-risk-limit-assessments.md)
- [Step 34 — Portfolio risk escalation](docs/roadmap/step-34-portfolio-risk-escalation.md)
- [Step 35 — Investor portfolio disclosure controls](docs/roadmap/step-35-investor-portfolio-disclosure.md)
- [Step 36 — Accepted valuation audit export](docs/roadmap/step-36-valuation-audit-export.md)
- [Step 37 — Portfolio-bound trader mandate assignments](docs/roadmap/step-37-trader-portfolio-binding.md)
- [Step 38 — Trade order instruction governance](docs/roadmap/step-38-trade-order-instructions.md)
- [Step 39 — Order review checklist](docs/roadmap/step-39-order-review-checklist.md)
- [Step 40 — Portfolio cash account foundation](docs/roadmap/step-40-portfolio-cash-foundation.md)
- [Step 41 — Pre-trade cash and holdings verification](docs/roadmap/step-41-pre-trade-cash-holdings-controls.md)
- [Step 42 — Pre-trade risk-limit and concentration checks](docs/roadmap/step-42-pre-trade-risk-limit-controls.md)
- [Step 43 — Manual execution fill register](docs/roadmap/step-43-manual-execution-fill-register.md)
- [Step 44 — Settlement reconciliation register](docs/roadmap/step-44-settlement-reconciliation-register.md)
- [Step 45 — Official statement trade matching](docs/roadmap/step-45-official-statement-trade-matching.md)
- [Step 46 — Post-settlement portfolio reconciliation](docs/roadmap/step-46-post-settlement-portfolio-reconciliation.md)
- [Step 47 — Trading operations exceptions](docs/roadmap/step-47-trading-operations-exceptions.md)
- [Step 48 — Trading audit exports](docs/roadmap/step-48-trading-audit-exports.md)
- [Step 49 — Trading operations dashboard](docs/roadmap/step-49-trading-operations-dashboard.md)
- [Step 50 — Trade compliance clearance](docs/roadmap/step-50-trade-compliance-clearance.md)
- [Step 51 — Hypothetical investment projection](docs/roadmap/step-51-hypothetical-investment-projection.md)
- [Step 52 — Financial intelligence foundation](docs/roadmap/step-52-financial-intelligence-foundation.md)
- [Step 53 — Market calendar foundation](docs/roadmap/step-53-market-calendar-foundation.md)
- [Step 54 — Institutional investor organisation accounts](docs/roadmap/step-54-institutional-investor-organisations.md)
- [Step 55 — Organisation access recertification](docs/roadmap/step-55-organisation-access-recertification.md)
- [Step 56 — Institutional organisation evidence register](docs/roadmap/step-56-organisation-evidence-register.md)
- [Step 57 — Institutional ownership and control register](docs/roadmap/step-57-ownership-control-register.md)
- [Step 58 — Institutional ownership change management](docs/roadmap/step-58-ownership-change-management.md)
- [Step 59 — Institutional governance and compliance obligations register](docs/roadmap/step-59-institutional-obligations-register.md)
- [Step 60 — Institutional compliance monitoring and escalation](docs/roadmap/step-60-compliance-monitoring-escalation.md)
- [Step 61 — Institutional compliance reporting and audit evidence exports](docs/roadmap/step-61-compliance-reporting-audit-exports.md)
- [Step 62 — Institutional evidence retention and records governance](docs/roadmap/step-62-evidence-retention-records-governance.md)
- [Step 63 — Institutional document storage and secure evidence access](docs/roadmap/step-63-secure-evidence-document-storage.md)
- [Step 64 — Automated evidence security and lifecycle integration](docs/roadmap/step-64-document-security-lifecycle-integration.md)

## Important financial and regulatory boundary

This repository is a software project, not evidence of regulatory authorization. Before enabling investment solicitation, accepting funds, custody, discretionary management or trading on behalf of clients, the business model and operating permissions must be reviewed by qualified legal, regulatory and accounting professionals in each relevant jurisdiction.

Never commit production credentials, private keys, real investor information, identity documents or payment secrets.

- [Step 65 — Secure evidence archival and disposal execution](docs/roadmap/step-65-secure-evidence-archival-disposal.md)
- [Step 66 — Retention monitoring and audit readiness](docs/roadmap/step-66-retention-monitoring-audit-readiness.md)


### Institutional privacy and information access governance

Step 67 adds an organisation-scoped privacy request register for access/copy, correction, restriction and disclosure review requests, with independent decisions, immutable event history and governance audit records. It is an intake and internal decision workflow only; it does not fulfil requests or automatically enforce privacy rights. See `docs/roadmap/step-67-data-privacy-access-governance.md`.


### Data classification, processing and consent governance

Step 68 adds organisation-scoped processing activity records, internal data classification labels, consent evidence metadata and withdrawal history with independent review for processing activities. These records are declarations and governance metadata, not legal determinations or automatic enforcement. See `docs/roadmap/step-68-data-classification-consent-processing-governance.md`.


### Privacy rights fulfilment and disclosure governance

Step 69 adds identity-evidence review metadata, request fulfilment cases, data-discovery tasks, redaction evidence references, independent disclosure approval, appeal history and immutable workflow events. It records secure artifact references only; it does not validate identity documents, execute disclosure delivery, calculate statutory deadlines or certify legal compliance. See `docs/roadmap/step-69-privacy-rights-fulfilment.md`.


### Privacy response delivery and closure

Step 70 adds a separate response dispatch and independent delivery-confirmation register after disclosure approval. It preserves delivery attempt history, supports governed retries after failure and closes a fulfilment case only after confirmation. The workflow stores evidence references rather than personal-data payloads and does not perform external delivery. See `docs/roadmap/step-70-privacy-response-delivery-closure.md`.
