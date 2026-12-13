# Batch 098 — Confirmed OS editor column refinements

Issue #237 findings UAT-007-01, UAT-007-02, UAT-014-01 and UAT-017-01/02. OS26000 hides Asas Kadar and Tujuan while retaining the underlying rate metadata and round-tripping legacy purposes. OS15000 Faedah places Tujuan Yuran after Jenis Kemudahan. OS22000 uses Kategori followed by Tujuan. Validation, calculations and persisted fields retain their existing contracts. AD-013 and JDS/JES 1.2.0 apply. No migration. CI and owner acceptance pending.

[CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49127556496) passed PostgreSQL, build and Chromium at 906c36ff5de1151bbeab04262e93e1abc58707b7. Browser regression tests exercised column order and verified the hidden OS26000 purpose was still included in the save request. Owner and actual-device acceptance pending.

[PR 252](https://github.com/muhdmuizz/sistem-abm/pull/252) merged at dac221a650c554827ffb46ca9f364d3a4ddeda81. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49127556496) passed PostgreSQL, build and Chromium on the application commit. Owner acceptance pending. Development synced with all four batches.
