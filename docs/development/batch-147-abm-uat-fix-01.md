# Batch 147 — ABM-UAT-FIX-01

[Approved scope in issue #297](https://github.com/muhdmuizz/sistem-abm/issues/297#issuecomment-7999037622). Baseline `f8fe5c8f78dc98a4693b4822e1545df0773dbc95` (PR #302). Owner approved preparing the review branch at 23:52 MYT after scoped Cloud Group 4 checks. Windows Group 4 baseline acceptance passed on 24 December 2026 MYT; exact-head signed-in Windows UAT passed; owner approved merge and Windows synchronization at 00:42 MYT.

- Shared table palette under `--table-*`: header `#F4F7FA` / `#283647`, body `#FFFFFF`, divider `#E7ECF1`, hover `#FAFCFE`, selected `#EDF5FC`, total `#EDF0F3`. Keep semantic states and existing geometry. No default zebra stripes.
- Programme actions use the calendar icon and text. Draft saves require Teras Strategik, Strategi, Prakarsa and a nonblank name.
- Existing programme Bayaran Yuran selections and priced rows stay readable. New programme selections and components are rejected. Standalone fee references and historical data keep their existing rules.
- OS29000 Umum metadata uses distinct label and value weights and the shared 8px spacing token. Copy controls distinguish activity, component and row actions.
- Gaji & Emolumen puts save feedback beside the tabs on desktop and below them on mobile. Retry is shown only for failure. Debounce, pending writes and revision conflict handling retain their established behavior.

No schema, rate or security changes. Cloud preview and ordinary Windows were retained at the merged baseline through validation; Windows 8001 was temporarily checked out at the review head, then restored to `f8fe5c8` pending approval.

## Review evidence

- Scope uses AD-013 and the JDS and JES revisions pinned in AGENTS.md.
- Isolated PostgreSQL route tests for programme drafts, linked fees and payroll passed with 114 tests and 831 assertions. The historical fee fixture preserved its component identity and RM251.00 total after reopening.
- Chromium rendered Laravel responses from synthetic routes at 1440 × 900 and 390 × 900. Header contrast measured 11.43:1. The check covered ordinary and financial tables, sticky columns, editable row selection, five 8px metadata gaps, copy controls, and payroll before/after placement.
- Browser response simulation covered pending, saving, saved, failure, retry and revision conflict. Laravel feature tests exercised persisted drafts. The rendered checks used captured test responses and the review assets without a public or private listening port.
- Full Laravel suite 682 tests / 10,189 assertions, Vite and browser-layout smoke all passed on exact reviewed `4a9d6f9b01367c4e32f130e694f93596e51ac57a` ([CI run 51378114453](https://github.com/muhdmuizz/sistem-abm/actions/runs/51378114453)).
- Group 4 baseline `f8fe5c8`: standard MySTEP RM15,830.10, PPM Ganti RM4,358.70 and TASKA RM2,160.00 saved, reopened and reconciled; signed-in sampled financial coverage 28/28 eligible variants. [Evidence #297](https://github.com/muhdmuizz/sistem-abm/issues/297#issuecomment-8000155866).
- Actual signed-in Windows UAT on exact reviewed `4a9d6f9`: all seven scoped corrections passed, including 400px responsive copy controls and payroll status. Synthetic JIK 5→6→5 autosaved; original totals restored (7 positions, 1 filled, 6 vacant). Native Chrome English validation tooltip remains a separate global follow-up; server Malay validation proven in CI. Existing historical fee behavior tested in isolation, no actual historical Windows fixture claimed. [Detailed results PR #303](https://github.com/muhdmuizz/sistem-abm/pull/303#issuecomment-8000687805).
- Merge and Windows sync approved by Muizz, 24 December 00:42 MYT. [PR #303](https://github.com/muhdmuizz/sistem-abm/pull/303) merged into `dev` at `a0434094a8c5329af7c67c1cec7299dd5eebc51c` after [final documentation-only CI run 51385238427](https://github.com/muhdmuizz/sistem-abm/actions/runs/51385238427) passed. Merge content exactly matches the reviewed runtime. Windows 8001 checked out that merge SHA and rebuilt successfully; same UAT `.env` SHA256, database and existing listener retained, HTTP 200 and freshly refreshed signed-in Utama verified. No migrations, data changes or Cloud or production deployment. This final status-only documentation checkpoint does not modify runtime code.

