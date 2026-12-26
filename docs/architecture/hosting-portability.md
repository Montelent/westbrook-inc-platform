# Hosting Portability and Deployment Profiles

## Objective
Hostinger is the initial test environment, not a permanent provider decision. The application must remain portable across compatible shared hosting, VPS/dedicated servers and managed cloud platforms.

Portability does not mean every shared-hosting plan can run every Laravel capability. The core application will use standard PHP, PostgreSQL and Laravel interfaces. Infrastructure-dependent features will be optional, with documented fallbacks.

## Portability rules
- Use a Laravel-supported PHP version and extensions; verify the Hostinger plan before pinning the framework version.
- Use PostgreSQL as the primary database. Do not silently substitute another production database.
- Use Laravel's standard cache, queue, filesystem, mail, session and logging interfaces; isolate provider-specific SDKs behind adapters.
- Keep credentials in environment configuration, never in source control.
- Support Apache with correct rewrite rules and Nginx/PHP-FPM on VPS/cloud.
- The web document root must point to Laravel's public directory. Never expose .env, storage, vendor, source files or private uploads.
- Build frontend assets in CI or a build environment and deploy compiled assets. Production hosting should not need Node.js at runtime.
- Use database queue as a fallback; Redis queues and persistent workers are optional enhancements.
- Use cron-triggered Laravel Scheduler where available. Do not assume a shared host runs persistent processes.
- Realtime/WebSockets must be optional; core workflows must work without them.
- Do not require Docker in production. It may be used for reproducible development.
- Use provider-neutral SMTP and Laravel filesystem abstractions.

## Hosting profiles
### A. Shared hosting — initial Hostinger test target
- Apache and the provider's supported PHP runtime.
- PostgreSQL must be available on the plan or through a secured external PostgreSQL service.
- Database-backed queues and file/database cache for basic testing.
- Cron-triggered scheduler if the plan provides cron.
- Prebuilt frontend assets; no Node.js runtime requirement.
- No mandatory Horizon, Redis, Reverb, Docker or persistent workers.
- Local private storage only for non-sensitive test documents; verify isolation and backups.

**Hostinger-specific constraint:** Hostinger currently documents Laravel as supported on Web and Cloud hosting, but PostgreSQL and Redis are supported only on VPS Hosting. Its Web and Cloud plans use MariaDB/MySQL rather than PostgreSQL. Therefore, a Hostinger shared/Web/Cloud test deployment can run the Laravel web application only if it connects securely to a separately hosted PostgreSQL instance; alternatively, use a Hostinger VPS for both Laravel and PostgreSQL. Do not switch this project's production database to MySQL just to fit a shared plan.

Shared hosting is suitable for development, demos and low-volume validation only if the plan meets the minimum requirements. If PostgreSQL or the required PHP runtime is unavailable, use a compatible Hostinger VPS or an external managed PostgreSQL service rather than changing the application's data model.

### B. VPS or dedicated server
- Nginx or Apache with PHP-FPM.
- PostgreSQL and optional Redis.
- Persistent queue workers; Horizon for Redis queues when appropriate.
- Optional Reverb for authorized realtime features.
- Private S3-compatible storage recommended for investor documents.
- Automated backups, monitoring, firewall and least-privilege service accounts.

### C. Managed cloud
- Deploy the same Laravel application artifact to a PHP runtime or container service.
- Use managed PostgreSQL, optional managed Redis and private object storage.
- Run queue workers and scheduled tasks using the platform's supported facilities.
- Keep secrets in platform secret storage and isolate vendor-specific services behind adapters.

## Capability matrix
| Capability | Shared hosting fallback | VPS/cloud option |
|---|---|---|
| Web | Apache + PHP | Nginx/Apache + PHP-FPM or container |
| Database | PostgreSQL service reachable by PHP | Managed or self-hosted PostgreSQL |
| Queue | Database queue, cron worker if practical | Redis queue + persistent workers |
| Cache | File/database cache | Redis |
| Scheduler | Provider cron | System cron/platform scheduler |
| Realtime | Polling/refresh | Optional Reverb/WebSockets |
| Files | Protected private local disk for test only | Private object storage recommended |
| Frontend build | Build before deployment | CI or image pipeline |
| Monitoring | Application/provider logs | Centralized logs, metrics and alerts |

## Hostinger validation checklist
Before choosing the exact test plan, verify:
1. PHP version meets the selected Laravel release's requirements.
2. Required PHP extensions are available.
3. SSH and Composer deployment are available, or a tested artifact deployment process exists.
4. PostgreSQL is available locally or reachable through a secured external service.
5. Cron is available for scheduled tasks.
6. The domain document root can safely target Laravel's public directory, or a hosting-specific layout can protect all non-public files.
7. Upload limits, execution time, memory, storage, outbound connections and SSL meet test requirements.

Never place the entire Laravel project inside a publicly served directory with only an assumed rewrite rule. Laravel's public directory must be the only web entry point.

## Production recommendation
A VPS or managed PHP application platform with managed PostgreSQL, private object storage, backups and queue workers is the likely minimum sensible production profile for this financial platform. Shared hosting can validate the interface and basic workflows, but should not be assumed suitable for live investor funds, high availability or reliable background processing.