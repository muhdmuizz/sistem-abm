# Batch 191 — Penolong Penyedia Bidaan

Baseline: dev 6fc224c; owner approved 27 December 2026. This batch establishes the seventh role only. The delegated registration interface, request records and Superadmin approval workflow follow in Batch 192; there is no Perakuan Penyedia Bidaan step.

- Explicit PTJ + Aktiviti Kewangan assignment, matching the user's registered PTJ. Preserve restricted Pusat Kokurikulum and IPG boundaries, central OS permissions and distinct role grants.
- Allowed: scoped Analisis Bidaan and Jana Laporan (PDF/Excel) with the existing data/privacy restrictions; nomination authority policy foundation for own authorised PTJ/activity only.
- Denied by this role alone: Bida Peruntukan/Anggaran mutation, activation/deactivation, submission, review/finalisation, user administration, permission decisions and Keseluruhan Data. Superadmin remains sole authority for registration approval. Other separately assigned roles retain their own distinct permission scopes.
- Add versioned check-constraint migration for assignments and append-only audit attribution; no existing data, accounts or financial calculations changed, no auto-assignment. Reject rollback if actual role/audit history exists.
- Add supervised synthetic profile support. Training-only profile generator must also receive the seventh role locally without resetting training data or pushing the overlay.
- Test actual role and reference navigation across desktop/mobile, scoped reporting generation and explicit request capability, direct denied routes, duplicate/invalid assignment shapes and audit attribution. Isolate test database; verify backup and row fingerprints before/after migration.
