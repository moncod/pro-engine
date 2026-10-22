# TOR2Build Standard v1 preset conformance report

Overall status: **PASS**

Artifact revision: `sha256:004c3d1d53ba208dc9150c7a046802ba716d6fc103da9ad045a1f829ace8b8d2`

This report covers preset verification, not the certification of a customer application.

| Promotion gate                | Status | Evidence                                                                                                                                           |
| ----------------------------- | ------ | -------------------------------------------------------------------------------------------------------------------------------------------------- |
| Profile schema                | PASS   | The versioned profile passed its JSON Schema test.                                                                                                 |
| Dependency locks              | PASS   | Exact Composer and npm lockfiles installed in isolation.                                                                                           |
| Dependency security/inventory | PASS   | Composer and npm advisory checks passed; all 138 PHP and 236 npm lock entries have declared-license inventory records.                             |
| Synthetic fixture             | PASS   | Validation run `01a15a32-109e-7076-8650-7108e2a5b856` deterministically rendered 94 files (745,808 bytes).                                         |
| PostgreSQL migrations         | PASS   | Fresh migrations and representative seed data passed on PostgreSQL 17.6.                                                                           |
| Backend quality               | PASS   | 11 tests/80 assertions, Pint, and PHPStan passed.                                                                                                  |
| Frontend quality              | PASS   | Typecheck, test, and production build passed.                                                                                                      |
| Isolated start                | PASS   | Restricted P10 execution plus the Compose application exercise passed.                                                                             |
| Operational monitoring        | PASS   | Horizon, bounded Redis workers, scheduler entries, protected dashboards, and PostgreSQL-backed Pulse data collection passed.                       |
| MFA flow                      | PASS   | TOTP enrollment, challenge, privileged-role enforcement, single-use recovery, replay rejection, and audit behavior passed generated feature tests. |
| Source export reinstall       | PASS   | ZIP `235254…d80` installed and ran from a clean independent extraction.                                                                            |
| Bilingual document inspection | PASS   | English and Khmer DOCX/PDF outputs bound to revision `004c3d1d…8b8d2` were rendered and every page passed visual inspection.                       |
| Conformance report            | PASS   | Every promotion gate is represented here and in the machine-readable report.                                                                       |

No deviations are approved. All promotion gates passed for the exact revision above; each generated customer application still requires its own conformance evidence.
