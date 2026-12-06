# Batch 065 — Returned Bidaan handoff

Baseline `4fa543c09e82fc3f11ab49bf2f0afe2c39d6605b`. AD-006 governs scoped Fasa and dates; AD-009 governs return and resubmission; shared AD-013, JDS and JES provisions govern the UI.

The Bidaan context shows current applicable phase windows and their dates or the nearest upcoming or preceding applicable window if none is current. Status Bidaan remains distinct from Alasan Dikembalikan and the Lihat Ulasan/ Kuiri link. Readiness lists incomplete OS only. An eligible returned Bidaan uses Hantar Semula Bidaan, with standard control height and a required justification field only when the financial content matches the prior submission. The page uses projected calculation output without persisting it. The locked submission still generates results and validates justification. No migration or changes to phase eligibility or permissions.

[CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47633348093) passed PostgreSQL, production build and desktop/mobile Chromium at `d0a8c613b5730ff58bd8c5dfa37f2ecbf8fbe77d`. Tests cover closed-phase gating, changed and unchanged submissions and a read-only preview. Reviewed equivalent UI captures at 1440 and 390 px from [the earlier application check](https://github.com/muhdmuizz/sistem-abm/actions/runs/47632852116); subsequent changes affect comparison only. Windows acceptance pending.

[PR #179](https://github.com/muhdmuizz/sistem-abm/pull/179) merged into `dev` at `e986a07db75f0eab7d3cd78007c15d92c43adf13`. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/47633348093) passed. Windows sync and acceptance pending. No migration.
