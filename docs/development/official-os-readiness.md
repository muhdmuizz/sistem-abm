# Official result readiness by OS

OS11000, OS12000 and OS13000 use the revision-linked payroll outputs. Every eligible non-payroll editor definition supplies exact amounts through the same server-side completeness and calculation services used by the editor. In the locked submission transaction, the system writes results against the source revision and verifies that they reconcile to the checked amount before the submission snapshot is taken.

- OS14000, OS15000, OS21000, OS22000, OS23000, OS24000, OS25000, OS26000, OS27000, OS28000 and OS42000 produce one result per complete source. OS26000 uses the selected Pukal or Bukan Pukal reference factors, retaining the existing rate and proposal restrictions.
- OS29000 uses one result per source for ordinary rows and one result per component for grouped Umum and Pakej. Grouped results carry the original component ID and preserve component order. Older single-component sources still produce one result.
- Excluded or unmapped variants, unavailable rates, unsupported grade references and incomplete source data remain subject to the existing catalogue and validation rules.

This covers submission totals and reviewer snapshots. The final Excel column mapping and unresolved reference decisions remain tracked in AD-008 and AD-010.

## Editor correction and verification

Baseline `dev` is `f822272`. Each configured non-payroll editor now shows the same scoped completeness calculation used by submission, including OS26000 Pukal-only and grouped OS29000. The standalone OS14000 editor removes the date and duration columns when the page has no linked programme rows. Programme views retain the applicable dates. See the [OS14000 reference](../references/OS14000-reference-consolidated.md#owner-approved-monthly-input--5-december-2026), AD-008 and AD-010.

[PostgreSQL and Chromium CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47490396391) passed at `33bb539e79e6800e804ed689e8f8695e3b259f5e`, before the editor correction. [PostgreSQL and Chromium CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47491121483) passed at `1d268489f5300df8332523a64c8e5d11302a2a63` with 602 tests and 7,709 assertions, the production build and browser checks. [PR #141](https://github.com/muhdmuizz/sistem-abm/pull/141), which includes [PR #140](https://github.com/muhdmuizz/sistem-abm/pull/140), merged into `dev` at `c87c089a642603d2cdc93e19f47fd344e3bbe8d7`. No migration, seeding or asset rebuild is required for this update. The owner confirmed the Windows sync command completed for PRs #140 and #141 at the `563bfea` checkpoint, including clearing compiled views. Local workflow acceptance remains pending. The full per-variant Step 05 acceptance and official Excel extraction remain open.
