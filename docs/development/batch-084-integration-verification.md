# Batch 084 — Payroll and programme integration verification

Baseline `036e788c7041432f220cda7a3451f325593da8dc`. This verification-only slice follows the existing queue; it changes no application functionality, financial rule, reference, mapping, schema or UAT data. Reporting and Excel remain paused.

On local PHP 8.4.25 and PostgreSQL 18.6 against `sistem_abm_testing`, the existing `PengaktifanKewanganTest`, `ProgramAktivitiFoundationTest`, `ProgramAktivitiInterfaceTest` and `OvertimeSpreadsheetTest` passed **118 tests / 1,216 assertions**. The run includes payroll activation and scoped draft persistence, programme foundation and interface behaviour, and selected overtime submission, review, resubmission and programme-linked checks. Before the run, the database identity was checked and exactly three named test-only immutable triggers and their `abm_reject_submission_mutation()` function were removed without cascade; the test migration recreated them. No development or UAT database was modified.

This is evidence for the selected automated paths, not complete payroll integration, every OS variant, end-to-end UAT, production readiness or owner acceptance. Local development dependencies remain at their previously recorded versions. Existing outstanding acceptance and unresolved decisions remain open. Merge metadata pending.

[PR #220](https://github.com/muhdmuizz/sistem-abm/pull/220) merged at `ed1c8fc89fed9a74eae505f8b7b7f7f45f4fa4da`; development was synchronised. UAT was unchanged.
