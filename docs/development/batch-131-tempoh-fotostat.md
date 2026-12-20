# Batch 131 — Tempoh and Fotostat/Riso whole months

Baseline: GitHub dev at ae3d068 (Batch 130, PR #282). The signed-in Bidaan divider follow-up on port 8001 is outside this branch.

The editor displays read-only calendar duration beside existing date pairs, omitting zero components. Day/night quantities, manual monetary factors, projections and export bindings outside this rental rule remain independent. The presentation commit follows AD-013 and the JDS/JES pins in AGENTS.md.

For UAT-005-01 (owner decision: reject partial-month ranges), OS24000 Sewaan Mesin Fotostat dan Riso derives its Bilangan Bulan from the inclusive Kontrak Semasa dates. The same calendar convention applies at month ends and on leap years. A range with leftover days cannot be saved. The derived factor is stored in the existing source field; column 26 and the formula in column 27 retain their existing meanings. Kontrak Keseluruhan and the manually entered OS29000 Bacaan Meter months remain independent. No automatic rewrite or migration of existing draft sources or submitted snapshots.

Focused verification passed with 20 tests and 291 assertions on PHP 8.4.25 and isolated PostgreSQL 18.6. The suite exercised the RM1,600 calculation, partial-range atomic rejection, month-end and leap-year boundaries, save/reopen, historical-value preservation and meter separation. The PR runs the full regression and consolidated Chromium checks. Owner UAT and release acceptance are pending.
