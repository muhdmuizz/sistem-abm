# Batch 171 — PDF financial column layout

Owner-approved on 25 December 2026 after signed-in Windows UAT (Batch 170, #331/#330). PDF transport succeeded, but large historical amounts wrapped onto subsequent lines. JDS-18 semantic alignment and JDS-19 rendered verification apply.

- Use content-aware financial column widths rather than allocating the same width to every numeric column.
- Keep each numeric cell (including sign, decimal places, percentage and incomplete marker) on one line, right-aligned with its heading. Description and header text may wrap within their own columns.
- Preserve A4 landscape, all displayed source values, comparison-year accent, totals, notes and report scope. No changes to calculations, authorization, PDF transport, database schema or dependencies.
- Regression tests render the actual Dompdf templates with synthetic multi-billion-RM values, positive/negative differences, long descriptions, incomplete totals and all supported Rumusan shapes. Inspect numeric line boxes, measured content width, page edges and right alignment; also exercise the real guarded renderer. The 220-row stress test preserves repeated headings and page breaks.
- Local review is restricted to isolated test data. CI, explicit merge/sync approval and actual signed-in Windows UAT for Analisis summary/detail and Rumusan single/multi remain required before D03 acceptance.
