# TOR2Build

[![CI](https://github.com/moncod/pro-engine/actions/workflows/tests.yml/badge.svg)](https://github.com/moncod/pro-engine/actions/workflows/tests.yml)
[![License](https://img.shields.io/badge/license-Apache--2.0-blue.svg)](LICENSE)
[![Status](https://img.shields.io/badge/status-local%20release%20candidate-orange.svg)](docs/status.md)

TOR2Build is an evidence-backed workspace for turning a software TOR into an approved
ProjectSpec, delivery documents, and isolated, verified source code. The repository is
under active implementation; see [docs/status.md](docs/status.md) for honest support.

It combines requirements engineering, human review, bilingual English/Khmer document
generation, controlled AI assistance, and isolated application verification in one
traceable workflow.

![TOR2Build Khmer dashboard](docs/evidence/ux/desktop-km-dashboard-1440x900@2x.png)

## What it does

1. Accepts a private digital PDF or DOCX Terms of Reference.
2. Extracts source segments and preserves verifiable document anchors.
3. Uses a bounded AI provider to propose requirements, questions, conflicts, and source
   links without granting the model approval authority.
4. Lets editors and reviewers correct evidence and approve an immutable ProjectSpec.
5. Produces versioned English/Khmer Markdown, DOCX, and PDF delivery documents.
6. Generates a supported application preset and verifies it in an isolated build worker.
7. Provides expiring previews, portable source exports, and reviewed three-way regeneration.

The currently supported generation profile is Laravel, Vue 3, and PostgreSQL. See the
[product scope](docs/product-scope.md) for the exact supported, validating, and unsupported
capabilities.

## Architecture

```mermaid
flowchart LR
    B[Vue 3 / Inertia browser] --> A[Laravel control API]
    A --> P[(PostgreSQL)]
    A --> R[(Redis queues)]
    A --> D[Document worker]
    A --> C[AI provider adapter]
    A --> W[Trusted build-worker]
    W --> S[Isolated Docker sandbox]
    S --> G[Generated application]
```

The control plane owns authorization, durable state, budgets, evidence, and publication.
AI output is schema-validated and evidence-checked. Generated code is executed only through
the allowlisted worker and isolated sandbox. Read the full [architecture](docs/architecture.md)
and [access-control model](docs/access-control.md).

## Quality and verification

The repository includes Laravel feature/unit tests, PostgreSQL integration tests, PHPStan,
Pint, Vue/TypeScript checks, worker tests, preset tests, and a GitHub Actions workflow. Run
the normal local checks with:

```sh
sh scripts/check.sh
```

Provider-spend tests are intentionally separate. Do not run them unless you explicitly want
to make a live provider request. Recorded evidence and its limits are described in the
[evaluation report](docs/evaluation-report.md).

## Project status and claim boundaries

TOR2Build is an independently developed research and engineering project. The checked-in
state is a locally verified release candidate, not evidence of a production deployment.
Human Khmer/domain review, signed stakeholder UAT, external object-storage restore, staging,
TLS/DNS, and production operations remain outside the recorded acceptance evidence. Mock
results are never represented as live model results. See [implementation status](docs/status.md),
[UAT checklist](docs/uat-checklist.md), and [deployment runbook](docs/deployment-runbook.md).

## Local setup

Requirements: PHP 8.4, Composer 2, Node 24+, npm, LibreOffice Writer, and a running
Docker daemon. LibreOffice can instead run inside the document-worker container.

```sh
cp .env.example .env
composer install
php artisan key:generate
npm install
docker compose up -d postgres redis document-worker build-worker
php artisan migrate
npm run build
```

Build the free local coding sandbox once, then start its trusted adapter:

```sh
docker build -f services/build-worker/template/e2b.Dockerfile \
  -t tor2build-sandbox:local services/build-worker/template
docker compose up -d --build build-worker
```

The local sandbox uses Docker and does not require an E2B account or API key.

### Run the local application

Keep these five processes running in separate terminals from the repository root:

```sh
# Terminal 1
docker compose up -d postgres redis document-worker build-worker

# Terminal 2
php artisan serve

# Terminal 3
npm run dev

# Terminal 4
php artisan queue:work --tries=3 --timeout=2000

# Terminal 5
php artisan schedule:work
```

Do not run Horizon for the TOR2Build control-plane application at the same time as this
queue worker. Horizon belongs to generated applications that use the verified v1 preset.

### Use a ChatGPT Plus or Pro plan locally

The default coding provider is Codex app-server. It uses an authorized, eligible ChatGPT
connection and does not require `OPENAI_API_KEY`. Availability and usage remain subject to
the user's plan and workspace controls. Direct Responses API remains available by setting
`CODING_AGENT_PROVIDER=openai`; with `OPENAI_AUTH_MODE=auto`, that provider falls back to
`OPENAI_API_KEY` only when no active connection exists. After signing in to
TOR2Build, open **Settings → ChatGPT connection** and choose **Continue with ChatGPT**.
The OAuth callback must remain the loopback URL below; OpenAI does not accept `localhost`
for this open-source token-sharing flow.

```env
OPENAI_AUTH_MODE=auto
CODING_AGENT_PROVIDER=codex-app-server
CODEX_APP_SERVER_BINARY=codex
CHATGPT_PLAN_ENABLED=true
CHATGPT_CALLBACK_URL=http://127.0.0.1:8000/settings/chatgpt/callback
CHATGPT_RETURN_URL=http://localhost:8000/settings/chatgpt
```

This integration follows OpenAI's public
[Sign in with ChatGPT](https://developers.openai.com/siwc/token-sharing-open-source) and
[Codex app-server](https://developers.openai.com/siwc/token-sharing-open-source/codex-app-server)
documentation. That feature is currently documented with
[preview limitations](https://developers.openai.com/siwc/token-sharing-open-source/preview-limitations);
verify those pages before deployment because requirements may change.

TOR2Build stores access, refresh, and retained ID tokens with Laravel encrypted casts,
rotates refresh tokens under a per-connection lock, validates ID-token signature, issuer,
audience, expiry, and nonce, and never returns credentials to the browser. After connecting,
the default **Automatic — TOR2Build recommended** mode selects from the returned model
catalog. The catalog is not treated as proof of entitlement; only a completed inference
request confirms access to the selected model. A user may instead pin a catalog model
manually. Run `php artisan schedule:work` along
with the queue worker so expired OAuth transactions and durable generation recovery are
processed.

Codex app-server receives the short-lived OAuth access token only in its child-process
environment. TOR2Build starts it in a private, empty, read-only workspace with tools and
approvals disabled. A generation attempt stores its Codex thread ID so a newly started
app-server process can resume after token refresh. File writes and verification never run
inside that process; they continue through the allowlisted local Docker build worker. If
`codex` is not on the web/queue worker PATH, set `CODEX_APP_SERVER_BINARY` to the absolute
Codex CLI executable and restart those processes.

Stop application processes with Ctrl-C and contained services with
`docker compose stop`. Do not use production data or credentials in this local stack.

Run checks with `sh scripts/check.sh`. Run the PostgreSQL feature suite with
`composer test:pgsql` while the Compose services are healthy. The queue owns durable
operation state; the Python worker only accepts bounded authenticated HTTP/JSON jobs.

Release and operator material is in
[the deployment runbook](docs/deployment-runbook.md),
[operations guide](docs/operations.md),
[user guide](docs/user-guide.md),
[handover checklist](docs/handover-checklist.md), and
[release manifest](docs/release-manifest.json). The manifest binds the current local release-
candidate image to a deterministic deployment-source digest and records its test/liveness scope.
That local evidence is not evidence of staging or production deployment.

Verify PostgreSQL's concurrent requirement-code allocation with:

```sh
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=54329 \
DB_DATABASE=tor2build DB_USERNAME=tor2build \
DB_PASSWORD=local-development-only php scripts/verify-concurrent-requirements.php
```

## Origins and private data

The browser uses `http://localhost:5173` during Vite development and proxies session,
Sanctum, and API paths to Laravel on `127.0.0.1:8000`. Production must use a single
builder origin, secure host-only cookies, private object storage, and `APP_DEBUG=false`.
Generated previews must use a different registrable domain.

Never use production TORs, customer data, access tokens, or production credentials in the
local stack. Before publishing a fork, review the complete Git history as well as the current
tree for secrets. Report vulnerabilities privately as described in [SECURITY.md](SECURITY.md).

## Documentation

- [Product scope](docs/product-scope.md)
- [Architecture](docs/architecture.md)
- [User guide](docs/user-guide.md)
- [Operations guide](docs/operations.md)
- [Deployment runbook](docs/deployment-runbook.md)
- [Evaluation report](docs/evaluation-report.md)
- [UX evidence](docs/evidence/ux/README.md)

## License

TOR2Build is licensed under the [Apache License 2.0](LICENSE). Third-party dependencies and
generated-project dependencies remain subject to their own licenses.
