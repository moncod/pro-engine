# TOR2Build product scope

## MVP outcome

TOR2Build turns a digital software Terms of Reference (TOR) into an evidence-backed,
approved specification, seven editable document groups, and a portable generated
business application. The first generated-project preset is Laravel REST API + Vue 3
TypeScript + PostgreSQL and its first complete module is asset registration.

The user journey is: create workspace/project → upload PDF or DOCX → review source
extraction → resolve consequential questions → approve an immutable ProjectSpec →
generate documents and source → run isolated verification → preview → export → later
regenerate with a three-way merge.

## Supported-output matrix

| Capability                  | MVP state                   | Notes                                                  |
| --------------------------- | --------------------------- | ------------------------------------------------------ |
| Business web application    | `supported`                 | TOR2Build Standard v1: Laravel/Inertia/Vue, PostgreSQL |
| Digital PDF and DOCX        | `supported` after P05 gates | OCR is not implied                                     |
| English and Khmer documents | `supported`                 | Markdown, DOCX, PDF; exact v1 EN/KM visual QA passed   |
| Asset registration module   | `supported` after P10 gates | Auth, permissions, validation, filtering, tests        |
| Monetary operations         | `validating`                | Required TORs are blocked pending a verified profile   |
| GIS/PostGIS/Leaflet         | `unsupported`               | Requires a new versioned capability profile            |
| Flutter/mobile              | `unsupported`               | Requires a new versioned capability profile            |
| Offline synchronization     | `unsupported`               | Requires a new versioned capability profile            |
| Other generated stacks      | `unsupported`               | Requires a new versioned preset and evidence gates     |

UI and API responses must expose these exact states. `validating` and `unsupported`
must never be presented as runnable support.

## Release non-goals

- OCR or handwriting recognition without a separately verified implementation.
- Arbitrary code execution on the control-plane host.
- A general web IDE, autonomous production deployment, or purchasing infrastructure.
- Silent compliance claims, fabricated citations, test results, pricing, or approvals.
- Cross-customer prompt, source, artifact, or credential reuse.

## Delivery phases

P01 fixes architecture and contracts. P02 supplies the runtime shell. P03-P07 build
provenance, access control, ingestion, specification approval, and documents. P08-P12
add the preset, generation, isolation, preview/export, and regeneration. P13-P15
perform integration/UAT, deployment preparation, and operational hardening. P16 is
optional and cannot change the MVP support claims.
