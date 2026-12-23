# Batch 147 — ABM-UAT-FIX-01

[Approved scope in issue #297](https://github.com/muhdmuizz/sistem-abm/issues/297#issuecomment-7999037622). Baseline `f8fe5c8f78dc98a4693b4822e1545df0773dbc95` (PR #302). Owner approved preparing the review branch at 23:52 MYT after scoped Cloud Group 4 checks. Windows Group 4 baseline acceptance is still required before promotion. Exact-head Windows UAT and owner approval remain required before merge.

- Shared table palette under `--table-*`: header `#F4F7FA` / `#283647`, body `#FFFFFF`, divider `#E7ECF1`, hover `#FAFCFE`, selected `#EDF5FC`, total `#EDF0F3`. Keep semantic states and existing geometry. No default zebra stripes.
- Programme actions use the calendar icon and text. Draft saves require Teras Strategik, Strategi, Prakarsa and a nonblank name.
- Existing programme Bayaran Yuran selections and priced rows stay readable. New programme selections and components are rejected. Standalone fee references and historical data keep their existing rules.
- OS29000 Umum metadata uses distinct label and value weights and the shared 8px spacing token. Copy controls distinguish activity, component and row actions.
- Gaji & Emolumen puts save feedback beside the tabs on desktop and below them on mobile. Retry is shown only for failure. Debounce, pending writes and revision conflict handling retain their established behavior.

No schema or rate changes. Preview and Windows remain on their existing baselines.

## Review evidence

- Scope uses AD-013 and the JDS and JES revisions pinned in AGENTS.md.
- Isolated PostgreSQL route tests for programme drafts, linked fees and payroll passed with 114 tests and 831 assertions. The historical fee fixture preserved its component identity and RM251.00 total after reopening.
- Chromium rendered Laravel responses from synthetic routes at 1440 × 900 and 390 × 900. Header contrast measured 11.43:1. The check covered ordinary and financial tables, sticky columns, editable row selection, five 8px metadata gaps, copy controls, and payroll before/after placement.
- Browser response simulation covered pending, saving, saved, failure, retry and revision conflict. Laravel feature tests exercised persisted drafts. The rendered checks used captured test responses and the review assets without a public or private listening port.
- Full-suite and CI results belong to the review head. Windows Group 4 acceptance on the baseline and signed-in acceptance on the eventual review head remain pending.
