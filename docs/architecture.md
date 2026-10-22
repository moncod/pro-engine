# TOR2Build architecture

## System boundaries

```text
Browser (builder origin)
  │ same-origin cookie + CSRF
  ▼
Vue 3 SPA ── /api,/sanctum,/login ──► Laravel control API ──► PostgreSQL
                                            │                    Redis queue/cache
                                            │ authenticated JSON jobs
                         ┌──────────────────┴─────────────────┐
                         ▼                                    ▼
              Python document worker              trusted build-worker adapter
                                                          │ scoped lease
                                                          ▼
                                               isolated provider sandbox
                                               (generated app + its PostgreSQL)

Private object storage: originals, source versions, documents, archives, evidence
Preview origin: a different registrable domain; never receives builder cookies
```

The checked-in Laravel/Vue starter remains the control-plane implementation while it
is incrementally separated at service boundaries. `app/` is the current physical API
root and `resources/js/` the current physical web root. Moving files solely to obtain
`apps/api` and `apps/web` names would risk the working starter; the logical boundary
is enforced now and a physical workspace split is deferred until P02 can preserve
build history and tests. Workers and shared packages use the specified top-level
directories from their first implementation.

## Browser and authentication contract

- Builder SPA and Laravel are deployed behind one origin. Production cookies are
  Secure, HttpOnly, SameSite=Lax, host-only, and never stored in browser localStorage.
- Browser mutation flow initializes CSRF using `/sanctum/csrf-cookie`; `/api`,
  `/sanctum`, and authentication endpoints share the reverse proxy and trusted origin.
- Route-model binding and policies derive workspace authority from authenticated
  membership, never a caller-provided `workspace_id` alone.
- API errors use `{error:{code,message,details?,request_id}}`; validation details are
  field-scoped and no internal exception is returned.

## Worker contract

Laravel owns durable operation and outbox records. Workers receive authenticated JSON:

```json
{
    "contract_version": "1",
    "job_id": "uuid",
    "run_id": "uuid",
    "workspace_id": "uuid",
    "project_id": "uuid",
    "operation": "extract-source",
    "idempotency_key": "opaque",
    "lease_token": "opaque",
    "lease_expires_at": "RFC3339",
    "deadline_at": "RFC3339",
    "input": {},
    "limits": {}
}
```

A worker heartbeat or completion must match run, job, scope, lease token, and current
attempt. Completion is accepted once under the idempotency key. Stale/expired callbacks
are retained as restricted evidence but cannot publish artifacts. Cancellation marks
the operation first; workers poll it and publication rechecks it. Database commit
creates an outbox event; a recovery dispatcher makes lost dispatch recoverable.

## AI contract

The first provider is OpenAI Responses API, behind an application adapter. The exact
model is server configuration, never supplied by a TOR or browser. Structured output
must satisfy the committed ProjectSpec schema and all cited source IDs/text must be
verified locally. Credentials remain server-side. Missing credentials yield a
`blocked_credentials` live state; deterministic mock runs are explicitly labelled.
Each run has token/cost/time reservations and a hard ceiling.

## Sandbox and preview contract

The build worker selects a sandbox provider. Free local development uses a short-lived
Docker container with no network by default, dropped capabilities, CPU/memory/PID limits,
ephemeral files, a dedicated PostgreSQL 17 database, an expiring lease, and no
control-plane/provider secrets in the guest. Dependency installation temporarily attaches
a bridge network; Docker alone does not provide E2B's hostname-level egress allowlist, so
the local provider is not a production security boundary. The optional pinned E2B adapter
remains available for microVM isolation. The trusted helper enforces archive,
canonical-path, symlink, command, output, and deadline limits for both providers.

A preview comprises generated frontend, backend, and per-run PostgreSQL with synthetic
credentials and an expiry. It uses a different registrable domain from the builder,
strict CSP, no builder session material, and authorized control-plane proxy metadata.

## Core state machines

- Source: `uploaded → queued → processing → correction_required|ready|failed|cancelled`.
- Spec: `draft → review_ready → approved`; editing an approved basis creates a new
  draft revision and makes affected downstream artifacts stale.
- Operation: `queued → leased → running → succeeded|failed|cancelled|expired`.
- Artifact: `pending → available|failed|stale|deleted` and always binds an exact spec.
- Preview: `provisioning → ready → expired|failed|destroyed`.

Terminal states are immutable except for append-only reconciliation metadata. Jobs do
not publish from obsolete source/spec revisions.

## Conceptual data model

`users ↔ workspace_memberships ↔ workspaces → projects`. Projects own source documents,
immutable source versions, ordered source segments/anchors, requirement identities and
revisions, decisions, conflicts, clarification questions, spec snapshots, operations,
usage/cost records, artifacts, verification evidence, previews, exports, import trees,
and regeneration conflicts. Every project-owned row carries workspace/project scope;
cross-scope references are rejected by database constraints where practical and again
by domain policy.

## Invalidation and cleanup

A corrected source, requirement/decision change, preset/version selection, generation
scope, or exclusion change starts a new draft. Dependency links identify artifacts to
mark stale; historical snapshots/artifacts remain immutable. Cleanup expires previews,
temporary files, leases, and configured retained artifacts idempotently, while legal or
audit holds override deletion. Backups include database and private object manifests;
restore drills must validate hashes and authorization boundaries.
