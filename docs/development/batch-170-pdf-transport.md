# Batch 170 — Private PDF process transport (ABM-PDF-02)

Owner approved the targeted correction on 25 December 2026; issue #330 follows Batch 169 / PR #329. Baseline dev 6ecfc87007fde88308bfb8a562f2c4b7f3785cda.

## Finding and correction

Signed-in Windows UAT returned a recoverable PDF-generation error for both Analisis Bidaan forms although isolated CLI and CI passed. The log identifies Symfony Process RuntimeException. A synthetic unavailable system-temp-directory probe reproduced that exception category; the exact underlying live failure was not logged and is not asserted proven. The revised worker uses native array-command proc_open with direct binary file descriptors in a unique application-private workspace, not the system-temp-dependent Windows pipe workaround. CLI executable and INI remain explicit; no shell, network, database or app secrets inherited. The worker uses its private temporary directory, 192 MB child limit, 25-second deadline, 40-second render lock, bounded input/output and PDF signature/EOF checks. Private input/output are cleaned on success and handled failures; abrupt process/host termination may leave an isolated private workspace requiring recovery/retention cleanup. Operators must retain restricted permissions on storage/app/private, and exclude transient pdf-render-* workspaces from report persistence and backup policies. Only safe stage/exception-type diagnostics are logged.

No UI, financial formulas, scopes, schema, reference rates, or dependencies changed. Existing partial/missing-data and snapshot semantics are retained.

## Isolated Windows verification

- Synthetic transport regression with deliberately unavailable system temp: both PHP 8.4 CLI and CGI passed, including parent secret markers, empty-input worker failure, retry, and workspace cleanup; no database used and no additional listener.
- PostgreSQL focused reports/security suite: 40 tests, 919 assertions passed (109 seconds, 90 MB parent memory). Existing Analisis, Excel, Pusat Kokurikulum, IPG, public entry security and all OS summary rendering covered.
- Actual synthetic A4 landscape files: Analisis and representative Rumusan each one page; 220-row five-section synthesis 22 pages. Zero remaining generated PDF workspaces.
- Added portable unavailable-system-temp regression to CI. Exact CI and separate Windows promotion approval remain required. Final acceptance must generate actual authenticated Analisis summary and detail, Rumusan single/multiple OS, and confirm Excel unchanged on the existing Windows UAT listener. No production or Cloud changes.

