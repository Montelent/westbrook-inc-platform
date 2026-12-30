# Step 21 — Provider adapter contract and import orchestration

## Purpose

Define a provider-neutral integration boundary so market-data vendors can be added without coupling provider-specific payloads to the institutional market-data ledger.

## Included

- A typed adapter contract exposing a stable provider code and a normalized quote fetch operation.
- An immutable quote data object with provenance reference, quote currency, price fields, observation time and SHA-256 payload digest.
- A registry that rejects invalid or duplicate provider identifiers and resolves adapters explicitly.
- An import orchestration service that requires an active instrument and configured provider symbol, checks currency consistency, and persists through the existing observation service.
- Provider adapters cannot directly set internal review status or mutate stored observations.

## Safety and operational boundaries

- No live vendor adapter, credentials, HTTP endpoint, scheduled polling, or external data connection is enabled in this step.
- Adapter implementations must be explicitly registered by application configuration in a later provider-specific step.
- Imports remain subject to the existing permissions, immutable observation storage, duplicate-reference protection and independent review workflow.
- A provider response is not an approved valuation or investment recommendation.
- Shared-hosting compatibility is preserved: no queue worker, Redis, daemon, or continuously running process is required.

## Completion gate

PHP 8.3 and 8.6, Pint, frontend checks, feature tests, and PostgreSQL 18 constraints must pass. Provider-specific connectivity requires a separate reviewed implementation and explicit configuration.
