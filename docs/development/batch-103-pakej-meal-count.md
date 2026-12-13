# Batch 103 — Programme-linked Pakej meal headcount

[Issue #237](https://github.com/muhdmuizz/sistem-abm/issues/237), UAT-010-02. On 14 December 2026 the owner confirmed that Pakej Makan Minum uses the combined Peserta and Jemputan/ Urus Setia count. JDS 1.2.0, JES 1.2.0 and AD-013 apply.

The linked Pakej editor shows the combined programme headcount for Makan Minum. Programme and Anggaran saves use that source of truth and recalculate using the existing per-person rate and entered chargeable days. Draft programme updates resynchronise the saved quantity. Non-meal components and unlinked Pakej keep their existing input rules. Submitted snapshots remain immutable. No schema or reference changes.

Implementation is complete in [PR #258](https://github.com/muhdmuizz/sistem-abm/pull/258) against `dev` baseline `80b1bfd7cd41374f48b889780afe50daecdfb3ac`. The local asset build passed at `002dad64a7c8e4da7f38b0a6173cd3e4f66f5957`. The two focused OS29000 tests passed with 75 assertions against `sistem_abm_testing` at `b8fe78906fa81c51dc4a22c40363f1998293a926`. They verified the standalone editor restrictions and meal generation, authoritative save and resynchronisation from both headcount groups.

The empty Butiran Bebas and populated Pakej programme states were inspected locally in desktop Chrome with synthetic fixtures. The shortened Butiran Bebas note fitted on one line in the reviewed desktop viewport. The Pakej fixture showed read-only Makan Minum quantity 35, entered chargeable days 3 and unchanged Penginapan quantity 2. Physical-device and owner-local visual acceptance remain pending.

[Full regression and Chromium CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49173015382) passed at `b8fe78906fa81c51dc4a22c40363f1998293a926` with 612 tests / 8,053 assertions on PHP 8.4 and PostgreSQL 18, the Node 24 asset build, and desktop and mobile Chromium checks. [PR #258](https://github.com/muhdmuizz/sistem-abm/pull/258) merged at `207c3a2c629a286e18eab6e4702cee9252d79e42` and local `dev` was synchronised. UAT is still at `60003c9`. Owner UAT and release acceptance remain pending.
