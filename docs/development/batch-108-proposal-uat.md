# Batch 108 — Cadangan Item Baharu UAT refinements

Baseline `bc7744fc83bb12d8c2c416b6e380e26d06c7ca85`. Owner feedback of 14 December 2026 refines Batch 107 under AD-013, JDS 1.2.0 and JES 1.2.0. Existing OS mappings, catalogue rates, financial formulas and approved-reference publication continue to apply.

- Move Cadangan Item Baharu to the right of the Jadual toolbar. Remove Cadangan Saya from Jadual and make it available from the Anggaran overview and the proposal form. Return a successful submission to its form with a status notice. Validation failures retain the entered values and show errors on the form.
- Put Tindakan after Status in Cadangan Saya. Interpret an untouched proposal as one still pending with no recorded reviewer or decision. Its requester can use Padam with in-app confirmation. The action records an audited withdrawal and removes the proposal from active lists. If it was already referenced in a draft, show it as unavailable in that row and require replacement or removal before submission. The draft and any submitted snapshots remain preserved. Approval, withdrawal and duplicate-name checks share the existing transaction lock.
- Replace review search with five immediately applied dropdowns for OS, Kategori, Subkategori, PTJ Pencadang and Status. Retain the review table columns and decision return context.
- Use Jenis Bekalan for the item in both Jadual editors. For proposals, show OS26000 Bukan Pukal as Kategori with its existing Subkategori, and show the existing Kategori for OS27000 Bekalan Alat Pejabat. OS27000 has no Subkategori in the approved reference. Neither the stored hierarchy nor Unit is changed.

Promotion requires the targeted withdrawal migration to widen the status constraint and keep uniqueness for active proposals. It does not rewrite existing proposals. Local UAT and release acceptance are pending.
