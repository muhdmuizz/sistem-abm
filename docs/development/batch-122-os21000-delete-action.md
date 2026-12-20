# Batch 122 — Padam in Butiran Tuntutan

The owner asked for a **Padam** button in the OS21000 **Butiran Tuntutan** section during Batch 121 UAT. Put the action beside the existing controls for each deletable claim. Where Superadmin override applies, the action opens and focuses that claim's required reason. Final deletion still uses the existing application confirmation, revision checks, permissions and audit. Legacy and read-only rows retain their existing restrictions.

The local baseline is `ad91afc456f5bd527704c559394796ee18c32c2d`, which records Batch 121 on UAT. This view and script change uses the common danger button, icon and override component under the [pinned JDS and JES](../../AGENTS.md#pinned-jpnt-standards) and [AD-013](../architecture/AD-013-system-ui-ux-interaction-design.md). No migration or reference data change is required.

The tested implementation is `c2a7306f802ff33b0e7a818f0131286b3f13ea49`. On PHP 8.4 and isolated PostgreSQL 18, TravelSpreadsheetTest passed 14 tests and 620 assertions. Chromium at 320, 390 and 1440 pixels verified the visible action, keyboard focus, mandatory reason, validation reopening the correct row, and cancellation without sending a deletion request. Read-only and legacy rows showed no delete button. JavaScript syntax and Git diff checks passed.

The owner approved the promotion to port 8001 at `c93d90f30789a4a6a39e3c00eea2c785fb7fb71e`. The login returned HTTP 200, anonymous OS21000 access redirected to login and the served Batch 122 script matched the checkout. The `sistem_abm_uat` identity and counts for ten business tables matched before and after. The existing UAT environment file and listener were retained. No migration or seed ran. The Development checkout and listener on port 8000 were unchanged.

CI, merge, signed-in owner acceptance and release acceptance are pending.
