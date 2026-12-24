# Batch 159 — reporting refinement

Owner request 24 December 2026: show Belanja 2026, add Jumlah Keseluruhan to bottom of Analisis Bidaan, and restrict Keseluruhan Data in Ekstrak Excel to Superadmin. Subsequent clarification: **Just Belanja 2026. No additional notes or badges.**

- 2026 column uses latest validated zero-error non-empty December 2026 draft only if no eligible confirmed version exists. This is an explicit 2026 exception; other draft years remain unpublished. No import confirmation/status, duplication or financial-source change. Confirmed version takes precedence later. Default comparison remains latest confirmed where present; 2026 can be selected.
- Totals are the exact sum of observed rows within existing authorised filters. ABM perspective is selected current or finalized only, not combined. An absent amount is not zero. Total comparison percentage uses the total numerator/denominator only with like-for-like OS/activity/PTJ coverage, available complete selected data and non-zero base. No averaging/SUM of percentages.
- Only Superadmin can select or POST Keseluruhan Data, both current and finalized. Enforce before financial payload access and recheck inside read snapshot; existing permitted selected Bidaan and OS exports remain available. Preserve role, PTJ, workplace, Pusat Kokurikulum and IPG boundaries.
- No production, Cloud, historical data, schema or financial rule changes. Separate merge and Windows-sync approval.
