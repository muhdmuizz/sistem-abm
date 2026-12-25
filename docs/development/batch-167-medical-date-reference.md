# Batch 167 — Remove unnecessary medical contract reference

Owner approved D01 / UAT-G003 on 25 December 2026, recorded in [#237](https://github.com/muhdmuizz/sistem-abm/issues/237#issuecomment-8050263309). Baseline Batch 166 `3c94866`. Remove the read-only legacy contract-date reference and its redundant explanatory sentence from OS15000 Bayaran Perubatan. Existing budgeting grid already omits date and duration columns. Preserve the existing four-factor formula, manual annual Bilangan Bulan, all categories, rates, source validation, legacy date values and sealed snapshots. No migration, rate changes, export schema changes or changes to other OS.

Regression: assert no reference section in editable/read-only Blade and browser fixtures, keep earlier independence and precision tests, ensure omitted date inputs preserve both stored dates. Full CI and separate merge/Windows sync approval pending. D02 remains separate.
