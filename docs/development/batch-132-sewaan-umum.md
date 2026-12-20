# Batch 132 — OS24000 Sewaan Umum

Baseline: GitHub dev f3e0cca. Scope is UAT-020-01 in [issue #237](https://github.com/muhdmuizz/sistem-abm/issues/237), governed by the owner-approved [Sewaan Umum reference](../references/OS24000-sewaan-umum-reference.md), AD-013 and the pinned JDS/JES in AGENTS.md. The historical shared multiplier is superseded.

For Berkontrak, the current inclusive whole-month convention determines the factor from the rental dates and rejects leftover days. Tidak Berkontrak uses the quoted price per unit and accepts shorter dates without factoring duration into the price. Both categories display read-only Tempoh beside the date pair. New source records retain the existing Bilangan Bulan field for the export mapping, populated only for Berkontrak. Historical pricing and submitted snapshots are preserved. Linked programme rows copy programme dates only through an explicit action, and later programme changes do not overwrite the rental period.

Targeted verification passed on PHP 8.4.25 and isolated PostgreSQL 18.6 with 29 tests and 601 assertions across Sewaan Umum, Fotostat/Riso and Bacaan Meter. A focused Chrome replay passed at 1,440 and 390 CSS px with synthetic data, covering calculation, partial-period errors and retry, category switching, historical preview and the explicit programme date action. The GitHub review run covers the full regression and browser suite.

Owner acceptance is pending. No local promotion, data migration or deployment was performed.

## Row alignment follow-up (20 December 2026)

An isolated Windows Chrome replay at `e8d07eb` confirmed that Berkontrak blocks partial-month saves and Tidak Berkontrak stays at RM200 for three and five days. The owner flagged misalignment caused by contextual captions above the two dates and rate. AD-013 now requires shared top edges for controls in a row. The correction places the three captions below their inputs and preserves accessible names, error associations and financial logic. Browser regression checks cover desktop and narrow layouts and the validation state. Follow-up CI, merge and local synchronisation are pending.
