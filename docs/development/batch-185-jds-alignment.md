# Batch 185 — JDS audit findings A01–A03

Owner approved findings 1, 2 and 3 of #347 on 27 December 2026 MYT. A04–A06 remain review-only.

- A01 (local training only, separate worktree): role selector fields occupy a full responsive row, using available-width column wrapping; actions remain below and wrap independently. No training profile creation or reset required. Local training assets are not published/deployed.
- A02: framework-wide styles are unchanged except narrowly scoped Program/Aktiviti budget columns, the payroll summary numeric headers/cells/totals, and explicitly right-aligned source Markdown table cells. Original data, formulas, source documents, scroll and mobile card arrangements remain intact.
- A03: Pengguna & Peranan and Tetapan Individu PTJ use the existing canonical reference search component, keeping original labels, q, max length, live filter, submit and reset.

Regression checks cover actual affected rendered fixtures and responsive search controls. Windows verification is recorded in the pull request after checks; no schema or permission change.
