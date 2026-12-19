# Batch 127 - UAT bid blockers

Baseline: Batch 126 promotion record `b87e00b`; signed-in Chrome on port 8001 served `8020a4f`. OS21000 Umum displayed its selected rate context and the compact pager advanced from page 1 to 2. The synthetic JPNT PPN 2028 bid remained at 21 of 25 active OS complete.

- OS11000–13000: permanent payroll now asks for the required Superadmin reason instead of redirecting without an input. The reason travels by POST, never in the URL. Successful override opens record the actor, scope and reason without payroll values. Autosave reuses the supplied reason but goes through the existing authorisation and audited-write rules. Normal authorisation, status checks, encryption and financial calculations are unchanged. Payroll retry and reload controls respect their hidden state.
- OS26000: owner confirmed that Tujuan stays hidden and optional for Pukal and Bukan Pukal. Do not synthesize a purpose or discard an existing one. Completeness still requires a usable reference and applicable inputs; test both formulas and legacy retention.

References: issue #237 (UAT-007-02), Batch 098, OS26000 reference, AD-011 and AD-013, pinned JDS and JES. No migration, production deployment, financial-policy change, test-bid submission or direct UAT data edits. OS27000 and Bilangan Bulan changes remain separate from this blocker batch.

Targeted verification passed against a fresh, loopback-only PostgreSQL 18.6 `sistem_abm_testing` database on PHP 8.4.25: 52 tests, 611 assertions in 39.775 seconds (PengaktifanKewanganTest and RawMaterialsSpreadsheetTest). Coverage includes CSRF, mandatory override reason, audit actor and reason at open/save, optional OS26000 purpose in both branches, legacy retention and unchanged amounts. Payroll JavaScript calculation tests, PHP/JavaScript syntax and Git diff checks passed. The temporary PostgreSQL instance was stopped. Full CI, post-promotion desktop/mobile checks, merge and acceptance remain pending.

## Remaining UAT work

1. After verified promotion, reopen the existing OS26000 draft with the blank legacy purpose and check the saved amount and the bid readiness summary. Use the browser's real payroll page to prepare synthetic Gaji & Emolumen rows and verify all three outputs and audit records. Do not mark the bid 25/25 or submit it before observing the results.
2. OS27000 Pakaian Seragam: pair separate Pakaian Seragam (3 pasang) and Kasut (2 pasang) lines for each eligible Jawatan, using JIK Bilangan Perjawatan and existing rates. Confirm how to allocate a PTJ-wide JIK count across sectors before mapping it to multiple sector rows; never duplicate the full count.
3. Bilangan Bulan: start with OS24000 Fotostat/Riso (UAT-005-01: derive from Tarikh Mula/Tamat Kontrak Semasa); reconcile the approved partial-month and billing boundaries before changing the formula. Do not change annual or manually planned month inputs globally. Then resolve Sewaan Umum, Bacaan Meter and MySTEP as separate cases.
4. Other open UI/coverage checks: stale pages outside the Batch 126 OS/rate lists, Program/Aktiviti action placement, OS26000 rejection and cross-PTJ item availability, additional OS variants and role coverage, and formal submission/export UAT.
