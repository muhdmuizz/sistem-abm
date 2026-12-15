# Batch 111 — Workflow regression and isolated recovery verification

Baseline `7101ca6bf324cb205778fec78aa076ca6e8f6870` on 15 December 2026 (Asia/Kuala_Lumpur). Batch 110 application checkpoint `26bb66ffbc27cfb258b8d9318fe848101fbfb712` remains live on ports 8000 and 8001. UAT login returned HTTP 200. This verification-only batch follows AD-011, AD-012 and the current implementation queue. No application, schema, financial rule or local UAT change.

## Technical verification

At `7101ca6bf324cb205778fec78aa076ca6e8f6870`, PHP 8.4.25 and PostgreSQL 18.6 passed **141 tests / 2,198 assertions** against `sistem_abm_testing`. The run covered the OS26000 and OS27000 proposal lifecycles and withdrawal guard, scoped payroll save/reopen, programme create/edit and linked package inputs, and representative submission, review, resubmission and finalisation in OfficeSuppliesSpreadsheetTest, RawMaterialsSpreadsheetTest, PengaktifanKewanganTest, ProgramAktivitiFoundationTest, ProgramAktivitiInterfaceTest and OvertimeSpreadsheetTest. [Batch 110 CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49267024946) separately passed 614 tests / 8,189 assertions, the asset build and Chromium on application-equivalent `d211893ebc9993fefed6700d2314d5ffcd216ffd`.

In a temporary loopback-only PostgreSQL 18.6 instance, migrate a synthetic source with the application and create one encrypted submission snapshot with a linked audit record using a fresh test key. A custom-format `pg_dump` restored successfully via `pg_restore --exit-on-error` to a distinct empty database. The restored database held all 35 migration records. Laravel decrypted RM 123.45 from the snapshot, reconciled it with the linked audit event, and verified that updates to the restored submission and audit record were blocked. The temporary instance, archive and credentials were removed. This drill did not use Development, UAT or production data.

## Acceptance and outstanding decisions

- Owner UAT still needs confirmation of the Batch 108–110 proposal changes and a single current-checkpoint Bidaan containing programme-linked Anggaran and payroll through Muktamad. Record save/reopen, amount persistence, appropriate role transitions and any blocker.
- Operational ownership, actual production backup schedule and recovery objectives, protected storage and key recovery, hosted credentials and privilege separation, and release approval remain outstanding. The synthetic restore verifies the local database method. It does not establish production backup or operational readiness.
- Preserve the open programme hotel and meal rules, OS21000 classifications, OS24000 rental rate units and partial periods, the remaining official OS evidence, and the pause on reporting and Excel. No production deployment or release acceptance.

[PR #275](https://github.com/muhdmuizz/sistem-abm/pull/275) merged into `dev` at `f7127e46e15f7398d01f2aad4ad42c10a8aff25e`. The live application checkpoint remains Batch 110. No local promotion is required for this verification-only batch.
