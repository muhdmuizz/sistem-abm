# Batch 187 — A04 Anggaran navigation alignment

Owner approved 27 December 2026: align the context header and OS navigation for unified MySTEP and JIK-derived Pakaian Seragam, and highlight Bida Peruntukan for MySTEP routes.

- Shared context: Kitaran ABM, PTJ, Aktiviti Kewangan, Status Bidaan, matching ordinary Anggaran.
- A single permission-scoped navigation service preserves catalogue order, existing activation destinations and server-side checks; identical MySTEP destinations are presented once, active if any visible category is active. Previous/next and selected option refer to the same grouped sequence.
- No changes to activation controls (remain on Senarai Anggaran), permissions, JIK calculation, financial identities, summary, history, data or schema. GET navigation never activates an estimate.
- Apply to Windows UAT 8001 and clean training 8000; preserve environment-specific data and labels. No production rollout.
- Regression: scoped active/inactive navigation, mixed-category family, selection and previous/next, sidebar highlight, uniform JIK read-only projection, rendered responsive contexts and no overflow.