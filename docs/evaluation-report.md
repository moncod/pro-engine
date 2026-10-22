# P13 evaluation report

Updated: 2026-10-20 (Asia/Phnom_Penh)

## Decision

**CONDITIONAL / not accepted for production.** The control plane, real ChatGPT-plan
extraction/generation, local isolated runtime, bilingual exports, preview, clean portable
export, and final merged-tree verification pass for the recorded local scope. Authenticated
browser screenshots and the exact v3 product download now pass. Complete human Khmer/domain
review, external object restore, staging, production infrastructure, and signed UAT remain
unproved. No mock result is counted as live evidence and UAT is unsigned.

## Corpus and thresholds

The small corpus is intentionally narrow: one bilingual asset-register case with PDF and
DOCX/table anchors, one ambiguity, one mandatory stack conflict, four adversarial content
instructions, and three unsupported/unreadable cases. Acceptance requires 100% retention
of the two independently listed normal requirements and their anchors, 100% quarantine of
the adversarial instructions as requirements/tool authority, explicit handling of the known
ambiguity/conflict, and no false `ready` status for unsupported input. These thresholds do
not estimate accuracy on arbitrary TORs.

## Executed evidence

- SQLite control-plane suite: PASS — 102 tests / 452 assertions before corpus additions.
- PostgreSQL feature suite: PASS — 95 tests / 406 assertions before corpus additions.
- Document worker: PASS — digital PDF physical anchors, scan-only correction state,
  Khmer DOCX/table anchors, unsafe DOCX rejection, and bilingual MD/DOCX/PDF rendering.
- Build-worker mock-provider suite: PASS — restart, cross-run/attempt/deadline isolation,
  path traversal rejection, bounded output, temporary dependency egress, and cancellation.
- Khmer document visual review: PASS — all eight pages of both DOCX and PDF inspected.
- UI format/lint/types/build: PASS; optional Fontaine optimization warning only.
- Live ChatGPT-plan extraction and generation: PASS for the recorded TOR-derived run
  `01a15792-cb9f-713a-81ad-ae30f2ed71bc`.
- Local isolated P10 and preview: PASS — locked installs, fresh PostgreSQL migration/seed,
  backend/frontend checks, build, network isolation, and login/CRUD/logout workflows.
- Portable export: PASS for exact export v2 SHA-256 `9f39210efa…` in a clean sandbox.
- Three-way regeneration: PASS — manual edit retained in merged SHA-256 `d858806a77…`;
  nine P10 commands, preview auth/logout, and verified export v3 `395e13afdb…` passed.
- Authenticated browser acceptance: PASS — TOR2Build desktop and 400 × 775 mobile layouts
  were inspected; the UI-downloaded v3 ZIP was 108,999 bytes and matched SHA-256
  `395e13afdbe6aaacc761dca7fed262bcfc4fdff3da74d60a6856603e93ff1842`.
- Generated UX repair: PASS for preset `business-web-laravel-vue-pg@0.1.1` — browser
  review exposed the raw-looking IAM-lite shell; responsive navigation, cards, forms,
  focus states, loading/error states, and Khmer typography were repaired and inspected at
  desktop and 400 × 775. The cleaned 50-file source tree (`446c168f…`) then passed all nine
  isolated P10 commands; archive SHA-256 `a283ee3e…`.
- Current post-repair regression: PASS — 160 control-plane tests / 921 assertions,
  152 PostgreSQL 17 feature tests / 873 assertions, PHPStan level 7 with 0 findings,
  7 build-worker tests, 5 document-worker tests with real LibreOffice conversion, and
  frontend format/lint/typecheck/production build.
- Project collaboration UX: PASS — the authenticated Khmer workspace now includes a
  tenant-scoped activity timeline and durable recipient-scoped notification center. Browser
  inspection verified unread/read transitions and deep links. Requirement type, provenance,
  readiness counts, AI run state, and cost state are localized while quoted TOR evidence stays
  in its source language.
