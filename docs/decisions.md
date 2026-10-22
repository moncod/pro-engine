# Architecture decision log

## ADR-001 — Preserve starter while enforcing logical service boundaries

**Status:** accepted, 2026-10-19.

The repository already contains a working Laravel 13/Vue starter at the root. Preserve
it as the control-plane application instead of destructively recreating it. Treat
`app/` as the API root and `resources/js/` as the web root during P02; introduce
`services/`, `packages/`, `infra/`, and `scripts/` directly. Revisit a physical
`apps/api`/`apps/web` move only with passing before/after tests.

## ADR-002 — Same-origin session authentication

**Status:** accepted.

Use Sanctum stateful cookie authentication and CSRF under one builder origin. Do not
put access tokens in localStorage. Generated previews use a different registrable
domain and distinct credentials.

## ADR-003 — Durable Laravel orchestration, JSON workers

**Status:** accepted.

Laravel stores operations, attempts, leases, cancellation, budgets, and an outbox.
Python and Node workers accept authenticated, versioned HTTP/JSON contracts; they do
not consume PHP-serialized Redis queue messages.

## ADR-004 — Provider posture

**Status:** accepted with live proof blocked.

Use OpenAI Responses API as the first AI adapter and E2B as the initial sandbox
candidate. Provider/model identifiers are configuration. Neither integration is called
verified until credentials allow a real bounded run. Tests use conspicuously labelled
deterministic fakes.

## ADR-005 — Budgets and reconciliation

**Status:** accepted.

Before dispatch, atomically reserve the maximum allowed units against workspace and
operation limits. Record provider-native units (input/output tokens, sandbox seconds,
storage bytes) without converting unknown prices into invented costs. On completion,
reconcile reservation against reported usage; ambiguous timeout remains `unknown` and
is never retried past the configured ambiguity limit automatically.

## ADR-006 — Versioned capability manifests

**Status:** accepted.

Every preset version declares capabilities as `supported`, `spec-only`, or
`unsupported`, its required schema range, dependency locks, and verification evidence.
Only P10 evidence can promote executable support.

## ADR-007 — Explicit combinable workspace roles

**Status:** accepted, 2026-10-19.

Owner, Editor, Reviewer, and Viewer map to discrete builder capabilities; Owner is not
an implicit super-role. The initial creator receives Owner+Editor+Reviewer explicitly.
This makes least privilege visible and permits different combinations in each
workspace. Server-side `WorkspaceAuthorizer` is authoritative, and the last Owner is
protected inside a locked transaction.

## ADR-008 — Bounded synchronous document-worker leases

**Status:** accepted, 2026-10-19.

Laravel remains the durable queue owner and calls the Python document worker through an
authenticated, versioned HTTP/JSON request. Each request carries a run-scoped random
lease token, deadline, immutable source-version identity, tenant IDs, idempotency key,
and resource limits. The current digital PDF/DOCX MVP is bounded to a 45-second request;
therefore it does not pretend to support long-running work or heartbeats. If later OCR
or rendering can exceed that bound, replace this call with an explicit leased job plus
authenticated heartbeat/result endpoints before enabling it. A cancelled operation is
checked again under lock before segments can be published.

## ADR-009 — Tool-free structured AI extraction

**Status:** accepted, 2026-10-19; live provider proof blocked by credentials.

The real adapter uses the OpenAI Responses API with `text.format` JSON Schema and
`strict: true`, without any tools. The configured default is `gpt-6-astra`, selected
from the current official guidance, but the model remains server configuration. OpenAI
documents that Structured Outputs controls schema adherence—not evidentiary truth—and
that refusals/incomplete responses still require handling
([official guide](https://developers.openai.com/api/docs/guides/structured-outputs?api-mode=responses)).
TOR2Build therefore revalidates the schema locally, verifies tenant-scoped segment IDs
and exact quotes, and quarantines unsupported evidence. Missing credentials fail; a
production run never silently substitutes the deterministic mock.

## ADR-010 — Experimental generated-application preset gate

**Status:** accepted, 2026-10-19; P10 passed in local Docker on 2026-10-19 UTC.

The first generated-application preset is `business-web-laravel-vue-pg@0.1.0`, targeting
PHP 8.4.1+, Laravel 13, Vue 3.5, TypeScript 5.9, Node 24, PostgreSQL 17, and OpenAPI 3.1.
Its lifecycle is `verified`; `template_verified` describes inspected template coverage,
while executable support is backed by the recorded P10 evidence. Ordinary source generation
was enabled after P10 installed, migrated, tested, and built the rendered fixture inside the
isolated sandbox. A default-off server maintainer command may only render the synthetic IAM-lite
fixture for allowlisted user IDs. It has a separate byte budget and audit record and
cannot execute generated dependencies or package scripts.

## ADR-011 — Durable bounded generation orchestration

**Status:** accepted, 2026-10-19; live execution deferred to P10.

Laravel owns generation state and queue dispatch. A frozen manifest and dependency graph
are persisted before work, and a database dispatch row is the recovery source if queue
publication is lost. The scheduler claims pending or stale rows under a database lock;
jobs recheck current workspace authority, cancellation, dependencies, budgets, leases,
and attempt identity. Duplicate delivery is harmless and each retry receives a separate
attempt record. Ambiguous provider failure consumes the task's full reserved token budget
rather than being treated as free.

The AI provider cannot call tools directly. It returns strict structured requests to a
trusted Laravel loop, which applies task path/tool/command allowlists and sends only the
validated request plus scoped IDs and an expiring lease to the P10 build worker. Provider
credentials remain in Laravel. Terminal output is truncated, redacted, and returned as
untrusted data. The deterministic mock is test-only and labelled; it is never a fallback
for missing live credentials.
