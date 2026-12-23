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
- Added PostgreSQL/HTTP tests for preview, only December cumulative amount, verified publication/replacement, failed and duplicate records, and role checks; CI and separate Windows acceptance pending. Do not apply migration to ordinary UAT/production before approval.
- Composer audit against both baseline and review lock returned identical 50 advisories affecting 11 existing packages (8 high or critical); no advisory on the new reader. Release-security remediation needs a dedicated dependency batch and regression tests. No broad dependency upgrade performed here.
- Actual source reconciliation and upload of official historical data remains owner-controlled. Do not infer completion of a year from December alone.

## Next
After merge and controlled UAT, build Analisis per AD-010: exact approved filters, complete-year eligibility, canonical current/final amounts, percentage against selected year, direct expanded OS details and permission scope. No export action.

- Initial CI 51457596289: 686 passed, 2 failed in historical preview rendering. The controller used the reserved Blade validation variable $errors for import row errors; rename to importErrors and rerun full CI. No application data changed.
