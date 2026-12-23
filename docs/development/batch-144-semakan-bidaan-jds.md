# Batch 144 — ABM-REV-01 Semakan Bidaan JDS refinement

**Approved:** 23 December 2026 (MYT). **Baseline:** merged dev `2e2ec92da8902608554ef943cf75e4aa5a718c77`, matching the source tree of Windows UAT `d01b00d`. **Review branch:** `review/batch-144-semakan-bidaan-jds`.

Authoritative references: pinned [JDS v1.3.0](https://github.com/muhdmuizz/jpnt-design-system/tree/4d2535a7ef07cba6bcd7bb09767133b39f2ef3ff), AD-013 §§01.1, 04–07, 10.1–10.4, 12 including ABM-BTN-01, AD-009 workflow, and the owner-approved [Semakan Bidaan JDS audit](https://github.com/muhdmuizz/sistem-abm/issues/297#issuecomment-7984031236).

## Scope and intended implementation

- SB-JDS-01–02: square, contextual review icons and keyboard/pointer tooltips; consistent semantic actions. Kuiri closure/reopen are reversible positive lifecycle transitions; return/cancel are pale/medium red respectively, finalisation remains green. Existing links, role prerequisites and decisions stay intact.
- SB-JDS-03: local magnifier, scope-specific label/placeholder, explicit query clear, 180ms review-only debounce, safe real-match highlighting, count and recovery. Unrelated live filters retain their existing timing; version and sort changes stay automatic with manual fallback.
- SB-JDS-04: selection-only bulk summary, exact selected displayed RM total and clear selection; no new selection or decision authority. Server receives the original guarded version/revision selection tokens unchanged.
- SB-JDS-05–07: shared table anchors and semantic alignment, bounded forms, required cues, Malay inline validation and typed monetary/count/date presentation; exact historical/financial source values and calculations unchanged.
- SB-JDS-08: contextual desktop panel and full-width mobile panel, modal focus containment only on mobile, initial focus, Escape and return to the invoking anchor.
- SB-JDS-09: correctly padded empty/error treatment. The legacy sandbox snapshot failure is explicitly unavailable and excluded from bulk selection; valid records stay accessible. No decryption-key rotation, history rewrite, or false RM0.00. Direct decision attempts cannot commit an unreadable snapshot. An unavailable comparison is disclosed without substituting fabricated history. Existing UAT01-003 host performance finding remains a separate unresolved diagnostic.
- SB-JDS-10: retain shared authored-note timeline and remove redundant return attribution without losing timestamp or author.

## Boundaries and verification

No schema migration, authentication/permission changes, OS calculation, reference/rate publication, submission snapshot rewrite or production deployment. Existing UAT database and Windows 8001 left unchanged while this branch is under review. Previous Batch 143 PR #296 merged to dev; exact source CI 51240088682 passed 680 tests/10,135 assertions and Windows role lifecycle was verified in isolated sandbox (Issue #297). User approved this bounded follow-up only.

Targeted regression: existing role lifecycle/Kuiri/return/finalisation tests, safe mixed valid/unreadable-snapshot queue and decisions, search query matching/clear/failed response recovery, bulk exact selected RM/clear/eligibility, square action/tooltip, 1440/390/600 panel geometry and return focus, Malay validation and empty/error rendering. CI and signed-in Windows UAT pending; source/build checks are not acceptance. No merge until required checks and owner Windows UAT are verified.
