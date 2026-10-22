# TOR2Build handover checklist

Release scope: Laravel 13 control plane with Vue/Inertia UI, PostgreSQL 17, Redis 8, private
storage, Python document worker, OpenAI adapters, Node/local-Docker build-worker, versioned
documents/source export/import, and conservative regeneration. Local generated-app verification,
the expiring preview, clean product download, and merged-tree regeneration pass for the recorded
release candidate. Staging, production, DNS/TLS, external alerts, object-storage restore, complete
Khmer/domain review and signed human acceptance were explicitly waived by the owner and remain
recorded as `NOT RUN`, not as human approval.

Use `docs/completion-audit.md` as the top-level requirement map and this checklist for the
remaining owner handoffs.

| Handover item                          | Owner                   | Evidence                                          | State                                                                 |
| -------------------------------------- | ----------------------- | ------------------------------------------------- | --------------------------------------------------------------------- |
| Architecture and trust boundaries      | `[Tech lead]`           | `docs/architecture.md`, ADRs                      | Prepared                                                              |
| Repository/setup/migrations            | `[Developer]`           | `README.md`, `composer.lock`, `package-lock.json` | Prepared                                                              |
| Queue/scheduler/recovery               | `[Operator]`            | `docs/operations.md`, generation runbook          | Prepared                                                              |
| Local Docker sandbox image             | `[Platform owner]`      | build-worker README, local smoke and P10 evidence | Verified for trusted local development                                |
| RC2 control-plane image bundle         | `[Release manager]`     | release manifest and three HTTP liveness probes   | API/document/build images built and digest-bound locally; unpublished |
| Supported stack/prompt/spec versions   | `[Maintainer]`          | version matrix, preset manifest, P10 evidence     | `business-web-laravel-vue-pg@0.1.2` verified                          |
| Release, restore, rollback             | `[Release manager]`     | deployment runbook, manifest, and scripts         | PostgreSQL drill passed; object drill blocked                         |
| Security/secret-store identities       | `[Security owner]`      | release Compose contract                          | Target not selected                                                   |
| Monitoring and alert receiver          | `[On-call owner]`       | operations metrics contract                       | Destination not authorized                                            |
| Retention/legal hold/deletion approval | `[Data owner]`          | operations guide and API                          | Policy decision pending                                               |
| User training                          | `[Product owner]`       | user guide                                        | Prepared                                                              |
| UAT review and signature               | `[Business reviewer]`   | UAT checklist; recorded local technical evidence  | Owner-waived / NOT RUN on 2026-10-20                                  |
| Production and DNS approval            | `[Authorized approver]` | immutable RC + staging evidence                   | Not authorized                                                        |

Fresh-operator smoke procedure: install locked PHP/Node/Python dependencies; copy placeholder
environment values; start contained PostgreSQL/Redis/workers; migrate an isolated database;
run PHP SQLite/PostgreSQL, frontend, document-worker, and build-worker suites; verify live/ready,
CSRF/login/API/logout; exercise upload through partial export; run `generation:recover`; dry-run
retention; build the release images; run an isolated restore drill; then execute the unsigned
UAT checklist. Record exact commands, digests, dates, failures, and NOT RUN gates.

Troubleshooting order: request ID → operation/run/task/attempt IDs → current membership and
lease → reservation/usage state → queue age → worker auth/health → private storage existence
and expiry → provider response code. Never bypass scope checks, mutate immutable snapshots,
replay a stale lease, or relabel partial output as verified.
