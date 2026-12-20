# Batch 135: MySTEP whole-month Tempoh

Baseline: GitHub dev `ca776a3`. Applies to the existing shared MySTEP, Guru Ganti and PPM Ganti definition only. Dates derive a read-only Tempoh and server-owned month count; partial months are rejected. Incomplete pairs can be drafted without an amount. Old source records retain their saved month factor until dates change. The existing canonical Excel source fields are preserved; no change to the workbook schema, rates, mappings or other OS.

PHP and Chromium checks cover leap-year month end, short and whole periods, the exact RM7,915.05 example, legacy month preservation and rejected manual month overrides. CI and Windows UAT pending. No migration, Codex run or production change.
