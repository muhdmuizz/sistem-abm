# Batch 122 — Padam in Butiran Tuntutan

The owner asked for a **Padam** button in the OS21000 **Butiran Tuntutan** section during Batch 121 UAT. Put the action beside the existing controls for each deletable claim. Where Superadmin override applies, the action opens and focuses that claim's required reason. Final deletion still uses the existing application confirmation, revision checks, permissions and audit. Legacy and read-only rows retain their existing restrictions.

The local baseline is `ad91afc456f5bd527704c559394796ee18c32c2d`, which records Batch 121 on UAT. This view and script change uses the common danger button, icon and override component under the [pinned JDS and JES](../../AGENTS.md#pinned-jpnt-standards) and [AD-013](../architecture/AD-013-system-ui-ux-interaction-design.md). No migration or reference data change is required.

The tested implementation is `c2a7306f802ff33b0e7a818f0131286b3f13ea49`. On PHP 8.4 and isolated PostgreSQL 18, TravelSpreadsheetTest passed 14 tests and 620 assertions. Chromium at 320, 390 and 1440 pixels verified the visible action, keyboard focus, mandatory reason, validation reopening the correct row, and cancellation without sending a deletion request. Read-only and legacy rows showed no delete button. JavaScript syntax and Git diff checks passed.

CI, merge, UAT promotion, signed-in owner acceptance and release acceptance are pending.
