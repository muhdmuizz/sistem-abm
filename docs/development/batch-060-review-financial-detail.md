# Batch 060 — Anggaran & Butiran

Baseline `cfe835f15174333c83565691cf2539d113e04b0f`. Provides the read-only financial foundation for AD-013 §10.3 using the scoped read path from Batch 059 and the immutable submission snapshot required by AD-009. Reviewers open an OS from its total, then expand a canonical Butiran to inspect submitted fields and official results. Component outputs retain their source association, and payroll displays captured workplace/personnel context alongside the submitted aggregate. Earlier snapshots contain workplace IDs and aggregate payroll amounts, so this view uses those captured values without recalculating payroll.

No migration. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47498364089) passed 602 tests and 7,727 assertions on PostgreSQL, plus the production build and desktop/mobile Chromium checks, at `1567b2f455121e3aed0520edfbfd4ba0bd1a9efb`. The day-count label correction at `a62c45e7f1fbe569d2d922fce75f9659e7400cea` passed the PostgreSQL step in [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47498699820). Windows synchronisation and local acceptance are pending. Desktop/mobile automated checks exercised the expanded OS14000 fixture. Threads, return/resubmission and finalisation remain separate workflow stages.

[PR #144](https://github.com/muhdmuizz/sistem-abm/pull/144) merged into `dev` at `80c2c397eafa7b57f138e5bb3fa2c861c2bb0165`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47498699820) also passed the production build and Chromium checks at `a62c45e7f1fbe569d2d922fce75f9659e7400cea`. Direct Windows acceptance remains unverified.

The owner confirmed Windows sync and compiled-view cache clearing at checkpoint `0929391`. Local reviewer workflow acceptance remains pending.

## Presentation correction

The financial view uses a compact submitted-record table under AD-013 §6. Search and exact amount sorting operate on the selected submitted OS before 25-row pagination. OS14000 factors and the official amount are visible beside the record. Supplemental input and component results open through the stable Butiran reference. Workplace labels resolve within the Bidaan's PTJ, with captured IDs as a fallback. The payroll table lists captured personnel without implying per-person amounts. Desktop/mobile verification is pending for this correction. The Semakan discussion tab, anchored discussions and formal review actions remain pending under AD-013 §10.
