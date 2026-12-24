# Batch 149 — AD-010 historical expenditure import

Owner selected Historical expenditure & Analisis on 24 December 2026 06:40 MYT. Baseline dev `cb294dce424c02a3f721eeddbbfd4129240c28a6`. This is the first batch; Analisis follows after acceptance of the historical reference foundation. Official Excel extraction is not part of this batch.

## Implementation boundary
- Superadmin-only XLSX import, named financial year and worksheet, source note and hash; bounded streaming of the selected worksheet.
- Confirmed actual DSA source headers (read-only): 2024 has 11 columns, 2025 and 2026 additionally have Permohonan. Trim heading whitespace, accept the two approved arrangements, exclude Permohonan. Select only Bulan 12; sum cumulative Belanja Bersih, retain Belanja Bulanan, revised allocation and balance as distinct fields.
- Match exact known Aktiviti Kewangan name or abbreviation, PTJ code, original activity code and existing object code; preserve source names, descriptions and identity. Do not use labels as unique keys, invent mappings or map to Tempat Bertugas. Unmatched/duplicate/invalid December rows are previewed and block verification.
- Explicit Superadmin verification of a completed year, source coverage and reason. Data source has no authoritative zero-spend roster; missing records must remain missing, not zero. Corrections replace an entire verified year's dataset after a fresh preview. Preserve previous version and audit, require single currently verified version per year and reject equivalent duplicate publication. Year and actor checks enforced server-side.
- Separate additive schema only, no Bidaan/Anggaran/snapshot/in-place reference modification. Historical data is available only from current verified versions. No real finance data included in Git, test fixtures synthetic.
- Uses patched OpenSpout 5.16.2 with the existing PHP 8.4 runtime and CI, as the Windows PHP memory limit is 128 MB. The older 4.33.0 release was rejected by Composer advisory protection and was not installed. No system configuration or safety bypass.

## Verification
- Local synthetic reader tests passed 2 tests / 7 assertions including a 20,000-row workbook, 11.116s total and 40 MB PHPUnit peak memory (including writer). Existing 2 MB local PHP upload limit retained; actual UAT file sizes must be bounded; no global setting change.
- Added PostgreSQL/HTTP tests for preview, only December cumulative amount, verified publication/replacement, failed and duplicate records, and role checks; CI and isolated Windows acceptance passed on runtime `bb6d6b5`; final presentation regression passed. Do not apply migration to ordinary UAT/production before approval.
- Composer audit against both baseline and review lock returned identical 50 advisories affecting 11 existing packages (8 high or critical); no advisory on the new reader. Release-security remediation needs a dedicated dependency batch and regression tests. No broad dependency upgrade performed here.
- Actual source reconciliation and upload of official historical data remains owner-controlled. Do not infer completion of a year from December alone.

## Next
After merge and controlled UAT, build Analisis per AD-010: exact approved filters, complete-year eligibility, canonical current/final amounts, percentage against selected year, direct expanded OS details and permission scope. No export action.

- Initial CI 51457596289: 686 passed, 2 failed in historical preview rendering. The controller used the reserved Blade validation variable $errors for import row errors; rename to importErrors and rerun full CI. No application data changed.

### Windows acceptance 24 December 2026 (07:40–07:50 MYT)
- CI run 51463253164 passed 688 tests / 10,249 assertions, build and browser smoke (1440, 390 and 320px historical fixtures). Review runtime `bb6d6b56ad3d4ef5feea97d58920a82a92eae042`.
- Isolated `sistem_abm_uji_peranan` backup validated before additive migration. Actual signed-in Superadmin on existing port 8001: invalid workbook contained duplicate Dec and unknown PTJ; both errors shown, no confirmation action. Valid synthetic November RM100 and December RM800.25 produced one December record, RM800.25. Confirmed using reason and explicit completeness checkbox. Whole-year correction RM850.00 displayed prior RM800.25 and replacement warning; verification retained original as `diganti`, current verified version exactly one at RM850.00. Three imports persisted only in role-test DB. Synthetic Pemantau Bidaan had no menu and direct admin URL returned HTTP 403.
- Ended role simulation and restored the ordinary Windows UAT service to `cb294dce424c02a3f721eeddbbfd4129240c28a6`; normal UAT DB has three bids and no historical table, config fingerprint unchanged. Signed-in Utama verified. Removed temporary review environment copy; no actual financial import, development or production mutation.
- Live visual finding: adjacent panels touched rather than following shared 24px rhythm, and Sahkan used primary blue rather than positive green. Opt into existing page stack, apply shared section headings/action-cell alignment and positive action treatment; extend browser smoke to measure section gaps and confirm positive control. No calculation, role or data changes.
## Merge and Windows sync

Owner approved merge and Windows sync on 24 December 2026 08:27 MYT. PR #305 merged into dev at ef73d434dc516601eae574c20fd7dd0cc510fc5c after final exact-head CI 51466989545 (688 tests / 10,249 assertions, build, Chromium). Windows 8001 synced to the merge, installed only locked OpenSpout 5.16.2, backed up the existing UAT database (224316-byte validated archive), applied the additive historical migration and verified zero historical imports/details. Existing 3 Bidaan, 31 Anggaran, 1 Kitaran, 70 PTJ and 579 Tempat Bertugas unchanged by row-data fingerprints; configuration unchanged. Signed-in Superadmin opened the new empty Perbelanjaan Terdahulu screen. No official import, reset, Cloud deployment or production change. Batch 150 proceeds with Analisis only.
