# TOR2Build UAT checklist

Status: **human UAT waived / NOT RUN** by owner direction on 2026-10-20. Local technical
acceptance is complete; automation and AI have not signed for a stakeholder.

Complete `docs/khmer-domain-review.md` for the English/Khmer semantic comparison. That
packet remains available for a future optional review. No Khmer-language or domain-reviewer
signature is claimed.

| Scenario                                                | Reviewer role     | Expected result                                                                 | Evidence                                                                                                                                                                      | Defect                                                            |
| ------------------------------------------------------- | ----------------- | ------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------- |
| Upload readable English/Khmer PDF and DOCX with a table | `[Reviewer name]` | Text and honest anchors appear; Khmer is readable                               | `[artifact/run ID]`                                                                                                                                                           | `[ID or none]`                                                    |
| Upload scan-only PDF                                    | `[Reviewer name]` | Actionable `correction_required`; OCR not claimed                               | `[run ID]`                                                                                                                                                                    | `[ID or none]`                                                    |
| Review ambiguity and mandatory stack conflict           | `[Reviewer name]` | Approval blocked until explicit answers/deviation                               | `[decision IDs]`                                                                                                                                                              | `[ID or none]`                                                    |
| Approve immutable ProjectSpec                           | `[Reviewer name]` | Exact hash/version retained; later edit creates a new snapshot                  | `[snapshot IDs]`                                                                                                                                                              | `[ID or none]`                                                    |
| Review seven document groups in English and Khmer       | `[Reviewer name]` | Same requirement facts/IDs; provisional checks visible                          | Current approved EN v2 PDF `41675d69738c…` and approved KM v4 PDF `d9cb4345318d…` share snapshot `01a1580b…`; KM artifact integrity and 30-page visual layout inspection pass | **PENDING: Khmer/domain semantic sign-off**                       |
| Generate and verify asset application                   | `[Reviewer name]` | Locked installs, PostgreSQL migration/seed, backend/frontend tests/build pass   | Run `01a15792…`; checkpoint `3dd77d9607…`                                                                                                                                     | Automated/live evidence passed; human review unsigned             |
| Test admin/staff asset CRUD and cross-province denial   | `[Reviewer name]` | Valid CRUD succeeds; direct cross-province request denied                       | P10 browser-equivalent workflow and backend acceptance                                                                                                                        | No observed defect; human review unsigned                         |
| Open full preview                                       | `[Reviewer name]` | Separate domain, temporary credentials/data, visible expiry, no builder cookies | Token-protected `*.preview.localhost:8201`; final preview stopped                                                                                                             | Local evidence passed; production domain untested                 |
| Download and verify a fresh source export               | `[Reviewer name]` | Manifest/hash exact; no secrets; README-only clean build succeeds               | Export `01a157e0…`; SHA-256 `395e13afdbe6…`                                                                                                                                   | Local evidence passed; human review unsigned                      |
| Re-import developer edit and regenerate                 | `[Reviewer name]` | Unrelated edit survives; conflicts reviewed; exact MERGED tree verified         | Regeneration `01a157df…`; merged `d858806a77…`                                                                                                                                | No-conflict live path passed; human conflict walkthrough unsigned |

## Acceptance record

- Organization: `[organization]`
- Project: `[project]`
- Approved snapshot: `[snapshot ID and hash]`
- Verified export: `[artifact ID and hash]`
- Accepted by: `[authorized stakeholder name and role]`
- Decision: `HUMAN UAT WAIVED / NOT RUN (owner direction)`
- Conditions or open defects: `No human semantic or stakeholder attestation is claimed.`
- Signature/date: **NOT APPLICABLE — WAIVED 2026-10-20**
