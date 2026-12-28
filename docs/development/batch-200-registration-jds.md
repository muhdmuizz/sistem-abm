# Batch 200 — reference presentation and registration decision UI

Owner-approved: 28 December 2026. Issue #363.

- Activity lists use existing accounting-code and parent identities through the shared reference query, not hard-coded labels, ranks, a new column, or page-local sort exceptions. Unmapped activities follow mapped references. This affects presentation only, not eligibility, assignments, historical source attribution, IDs, or persisted financial data.
- Mohon Pendaftaran uses the established searchable native-select enhancement. Dependent workplaces are re-evaluated from enabled options when Activity changes; an invalid selection clears, and final server validation is unchanged.
- Comparable standalone action pairs place Batal before the primary submitter in DOM and visual order. Undo actions, navigation and already-correct confirmation dialogs remain distinct.
- Pending Superadmin decisions show deduplicated active Penyedia Anggaran accounts in the same PTJ/activity, with precise workplace and PTJ-wide grants, plus nominee account context. Counts may overlap by grant; the total counts each account once. No information is loaded on requester detail, and no decisions are automated.
- Verify PostgreSQL 16/18, existing fixture browser checks at seven widths, mixed-activity picker behavior, access boundaries and clean local synchronization. No production deployment or reset.
