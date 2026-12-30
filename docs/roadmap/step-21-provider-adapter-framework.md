# Step 21 — Provider adapter framework

## Purpose

Introduce a provider-neutral contract for future market-data integrations without connecting to a live vendor or allowing provider responses to bypass the existing observation and review controls.

## Included

- A typed provider adapter contract that returns normalized quote DTOs for a registered instrument.
- A validated quote DTO using decimal strings, provider references, observation timestamps and SHA-256 payload provenance.
- A registry that resolves only server-configured, explicitly enabled adapters and verifies their contract and provider code.
- Empty-by-default provider configuration; no vendor is enabled or contacted.
- Unit tests proving the secure default, disabled-provider rejection and adapter-contract enforcement.

## Security and operating boundaries

- Provider adapters must use verified TLS, bounded timeouts and response sizes, provider-specific rate limits and safe error handling.
- Provider credentials must be stored in environment-backed secrets or an approved secret manager, never in source control or browser-visible configuration.
- Vendor entitlement, redistribution rights, asset coverage, market-session semantics and usage limits must be reviewed before enabling a provider.
- Provider responses must be mapped to the normalized DTO and then recorded through the existing immutable observation service. They must not write directly to database tables.
- Provider ingestion does not automatically accept observations. Step 20's independent review remains mandatory.
- No network polling, scheduling, API credentials, provider billing, valuation, FX conversion, order routing or trade execution is enabled in this step.

## Completion gate

- PHP 8.3/8.6, Pint, TypeScript, production build and full feature/unit tests pass.
- PostgreSQL 18 immutable-observation and review guards pass.
- Provider configuration remains disabled by default.
- No provider credentials or external data requests are required for the test suite.
- Shared-hosting compatibility remains intact; no queue worker, Redis, Supervisor or Node.js runtime is required on the production host.
