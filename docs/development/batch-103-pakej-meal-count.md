# Batch 103 — Programme-linked Pakej meal headcount

[Issue #237](https://github.com/muhdmuizz/sistem-abm/issues/237), UAT-010-02. On 14 December 2026 the owner confirmed that Pakej Makan Minum uses the combined Peserta and Jemputan/ Urus Setia count. JDS 1.2.0, JES 1.2.0 and AD-013 apply.

The linked Pakej editor shows the combined programme headcount for Makan Minum. Programme and Anggaran saves use that source of truth and recalculate using the existing per-person rate and entered chargeable days. Draft programme updates resynchronise the saved quantity. Non-meal components and unlinked Pakej keep their existing input rules. Submitted snapshots remain immutable. No schema or reference changes.

Implementation is complete on the feature branch against `dev` baseline `80b1bfd7cd41374f48b889780afe50daecdfb3ac`. The new PostgreSQL feature test passed with 1 test / 11 assertions against `sistem_abm_testing` on pre-rebase commit `5f0b5a1c2ada788442d1ace6fa4c8e3337217b0a`. It verified generation, authoritative save, and resynchronisation from both headcount groups. The local asset build passed at rebased application commit `002dad64a7c8e4da7f38b0a6173cd3e4f66f5957`. Full CI, integration into `dev`, owner UAT and release acceptance remain pending.

The empty Butiran Bebas and populated Pakej programme states were inspected locally in desktop Chrome with synthetic fixtures. The Butiran Bebas note was shortened after the review to address a lone final word in the desktop fixture. Physical-device and owner-local visual acceptance remain pending.
