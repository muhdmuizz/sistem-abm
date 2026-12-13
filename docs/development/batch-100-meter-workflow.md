# Batch 100 — Bacaan Meter entry and navigation

Issue #237 UAT-005-02 and UAT-011-01. The linkage page opens the Bacaan Meter editor for the active pair. New meter rows and copies must be made through Sewaan Fotostat. Existing meter rows can still be opened and edited under the existing link, role and financial restrictions. Internal paired writes use the same request-scoped service so direct entry remains blocked at the server. No migration. PostgreSQL and browser regressions cover link destination, guarded create/copy, legacy edits and the existing rental/meter lifecycle. Owner acceptance pending.

[CI](https://github.com/muhdmuizz/sistem-abm/actions/runs/49128319675) passed PostgreSQL, build and Chromium at 006538cf343e539dd45d0a54d813fa33a9eb4ccf. The paired write regressions covered creation, linked updates and deletion. Owner acceptance remains pending.
