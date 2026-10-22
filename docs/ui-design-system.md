# TOR2Build UI system and preset policy

Updated: 2026-10-20

## Integration decision

TOR2Build keeps its existing Vue 3.5, Tailwind CSS 4, Reka UI, Lucide, and
Inertia/Laravel architecture. Metronic is a design-reference source only; no Metronic
source, media, CSS, JavaScript, or demo markup is included in TOR2Build or generated
exports.

The reference decision below was rechecked against the live official pages on
2026-10-20. The current Metronic catalog describes its Tailwind Vue path as an
HTML/JavaScript integration guide rather than a native Vue component package, while the
separate Bootstrap line advertises a complete Vue build. This does not match TOR2Build's
existing Tailwind/Reka component ownership closely enough to justify replacing it.

This is the compatible and distributable approach because:

- the repository contains no licensed Metronic package or purchase evidence;
- the official Tailwind Vue guide requires copying downloaded Metronic source/media and
  initializing its components after Vue mounts;
- adding that runtime beside the existing Reka/Vue components would create overlapping
  DOM ownership and lifecycle risk without solving a current product requirement; and
- KeenThemes' current license summary restricts source redistribution for its ThemeForest
  standard license and redistribution/sale of the item under its All-in license. Envato's
  FAQ also says an Extended License remains single-end-product and does not permit a service
  that generates customized downloadable versions. A Metronic-based export generator is
  therefore disabled unless a separate agreement explicitly authorizes that use.

References:

- <https://keenthemes.com/metronic>
- <https://keenthemes.com/metronic/docs>
- <https://keenthemes.com/metronic/tailwind/docs/getting-started/integration/vue>
- <https://keenthemes.com/metronic/tailwind/docs/composer>
- <https://keenthemes.com/licensing>
- <https://themeforest.net/licenses/faq>

Metronic Composer informed the preference for centrally maintained layouts, partials, and
page patterns, but it is a Python/Flask/Jinja development mini-CMS that requires Metronic
source files and framework-specific view conversion. It is not embedded in TOR2Build and is
not production runtime evidence. TOR2Build implements the applicable organizational ideas
through its own Vue components and the versioned Business Clean preset.

## Product design principles

1. The next required action is more prominent than secondary controls.
2. Counts, progress, and statuses come from backend state; placeholder operational claims
   are not displayed.
3. Long-running work remains server-side and resumable. UI polling runs only while work is
   active and must not replace the whole page.
4. Khmer and English share the same information hierarchy. Controls allow wrapping and use
   line heights suitable for Khmer combining marks.
5. Destructive actions explain scope and require explicit confirmation.
6. TOR2Build language, document language, and generated-application language are separate
   settings.

## Foundation

- Color roles use semantic CSS tokens (`background`, `foreground`, `card`, `primary`,
  `muted`, `destructive`, `border`, and status-specific utilities), not copied theme colors.
- Latin UI text uses Instrument Sans. Khmer UI text uses the bundled OFL-licensed
  Noto Sans Khmer variable font with an explicit Khmer Unicode range, consistent shaping
  across supported operating systems, and `font-display: swap`. Global font preloads are
  disabled so a route only fetches the faces it actually needs.
- Light, dark, and system appearance are supported by the application shell.
- Interactive controls have visible focus, disabled state, and pointer/not-allowed cursors.
- Reusable primitives in `resources/js/components/ui` own dialogs, sheets, menus, fields,
  cards, badges, alerts, skeletons, tooltips, and navigation behavior.
- Workspace-level process UI uses `LiveProcessStatus` with a stage label, exact known
  progress, and automatic update time.
- Application-generation progress reserves 100 percent for backend-confirmed completion,
  gives accepted queued work a visible two-percent starting state, and counts the active
  task as half a task so the first long-running step is not misleadingly shown as zero.

## Business Clean generated-application preset

The first supported preset is the original
`business-web-laravel-vue-pg@0.1.2` implementation, presented to users as **Business
Clean**. It targets responsive Laravel/Vue/PostgreSQL business applications and includes
session authentication, permission-aware navigation/actions, Khmer/English UI, lists,
filters, pagination, create/edit/detail flows, validation, empty/loading/failure states,
and isolated verification. Its approved UI configuration is stored with the specification
and repeated in the export manifest. This verified revision supports one honest configuration:
top navigation, forest green `#087f5b`, editable text branding, light appearance,
comfortable density, and English plus Khmer application languages.

The preset may expose only values represented in its manifest and reproduced in generated
source. Additional layouts, palettes, density settings, or commercial-theme presets remain
backlog items until their generated output and distribution rights are verified.

Any material template change requires a preset version increment and new P10 evidence. A
metadata-only TOR2Build presentation change does not rewrite prior generated artifacts.

## Maintenance checklist

- Run `npm run check`, `npm run types:check`, PHPStan, and affected feature tests.
- Exercise English and Khmer at mobile, tablet, and desktop widths after navigation changes.
- Confirm active, empty, failed, stale, and completed states with actual records.
- Re-run isolated preset verification after any generated template or dependency change.
- Never add Metronic assets to a generated export without documented redistribution rights.
