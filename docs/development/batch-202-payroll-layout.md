# Batch 202 — shared layout and protected payroll preparation

Issue #367. Owner UAT 28 Dec 2026.

- Shared page-header copy uses available content width, while constrained viewports wrap naturally. Keep actions/navigation anchored and preserve JDS spacing.
- Fixed controller context is semantic, static, subtly outlined and aligned with editable fields. No fake disabled dropdown, new input, posted override or authorization change.
- The payroll card must only link an eligible actor to the permanent editor, never advertise a forbidden action. Penyedia Bidaan receives an authorized, read-only financial summary without opening raw personnel records. Retire the separate Pratonton GET/PUT pathway completely; retain its historical sample draft records without merging or deleting them. The actual permanent payroll workflow is the only operational path. The previous payroll test fixtures already exercised that workflow. Verify the actual payroll route under deployment-like environment without removing role/workplace/phase guards.
- No. Kad Pengenalan immediately follows Nama in permanent Terperinci. Display 000000-00-0000; normalize as a 12-character digit string in the already encrypted payroll draft row, optional for existing data and absent for vacant rows. No shifting the existing salary-field indexes, new database columns, leakage to logs, or automatic inclusion in reports/exports/review screens. No actual national identifiers in tests.
- Validate authorization, source preservation, existing financial calculations, encrypted drafts/snapshots, legacy files, desktop/mobile and keyboard access. No production deployment. Preserve local 8000 demo data and approved guard; 8001 remains stopped.
