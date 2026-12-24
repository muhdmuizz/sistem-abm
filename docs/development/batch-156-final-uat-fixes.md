# Batch 156 — Confirmed final UAT corrective fixes

Owner approved 24 December 2026 16:02 MYT. Base dev `5d4733f73bf021519b8a1c753e9f62841a404f93`. [39-item reconciliation](https://github.com/muhdmuizz/sistem-abm/issues/237#issuecomment-8025850330), [current acceptance gaps](https://github.com/muhdmuizz/sistem-abm/issues/297#issuecomment-8025862720). Scope is limited to confirmed UI/validation problems; no rate, calculation, schema, role, financial record, workbook format or production changes.

- OS25000: route the actual current-cycle `DefinisiMakananMinuman` subclass through the existing grouped Rumusan Anggaran specification (Jenis Bekalan). Same scoped complete source and exact totals, incomplete rows clearly excluded. No new grouping or amount formula.
- Programme Kembali: use existing `return-action` pale red button token, retain exact origin and destination.
- Shared Anggaran grid: independent clipboard error alert, cleared by valid paste or new save attempt without erasing unrelated server feedback. Preserve existing pasted values, validation and transactional save.
- Align integer-input values and the add-count control to the right like decimal fields (JDS-18); no absolute row height or changed field restrictions.
- Programme form: Malay native required, range and step feedback, preserve browser constraints and server enforcement; clear only owned custom messages when inputs/dependencies change. Other editor families require later targeted validation review.

Baseline isolated Windows dedicated PostgreSQL tests: **54/820**, exact dev. Synthetic Chromium reproduced numeric inputs computed text-align:start, stale clipboard warning after valid paste (quantity became 2), English required select and numeric minimum, and neutral Kembali (RGB 237,240,243 vs approved #FBEDED). Prior signed-in OS25000 missing summary and the current definition dispatch confirm that issue. New exact-head review checks and full CI pending. Normal UAT data and config untouched; no production deployment or merge without owner approval.
