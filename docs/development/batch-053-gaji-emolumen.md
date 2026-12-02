# Batch 053 — Gaji & Emolumen

Baseline `afae32a07159aa66bf3f62812d5dcdb626660f8d`. Scope authorised after Batch 052 local sync. [Merged preview #118](https://github.com/muhdmuizz/sistem-abm/pull/118), its development notes and existing personnel and allowance references remain the basis for the JIK, Terperinci and Rumusan workflow.

## First implementation — OS11000

The existing preview calls a testable exact-cent calculator. Cover the four approved TPG month splits, missing inputs, three months of Gaji Median for Kosong and the existing VU7 KGT cases. Verified with Node v24.22.3 using `node scripts/gaji-calculation.test.mjs` and preview JavaScript syntax check. Full CI and local browser verification pending.

Permanent scoped drafts, OS12000–OS13000 verification and production integration remain pending. The existing per-account preview snapshot stays isolated. No migration in this first change.

## OS12000 and OS13000 annualisation

Preview now uses the tested exact-cent annualisation for fixed allowances, Elaun-elaun Lain and monthly Sumbangan Berkanun. Node checks passed for 12-month Isi and three-month Kosong rows, zero versus blank amounts, invalid allowances and totals with other allowances only. Eligibility, locality and reference lookups remain outside this check. Permanent scoped drafts, browser and CI verification pending.

## Allowance lookup regression checks

The preview uses the tested grade and district lookup with the existing reference rows. Covered VU/VK ITJU, ITK/ITKA, the grade 11 exception, ITP and BIW versus district-dependent BIPW and BISH, and missing district. Tests use representative fixtures. Full reference and browser verification and permanent drafts remain pending.

## REF-08 verification

The Node calculation suite passed against the repository’s REF-08 table for Grade 9 BIPW/BISH in all eight Terengganu districts, Grade 9 ITP/BIW and the six VU/VK ITJU rates. Browser and permanent draft verification remain pending.

The existing GitHub Actions Chromium entry point now runs the payroll calculation checks before launching the browser. The pending workflow will verify this entry point at the updated head.
