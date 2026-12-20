# Batch 138 — Rumusan Anggaran for Sewaan and Bacaan Meter

**Baseline:** GitHub dev `b1d1cc5e4fd50b9fae5525a90011436c79af9c2b` (merged Batch 137, [PR #290](https://github.com/muhdmuizz/sistem-abm/pull/290)). Windows 8001 passed signed-in Batch 137 UAT at `b652ea6` including MySTEP activation history. Cloud remains on Batch 135.

**Approved:** [UAT-011-02 rollout decisions](https://github.com/muhdmuizz/sistem-abm/issues/237) and the owner's 20 December instruction to roll out the agreed OS families.

- Sewaan Umum: Kategori Sewaan (Berkontrak / Tidak Berkontrak) → Kategori Peralatan only; no Jenis Peralatan.
- Fotostat/Riso and Bacaan Meter: Tempat Bertugas → Jenis Cetakan. Keep their budget totals separate, even where rows are linked.
- Show group labels, subtotal and grand total for complete scoped amounts. The 21 December UAT refinement removes the generic Bil. Butiran display column. Report incomplete rows separately and do not turn an empty section into RM0. No quantities combined across unlike equipment/rates.
- Shared read-only table follows JDS alignment. Reuse editor completeness and exact arithmetic; no change to formulas, rates, financial data, activation, links, editor, audit, other OS, or Excel.

**Verification pending:** PostgreSQL and Chromium on the batch head, signed-in Windows UAT if available. GitHub, Windows and Cloud remain separate checkpoints.
