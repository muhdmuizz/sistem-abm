# Batch 199 — Pendidikan Menengah - Tingkatan Enam

Owner decision, 28 December 2026 (#361): a separate Bidaan for JPNT, PPD and eligible SMK PTJ, sharing every eligible Pendidikan Menengah OS and its canonical accounting codes. No user assignment or automatic bid activation.

A separate logical identity owns role assignments, PTJ access, bids, drafts and snapshots. The accounting-code reference is a read-only link to the existing Pendidikan Menengah catalogue; no duplicate Kod Aktiviti or PemetaanOs rows exist. Initial permissions copy the existing parent category and individual settings, including explicit denials. Later access settings are maintained independently. IPG remains Pendidikan Awal only, and excluded OS remain excluded.

The historical import still has one canonical accounting-code owner; Tingkatan Enam historical amounts are not independently available and therefore remain absent rather than duplicated or represented as zero. Parent reference code publication includes both logical bidding scopes in its revision impact. Existing snapshots and financial amounts are never rewritten by the migration.

Deployment requires CI on PostgreSQL 16/18 and an isolated migrate-and-restore rehearsal before any local or production promotion.
