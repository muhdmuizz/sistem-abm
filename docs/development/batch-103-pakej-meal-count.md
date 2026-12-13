# Batch 103 — Programme-linked Pakej meal headcount

[Issue #237](https://github.com/muhdmuizz/sistem-abm/issues/237), UAT-010-02. On 14 December 2026 the owner confirmed that Pakej Makan Minum uses the combined Peserta and Jemputan/ Urus Setia count. JDS 1.2.0, JES 1.2.0 and AD-013 apply.

The linked Pakej editor shows the combined programme headcount for Makan Minum. Programme and Anggaran saves use that source of truth and recalculate using the existing per-person rate and entered chargeable days. Draft programme updates resynchronise the saved quantity. Non-meal components and unlinked Pakej keep their existing input rules. Submitted snapshots remain immutable. No schema or reference changes.

Implementation and verification are tracked separately. Technical verification, integration into `dev`, owner UAT and release acceptance are pending.
