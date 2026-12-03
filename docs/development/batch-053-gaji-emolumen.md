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

## Permanent draft storage foundation

[CI 46848456185](https://github.com/muhdmuizz/sistem-abm/actions/runs/46848456185) passed at `213b22f`, including the calculation checks through the Chromium entry point. This change adds separate storage for one revisioned permanent payroll working draft per Bidaan. The existing preview data is neither imported nor read by the new table. Workplace-level reads and writes must be filtered and merged server-side under the existing financial access and phase guards before exposing any permanent draft endpoint. The payload will be encrypted by the write service. This migration is additive and is covered by the canonical rollback/reapply test. New-head CI pending.

## Permanent draft write service

The internal service locks the Bidaan, validates the current actor and the three active payroll OS permissions, encrypts the merged workplace snapshot and audits revision metadata in the same transaction. A stale conflicting revision is rejected and retries of an identical saved workplace are idempotent. Browser wiring, request validation and integration tests remain pending.

The permanent write service now validates the snapshot structure, JIK identifiers, non-negative staffing counts, and the link between each Terperinci row and its JIK Jawatan before storing it. Blank draft fields remain permitted. This is storage validation. Final financial completeness and browser integration remain pending.

## Scoped draft endpoints

The authenticated permanent draft endpoints load and save a single workplace at a time. They use the same active payroll and access checks, reject foreign workplaces and exclude PPD sectors. Reads return the selected snapshot and revision with private no-store caching. Browser integration and end-to-end tests remain pending.

## Permanent editor wiring

The active payroll card opens the permanent editor in the local environment. The preview retains a separate entry point. The permanent page loads one authorised workplace, reuses JIK and Terperinci, and sends the workplace snapshot to revision-checked autosave. Its Rumusan covers the open workplace. The combined PPD Rumusan and its inclusion/order persistence remain pending. Windows and end-to-end verification pending.

## Combined permanent PPD Rumusan

Bid-wide PPD preparers can persist workplace selection and ordering with one atomic revision-checked save. The server limits reads and writes to the PPD’s eligible workplaces and offers Pejabat PPD only for PPN. Removing a workplace from Rumusan retains the saved draft. Workplace-scoped preparers continue to open only their own workplace. Browser and PostgreSQL acceptance pending.


## Batch 053 verification — 2 December 2026

[CI 46864869897](https://github.com/muhdmuizz/sistem-abm/actions/runs/46864869897) at `66210350868e64013e7ce6f37d7f58137f2f6b9e` passed on the isolated PostgreSQL test database (592 passed (7588 assertions)), including production build, payroll calculation/reference checks and Chromium. Database integration verified PPD order and revisions, idempotent retry, restricted workplaces, encrypted storage and retention on removal. Chromium verified reopened order, stale autosave feedback and mobile overflow. Earlier test runs exposed an invalid school fixture type and a simulated session deadline beyond Chromium's timer range, both corrected. The permanent editor is local-gated. Official financial output, Excel extraction and Windows acceptance remain outside this verification.


## Batch 053 merge checkpoint — 2 December 2026

[PR #122](https://github.com/muhdmuizz/sistem-abm/pull/122) merged into `dev` at `4475cf93650b479d82016f90b37c7dd50200feb8`. The owner confirmed the Windows fast-forward to `0625bdc`. The additive `2026_12_02_000001_create_draf_gaji_emolumen_table.php` migration and view-cache clear were confirmed by the owner on 3 December 2026. Local browser save/reopen acceptance remains pending.

## Kosong grade automation

Generated and reopened Kosong rows use the lowest available reference grade for their Jawatan. Gaji Asal shows the selected grade’s Gaji Median. Existing three-month calculations and allowance rules apply. Manually entered inputs without an automatic rate are retained.

[PR #123](https://github.com/muhdmuizz/sistem-abm/pull/123) merged at `5def0b8`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47036505153) passed. The owner confirmed Windows sync. Local browser verification remains pending.

## Terperinci filters

Jawatan, Gred, TPG and Status filters combine within the selected workplace. They hide rows only, preserving full drafts, JIK and Rumusan amounts. Set Semula clears the filters. Jumping to a hidden incomplete row clears the filters so it can be reached.

Terperinci controls share a responsive toolbar. Jawatan, Gred, TPG, Status, Semak baris and Ketua Jabatan align on one row when space permits. The incomplete-row count sits immediately below the controls.

[PR #124](https://github.com/muhdmuizz/sistem-abm/pull/124) merged into `dev` at `590266cdcc07e017fdf9ef7a8658a4515733a815` after owner approval. [CI 47040994437](https://github.com/muhdmuizz/sistem-abm/actions/runs/47040994437) passed at `eba1ebd`. No migration. The owner confirmed the Windows switch back to `dev` and sync on 3 December 2026.

## Kosong allowance defaults

Generated and reopened Kosong rows use fixed ITP and BISH selections. Rates come from the existing grade and district lookup and the established three-month vacancy calculation. Isi retains its allowance choices. A missing BISH locality or rate remains blank.

[PR #125](https://github.com/muhdmuizz/sistem-abm/pull/125) merged into `dev` at `edfc6874cb4811050bc8d1e88a7c2234a9e5524a`. [CI 47049344469](https://github.com/muhdmuizz/sistem-abm/actions/runs/47049344469) passed PostgreSQL, production build and Chromium, including the Kosong allowance browser check. No migration. The owner confirmed Windows sync at `edfc687`. Local browser verification remains unconfirmed.

[PR #126](https://github.com/muhdmuizz/sistem-abm/pull/126) merged at `2b0c7738200de805e28d263d39e9ac51d6e3449f`. It removes extra top padding from monthly ITP/BIPW and BISH/BIW figures. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47050502189) passed PostgreSQL, the build and Chromium. The owner confirmed Windows sync at `2b0c773` and approved the alignment in the local browser on 3 December 2026.
