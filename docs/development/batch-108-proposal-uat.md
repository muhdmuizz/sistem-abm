# Batch 108 — Cadangan Item Baharu UAT refinements

Baseline `bc7744fc83bb12d8c2c416b6e380e26d06c7ca85`. Owner feedback of 14 December 2026 refines Batch 107 under AD-013, JDS 1.2.0 and JES 1.2.0. Existing OS mappings, catalogue rates, financial formulas and approved-reference publication continue to apply.

- Move Cadangan Item Baharu to the right of the Jadual toolbar. Remove Cadangan Saya from Jadual and make it available from the Anggaran overview and the proposal form. Return a successful submission to its form with a status notice. Validation failures retain the entered values and show errors on the form.
- Put Tindakan after Status in Cadangan Saya. An untouched proposal is pending with no recorded reviewer or decision. Its requester can use Padam with in-app confirmation only while it is unused. If a saved Anggaran row references the proposal in either OS, the requester sees Digunakan dalam Anggaran and the server refuses withdrawal. Successful withdrawal is audited and removes the proposal from active lists. The usage check, draft saves, decisions and duplicate-name checks share the existing transaction lock.
- Replace review search with five immediately applied dropdowns for OS, Kategori, Subkategori, PTJ Pencadang and Status. Retain the review table columns and decision return context.
- Use Jenis Bekalan for the item in both Jadual editors. For proposals, show OS26000 Bukan Pukal as Kategori with its existing Subkategori, and show the existing Kategori for OS27000 Bekalan Alat Pejabat. OS27000 has no Subkategori in the approved reference. Neither the stored hierarchy nor Unit is changed.

Promotion requires the targeted withdrawal migration to widen the status constraint and keep uniqueness for active proposals. It does not rewrite existing proposals.

[PR #269](https://github.com/muhdmuizz/sistem-abm/pull/269) was verified at application commit `b0eb95f0a76a744144c6f994a148dde6507dca22`. The isolated PostgreSQL OS26000 and OS27000 suites passed 21 tests and 943 assertions. [GitHub Actions](https://github.com/muhdmuizz/sistem-abm/actions/runs/49216782726) passed 614 tests and 8,189 assertions, the asset build and Chromium. [Screenshots](https://github.com/muhdmuizz/sistem-abm/actions/runs/49216782726/artifacts/16719546207) cover desktop and mobile. The tests include saved references in both OSs, a stale withdrawal action, replacement of the final saved reference, and withdrawal of an unused request.

Merged into `dev` at `d0b8bf3ece2c56049a191711369bcaedbfb36985`. Both local worktrees were promoted to that commit on 14 December 2026 (Asia/Kuala_Lumpur). The single targeted migration ran on `sistem_abm` and `sistem_abm_uat`. Users, Bidaan, Anggaran, saved rows and proposal counts matched before and after in each database. Neither environment was reset or restarted.

Both login pages returned HTTP 200, the unauthenticated review route redirected to login, the served stylesheet matched its checkout and the withdrawal route was registered. Authenticated owner UAT and release acceptance remain pending.
