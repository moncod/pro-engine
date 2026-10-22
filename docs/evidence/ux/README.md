# Authenticated workspace UX evidence

Captured on 2026-10-20 in Google Chrome 155 on macOS against the local PostgreSQL-backed
TOR2Build instance. The session used the Khmer interface and the real `Team Task Management`
project; no fixture-only UI was substituted.

| Artifact                                 | Logical viewport | Stored pixels | What it proves                                                                                                                                               |
| ---------------------------------------- | ---------------: | ------------: | ------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `desktop-km-dashboard-1440x900@2x.png`   |       1440 × 900 |   2880 × 1800 | Current authenticated Khmer desktop dashboard: full shell, four operational metrics, filters, project card, and creation panel are visible without clipping. |
| `tablet-km-dashboard-768x900@2x.png`     |        768 × 900 |   1536 × 1800 | Current post-fix tablet dashboard: compact shell, two-column metrics, readable Khmer headings, controls, and project card.                                   |
| `mobile-km-dashboard-400x775@2x.png`     |        400 × 775 |    800 × 1550 | Current mobile dashboard: header controls remain available, the hero wraps without clipping, and operational metrics stack into a readable single column.    |
| `desktop-km-documents.jpg`               |       1185 × 768 |    1185 × 768 | Khmer application shell, project status, workspace navigation, document controls, and empty-selection state remain readable at the available desktop size.   |
| `tablet-km-documents-before-nav-fix.jpg` |        769 × 768 |     769 × 768 | Historical defect evidence only: tabs could extend beyond the content column while the swipe affordance was hidden at the old `md` breakpoint.               |

The tablet finding was corrected in `resources/js/pages/ProjectWorkspace.vue` by retaining the
right-edge fade and the bilingual “Swipe to see more” hint until the `lg` breakpoint. Frontend
format/lint, Vue type checking, and the production build pass after the repair. The current
dashboard was recaptured through Chrome's responsive device viewport at exact logical widths of
400, 768, and 1440 CSS pixels; the PNG files retain the browser's 2× device-pixel output.

SHA-256: desktop `56251960db662869c845ee6f5371e6f40282c1bdf50ee4263cd054ee3190b498`,
tablet `4937c2607751da68a296d83209ec55994d9b51fed71c61c1715e8287d120f2f5`, and
mobile `29810cfdc73b3b7f4b6f83b4844241e72d286f6930569f76d9739fe1ad6842f8`.

These images intentionally contain no credentials, tokens, source excerpts, provider logs, or
private document bodies.
