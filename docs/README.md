# TransitX Documentation

## Start here

| If you want to… | Read |
|---|---|
| Know what changed in the remediation phase | **[REMEDIATION-2026-09-19.md](REMEDIATION-2026-09-19.md)** |
| Know what is ready for production | [AUDIT-2026-09-19.md](AUDIT-2026-09-19.md) |
| Work through the launch checklist | [production-readiness.md](production-readiness.md) |
| Learn what each user can do | [user/README.md](user/README.md) |
| See every use case and its status | [use-cases.md](use-cases.md) |
| Operate the platform day to day | [user/operations-runbook.md](user/operations-runbook.md) |

## User guides

- [Passenger](user/passenger.md) · [Driver](user/driver.md)
- [Tenant Staff](user/tenant-staff.md) · [Tenant Owner](user/tenant-owner.md)
- [Super Admin](user/super-admin.md) · [Operations Runbook](user/operations-runbook.md)

## Operations

| Document | Subject |
|---|---|
| [deployment/production.md](deployment/production.md) | Production stack, order of operations, migration safety |
| [operations/postgis.md](operations/postgis.md) | PostGIS image, enabling the extension, measured performance |
| [operations/reverb.md](operations/reverb.md) | Websocket service, reverse proxy, why it refuses to start |
| [operations/maps.md](operations/maps.md) | Provider choice, the `maps:verify` deploy gate, failure behaviour |
| [operations/horizon.md](operations/horizon.md) | Who may open the queue dashboard |

## Technical

| Document | Subject |
|---|---|
| [architecture.md](architecture.md) | System architecture |
| [postgis.md](postgis.md) | Spatial column, index, backfill, operations |
| [maps.md](maps.md) | Provider abstraction, OSM, fallback policy |
| [maps-and-reporting.md](maps-and-reporting.md) | Map/reporting decisions, open questions |
| [notifications.md](notifications.md) | Channels, triggers, retention |
| [performance.md](performance.md) · [PERFORMANCE_REPORT.md](PERFORMANCE_REPORT.md) | Performance work and measurements |
| [SECURITY_AUDIT.md](SECURITY_AUDIT.md) | Earlier security audit |
| [TESTING_REPORT.md](TESTING_REPORT.md) | Earlier testing report |
| [DEPLOYMENT.md](DEPLOYMENT.md) | Deployment procedure |
| [BACKUP_AND_RESTORE.md](BACKUP_AND_RESTORE.md) | Backup and restore |
| [Dashboard-Access-Guide.md](Dashboard-Access-Guide.md) | Every login door, with seeded credentials |
| [translations.md](translations.md) | Localisation |
| [ui-ux.md](ui-ux.md) | UI conventions |
| [OPEN_QUESTIONS.md](OPEN_QUESTIONS.md) | Outstanding questions |
| [Engineering/](Engineering/) | ENG-000…024 engineering standards |

> Reports dated before 2026-09-19 describe the state at the time they were
> written. Where they disagree with [AUDIT-2026-09-19.md](AUDIT-2026-09-19.md),
> the audit is newer and was verified against a running instance.

## The five facts most worth knowing

1. **Tests run on SQLite by default**; production is PostgreSQL + PostGIS. The
   full suite passes on both — **830/830 on PostgreSQL with zero skips** — and
   CI now runs a PostGIS job where a spatial skip is a build failure.
2. **Panel access comes from an Employee record**, not from a role. Roles
   decide what you see once inside.
3. **Live location requires authentication and a booking.** A trip id is not a
   credential. Positions are cached with a 60-second TTL and never persisted —
   there is no location history.
4. **Reporting follows the viewer's timezone**, defaulting to `Africa/Cairo`.
   Stored timestamps remain UTC.
5. **The production compose now ships PostGIS and Reverb.** What remains is
   provider configuration — maps, payments, SMS — and a restore drill.
