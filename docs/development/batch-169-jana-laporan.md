# Batch 169 — Jana Laporan

## Owner-approved scope

[Issue #327](https://github.com/muhdmuizz/sistem-abm/issues/327), 25 December 2026. Dedicated Jana Laporan sidebar entry and Jana PDF / Ekstrak Excel tabs. Existing Analisis Bidaan and Rumusan pages are not redesigned; the Excel form, existing GET/POST endpoint, scope and four-sheet workbook remain. PDF supports Analisis Bidaan (summary or all selected OS detail) and selected OS Rumusan sections using the approved Analisis Bidaan A4 landscape design.

Both reporting paths use the same latest eligible expenditure-year default (2026 at present), and share a nullable account-specific comparison year preference. Only explicit, valid, authenticated CSRF-protected selection persists; page visits, automatic filter changes and GET links do not mutate preferences. If inapplicable to the cycle, the latest eligible year is selected. A nullable additive users column is the only schema change.

## Security and integrity

- Shared KonteksAnalisis and SkopAnalisis read snapshot; no client amounts, no new financial formula. Preserve current/final separation, signs, provisional preview eligibility, missing data, restricted 010802 and IPG scope.
- Rumusan PDF selection is derived from SkopEkstrak candidates and applicable active or authorized submitted summaries. Payroll, overtime, MySTEP, JIK and grouped expense/rental use existing projections and approved headings. Final grouping uses the saved official results; current submitted projections use BidaanSemasa. No live programme access is required for final overtime summaries. No confidential individual payroll detail is printed. Legacy missing snapshot values remain missing.
- PDF generated locally using pinned Dompdf 3.1.6. [Official release](https://github.com/dompdf/dompdf/releases/tag/v3.1.6) addresses documented security advisories. The five **new** renderer dependencies were resolved and advisory-checked in an isolated empty project; no advisories returned for those packages. Existing ABM lock was integrated from cache with network disabled and no existing package version update or removal. This is not a complete ABM dependency audit. Dompdf LGPL-2.1; retain upstream licenses. Existing deployment dependency audit decision remains separate.
- Report generation uses fixed escaped templates, disables remote protocols, PHP and JavaScript in Dompdf; only a fixed trusted ledger PNG uses a data URI. PHP CLI worker reads bounded HTML through stdin without bootstrapping Laravel or inheriting DB/application secrets; 192 MB child cap, 25-second timeout, per-instance expiring cache lock and authenticated throttle, no public temporary output, private/no-store/nosniff download, generic failure message. Audit records only metadata and the required Superadmin payroll-access reason, not personal/financial payloads.
- Deployment preflight must confirm PHP CLI and loaded ini are callable by the app worker, GD/DOM/mbstring, private writable renderer temp storage, shared cache lock, execution timeout and available memory, plus rendered actual-scale acceptance. No production or Cloud sync before separate approval.

## Verification and promotion

Current baseline: dev 31ad968d90964d2b51dc240da23dea902513b664. Windows only isolated disposable sistem_abm_testing; ordinary UAT and production untouched. Verify exact candidate CI, all OS family outputs and source reconciliation, role/global/legacy Excel regressions, visual multi-page PDFs, six responsive widths, explicit preference persistence and denied direct requests, including CSRF. Record final exact test results in PR before any merge. Windows sync requires dependency installation from reviewed lock and the additive preference migration; compare all business tables and prior user values with backup/readback. Existing user preference column nullable; no financial records changed.

### Isolated Windows candidate evidence (25 Dec 2026)

- Focused suite passed: 40 tests, 919 assertions, approximately 67 seconds, 90 MB parent memory. AnalisisBidaanTest, EkstrakExcelTest, PusatKokurikulumScopeTest, IpgPayrollScopeTest, PublicEntrySecurityTest, JanaPdfRenderingTest.
- All three rendered page views at 1920, 1440, 768, 600, 390 and 320 px: 18 checks passed with no horizontal document overflow, comparison default 2026 and selected-OS count. Existing Excel form retained. Session lifecycle harness passed.
- Actual synthetic A4 landscape PDFs rendered and inspected. The intentionally long 220-row, five-family report produced 22 pages after layout refinement, repeated table/section headings, kept compact summaries intact, aligned numeric columns and reconciled the final long section to RM22,000. No missing/cropped long names in inspected first, continuation and last pages.
- Composer lock comparison: exactly five new renderer packages, zero existing version changes and zero removals. The isolated renderer dependency advisory review returned no advisories.
- CI, final PR merge approval, additive user preference migration, normal Windows UAT sync and signed-in acceptance are separate. Cloud and production untouched.
