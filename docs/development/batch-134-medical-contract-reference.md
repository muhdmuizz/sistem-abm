# Batch 134: Simplify Bayaran Perubatan contract dates

Baseline: GitHub dev `09d922d`. Approved scope: remove contract date/duration columns from OS15000 Bayaran Perubatan’s input grid and move saved dates to the read-only Butiran Kontrak (Rujukan) section. Same-category grid edits omit the date fields and preserve their saved values. No change to the four-factor formula, editable Bilangan Bulan, eligibility, source validation, export schema or separate OS15000 benefits editor.

CI and Windows acceptance are pending. Browser coverage verifies the hidden fields, readable legacy dates, manual months, and exact amounts; server coverage verifies date preservation through normal edits. No migration, Codex run or production deployment.
