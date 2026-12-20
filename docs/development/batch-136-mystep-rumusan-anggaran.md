# Batch 136 — Rumusan Anggaran MySTEP pilot

**Baseline:** GitHub `dev` `9bb58b94ac5d767398548ffcbabada5aeb28c7a8` (Batch 135, PR #288); Windows UAT reviewed on `21133a7`, Cloud preview verified on the merge SHA. Batch 136 verification and local acceptance are pending.

**Decision:** [UAT-011-02](https://github.com/muhdmuizz/sistem-abm/issues/237); the owner selected Kategori MySTEP → Taraf Akademik on 20 December. This pilot replaces only the standard OS29000 MySTEP overview list. It does not change the separate Guru Ganti and PPM Ganti variant pages or other OS.

- Show one aggregate per Kategori and Taraf with Orang-Bulan, exact RM subtotal and a grand total. Orang-Bulan is the sum of each included row's Bil. Unit × saved Bilangan Bulan, not unique headcount. An otherwise complete amount without a category remains reconcilable under Belum dikategorikan.
- Use the same scoped records and completeness calculation as existing editor totals; display incomplete counts separately and never display a zero total in place of an empty estimate. Read approved v1 and v2 factors without repricing or writing.
- Preserve the detailed editor and Log Tindakan. No change to dispatch, submission, calculation rules, reference data, database schema, exports or other OS. UAT-011-02 stays open for the remaining OS.

**Verified:** [GitHub CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/50637378912) passed PostgreSQL, build and Chromium on `96df7b9152dc1a35d293ea83850846fa3e050596`. Signed-in Windows UAT on port 8001 confirmed that the saved sample's 2 orang-bulan and RM5,276.70 match the detailed editor; the audit log opens separately. No application data was changed during the check. Muizz approved the `dev` merge. [PR #289](https://github.com/muhdmuizz/sistem-abm/pull/289) merged at `9c0e16e12dc830ba82a4873da2a7a3c1bd60bc22`; Cloud remained on Batch 135. No production deployment.
