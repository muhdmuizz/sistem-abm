# Batch 172 — explicit PDF report scope

Owner requested clear Aktiviti Kewangan and PTJ identification after reviewing the Batch 171 Windows PDF. Owner approved explicit labelled fields in both Analisis Bidaan and Rumusan OS, and authorized this batch through CI, merge and Windows UAT.

- Both report headers present Aktiviti Kewangan and PTJ as separate labelled fields, with the selected names or the existing "Semua" values for unrestricted selection. Rumusan retains its actual bid names and optional Tempat Bertugas.
- Preserve Kitaran, Fasa, OS, amount perspective, comparison year, approved PDF layout, all numeric alignment corrections, and authorized report projection; no additional explanatory notes, financial, schema, permissions, or transport changes.
- Regression verifies explicitly filtered and unfiltered Analisis labels, no disclosure of another PTJ, matching Rumusan bid names, and rendered numeric geometry.
- Verify actual signed-in Windows PDF summary/detail, single/multi-OS Rumusan and unchanged Excel behavior; close #330/D03 only after actual acceptance. No Cloud or production changes.

Post-merge Windows acceptance identified a summary pagination regression: the new labelled scope header could move the grand total and legend onto a third page. The summary-only table now uses compact print row padding while detailed and Rumusan layouts, monetary width and font size remain unchanged. A synthetic 15-OS rendered test verifies two pages and unwrapped right-aligned large amounts. Single and multiple scoped Rumusan PDFs and OS-only Excel download succeeded in Windows UAT.
