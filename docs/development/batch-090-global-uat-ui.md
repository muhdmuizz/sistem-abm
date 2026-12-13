## Batch 090 — Global UAT UI

Baseline c1c649c. Issue #237 authorises UAT-G001, UAT-008-01 and UAT-G005. Shared selection covers estimate rows, package components, programme OS and eligible review rows on the visible table. Existing payroll selection is retained. Editor keyboard and paste behaviour remains available. Collapsed sidebar links use one shared keyboard-accessible caption with existing accessible names. Apply repository-pinned JDS and JES 1.2.0 and AD-013. Active UAT worktree and database are isolated from this batch.

Syntax and diff checks passed. CI, browser verification and owner acceptance pending.

[PR 238](https://github.com/muhdmuizz/sistem-abm/pull/238) passed [PostgreSQL, build and Chromium](https://github.com/muhdmuizz/sistem-abm/actions/runs/49095952852) at 4c9b5288ca50ecf02f9fc3a19c6378977e839d33. Owner acceptance pending. A desktop fixture verified partial, all and cleared selection, disabled rows, and tooltip display and Escape dismissal. Chromium exercised the review checkbox at desktop and narrow widths.

[PR 238](https://github.com/muhdmuizz/sistem-abm/pull/238) merged into dev at `1b732ae3cc95502ff87d4a7f816d1167e207004c` after [CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49096682980) passed on the final PR head. Local Development was fast-forwarded with all three fixes. UAT promotion and owner acceptance remain pending.