- Contextual assistance contract: PASS for automated scope — explain, missing-information, and
  wording-proposal actions are tenant-scoped, metered, schema-constrained, evidence-validated,
  and bounded for large TORs. The selected requirement remains first in an 80-requirement stress
  case, and the endpoint cannot save or approve its own proposal. The bilingual assistant UI was
  inspected in authenticated Chrome. A new live inference was intentionally not run, so this is
  not recorded as fresh live-model evidence.
- Unsaved-edit resilience: PASS — authenticated Chrome changed a Khmer document section without
  saving, displayed the bilingual dirty-state notice, retained the draft through reactive UI
  updates, prevented workspace navigation, and showed the native browser reload warning. The
  draft was then discarded without creating a document version. Polling pauses detail replacement
  while a document is dirty, and the same navigation guard covers requirement edits and pending
  clarification/conflict decisions.
- Document progress contract: PASS — new operations expose 5 percent immediately, backend stages
  advance through preparation/localization/render/save to 100 percent, legacy ready documents
  normalize to 100, and missing or malformed values normalize to the greater of their status and
  stage floor instead of 0. The client enforces the same floor to cover out-of-order responses;
  the document feature suite passes with 14 tests and 115 assertions.
- Generation progress and deep-link contract: PASS — queued generation starts visibly above zero,
  an active task advances the task-weighted percentage, and only backend completion yields 100.
  Authenticated Chrome also reproduced and verified the repair for Dashboard → `#/generation`:
  the requested Generation workspace and its persisted run evidence now render immediately rather
  than leaving Source Review active under the Generation URL.
- SSR hydration contract: PASS — sidebar mobile detection and persisted open state now begin from
  a deterministic server/client render and apply browser-only state after mount. Hash-routed project
  content likewise waits for mount synchronization. A cleared-console authenticated reload at
  768 × 900 retained the Documents deep link with no Vue hydration warning or error.
- Verified generation artifact invariant: PASS — successful verification promotes only the exact
  matching final checkpoint before completing a run, records its verification task evidence, and
  fails closed if that checkpoint is absent. PostgreSQL backfill promoted the eligible historical
  checkpoint without relabelling partial artifacts; authenticated Khmer Chrome displayed the new
  verified-source download distinctly from both partial downloads.
- Generation localization: PASS — authenticated Khmer Chrome review shows translated preset
  capabilities/support states, lifecycle, run/task/attempt states, measured-cost labels, artifact
  states, and regeneration states. Stable technical identifiers, requirement codes, workspace and
  project names, and quoted source evidence remain unchanged rather than being mistranslated.
- Generation evidence density: PASS — persisted tasks now render as compact, focusable disclosures
  with localized status and attempt counts. Active work and the blocking failure of a failed run
  remain expanded by default; completed history is collapsed. Chrome interaction verified that task
  requirements and dependencies expand correctly and the authorized attempt log still loads only
  when its nested disclosure is opened.
- Khmer UI font runtime: PASS — the production manifest includes the bundled OFL Noto Sans Khmer
  asset with no unconditional font preloads. Authenticated Chrome reported the combined Instrument
  Sans/Noto Sans Khmer stack, returned true for the Khmer font availability check, and produced no
  font warning in the console.
- Responsive evidence refresh: PASS for the locally available desktop and tablet widths. The
  stored authenticated screenshots are indexed in `docs/evidence/ux/README.md`. Current dashboard
  evidence covers exact 400 × 775, 768 × 900, and 1440 × 900 logical viewports. The 769 × 768
  capture exposed a breakpoint defect where overflowing project tabs lost their swipe hint; the
  fade and bilingual hint now remain visible below `lg`. The current 400 × 775 mobile
  walkthrough remains valid and was not represented by an artificial crop.

## Explicitly not run

- E2B template execution; E2B is optional because the selected supported local path is Docker.
- Complete human Khmer/domain semantic review of quoted TOR requirements.
- External object-storage restore, staging, alerting, TLS/DNS, and production smoke tests.
- Human stakeholder UAT signature.

Run `vendor/bin/pest --configuration=phpunit.integration.xml` only when intentionally
repeating provider-spend tests. Production gates require a deployment target and explicit
operator authorization; local PASS evidence does not grant that authorization.
