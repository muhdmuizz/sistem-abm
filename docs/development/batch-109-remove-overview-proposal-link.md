# Batch 109 — Remove Cadangan Saya from the Anggaran overview

Baseline `a7320ad34aa21056ef866d9a2625aeb1e46a90b8`. Owner feedback removes the extra link introduced in Batch 108. Cadangan Saya remains accessible from Cadangan Item Baharu. No migration or change to proposal permissions, review or withdrawal.

The focused HTTP regression passed in isolated PostgreSQL (1 test and 44 assertions) at `5134a18927ccaf1b6cbaba1d7bca4915b0642439`. It checks that the overview renders without Cadangan Saya and that the existing proposal withdrawal workflow still works. [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49259798723) passed 614 tests and 8,189 assertions, the asset build and Chromium at that application commit.

[PR #271](https://github.com/muhdmuizz/sistem-abm/pull/271) merged at `7c57f981cc615945da2942f137d968292ad3a0e8`. Both local worktrees were synchronised to that commit. Their login endpoints returned HTTP 200 with the existing server processes. No migration was required. Owner UAT and release acceptance are pending.
